<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * TASK-1934 C4.d — un fichier joint a un commentaire d'entraide. Meme disque
 * et memes types que les pieces jointes d'une demande (`RequestAttachment`).
 * `organization_id` vient du COMMENTAIRE, jamais du contexte de requete.
 */
class EntraideCommentFile extends Model
{
    use HasUuids;

    /** Memes types et meme plafond que les pieces jointes d'une demande. */
    public const MIMES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx';

    public const TAILLE_MAX_KO = 10240;

    /** TASK-1935 P14 — fichiers par commentaire : le plafond des pieces jointes d'une demande. */
    public const FICHIERS_MAX = 5;

    public const DOSSIER = 'entraide-comment-files';

    protected $fillable = ['entraide_comment_id', 'organization_id', 'path', 'original_name', 'mime_type', 'size'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(EntraideComment::class, 'entraide_comment_id');
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    /** TASK-1935 P14 — la liste pour l'attribut `accept` du bouton « Fichiers ». */
    public static function pourAttributAccept(): string
    {
        return '.'.str_replace(',', ',.', self::MIMES);
    }

    public function estUneImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
