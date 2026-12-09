<?php

namespace App\Services;

use App\Models\Loop;
use App\Models\LoopHelpRequestRelay;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmissionConflict;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * TASK-1916 C4 — envoyer une demande d'aide dans une ou plusieurs Boucles.
 *
 * Envoyer dans une Boucle, c'est poster la projection `help_request` dans son
 * fil ET prevenir ses membres (in-app, Push, EMAIL). Pour que personne ne
 * puisse ecrire par email a toute une Boucle sans l'accord de qui la tient
 * (demande Cyril du 29/11) :
 *
 *  - le proprietaire de CETTE Boucle, l'administrateur de l'Organization et
 *    le SuperAdmin envoient directement ;
 *  - tout autre auteur cree une ligne `pending`, et les proprietaires de la
 *    Boucle en sont prevenus (in-app). La demande, elle, est deja publiee
 *    dans l'Organization : seul l'envoi dans la Boucle attend.
 *
 * Valider rejoue EXACTEMENT l'envoi direct (`sendServiceRequestProjection`,
 * au nom du demandeur) : pas de second chemin d'envoi qui divergerait.
 */
class HelpRequestRelayService
{
    public function __construct(private readonly LoopMessageService $loopMessages) {}

    /**
     * @param  Collection<int, Loop>  $boucles
     * @return array{envoyees: Collection<int, array{boucle: Loop, message_id: string}>, en_attente: Collection<int, Loop>, echecs: Collection<int, Loop>}
     */
    public function envoyer(ServiceRequest $demande, User $auteur, Collection $boucles, bool $sansEmail = false): array
    {
        $envoyees = collect();
        $enAttente = collect();
        $echecs = collect();

        // TASK-1942 Q — DEUX temps : la demande est d'abord posee dans toutes
        // les Boucles, puis leurs membres sont prevenus. Les emails et les Push
        // sont composes des qu'une notification est ecrite : prevenir Boucle
        // apres Boucle des la pose ferait partir celui de la premiere avant que
        // les suivantes existent, et l'unique notification d'un membre ne
        // pourrait pas dire « Alpha et 2 autres » (`BouclesDUnMemeEnvoi`).
        //
        // Pas de transaction commune pour autant : chaque Boucle garde la
        // sienne, et l'echec de l'une — pose, diffusion temps reel ou envoi —
        // ne defait ni ne tait les autres.
        $aPrevenir = [];

        foreach ($boucles as $boucle) {
            try {
                if ($this->envoieDirectement($auteur, $boucle)) {
                    $message = $this->loopMessages->sendServiceRequestProjection($boucle, $auteur, $demande, $sansEmail, prevenir: false);
                    $envoyees->push(['boucle' => $boucle, 'message_id' => (string) $message->id]);
                    $aPrevenir[] = [$boucle, $message];

                    continue;
                }

                $relais = LoopHelpRequestRelay::firstOrCreate(
                    ['loop_id' => $boucle->id, 'service_request_id' => $demande->id],
                    [
                        'organization_id' => $boucle->organization_id,
                        'requested_by' => $auteur->id,
                        'status' => LoopHelpRequestRelay::STATUS_PENDING,
                        // TASK-1935 P2 — la consigne « sans email » attend la validation avec le relais.
                        'without_email' => $sansEmail,
                    ],
                );

                if ($relais->wasRecentlyCreated) {
                    $this->notifierLesProprietaires($relais, $boucle, $auteur);
                }

                $enAttente->push($boucle);
            } catch (\Throwable $echec) {
                report($echec);
                $echecs->push($boucle);
            }
        }

        foreach ($aPrevenir as [$boucle, $message]) {
            try {
                $this->loopMessages->prevenirDeLaDemandePosee($boucle, $auteur, $message, $sansEmail);
            } catch (\Throwable $echec) {
                // La demande EST posee dans la Boucle : une notification qui
                // echoue se signale, elle ne transforme pas l'envoi en echec.
                report($echec);
            }
        }

        return ['envoyees' => $envoyees, 'en_attente' => $enAttente, 'echecs' => $echecs];
    }

    /** Le proprietaire de la Boucle et les administrateurs n'attendent personne. */
    public function envoieDirectement(User $auteur, Loop $boucle): bool
    {
        return $this->estAdministrateur($auteur, $boucle->organization_id)
            || $this->estProprietaire($auteur, $boucle);
    }

    /**
     * Parmi ces Boucles, celles ou l'auteur envoie sans attendre — en deux
     * requetes au plus, pour le formulaire.
     *
     * @param  Collection<int, Loop>  $boucles
     * @return Collection<int, string>
     */
    public function idsEnvoiDirect(User $auteur, Collection $boucles): Collection
    {
        if ($boucles->isEmpty()) {
            return collect();
        }

        if ($this->estAdministrateur($auteur, $boucles->first()->organization_id)) {
            return $boucles->map(fn (Loop $b) => (string) $b->id)->values();
        }

        return LoopMember::query()
            ->whereIn('loop_id', $boucles->pluck('id')->all())
            ->where('user_id', $auteur->id)
            ->where('role', 'owner')
            ->where('status', 'active')
            ->pluck('loop_id')
            ->map(fn ($id) => (string) $id)
            ->values();
    }

    /** Qui peut valider ou refuser cet envoi. */
    public function peutDecider(User $personne, LoopHelpRequestRelay $relais): bool
    {
        if ($personne->isDeactivated()) {
            return false;
        }

        if ($this->estAdministrateur($personne, $relais->organization_id)) {
            return true;
        }

        $boucle = $relais->loop;

        return $boucle !== null && $this->estProprietaire($personne, $boucle);
    }

