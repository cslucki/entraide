<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ProfileLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1928 lot 4 — `/admin/outils/assign-links-type` (« Assigner liens URL »).
 *
 * Demande de Cyril : reconnaitre le type des « Autres liens » deja saisis,
 * depuis un outil SuperAdmin qui les liste et permet de les corriger.
 *
 * - Perimetre (D5) : `users.profile_links` SEULEMENT, toutes Organizations.
 *   Ni `website` ni `linkedin_url`.
 * - Le type devine vient de `ProfileLinks::typeDepuisUrl()`, la table que
 *   les formulaires recoivent aussi : une seule source.
 * - Correction lien par lien ET en lot apres apercu (D6). Toute ecriture ne
 *   change QUE le `type` d'un lien : son adresse et l'ordre de la liste
 *   restent identiques, et la liste repasse par `ProfileLinks::assainir()`.
 * - Un lien est designe par le compte, sa position ET son adresse et son type
 *   attendus. S'il a change depuis l'affichage (le membre a modifie son
 *   profil entre-temps), l'ecriture est refusee pour ce lien : rien n'est
 *   ecrit a l'aveugle. En lot, les liens encore conformes sont appliques et
 *   les autres comptes dans le message (arbitrage de Cyril, 01/12).
 *
 * Les positions sont celles de `User::liensDeProfil()` (liste assainie), a
 * l'affichage comme a l'ecriture : les deux parlent de la meme liste.
 *
 * Le droit vient du middleware `admin` (`users.is_admin`), comme les autres
 * outils : SuperAdmin seulement.
 */
class AdminAssignLinksTypeController extends Controller
{
    private const PAR_PAGE = 50;

