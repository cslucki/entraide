<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1935 P2 (demande Cyril, 05/12) — relier une demande a une Boucle APRES sa publication,
 * depuis le formulaire de modification : « pas d'emails, juste un push PWA + notification App ».
 *
 * Quand l'auteur n'est pas proprietaire de la Boucle, l'envoi attend une validation
 * (`loop_help_request_relays`). La consigne « sans email » doit donc survivre jusqu'a cette
 * validation : elle est ecrite sur la ligne du relais. Additive, `false` par defaut : les relais
 * existants et ceux poses a la creation gardent leur comportement (email selon les preferences).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('loop_help_request_relays', 'without_email')) {
            return;
        }

        Schema::table('loop_help_request_relays', function (Blueprint $table) {
            $table->boolean('without_email')->default(false);
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('loop_help_request_relays', 'without_email')) {
            return;
        }

        Schema::table('loop_help_request_relays', function (Blueprint $table) {
            $table->dropColumn('without_email');
        });
    }
};