    /**
     * Valider : la projection part au nom du demandeur, puis il est prevenu.
     *
     * @throws RuntimeException quand l'envoi n'est plus possible (demande
     *                          close, demandeur sorti de la Boucle) : la ligne
     *                          reste en attente, a refuser.
     */
    public function valider(LoopHelpRequestRelay $relais, User $decideur): void
    {
        DB::transaction(function () use ($relais, $decideur) {
            $verrouille = LoopHelpRequestRelay::query()->whereKey($relais->id)->lockForUpdate()->first();

            if ($verrouille === null || ! $verrouille->isPending()) {
                throw new RuntimeException('relay_already_decided');
            }

            $message = $this->loopMessages->sendServiceRequestProjection(
                $verrouille->loop,
                $verrouille->requester,
                $verrouille->serviceRequest,
                (bool) $verrouille->without_email,
            );

            $verrouille->update([
                'status' => LoopHelpRequestRelay::STATUS_APPROVED,
                'decided_by' => $decideur->id,
                'decided_at' => now(),
                'loop_message_id' => $message->id,
            ]);

            $relais->setRawAttributes($verrouille->getAttributes(), true);
        });

        $this->notifierLeDemandeur($relais, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_APPROVED, $decideur);
    }

    public function refuser(LoopHelpRequestRelay $relais, User $decideur): void
    {
        $modifiees = LoopHelpRequestRelay::query()
            ->whereKey($relais->id)
            ->where('status', LoopHelpRequestRelay::STATUS_PENDING)
            ->update([
                'status' => LoopHelpRequestRelay::STATUS_REJECTED,
                'decided_by' => $decideur->id,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

        if ($modifiees === 0) {
            throw new RuntimeException('relay_already_decided');
        }

        $relais->refresh();
        $this->notifierLeDemandeur($relais, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_REJECTED, $decideur);
    }

    /**
     * Les envois en attente, avec ce qu'il faut pour les afficher.
     *
     * @param  ?string  $organisationId  null = toutes les Organizations (SuperAdmin)
     * @param  ?Loop  $boucle  une seule Boucle (bloc du proprietaire)
     * @return Collection<int, LoopHelpRequestRelay>
     */
    public function enAttente(?string $organisationId, ?Loop $boucle = null, ?int $limite = null): Collection
    {
        return LoopHelpRequestRelay::query()
            ->with(['loop', 'serviceRequest', 'requester', 'organization'])
            ->where('status', LoopHelpRequestRelay::STATUS_PENDING)
            ->when($organisationId, fn ($q, $id) => $q->where('organization_id', $id))
            ->when($boucle, fn ($q, Loop $b) => $q->where('loop_id', $b->id))
            ->oldest()
            ->when($limite, fn ($q, int $n) => $q->limit($n))
            ->get()
            ->filter(fn (LoopHelpRequestRelay $r) => $r->loop !== null && $r->serviceRequest !== null)
            ->values();
    }

    public function nombreEnAttente(?string $organisationId): int
    {
        return LoopHelpRequestRelay::query()
            ->where('status', LoopHelpRequestRelay::STATUS_PENDING)
            ->when($organisationId, fn ($q, $id) => $q->where('organization_id', $id))
            ->count();
    }

    private function estAdministrateur(User $personne, ?string $organisationId): bool
    {
        if ($personne->is_admin) {
            return true;
        }

        return $organisationId !== null
            && Organization::query()->whereKey($organisationId)->value('admin_id') === $personne->id;
    }

    private function estProprietaire(User $personne, Loop $boucle): bool
    {
        return LoopMember::query()
            ->where('loop_id', $boucle->id)
            ->where('user_id', $personne->id)
            ->where('role', 'owner')
            ->where('status', 'active')
            ->exists();
    }

    private function notifierLesProprietaires(LoopHelpRequestRelay $relais, Loop $boucle, User $auteur): void
    {
        $proprietaires = $boucle->owners()->with('user')->get()
            ->pluck('user')->filter()
            ->reject(fn (User $u) => $u->id === $auteur->id)
            ->unique('id');

        foreach ($proprietaires as $proprietaire) {
            $this->emettre(NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_PENDING, $relais, $proprietaire, $auteur);
        }
    }

    private function notifierLeDemandeur(LoopHelpRequestRelay $relais, string $cle, User $decideur): void
    {
        $demandeur = $relais->requester;

        if ($demandeur !== null && $demandeur->id !== $decideur->id) {
            $this->emettre($cle, $relais, $demandeur, null);
        }
    }

    /**
     * Meme doctrine que les demandes d'adhesion : identifiant d'evenement
     * DETERMINISTE (un rejeu constate la premiere notification), et un echec
     * de notification ne defait jamais la decision deja ecrite.
     */
    private function emettre(string $cle, LoopHelpRequestRelay $relais, User $destinataire, ?User $acteur): void
    {
        try {
            app(NotificationEmitter::class)->emit(
                notificationKey: $cle,
                organization: (string) $relais->organization_id,
                recipient: $destinataire,
                eventId: (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'bouclepro:notification:'.$cle.':'.$relais->id),
                objectType: NotificationCatalogue::objectTypeFor($cle),
                objectId: (string) $relais->loop_id,
                actor: $acteur,
            );
        } catch (NotificationEmissionConflict) {
            // Deja prevenu de ce fait.
        } catch (\Throwable $echec) {
            Log::warning('TASK-1916 C4 notification d\'envoi en Boucle non emise', [
                'relay_id' => $relais->id,
                'notification_key' => $cle,
                'recipient_id' => $destinataire->id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }
}
