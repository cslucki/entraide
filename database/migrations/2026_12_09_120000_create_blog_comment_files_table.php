<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1942 C5 (demande Cyril, 09/12) — joindre photos et fichiers à un
 * commentaire (ou une réponse) d'article, comme sur l'entraide.
 *
 * Même forme que `entraide_comment_files` : une ligne par fichier,
 * `organization_id` NOT NULL (celle de l'ARTICLE), suppression définitive du
 * commentaire = ses fichiers par `cascadeOnDelete`. Additive : une table créée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blog_comment_files')) {
            return;
        }

        Schema::create('blog_comment_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('blog_comment_id')->constrained('blog_comments')->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->index('blog_comment_id', 'blog_comment_files_comment_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_comment_files');
    }
};
