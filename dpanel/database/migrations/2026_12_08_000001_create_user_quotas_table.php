<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LIMITS = [
        'max_storage_mb', 'max_mailboxes', 'max_websites', 'max_databases', 'max_bandwidth_gb',
        'max_emails_per_hour', 'max_emails_per_day', 'max_cpu_percent', 'max_memory_mb', 'max_processes',
        'enforcement_mode', 'over_bandwidth_action', 'allow_forwarding', 'allow_aliases',
    ];

    public function up(): void
    {
        // Limits belong to the user. Every account keeps those of its package;
        // `package_plans` stays only for the plans of a billing system.
        Schema::create('user_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('max_storage_mb')->default(1024);
            $table->unsignedInteger('max_mailboxes')->default(1);
            $table->unsignedInteger('max_websites')->default(1);
            $table->unsignedInteger('max_databases')->default(1);
            // 0 means no limit, from here to max_processes. One core is 100%.
            $table->unsignedInteger('max_bandwidth_gb')->default(10);
            $table->unsignedInteger('max_emails_per_hour')->default(0);
            $table->unsignedInteger('max_emails_per_day')->default(0);
            $table->unsignedInteger('max_cpu_percent')->default(0);
            $table->unsignedInteger('max_memory_mb')->default(0);
            $table->unsignedInteger('max_processes')->default(0);
            $table->string('enforcement_mode', 16)->default('report');
            $table->string('over_bandwidth_action', 16)->default('notify');
            $table->boolean('allow_forwarding')->default(true);
            $table->boolean('allow_aliases')->default(false);
            $table->timestamps();
        });

        DB::table('users')->join('package_plans', 'package_plans.id', '=', 'users.package_id')
            ->select('users.id as user_id', ...array_map(fn (string $limit) => "package_plans.{$limit}", self::LIMITS))
            ->orderBy('users.id')
            ->chunk(500, fn ($rows) => DB::table('user_quotas')->insert(
                $rows->map(fn ($row) => [...(array) $row, 'created_at' => now(), 'updated_at' => now()])->all()
            ));

        // Copies of the package's limits that only the user list showed.
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'disk_space_mb_limit', 'mail_accounts_limit', 'databases_limit', 'bandwidth_gb_limit', 'websites_limit',
        ]));

        // The permission is gone with the package pages; a role that still
        // lists it could not be saved.
        DB::table('roles')->where('permissions_csv', 'like', '%manage_packages%')->get(['id', 'permissions_csv'])
            ->each(fn ($role) => DB::table('roles')->where('id', $role->id)->update([
                'permissions_csv' => implode(',', array_diff(array_map('trim', explode(',', $role->permissions_csv)), ['manage_packages'])),
            ]));
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('disk_space_mb_limit')->nullable()->after('package_id');
            $table->unsignedInteger('mail_accounts_limit')->nullable()->after('disk_space_mb_limit');
            $table->unsignedInteger('databases_limit')->nullable()->after('mail_accounts_limit');
            $table->unsignedInteger('bandwidth_gb_limit')->nullable()->after('databases_limit');
            $table->unsignedInteger('websites_limit')->nullable()->after('bandwidth_gb_limit');
        });
        Schema::dropIfExists('user_quotas');
    }
};
