<?php

namespace App\Support\Markdown;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * TASK-1953 — le texte d'un message, sans ses marques de mise en forme.
 *
 * Une bulle rend le Markdown ; un apercu, un email, une citation ou une
 * notification montrent du TEXTE : `**gras**` s'y lisait avec ses etoiles.
 *
 * Le texte est lu dans le rendu de `markdown()`, celui de la bulle, et non par
 * des expressions regulieres paralleles : `snake_case`, `5 * 3` ou `#sujet` ne
 * sont pas des marques, et seul l'analyseur le sait. Un lien rend son libelle,
 * une video YouTube son adresse.
 *
 * Rend du texte NON echappe : l'appelant l'affiche par `{{ }}`.
 */
final class TexteBrut
{
    /** Le texte sur plusieurs lignes (emails, Journal). */
    public static function depuis(?string $markdown): string
    {
        $markdown = trim((string) $markdown);

        // Un message ordinaire n'a rien a analyser (listes de conversations).
        if ($markdown === '' || ! preg_match('/[*_`~\[\]<>\\\\&|]|https?:|^\s*(#|[-+=]|\d+[.)]\s)/mu', $markdown)) {
            return $markdown;
        }

        $dom = new DOMDocument;
        $avant = libxml_use_internal_errors(true);
        $charge = $dom->loadHTML('<?xml encoding="UTF-8"><body>'.markdown($markdown).'</body>');
        libxml_clear_errors();
        libxml_use_internal_errors($avant);

        $corps = $charge ? $dom->getElementsByTagName('body')->item(0) : null;

        if ($corps === null) {
            return $markdown;
        }

        $texte = (string) preg_replace(['/[ \t]+\n/u', '/\n{3,}/u'], ["\n", "\n\n"], self::enfants($corps));

        return trim($texte);
    }

    /** Le texte sur UNE ligne, coupe a `$longueur` (`$fin` n'est ajoute que si l'on coupe). */
    public static function apercu(?string $markdown, int $longueur, string $fin = ''): string
    {
        $ligne = trim((string) preg_replace('/\s+/u', ' ', self::depuis($markdown)));

        return mb_strlen($ligne) <= $longueur ? $ligne : rtrim(mb_substr($ligne, 0, $longueur)).$fin;
    }

    private static function enfants(DOMNode $noeud): string
    {
        $texte = '';

        foreach ($noeud->childNodes as $enfant) {
            $texte .= self::noeud($enfant);
        }

        return $texte;
    }

    private static function noeud(DOMNode $noeud): string
    {
        if ($noeud->nodeType === XML_TEXT_NODE) {
            // Hors bloc de code, un retour a la ligne de la SOURCE HTML n'est
            // pas du texte : c'est `<br>` et la fin des blocs qui en portent.
            return $noeud->parentNode?->nodeName === 'code'
                ? (string) $noeud->nodeValue
                : str_replace("\n", '', (string) $noeud->nodeValue);
        }

        if (! $noeud instanceof DOMElement) {
            return '';
        }

        return match ($noeud->nodeName) {
            'br' => "\n",
            'img' => $noeud->getAttribute('alt'),
            'iframe' => self::adresseDeLaVideo($noeud),
            'li' => self::puce($noeud).trim(self::enfants($noeud))."\n",
            'td', 'th' => self::enfants($noeud).' ',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'tr' => self::enfants($noeud)."\n",
            'ul', 'ol' => ($noeud->parentNode?->nodeName === 'li' ? "\n" : '').self::enfants($noeud)."\n",
            'p', 'div', 'pre', 'blockquote', 'table' => self::enfants($noeud)."\n\n",
            default => self::enfants($noeud),
        };
    }

    private static function puce(DOMElement $element): string
    {
        $liste = $element->parentNode;

        if (! $liste instanceof DOMElement || $liste->nodeName !== 'ol') {
            return '- ';
        }

        $rang = max(0, (int) ($liste->getAttribute('start') === '' ? 1 : $liste->getAttribute('start')));

        for ($frere = $element->previousSibling; $frere !== null; $frere = $frere->previousSibling) {
            $rang += $frere->nodeName === 'li' ? 1 : 0;
        }

        return $rang.'. ';
    }

    private static function adresseDeLaVideo(DOMElement $iframe): string
    {
        return 'https://www.youtube.com/watch?v='.basename((string) parse_url($iframe->getAttribute('src'), PHP_URL_PATH));
    }
}
