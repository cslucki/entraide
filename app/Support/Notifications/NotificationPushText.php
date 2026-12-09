<?php

namespace App\Support\Notifications;

use App\Models\MemberNotification;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SystemNotificationTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Lang;

/**
 * TASK-1920 — le titre et le corps d'un Push, facon WhatsApp.
 *
 * ## La regle (arbitrage de Cyril, 28/11)
 *
 * Elle REMPLACE celle du CDC notifications §6.4 (« aucun nom de personne,
 * aucun extrait, pas de nom de Boucle privee »), reappliquee par T1744,
 * T1751, T1772, T1786, T1802, T1810 et T1885 :
 *
 * 1. le PRENOM de la personne a l'origine du fait apparait ;
 * 2. le NOM de la Boucle apparait toujours, meme privee — comme le nom d'un
 *    groupe WhatsApp ;
 * 3. AUCUN contenu : ni extrait de message ou de commentaire, ni titre
 *    (article, demande, sondage, evenement, tache), ni nom de fichier. Un
 *    NOMBRE est permis (« 3 fichiers ») ;
 * 4. aucun reglage par membre : masquer le contenu sur l'ecran verrouille
 *    reste le role d'Android et d'iOS (« Apercus : si deverrouille »).
 *
 * ## Le mecanisme
 *
 * Les textes nommes vivent dans `notifications.push_named.<variante>` et ne
 * peuvent porter QUE les variables de {@see self::VARIABLES_PERMISES} — une
 * garde de test l'impose, pour qu'un `:titre` ne s'y glisse jamais.
 *
 * Si une variable demandee manque — acteur absent (fait systeme, decideur
 * d'une autre Organization), compte desactive, Boucle introuvable — le Push
 * retombe ENTIEREMENT sur le texte generique (`push_title` / `push_body`) :
 * jamais un prenom vide, jamais un texte a moitie rempli.
 *
 * ## D'ou vient le texte (TASK-1921)
 *
 * Le SuperAdmin peut modifier les textes (« Template notification système »,
 * table `system_notification_templates`). L'envoi lit, dans cet ordre, le
 * premier qui sait se remplir :
 *
 * 1. le modele ACTIF de l'Organization de la notification ;
 * 2. le modele ACTIF Global ;
 * 3. le texte du fichier de langue (`push_named`) ;
 * 4. le texte generique.
 *
 * Le slug d'un modele est la cle du catalogue, ou sa variante
 * ({@see NotificationPushTemplates}).
 *
 * ## Pourquoi `DB::table`
 *
 * Ce code tourne dans un WORKER : il n'y a pas de `current_organization`, et
 * `BelongsToOrganizationScope` rendrait les objets introuvables EN SILENCE
 * (fail-closed). Les lectures passent donc par `DB::table` et sont bornees a
 * la main par `organization_id`, comme `NotificationTargetResolver` depuis
 * T1720.
 */
final class NotificationPushText
{
    /** Les seules variables qu'un texte de Push peut porter (regle 3). */
    public const VARIABLES_PERMISES = ['prenom', 'loop', 'count', 'preview', 'reaction'];

    /** L'apercu d'un contenu : assez pour dire de quoi il s'agit, bien en dessous des 255 caracteres du corps. */
    private const LONGUEUR_APERCU = 90;

    /** Un nom tres long ne doit pas pousser l'action hors de l'ecran. */
    private const LONGUEUR_PRENOM = 40;

    private const LONGUEUR_BOUCLE = 60;

    /** Combien de faits non lus se regroupent dans ce Push (TASK-1931 C3 bis) ; `null` hors regroupement. */
    private ?int $regroupes = null;

    /**
     * TASK-1942 Q, R — le nombre d'autres Boucles d'un meme envoi, par
     * notification : `nomDeBoucle()` est appele plusieurs fois par texte.
     *
     * @var array<string, int>
     */
    private array $autresBoucles = [];

