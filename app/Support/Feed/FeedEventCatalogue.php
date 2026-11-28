<?php

namespace App\Support\Feed;

use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\CourseAssignment;
use App\Models\CourseModule;
use App\Models\CourseQuiz;
use App\Models\Loop;
use App\Models\LoopDecision;
use App\Models\LoopEvent;
use App\Models\LoopJournalEntry;
use App\Models\LoopMarketplaceLink;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\LoopPoll;
use App\Models\LoopRoadmapItem;
use App\Models\LoopWatchItem;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;

/**
 * TASK-1752 — le registre des evenements de Flux, FAIL-CLOSED.
 *
 * ## Pourquoi un registre et pas cinq chaines eparpillees
 *
 * `feed_posts.type` n'avait qu'une valeur (`announcement`), ecrite a un seul
 * endroit et **lue nulle part** : aucun filtre, aucun affichage conditionnel.
 * La colonne etait donc libre — mais **rien ne garde l'ensemble des valeurs
 * legales** : ni contrainte, ni enum, ni validation.
 *
 * Cinq chaines dispersees dans cinq controleurs auraient produit le defaut
 * classique : une faute de frappe cree un type qui n'existe pas, la ligne
 * s'ecrit quand meme, et rien ne s'affiche parce qu'aucun libelle ne
 * correspond. Un registre refuse a l'emission.
 *
 * ## Pas de contrainte `CHECK` en base, et c'est un choix
 *
 * **SQLite ne les applique pas** : un litteral invente dans un test passerait
 * en local et rougirait en CI PostgreSQL (lecon T1749). Le registre, lui,
 * refuse sur les deux moteurs, et le dit avec un message utile.
 *
 * ## L'audience par defaut est une DECISION, pas une commodite
 *
 * `ADHESION_BOUCLE` est le seul evenement dont l'audience **depend de
 * l'objet** : `organization` si la Boucle est publique, `loop` si elle est
 * privee (arbitrage Cyril, §8.2 du CDC). C'est la transposition exacte de
 * `LoopEventService::canPublishToOrganization()` — « une Boucle privee ne
 * remonte jamais, quel que soit le rang de celui qui demande ».
 *
 * Annoncer « Marie a rejoint le Conseil de direction » a toute l'Organization
 * revelerait une appartenance que le produit n'expose nulle part. T1075 a rendu
 * la BOUCLE decouvrable — son nom, son nombre de membres, ses animateurs — pas
 * sa liste de membres.
 *
 * La creation d'une Boucle, elle, est sans risque : le catalogue la montre
 * deja a tout le monde.
 */
final class FeedEventCatalogue
{
    public const PRESENTATION_TERMINEE = 'event.presentation_completed';

    public const DEMANDE_PUBLIEE = 'event.help_request_published';

    public const PROPOSITION_PUBLIEE = 'event.service_published';

    public const ADHESION_BOUCLE = 'event.loop_joined';

    public const BOUCLE_CREEE = 'event.loop_created';

    public const EVENEMENT_CREE = 'event.loop_event_created';

    /**
     * TASK-1879 (demande Cyril, 22/11) — une veille publiee dans une Boucle.
     * Audience TOUJOURS `loop` : le contenu d'une veille n'est lisible que
     * dans la Boucle, la ligne de Flux ne le fait pas sortir.
     */
    public const VEILLE_PUBLIEE = 'event.loop_watch_item_created';

    /**
     * TASK-1879 (demande Cyril, 22/11) — meme logique que la Veille pour trois
     * faits de Boucle : un Sondage pose, un Article publie DANS la Boucle, un
     * depot de fichiers dans Dossiers. Audience TOUJOURS `loop` (membres).
     *
     * Le depot a pour objet l'ANNONCE ChatLoop (`LoopMessage` de type
     * `dossier_file`) : un depot = N fichiers, un seul fait, et l'annonce
     * porte deja noms et nombre. Un Article partage dans DEUX Boucles ne
     * produit qu'une ligne (cle d'unicite = type + objet) : la premiere.
     */
    public const SONDAGE_PUBLIE = 'event.loop_poll_created';

    public const ARTICLE_PUBLIE = 'event.loop_article_published';

    public const FICHIERS_DEPOSES = 'event.loop_dossier_files_uploaded';

    /** TASK-1879 (demande Cyril, 22/11) — Roadmap : action ajoutee (objet = l'action). */
    public const ROADMAP_ACTION_AJOUTEE = 'event.loop_roadmap_item_created';

