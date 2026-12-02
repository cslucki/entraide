<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1926 C2 (demande Cyril, 01/12) — repeter un evenement de facon
 * recurrente.
 *
 * Chaque date d'une serie est un VRAI evenement (ses reponses, son annulation,
 * sa modification lui sont propres). Ces deux colonnes ne font que les relier :
 * `series_id` est commun a toutes les dates d'une serie, `recurrence` dit son
 * rythme (`weekly`, `biweekly`, `monthly`). NULL = rencontre unique, comme
 * avant : rien ne change pour les evenements existants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loop_events', function (Blueprint $table) {
            $table->uuid('series_id')->nullable()->after('status');
            $table->string('recurrence', 16)->nullable()->after('series_id');
            $table->index('series_id');
        });
    }

    public function down(): void
    {
        Schema::table('loop_events', function (Blueprint $table) {
            $table->dropIndex(['series_id']);
            $table->dropColumn(['series_id', 'recurrence']);
        });
    }
};
