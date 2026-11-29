<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopEventResponse;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Services\Loops\EventException;
use App\Services\Loops\LoopEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TASK-1913 C10 — les Evenements de Boucle de toutes les Organizations, pour
 * le SuperAdmin : voir, modifier, annuler, supprimer, et gerer les
 * participants. Filtres Organization puis Boucle (idiome C8).
 *
 * Arbitrages Cyril (29/11) : modifier ou annuler s'annonce COMME DANS LA
 * BOUCLE (message ChatLoop, badge « Reporte » / « Annule » du Flux) ; ajouter
 * un participant n'envoie rien ; supprimer est possible meme avec des
 * reponses. Garde : le groupe `/admin` (`AdminMiddleware`, `is_admin`).
 */
class AdminLoopEventController extends Controller
{
    public function __construct(private readonly LoopEventService $evenements) {}

    public function index(Request $request): View
    {
        $organizationId = $request->string('organization_id')->toString();
        $loopId = $request->string('loop_id')->toString();

        $events = LoopEvent::query()
            ->with(['loop.organization', 'creator'])
            ->withCount([
                'responses as going_count' => fn ($q) => $q->where('response', LoopEventResponse::GOING),
                'responses as maybe_count' => fn ($q) => $q->where('response', LoopEventResponse::MAYBE),
                'responses as not_going_count' => fn ($q) => $q->where('response', LoopEventResponse::NOT_GOING),
            ])
            ->when($organizationId !== '', fn ($q) => $q->where('organization_id', $organizationId))
            ->when($loopId !== '', fn ($q) => $q->where('loop_id', $loopId))
            ->orderByDesc('starts_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.loop-events.index', [
            'events' => $events,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
            'loops' => Loop::query()
                ->when($organizationId !== '', fn ($q) => $q->where('organization_id', $organizationId))
                ->orderBy('name')
                ->get(['id', 'name']),
            'organizationId' => $organizationId,
            'loopId' => $loopId,
        ]);
    }

    public function show(string $event): View
    {
        $evenement = LoopEvent::with(['loop.organization', 'creator'])->findOrFail($event);

        return view('admin.loop-events.show', [
            'event' => $evenement,
            'responses' => LoopEventResponse::query()->where('event_id', $evenement->id)->with('user')->get()
                ->sortBy(fn (LoopEventResponse $r) => [array_search($r->response, LoopEventResponse::RESPONSES, true), mb_strtolower((string) $r->user?->name)])
                ->values(),
            'candidates' => $evenement->isCancelled() ? collect() : $this->evenements->adminCandidates($evenement),
        ]);
    }

    public function update(Request $request, string $event): RedirectResponse
    {
        $evenement = LoopEvent::with('loop')->findOrFail($event);
        $admin = $request->user();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'format' => ['required', 'string'],
            'starts_at' => ['required', 'string'],
            'ends_at' => ['nullable', 'string'],
            'timezone' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['required', 'string'],
        ]);

        try {
            // La portee a sa propre methode (audience du Flux realignee) : on
            // la change apres, et seulement si elle a change.
            $resultat = $this->evenements->update($admin, $evenement, $evenement->loop, ['visibility' => $evenement->visibility] + $data);

            if ($data['visibility'] !== $evenement->visibility) {
                $this->evenements->changeVisibility($admin, $resultat['event'], $evenement->loop, $data['visibility']);
            }
        } catch (EventException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($resultat['notable']) {
            $this->annoncer($admin, $resultat['event'], 'updated', ! $resultat['event']->starts_at?->equalTo($evenement->starts_at));
        }

        return back()->with('success', __('admin.loop_events_updated'));
    }

    public function cancel(Request $request, string $event): RedirectResponse
    {
        $evenement = LoopEvent::with('loop')->findOrFail($event);

        try {
            $resultat = $this->evenements->cancel($request->user(), $evenement, $evenement->loop);
        } catch (EventException $e) {
            return back()->with('error', $e->getMessage());
        }

        if ($resultat['changed']) {
            $this->annoncer($request->user(), $resultat['event'], 'cancelled');
        }

        return back()->with('success', __('admin.loop_events_cancelled'));
    }

    public function destroy(string $event): RedirectResponse
    {
        $this->evenements->adminDelete(LoopEvent::findOrFail($event));

        return redirect()->route('admin.loop-events')->with('success', __('admin.loop_events_deleted'));
    }

    public function addParticipants(Request $request, string $event): RedirectResponse
    {
        $evenement = LoopEvent::findOrFail($event);
        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1', 'max:100'],
            'user_ids.*' => ['required', 'string', 'distinct'],
            'response' => ['required', 'string'],
        ]);

        $ajoutes = 0;
        try {
            foreach (User::query()->whereIn('id', $data['user_ids'])->get() as $personne) {
                $this->evenements->adminSetResponse($evenement, $personne, $data['response']);
                $ajoutes++;
            }
        } catch (EventException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', trans_choice('admin.loop_events_participants_added', $ajoutes, ['count' => $ajoutes]));
    }

    /**
     * `{participant}` et non `{user}` : la liaison globale de `{user}`
     * (AppServiceProvider, TASK-1693) cherche dans l'Organization COURANTE,
     * celle du SuperAdmin — et rendait 404 pour toute autre.
     */
    public function updateParticipant(Request $request, string $event, string $participant): RedirectResponse
    {
        $evenement = LoopEvent::findOrFail($event);
        $data = $request->validate(['response' => ['required', 'string']]);

        try {
            $this->evenements->adminSetResponse($evenement, User::findOrFail($participant), $data['response']);
        } catch (EventException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('admin.loop_events_participant_updated'));
    }

    public function removeParticipant(string $event, string $participant): RedirectResponse
    {
        $this->evenements->adminRemoveResponse(LoopEvent::findOrFail($event), $participant);

        return back()->with('success', __('admin.loop_events_participant_removed'));
    }

    /**
     * Comme `LoopEventsCard::announce()` : l'annonce est un accessoire, son
     * echec (diffusion temps reel indisponible, par exemple) ne defait pas la
     * modification.
     */
    private function annoncer(User $admin, LoopEvent $evenement, string $genre, bool $reporte = false): void
    {
        try {
            app(LoopMessageService::class)->sendEventMessage($evenement->loop, $admin, $evenement, $genre, $reporte);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
