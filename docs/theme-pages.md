# dPanel Theme Page Override Catalog

dPanel's theme engine supports **WHMCS-style full page overrides**: place any Vue SFC at `dpanel/themes/<slug>/pages/<PageName>.vue` (or copy the real dPanel page with one command so all backend logic already works):

```bash
cd dpanel
npm run theme:page my-theme Websites/List
npm run theme:build my-theme
```

- **Live Page Inspector:** Turn on **Page Inspector** in **Settings → Appearance** (Admin account) or add `?theme_debug=1` to any URL to see the exact `<PageName>` and copy command directly on any page in the browser.
- Every overridden page receives the **exact backend Inertia props** from Laravel's controller plus all shared props (`auth`, `branding`, `theme`, `panel`, `features`, `platform`, `flash`).
- You have **100% design freedom**: redesign any page completely, and any page you do **not** override automatically falls back to dPanel's built-in page (inside your theme's layout and `theme.css`).

## Layouts (`dpanel/themes/<slug>/layouts/`)

In most themes you only need **1 unified layout** (`AuthenticatedLayout.vue`) for Admin, Reseller, and User — each user automatically sees their own permitted menu items via `usePanelMenu()`.

| File | Applies to | Fallback |
|---|---|---|
| `AuthenticatedLayout.vue` | All signed-in users (**Admin, Reseller & User**) | `Default/AuthenticatedLayout` |
| `GuestLayout.vue` | Login, Register, 2FA, Password Reset | `Default/GuestLayout` |
| `LegalLayout.vue` | Privacy Policy, Terms & Conditions | `Default/LegalLayout` |
| *(Optional)* `AdminLayout.vue` / `ResellerLayout.vue` / `UserLayout.vue` | Only if you ever want a separate shell for one role | `AuthenticatedLayout.vue` |

## Friendly Page Aliases

| Alias | Maps to Inertia Page |
|---|---|
| `dashboard` | `Dashboard/Dashboard` |
| `admin` | `Users/Manage` |
| `reseller` | `Reseller/ResellerPanel` |
| `userPanel` | `Users/IndividualUserPanel` |
| `login` | `Auth/Login` |
| `register` | `Auth/Register` |
| `profile` | `Profile/Edit` |
| `appearance` | `Settings/Appearance/Index` |

## Complete Page Directory (132 Pages)

### AiGateway (9)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `AiGateway/ApiKeys/Index` | `src/pages/AiGateway/ApiKeys/Index.vue` | `AiGatewayApiKeyController.php` | `keys`, `apiBaseUrl`, `limitDefaults`, `ip_per_minute`, `key_per_minute`, `key_ip_per_minute`, `bad_key_attempts` |
| `AiGateway/Chat` | `src/pages/AiGateway/Chat.vue` | `AiGatewayProviderController.php` | `providers`, `id`, `name`, `driver`, `driver_label`, `models`, `display_name`, `capabilities` |
| `AiGateway/Dashboard` | `src/pages/AiGateway/Dashboard.vue` | `AiGatewayController.php` | `stats`, `activeProviders`, `totalProviders`, `models`, `period`, `month`, `series`, `providers`, `perProviderRequests`, `recentLogs`, … |
| `AiGateway/Docs` | `src/pages/AiGateway/Docs.vue` | `AiGatewayController.php` | `apiBaseUrl` |
| `AiGateway/LocalLlm/Index` | `src/pages/AiGateway/LocalLlm/Index.vue` | `AiGatewayLocalLlmController.php` | `configured`, `baseUrl`, `catalog` |
| `AiGateway/Logs/Index` | `src/pages/AiGateway/Logs/Index.vue` | `AiGatewayLogController.php` | `logs`, `filters`, `status`, `provider`, `q`, `providers` |
| `AiGateway/Logs/Show` | `src/pages/AiGateway/Logs/Show.vue` | `AiGatewayLogController.php` | `log`, `id`, `trace_id`, `channel`, `operation`, `status`, `model`, `provider_name`, `request_payload`, `response_snippet`, … |
| `AiGateway/Providers/Index` | `src/pages/AiGateway/Providers/Index.vue` | `AiGatewayProviderController.php` | `providers`, `drivers`, `defaultModelSeed`, `localTranscription`, `openPanel`, `create`, `edit`, `provider` |
| `AiGateway/Voice/Index` | `src/pages/AiGateway/Voice/Index.vue` | `AiGatewayVoiceController.php` | `status`, `mode`, `catalog` |

