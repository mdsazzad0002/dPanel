<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Made by a customer to help with their websites: no hosting of their own.
            $table->boolean('is_helper')->default(false);
        });
        Schema::create('site_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('systems');
            $table->json('permissions');
            $table->timestamps();
            $table->unique(['owner_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_shares');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_helper'));
    }
};
