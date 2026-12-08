# WHMCS backend integration

```env
WHMCS_API_CLIENT_ID=whmcs-production
WHMCS_API_SECRET=<output-of-openssl-rand-hex-32>
WHMCS_ALLOWED_IPS=203.0.113.10/32
WHMCS_ALLOWED_DOMAINS=billing.example.com
```

Run `php artisan migrate --force` and `php artisan config:cache`. Copy `DPanelApiClient.php` into the private WHMCS server module; never expose its secret to JavaScript.

Or configure and synchronize `.env` in one command:

```bash
sudo bash integrations/whmcs/configure.sh --client-id whmcs-production --allowed-ip 203.0.113.10 --allowed-domain billing.example.com
```

The command preserves an existing secret. Add `--rotate-secret` only for an intentional credential rotation.
You can also set an explicit generated secret with `--secret YOUR_64_CHARACTER_SECRET`.

All API calls are signed POST requests. Canonical input:

```text
HTTP_METHOD\nREQUEST_PATH\nWHMCS_DOMAIN\nUNIX_TIMESTAMP\nNONCE\nSHA256_HEX_OF_RAW_BODY
```

Construct the client with the dPanel server URL, client ID, secret and the exact allowlisted WHMCS hostname. The hostname is sent as `X-WHMCS-Domain` and is covered by the signature. IP verification uses the actual backend connection address; neither browser `Origin` nor `Referer` is trusted.

Use WHMCS service ID as `external_id` and dPanel package slug as `plan_slug`. SSO URLs expire in 60 seconds and work once. Termination revokes access while preserving hosted data for recovery.

## Packages that the billing system manages

A billing system can set the limits itself, so packages need not be made in dPanel. `POST /api/whmcs/v1/plans/save` makes a package or changes it, and the new limits also go to every account that has it. The answer to `handshake` lists the capability `save_plan`.

- `slug`: `billing_` and lower case letters or digits. Packages made in dPanel never have such a slug and cannot be changed this way.
- `name`, `max_storage_mb`, `max_mailboxes`, `max_websites`, `max_databases`, `max_bandwidth_gb`
- `max_emails_per_hour`, `max_emails_per_day`, `max_cpu_percent`, `max_memory_mb`, `max_processes`: 0 means no limit
- `enforcement_mode`: `report` or `enforce`; `over_bandwidth_action`: `notify` or `block`

All fields are required. dPanel shows these packages and their accounts, but does not let anyone edit the limits or give such an account another package. A package without accounts can be deleted in dPanel.
