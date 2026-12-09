<?php

namespace App\Models;

use App\Models\Concerns\EstUnFichierDeCommentaire;
use App\Support\Comments\CommentFiles;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-1934 C4.d — un fichier joint a un commentaire d'entraide. Meme disque
 * et memes types que les pieces jointes d'une demande (`RequestAttachment`).
 * `organization_id` vient du COMMENTAIRE, jamais du contexte de requete.
 */
class EntraideCommentFile extends Model
{
    use EstUnFichierDeCommentaire, HasUuids;

    /** TASK-1942 C5 — les règles vivent dans `CommentFiles`, communes au blog. */
    public const MIMES = CommentFiles::MIMES;

    public const TAILLE_MAX_KO = CommentFiles::TAILLE_MAX_KO;

    public const FICHIERS_MAX = CommentFiles::FICHIERS_MAX;

    public const DOSSIER = 'entraide-comment-files';

    protected $fillable = ['entraide_comment_id', 'organization_id', 'path', 'original_name', 'mime_type', 'size'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(EntraideComment::class, 'entraide_comment_id');
    }
}