### Auth (7)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Auth/ConfirmPassword` | `src/pages/Auth/ConfirmPassword.vue` | `Auth/ConfirmablePasswordController.php` | _(shared props only)_ |
| `Auth/ForgotPassword` | `src/pages/Auth/ForgotPassword.vue` | `Auth/PasswordResetLinkController.php` | `status` |
| `Auth/Login` | `src/pages/Auth/Login.vue` | `Auth/AuthenticatedSessionController.php` | `canResetPassword`, `status`, `locationMode` |
| `Auth/Register` | `src/pages/Auth/Register.vue` | `Auth/RegisteredUserController.php` | _(shared props only)_ |
| `Auth/ResetPassword` | `src/pages/Auth/ResetPassword.vue` | `Auth/NewPasswordController.php` | `email`, `token` |
| `Auth/TwoFactorChallenge` | `src/pages/Auth/TwoFactorChallenge.vue` | `Auth/TwoFactorChallengeController.php` | `method`, `availableMethods`, `methodLabel`, `maskedDestination`, `expiresIn` |
| `Auth/VerifyEmail` | `src/pages/Auth/VerifyEmail.vue` | `Auth/EmailVerificationPromptController.php` | `status` |

### Backups (6)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Backups/Incremental/Index` | `src/pages/Backups/Incremental/Index.vue` | `ResticBackupController.php` | `isAdmin`, `configured`, `keyAtRisk`, `newKey`, `setup`, `repository`, `credentials` |
| `Backups/Incremental/Restore` | `src/pages/Backups/Incremental/Restore.vue` | `ResticBackupController.php` | `website`, `id`, `domain`, `home`, `point`, `short_id`, `taken_at`, `databases`, `mailboxes` |
| `Backups/Index` | `src/pages/Backups/Index.vue` | `BackupController.php` | `isAdmin`, `backupRoot`, `retentionDays`, `backupSchedule`, `enabled`, `time`, `account_delay_seconds`, `storageDriver`, `remoteUpload`, `host`, … |
| `Backups/Scp` | `src/pages/Backups/Scp.vue` | `BackupController.php` | `backupSchedule`, `enabled`, `time`, `retention_days`, `account_delay_seconds`, `storageDriver`, `remoteUpload`, `host`, `path`, `user`, … |
| `Backups/Storage/Configure` | `src/pages/Backups/Storage/Configure.vue` | `BackupController.php` | `driver`, `active`, `config` |
| `Backups/Storage/Index` | `src/pages/Backups/Storage/Index.vue` | `BackupController.php` | `activeDriver` |

### Bandwidth (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Bandwidth/Index` | `src/pages/Bandwidth/Index.vue` | `BandwidthController.php` | `scope`, `showOwner`, `canManageWebsites`, `month`, `months`, `available`, `rows`, `dailyRows`, `totals` |

### Billing (2)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Billing/Index` | `src/pages/Billing/Index.vue` | `BillingSystemController.php` | `whmcsReady` |
| `Billing/WhmcsGuide` | `src/pages/Billing/WhmcsGuide.vue` | `BillingSystemController.php` | `status`, `ready`, `clientIdReady`, `secretReady`, `allowedIps` |

### Dashboard (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Dashboard/Dashboard` | `src/pages/Dashboard/Dashboard.vue` | `DashboardController.php` | `dashboardStats`, `accountSummary`, `canViewServerUsage`, `systemMailWarning` |

