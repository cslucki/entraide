<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1950 C13 (correctif « 12 » de Cyril, 11/12) — l'auteur d'un commentaire
 * d'article peut le modifier, comme un commentaire d'entraide ; `edited_at`
 * garde la trace de la modification (« modifié »). Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('blog_comments', 'edited_at')) {
            Schema::table('blog_comments', function (Blueprint $table) {
                $table->timestamp('edited_at')->nullable()->after('content');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('blog_comments', 'edited_at')) {
            Schema::table('blog_comments', function (Blueprint $table) {
                $table->dropColumn('edited_at');
            });
        }
    }
};
