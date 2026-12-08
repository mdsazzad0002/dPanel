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

Use WHMCS service ID as `external_id` and the plan's slug as `plan_slug`. SSO URLs expire in 60 seconds and work once. Termination revokes access while preserving hosted data for recovery.

## Plans

dPanel has no packages of its own: each user has a quota, and the billing system decides what it is for its customers. `POST /api/whmcs/v1/plans/save` (`savePlan()` in the client) makes a plan or changes it. `provision` and `change-plan` copy its limits to the account's quota, and a later change of the plan goes to every account that has it. The answer to `handshake` lists the capability `save_plan`.

- `slug`: `billing_` and lower case letters or digits. Plans from older dPanel versions, with another slug, can still be ordered but not changed this way.
- `name`, `max_storage_mb`, `max_mailboxes`, `max_websites`, `max_databases`, `max_bandwidth_gb`
- `max_emails_per_hour`, `max_emails_per_day`, `max_cpu_percent`, `max_memory_mb`, `max_processes`: 0 means no limit
- `enforcement_mode`: `report` or `enforce`; `over_bandwidth_action`: `notify` or `block`

- `role` and `permissions`, optional but together: `general` or `reseller`, and the list of permissions. This is the most the account can have; an admin can take permissions away in dPanel but not add others. Permissions about the whole server cannot be given this way. Without these two, rights are set per user in dPanel. The capability is `plan_permissions`.

The other fields are required. dPanel shows the quota of such an account but does not let anyone edit it.

## Sync and usage

What was made in dPanel itself can be taken over by the billing system, or removed. `handshake` lists the capabilities `sync` and `usage`. All paths start with `/api/whmcs/v1`.

- `POST /inventory`: all customer accounts, websites and plans. It changes nothing. Administrators and helper logins are not in it, and `protected` marks the websites that dPanel and the billing system run on.
- `POST /usage`: what accounts use now, with their limits. `external_ids` is optional, at most 500; without it, all accounts of the billing system. A figure is null until dPanel has measured it, which its scheduler does.
- `POST /account/adopt` with `user_id`, `email`, `external_id`, `plan_slug`: an existing account belongs to this order from now on and gets the limits of the plan. It can be repeated.
- `POST /account/close` with `user_id`, `email`, `external_id` (null when there is none): closes an account. It can be opened again until `delete_after`.
- `POST /website/owner` with `website_id`, `domain`, `user_id`: gives a website to a customer account, with its subdomains, aliases, databases, DNS zones and mail domains.
- `POST /website/remove` with `website_id`, `domain`: removes a website in the background. Its files go to the trash and its databases stay. Protected websites are refused.
- `POST /plans/delete` with `slug`: only when no account has the plan.

`email` and `domain` must be what `inventory` gave. If they changed since, the answer is 409 and nothing happens.
