<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1934 correctif 1 (demande Cyril, 04/12) — la newsletter peut nommer les
 * nouveaux arrivants par leur nom complet (« Sidonie SANTOLAYA ») au lieu de
 * « Prenom I. » (« Sidonie S. »), par une case a cocher sur l'ecran d'envoi.
 *
 * `newcomer_full_names` : faux par defaut, donc les envois passes et les
 * envois sans la case gardent « Prenom I. ». Additive et idempotente.
 * `bulk_email_sends` est deja classee dans `DatasetRegistry` (TASK-1803).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'newcomer_full_names')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->boolean('newcomer_full_names')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'newcomer_full_names')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('newcomer_full_names');
            });
        }
    }
};
