<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Support\Email\RelancesCiblees;
use App\Support\Email\SystemEmailTemplateResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1925 (demande Cyril, 01/12) — « Relances », dans le rail
 * Email&Messages, sur le modele de la page Newsletter : on choisit la
 * relance (l'etape qui manque) et les organisations, on voit combien de
 * membres la recevront et qui est ecarte, et l'email reel en apercu.
 *
 * Lot R1 : la page et son apercu. L'envoi vient au lot R2.
 */
class AdminRelancesController extends Controller
{
    /** Les publics, regroupes comme sur la page. */
    public const GROUPES = [
        'entraide' => [RelancesCiblees::SANS_DEMANDE, RelancesCiblees::SANS_PROPOSITION, RelancesCiblees::SANS_ENTRAIDE],
        'boucles' => [RelancesCiblees::SANS_BOUCLE],
        'presentation' => [RelancesCiblees::SANS_PRESENTATION],
    ];

    public function __construct(private readonly RelancesCiblees $relances) {}

    public function index(SystemEmailTemplateResolver $resolver): View
    {
        // « Modifier le texte » : le modele de la relance choisie, dans la langue de l'apercu.
        $liens = collect(RelancesCiblees::MODELES)->map(fn (string $slug) => collect(['fr', 'en'])
            ->mapWithKeys(fn (string $langue) => [$langue => ($modele = $resolver->resolve($slug, null, $langue))
                ? route('admin.system-email-templates.edit', $modele)
                : null]));

        return view('admin.relances.index', [
            'groupes' => self::GROUPES,
            'organizations' => Organization::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_default']),
            'liensModeles' => $liens,
            // TASK-1925 C1 — les listes « en cours » que chaque modele contient.
            'listes' => collect(RelancesCiblees::MODELES)->keys()->mapWithKeys(fn (string $public) => [$public => RelancesCiblees::listesEnCours($public)]),
        ]);
    }

    /** Apercu reel : l'email d'un membre fictif de la premiere organisation visee, et les destinataires. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'public' => ['required', Rule::in(array_keys(RelancesCiblees::MODELES))],
            'scope' => ['required', 'in:all,selection'],
            'organization_ids' => ['array', 'required_if:scope,selection'],
            'organization_ids.*' => ['uuid', 'exists:organizations,id'],
            'locale' => ['required', 'in:fr,en'],
            // TASK-1925 C1 (demande Cyril, 01/12) — montrer les demandes / propositions en cours, ou non.
            'show_requests' => ['sometimes', 'boolean'],
            'show_offers' => ['sometimes', 'boolean'],
        ]);
        $ids = $data['scope'] === 'all' ? [] : array_values(array_unique($data['organization_ids'] ?? []));

        $org = Organization::query()->whereKey($ids[0] ?? null)->first()
            ?? Organization::query()->where('is_default', true)->first()
            ?? Organization::query()->where('is_active', true)->orderBy('name')->firstOrFail();

        $exemple = new User;
        $exemple->forceFill([
            'id' => (string) Str::uuid(),
            'first_name' => $data['locale'] === 'en' ? 'Jordan' : 'Camille',
            'name' => $data['locale'] === 'en' ? 'Smith' : 'Durand',
            'email' => 'apercu@example.test',
            'organization_id' => $org->id,
            'preferred_locale' => $data['locale'],
        ])->setRelation('organization', $org);

        $rendu = $this->relances->pour($exemple, $data['public'], null, $request->boolean('show_requests'), $request->boolean('show_offers'));

        return response()->json([
            'organization' => $org->name,
            'subject' => $rendu['subject'] ?? null,
            'html' => $rendu['body'] ?? null,
            'simple' => $rendu['simple'] ?? null,
            'recipients' => $this->relances->destinataires($ids, $data['public'])->count(),
            'excluded' => $this->relances->exclusions($ids, $data['public']),
        ]);
    }
}
