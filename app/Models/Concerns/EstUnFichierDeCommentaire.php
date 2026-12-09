<?php

namespace App\Models\Concerns;

use App\Support\Comments\CommentFiles;
use Illuminate\Support\Facades\Storage;

/**
 * TASK-1942 C5 — ce qu'ont en commun les fichiers joints à un commentaire
 * d'entraide (`EntraideCommentFile`) et d'article (`BlogCommentFile`).
 */
trait EstUnFichierDeCommentaire
{
    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public static function pourAttributAccept(): string
    {
        return CommentFiles::pourAttributAccept();
    }

    public function estUneImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }
}
