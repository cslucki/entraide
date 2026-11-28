<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\User;
use App\Services\UserSlugService;
use App\Support\Entraide\BilanEntraide;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TASK-1910 C5 — le detail du bilan d'entraide d'un membre : les echanges
 * termines (aide apportee, aide recue), avec l'annonce et l'autre personne.
 *
 * Meme visibilite que le profil public (arbitrage Cyril 28/11) : tout membre
 * connecte de l'Organization (`auth` + `organization.member` sur la route).
 * Un `?proposition=` restreint la liste aux echanges nes de CETTE proposition
 * du membre (bouton « Voir les echanges » des cartes du profil).
 */
class ProfileExchangesController extends Controller
{
    public function __invoke(Request $request): View
    {
        $organization = currentOrganization();
        $user = $request->route('user');

        if (! $user instanceof User) {
            [$user] = app(UserSlugService::class)->resoudre((string) $user, $organization?->id);
        }

        if (! $user || ! $organization || $user->organization_id !== $organization->id || $user->banned_at !== null) {
            abort(404);
        }

        $proposition = null;

        if ($request->filled('proposition')) {
            $proposition = Service::query()
                ->where('id', (string) $request->query('proposition'))
                ->where('user_id', $user->id)
                ->where('organization_id', $organization->id)
                ->first();

            abort_if($proposition === null, 404);
        }

        $echanges = BilanEntraide::echanges($user, $organization, $proposition?->id);

        return view('profile.exchanges', [
            'user' => $user,
            'proposition' => $proposition,
            'aidesApportees' => $echanges->where('seller_id', $user->id)->values(),
            'aidesRecues' => $echanges->where('buyer_id', $user->id)->values(),
        ]);
    }
}
