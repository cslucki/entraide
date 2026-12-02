<?php

namespace Tests\Concerns;

/**
 * TASK-1922 — le texte attendu APRÈS la reprise des guillemets
 * (`2026_11_30_260000`).
 *
 * Les reprises de l'étape 2 et la création de l'étape 3 figent leurs textes
 * avec des espaces ordinaires autour de « » ; le catalogue et une base neuve
 * portent, eux, les espaces insécables posées ensuite. Seul le français est
 * concerné.
 */
trait AppliqueLesGuillemetsInsecables1922
{
    protected function apresGuillemets(string $texte, string $locale, bool $objet = false): string
    {
        if ($locale !== 'fr') {
            return $texte;
        }

        $reprise = require database_path('migrations/2026_11_30_260000_espaces_insecables_guillemets_gabarits_email.php');

        return $objet ? $reprise::objetApres($texte) : $reprise::corpsApres($texte);
    }
}
