<?php

namespace App\Support\Mentions;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * TASK-1942 C6 (demande Cyril, 09/12) — QUI on peut mentionner, depuis quel
 * éditeur. Rédigé par le SERVEUR au rendu de la page, puis CHIFFRÉ dans la
 * configuration du menu : le navigateur le renvoie tel quel à
 * `MentionController`, sans pouvoir le lire ni le modifier. C'est ce qui
 * permet un point d'accès UNIQUE sans qu'un client choisisse son Organization,
 * ses Boucles ou ses exclus.
 *
 * - `organisation` : les membres actifs de l'Organization (articles, entraide,
 *   annonce « toute l'Organization ») ;
 * - `boucles` : les membres actifs des Boucles COCHÉES par le client, parmi
 *   `$boucles` (annonce du Flux) ; le Chatloop y viendra avec sa seule Boucle.
 */
final class ContexteDeMention
{
    public const ORGANISATION = 'organisation';

    public const BOUCLES = 'boucles';

    /**
     * @param  list<string>  $boucles  les Boucles AUTORISÉES (mode `boucles`)
     * @param  list<string>  $exclus  jamais proposés (auteur, auteur de l'article…)
     */
    public function __construct(
        public readonly string $organisationId,
        public readonly string $utilisateurId,
        public readonly string $mode,
        public readonly array $boucles = [],
        public readonly array $exclus = [],
        public readonly int $max = 10,
    ) {}

    public function jeton(): string
    {
        return Crypt::encryptString(json_encode([
            'o' => $this->organisationId,
            'u' => $this->utilisateurId,
            'm' => $this->mode,
            'b' => array_values($this->boucles),
            'x' => array_values($this->exclus),
            'n' => $this->max,
        ]));
    }

    public static function depuisJeton(string $jeton): ?self
    {
        try {
            $d = json_decode(Crypt::decryptString($jeton), true, 4, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($d) || ! in_array($d['m'] ?? null, [self::ORGANISATION, self::BOUCLES], true)) {
            return null;
        }

        return new self(
            (string) ($d['o'] ?? ''),
            (string) ($d['u'] ?? ''),
            $d['m'],
            array_values(array_map('strval', (array) ($d['b'] ?? []))),
            array_values(array_map('strval', (array) ($d['x'] ?? []))),
            (int) ($d['n'] ?? 10),
        );
    }

    /**
     * Les libellés du bouton et du pop-up, communs à tous les menus.
     *
     * @return array<string, string>
     */
    public static function libelles(): array
    {
        return [
            'bouton' => __('mentions.bouton'),
            'bouton_court' => __('mentions.bouton_court'),
            'titre' => __('mentions.titre'),
            'recherche' => __('mentions.recherche'),
            'aide_recherche' => __('mentions.aide_recherche'),
            'valider' => __('mentions.valider'),
            'annuler' => __('mentions.annuler'),
            'vide' => __('mentions.vide'),
            'plus' => __('mentions.plus'),
            'limite' => __('mentions.limite'),
            'compteur' => __('mentions.compteur'),
        ];
    }
}
