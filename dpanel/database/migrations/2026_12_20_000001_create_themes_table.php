<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uploadable UI themes (Settings -> Appearance).
 *
 * The built-in `default` theme is seeded here so every installation always has
 * a guaranteed, non-deletable fallback theme. Each user may pick a theme via
 * `users.ui_theme` (NULL follows the server-wide default).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('themes', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 80);
            $table->string('version', 32);
            $table->string('description', 500)->nullable();
            $table->string('author', 100)->nullable();
            $table->string('homepage')->nullable();
            $table->unsignedSmallInteger('api_version')->default(1);
            $table->json('manifest');
            $table->string('checksum', 64)->nullable();
            $table->boolean('is_builtin')->default(false);
            $table->boolean('is_default')->default(false);
            $table->boolean('enabled')->default(true);
            $table->foreignId('installed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('ui_theme', 64)->nullable()->index();
        });

        $now = now();
        DB::table('themes')->insert([
            'slug' => 'default',
            'name' => 'dPanel Default',
            'version' => '1.0.0',
            'description' => 'The built-in dPanel theme.',
            'author' => 'dPanel',
            'homepage' => null,
            'api_version' => 1,
            'manifest' => json_encode([
                'id' => 'default',
                'name' => 'dPanel Default',
                'version' => '1.0.0',
                'api' => 1,
                'description' => 'The built-in dPanel theme.',
                'author' => 'dPanel',
                'color_modes' => ['light', 'dark'],
                'entry' => [],
                'provides' => ['skin', 'layouts.authenticated', 'layouts.guest'],
            ], JSON_THROW_ON_ERROR),
            'checksum' => null,
            'is_builtin' => true,
            'is_default' => true,
            'enabled' => true,
            'installed_by' => null,
            'last_error' => null,
            'last_error_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['ui_theme']);
            $table->dropColumn('ui_theme');
        });

        Schema::dropIfExists('themes');
    }
};
