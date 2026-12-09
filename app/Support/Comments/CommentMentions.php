<?php

namespace App\Support\Comments;

use App\Models\Organization;
use App\Models\User;
use App\Support\Feed\FeedMentions;
use App\Support\Mentions\ContexteDeMention;

/**
 * TASK-1942 (demande Cyril, 09/12) — les mentions `@Prenom Nom` dans un
 * commentaire d'article ou d'entraide (demande / proposition d'aide).
 *
 * Partage avec le Flux (`FeedMentions`) le repérage d'un nom en mot entier et
 * la liste des membres actifs de l'Organization ; s'en distingue par :
 *
 * - aucune audience de Boucles, ni `@tous`, ni `@membres` : on nomme des
 *   PERSONNES, membres actifs de l'Organization de la page (décision Cyril) ;
 * - des EXCLUS : l'auteur du commentaire, l'auteur de l'article ou de
 *   l'annonce, l'auteur du commentaire parent — ils sont déjà prévenus par la
 *   notification « a commenté ». Absents du menu ; tapés quand même, ils sont
 *   ignorés sans erreur ;
 * - 10 personnes au plus (TASK-1942 C6, arbitrage Cyril 09/12 : comme le
 *   Chatloop) : au-delà, refus.
 *
 * Le texte analysé est le Markdown du commentaire, RENDU puis ramené au texte
 *
 * (un `**@Nom**` en gras reste une mention) : le menu n'autorise rien, le
 * serveur re-analyse le texte à l'enregistrement.
 */
final class CommentMentions
{
    public const MAX_PERSONNES = 10;

    public function __construct(private readonly FeedMentions $flux) {}

    /**
     * Les personnes qu'on peut nommer : membres actifs de l'Organization, hors
     * l'auteur du commentaire et les exclus.
     *
     * @param  list<string|null>  $exclus
     * @return list<array{id: string, nom: string, boucles: list<string>}>
     */
    public function mentionnables(Organization $org, User $auteur, array $exclus = []): array
    {
        $ecartes = $this->ecartes($auteur, $exclus);

        return $this->flux->utilisateursDeLOrganisation($org)
            ->reject(fn (User $u) => in_array((string) $u->id, $ecartes, true))
            ->map(fn (User $u) => ['id' => (string) $u->id, 'nom' => trim($u->publicDisplayName()), 'boucles' => []])
            ->reject(fn (array $m) => $m['nom'] === '')
            ->values()
            ->all();
    }

    /**
     * L'analyse d'un commentaire : les ids des personnes nommées, ou l'erreur.
     *
     * @param  list<string|null>  $exclus
     * @return array{personnes: list<string>, erreur: string|null}
     */
    public function analyser(string $contenu, Organization $org, User $auteur, array $exclus = []): array
    {
        $texte = FeedMentions::texte(markdown($contenu));
        $personnes = [];

        if (str_contains($texte, '@')) {
            foreach ($this->mentionnables($org, $auteur, $exclus) as $candidat) {
                if (FeedMentions::contientNom($texte, $candidat['nom'])) {
                    $personnes[] = $candidat['id'];
                }
            }
        }

        $personnes = array_values(array_unique($personnes));

        if (count($personnes) > self::MAX_PERSONNES) {
            return ['personnes' => [], 'erreur' => __('feed-post.mentions_too_many', ['max' => self::MAX_PERSONNES])];
        }

        return ['personnes' => $personnes, 'erreur' => null];
    }

    /**
     * La configuration du menu `@` de l'éditeur (lue par
     * `markdown-wysiwyg-editor.js`, même format que le Flux, sans `@tous` ni
     * `@membres` : `admin` faux, aucune Boucle animée).
     *
     * @param  list<string|null>  $exclus
     */
    public function configurationDuMenu(Organization $org, User $auteur, array $exclus = []): array
    {
        // TASK-1942 C6 — plus de liste dans la page : le menu interroge
        // l'annuaire commun (`AnnuaireDesMentions`) avec ce contexte chiffré.
        $contexte = new ContexteDeMention(
            (string) $org->id,
            (string) $auteur->id,
            ContexteDeMention::ORGANISATION,
            exclus: $this->ecartes($auteur, $exclus),
            max: self::MAX_PERSONNES,
        );

        return [
            'audience' => 'organisation',
            'source' => ['url' => route('mentions.membres', [], false), 'contexte' => $contexte->jeton()],
            'animees' => [],
            'admin' => false,
            'bouclesFixes' => [],
            'max' => self::MAX_PERSONNES,
            'jetons' => ['tous' => FeedMentions::JETON_TOUS, 'membres' => FeedMentions::JETON_MEMBRES],
            'libelles' => ['tous' => '', 'membres' => '', 'liste' => __('feed-post.mentions_list_label')] + ContexteDeMention::libelles(),
        ];
    }

    /**
     * @param  list<string|null>  $exclus
     * @return list<string>
     */
    private function ecartes(User $auteur, array $exclus): array
    {
        return array_values(array_unique(array_map('strval', array_filter([$auteur->id, ...$exclus], fn ($id) => $id !== null && $id !== ''))));
    }
}
