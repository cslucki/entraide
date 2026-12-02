<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * TASK-1929 correctif 4 — les fonctions IA coupees, Organization par
     * Organization (page « IA par Organization »).
     *
     * Une LISTE DE REFUS (cles de `App\Support\Ai\AiFeature`), sur le modele
     * de `organizations.ai_shell_disabled_surfaces`. Nulle ou vide = rien
     * n'est coupe : la migration ajoute une colonne et n'ecrit AUCUNE donnee,
     * donc aucun changement de comportement au deploiement.
     */
    public function up(): void
    {
        Schema::table('organization_ai_settings', function (Blueprint $table): void {
            $table->json('disabled_ai_features')->nullable()->after('rerank_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('organization_ai_settings', function (Blueprint $table): void {
            $table->dropColumn('disabled_ai_features');
        });
    }
};
