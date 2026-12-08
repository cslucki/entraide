<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1939 (demande Cyril, 08/12) — newsletter `google_play_info` : « URL téléchargement », le lien
 * du bouton « Installer l'application bêta » (`{{ app_download_url }}`), propre a CET envoi. Nulle =
 * le lien Google Play par defaut. Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'app_download_url')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->string('app_download_url', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'app_download_url')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('app_download_url');
            });
        }
    }
};
