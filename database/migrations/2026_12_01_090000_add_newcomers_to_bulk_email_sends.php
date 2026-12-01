<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1923 (cahier Newsletter-relances, §3) — la newsletter montre les
 * nouveaux arrivants de l'organisation du destinataire :
 *
 *  - `newcomer_count` : combien en montrer (0 = aucun, la section disparait) ;
 *  - `newcomer_since` : depuis quand — `last_newsletter` (la derniere
 *    newsletter partie vers l'organisation, 7 jours s'il n'y en a pas eu),
 *    ou `7` / `14` / `30` jours (arbitrage Cyril, 01/12).
 *
 * Valeurs par defaut : les envois passes valent « 0 arrivant », rien ne
 * change pour eux. Additive et idempotente. `bulk_email_sends` est deja
 * classee dans `DatasetRegistry` (TASK-1803).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'newcomer_count')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->unsignedSmallInteger('newcomer_count')->default(0);
            });
        }

        if (! Schema::hasColumn('bulk_email_sends', 'newcomer_since')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->string('newcomer_since', 20)->default('last_newsletter');
            });
        }
    }

    public function down(): void
    {
        foreach (['newcomer_since', 'newcomer_count'] as $colonne) {
            if (Schema::hasColumn('bulk_email_sends', $colonne)) {
                Schema::table('bulk_email_sends', function (Blueprint $table) use ($colonne) {
                    $table->dropColumn($colonne);
                });
            }
        }
    }
};
