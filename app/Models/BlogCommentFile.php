<?php

namespace App\Models;

use App\Models\Concerns\EstUnFichierDeCommentaire;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-1942 C5 — un fichier joint à un commentaire d'article. Jumeau
 * d'`EntraideCommentFile` : mêmes règles (`CommentFiles`), même disque.
 * `organization_id` vient de l'ARTICLE, jamais du contexte de requête.
 */
class BlogCommentFile extends Model
{
    use EstUnFichierDeCommentaire, HasUuids;

    public const DOSSIER = 'blog-comment-files';

    protected $fillable = ['blog_comment_id', 'organization_id', 'path', 'original_name', 'mime_type', 'size'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(BlogComment::class, 'blog_comment_id');
    }
}
