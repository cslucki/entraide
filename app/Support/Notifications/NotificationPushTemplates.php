<?php

namespace App\Support\Notifications;

use Illuminate\Support\Facades\Lang;

/**
 * TASK-1921 — le catalogue des MODELES de Push.
 *
 * C'est ce que la page SuperAdmin « Template notification système » liste, ce
 * que la migration seme dans `system_notification_templates`, et ce qu'un
 * modele a le droit de dire.
 *
 * ## Un slug
 *
 * Une cle de {@see NotificationCatalogue}, ou une de ses VARIANTES quand le
 * meme fait se dit autrement selon son objet : mention de tous, commentaire sur
 * une demande ou sur une proposition, un seul fichier. Chaque slug pointe vers
 * son texte dans `notifications.push_named` (TASK-1920) : le fichier de langue
 * reste la SOURCE des textes par defaut, et le filet de secours quand un modele
 * est desactive ou absent.
 *
 * ## Les variables
 *
 * En base, la syntaxe est celle des emails systeme : `{{ prenom }}`. Une
 * variable n'est PERMISE que si l'envoi sait la remplir pour ce slug
 * ({@see self::variablesPermises()}). Sans cette borne, un `{{ boucle }}` ajoute
 * a un message prive ferait retomber le Push, en silence, sur le texte
 * generique.
 */
final class NotificationPushTemplates
{
    public const LOCALES = ['fr', 'en'];

    /** Nom d'une variable en base => son nom dans les fichiers de langue. */
    public const VARIABLES = [
        'prenom' => 'prenom',
        'boucle' => 'loop',
        'nombre' => 'count',
        'apercu' => 'preview',
        'reaction' => 'reaction',
    ];

    /**
     * TASK-1931 C3 — les modeles dont le texte peut porter un APERCU du contenu
     * (decision D1 de Cyril, 30/11 : nom, avatar et apercu autorises). Les
     * autres ne le peuvent pas : l'apercu n'y a pas de source.
     */
    public const SLUGS_AVEC_APERCU = [
        // TASK-1931 C5 — « Cyril a reagi 👍 a "..." » : l'apercu du message ET la reaction.
        'conversation.private.reaction',
        'loop.reaction.created',
        'feed.post_reaction.created',
        // TASK-1931 C2 — le debut du message prive (ou « Photo », « Message vocal »).
        'conversation.private.received',
        'conversation.private.received.grouped',
        'loop.mention.created',
        'loop.mention.created.all',
        'loop.help_request.created',
        'loop.event.created',
        'loop.poll.created',
        'loop.article.published',
        'loop.dossier_file.uploaded',
        'loop.dossier_file.uploaded.one',
        'loop.roadmap_item.created',
        'loop.roadmap_item.moved',
        'loop.journal_entry.created',
        'loop.watch_item.created',
        // Les commentaires et l'annonce du Flux : le debut du commentaire.
        'blog.comment.created',
        'entraide.comment.created.request',
        'entraide.comment.created.service',
        'feed.post_comment.created',
        'feed.post_mention.created',
        // TASK-1942 — mention dans un commentaire : le debut du commentaire.
        'blog.comment_mention.created',
        'entraide.comment_mention.created',
        'feed.comment_mention.created',
    ];

    /** TASK-1931 C5 — les modeles dont le texte peut porter la reaction (l'emoji). */
    public const SLUGS_AVEC_REACTION = [
        'conversation.private.reaction',
        'loop.reaction.created',
        'feed.post_reaction.created',
    ];

    /**
     * TASK-1931 C3 bis — les faits de Boucle qui se REGROUPENT (decision D4) :
     * a partir de deux non lus de la meme cle dans la meme Boucle, un seul Push
     * dit « 3 nouveautes » au lieu d'effacer le precedent sans le dire. Les
     * demandes d'aide et les evenements, eux, s'empilent ; une mention est
     * deja un fait distinct.
     */
    public const CLES_QUI_SE_REGROUPENT = [
        'conversation.private.received',
        'loop.poll.created',
        'loop.article.published',
        'loop.dossier_file.uploaded',
        'loop.roadmap_item.created',
        'loop.roadmap_item.moved',
        'loop.journal_entry.created',
        'loop.watch_item.created',
    ];

    /** Le slug du modele « regroupe » d'une cle : `loop.poll.created.grouped`. */
    public const SUFFIXE_REGROUPE = '.grouped';

    /** Les objets d'ou l'envoi sait remonter a une Boucle. */
    public const OBJETS_DE_BOUCLE = [
        NotificationCatalogue::OBJECT_LOOP,
        NotificationCatalogue::OBJECT_LOOP_INVITATION,
        NotificationCatalogue::OBJECT_LOOP_JOIN_REQUEST,
        NotificationCatalogue::OBJECT_LOOP_MESSAGE,
    ];

