<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkEmailSend;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\BulkEmailSendService;
use App\Support\Email\RelancesCiblees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1925 R4 — les relances d'une organisation, depuis son admin (section
 * « Email »), avec SES textes. Meme page et meme circuit que /admin/relances.
 *
 * - Destinataires : les membres de l'Organization de l'URL, jamais d'autres
 *   (`organization_ids` n'est jamais lu dans la requete) ; les Boucles a
 *   exclure ne sont prises que parmi les siennes.
 * - Textes : la surcharge de chaque relance par l'Organization (FR et EN),
 *   creee a la demande comme copie du texte commun, puis modifiable ici.
 *   Tant qu'elle n'existe pas, ou si elle est desactivee, le texte commun.
 * - Un envoi ne se suit que dans l'Organization qui l'a fait (404 ailleurs).
 */
class OrgRelancesController extends Controller
{
    public const LANGUES = ['fr', 'en'];

    public function __construct(
        private readonly RelancesCiblees $relances,
        private readonly BulkEmailSendService $envois,
    ) {}

    public function index(Organization $organization): View
    {
        $slug = $organization->slug;
        $propres = $this->propres($organization)->get();

        // Le texte propre de chaque relance, par langue : pour « Modifier le texte »
        // et pour la carte « Textes des relances ».
        $liens = collect(RelancesCiblees::MODELES)->map(fn (string $modele, string $public) => collect(self::LANGUES)
            ->mapWithKeys(fn (string $langue) => [$langue => $propres->contains(fn ($m) => $m->slug === $modele && $m->locale === $langue)
                ? route('organization.admin.relances.template.edit', ['organization' => $slug, 'public' => $public, 'locale' => $langue])
                : null]));

        $boucles = $this->sesBoucles($organization)->orderBy('name')->get(['id', 'name', 'access_mode', 'organization_id']);

        return view('admin.org.relances.index', [
            'organization' => $organization,
            'groupes' => AdminRelancesController::GROUPES,
            'bouclesParOrganisation' => $boucles->isEmpty() ? collect() : collect([['organisation' => $organization, 'boucles' => $boucles]]),
            'liensModeles' => $liens,
            'creations' => collect(RelancesCiblees::MODELES)->map(fn (string $modele, string $public) => route('organization.admin.relances.template.create', ['organization' => $slug, 'public' => $public])),
            'propres' => $propres,
            'historique' => $this->sesEnvois($organization)->with('creator:id,first_name,name')->latest()->limit(10)->get(),
            'listes' => collect(RelancesCiblees::MODELES)->keys()->mapWithKeys(fn (string $public) => [$public => RelancesCiblees::listesEnCours($public, $organization->id)]),
        ]);
    }

    /** Apercu reel : un membre fictif de l'organisation, SES textes, ses destinataires. */
    public function preview(Request $request, Organization $organization): JsonResponse
    {
        $data = $this->valider($request, $organization);

        $exemple = new User;
        $exemple->forceFill([
            'id' => (string) Str::uuid(),
            'first_name' => $data['locale'] === 'en' ? 'Jordan' : 'Camille',
            'name' => $data['locale'] === 'en' ? 'Smith' : 'Durand',
            'email' => 'apercu@example.test',
            'organization_id' => $organization->id,
            'preferred_locale' => $data['locale'],
        ])->setRelation('organization', $organization);

        $rendu = $this->relances->pour($exemple, $data['public'], $organization->id, $data['show_requests'], $data['show_offers'], $data['excluded_loop_ids']);

        return response()->json([
            'organization' => $organization->name,
            'subject' => $rendu['subject'] ?? null,
            'html' => $rendu['body'] ?? null,
            'simple' => $rendu['simple'] ?? null,
            'recipients' => $this->relances->destinataires([$organization->id], $data['public'], $data['excluded_loop_ids'])->count(),
            'excluded' => $this->relances->exclusions([$organization->id], $data['public'], $data['excluded_loop_ids']),
        ]);
    }

    /** Envoie la relance : destinataires figes maintenant, puis l'ecran de progression met les lots en file. */
    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $data = $this->valider($request, $organization, apercu: false);

        $send = $this->envois->createRelanceSend([
            'public' => $data['public'],
            'organization_ids' => [$organization->id],
            'organization_template' => true,
            'show_requests' => $data['show_requests'],
            'show_offers' => $data['show_offers'],
            'excluded_loop_ids' => $data['excluded_loop_ids'],
        ], $request->user());

        return redirect()->route('organization.admin.relances.show', ['organization' => $organization->slug, 'send' => $send->id]);
    }

    public function show(Organization $organization, string $send): View
    {
        $envoi = $this->sonEnvoi($organization, $send);

        return view('admin.org.relances.show', [
            'organization' => $organization,
            'send' => $envoi,
            'progression' => $this->envois->progressionNewsletter($envoi),
            'exclues' => $this->sesBoucles($organization)->whereIn('id', (array) $envoi->optionRelance('excluded_loop_ids', []))->orderBy('name')->pluck('name'),
        ]);
    }

    /** Met le lot suivant (50) en file ; appele en boucle par l'ecran de progression. */
    public function batch(Organization $organization, string $send): JsonResponse
    {
        $envoi = $this->sonEnvoi($organization, $send);

        $this->envois->sendNextBatch($envoi, 50);

        return response()->json($this->envois->progressionNewsletter($envoi->fresh()));
    }

    public function progress(Organization $organization, string $send): JsonResponse
    {
        return response()->json($this->envois->progressionNewsletter($this->sonEnvoi($organization, $send)));
    }

    /**
     * Le texte propre d'une relance : une copie, FR et EN, du texte commun,
     * ACTIVE d'emblee (identique au texte commun, et rien ne part sans
     * l'apercu). Rejoue : rien n'est ecrase. Ouvre la langue demandee.
     */
    public function createTemplate(Request $request, Organization $organization, string $public): RedirectResponse
    {
        $modele = RelancesCiblees::modele($public);

        foreach (self::LANGUES as $langue) {
            $commun = SystemEmailTemplate::query()->whereNull('organization_id')
                ->where('slug', $modele)->where('locale', $langue)->first();

            if ($commun === null) {
                continue;
            }

            SystemEmailTemplate::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'slug' => $modele, 'locale' => $langue],
                [
                    'name' => $commun->name,
                    'subject' => $commun->subject,
                    'content_html' => $commun->content_html,
                    'variables' => $commun->variables,
                    'enabled' => true,
                ],
            );
        }

        $langue = in_array($request->input('locale'), self::LANGUES, true) ? $request->input('locale') : 'fr';

        return redirect()->route('organization.admin.relances.template.edit', ['organization' => $organization->slug, 'public' => $public, 'locale' => $langue])
            ->with('success', __('relances.template_created'));
    }

    public function editTemplate(Organization $organization, string $public, string $locale): View
    {
        return view('admin.org.relances.template', [
            'organization' => $organization,
            'public' => $public,
            'modele' => $this->sonTexte($organization, $public, $locale),
            'locale' => $locale,
        ]);
    }

    public function updateTemplate(Request $request, Organization $organization, string $public, string $locale): RedirectResponse
    {
        $modele = $this->sonTexte($organization, $public, $locale);

        $valide = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'content_html' => ['required', 'string'],
        ]);

        // Fins de ligne `\r\n` d'un <textarea> ramenees a `\n` : un texte
        // inchange reste egal au texte commun (meme raison que la newsletter).
        $modele->update([
            'subject' => str_replace("\r\n", "\n", $valide['subject']),
            'content_html' => str_replace("\r\n", "\n", $valide['content_html']),
            'enabled' => $request->boolean('enabled'),
        ]);

        return redirect()->route('organization.admin.relances', ['organization' => $organization->slug])
            ->with('success', __('relances.template_saved'));
    }

    private function propres(Organization $organization)
    {
        return SystemEmailTemplate::query()
            ->where('organization_id', $organization->id)
            ->whereIn('slug', array_values(RelancesCiblees::MODELES))
            ->whereIn('locale', self::LANGUES);
    }

    private function sonTexte(Organization $organization, string $public, string $locale): SystemEmailTemplate
    {
        return $this->propres($organization)
            ->where('slug', RelancesCiblees::modele($public))
            ->where('locale', $locale)
            ->firstOrFail();
    }

    /** Les Boucles que la relance « Boucles » peut proposer : actives, hors principale. */
    private function sesBoucles(Organization $organization)
    {
        return Loop::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->when($organization->primary_loop_id, fn ($q, $principale) => $q->whereKeyNot($principale));
    }

    private function sesEnvois(Organization $organization)
    {
        return BulkEmailSend::query()
            ->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)
            ->where('organization_template', true)
            ->where('organization_id', $organization->id);
    }

    private function sonEnvoi(Organization $organization, string $id): BulkEmailSend
    {
        abort_unless(Str::isUuid($id), 404);

        return $this->sesEnvois($organization)->whereKey($id)->firstOrFail();
    }

    /**
     * @return array{public: string, locale?: string, show_requests: bool, show_offers: bool, excluded_loop_ids: list<string>}
     */
    private function valider(Request $request, Organization $organization, bool $apercu = true): array
    {
        $data = $request->validate([
            'public' => ['required', Rule::in(array_keys(RelancesCiblees::MODELES))],
            'locale' => [$apercu ? 'required' : 'nullable', 'in:fr,en'],
            'show_requests' => ['sometimes', 'boolean'],
            'show_offers' => ['sometimes', 'boolean'],
            'excluded_loop_ids' => ['sometimes', 'array', 'max:1000'],
            'excluded_loop_ids.*' => ['uuid'],
        ]);

        // Seules ses Boucles peuvent etre exclues : un identifiant d'ailleurs est ignore.
        $demandees = array_values(array_unique($data['excluded_loop_ids'] ?? []));
        /** @var Collection<int, string> $siennes */
        $siennes = $demandees === [] ? collect() : $this->sesBoucles($organization)->whereIn('id', $demandees)->pluck('id');

        return [
            ...$data,
            'show_requests' => $request->boolean('show_requests'),
            'show_offers' => $request->boolean('show_offers'),
            'excluded_loop_ids' => $siennes->values()->all(),
        ];
    }
}