    /**
     * Action passee « En cours » ou « Fait ». Objet = l'annonce ChatLoop du
     * deplacement : une action peut avancer plusieurs fois, chaque etape a sa ligne.
     */
    public const ROADMAP_ACTION_AVANCEE = 'event.loop_roadmap_item_moved';

    /** TASK-1879 (demande Cyril, 22/11) — Journal : entree ecrite (objet = l'entree). */
    public const JOURNAL_ENTREE_ECRITE = 'event.loop_journal_entry_created';

    /**
     * TASK-1757 §9.5, puis TASK-1809 §2 — une entraide terminee.
     *
     * Le declencheur a change : `TransactionController::partagerDansLeFlux()`
     * (opt-in par case a cocher, chemin HERITE de `confirm()`, non atteignable
     * depuis le parcours visible) existe toujours, mais le chemin COURANT est
     * desormais `EvaluationEntraide::enregistrer()` — le partage est
     * AUTOMATIQUE des que l'aide depose son evaluation, plus de case a
     * cocher. Ce registre dit ce qu'un evenement EST, pas quand il nait.
     */
    public const ENTRAIDE_TERMINEE = 'event.help_completed';

    /**
     * TASK-1911 C1 (arbitrage Cyril, 28/11) — un Article ouvert a toute
     * l'Organization (liste dans le blog, audience public/organization) a
     * UNE ligne, pour toute l'Organization, meme s'il est lie a une Boucle :
     * `ARTICLE_PUBLIE` (audience Boucle) n'est plus emis pour lui, pour ne
     * pas montrer deux fois le meme Article aux membres de cette Boucle.
     * Les articles importes par RSS (`source_guid`) n'en produisent aucune.
     */
    public const ARTICLE_PUBLIE_ORG = 'event.article_published';

    /**
     * TASK-1911 C1 — un commentaire de PREMIER niveau sur un Article (objet =
     * le commentaire : un Article commente dix fois a dix lignes). Les
     * reponses n'en produisent pas. Audience VARIABLE : celle de l'Article
     * (voir `audiencePour()`).
     */
    public const COMMENTAIRE_ARTICLE = 'event.article_commented';

    /**
     * TASK-1911 C2 — Gouvernance de la Boucle. Une Decision consignee, saisie
     * ou promue depuis un message (objet = la Decision). Les corrections,
     * remplacements et retraits n'ont pas de ligne.
     */
    public const DECISION_CONSIGNEE = 'event.loop_decision_recorded';

    /**
     * TASK-1911 C2 — un Article designe comme Manifeste de la Boucle, depuis
     * la Card (objet = l'Article). Une ligne par changement ; la creation
     * automatique du Manifeste (naissance de la Boucle) n'en a pas.
     */
    public const MANIFESTE_DESIGNE = 'event.loop_manifesto_designated';

    /**
     * TASK-1911 C3 — Formation, pour la Boucle. Un devoir publie (cree : il
     * n'a pas de brouillon) ; un QCM publie a sa PREMIERE question (arbitrage
     * Cyril, 28/11 : `release` ne fait qu'ouvrir le detail des reponses) ; un
     * module ajoute (pas les sequences). Rendus, tentatives, progression : rien.
     */
    public const DEVOIR_PUBLIE = 'event.loop_assignment_created';

    public const QCM_PUBLIE = 'event.loop_quiz_published';

    public const MODULE_AJOUTE = 'event.loop_course_module_created';

    /**
     * TASK-1911 C4 — Demande-Offre : une Offre ou une Demande mise en avant
     * dans la Boucle (objet = le lien de mise en avant). Le mot, le retrait :
     * rien. Retirer puis remettre en avant cree un nouveau lien, donc une ligne.
     */
    public const OFFRE_MISE_EN_AVANT = 'event.loop_marketplace_offer_highlighted';

    public const DEMANDE_MISE_EN_AVANT = 'event.loop_marketplace_request_highlighted';

    /**
     * TASK-1911 C5 — cycle de vie. Objet = l'annonce ChatLoop du fait (le
     * message de cloture, d'annulation, de report) : un evenement reporte
     * deux fois a deux lignes.
     *
     * - Sondage clos, avec son resultat en apercu ; pour la Boucle.
     * - Evenement annule, ou reporte (date de debut changee ; lieu ou lien
     *   changes : rien) ; audience = celle de l'Evenement (`audiencePour()`).
     */
    public const SONDAGE_CLOS = 'event.loop_poll_closed';