    /** Au-dela, un fait non lu est trop ancien pour etre « une nouveaute » de plus. */
    private const FENETRE_REGROUPEMENT_HEURES = 24;

    /**
     * @return array{title: string, body: string}
     */
    public function pour(MemberNotification $notification): array
    {
        $this->regroupes = null;
        $slug = $this->slugRegroupe($notification) ?? $this->slug($notification);

        if ($slug !== null) {
            $texte = $this->depuisLaBase($notification, $slug) ?? $this->depuisLaLangue($notification, $slug);

            if ($texte !== null) {
                return $texte;
            }
        }

        return $this->generique($notification);
    }

    /**
     * Le texte generique : celui d'avant T1920, a une difference pres — le
     * corps nomme desormais la Boucle meme privee (regle 2).
     *
     * @return array{title: string, body: string}
     */
    private function generique(MemberNotification $notification): array
    {
        return NotificationPushTemplates::texteDeRepli(
            (string) $notification->notification_key,
            app()->getLocale(),
            $this->nomDeBoucle($notification),
        );
    }

    /**
     * TASK-1921 — le modele modifie depuis le SuperAdmin : celui de
     * l'Organization s'il est actif, sinon le Global actif.
     *
     * @return array{title: string, body: string}|null
     */
    private function depuisLaBase(MemberNotification $notification, string $slug): ?array
    {
        $modele = SystemNotificationTemplate::query()
            ->where('slug', $slug)
            ->where('locale', app()->getLocale())
            ->where('enabled', true)
            ->where(fn ($requete) => $requete
                ->whereNull('organization_id')
                ->orWhere('organization_id', $notification->organization_id))
            ->orderByRaw('CASE WHEN organization_id IS NULL THEN 1 ELSE 0 END')
            ->first(['title', 'body']);

        if ($modele === null) {
            return null;
        }

        $variables = NotificationPushTemplates::variablesDuTexte($modele->title.' '.$modele->body);
        $valeurs = [];

        foreach ($variables as $variable) {
            $valeurs[$variable] = $this->valeur($notification, $variable);
        }

        $titre = NotificationPushTemplates::remplir((string) $modele->title, $valeurs);
        $corps = NotificationPushTemplates::remplir((string) $modele->body, $valeurs);

        return $titre === null || $corps === null ? null : ['title' => $titre, 'body' => $corps];
    }

    private function valeur(MemberNotification $notification, string $variable): ?string
    {
        return match ($variable) {
            'prenom' => $this->prenomDeLActeur($notification),
            'boucle' => $this->nomDeBoucle($notification),
            'nombre' => ($nombre = $this->regroupes ?? $this->nombreDeFichiers($notification)) === null ? null : (string) $nombre,
            'apercu' => $this->apercu($notification),
            'reaction' => $this->emojiDeLaReaction($notification),
            default => null,
        };
    }

    /**
     * Le texte du fichier de langue (TASK-1920) : le repli quand aucun modele
     * actif n'existe en base.
     *
     * @return array{title: string, body: string}|null
     */
    private function depuisLaLangue(MemberNotification $notification, string $slug): ?array
    {
        $chemin = NotificationPushTemplates::cheminDeLangue($slug);

        if (! Lang::has($chemin.'.title') || ! Lang::has($chemin.'.body')) {
            return null;
        }

        // Les modeles BRUTS, variables non remplacees : ils disent ce qu'il faut
        // aller chercher, et rien n'est lu que le texte ne demande.
        $modeles = (string) Lang::get($chemin.'.title').' '.(string) Lang::get($chemin.'.body');
        $variables = [];

        if (str_contains($modeles, ':prenom')) {
            $prenom = $this->prenomDeLActeur($notification);

            if ($prenom === null) {
                return null;
            }

            $variables['prenom'] = $prenom;
        }

        if (str_contains($modeles, ':loop')) {
            $boucle = $this->nomDeBoucle($notification);

            if ($boucle === null) {
                return null;
            }

            $variables['loop'] = $boucle;
        }

        if (str_contains($modeles, ':preview')) {
            $apercu = $this->apercu($notification);

            if ($apercu === null) {
                return null;
            }

            $variables['preview'] = $apercu;
        }

        if (str_contains($modeles, ':reaction')) {
            $emoji = $this->emojiDeLaReaction($notification);

            if ($emoji === null) {
                return null;
            }

            $variables['reaction'] = $emoji;
        }

        $nombre = Lang::has($chemin.'.body_count') ? ($this->regroupes ?? $this->nombreDeFichiers($notification)) : null;

        return [
            'title' => __($chemin.'.title', $variables),
            'body' => $nombre !== null
                ? trans_choice($chemin.'.body_count', $nombre, $variables + ['count' => $nombre])
                : __($chemin.'.body', $variables),
        ];
    }

