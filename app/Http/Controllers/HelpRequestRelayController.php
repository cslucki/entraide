<?php

namespace App\Http\Controllers;

use App\Models\LoopHelpRequestRelay;
use App\Models\Organization;
use App\Services\HelpRequestRelayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * TASK-1916 C4 — valider ou refuser l'envoi d'une demande d'aide dans une
 * Boucle.
 *
 * Trois surfaces, une seule logique : la page « requests-moderation » du
 * SuperAdmin (toutes les Organizations), celle de l'administrateur
 * d'Organization, et le bloc du proprietaire dans sa Boucle. Les routes
 * SuperAdmin vivent sous `/admin` (le SuperAdmin n'est pas forcement membre de
 * l'Organization) ; les autres sous `/org/{org}`. L'autorite reelle est
 * `HelpRequestRelayService::peutDecider()`, rejouee a chaque geste.
 */
class HelpRequestRelayController extends Controller
{
    public function __construct(private readonly HelpRequestRelayService $relais) {}

    public function adminIndex(): View
    {
        return view('admin.requests-moderation.index', [
            'relais' => $this->relais->enAttente(null),
        ]);
    }

    public function orgIndex(Organization $organization): View
    {
        return view('admin.org.requests-moderation', [
            'organization' => $organization,
            'relais' => $this->relais->enAttente((string) $organization->id),
        ]);
    }

    public function adminApprove(Request $request, string $relay): RedirectResponse
    {
        return $this->decider($request, $this->trouver($relay, null), true);
    }

    public function adminReject(Request $request, string $relay): RedirectResponse
    {
        return $this->decider($request, $this->trouver($relay, null), false);
    }

    public function approve(Request $request, Organization $organization, string $relay): RedirectResponse
    {
        return $this->decider($request, $this->trouver($relay, $organization), true);
    }

    public function reject(Request $request, Organization $organization, string $relay): RedirectResponse
    {
        return $this->decider($request, $this->trouver($relay, $organization), false);
    }

    private function trouver(string $id, ?Organization $organization): LoopHelpRequestRelay
    {
        abort_unless(Str::isUuid($id), 404);

        return LoopHelpRequestRelay::query()
            ->whereKey($id)
            ->when($organization, fn ($q, Organization $o) => $q->where('organization_id', $o->id))
            ->firstOrFail();
    }

    private function decider(Request $request, LoopHelpRequestRelay $relais, bool $valider): RedirectResponse
    {
        $decideur = $request->user();

        abort_unless($this->relais->peutDecider($decideur, $relais), 403);

        $boucle = (string) $relais->loop?->name;

        if (! $relais->isPending()) {
            return back()->with('info', __('requests.relay_moderation.already'));
        }

        try {
            $valider ? $this->relais->valider($relais, $decideur) : $this->relais->refuser($relais, $decideur);
        } catch (RuntimeException $echec) {
            if ($echec->getMessage() === 'relay_already_decided') {
                return back()->with('info', __('requests.relay_moderation.already'));
            }

            report($echec);

            return back()->with('error', __('requests.relay_moderation.failed'));
        }

        return back()->with('success', __($valider ? 'requests.relay_moderation.approved' : 'requests.relay_moderation.rejected', ['loop' => $boucle]));
    }
}
