<?php

namespace App\Support\Notifications;

use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use Illuminate\Database\Eloquent\Builder;

/**
 * TASK-1942 Q (demande Cyril, 09/12) — une demande d'aide diffusee dans
 * plusieurs Boucles ne previent chaque membre qu'UNE fois, et cette unique
 * notification dit qu'elle est dans plusieurs Boucles.
 *
 * ## Ce que cette classe sait
 *
 * Une demande « canonique » (`ServiceRequest`) envoyee dans une Boucle y laisse
 * un message `help_request` dont le `metadata` porte `service_request_id`
 * (`LoopMessageService::sendServiceRequestProjection()`). Les « freres » d'un
 * message sont donc les messages des AUTRES Boucles qui portent le meme
 * identifiant. Deux usages :
 *
 *  - a l'EMISSION, `projections()` sert a reconnaitre qui a deja ete prevenu de
 *    cette demande par une autre Boucle (`LoopMessageService`) ;
 *  - a l'AFFICHAGE (email, Push, Centre de notifications), `autresBoucles()`
 *    compte les autres Boucles DU DESTINATAIRE qui portent la meme demande, et
 *    `libelle()` l'ecrit a la place du seul nom de Boucle.
 *
 * ## Pourquoi a l'affichage, et pas a l'emission
 *
 * Une notification ne stocke aucun texte : cle, objet (la Boucle), evenement
 * (le message). Le nombre de Boucles est donc relu au moment de rendre — il
 * reste juste quand une Boucle valide l'envoi le lendemain.
 *
 * ## Pourquoi aucun nouveau modele
 *
 * Le gabarit d'email et le modele de Push existants ont UNE variable pour la
 * Boucle (`loop_name`, `:loop` / `:boucle`). On y ecrit « Alpha et 2 autres » :
 * les modeles deja personnalises par une Organization continuent de servir.
 *
 * ## Ce qu'on ne revele pas
 *
 * Seules les Boucles dont le destinataire est membre ACTIF sont comptees, et
 * seule la Boucle de la notification est nommee : le nom d'une Boucle privee
 * ne sort jamais vers quelqu'un qui n'y est pas.
 */
final class BouclesDUneDemande
{
    /**
     * Les messages de Boucle qui portent cette demande, bornes par
     * l'Organization (une Boucle n'est pas un Tenant).
     *
     * @return Builder<LoopMessage>
     */
    public static function projections(string $demandeId, string $organisationId): Builder
    {
        return LoopMessage::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organisationId)
            ->where('type', 'help_request')
            ->where('metadata->service_request_id', $demandeId);
    }

    /**
     * Pour chaque notification « demande d'aide dans une Boucle » : dans
     * combien d'AUTRES Boucles du destinataire la meme demande est diffusee.
     * Les notifications sans frere sont absentes du resultat.
     *
     * @param  iterable<MemberNotification>  $notifications
     * @return array<string, int> [identifiant de notification => nombre]
     */
    public function autresBoucles(iterable $notifications): array
    {
        $concernees = collect($notifications)->filter(
            fn (MemberNotification $notification): bool => $notification->notification_key === NotificationCatalogue::LOOP_HELP_REQUEST_CREATED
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
            ->get(['id', 'organization_id', 'metadata'])
            ->keyBy(fn (LoopMessage $message) => (string) $message->id);

        $bouclesParDemande = [];
        $resultat = [];

        foreach ($concernees as $notification) {
            $message = $messages->get((string) $notification->event_id);
            $demandeId = $message?->metadata['service_request_id'] ?? null;

            if ($message === null
                || (string) $message->organization_id !== (string) $notification->organization_id
                || ! is_string($demandeId)
                || $demandeId === '') {
                continue;
            }

            $cle = $notification->organization_id.'|'.$demandeId;
            $bouclesParDemande[$cle] ??= self::projections($demandeId, (string) $notification->organization_id)
                ->notDeleted()
                ->pluck('loop_id')
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();

            $autres = array_values(array_diff($bouclesParDemande[$cle], [(string) $notification->object_id]));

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
     * « Alpha et 2 autres » quand la demande est dans d'autres Boucles du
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
