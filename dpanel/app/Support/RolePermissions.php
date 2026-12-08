<?php

namespace App\Support;

use App\Models\User;

/**
 * The permissions the panel knows. Each user has their own set
 * (User::allPermissionNames); the role is the kind of account and gives the
 * set a new user starts with. An admin always has all of them.
 */
class RolePermissions
{
    public const ROLES = ['admin', 'reseller', 'general'];

    private const CUSTOMER = [
        'manage_websites', 'use_file_manager', 'manage_ssl', 'manage_cron_jobs', 'manage_redis', 'manage_git', 'use_terminal',
        'manage_dns', 'manage_email', 'manage_databases', 'manage_backups',
    ];

    /** Not for a new customer: they need these granted. */
    private const MAIL_EXTRA = ['view_mail_health', 'manage_mail_dns'];

    /** Only a reseller can use these pages. */
    private const RESELLER = ['manage_users', 'manage_php', 'manage_migrations', 'view_monitoring'];

    /** About the whole server: an admin may grant them, a billing plan may not. */
    private const SERVER_RESELLER = ['manage_security', 'manage_servers'];

    private const SERVER_EXTRA = ['view_security_center', 'manage_mail_server'];

    public const PERMISSIONS = [...self::CUSTOMER, ...self::MAIL_EXTRA, ...self::RESELLER, ...self::SERVER_RESELLER, ...self::SERVER_EXTRA];

    /**
     * Pages that need a permission of their own, by the start of the route
     * name; the first match counts. Other pages name it on the route.
     */
    private const ROUTES = [
        'websites.filemanager' => 'use_file_manager',
        'websites.ssl' => 'manage_ssl',
        'websites.cronjobs' => 'manage_cron_jobs',
        'websites.redis-' => 'manage_redis',
        'websites.git' => 'manage_git',
        'github.' => 'manage_git',
        'websites.terminal' => 'use_terminal',
        'dns.' => 'manage_dns',
        'databases.' => 'manage_databases',
        'emails.list' => 'manage_email',
        'trash-backups.' => 'manage_backups',
        'php.xsendfile' => 'manage_websites',
        'php.' => 'manage_php',
        'migrations.' => 'manage_migrations',
        'monitoring.' => 'view_monitoring',
        'security.center' => 'view_security_center',
        'security.' => 'manage_security',
        'servers.' => 'manage_servers',
        'server-tasks.' => 'manage_servers',
        'system.ip-addresses' => 'manage_servers',
        'users.manage' => 'manage_users',
        'user.panel' => 'manage_users',
        'reseller.panel' => 'manage_users',
    ];

    /** @return list<string> what a new user of this role gets */
    public static function forRole(?string $role): array
    {
        return match ($role) {
            'admin' => self::PERMISSIONS,
            'reseller' => [...self::CUSTOMER, ...self::MAIL_EXTRA, ...self::RESELLER, ...self::SERVER_RESELLER],
            'general', 'general_user' => self::CUSTOMER,
            default => [],
        };
    }

    /** @return list<string> what a user of this role can have at most */
    public static function assignable(?string $role): array
    {
        return match ($role) {
            'admin', 'reseller' => self::PERMISSIONS,
            default => [...self::CUSTOMER, ...self::MAIL_EXTRA, ...self::SERVER_EXTRA],
        };
    }

    /** @return list<string> what a billing plan can give at most */
    public static function forBilling(string $role): array
    {
        return array_values(array_diff(self::assignable($role), self::SERVER_RESELLER, self::SERVER_EXTRA));
    }

    /** Whether the user's permissions open this route; its role check comes on top. */
    public static function mayOpen(User $user, ?string $routeName): bool
    {
        foreach (self::ROUTES as $prefix => $permission) {
            if (str_starts_with((string) $routeName, $prefix)) {
                return $user->hasAccess($permission);
            }
        }

        return true;
    }

    /** @return list<string> starts of the route names this user cannot open, for the menus */
    public static function closedRoutes(User $user): array
    {
        return array_keys(array_filter(self::ROUTES, fn (string $permission): bool => ! $user->hasAccess($permission)));
    }
}
