<?php

namespace App\Support\Email;

use DOMDocument;
use DOMXPath;

/**
 * TASK-1923 C10 (demande Cyril, 01/12) — le « code simple » d'un email deja
 * rendu : son contenu, sans l'habillage (document, en-tete, pied, theme).
 *
 * Sert quand seul le HTML complet existe encore, comme pour un email envoye
 * (`email_logs.body_html`). Les ecrans qui rendent eux-memes l'email gardent
 * leur contenu d'avant l'habillage, plus fidele : celui-ci porte les styles
 * que le theme a incorpores.
 */
final class CodeDeLEmail
{
    public static function simple(string $html): string
    {
        if (! str_contains($html, '<')) {
            return $html;
        }

        $document = new DOMDocument;
        $avant = libxml_use_internal_errors(true);
        $charge = $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($avant);

        if (! $charge) {
            return $html;
        }

        // Le corps des emails habilles (`mail::layout`, `mail::message`).
        $noeud = (new DOMXPath($document))->query('//table[contains(concat(" ", normalize-space(@class), " "), " inner-body ")]//td[contains(concat(" ", normalize-space(@class), " "), " content-cell ")]')->item(0)
            ?? $document->getElementsByTagName('body')->item(0);

        if ($noeud === null) {
            return $html;
        }

        $contenu = '';
        foreach ($noeud->childNodes as $enfant) {
            $contenu .= $document->saveHTML($enfant);
        }

        return trim($contenu);
    }
}
