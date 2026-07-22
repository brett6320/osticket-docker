<?php

/**
 * RFC 6238 TOTP: SHA1 HMAC, 30s step, 6 digits, 20-byte (base32) secret.
 */
class TOTP {
    const PERIOD = 30;
    const DIGITS = 6;
    const SECRET_BYTES = 20;
    const WINDOW = 1; // tolerate +/- 1 step for clock drift

    static function base32Encode($data) {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($data) as $c)
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);

        $output = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $output .= $alphabet[bindec($chunk)];
        }
        return $output;
    }

    static function base32Decode($b32) {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $b32));
        $bits = '';
        foreach (str_split($b32) as $c) {
            if (($pos = strpos($alphabet, $c)) === false)
                continue;
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8)
                continue;
            $bytes .= chr(bindec($byte));
        }
        return $bytes;
    }

    static function generateSecret() {
        return self::base32Encode(random_bytes(self::SECRET_BYTES));
    }

    static function code($secret, $time) {
        $counter = (int) floor($time / self::PERIOD);
        $bin = pack('N*', 0) . pack('N*', $counter);
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', $bin, $key, true);
        $offset = ord($hash[19]) & 0xf;
        $trunc = ((ord($hash[$offset]) & 0x7f) << 24)
            | ((ord($hash[$offset + 1]) & 0xff) << 16)
            | ((ord($hash[$offset + 2]) & 0xff) << 8)
            | (ord($hash[$offset + 3]) & 0xff);
        $code = $trunc % (10 ** self::DIGITS);
        return str_pad($code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    static function verify($secret, $code, $time = null) {
        $time = $time ?? time();
        $code = preg_replace('/\s+/', '', (string) $code);
        if ($code === '')
            return false;
        for ($i = -self::WINDOW; $i <= self::WINDOW; $i++) {
            if (hash_equals(self::code($secret, $time + ($i * self::PERIOD)), $code))
                return true;
        }
        return false;
    }
}

/**
 * Authenticator-app (TOTP) 2FA backend for agents.
 *
 * Scoped to Staff2FABackend only (agent panel) -- not registered for the
 * client portal, to keep $thisstaff-based session/labeling logic simple.
 */
class TOTPBackend extends TwoFactorAuthenticationBackend {
    static $id = '2fa-totp';
    static $name = /* @trans */ 'Authenticator App';
    static $desc = /* @trans */ 'Time-based codes from an authenticator app (Google Authenticator, Authy, 1Password, etc.)';

    private $_totpSetupForm;

    protected function getPendingSecret($user) {
        if (!$user)
            return TOTP::generateSecret();

        $key = '_totp_pending_' . $user->getId();
        if (empty($_SESSION[$key]))
            $_SESSION[$key] = TOTP::generateSecret();

        return $_SESSION[$key];
    }

    protected function clearPendingSecret($user) {
        if ($user)
            unset($_SESSION['_totp_pending_' . $user->getId()]);
    }

    protected function renderSetupHtml($user, $secret) {
        $issuer = 'osTicket';
        $label = $user ? $user->getEmail() : 'agent';
        $uri = sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
            rawurlencode($issuer), rawurlencode($label), $secret, rawurlencode($issuer)
        );
        $elId = 'totp-qr-' . substr(md5($secret), 0, 8);
        $grouped = trim(chunk_split($secret, 4, ' '));

        ob_start();
        ?>
        <p><?php echo __('Scan this QR code with an authenticator app, or enter the secret manually.'); ?></p>
        <div id="<?php echo $elId; ?>" class="totp-qr-canvas"></div>
        <p><?php echo __('Manual entry secret:'); ?> <code><?php echo Format::htmlchars($grouped); ?></code></p>
        <script type="text/javascript" src="<?php echo ROOT_PATH; ?>scp/js/qrcode.min.js"></script>
        <script type="text/javascript">
        (function() {
            var el = document.getElementById(<?php echo json_encode($elId); ?>);
            if (el && window.QRCode) {
                new QRCode(el, { text: <?php echo json_encode($uri); ?>, width: 180, height: 180 });
            }
        })();
        </script>
        <?php
        return ob_get_clean();
    }

    function getSetupForm($data = null) {
        if (!$this->_totpSetupForm) {
            global $thisstaff;
            $secret = $this->getPendingSecret($thisstaff);
            $html = $this->renderSetupHtml($thisstaff, $secret);

            $this->_totpSetupForm = new SimpleForm(array(
                'info' => new FreeTextField(array(
                    'label' => '',
                    'configuration' => array('content' => $html, 'html' => true),
                )),
            ), $data);
        }
        return $this->_totpSetupForm;
    }

    protected function getInputOptions() {
        return array(
            'token' => new TextboxField(array(
                'id' => 1, 'label' => __('Verification Code'), 'required' => true, 'default' => '',
                'validator' => 'number',
                'hint' => __('Enter the 6-digit code from your authenticator app'),
                'configuration' => array(
                    'size' => 40, 'length' => 40,
                    'autocomplete' => 'one-time-code',
                    'inputmode' => 'numeric',
                    'pattern' => '[0-9]*',
                    'validator-error' => __('Invalid Code format'),
                ),
            )),
        );
    }

    function send($user) {
        if (!$user)
            return false;

        // No token is actually transmitted -- the code is already derivable
        // on the user's device. Finalize the secret set up in getSetupForm()
        // into permanent storage so validate() can check against it.
        $secret = $this->getPendingSecret($user);
        $config = array('config' => array('secret' => $secret), 'verified' => 0);
        $user->updateConfig(array($this->getId() => JsonDataEncoder::encode($config)));

        return true;
    }

    function validate($form, $user) {
        if (!($form->isValid() && ($clean = $form->getClean()) && $clean['token']))
            return false;

        $config = $user->get2FAConfig($this->getId());
        if (empty($config['config']['secret']))
            return false;

        if (!TOTP::verify($config['config']['secret'], $clean['token']))
            return false;

        $this->onValidate($user);
        $this->clearPendingSecret($user);
        return true;
    }
}
// Agent panel only (see class docblock above)
Staff2FABackend::register('TOTPBackend');