    public const EVENEMENT_ANNULE = 'event.loop_event_cancelled';

    public const EVENEMENT_REPORTE = 'event.loop_event_rescheduled';

    public const VISIBILITE_ORGANIZATION = 'organization';

    public const VISIBILITE_BOUCLE = 'loop';

    /**
     * Le registre. Ecrit a la main, jamais derive d'un scan.
     *
     * `object` est la classe attendue : elle sert a refuser un objet qui ne
     * correspond pas au type, defaut qu'aucun test de rendu n'attraperait.
     *
     * @return array<string, array{object: class-string, visibilite: string, libelle: string}>
     */
    public static function types(): array
    {
        return [
            self::PRESENTATION_TERMINEE => [
                'object' => User::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.presentation_completed',
            ],
            self::DEMANDE_PUBLIEE => [
                'object' => ServiceRequest::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.help_request_published',
            ],
            self::PROPOSITION_PUBLIEE => [
                'object' => Service::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.service_published',
            ],
            self::ADHESION_BOUCLE => [
                // L'objet est l'APPARTENANCE, pas la Boucle.
                //
                // DEFAUT TROUVE EN RECETTE (04/11) : avec la Boucle comme
                // objet, la contrainte unique
                // `(organization, type, object_type, object_id)` faisait que
                // SEULE LA PREMIERE personne a rejoindre chaque Boucle
                // obtenait une ligne — toutes les suivantes etaient avalees
                // en silence. Mesure : 15 adhesions reparties sur 3 Boucles
                // n'avaient produit que 3 lignes.
                //
                // Invisible aux tests, qui n'utilisaient qu'un seul arrivant
                // par Boucle. C'est la reprise sur de VRAIES donnees qui l'a
                // montre.
                'object' => LoopMember::class,
                // Defaut seulement : `audiencePour()` tranche sur la Boucle.
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_joined',
            ],
            self::BOUCLE_CREEE => [
                'object' => Loop::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.loop_created',
            ],
            self::EVENEMENT_CREE => [
                'object' => LoopEvent::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.loop_event_created',
            ],
            self::VEILLE_PUBLIEE => [
                'object' => LoopWatchItem::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_watch_item_created',
            ],
            self::SONDAGE_PUBLIE => [
                'object' => LoopPoll::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_poll_created',
            ],
            self::ARTICLE_PUBLIE => [
                'object' => BlogPost::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_article_published',
            ],
            self::FICHIERS_DEPOSES => [
                'object' => LoopMessage::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_dossier_files_uploaded',
            ],
            self::ROADMAP_ACTION_AJOUTEE => [
                'object' => LoopRoadmapItem::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_roadmap_item_created',
            ],
            self::ROADMAP_ACTION_AVANCEE => [
                'object' => LoopMessage::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_roadmap_item_moved',
            ],
            self::JOURNAL_ENTREE_ECRITE => [
                'object' => LoopJournalEntry::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_journal_entry_created',
            ],
            self::ARTICLE_PUBLIE_ORG => [
                'object' => BlogPost::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.article_published',
            ],
            self::COMMENTAIRE_ARTICLE => [
                'object' => BlogComment::class,
                // Defaut seulement : `audiencePour()` tranche sur l'Article.
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.article_commented',
            ],
            self::DECISION_CONSIGNEE => [
                'object' => LoopDecision::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_decision_recorded',
            ],
            self::MANIFESTE_DESIGNE => [
                'object' => BlogPost::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_manifesto_designated',
            ],
            self::DEVOIR_PUBLIE => [
                'object' => CourseAssignment::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_assignment_created',
            ],
            self::QCM_PUBLIE => [
                'object' => CourseQuiz::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_quiz_published',
            ],
            self::MODULE_AJOUTE => [
                'object' => CourseModule::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_course_module_created',
            ],
            self::OFFRE_MISE_EN_AVANT => [
                'object' => LoopMarketplaceLink::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_marketplace_offer_highlighted',
            ],
            self::DEMANDE_MISE_EN_AVANT => [
                'object' => LoopMarketplaceLink::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_marketplace_request_highlighted',
            ],
            self::SONDAGE_CLOS => [
                'object' => LoopMessage::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_poll_closed',
            ],
            self::EVENEMENT_ANNULE => [
                'object' => LoopMessage::class,
                // Defaut seulement : `audiencePour()` suit l'Evenement.
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_event_cancelled',
            ],
            self::EVENEMENT_REPORTE => [
                'object' => LoopMessage::class,
                'visibilite' => self::VISIBILITE_BOUCLE,
                'libelle' => 'feed.events.loop_event_rescheduled',
            ],
            self::ENTRAIDE_TERMINEE => [
                'object' => Transaction::class,
                'visibilite' => self::VISIBILITE_ORGANIZATION,
                'libelle' => 'feed.events.help_completed',
            ],
        ];
    }

