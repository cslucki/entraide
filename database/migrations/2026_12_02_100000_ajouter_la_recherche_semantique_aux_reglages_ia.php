<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * TASK-1929 correctif 5 (decision Q5) — la recherche semantique des
     * Dossiers (RAG) s'ouvre Organization par Organization depuis la page
     * « IA par Organization », et non plus seulement par la liste de
     * l'environnement.
     *
     * Transition : `DossierSemanticSearchGate` lit la liste env OU cette
     * colonne ; `DOSSIER_SEMANTIC_SEARCH_ENABLED` reste le plafond de la
     * plateforme. Faux par defaut et aucune donnee ecrite : une Organization
     * deja ouverte par l'environnement le reste, aucune autre ne s'ouvre au
     * deploiement.
     */
    public function up(): void
    {
        Schema::table('organization_ai_settings', function (Blueprint $table): void {
            $table->boolean('semantic_search_enabled')->default(false)->after('disabled_ai_features');
        });
    }

    public function down(): void
    {
        Schema::table('organization_ai_settings', function (Blueprint $table): void {
            $table->dropColumn('semantic_search_enabled');
        });
    }
};
