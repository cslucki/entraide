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
 *
 * TASK-1930 — puis le tutoiement : quand une reprise de T1930 part
 * EXACTEMENT de ce texte, le catalogue et une base neuve portent son texte
 * d'arrivée. Les tests de T1922 continuent ainsi de vérifier toute la chaîne
 * (T1922 → guillemets → tutoiement), comme T1923 l'a fait pour la newsletter.
 */
trait AppliqueLesGuillemetsInsecables1922
{
    /** Les reprises de T1930, dans l'ordre où elles passent. */
    private const TUTOIEMENT_1930 = [
        'migrations/2026_12_02_140000_tutoyer_les_emails_entraide_et_echanges.php',
        'migrations/2026_12_02_150000_tutoyer_les_emails_boucles_flux_blog.php',
        'migrations/2026_12_02_160000_tutoyer_les_emails_compte_invitations_newsletter.php',
    ];

    protected function apresGuillemets(string $texte, string $locale, bool $objet = false): string
    {
        if ($locale !== 'fr') {
            return $texte;
        }

        $reprise = require database_path('migrations/2026_11_30_260000_espaces_insecables_guillemets_gabarits_email.php');

        return $this->apresTutoiement1930($objet ? $reprise::objetApres($texte) : $reprise::corpsApres($texte), $objet);
    }

    protected function apresTutoiement1930(string $texte, bool $objet = false): string
    {
        foreach (self::TUTOIEMENT_1930 as $fichier) {
            foreach ((require database_path($fichier))::reprises() as $reprise) {
                if ($texte === $reprise[$objet ? 'avant_subject' : 'avant_content']) {
                    $texte = $reprise[$objet ? 'apres_subject' : 'apres_content'];
                    break;
                }
            }
        }

        return $texte;
    }
}