    public function index(Request $request): View
    {
        $ecartsSeulement = $request->boolean('ecarts');
        $liens = $this->liens();
        $ecarts = $liens->where('ecart', true)->values();
        $affiches = $ecartsSeulement ? $ecarts : $liens;

        $page = LengthAwarePaginator::resolveCurrentPage();
        $pagination = new LengthAwarePaginator(
            $affiches->forPage($page, self::PAR_PAGE)->values(),
            $affiches->count(),
            self::PAR_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.outils.assign-links-type', [
            'lignes' => $pagination,
            'total' => $liens->count(),
            'nombreEcarts' => $ecarts->count(),
            'ecartsSeulement' => $ecartsSeulement,
        ]);
    }

    /** Correction d'UN lien : seul son type change. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'uuid'],
            'index' => ['required', 'integer', 'min:0', 'max:'.(ProfileLinks::MAXIMUM - 1)],
            'url' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:40'],
            'nouveau_type' => ['required', Rule::in(ProfileLinks::clefs())],
        ]);

        $resultat = DB::transaction(function () use ($data) {
            $user = User::query()->whereKey($data['user_id'])->lockForUpdate()->first();
            $liens = $user?->liensDeProfil() ?? [];
            $index = (int) $data['index'];

            if (! $this->estInchange($liens, $index, $data['url'], $data['type'])) {
                return ['statut' => 'change'];
            }

            if ($data['type'] === $data['nouveau_type']) {
                return ['statut' => 'identique'];
            }

            $liens[$index]['type'] = $data['nouveau_type'];
            $this->ecrire($user, $liens);

            return ['statut' => 'corrige', 'user' => $user];
        });

        $retour = redirect()->to(url()->previous(route('admin.outils.assign-links-type')));

        if ($resultat['statut'] === 'change') {
            return $retour->with('error', __('admin.assign_links_type.changed'));
        }

        if ($resultat['statut'] === 'identique') {
            return $retour->with('success', __('admin.assign_links_type.unchanged', ['type' => ProfileLinks::libelle($data['type'])]));
        }

        Log::info('assign-links-type: correction', [
            'admin_id' => $request->user()?->id,
            'user_id' => $data['user_id'],
            'index' => (int) $data['index'],
            'ancien_type' => $data['type'],
            'nouveau_type' => $data['nouveau_type'],
        ]);

        return $retour->with('success', __('admin.assign_links_type.fixed', [
            'name' => $this->nomDe($resultat['user']),
            'old' => ProfileLinks::libelle($data['type']),
            'new' => ProfileLinks::libelle($data['nouveau_type']),
        ]));
    }

    /** Apercu du lot (GET) : la liste exacte des changements, sans rien ecrire. */
    public function preview(): View
    {
        $changements = $this->liens()->where('ecart', true)->values();

        return view('admin.outils.assign-links-type-preview', [
            'changements' => $changements,
            // Ce que l'ecriture recevra : de quoi reconnaitre chaque lien et
            // refuser celui qui aurait change entre-temps.
            'charge' => $changements->map(fn (array $ligne) => [
                'user_id' => $ligne['user']->id,
                'index' => $ligne['index'],
                'url' => $ligne['url'],
                'type' => $ligne['type'],
                'nouveau' => $ligne['devine'],
            ])->all(),
        ]);
    }

    /** Ecriture du lot confirme. */
    public function apply(Request $request): RedirectResponse
    {
        $request->validate([
            'confirm' => ['accepted'],
            'changements' => ['required', 'string', 'json'],
        ]);

        $changements = Validator::make(['changements' => json_decode($request->input('changements'), true)], [
            'changements' => ['required', 'array'],
            'changements.*.user_id' => ['required', 'uuid'],
            'changements.*.index' => ['required', 'integer', 'min:0', 'max:'.(ProfileLinks::MAXIMUM - 1)],
            'changements.*.url' => ['required', 'string', 'max:255'],
            'changements.*.type' => ['required', 'string', 'max:40'],
            'changements.*.nouveau' => ['required', Rule::in(ProfileLinks::clefs())],
        ])->validate()['changements'];

        $bilan = DB::transaction(function () use ($changements) {
            $appliques = 0;
            $ignores = 0;
            $comptes = [];

            foreach (collect($changements)->groupBy('user_id') as $userId => $lignes) {
                $user = User::query()->whereKey($userId)->lockForUpdate()->first();
                $liens = $user?->liensDeProfil() ?? [];
                $modifie = false;

                foreach ($lignes as $ligne) {
                    $index = (int) $ligne['index'];

                    // Revérifié sous verrou : meme lien, meme adresse, meme
                    // type qu'a l'apercu, et la suggestion est toujours celle
                    // que l'adresse donne. Sinon, on ne touche pas.
                    if (! $this->estInchange($liens, $index, $ligne['url'], $ligne['type'])
                        || ProfileLinks::typeDepuisUrl($ligne['url']) !== $ligne['nouveau']
                        || $ligne['type'] === $ligne['nouveau']) {
                        $ignores++;

                        continue;
                    }

                    $liens[$index]['type'] = $ligne['nouveau'];
                    $modifie = true;
                    $appliques++;
                }

                if ($modifie) {
                    $this->ecrire($user, $liens);
                    $comptes[] = $user->id;
                }
            }

            return compact('appliques', 'ignores', 'comptes');
        });

        Log::info('assign-links-type: lot', [
            'admin_id' => $request->user()?->id,
            'liens_corriges' => $bilan['appliques'],
            'liens_ignores' => $bilan['ignores'],
            'user_ids' => $bilan['comptes'],
        ]);

        $message = __('admin.assign_links_type.applied', ['count' => $bilan['appliques']]);

        if ($bilan['ignores'] > 0) {
            $message .= ' '.__('admin.assign_links_type.skipped', ['count' => $bilan['ignores']]);
        }

        return redirect()->route('admin.outils.assign-links-type')
            ->with($bilan['ignores'] > 0 ? 'error' : 'success', $message);
    }

    /**
     * Tous les « Autres liens », un par ligne, avec le type devine.
     *
     * Lu en memoire : le volume est borne par les comptes qui ont des liens
     * (6 au plus chacun) — 24 liens sur le jumeau de la PROD.
     *
     * @return Collection<int, array{user: User, organisation: string, index: int, type: string, url: string, devine: ?string, ecart: bool, cliquable: bool}>
     */
    private function liens(): Collection
    {
        return User::query()
            ->whereNotNull('profile_links')
            ->with('organization:id,name,slug')
            ->get(['id', 'first_name', 'name', 'email', 'organization_id', 'profile_links'])
            ->flatMap(function (User $user) {
                return collect($user->liensDeProfil())->map(function (array $lien, int $index) use ($user) {
                    $devine = ProfileLinks::typeDepuisUrl($lien['url']);
                    $schema = strtolower((string) parse_url($lien['url'], PHP_URL_SCHEME));

                    return [
                        'user' => $user,
                        'organisation' => (string) ($user->organization?->name ?? ''),
                        'index' => $index,
                        'type' => $lien['type'],
                        'url' => $lien['url'],
                        'devine' => $devine,
                        'ecart' => $devine !== null && $devine !== $lien['type'],
                        // Un `href` ne sort qu'avec un schema autorise.
                        'cliquable' => in_array($schema, ProfileLinks::SCHEMAS, true),
                    ];
                });
            })
            ->sortBy([
                fn (array $a, array $b) => strcasecmp($a['organisation'], $b['organisation']),
                fn (array $a, array $b) => strcasecmp($this->nomDe($a['user']), $this->nomDe($b['user'])),
                fn (array $a, array $b) => strcmp($a['user']->id, $b['user']->id),
                fn (array $a, array $b) => $a['index'] <=> $b['index'],
            ])
            ->values();
    }

    /** @param  list<array{type: string, url: string}>  $liens */
    private function estInchange(array $liens, int $index, string $url, string $type): bool
    {
        return isset($liens[$index])
            && $liens[$index]['url'] === $url
            && $liens[$index]['type'] === $type;
    }

    /** @param  list<array{type: string, url: string}>  $liens */
    private function ecrire(User $user, array $liens): void
    {
        $user->forceFill(['profile_links' => ProfileLinks::assainir($liens)])->save();
    }

    private function nomDe(User $user): string
    {
        return trim(($user->first_name ?? '').' '.($user->name ?? '')) ?: (string) $user->email;
    }
}