### Databases (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Databases/Create` | `src/pages/Databases/Create.vue` | `DatabaseController.php` | `websiteDomains`, `databasePrefixes` |
| `Databases/Edit` | `src/pages/Databases/Edit.vue` | `DatabaseController.php` | `databaseRequest`, `websiteDomains` |
| `Databases/List` | `src/pages/Databases/List.vue` | `DatabaseController.php` | `databaseRequests`, `websiteOptions`, `userOptions`, `filters`, `name`, `website`, `user` |
| `Databases/MongoAdmin` | `src/pages/Databases/MongoAdmin.vue` | `MongoAdminController.php` | `initialDb`, `initialCollection`, `scope`, `id`, `name` |

### Dns (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Dns/DnsCloudflareReview` | `src/pages/Dns/DnsCloudflareReview.vue` | `DnsController.php` | `records`, `zoneDomains`, `selectedDomain`, `tokenConfigured` |
| `Dns/DnsNameservers` | `src/pages/Dns/DnsNameservers.vue` | `DnsController.php` | `dnsEngine`, `dnsProviderLabel`, `authoritativeMode`, `dynamicUpdatesAllowed`, `nameservers`, `id`, `domain`, `hostname`, `ipv4`, `ipv6`, … |
| `Dns/DnsTransfers` | `src/pages/Dns/DnsTransfers.vue` | `DnsTransfersController.php` | `secondaries`, `maxSecondaries`, `primaryZones`, `secondaryZones`, `name`, `primaries`, `last_check` |
| `Dns/DnsZones` | `src/pages/Dns/DnsZones.vue` | `DnsController.php` | `dnsEngine`, `dnsProviderLabel`, `authoritativeMode`, `dynamicUpdatesAllowed`, `zones`, `recordsByZone`, `zoneDomains`, `transferUsers` |

### Docker (7)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Docker/Containers` | `src/pages/Docker/Containers.vue` | `DockerController.php` | _(shared props only)_ |
| `Docker/Images` | `src/pages/Docker/Images.vue` | `DockerController.php` | _(shared props only)_ |
| `Docker/Networks` | `src/pages/Docker/Networks.vue` | `Docker/DockerNetworkController.php` | _(shared props only)_ |
| `Docker/Overview` | `src/pages/Docker/Overview.vue` | `Docker/DockerSystemController.php` | _(shared props only)_ |
| `Docker/Stacks` | `src/pages/Docker/Stacks.vue` | `Docker/DockerStackController.php` | _(shared props only)_ |
| `Docker/Templates` | `src/pages/Docker/Templates.vue` | `Docker/DockerSystemController.php` | _(shared props only)_ |
| `Docker/Volumes` | `src/pages/Docker/Volumes.vue` | `Docker/DockerVolumeController.php` | _(shared props only)_ |

### Email (11)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Email/Forwarders/Index` | `src/pages/Email/Forwarders/Index.vue` | `Email/MailForwarderController.php` | `domains`, `forwarders`, `id`, `address`, `domain`, `destinations` |
| `Email/Health/Index` | `src/pages/Email/Health/Index.vue` | `MailHealthController.php` | `mailHealth`, `recordGuide`, `outboundGate`, `outboundGateEnabled`, `mailboxProblems` |
| `Email/Mailbox/Client` | `src/pages/Email/Mailbox/Client.vue` | `MailClientController.php` | `mailbox`, `id`, `email`, `domain`, `quota_mb`, `status`, `delivery_mode`, `avatar_version`, `used_bytes`, `relatedMailboxes`, … |
| `Email/Manage/CreateEmail` | `src/pages/Email/Manage/CreateEmail.vue` | `EmailController.php` | `websiteDomains` |
| `Email/Manage/EditEmail` | `src/pages/Email/Manage/EditEmail.vue` | `EmailController.php` | `mailbox` |
| `Email/Manage/EmailConnectionGuide` | `src/pages/Email/Manage/EmailConnectionGuide.vue` | `EmailController.php` | `mailbox` |
| `Email/Manage/EmailDnsGuide` | `src/pages/Email/Manage/EmailDnsGuide.vue` | `EmailController.php` | `domains`, `selectedDomain`, `mailHost`, `mailHostResolvesTo`, `serverIp`, `dkimReady`, `dkimConfiguredDomain`, `records`, `localZone`, `bimi`, … |
| `Email/Manage/ListEmails` | `src/pages/Email/Manage/ListEmails.vue` | `EmailController.php` | `mailboxes`, `setupCheck`, `systemMailboxId`, `canSetSystemMail`, `resellers` |
| `Email/Manage/MailSsl` | `src/pages/Email/Manage/MailSsl.vue` | `MailHostnameController.php` | _(shared props only)_ |
| `Email/Manage/SystemMail` | `src/pages/Email/Manage/SystemMail.vue` | `SystemMailController.php` | `status`, `selectedId`, `mailboxes` |
| `Email/Relay/Index` | `src/pages/Email/Relay/Index.vue` | `Email/SmtpRelayController.php` | `relay` |

