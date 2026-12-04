<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1934 correctif 4 (demande Cyril, 04/12) — repondre a un commentaire
 * d'une proposition d'entraide ou d'une demande d'aide : un mini-fil a UN
 * niveau (une reponse a une reponse se range sous le meme commentaire racine).
 *
 * `parent_id` : le commentaire racine, nul pour un commentaire de premier
 * niveau. Cle etrangere sur la meme table, `cascadeOnDelete` : une suppression
 * DEFINITIVE du racine emporte ses reponses (la purge d'une annonce supprimee
 * emporte deja tout par `forceDelete`). Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entraide_comments', 'parent_id')) {
            Schema::table('entraide_comments', function (Blueprint $table) {
                $table->foreignUuid('parent_id')->nullable()->after('user_id')->constrained('entraide_comments')->cascadeOnDelete();
                $table->index('parent_id', 'entraide_comments_parent_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entraide_comments', 'parent_id')) {
            Schema::table('entraide_comments', function (Blueprint $table) {
                $table->dropForeign(['parent_id']);
                $table->dropIndex('entraide_comments_parent_index');
                $table->dropColumn('parent_id');
            });
        }
    }
};
