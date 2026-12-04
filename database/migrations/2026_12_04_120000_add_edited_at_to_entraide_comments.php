<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1934 correctif 4.b (demande Cyril, 04/12) — l'auteur d'un commentaire
 * d'entraide peut le modifier tant que l'email de notification n'est pas
 * parti ; `edited_at` garde la trace de la modification (« modifié »).
 * Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('entraide_comments', 'edited_at')) {
            Schema::table('entraide_comments', function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable()->after('content');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('entraide_comments', 'edited_at')) {
            Schema::table('entraide_comments', function (Blueprint $table) {
                $table->dropColumn('edited_at');
            });
        }
    }
};
