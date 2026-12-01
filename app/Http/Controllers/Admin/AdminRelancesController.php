<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkEmailSend;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use App\Support\Email\RelancesCiblees;
use App\Support\Email\SystemEmailTemplateResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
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
 * Lot R1 : la page et son apercu. Lot R2 : l'envoi, sur le circuit de la
 * newsletter (destinataires figes, lots de 50, ecran de progression), et
 * l'historique.
 */
class AdminRelancesController extends Controller
{
    /** Les publics, regroupes comme sur la page. */
    public const GROUPES = [
        'entraide' => [RelancesCiblees::SANS_DEMANDE, RelancesCiblees::SANS_PROPOSITION, RelancesCiblees::SANS_ENTRAIDE],
        'boucles' => [RelancesCiblees::SANS_BOUCLE],
        'presentation' => [RelancesCiblees::SANS_PRESENTATION],
    ];

    public function __construct(
        private readonly RelancesCiblees $relances,
        private readonly BulkEmailSendService $envois,
    ) {}

    public function index(SystemEmailTemplateResolver $resolver): View
    {
        // « Modifier le texte » : le modele de la relance choisie, dans la langue de l'apercu.
        $liens = collect(RelancesCiblees::MODELES)->map(fn (string $slug) => collect(['fr', 'en'])
            ->mapWithKeys(fn (string $langue) => [$langue => ($modele = $resolver->resolve($slug, null, $langue))
                ? route('admin.system-email-templates.edit', $modele)
                : null]));

        $organisations = Organization::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_default', 'primary_loop_id']);

        // TASK-1925 C2 (demande Cyril, 01/12) — les Boucles que la relance
        // « Boucles » peut proposer, par organisation, pour en exclure : la
        // regle de `HelpDigestBlocks::bouclesARejoindre()`, sans la principale.
        $boucles = Loop::query()
            ->whereIn('organization_id', $organisations->pluck('id'))
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->whereNotIn('id', $organisations->pluck('primary_loop_id')->filter()->values())
            ->orderBy('name')
            ->get(['id', 'name', 'access_mode', 'organization_id'])
            ->groupBy('organization_id');

        return view('admin.relances.index', [
            'groupes' => self::GROUPES,
            'organizations' => $organisations,
            'bouclesParOrganisation' => $organisations->filter(fn (Organization $org) => $boucles->has($org->id))
                ->map(fn (Organization $org) => ['organisation' => $org, 'boucles' => $boucles->get($org->id)])
                ->values(),
            'liensModeles' => $liens,
            // TASK-1925 R2 — les dernieres relances envoyees.
            'historique' => BulkEmailSend::query()
                ->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)
                ->with(['organizations:id,name', 'creator:id,first_name,name'])
                ->latest()
                ->limit(10)
                ->get(),
            // TASK-1925 C1 — les listes « en cours » que chaque modele contient.
            'listes' => collect(RelancesCiblees::MODELES)->keys()->mapWithKeys(fn (string $public) => [$public => RelancesCiblees::listesEnCours($public)]),
        ]);
    }

    /** Apercu reel : l'email d'un membre fictif de la premiere organisation visee, et les destinataires. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->valider($request);
        $ids = $data['scope'] === 'all' ? [] : array_values(array_unique($data['organization_ids'] ?? []));
        $exclues = array_values(array_unique($data['excluded_loop_ids'] ?? []));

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

        $rendu = $this->relances->pour($exemple, $data['public'], null, $request->boolean('show_requests'), $request->boolean('show_offers'), $exclues);

        return response()->json([
            'organization' => $org->name,
            'subject' => $rendu['subject'] ?? null,
            'html' => $rendu['body'] ?? null,
            'simple' => $rendu['simple'] ?? null,
            'recipients' => $this->relances->destinataires($ids, $data['public'], $exclues)->count(),
            'excluded' => $this->relances->exclusions($ids, $data['public'], $exclues),
        ]);
    }

    /**
     * TASK-1925 R2 — envoie la relance : destinataires figes maintenant, puis
     * l'ecran de progression met les lots en file. Pas de garde de frequence
     * (arbitrage Cyril, 01/12 : « relances manuelles, donc peu importe ») ;
     * la page demande une confirmation avant d'appeler cette route.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->valider($request, apercu: false);

        $send = $this->envois->createRelanceSend([
            'public' => $data['public'],
            'organization_ids' => $data['scope'] === 'all' ? [] : array_values(array_unique($data['organization_ids'] ?? [])),
            'show_requests' => $request->boolean('show_requests'),
            'show_offers' => $request->boolean('show_offers'),
            'excluded_loop_ids' => array_values(array_unique($data['excluded_loop_ids'] ?? [])),
        ], $request->user());

        return redirect()->route('admin.relances.show', $send);
    }

    public function show(BulkEmailSend $send): View
    {
        abort_unless($send->estRelance(), 404);

        return view('admin.relances.show', [
            'send' => $send->load('organizations:id,name'),
            'progression' => $this->envois->progressionNewsletter($send),
            'exclues' => Loop::query()->whereIn('id', (array) $send->optionRelance('excluded_loop_ids', []))->orderBy('name')->pluck('name'),
        ]);
    }

    /** Met le lot suivant (50) en file ; appele en boucle par l'ecran de progression. */
    public function batch(BulkEmailSend $send): JsonResponse
    {
        abort_unless($send->estRelance(), 404);

        $this->envois->sendNextBatch($send, 50);

        return response()->json($this->envois->progressionNewsletter($send->fresh()));
    }

    public function progress(BulkEmailSend $send): JsonResponse
    {
        abort_unless($send->estRelance(), 404);

        return response()->json($this->envois->progressionNewsletter($send->fresh()));
    }

    /**
     * @return array{public: string, scope: string, organization_ids?: list<string>, locale?: string, show_requests?: bool, show_offers?: bool, excluded_loop_ids?: list<string>}
     */
    private function valider(Request $request, bool $apercu = true): array
    {
        return $request->validate([
            'public' => ['required', Rule::in(array_keys(RelancesCiblees::MODELES))],
            'scope' => ['required', 'in:all,selection'],
            'organization_ids' => ['array', 'required_if:scope,selection'],
            'organization_ids.*' => ['uuid', 'exists:organizations,id'],
            'locale' => [$apercu ? 'required' : 'nullable', 'in:fr,en'],
            // TASK-1925 C1 (demande Cyril, 01/12) — montrer les demandes / propositions en cours, ou non.
            'show_requests' => ['sometimes', 'boolean'],
            'show_offers' => ['sometimes', 'boolean'],
            // TASK-1925 C2 (demande Cyril, 01/12) — les Boucles a ne pas proposer.
            'excluded_loop_ids' => ['sometimes', 'array', 'max:1000'],
            'excluded_loop_ids.*' => ['uuid'],
        ]);
    }
}