    /** Le seul slug dont le texte porte un nombre de fichiers. */
    public const SLUG_PLUSIEURS_FICHIERS = 'loop.dossier_file.uploaded';

    /**
     * slug => variante de `notifications.push_named`, dans l'ordre d'affichage :
     * messagerie privee, Boucle, Entraide, Articles, Flux.
     */
    private const SLUGS = [
        'conversation.private.received' => 'conversation_private_received',
        // TASK-1931 C2 — « 3 nouveaux messages » : une seule notification par conversation.
        'conversation.private.received.grouped' => 'conversation_private_grouped',
        // TASK-1931 C5 (decision D3) — on a reagi a mon message.
        'conversation.private.reaction' => 'conversation_private_reaction',

        'loop.mention.created' => 'loop_mention_created',
        'loop.mention.created.all' => 'loop_mention_all_created',
        'loop.invitation' => 'loop_invitation',
        'loop.member_added' => 'loop_member_added',
        'loop.join_request.accepted' => 'loop_join_request_accepted',
        // TASK-1931 C6 (decision D5) — les Push ouverts la ou une action est attendue.
        'loop.join_request.created' => 'loop_join_request_created',
        'loop.help_request.relay_pending' => 'loop_help_request_relay_pending',
        'loop.help_request.created' => 'loop_help_request_created',
        'loop.event.created' => 'loop_event_created',
        'loop.poll.created' => 'loop_poll_created',
        'loop.article.published' => 'loop_article_published',
        'loop.dossier_file.uploaded' => 'loop_dossier_file_uploaded',
        'loop.dossier_file.uploaded.one' => 'loop_dossier_file_uploaded',
        'loop.roadmap_item.created' => 'loop_roadmap_item_created',
        'loop.roadmap_item.moved' => 'loop_roadmap_item_moved',
        'loop.journal_entry.created' => 'loop_journal_entry_created',
        'loop.watch_item.created' => 'loop_watch_item_created',
        'loop.reaction.created' => 'loop_reaction_created',

        // TASK-1931 C3 bis — « 3 nouveautes dans la Boucle » : un seul texte, sept slugs.
        'loop.poll.created.grouped' => 'loop_activity_grouped',
        'loop.article.published.grouped' => 'loop_activity_grouped',
        'loop.dossier_file.uploaded.grouped' => 'loop_activity_grouped',
        'loop.roadmap_item.created.grouped' => 'loop_activity_grouped',
        'loop.roadmap_item.moved.grouped' => 'loop_activity_grouped',
        'loop.journal_entry.created.grouped' => 'loop_activity_grouped',
        'loop.watch_item.created.grouped' => 'loop_activity_grouped',

        'transaction.proposal_created' => 'transaction_proposal_created',
        'transaction.proposal_created.service' => 'transaction_proposal_created_service',
        'entraide.comment.created.request' => 'entraide_comment_created_request',
        'entraide.comment.created.service' => 'entraide_comment_created_service',

        'blog.comment.created' => 'blog_comment_created',
        'blog.co_author.added' => 'blog_co_author_added',
        'blog.todo.assigned' => 'blog_todo_assigned',

        'feed.post_comment.created' => 'feed_post_comment_created',
        'feed.post_mention.created' => 'feed_post_mention_created',

        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog.comment_mention.created' => 'blog_comment_mention_created',
        'entraide.comment_mention.created' => 'entraide_comment_mention_created',
        'feed.comment_mention.created' => 'feed_comment_mention_created',
        // TASK-1950 C10 — mention dans le texte d'un article.
        'blog.post_mention.created' => 'blog_post_mention_created',
        'feed.post_reaction.created' => 'feed_post_reaction_created',
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::SLUGS);
    }

    public static function has(string $slug): bool
    {
        return array_key_exists($slug, self::SLUGS);
    }

    /** La cle du catalogue dont le slug est la variante (ou le slug lui-meme). */
    public static function cleDuCatalogue(string $slug): string
    {
        if (NotificationCatalogue::has($slug)) {
            return $slug;
        }

        return substr($slug, 0, (int) strrpos($slug, '.'));
    }

    public static function cheminDeLangue(string $slug): string
    {
        return 'notifications.push_named.'.self::SLUGS[$slug];
    }

    /**
     * Le contexte d'envoi : `conversation`, `loop`, `entraide`, `blog` ou
     * `feed`. Deduit de la cle, jamais stocke : il ne peut pas diverger.
     */
    public static function contexte(string $slug): string
    {
        return match (strtok(self::cleDuCatalogue($slug), '.')) {
            'conversation' => 'conversation',
            'transaction', 'entraide' => 'entraide',
            'blog' => 'blog',
            'feed' => 'feed',
            default => 'loop',
        };
    }

    /** Le catalogue envoie-t-il un Push pour ce slug ? (non pour la tache d'article). */
    public static function pushOuvert(string $slug): bool
    {
        return NotificationCatalogue::allowsChannel(self::cleDuCatalogue($slug), NotificationCatalogue::CHANNEL_WEB_PUSH);
    }

    /** @return list<string> */
    public static function variablesPermises(string $slug): array
    {
        $variables = ['prenom'];

        if (in_array(NotificationCatalogue::objectTypeFor(self::cleDuCatalogue($slug)), self::OBJETS_DE_BOUCLE, true)) {
            $variables[] = 'boucle';
        }

        if ($slug === self::SLUG_PLUSIEURS_FICHIERS || self::estRegroupe($slug)) {
            $variables[] = 'nombre';
        }

        if (in_array($slug, self::SLUGS_AVEC_APERCU, true)) {
            $variables[] = 'apercu';
        }

        if (in_array($slug, self::SLUGS_AVEC_REACTION, true)) {
            $variables[] = 'reaction';
        }

        return $variables;
    }

    public static function estRegroupe(string $slug): bool
    {
        return str_ends_with($slug, self::SUFFIXE_REGROUPE);
    }

    /**
     * Le texte par defaut d'un slug, lu dans le fichier de langue et ecrit
     * avec la syntaxe de la base.
     *
     * @return array{title: string, body: string}
     */
    public static function texteParDefaut(string $slug, string $locale): array
    {
        $chemin = self::cheminDeLangue($slug);
        $corps = (string) Lang::get($chemin.'.body', [], $locale);

        // Le nombre de fichiers est une PLURALISATION dans le fichier de
        // langue ; en base, chaque branche devient son propre modele.
        if (Lang::has($chemin.'.body_count', $locale)) {
            $corps = $slug === self::SLUG_PLUSIEURS_FICHIERS || self::estRegroupe($slug)
                ? trans_choice($chemin.'.body_count', 2, ['count' => ':count'], $locale)
                : trans_choice($chemin.'.body_count', 1, ['count' => ':count'], $locale);
        }

        return [
            'title' => self::versLaBase((string) Lang::get($chemin.'.title', [], $locale)),
            'body' => self::versLaBase($corps),
        ];
    }

    /**
     * Le texte de REPLI, sans acteur nommable : celui d'avant TASK-1920, qui
     * nomme la Boucle en corps quand l'envoi la connait.
     *
     * @return array{title: string, body: string}
     */
    public static function texteDeRepli(string $cle, string $locale, ?string $boucle): array
    {
        $suffixe = str_replace('.', '_', $cle);
        $titre = 'notifications.push_title.'.$suffixe;
        $corps = 'notifications.push_body.'.$suffixe;

        return [
            'title' => Lang::has($titre, $locale) ? __($titre, [], $locale) : __('notifications.push_title_fallback', [], $locale),
            'body' => $boucle ?? (Lang::has($corps, $locale) ? __($corps, [], $locale) : __('notifications.push_body_generic', [], $locale)),
        ];
    }

    /** @return list<string> */
    public static function variablesDuTexte(string $texte): array
    {
        preg_match_all('/\{\{\s*([A-Za-z_]+)\s*\}\}/', $texte, $trouvees);

        return array_values(array_unique($trouvees[1]));
    }

    /**
     * Remplace les variables d'un texte de la base. Rend `null` si l'une
     * d'elles n'a pas de valeur : jamais un texte a moitie rempli.
     *
     * @param  array<string, string|null>  $valeurs
     */
    public static function remplir(string $texte, array $valeurs): ?string
    {
        $remplacements = [];

        foreach (self::variablesDuTexte($texte) as $variable) {
            $valeur = $valeurs[$variable] ?? null;

            if ($valeur === null || $valeur === '') {
                return null;
            }

            $remplacements[$variable] = $valeur;
        }

        return (string) preg_replace_callback(
            '/\{\{\s*([A-Za-z_]+)\s*\}\}/',
            fn (array $m): string => $remplacements[$m[1]],
            $texte,
        );
    }

    /** Valeurs de demonstration de l'apercu et de « Tout voir ». */
    public static function exemples(string $locale): array
    {
        return [
            'prenom' => 'Patrick',
            'boucle' => __('admin.system_notification_example_loop', [], $locale),
            'nombre' => '3',
            'apercu' => __('admin.system_notification_example_preview', [], $locale),
            'reaction' => '👍',
        ];
    }

    private static function versLaBase(string $texte): string
    {
        $remplacements = [];

        foreach (self::VARIABLES as $base => $langue) {
            $remplacements[':'.$langue] = '{{ '.$base.' }}';
        }

        return strtr($texte, $remplacements);
    }
}
