# drust Service

`drust` is the root-owned execution API for ServerPanel. Laravel delegates filemanager and other privileged machine operations to this daemon; Laravel does not execute runtime shell scripts for these operations.

## One-command installation

Run the installer as root:

```bash
sudo /var/www/drust/deploy/install-service.sh
```

The installer is idempotent:

- It checks whether the root Cargo toolchain is available before installing anything.
- It installs Rust and build prerequisites only when the toolchain is missing or unusable.
- It creates `/etc/drust/drust.env` and generates an API token on first install only.
- It installs and configures PowerDNS with dPanel's MySQL backend, applies the
  compatible database schema, disables conflicting BIND services, opens UDP/TCP
  port 53 in UFW, and enables the authoritative DNS service.
- It builds the release binary and installs the systemd unit.
- It enables and starts `drust.service`.

The root toolchain is isolated at:

```text
CARGO_HOME=/root/.cargo
RUSTUP_HOME=/root/.rustup
```

## Service files

- `deploy/drust.service` — root systemd unit
- `deploy/drust-start` — daemon wrapper
- `deploy/drust.env.example` — environment template
- `deploy/install-service.sh` — automatic installer

The daemon listens only on `127.0.0.1:9500` by default. Privileged filemanager operations require the service to run as `root`; access is protected by the bearer token in `/etc/drust/drust.env`.

## Laravel configuration

Use the same token in Laravel's `.env`:

```dotenv
dPanel_EXECUTION_API_URL=http://127.0.0.1:9500/api/v1/script/run
dPanel_FILEMANAGER_API_URL=http://127.0.0.1:9500/api/v1/filemanager
dPanel_EXECUTION_API_TOKEN=the_same_value_as_DRUST_API_TOKEN
```

After changing Laravel environment values:

```bash
cd /var/www/dpanel
php artisan config:clear
php artisan cache:clear
```

## Health and service checks

```bash
systemctl status drust.service
curl http://127.0.0.1:9500/health
```

Expected health response includes `status: ok` and `service: drust`.

View recent logs with:

```bash
journalctl -u drust.service -n 100 --no-pager
```

## File move API

Laravel delegates file and directory moves to the privileged daemon:

```text
POST /api/v1/filemanager/move
Authorization: Bearer <DRUST_API_TOKEN>
Content-Type: application/json

{
  "username": "account_user",
  "source": "/home/account_user/source.txt",
  "destination": "/home/account_user/folder/source.txt"
}
```

Both paths must remain inside `/home/{username}`. The daemon rejects traversal,
symlink escapes, overwrites, moving the account home, and moving a directory into
itself.

Deletion uses the same account scope:

```text
POST /api/v1/filemanager/delete
{"username":"account_user","path":"/home/account_user/source.txt"}
```

The account home itself cannot be deleted.

## Manual development run

For local development only, run from the repository root:

```bash
cd /var/www/drust
cargo run -- serve --port 9500 --token development-only-token
```

Do not use the development command for production. Use the systemd installer so the daemon has the required root permissions and automatic restart behavior.

## Demo edge gateway server

To try the new edge gateway path with a tiny sample snapshot:

```bash
cd /var/www/drust
cargo run -- demo-server 127.0.0.1:8088
```

This demo mode wires:

- host-based site matching
- static file dispatch
- proxy route dispatch
- cache headers and compression
- TLS scaffold config shape

## Production edge gateway

Production uses the database-backed command and systemd unit rather than the
sample snapshot:

```bash
sudo /var/www/drust/deploy/install-service.sh
sudo systemctl status edge-gateway.service
```

The service reads `/etc/drust/edge-gateway.env`. User-scope PHP websites use a
dedicated FPM pool when possible; pools are provisioned on demand. System-scope
sites always use the shared `www-data` pool, and user-pool provisioning failures
also fall back to that shared pool without failing the request.

## Panel rate limits

The gateway meters the panel host itself, with no setting to switch on: the
panel is a `system`-scope site, which the **Rules → Site Protection** page
skips, so the limit is built in. Per visitor IP (Cloudflare's
`CF-Connecting-IP` only when the request really comes from Cloudflare's
network):

| Budget | Default | Spent by |
| --- | --- | --- |
| Wide | 12,000/min, burst 2,000 | every request, assets included |
| Dynamic | 3,600/min, burst 600 | everything that is not a static file |
| Sign-in | 30/min, burst 15 | submissions to `/login`, `/forgot-password`, `/reset-password`, `/confirm-password`, `/password`, `/oauth/token`, `/pgadmin4/login`, and any request to `/two-factor-challenge` |

Over a budget the gateway answers `429` with `Retry-After: 1`. The wide
budgets sit far above what the panel produces (a chunked upload or a
dPanel-to-dPanel migration is thousands of requests a minute, and several
admins can share one office address); the sign-in budget is the tight one, and
it stops password and two-factor-code guessing before PHP runs at all.

Never metered: this machine itself (loopback, so health checks, cron and the
queue worker always get through) and `/.well-known/acme-challenge/`.

Set in `/etc/drust/edge-gateway.env`:

```bash
DRUST_PANEL_RATE_LIMIT=0                        # turn the panel's limit off entirely
DRUST_PANEL_RATE_LIMIT_PER_MINUTE=12000
DRUST_PANEL_RATE_LIMIT_DYNAMIC_PER_MINUTE=3600
DRUST_PANEL_RATE_LIMIT_AUTH_PER_MINUTE=30
```

The panel also meters itself in PHP, per route and per user
(`DPANEL_RATE_LIMIT_*` in the panel's `.env`); the gateway limit is the one in
front of it, per IP and across all routes.

If you have a cert/key pair, you can expose HTTPS too:

```bash
cargo run -- demo-server --http 127.0.0.1:8088 --https 127.0.0.1:8443 --cert /etc/drust/tls/demo.local.crt --key /etc/drust/tls/demo.local.key
```
