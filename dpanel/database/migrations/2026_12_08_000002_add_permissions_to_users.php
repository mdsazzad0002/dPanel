<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CUSTOMER = [
        'manage_websites', 'use_file_manager', 'manage_ssl', 'manage_cron_jobs', 'manage_redis', 'manage_git', 'use_terminal',
        'manage_dns', 'manage_email', 'manage_databases', 'manage_backups',
    ];

    private const RESELLER = [
        ...self::CUSTOMER, 'view_mail_health', 'manage_mail_dns', 'manage_users', 'manage_php', 'manage_migrations', 'view_monitoring',
        'manage_security', 'manage_servers',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // The user's own set; null is what their role starts with.
            $table->json('permissions')->nullable()->after('role');
            // What the panel took away from a billing customer's plan.
            $table->json('denied_permissions')->nullable()->after('permissions');
        });
        Schema::table('package_plans', function (Blueprint $table): void {
            // Null: the billing system does not decide it.
            $table->string('role', 16)->nullable()->after('name');
            $table->json('permissions')->nullable()->after('role');
        });

        // A role that was changed on the old roles page: its users keep that.
        $roles = DB::table('roles')->pluck('permissions_csv', 'name');
        foreach (DB::table('users')->whereNotNull('role')->where('role', '!=', 'admin')->distinct()->pluck('role') as $role) {
            $had = array_values(array_filter(array_map('trim', explode(',', (string) ($roles[$role] ?? '')))));
            // An empty role got its defaults back by itself.
            if ($had === [] && in_array($role, ['reseller', 'general'], true)) {
                continue;
            }
            $default = $role === 'reseller' ? self::RESELLER : self::CUSTOMER;
            if ($role === 'reseller') {
                // The pages let a reseller in whatever the role said.
                $had = [...$had, ...self::RESELLER];
            } elseif ($role === 'general_user') {
                $had = ['manage_dns'];
            } elseif (in_array('manage_websites', $had, true)) {
                $had[] = 'use_terminal';
            }
            $known = [...self::RESELLER, 'view_security_center', 'manage_mail_server'];
            $had = array_values(array_intersect($known, $had));
            if (array_diff($had, $default) !== [] || array_diff($default, $had) !== []) {
                DB::table('users')->where('role', $role)->update(['permissions' => json_encode($had)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('package_plans', fn (Blueprint $table) => $table->dropColumn(['role', 'permissions']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['permissions', 'denied_permissions']));
    }
};