### FileManager (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `FileManager/FileManager` | `src/pages/FileManager/FileManager.vue` | `Website/WebsiteController.php` | `website`, `id`, `domain`, `root_path`, `project_root`, `enable_ssl`, `site_owner`, `canUseTerminal`, `basePath`, `browseSites`, … |

### Ftp (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Ftp/Connect` | `src/pages/Ftp/Connect.vue` | `Ftp/FtpAccountController.php` | `connection`, `server` |
| `Ftp/Create` | `src/pages/Ftp/Create.vue` | `Ftp/FtpAccountController.php` | `websites`, `connection`, `selectedWebsiteId` |
| `Ftp/Index` | `src/pages/Ftp/Index.vue` | `Ftp/FtpAccountController.php` | `websites`, `accounts`, `connection`, `selectedWebsiteId` |
| `Ftp/Manage` | `src/pages/Ftp/Manage.vue` | `Ftp/FtpAccountController.php` | `account`, `domain`, `connection`, `server` |

### Integrations (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Integrations/GitHub` | `src/pages/Integrations/GitHub.vue` | `GithubIntegrationController.php` | `configured`, `isAdmin`, `app`, `name`, `client_id`, `has_secret`, `updated_at`, `setup`, `homepage_url`, `callback_url`, … |

### Legal (2)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Legal/PrivacyPolicy` | `src/pages/Legal/PrivacyPolicy.vue` | `PageController.php` | `contactEmail` |
| `Legal/TermsAndConditions` | `src/pages/Legal/TermsAndConditions.vue` | `PageController.php` | `contactEmail` |

### Migrations (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Migrations/Index` | `src/pages/Migrations/Index.vue` | `MigrationController.php` | `provider`, `imports`, `canDpanelMigration`, `websites`, `phpVersions`, `savedSshConnections` |

### Monitoring (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Monitoring/Monitoring` | `src/pages/Monitoring/Monitoring.vue` | `MonitoringController.php` | `snapshot` |

### Notifications (2)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Notifications/Index` | `src/pages/Notifications/Index.vue` | `NotificationController.php` | `notifications`, `unreadCount` |
| `Notifications/Show` | `src/pages/Notifications/Show.vue` | `NotificationController.php` | `notification` |

### Php (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Php/PhpExtensions` | `src/pages/Php/PhpExtensions.vue` | `PhpManagementController.php` | `versions`, `selectedVersion`, `availableExtensions`, `extensionStates` |
| `Php/PhpManager` | `src/pages/Php/PhpManager.vue` | `PhpManagementController.php` | `versions`, `fullVersions`, `apiAvailable` |
| `Php/PhpWorkers` | `src/pages/Php/PhpWorkers.vue` | `PhpWorkersController.php` | _(shared props only)_ |
| `Php/XSendfile` | `src/pages/Php/XSendfile.vue` | `XSendfileController.php` | _(shared props only)_ |

### Profile (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Profile/Edit` | `src/pages/Profile/Edit.vue` | `ProfileController.php` | `mustVerifyEmail`, `status`, `twoFactor`, `enabled`, `method`, `secret`, `available_methods`, `global_policy`, `provisioning_uri` |

### Reseller (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Reseller/ResellerPanel` | `src/pages/Reseller/ResellerPanel.vue` | `ResellerController.php` | `stats`, `recentWebsiteRequests`, `recentDatabaseRequests` |

