<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1916 C2 — plusieurs aidants par demande (decision Cyril).
 *
 * Le statut `in_progress` voulait dire « un aidant a ete accepte, la demande
 * quitte l'explorateur ». Une demande reste desormais ouverte jusqu'a ce que
 * son auteur la declare pourvue (`closed`) : plus aucun code ne pose
 * `in_progress`, et les demandes qui le portent encore redeviennent ouvertes.
 *
 * Donnees seulement, aucune colonne. Les echanges de ces demandes ne sont pas
 * touches : les acceptes continuent, les declines peuvent etre repris.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('service_requests')->where('status', 'in_progress')->update(['status' => 'open']);
    }

    /**
     * Sans retour : on ne sait plus quelles demandes etaient `in_progress`, et
     * le code ne sait plus produire ce statut.
     */
    public function down(): void {}
};
