<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1910 C6 — une demande d'aide porte UNE sous-categorie (competence).
 *
 * Nullable : les demandes existantes n'en ont pas, et une categorie sans
 * sous-categorie n'en exige aucune. Supprimer une competence ne supprime pas
 * la demande : le lien redevient vide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->uuid('skill_id')->nullable()->after('category_id');
            $table->foreign('skill_id')->references('id')->on('skills')->nullOnDelete();
            $table->index('skill_id');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropForeign(['skill_id']);
            $table->dropIndex(['skill_id']);
            $table->dropColumn('skill_id');
        });
    }
};