### Rules (3)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Rules/PortShares` | `src/pages/Rules/PortShares.vue` | `Projects/PortShareController.php` | `websites`, `id`, `domain`, `enable_ssl`, `runtime`, `ssl_wildcard`, `serve_subdomains`, `shares` |
| `Rules/RedirectRules` | `src/pages/Rules/RedirectRules.vue` | `Rules/RedirectRuleController.php` | `websites`, `id`, `domain`, `enable_ssl`, `rules` |
| `Rules/SiteProtection` | `src/pages/Rules/SiteProtection.vue` | `Rules/SiteGuardController.php` | `websites`, `id`, `domain`, `directories`, `path`, `realm`, `users`, `username` |

### Security (8)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Security/Firewall/Index` | `src/pages/Security/Firewall/Index.vue` | `Security/FirewallRuleController.php` | _(shared props only)_ |
| `Security/LoginAudit/Index` | `src/pages/Security/LoginAudit/Index.vue` | `Security/LoginAuditController.php` | `clientIp`, `sshSupported`, `geoip`, `geoipProgress`, `retentionDays`, `locationModes`, `scheme` |
| `Security/LoginUsers/Index` | `src/pages/Security/LoginUsers/Index.vue` | `Security/LoginUserController.php` | `sshHost` |
| `Security/SecurityCenter` | `src/pages/Security/SecurityCenter.vue` | `SecurityCenterController.php` | `score`, `unscanned`, `scans`, `trend`, `websites`, `scanTypes`, `isAdmin` |
| `Security/SecurityFindings` | `src/pages/Security/SecurityFindings.vue` | `SecurityCenterController.php` | `findings`, `filters`, `status` |
| `Security/SecurityManager` | `src/pages/Security/SecurityManager.vue` | `SecurityController.php` | `firewall`, `ssh`, `section`, `telegram`, `twoFactor`, `telegramBotConfigured`, `telegramBotUsername` |
| `Security/SecurityRules` | `src/pages/Security/SecurityRules.vue` | `SecurityCenterController.php` | `rules` |
| `Security/SecurityScans` | `src/pages/Security/SecurityScans.vue` | `SecurityCenterController.php` | `scans` |

### Seo (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Seo/IconGenerator` | `src/pages/Seo/IconGenerator.vue` | `Seo/IconGeneratorController.php` | `websites` |
| `Seo/ImageWatermark` | `src/pages/Seo/ImageWatermark.vue` | `Seo/ImageWatermarkController.php` | `maxBytes` |
| `Seo/SitemapVerify` | `src/pages/Seo/SitemapVerify.vue` | `Seo/SitemapVerifyController.php` | `websites` |
| `Seo/UrlInspection` | `src/pages/Seo/UrlInspection.vue` | `Seo/UrlInspectionController.php` | `websites` |

### ServerPanel (7)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `ServerPanel/Commands/Index` | `src/pages/ServerPanel/Commands/Index.vue` | `CommandJobController.php` | `jobs`, `filters` |
| `ServerPanel/ControlCenter` | `src/pages/ServerPanel/ControlCenter.vue` | `ServerPanelController.php` | `stats`, `servers_total`, `servers_online`, `tasks_running`, `tasks_failed`, `servers` |
| `ServerPanel/Servers/Create` | `src/pages/ServerPanel/Servers/Create.vue` | `ServerController.php` | `server`, `editing` |
| `ServerPanel/Servers/Index` | `src/pages/ServerPanel/Servers/Index.vue` | `ServerController.php` | `servers`, `statusCounts`, `online`, `offline`, `error`, `needs_approval`, `failed` |
| `ServerPanel/Servers/Show` | `src/pages/ServerPanel/Servers/Show.vue` | `ServerController.php` | `server`, `recentConnectionTests`, `recentCommands` |
| `ServerPanel/Tasks/Index` | `src/pages/ServerPanel/Tasks/Index.vue` | `ServerTaskController.php` | `tasks`, `servers` |
| `ServerPanel/Tasks/Show` | `src/pages/ServerPanel/Tasks/Show.vue` | `ServerTaskController.php` | `task` |

