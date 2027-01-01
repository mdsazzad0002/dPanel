<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A suspended mailbox cannot log in, but still receives mail until this
     * time (UTC). Postfix and Dovecot read the column themselves.
     */
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dateTime('accept_mail_until')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn('accept_mail_until');
        });
    }
};
