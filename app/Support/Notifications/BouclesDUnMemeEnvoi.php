<?php

namespace App\Support\Notifications;

use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use Illuminate\Database\Eloquent\Builder;

/**
 * TASK-1942 Q puis R (demandes Cyril, 09/12) — ce qui est diffuse dans
 * plusieurs Boucles ne previent chaque membre qu'UNE fois, et cette unique
 * notification dit que c'est dans plusieurs Boucles.
 *
 * Deux envois sont concernes (`ENVOIS`) : la demande d'aide (correctif Q) et
 * l'article (correctif R).
 *
 * ## Ce que cette classe sait
 *
 * Une demande ou un article envoye dans une Boucle y laisse un message dont le
 * `metadata` porte l'identifiant de l'objet (`service_request_id`,
 * `blog_post_id`). Les « freres » d'un message sont donc les messages des
 * AUTRES Boucles qui portent le meme identifiant. Deux usages :
 *
 *  - a l'EMISSION, `messages()` sert a reconnaitre qui a deja ete prevenu de
 *    cet objet par une autre Boucle (`LoopMessageService`) ;
 *  - a l'AFFICHAGE (email, Push, Centre de notifications), `autresBoucles()`
 *    compte les autres Boucles DU DESTINATAIRE qui portent le meme objet, et
 *    `libelle()` l'ecrit a la place du seul nom de Boucle.
 *
 * ## Pourquoi a l'affichage, et pas a l'emission
 *
 * Une notification ne stocke aucun texte : cle, objet (la Boucle), evenement
 * (le message). Le nombre de Boucles est donc relu au moment de rendre — il
 * reste juste quand une Boucle valide l'envoi, ou recoit l'article, plus tard.
 *
 * ## Pourquoi aucun nouveau modele
 *
 * Les gabarits d'email et les modeles de Push existants ont UNE variable pour
 * la Boucle (`loop_name`, `:loop` / `:boucle`). On y ecrit « Alpha et 2
 * autres » : les modeles deja personnalises par une Organization continuent
 * de servir.
 *
 * ## Ce qu'on ne revele pas
 *
 * Seules les Boucles dont le destinataire est membre ACTIF sont comptees, et
 * seule la Boucle de la notification est nommee : le nom d'une Boucle privee
 * ne sort jamais vers quelqu'un qui n'y est pas.
 */
final class BouclesDUnMemeEnvoi
{
    /**
     * Cle de notification => [type du message de Boucle, champ du `metadata`
     * qui porte l'objet diffuse].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const ENVOIS = [
        NotificationCatalogue::LOOP_HELP_REQUEST_CREATED => ['help_request', 'service_request_id'],
        NotificationCatalogue::LOOP_ARTICLE_PUBLISHED => ['blog_post', 'blog_post_id'],
    ];

    /**
     * L'objet diffuse que ce message porte pour cette cle — l'identifiant de
     * la demande ou de l'article — ou `null` : cle hors perimetre, message
     * d'un autre type, demande ecrite directement dans UNE Boucle.
     */
    public static function objetDuMessage(string $cleDeNotification, LoopMessage $message): ?string
    {
        [$type, $champ] = self::ENVOIS[$cleDeNotification] ?? [null, null];

        if ($type === null || $message->type !== $type) {
            return null;
        }

        $identifiant = $message->metadata[$champ] ?? null;

        return is_string($identifiant) && $identifiant !== '' ? $identifiant : null;
    }

    /**
     * Les messages de Boucle qui portent cet objet, bornes par l'Organization
     * (une Boucle n'est pas un Tenant).
     *
     * @return Builder<LoopMessage>
     */
    public static function messages(string $cleDeNotification, string $objetId, string $organisationId): Builder
    {
        [$type, $champ] = self::ENVOIS[$cleDeNotification];

        return LoopMessage::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organisationId)
            ->where('type', $type)
            ->where('metadata->'.$champ, $objetId);
    }

    /**
     * Pour chaque notification d'un envoi concerne : dans combien d'AUTRES
     * Boucles du destinataire le meme objet est diffuse. Les notifications
     * sans frere sont absentes du resultat.
     *
     * @param  iterable<MemberNotification>  $notifications
     * @return array<string, int> [identifiant de notification => nombre]
     */
    public function autresBoucles(iterable $notifications): array
    {
        $concernees = collect($notifications)->filter(
            fn (MemberNotification $notification): bool => isset(self::ENVOIS[(string) $notification->notification_key])
                && $notification->object_type === NotificationCatalogue::OBJECT_LOOP
                && $notification->object_id !== null
                && $notification->event_id !== null
        );

        if ($concernees->isEmpty()) {
            return [];
        }

        $messages = LoopMessage::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $concernees->pluck('event_id')->map(fn ($id) => (string) $id)->unique()->values()->all())
            ->get(['id', 'organization_id', 'type', 'metadata'])
            ->keyBy(fn (LoopMessage $message) => (string) $message->id);

        $bouclesParObjet = [];
        $resultat = [];

        foreach ($concernees as $notification) {
            $cle = (string) $notification->notification_key;
            $message = $messages->get((string) $notification->event_id);

            if ($message === null || (string) $message->organization_id !== (string) $notification->organization_id) {
                continue;
            }

            $objetId = self::objetDuMessage($cle, $message);

            if ($objetId === null) {
                continue;
            }

            $memo = $notification->organization_id.'|'.$cle.'|'.$objetId;
            $bouclesParObjet[$memo] ??= self::messages($cle, $objetId, (string) $notification->organization_id)
                ->notDeleted()
                ->pluck('loop_id')
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();

            $autres = array_values(array_diff($bouclesParObjet[$memo], [(string) $notification->object_id]));

            if ($autres === []) {
                continue;
            }

            $nombre = LoopMember::query()
                ->where('organization_id', $notification->organization_id)
                ->where('user_id', $notification->recipient_id)
                ->where('status', 'active')
                ->whereIn('loop_id', $autres)
                ->distinct()
                ->count('loop_id');

            if ($nombre > 0) {
                $resultat[(string) $notification->id] = $nombre;
            }
        }

        return $resultat;
    }

    public function nombrePour(MemberNotification $notification): int
    {
        return $this->autresBoucles([$notification])[(string) $notification->id] ?? 0;
    }

    /**
     * Ce qui s'ecrit a la place du nom de la Boucle : le nom seul, ou
     * « Alpha et 2 autres » quand l'objet est dans d'autres Boucles du
     * destinataire. Tient dans « la Boucle … » comme dans « the … Loop ».
     */
    public function libelle(string $nomDeBoucle, int $autres, ?string $locale = null): string
    {
        if ($autres < 1) {
            return $nomDeBoucle;
        }

        return trans_choice('notifications.boucle_et_autres', $autres, ['loop' => $nomDeBoucle, 'nombre' => $autres], $locale);
    }
}
