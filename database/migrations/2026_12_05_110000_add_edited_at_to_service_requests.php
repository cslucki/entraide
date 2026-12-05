<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1935 P10 (demande Cyril, 05/12) — la page d'une demande affiche sa date de diffusion et,
 * si elle a ete modifiee depuis, la date de sa derniere modification.
 *
 * `updated_at` ne peut pas servir : il bouge aussi quand la demande change de STATUT (cloture).
 * `edited_at` ne date que les modifications du CONTENU (titre, description, temps, pieces
 * jointes…). Additive et nullable : les demandes existantes restent « jamais modifiees », leur
 * historique de modification n'ayant pas ete enregistre.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('service_requests', 'edited_at')) {
            return;
        }

        Schema::table('service_requests', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('service_requests', 'edited_at')) {
            return;
        }

        Schema::table('service_requests', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