    /**
     * TASK-1931 C3 bis — le slug « regroupe » quand AU MOINS DEUX faits de la
     * meme cle, dans la meme Boucle, attendent d'etre lus : le Push dit « 3
     * nouveautes » au lieu d'effacer le precedent sans le dire (decision D4).
     *
     * Le compte ne regarde que les faits non lus de la derniere journee, du
     * meme destinataire et de la meme organisation. Rend `null` quand rien ne
     * se regroupe, et le texte normal part.
     */
    private function slugRegroupe(MemberNotification $notification): ?string
    {
        $cle = (string) $notification->notification_key;

        if (! in_array($cle, NotificationPushTemplates::CLES_QUI_SE_REGROUPENT, true) || $notification->object_id === null) {
            return null;
        }

        $nombre = (int) DB::table('member_notifications')
            ->where('organization_id', $notification->organization_id)
            ->where('recipient_id', $notification->recipient_id)
            ->where('notification_key', $cle)
            ->where('object_id', $notification->object_id)
            ->whereNull('read_at')
            ->where('created_at', '>=', now()->subHours(self::FENETRE_REGROUPEMENT_HEURES))
            ->count();

        if ($nombre < 2) {
            return null;
        }

        $this->regroupes = $nombre;

        return $cle.NotificationPushTemplates::SUFFIXE_REGROUPE;
    }

    /**
     * Le slug du modele : la cle du catalogue, sauf quand le meme fait se dit
     * autrement selon son objet ({@see NotificationPushTemplates}).
     */
    private function slug(MemberNotification $notification): ?string
    {
        $cle = (string) $notification->notification_key;

        $slug = match ($cle) {
            // TASK-1797 — une mention collective ne vous a pas nommement
            // appele : meme doctrine que `keys_named.loop_mention_all_created`.
            NotificationCatalogue::LOOP_MENTION_CREATED => $this->estUneMentionCollective($notification)
                ? $cle.'.all'
                : $cle,

            // « votre demande d'aide » ou « votre proposition d'aide » : lu sur
            // l'annonce commentee, jamais suppose.
            NotificationCatalogue::ENTRAIDE_COMMENT_CREATED => match ($this->typeDAnnonceCommentee($notification)) {
                'request' => $cle.'.request',
                'service' => $cle.'.service',
                default => null,
            },

            // Repondre a une DEMANDE, c'est offrir son aide ; repondre a une
            // PROPOSITION, c'est en demander. « Patrick peut vous aider » ne
            // vaut que pour la premiere.
            NotificationCatalogue::TRANSACTION_PROPOSAL_CREATED => match ($this->typeDAnnonceDeLEchange($notification)) {
                'request' => $cle,
                'service' => $cle.'.service',
                default => null,
            },

            // Un seul fichier se dit autrement que plusieurs (TASK-1921 : en
            // base, chaque forme est son propre modele).
            NotificationCatalogue::LOOP_DOSSIER_FILE_UPLOADED => $this->nombreDeFichiers($notification) === 1
                ? $cle.'.one'
                : $cle,

            default => $cle,
        };

        return $slug !== null && NotificationPushTemplates::has($slug) ? $slug : null;
    }

