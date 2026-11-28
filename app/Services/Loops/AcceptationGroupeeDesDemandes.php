<?php

namespace App\Services\Loops;

use App\Models\LoopJoinRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use Illuminate\Support\Collection;

/**
 * TASK-1913 C2 — accepter en une fois plusieurs demandes d'adhesion, servi au
 * SuperAdmin (`/admin`) ET, depuis C5, a l'administrateur d'Organization
 * (`/org/{org}/admin/loops`). L'AUTORISATION reste a l'appelant
 * (`manageJoinRequests` sur chaque Boucle) : cette classe ne decide que du
 * regroupement et de l'avis.
 *
 * Les demandes d'une meme personne dans une meme Organization, des qu'elles
 * sont plusieurs, ne recoivent ni email ni Push par Boucle (notification
 * in-app seule) puis UN email groupe. Une demande seule suit le chemin
 * habituel de `LoopService::acceptJoinRequest()`.
 */
final class AcceptationGroupeeDesDemandes
{
    public function __construct(
        private readonly LoopService $loopService,
        private readonly LoopJoinRequestsGroupedMailer $mailer,
    ) {}

    /**
     * Les demandes EN ATTENTE parmi ces identifiants, Boucle chargee.
     *
     * @param  list<string>  $ids
     * @return Collection<int, LoopJoinRequest>
     */
    public function enAttente(array $ids, ?string $organizationId = null): Collection
    {
        return LoopJoinRequest::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $ids)
            ->where('status', LoopJoinRequest::STATUS_PENDING)
            ->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))
            ->with(['loop' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()
            ->filter(fn (LoopJoinRequest $demande) => $demande->loop !== null)
            ->values();
    }

    /**
     * @param  Collection<int, LoopJoinRequest>  $demandes  deja autorisees
     * @return int le nombre de demandes acceptees
     */
    public function accepter(Collection $demandes, User $decideur): int
    {
        $acceptees = 0;

        foreach ($demandes->groupBy(fn (LoopJoinRequest $d) => $d->user_id.'|'.$d->organization_id) as $groupe) {
            $groupee = $groupe->count() > 1;
            $boucles = collect();

            foreach ($groupe as $demande) {
                try {
                    $this->loopService->acceptJoinRequest($demande, $decideur, avisGroupe: $groupee);
                    $boucles->push($demande->loop);
                    $acceptees++;
                } catch (\RuntimeException) {
                    // Deja decidee entre-temps : rien a faire.
                }
            }

            $membre = User::find($groupe->first()->user_id);
            $organization = Organization::find($groupe->first()->organization_id);

            if ($groupee && $boucles->isNotEmpty() && $membre !== null && $organization !== null) {
                $this->mailer->envoyer($membre, $organization, $boucles, $decideur);
            }
        }

        return $acceptees;
    }
}
