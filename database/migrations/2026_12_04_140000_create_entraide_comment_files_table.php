<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1934 correctif 4.d (demande Cyril, 04/12) — joindre un fichier a un
 * commentaire (ou une reponse) d'une proposition d'entraide / demande d'aide.
 *
 * Une ligne par fichier. `organization_id` NOT NULL (la frontiere de tenant
 * n'admet pas `NULL`, meme lecon que `entraide_comments`) ; la suppression du
 * commentaire (definitive) emporte ses fichiers par `cascadeOnDelete`, et la
 * purge d'une annonce supprimee retire aussi les fichiers du disque.
 * Additive : une seule table creee.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('entraide_comment_files')) {
            return;
        }

        Schema::create('entraide_comment_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('entraide_comment_id')->constrained('entraide_comments')->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->index('entraide_comment_id', 'entraide_comment_files_comment_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entraide_comment_files');
    }
};