    /**
     * Le prenom de la personne a l'origine du fait — la meme source que
     * `:prenom` dans le Centre (`first_name`, a defaut `name`). Un compte
     * desactive n'est jamais nomme, comme `User::publicDisplayName()`.
     */
    private function prenomDeLActeur(MemberNotification $notification): ?string
    {
        if ($notification->actor_id === null) {
            return null;
        }

        $acteur = DB::table('users')
            ->where('id', $notification->actor_id)
            ->first(['first_name', 'name', 'banned_at']);

        if ($acteur === null || $acteur->banned_at !== null) {
            return null;
        }

        $prenom = trim((string) $acteur->first_name);

        if ($prenom === '') {
            $prenom = trim((string) $acteur->name);
        }

        return $prenom === '' ? null : mb_strimwidth($prenom, 0, self::LONGUEUR_PRENOM, '…');
    }

    /**
     * Le nom de la Boucle concernee, publique ou privee (regle 2).
     *
     * Rend `null` des que le moindre doute existe — objet d'un autre type,
     * ligne introuvable, tenant qui ne correspond pas.
     */
    private function nomDeBoucle(MemberNotification $notification): ?string
    {
        $objetId = $notification->object_id;

        if ($objetId === null) {
            return null;
        }

        $boucleId = match ($notification->object_type) {
            NotificationCatalogue::OBJECT_LOOP => $objetId,
            NotificationCatalogue::OBJECT_LOOP_INVITATION => DB::table('loop_invitations')->where('id', $objetId)->value('loop_id'),
            NotificationCatalogue::OBJECT_LOOP_JOIN_REQUEST => DB::table('loop_join_requests')->where('id', $objetId)->value('loop_id'),
            NotificationCatalogue::OBJECT_LOOP_MESSAGE => DB::table('loop_messages')->where('id', $objetId)->value('loop_id'),
            default => null,
        };

        if ($boucleId === null) {
            return null;
        }

        $nom = trim((string) DB::table('loops')
            ->where('id', $boucleId)
            ->where('organization_id', $notification->organization_id)
            ->value('name'));

        if ($nom === '') {
            return null;
        }

        // TASK-1942 Q, R — une demande ou un article diffuse dans d'autres
        // Boucles du destinataire : « Alpha et 2 autres ». Le nom est tronque
        // AVANT, pour que la mention des autres Boucles ne soit jamais coupee.
        $boucles = app(BouclesDUnMemeEnvoi::class);

        return $boucles->libelle(
            mb_strimwidth($nom, 0, self::LONGUEUR_BOUCLE, '…'),
            $this->autresBoucles[(string) $notification->id] ??= $boucles->nombrePour($notification),
        );
    }