### Settings (6)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Settings/ApiTokens/Index` | `src/pages/Settings/ApiTokens/Index.vue` | `Settings/ApiTokenController.php` | `tokens`, `scopes`, `baseUrl`, `docsUrl`, `maxDays` |
| `Settings/Appearance/Index` | `src/pages/Settings/Appearance/Index.vue` | `Settings/AppearanceController.php` | `themes`, `activeTheme`, `serverDefault`, `userSelection`, `canManage`, `limits`, `max_zip_mb` |
| `Settings/Branding/Index` | `src/pages/Settings/Branding/Index.vue` | `Settings/BrandingController.php` | `branding`, `panel_name`, `primary_color`, `logo_url`, `v` |
| `Settings/McpAccess` | `src/pages/Settings/McpAccess.vue` | `McpTokenController.php` | `tokens` |
| `Settings/McpAuthorize` | `src/pages/Settings/McpAuthorize.vue` | `McpOAuthConsentController.php` | `requestId`, `client`, `name`, `redirect_host` |
| `Settings/SelfConnection` | `src/pages/Settings/SelfConnection.vue` | `SelfConnectionController.php` | `current`, `database`, `driver`, `host`, `port`, `username`, `charset`, `collation`, `redis`, `meta` |

### Shares (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Shares/Index` | `src/pages/Shares/Index.vue` | `SiteShareController.php` | `canShare`, `systems` |

### System (4)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `System/Extensions/Index` | `src/pages/System/Extensions/Index.vue` | `Settings/ExtensionController.php` | `extensions`, `apiBase`, `events` |
| `System/Extensions/Page` | `src/pages/System/Extensions/Page.vue` | `Settings/ExtensionController.php` | `extension`, `frame`, `src`, `origin`, `sandbox`, `referrerpolicy`, `allow` |
| `System/IpAddresses/Index` | `src/pages/System/IpAddresses/Index.vue` | `Settings/IpAddressController.php` | `isAdmin`, `addresses` |
| `System/Updates/Index` | `src/pages/System/Updates/Index.vue` | `Settings/PanelUpdateController.php` | `current`, `repo`, `runs` |

### Tools (2)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Tools/HashForge` | `src/pages/Tools/HashForge.vue` | `Tools/HashForgeController.php` | `digests`, `passwords`, `limits`, `text`, `password`, `bruteCap`, `wordlistSets`, `charsets` |
| `Tools/LoadTest` | `src/pages/Tools/LoadTest.vue` | `Tools/LoadTestController.php` | `domains`, `limits`, `requests`, `concurrency`, `timeout` |

### TrashBackups (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `TrashBackups/Index` | `src/pages/TrashBackups/Index.vue` | `WebsiteTrashBackupController.php` | `backups`, `retention`, `enabled`, `days`, `time`, `canManageRetention` |

### Usage (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Usage/Index` | `src/pages/Usage/Index.vue` | `UsageController.php` | `scope`, `accounts`, `id`, `name`, `email`, `resources` |

### Users (2)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Users/IndividualUserPanel` | `src/pages/Users/IndividualUserPanel.vue` | `UserPanelController.php` | `panelUser`, `id`, `name`, `email`, `email_verified_at`, `roles`, `permissions`, `requestStats`, `website_requests_total`, `website_requests_pending`, … |
| `Users/Manage` | `src/pages/Users/Manage.vue` | `UserManagementController.php` | `users`, `activeRoleFilter`, `roleCounts`, `filters`, `search`, `status`, `assignableRoles`, `permissionOptions` |

### WebTrash (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `WebTrash/Index` | `src/pages/WebTrash/Index.vue` | `WebTrashController.php` | `accounts`, `categories` |