    /** @return list<string> */
    public static function clefs(): array
    {
        return array_keys(self::types());
    }

    public static function connait(string $type): bool
    {
        return array_key_exists($type, self::types());
    }

    public static function classeAttendue(string $type): ?string
    {
        return self::types()[$type]['object'] ?? null;
    }

    public static function libelle(string $type): ?string
    {
        return self::types()[$type]['libelle'] ?? null;
    }

    /**
     * Le libelle COURT d'un type, SANS parametre — pour une case a cocher,
     * un filtre, un intitule de colonne. `libelle()` rend la PHRASE complete
     * (« :name a rejoint la Boucle :object »), inutilisable ici : il n'y a ni
     * acteur ni objet a cette echelle, juste le TYPE lui-meme.
     *
     * Les clefs vivent sous `admin.feed_replay_source_*`, partagees avec
     * `FeedHistoryReplay` : la commande Artisan et la page SuperAdmin disent
     * le meme mot pour le meme type.
     */
    public static function libelleCourt(string $type): string
    {
        $courts = [
            self::BOUCLE_CREEE => 'loops_created',
            self::ADHESION_BOUCLE => 'memberships',
            self::PROPOSITION_PUBLIEE => 'services',
            self::DEMANDE_PUBLIEE => 'requests',
            self::EVENEMENT_CREE => 'events',
            self::PRESENTATION_TERMINEE => 'presentations',
        ];

        return __('admin.feed_replay_source_'.($courts[$type] ?? $type));
    }

    /**
     * L'audience d'un evenement, objet en main.
     *
     * Un seul type a une audience VARIABLE — l'adhesion a une Boucle. Pour
     * tous les autres, le registre tranche a lui seul.
     *
     * La question est posee a `Loop::isPublic()` — l'autorite du modele — et
     * non a `visibility === 'public'` recopie ici : `loops.visibility` vaut
     * `public` ou `private`, et re-deriver la regle finirait par diverger
     * d'elle (lecon payee sur un test qui re-derivait la condition d'une vue).
     *
     * Si la Boucle manque, on retombe sur la restriction — **fail-closed** :
     * dans le doute, on montre moins, jamais plus.
     */
    public static function audiencePour(string $type, mixed $objet = null, ?Loop $boucle = null): string
    {
        if ($type === self::COMMENTAIRE_ARTICLE) {
            // TASK-1911 C1 — l'audience de l'Article commente. Article
            // introuvable : la restriction (fail-closed).
            $article = $objet instanceof BlogComment
                ? BlogPost::withoutGlobalScopes()->find($objet->blog_post_id)
                : null;

            return $article?->estOuvertALOrganisation() === true
                ? self::VISIBILITE_ORGANIZATION
                : self::VISIBILITE_BOUCLE;
        }

        if ($type === self::EVENEMENT_ANNULE || $type === self::EVENEMENT_REPORTE) {
            // TASK-1911 C5 — l'audience de l'Evenement annonce, comme sa ligne
            // « cree ». Evenement introuvable : la restriction (fail-closed).
            $evenement = $objet instanceof LoopMessage
                ? LoopEvent::withoutGlobalScopes()->find($objet->metadata['event_id'] ?? null)
                : null;

            return $evenement?->visibility === LoopEvent::VISIBILITY_ORGANIZATION
                ? self::VISIBILITE_ORGANIZATION
                : self::VISIBILITE_BOUCLE;
        }

        if ($type !== self::ADHESION_BOUCLE) {
            return self::types()[$type]['visibilite'] ?? self::VISIBILITE_BOUCLE;
        }

        // La Boucle est fournie a part : depuis que l'objet est
        // l'appartenance, elle ne peut plus etre deduite de `$objet`.
        $boucle ??= $objet instanceof LoopMember
            ? Loop::withoutGlobalScopes()->find($objet->loop_id)
            : null;

        if (! $boucle instanceof Loop) {
            return self::VISIBILITE_BOUCLE;
        }

        return $boucle->isPublic()
            ? self::VISIBILITE_ORGANIZATION
            : self::VISIBILITE_BOUCLE;
    }
}