    /**
     * TASK-1931 C3 — l'APERCU du contenu d'un fait de Boucle : le debut du
     * message, ou le titre de la demande, de l'evenement, du sondage, de
     * l'article, de la veille, de l'action, de l'entree du Journal.
     *
     * Decision D1 de Cyril (30/11) : nom, avatar et apercu sont autorises dans
     * un Push, sans interrupteur dans BouclePro (afficher ou non une
     * notification sur l'ecran verrouille est le choix de chacun dans son
     * telephone). Cela leve la regle « aucun extrait » de TASK-1920.
     *
     * Rend `null` au moindre doute — fait d'un autre type, ligne introuvable,
     * tenant qui ne correspond pas, contenu vide — et le texte retombe alors
     * sur le repli, jamais sur un texte a moitie rempli.
     */
    private function apercu(MemberNotification $notification): ?string
    {
        $cle = (string) $notification->notification_key;

        // Les commentaires et l'annonce du Flux : l'objet est le commentaire
        // (ou l'annonce), jamais un message de Boucle.
        $table = match ($cle) {
            NotificationCatalogue::BLOG_COMMENT_CREATED => ['blog_comments', 'content'],
            NotificationCatalogue::ENTRAIDE_COMMENT_CREATED => ['entraide_comments', 'content'],
            NotificationCatalogue::FEED_POST_COMMENT_CREATED => ['feed_post_comments', 'content'],
            NotificationCatalogue::FEED_POST_MENTION_CREATED => ['feed_posts', 'content'],
            NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED => ['blog_comments', 'content'],
            NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED => ['entraide_comments', 'content'],
            NotificationCatalogue::FEED_COMMENT_MENTION_CREATED => ['feed_post_comments', 'content'],
            default => null,
        };

        if ($cle === NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED) {
            return $this->apercuDeMessagePrive($notification);
        }

        // TASK-1931 C5 — l'apercu de CE a quoi l'on a reagi.
        if ($cle === NotificationCatalogue::CONVERSATION_PRIVATE_REACTION) {
            return $this->apercuDuMessageReagi($notification);
        }

        if ($cle === NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED) {
            return $this->nettoyer($this->titreDe('loop_messages', 'body', $notification->object_id, $notification->organization_id));
        }

        if ($cle === NotificationCatalogue::FEED_POST_REACTION_CREATED) {
            return $this->nettoyer($this->titreDe('feed_posts', 'content', $notification->object_id, $notification->organization_id));
        }

        if ($table !== null) {
            return $this->nettoyer($this->titreDe($table[0], $table[1], $notification->object_id, $notification->organization_id));
        }

        // La mention porte le message lui-meme (objet) ; les autres faits de
        // Boucle portent le message de la carte dans `event_id`.
        $messageId = $cle === NotificationCatalogue::LOOP_MENTION_CREATED
            ? ($notification->object_type === NotificationCatalogue::OBJECT_LOOP_MESSAGE ? $notification->object_id : null)
            : $notification->event_id;

        if ($messageId === null) {
            return null;
        }

        $message = DB::table('loop_messages')
            ->where('id', $messageId)
            ->where('organization_id', $notification->organization_id)
            ->first(['body', 'metadata']);

        if ($message === null) {
            return null;
        }

        $donnees = $this->decoder($message->metadata);
        $organisation = $notification->organization_id;

        $texte = match ($cle) {
            NotificationCatalogue::LOOP_MENTION_CREATED => (string) $message->body,
            NotificationCatalogue::LOOP_HELP_REQUEST_CREATED => $this->titreDe('service_requests', 'title', $donnees['service_request_id'] ?? null, $organisation),
            NotificationCatalogue::LOOP_EVENT_CREATED => $this->apercuDEvenement($donnees),
            NotificationCatalogue::LOOP_POLL_CREATED => (string) ($donnees['question'] ?? ''),
            NotificationCatalogue::LOOP_ARTICLE_PUBLISHED => $this->titreDe('blog_posts', 'title', $donnees['blog_post_id'] ?? null, $organisation),
            NotificationCatalogue::LOOP_DOSSIER_FILE_UPLOADED => $this->apercuDeFichiers($donnees),
            NotificationCatalogue::LOOP_ROADMAP_ITEM_CREATED,
            NotificationCatalogue::LOOP_ROADMAP_ITEM_MOVED => $this->titreDe('loop_roadmap_items', 'title', $donnees['roadmap_item_id'] ?? null, $organisation),
            NotificationCatalogue::LOOP_JOURNAL_ENTRY_CREATED => $this->titreDe('loop_journal_entries', 'body', $donnees['journal_entry_id'] ?? null, $organisation),
            NotificationCatalogue::LOOP_WATCH_ITEM_CREATED => $this->titreDe('loop_watch_items', 'subject', $donnees['watch_item_id'] ?? null, $organisation),
            default => null,
        };

        return $this->nettoyer($texte);
    }