### Websites (21)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Websites/AliasApi` | `src/pages/Websites/AliasApi.vue` | `RedisCacheController.php` | `website`, `aliases`, `aliasApi`, `enabled`, `token_hint`, `challenge_token`, `endpoint`, `has_token` |
| `Websites/AppInstaller` | `src/pages/Websites/AppInstaller.vue` | `Website/AppInstallerController.php` | `website`, `app`, `catalog`, `databases`, `newDatabase`, `databaseEngines`, `postgresql`, `adminEmail`, `rootInspection` |
| `Websites/Create` | `src/pages/Websites/Create.vue` | `Website/WebsiteManage/MainWebsiteController.php` | `serverBaseDir`, `phpVersions`, `domainUsers` |
| `Websites/CronJobs` | `src/pages/Websites/CronJobs.vue` | `CronJobController.php` | `website`, `id`, `domain`, `cronJobs`, `aiAvailable` |
| `Websites/EdgeCache` | `src/pages/Websites/EdgeCache.vue` | `Website/WebsiteEdgeCacheController.php` | `website`, `id`, `domain`, `isSystem`, `settings`, `defaults`, `bypass_paths`, `bypass_cookies` |
| `Websites/GitDeployment` | `src/pages/Websites/GitDeployment.vue` | `Website/WebsiteGitController.php` | `website`, `github`, `configured`, `accounts`, `aiAvailable`, `detectedCheckout` |
| `Websites/HtaccessResolver` | `src/pages/Websites/HtaccessResolver.vue` | `Website/WebsiteHtaccessController.php` | `website` |
| `Websites/LaravelInstaller` | `src/pages/Websites/LaravelInstaller.vue` | `Website/LaravelInstallerController.php` | `website`, `catalog`, `databases`, `newDatabase`, `postgresql`, `databaseEngines`, `gitRepository` |
| `Websites/List` | `src/pages/Websites/List.vue` | `Website/WebsiteController.php` | `websiteRequests`, `canChangeOwner` |
| `Websites/Logs/Index` | `src/pages/Websites/Logs/Index.vue` | `Website/WebsiteLogController.php` | `website`, `id`, `domain`, `aiAvailable` |
| `Websites/Manage` | `src/pages/Websites/Manage.vue` | `Website/WebsiteController.php` | `website`, `docker`, `installed`, `env` |
| `Websites/PhpInfo` | `src/pages/Websites/PhpInfo.vue` | `Website/WebsitePhpInfoController.php` | `website` |
| `Websites/PushToLive` | `src/pages/Websites/PushToLive.vue` | `SitePushController.php` | `website`, `tokens` |
| `Websites/QuickExport` | `src/pages/Websites/QuickExport.vue` | `Website/WebsiteController.php` | `website`, `databaseConnection`, `available`, `database_name`, `status`, `databases`, `id` |
| `Websites/QuickImport` | `src/pages/Websites/QuickImport.vue` | `MigrationController.php` | `website`, `otherWebsites`, `databaseConnection`, `available`, `database_name`, `databases`, `id`, `missing_on_server` |
| `Websites/RedisCache` | `src/pages/Websites/RedisCache.vue` | `RedisCacheController.php` | `website`, `application`, `revisions`, `redisCache`, `prefix`, `connection`, `host`, `port`, `database`, `connected`, … |
| `Websites/RedisExplorer` | `src/pages/Websites/RedisExplorer.vue` | `RedisExplorerController.php` | `website` |
| `Websites/SshKeyGenerator` | `src/pages/Websites/SshKeyGenerator.vue` | `Website/WebsiteSshKeyController.php` | `website`, `sshHost`, `sshPort`, `sshStatus` |
| `Websites/Terminal` | `src/pages/Websites/Terminal.vue` | `Website/WebsiteTerminalController.php` | `website` |
| `Websites/Whitelist` | `src/pages/Websites/Whitelist.vue` | `Website/WebsiteController.php` | `website`, `rules` |
| `Websites/WordPressInstaller` | `src/pages/Websites/WordPressInstaller.vue` | `Website/WordpressController.php` | `website`, `databases`, `newDatabase`, `rootInspection`, `installedVersion`, `wordpressVersions`, `phpRanges` |

### Wordpress (1)

| Inertia Page Name | Theme File Path | Controller | Backend Props |
|---|---|---|---|
| `Wordpress/Index` | `src/pages/Wordpress/Index.vue` | `Wordpress/WordpressToolkitController.php` | _(shared props only)_ |

