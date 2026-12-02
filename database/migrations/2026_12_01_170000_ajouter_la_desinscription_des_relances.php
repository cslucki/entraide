<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1925 R3 (decision Cyril, 01/12 : « deux desinscriptions ») — ne plus
 * recevoir les relances ciblees, sans toucher a la newsletter
 * (`newsletter_unsubscribed_at`). NULL = recoit les relances (par defaut).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('reminders_unsubscribed_at')->nullable()->after('newsletter_unsubscribed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('reminders_unsubscribed_at');
        });
    }
};