    /**
     * TASK-1931 C2 — le dernier message de l'EXPEDITEUR dans la conversation
     * (la notification ne garde pas l'id du message : son identifiant est un
     * uuid5). Le nouveau Push remplace l'ancien dans la meme conversation,
     * c'est le comportement de WhatsApp. Sans texte, la nature de la piece
     * jointe : « 📷 Photo », « 🎤 Message vocal », « 🎬 Vidéo », « 📎 nom ».
     */
    private function apercuDeMessagePrive(MemberNotification $notification): ?string
    {
        if ($notification->object_id === null || $notification->actor_id === null) {
            return null;
        }

        $message = DB::table('messages')
            ->where('transaction_id', $notification->object_id)
            ->where('organization_id', $notification->organization_id)
            ->where('sender_id', $notification->actor_id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first(['body', 'image_path', 'file_path', 'file_name', 'file_mime', 'voice_duration']);

        return $this->apercuDuMessage($message);
    }

    /** Le texte du message, ou la nature de sa piece jointe. */
    private function apercuDuMessage(?object $message): ?string
    {
        if ($message === null) {
            return null;
        }

        $texte = $this->nettoyer((string) $message->body);

        if ($texte !== null) {
            return $texte;
        }

        $media = match (true) {
            $message->voice_duration !== null => __('notifications.push_media_voice'),
            $message->image_path !== null => __('notifications.push_media_photo'),
            $message->file_path !== null && str_starts_with((string) $message->file_mime, 'video/') => __('notifications.push_media_video'),
            $message->file_path !== null => __('notifications.push_media_file', ['name' => (string) ($message->file_name ?: '')]),
            default => null,
        };

        return $media === null ? null : $this->nettoyer($media);
    }

    /**
     * TASK-1931 C5 — le type de reaction (et donc l'emoji) que l'ACTEUR a posee
     * sur l'objet de la notification : le message de Boucle, l'annonce du Flux,
     * ou, dans une conversation, le message le plus recemment reagi par lui.
     */
    private function emojiDeLaReaction(MemberNotification $notification): ?string
    {
        $reaction = $this->derniereReaction($notification);

        return $reaction === null ? null : (\App\Models\Reaction::emojiMap()[$reaction->reaction_type] ?? null);
    }

    private function derniereReaction(MemberNotification $notification): ?object
    {
        if ($notification->actor_id === null || $notification->object_id === null) {
            return null;
        }

        $requete = DB::table('reactions')
            ->where('organization_id', $notification->organization_id)
            ->where('user_id', $notification->actor_id);

        match ($notification->object_type) {
            NotificationCatalogue::OBJECT_LOOP_MESSAGE => $requete
                ->where('reactionable_type', \App\Models\LoopMessage::class)
                ->where('reactionable_id', $notification->object_id),
            NotificationCatalogue::OBJECT_FEED_POST => $requete
                ->where('reactionable_type', \App\Models\FeedPost::class)
                ->where('reactionable_id', $notification->object_id),
            NotificationCatalogue::OBJECT_TRANSACTION => $requete
                ->where('reactionable_type', \App\Models\Message::class)
                ->whereIn('reactionable_id', DB::table('messages')->where('transaction_id', $notification->object_id)->select('id')),
            default => $requete->whereRaw('1 = 0'),
        };

        return $requete->orderByDesc('created_at')->orderByDesc('id')->first(['reaction_type', 'reactionable_id']);
    }

    /** Dans une conversation : le message auquel l'acteur a reagi en dernier. */
    private function apercuDuMessageReagi(MemberNotification $notification): ?string
    {
        $reaction = $this->derniereReaction($notification);

        if ($reaction === null) {
            return null;
        }

        return $this->apercuDuMessage(DB::table('messages')
            ->where('id', $reaction->reactionable_id)
            ->where('organization_id', $notification->organization_id)
            ->first(['body', 'image_path', 'file_path', 'file_name', 'file_mime', 'voice_duration']));
    }

    private function titreDe(string $table, string $colonne, mixed $id, mixed $organisation): ?string
    {
        if (! is_string($id) || $id === '') {
            return null;
        }

        $valeur = DB::table($table)->where('id', $id)->where('organization_id', $organisation)->value($colonne);

        return $valeur === null ? null : (string) $valeur;
    }

    /** « Titre · 10 déc. » : le titre suffit souvent pour savoir si l'on est concerne, la date aussi. */
    private function apercuDEvenement(array $donnees): ?string
    {
        $titre = trim((string) ($donnees['title'] ?? ''));

        if ($titre === '') {
            return null;
        }

        $debut = $donnees['starts_at'] ?? null;

        if (is_string($debut) && $debut !== '') {
            try {
                return $titre.' · '.Carbon::parse($debut)->locale(app()->getLocale())->isoFormat('D MMM');
            } catch (\Throwable) {
                return $titre;
            }
        }

        return $titre;
    }

    /** Le nom du premier fichier, puis « … » s'il y en a d'autres. */
    private function apercuDeFichiers(array $donnees): ?string
    {
        $fichiers = array_values(array_filter((array) ($donnees['files'] ?? []), 'is_string'));

        if ($fichiers === []) {
            return null;
        }

        return $fichiers[0].(count($fichiers) > 1 ? ' …' : '');
    }

    /**
     * Du texte lisible sur une ligne de notification : sans balise, sans
     * marque Markdown ni lien, espaces ramenes a un, borne a
     * {@see self::LONGUEUR_APERCU} caracteres.
     */
    private function nettoyer(?string $texte): ?string
    {
        if ($texte === null) {
            return null;
        }

        $texte = strip_tags($texte);
        $texte = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $texte);
        $texte = (string) preg_replace('/[*`]+|~~/u', '', $texte);
        $texte = (string) preg_replace('/^[#>\s]+/u', '', $texte);
        $texte = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($texte, ENT_QUOTES | ENT_HTML5)));

        return $texte === '' ? null : mb_strimwidth($texte, 0, self::LONGUEUR_APERCU, '…');
    }

    private function estUneMentionCollective(MemberNotification $notification): bool
    {
        if ($notification->object_type !== NotificationCatalogue::OBJECT_LOOP_MESSAGE || $notification->object_id === null) {
            return false;
        }

        $metadata = DB::table('loop_messages')
            ->where('id', $notification->object_id)
            ->where('organization_id', $notification->organization_id)
            ->value('metadata');

        $donnees = $this->decoder($metadata);

        return (bool) ($donnees['mention_all'] ?? false);
    }

    /**
     * Le nombre de fichiers d'un depot — un nombre, jamais un nom (regle 3).
     * L'evenement d'un depot est le message de la Card Dossiers, qui le porte.
     */
    private function nombreDeFichiers(MemberNotification $notification): ?int
    {
        if ($notification->event_id === null) {
            return null;
        }

        $metadata = DB::table('loop_messages')
            ->where('id', $notification->event_id)
            ->where('organization_id', $notification->organization_id)
            ->value('metadata');

        $nombre = $this->decoder($metadata)['count'] ?? null;

        return is_int($nombre) && $nombre > 0 ? $nombre : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decoder(mixed $metadata): array
    {
        $donnees = is_string($metadata) ? json_decode($metadata, true) : $metadata;

        return is_array($donnees) ? $donnees : [];
    }

    private function typeDAnnonceCommentee(MemberNotification $notification): ?string
    {
        if ($notification->object_id === null) {
            return null;
        }

        $type = DB::table('entraide_comments')
            ->where('id', $notification->object_id)
            ->where('organization_id', $notification->organization_id)
            ->value('commentable_type');

        return match ($type) {
            (new ServiceRequest)->getMorphClass() => 'request',
            (new Service)->getMorphClass() => 'service',
            default => null,
        };
    }

    private function typeDAnnonceDeLEchange(MemberNotification $notification): ?string
    {
        if ($notification->object_id === null) {
            return null;
        }

        $echange = DB::table('transactions')
            ->where('id', $notification->object_id)
            ->where('organization_id', $notification->organization_id)
            ->first(['service_id', 'request_id']);

        return match (true) {
            $echange === null => null,
            $echange->request_id !== null => 'request',
            $echange->service_id !== null => 'service',
            default => null,
        };
    }
}
