<?php

namespace App\Support\Notifications;

use App\Models\MemberNotification;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SystemNotificationTemplate;
use Illuminate\Support\Facades\DB;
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
    public const VARIABLES_PERMISES = ['prenom', 'loop', 'count'];

    /** Un nom tres long ne doit pas pousser l'action hors de l'ecran. */
    private const LONGUEUR_PRENOM = 40;

    private const LONGUEUR_BOUCLE = 60;

    /**
     * @return array{title: string, body: string}
     */
    public function pour(MemberNotification $notification): array
    {
        $slug = $this->slug($notification);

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
            'nombre' => ($nombre = $this->nombreDeFichiers($notification)) === null ? null : (string) $nombre,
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

        $nombre = Lang::has($chemin.'.body_count') ? $this->nombreDeFichiers($notification) : null;

        return [
            'title' => __($chemin.'.title', $variables),
            'body' => $nombre !== null
                ? trans_choice($chemin.'.body_count', $nombre, $variables + ['count' => $nombre])
                : __($chemin.'.body', $variables),
        ];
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

        return $nom === '' ? null : mb_strimwidth($nom, 0, self::LONGUEUR_BOUCLE, '…');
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
