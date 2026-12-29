<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('app_projects', 'python_cores')) {
            return;
        }

        Schema::table('app_projects', function (Blueprint $table): void {
            // CPU cores per worker; null is no limit.
            $table->unsignedSmallInteger('python_cores')->nullable()->after('python_workers');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_projects', 'python_cores')) {
            Schema::table('app_projects', function (Blueprint $table): void {
                $table->dropColumn('python_cores');
            });
        }
    }
};
