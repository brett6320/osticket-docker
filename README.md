# osticket-docker

Docker image for the GA release of [osTicket](https://github.com/osTicket/osTicket), built on `php:8.2-apache-bookworm` (osTicket v1.18.x requires PHP >= 8.2; pinned to Debian bookworm since the plain `8.2-apache` tag now resolves to trixie, which dropped the `libc-client` package the `imap` extension needs).

The pinned GA version lives in [`VERSION`](VERSION). Bump it and merge to publish a new image tag.

## Features beyond stock osTicket

- **IMAP extension** — enabled for osTicket's mail-fetching cron (POP3/IMAP).
- **TOTP authenticator-app 2FA** — osTicket core only ships email-based 2FA. This image adds a `TOTPBackend` (RFC 6238) registered alongside it, so agents can pick "Authenticator App" in their profile's 2FA settings (QR code + manual-entry secret). Agent panel only, not the client portal. See `docker/2fa/class.totp2fa.php`.

## CI

- **`.github/workflows/build.yml`** — builds `linux/amd64` and `linux/arm64` natively (no QEMU) on `ubuntu-24.04` / `ubuntu-24.04-arm` runners, scans each with [Trivy](https://github.com/aquasecurity/trivy) (fails on unfixed CRITICAL/HIGH CVEs), and on merge to `main` publishes a combined manifest to `ghcr.io/brett6320/osticket:<version>` and `:latest`. Pull requests build and scan only. `workflow_dispatch` accepts an `osticket_version` input to build/publish an arbitrary GA tag on demand.
- **`.github/workflows/codeql.yml`** — CodeQL analysis of the repo's GitHub Actions workflows.

## Running it

### docker-compose (recommended)

```
docker compose up -d
```

Brings up the `osticket` app plus a `db` (MySQL 8) service, using named volumes (`osticket_include`, `osticket_attachments`, `osticket_db`) so a fresh volume is auto-seeded from the image's content on first run. See [`docker-compose.yml`](docker-compose.yml) for the full service definitions and available environment variables (`TRUSTED_PROXIES`, DB credentials).

**Important:** volumes for `include/` and `attachments/` must be named volumes, not bind mounts to an empty host directory — Docker only auto-seeds named volumes from image content on first use, bind mounts arrive empty and break the app (`class.osticket.php` missing, etc).

### docker run

```
docker run -d -p 8080:80 \
  -v osticket-include:/var/www/html/include \
  -v osticket-attachments:/var/www/html/attachments \
  ghcr.io/brett6320/osticket:latest
```

Either way, point the setup wizard at `http://localhost:8080/setup` on first run.

## Environment variables

| Variable | Default | Description |
|---|---|---|
| `TRUSTED_PROXIES` | `` (disabled) | Comma-separated IPs/CIDRs (or `*` for all) of reverse proxies/load balancers to trust for `X-Forwarded-For`/`X-Forwarded-Proto`. Synced into `ost-config.php` on every container start. Does **not** affect API key IP-lock validation, which always reads the direct connection's `REMOTE_ADDR`. |
