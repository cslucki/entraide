<?php

namespace App\Support\Comments;

/**
 * TASK-1942 C5 — les règles COMMUNES des fichiers joints à un commentaire,
 * d'entraide (TASK-1934 C4.d / TASK-1935 P14) comme d'article. Mêmes types et
 * même plafond que les pièces jointes d'une demande (`RequestAttachment`).
 */
final class CommentFiles
{
    public const MIMES = 'jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx';

    public const TAILLE_MAX_KO = 10240;

    /** Fichiers par commentaire : le plafond des pièces jointes d'une demande. */
    public const FICHIERS_MAX = 5;

    /** La liste pour l'attribut `accept` du bouton « Fichiers ». */
    public static function pourAttributAccept(): string
    {
        return '.'.str_replace(',', ',.', self::MIMES);
    }

    /** @return array<int, string> la règle d'UN fichier joint */
    public static function regle(): array
    {
        return ['file', 'mimes:'.self::MIMES, 'max:'.self::TAILLE_MAX_KO];
    }
}
