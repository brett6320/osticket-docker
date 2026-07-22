# osticket-docker

Docker image for the GA release of [osTicket](https://github.com/osTicket/osTicket), built on `php:8.2-apache` (osTicket v1.18.x requires PHP >= 8.2).

The pinned GA version lives in [`VERSION`](VERSION). Bump it and merge to publish a new image tag.

## CI

- **`.github/workflows/build.yml`** — builds `linux/amd64` and `linux/arm64` natively (no QEMU) on `ubuntu-24.04` / `ubuntu-24.04-arm` runners, scans each with [Trivy](https://github.com/aquasecurity/trivy) (fails on unfixed CRITICAL/HIGH CVEs), and on merge to `main` publishes a combined manifest to `ghcr.io/brett6320/osticket:<version>` and `:latest`. Pull requests build and scan only. `workflow_dispatch` accepts an `osticket_version` input to build/publish an arbitrary GA tag on demand.
- **`.github/workflows/codeql.yml`** — CodeQL analysis of the repo's GitHub Actions workflows.

## Image

```
docker run -d -p 8080:80 \
  -v osticket-include:/var/www/html/include \
  -v osticket-attachments:/var/www/html/attachments \
  ghcr.io/brett6320/osticket:latest
```

Point the setup wizard at `http://localhost:8080/setup` on first run.
