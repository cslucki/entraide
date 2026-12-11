<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Ai\SaveOrganizationAiSocle;
use App\Ai\CapabilityRegistry;
use App\Ai\Constitution;
use App\Ai\Context\ContextBuilder;
use App\Ai\Context\DossierAccessScope;
use App\Ai\NervousSystemCoverage;
use App\Ai\ProviderResolver;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessImageVariants;
use App\Models\AdminAiPrompt;
use App\Models\AiInteraction;
use App\Models\AiProviderInvocation;
use App\Models\BlogPost;
use App\Models\BugReport;
use App\Models\BugReportAction;
use App\Models\Category;
use App\Models\Dossier;
use App\Models\DossierFile;
use App\Models\LoginLog;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\LoopJoinRequest;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Message;
use App\Models\Organization;
use App\Models\OrganizationAiConstitution;
use App\Models\OrganizationAiDoctrine;
use App\Models\OrganizationAiSetting;
use App\Models\PlatformAiConstitution;
use App\Models\Referral;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\SystemEmailTemplate;
use App\Models\Theme;
use App\Models\Transaction;
use App\Models\TranslationOverride;
use App\Models\User;
use App\Services\Admin\OrganizationDashboardMetrics;
use App\Services\Ai\AiUserCreditSettings;
use App\Services\Ai\DTO\AiConsumptionFilters;
use App\Services\Ai\OrganizationAiConsumption;
use App\Services\Ai\OrganizationAiEconomicUsage;
use App\Services\Ai\OrganizationDoctrineSandbox;
use App\Services\Dossiers\DerivedChunkEligibility;
use App\Services\Dossiers\DossierFileIndexingDispatcher;
use App\Services\Dossiers\DossierSemanticSearchGate;
use App\Services\Dossiers\DossierSemanticSearchService;
use App\Services\Dossiers\OrganizationFileInventory;
use App\Services\Dossiers\OrganizationRagOverview;
use App\Services\GuestShell\GuestPageContextResolver;
use App\Services\GuestShell\GuestShellDisplayModeResolver;
use App\Services\GuestShell\GuestShellPolicyService;
use App\Services\GuestShell\GuestShellUsageService;
use App\Services\HelpRequestRelayService;
use App\Services\LoopGovernanceService;
use App\Services\Loops\AcceptationGroupeeDesDemandes;
use App\Services\Loops\LoopCardCompositionService;
use App\Services\Loops\LoopLifecycleService;
use App\Services\Loops\LoopPresetConfigurator;
use App\Services\Loops\PresetException;
use App\Services\LoopService;
use App\Services\TranslationOverrideService;
use App\Services\TranslationService;
use App\Services\UserDataLifecycleRegistry;
use App\Support\Ai\AiQualityReport;
use App\Support\Ai\NervousSystemMap;
use App\Support\Images\ImageVariantService;
use App\Support\Loops\CouvertureDeBoucle;
use App\Support\Loops\DemandesDAdhesionEnAttente;
use App\Support\Loops\LoopPermissionResolver;
use App\Support\Loops\LoopRoleRegistry;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrgAdminController extends Controller
{
    // TASK-1725 — l'image de couverture, partagee avec `LoopController`. Les
    // deux methodes vivaient en `private` la-bas ; elles sont desormais dans
    // `App\Support\Loops\CouvertureDeBoucle`, en UN exemplaire. Cyril,
    // 29/10 : « surtout ne pas les dupliquer ».
    use CouvertureDeBoucle;

    public function dashboard(Organization $organization, OrganizationDashboardMetrics $metrics): View
    {
        // TASK-1504 : tout ce que la page affiche vient d'UNE autorite ; la vue
        // ne calcule rien. Les quatre compteurs d'origine y sont, inchanges.
        return view('admin.org.dashboard', [
            'organization' => $organization,
            // TASK-1926 C4 (demande Cyril, 01/12) — « comme sur le dashboard
            // superadmin, la card qui permet de valider les invitations aux
            // boucles » : la MEME carte que sa page Boucles (TASK-1913 C5),
            // bornee a CETTE Organization. Ses boutons reviennent ici (`back()`).
            'demandesDAdhesion' => DemandesDAdhesionEnAttente::lister((string) $organization->id),
            // TASK-1916 C4 — les envois de demandes d'aide en attente dans ses Boucles.
            'relaisEnAttente' => app(HelpRequestRelayService::class)->enAttente((string) $organization->id, null, 5),
            'relaisEnAttenteTotal' => app(HelpRequestRelayService::class)->nombreEnAttente((string) $organization->id),
            'metrics' => $metrics->for($organization),
            'envoiNonTermine' => $metrics->plusAncienEnvoiNonTermine($organization),
        ]);
    }

    public function services(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = Service::where('organization_id', $orgId)->with(['user', 'category']);

        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'active' => $query->where('status', 'active')->whereNull('deleted_at'),
                'paused' => $query->where('status', 'paused')->whereNull('deleted_at'),
                'deleted' => $query->onlyTrashed(),
                default => null,
            };
        }

        $services = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.services', [
            'organization' => $organization,
            'services' => $services,
        ]);
    }

    public function requests(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = ServiceRequest::where('organization_id', $orgId)->with(['user', 'category']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }

        $requests = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.requests', [
            'organization' => $organization,
            'requests' => $requests,
        ]);
    }

    public function transactions(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = Transaction::where('organization_id', $orgId)->with(['buyer', 'seller', 'service']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->whereHas('buyer', fn ($u) => $u->where('name', 'like', '%'.$request->search.'%'))
                    ->orWhereHas('seller', fn ($u) => $u->where('name', 'like', '%'.$request->search.'%'));
            });
        }

        $transactions = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.transactions', [
            'organization' => $organization,
            'transactions' => $transactions,
        ]);
    }

    public function closeRequest(Organization $organization, string $serviceRequest): RedirectResponse
    {
        $serviceRequest = ServiceRequest::where('organization_id', $organization->id)->findOrFail($serviceRequest);
        $serviceRequest->update(['status' => 'closed']);

        return back()->with('success', 'Demande clôturée.');
    }

    /**
     * TASK-1513 — « Fichiers » : l'inventaire des documents de l'Organization
     * et l'etat de leur indexation.
     *
     * Cette page existe parce que la liste vivait jusqu'ici DANS la console
     * « IA & connaissances », ou elle n'est qu'un sous-produit : cette console
     * repond a « qu'est-ce que l'IA connait », donc elle ne montre que les
     * formats ingerables. Un `.zip` ou un `.png` y est invisible — alors que
     * savoir qu'un document ne sera JAMAIS indexe est une reponse, pas un
     * silence.
     */
    public function drives(Request $request, Organization $organization, OrganizationFileInventory $inventory): View
    {
        $filters = [
            'search' => (string) $request->query('search', ''),
            'dossier' => (string) $request->query('dossier', ''),
            'state' => (string) $request->query('state', ''),
            'sort' => (string) $request->query('sort', 'created_at'),
            'direction' => (string) $request->query('direction', 'desc'),
        ];

        return view('admin.org.drives', [
            'organization' => $organization,
            'files' => $inventory->forOrganization($organization, $filters),
            'options' => $inventory->filterOptions($organization),
            'filters' => $filters,
        ]);
    }

    /**
     * Remettre un fichier dans la file d'indexation. La SEULE ecriture de cet
     * ecran.
     *
     * Trois verifications, toutes cote serveur, et la premiere n'est pas
     * decorative : `DossierFile` ne porte AUCUN scope global de tenant, donc
     * le route-model-binding accepterait volontiers l'UUID d'un fichier d'une
     * autre Organization.
     */
    public function reindexDriveFile(Organization $organization, DossierFile $file, DossierFileIndexingDispatcher $dispatcher, OrganizationFileInventory $inventory): RedirectResponse
    {
        abort_unless((string) $file->organization_id === (string) $organization->getKey(), 404);
        abort_if($file->dossier_id === null, 404);
        abort_if(
            $inventory->stateOf((string) $file->mime_type, (string) $file->original_name, 0) === OrganizationFileInventory::STATE_NOT_INGESTIBLE,
            422,
        );

        $dispatcher->dispatchForFile($file);

        // « Mis en file », jamais « reindexe » : la queue est asynchrone, et on
        // n'affiche pas un etat qu'on n'a pas prouve.
        return back()->with('success', __('drives.reindex_queued', ['name' => $file->display_name ?: $file->original_name]));
    }

    public function loops(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        // A listing, nothing more (TASK-1079): editing and member management moved
        // to a dedicated page, so there is no reason to hydrate every member of
        // every Loop here. Counters are aggregated in SQL.
        $query = Loop::where('organization_id', $orgId)
            ->with(['creator', 'owner.user', 'owners.user', 'cards'])
            ->withCount([
                'activeMembers',
                'invitations',
                'invitations as pending_invitations_count' => fn ($q) => $q->where('status', LoopInvitation::STATUS_PENDING),
            ]);

        if ($request->filled('search')) {
            $query->where('name', 'like', '%'.$request->search.'%');
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'active' => $query->where('status', 'active'),
                'archived' => $query->where('status', 'archived'),
                default => null,
            };
        }

        // TASK-1913 C5 — filtre par type, comme `/admin/loops` : seuls les
        // types PRESENTS dans l'Organization sont proposes.
        $typesPresents = Loop::where('organization_id', $orgId)->distinct()->orderBy('type')->pluck('type');
        $selectedType = (string) $request->input('type', '');
        if ($selectedType !== '' && $typesPresents->contains($selectedType)) {
            $query->where('type', $selectedType);
        }

        $loops = $query->latest()->paginate(25)->withQueryString();
        $registre = app(LoopTypeRegistry::class);

        return view('admin.org.loops', [
            'organization' => $organization,
            'loops' => $loops,
            'loopTypes' => $registre->all(),
            'typeOptions' => $typesPresents->mapWithKeys(fn ($type) => [$type => $registre->label($type, $organization)]),
            'selectedType' => $selectedType,
            'totalLoops' => Loop::where('organization_id', $orgId)->count(),
            // TASK-1913 C5 — la carte des demandes d'adhesion, bornee a CETTE
            // Organization, et leur nombre par Boucle (une requete groupee).
            'demandesDAdhesion' => DemandesDAdhesionEnAttente::lister((string) $orgId),
            'demandesParBoucle' => DemandesDAdhesionEnAttente::compterParBoucle((string) $orgId),
        ]);
    }

    /**
     * TASK-1924 L2 (demande Cyril, 01/12) — « Historique de tous les
     * messages » de l'Organization, comme `/admin/messages` : onglets Tous /
     * ChatLoop / Echanges / Messages prives. Lecture seule, et TOUJOURS
     * bornee a `messages.organization_id` / `loop_messages.organization_id`
     * de l'Organization de l'URL : aucun « toutes les organisations » ici.
     */
    public function messages(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $filter = in_array($request->input('filter'), ['chatloop', 'exchanges', 'private', 'all'], true)
            ? (string) $request->input('filter')
            : 'all';
        $recherche = $request->filled('search') ? (string) $request->input('search') : null;
        $parPage = 25;

        $chercher = function ($query) use ($recherche) {
            if ($recherche !== null) {
                $query->where(function ($q) use ($recherche) {
                    $q->where('body', 'like', '%'.$recherche.'%')
                        ->orWhereHas('sender', fn ($u) => $u->where('name', 'like', '%'.$recherche.'%')
                            ->orWhere('first_name', 'like', '%'.$recherche.'%'));
                });
            }

            return $query;
        };
        $boucles = fn () => $chercher(LoopMessage::query()->where('organization_id', $orgId))
            ->with(['sender', 'loop:id,name']);
        // La nature d'une conversation est lue sur sa transaction, avec le
        // MEME predicat que l'ecran SuperAdmin (`directConversation()`).
        $echanges = fn (string $nature) => $chercher(Message::query()->where('organization_id', $orgId))
            ->whereHas('transaction', fn ($q) => $nature === 'private'
                ? $q->directConversation()
                : $q->whereNot(fn ($complement) => $complement->directConversation()))
            ->with(['sender', 'transaction']);

        $messages = match ($filter) {
            'chatloop' => $boucles()->latest()->paginate($parPage)->withQueryString(),
            'exchanges' => $echanges('exchanges')->latest()->paginate($parPage)->withQueryString(),
            'private' => $echanges('private')->latest()->paginate($parPage)->withQueryString(),
            default => $this->historiqueUnifie(
                $boucles()->latest()->limit(500)->get()->each->setAttribute('message_type', 'chatloop'),
                $chercher(Message::query()->where('organization_id', $orgId))->with(['sender', 'transaction'])->latest()->limit(500)->get()
                    ->each(fn ($message) => $message->setAttribute('message_type', $message->transaction?->isDirectConversation() ? 'private' : 'exchange')),
                $parPage,
            ),
        };

        return view('admin.org.messages', [
            'organization' => $organization,
            'messages' => $messages,
            'filter' => $filter,
        ]);
    }

    /** TASK-1924 L2 — l'onglet « Tous » : les deux tables, du plus recent au plus ancien. */
    private function historiqueUnifie(Collection $boucles, Collection $echanges, int $parPage): LengthAwarePaginator
    {
        $tous = $boucles->concat($echanges)->sortByDesc('created_at')->values();
        $page = Paginator::resolveCurrentPage();

        return (new LengthAwarePaginator(
            $tous->forPage($page, $parPage)->values(),
            $tous->count(),
            $parPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        ))->withQueryString();
    }

    public function blog(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = BlogPost::where('organization_id', $orgId)->with(['user', 'category']);

        if ($request->filled('search')) {
            $query->where('title', 'like', '%'.$request->search.'%');
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'draft' => $query->where('status', 'draft'),
                'published' => $query->where('status', 'published'),
                default => null,
            };
        }

        $posts = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.blog', [
            'organization' => $organization,
            'posts' => $posts,
        ]);
    }

    /**
     * Edit a Loop from the Organization admin: name, description, type.
     *
     * Strictly tenant-scoped, and deliberately narrow — the full editing
     * surface stays in LoopController rather than being duplicated here.
     */
    /**
     * Dedicated edit page for one Loop.
     *
     * Everything that acts on a Loop lives here rather than being crammed into
     * the listing table: identity, type and its card composition, members, and
     * the invitation figures.
     */
    public function editLoop(Organization $organization, Loop $loop): View
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $registry = app(LoopTypeRegistry::class);

        $loop->load(['creator', 'owner.user', 'activeMembers.user', 'cards']);
        $loop->loadCount([
            'activeMembers',
            'invitations',
            'invitations as pending_invitations_count' => fn ($q) => $q->where('status', LoopInvitation::STATUS_PENDING),
        ]);

        $memberIds = $loop->activeMembers->pluck('user_id');

        return view('admin.org.loop-edit', [
            'organization' => $organization,
            'loop' => $loop,
            // `selectableFor` et non `all()` : l'ecran offrait des types que le
            // serveur refuse desormais, donc un cul-de-sac. Il garde celui que
            // la Boucle porte, meme ferme — l'ecran plateforme fait deja ainsi.
            //
            // **Dans la portee de l'Organization** : sans elle, un type qu'elle
            // a cree n'etait pas propose chez elle, et un type qu'elle a renomme
            // s'affichait sous son nom commun.
            'loopTypes' => $registry->selectableFor($loop->type, $organization),
            'currentType' => $registry->resolve($loop->type),
            // What the type prescribes, so the admin can tell the baseline apart
            // from what this Loop added on its own. **Dans la portee de
            // l'Organization** : c'est son socle surcharge qui fait baseline
            // ici, pas celui de la Plateforme — la dette laissee par TASK-1120.
            'presetCards' => $registry->cardsFor($loop->type, $organization),
            // La capacite reelle **de la route visee** : configureLoop() exige
            // l'appartenance a l'Organization (garde tenant stricte), la ou ce
            // present ecran laisse passer le SuperAdmin. Sans ce troisieme
            // terme, un SuperAdmin d'une autre Organization voyait un bouton
            // qui menait a une 404 — constate en recette. Lui a son ecran
            // plateforme ; le bouton scope est pour l'admin d'Organization.
            'canConfigureCards' => ! $loop->isArchived()
                && auth()->user()?->organization_id === $organization->id
                && app(LoopPresetConfigurator::class)->canConfigure(auth()->user(), $loop),
            'composition' => app(LoopCardCompositionService::class)->compositionFor($loop),
            'candidates' => User::assignable()
                ->where('organization_id', $organization->id)
                ->whereNotIn('id', $memberIds)
                ->orderBy('name')
                ->get(['id', 'name', 'first_name', 'email']),
        ]);
    }

    /**
     * Turn one card on or off, within this Organization only.
     *
     * The tenant check comes first and is not negotiable: a forged Loop id from
     * another Organization is a 404 before anything else is read. The same
     * service as the platform admin does the writing — the business rules live
     * in one place, not in two controllers.
     */
    public function updateLoopCards(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);
        abort_unless(app(LoopPermissionResolver::class)->can($request->user(), $loop, 'loops.manage_cards'), 403);

        $data = $request->validate([
            'card_key' => 'required|string',
            'enabled' => 'required|boolean',
        ]);

        $service = app(LoopCardCompositionService::class);

        try {
            $data['enabled']
                ? $service->enable($loop, $data['card_key'])
                : $service->disable($loop, $data['card_key']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __($data['enabled'] ? 'loops.cards_enabled' : 'loops.cards_disabled'));
    }

    /**
     * TASK-1725 (demande Cyril, 29/10) — l'admin d'Organization cree ses Boucles.
     *
     * Le formulaire n'offre PAS de selecteur d'Organization, a la difference de
     * celui du SuperAdmin : celle de l'URL est la seule possible, et la proposer
     * au choix inviterait a fabriquer une Boucle chez le voisin.
     *
     * Les candidats au role de responsable sont les membres de CETTE
     * Organization, assignables — la meme portee que la regle de validation de
     * `storeLoop()`. Les deux doivent rester d'accord : une liste plus large que
     * la regle offrirait des choix refuses a l'envoi.
     */
    public function createLoop(Organization $organization): View
    {
        return view('admin.org.loop-create', [
            'organization' => $organization,
            'types' => app(LoopTypeRegistry::class)->selectableFor(null, $organization),
            'responsables' => User::assignable()
                ->where('organization_id', $organization->id)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    /**
     * TASK-1725 — la creation elle-meme.
     *
     * Elle passe par `LoopService::createLoopForOrg()`, l'autorite deja employee
     * par le SuperAdmin. Rien n'est recopie ici : le slug unique, le type, le
     * preset de cartes et l'adhesion du responsable sont son affaire, et une
     * seconde implementation aurait diverge au premier champ ajoute.
     *
     * ## Le responsable est OBLIGATOIRE, et c'est un choix (arbitrage Cyril)
     *
     * Le SuperAdmin peut provisionner une Boucle SANS responsable — commentaire
     * de TASK-1679 : « une Boucle se provisionne avant que son responsable
     * metier n'existe comme compte ». L'admin d'Organization, lui, connait ses
     * membres, et une Boucle sans proprietaire est precisement la dette que
     * TASK-1679 a du nettoyer.
     *
     * ## L'Organization vient de l'URL, jamais de la requete
     *
     * `$organization` est lie par la route, derriere `OrgAdminMiddleware`. Aucun
     * `organization_id` n'est lu dans le formulaire : un champ cache suffirait
     * sinon a creer chez un autre locataire. La garde d'appartenance du
     * responsable est reverifiee APRES la validation, parce qu'une garde qui ne
     * s'applique qu'une fois n'est pas une garde.
     */
    public function storeLoop(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'visibility' => ['required', 'in:public,private'],
            'owner_id' => [
                'required',
                Rule::exists('users', 'id')
                    ->where('organization_id', $organization->id)
                    ->whereNull('banned_at'),
            ],
            'type' => ['nullable', Rule::in(app(LoopTypeRegistry::class)->availableKeys())],
        ]);

        $owner = User::assignable()->findOrFail($data['owner_id']);

        if ($owner->organization_id !== $organization->id) {
            abort(403, __('admin.owner_must_belong_to_org'));
        }

        $loop = app(LoopService::class)->createLoopForOrg(
            $owner,
            $organization->id,
            $data['name'],
            $data['description'] ?? null,
            $data['visibility'],
            null,
            Loop::ACCESS_REQUEST,
            $data['type'] ?? null,
            creator: $request->user(),
        );

        return redirect()
            ->route('organization.admin.loops.edit', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with('success', __('admin.org_admin_loop_created'));
    }

    public function updateLoop(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $registry = app(LoopTypeRegistry::class);

        // TASK-1725 (demande Cyril, 29/10) — la couverture entre dans les champs
        // modifiables. Les regles viennent du trait partage, elles ne sont pas
        // reecrites ici : c'est le second endroit ou une divergence se serait
        // installee entre cet ecran et celui des membres.
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', 'string'],
            // TASK-1872 correctif 07 — deleguer la composition de CETTE
            // Boucle a son proprietaire. Meme champ, memes trois etats que
            // sur l'ecran SuperAdmin : une seule semantique pour les deux.
            'owner_may_compose' => ['nullable', 'in:0,1'],
            // TASK-1885 C7 — le Pitch, aussi gere par l'admin d'Organization.
            'pitch' => Loop::pitchRules(),
        ] + $this->reglesDeCouverture());

        if (! $registry->exists($data['type'])) {
            return back()->with('error', __('loops.type_invalid'));
        }

        // Meme regle que les deux autres chemins, lue au registre : un type
        // retire des choix ne s'assigne pas, mais garder le sien reste permis.
        if (! $registry->isAssignableTo($data['type'], $loop->type)) {
            return back()->with('error', __('loops.type_unavailable'));
        }

        $aEcrire = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'type' => $data['type'],
            // TASK-1872 correctif 07 — la chaine vide du `<select>` veut dire
            // « herite du reglage de l'Organization », et doit atterrir en
            // `null`. Sans ce test elle deviendrait `false` au cast booleen,
            // c'est-a-dire un REFUS explicite pose par un formulaire ou
            // personne n'a rien choisi.
            'owner_may_compose' => ($data['owner_may_compose'] ?? '') === ''
                ? null
                : (bool) $data['owner_may_compose'],
        ];

        // TASK-1725 — `false` veut dire « n'y touche pas », et il faut le
        // distinguer de `null` qui veut dire « efface ». Les confondre viderait
        // la couverture a chaque enregistrement ou le champ reste vide,
        // c'est-a-dire presque tous.
        $couverture = $this->couvertureDemandee($request, $loop);

        if ($couverture !== false) {
            $aEcrire['cover_image_path'] = $couverture;
        }

        // TASK-1885 C7 — absent = inchange ; vide = efface.
        if (array_key_exists('pitch', $data)) {
            $aEcrire['pitch'] = Loop::normaliserPitch($data['pitch']);
        }

        $loop->update($aEcrire);

        $added = $registry->applyPreset($loop->fresh());

        return redirect()
            ->route('organization.admin.loops.edit', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with('success', $added === []
            ? __('loops.type_changed_no_card')
            : __('loops.type_changed', [
                'cards' => collect($added)->map(fn ($k) => $registry->cardLabel($k))->implode(', '),
            ]));
    }

    /**
     * Change a member's role from the Organization admin.
     *
     * Tenant-scoped twice over: the Loop must belong to this Organization, and
     * the membership must belong to that Loop. Same governance service as the
     * global screen — the business rule is not duplicated.
     */
    /**
     * TASK-1693 bug O — transferer la propriete, cote admin d'Organization.
     *
     * Miroir exact de l'ecran global : l'admin d'Organization bute sur le MEME
     * invariant, et le laisser sans ce geste aurait ete un arret arbitraire —
     * le defaut est le meme, l'ecran est le meme composant. Meme service, donc
     * aucune regle dupliquee.
     */
    public function transferLoopOwnership(Request $request, Organization $organization, Loop $loop, LoopMember $member): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);
        abort_if($member->loop_id !== $loop->id, 404);

        $data = $request->validate(['successor_id' => ['required', 'uuid']]);

        $successeur = LoopMember::where('loop_id', $loop->id)
            ->where('id', $data['successor_id'])
            ->first();

        abort_if($successeur === null, 404);

        $result = app(LoopGovernanceService::class)->transferOwnership($member, $successeur);

        return redirect()
            ->route('organization.admin.loops.edit', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with(
                $result === LoopGovernanceService::RESULT_OK ? 'success' : 'error',
                $result === LoopGovernanceService::RESULT_OK
                    ? __('loops.governance_ownership_transferred')
                    : __('loops.governance_refused'),
            );
    }

    public function updateLoopMemberRole(Request $request, Organization $organization, Loop $loop, LoopMember $member): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);
        abort_if($member->loop_id !== $loop->id, 404);

        // TASK-1693 bug P — la derogation « dernier proprietaire » doit etre
        // DEMANDEE par la requete, champ `allow_last_owner`. Un changement de
        // role ordinaire continue donc de se faire refuser, et seul le bouton
        // qui porte la confirmation explicite peut orpheliner une Boucle.
        $result = app(LoopGovernanceService::class)->changeRole($member, (string) $request->input('role'), $request->boolean('allow_last_owner'));

        return redirect()
            ->route('organization.admin.loops.edit', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with(
                $result === LoopGovernanceService::RESULT_OK ? 'success' : 'error',
                match ($result) {
                    LoopGovernanceService::RESULT_OK => __('loops.governance_changed'),
                    LoopGovernanceService::RESULT_LAST_OWNER => __('loops.governance_refused_last_owner'),
                    default => __('loops.governance_refused'),
                },
            );
    }

    /**
     * Archiver ou reactiver une Boucle depuis l'administration d'Organization.
     *
     * La mutation elle-meme a quitte ce controleur : elle vit dans
     * LoopLifecycleService, avec les trois autres ecrans qui la faisaient chacun
     * a leur maniere. Celui-ci ne verifiait aucune permission — il la demande
     * desormais comme tout le monde.
     */
    /**
     * Le configurateur, vu depuis l'Organization.
     *
     * Meme service, meme vue, memes regles que l'ecran plateforme : seules les
     * routes changent. Dupliquer l'ecran aurait garanti qu'ils divergent.
     */
    public function configureLoop(Request $request, Organization $organization, Loop $loop): View
    {
        abort_if($loop->organization_id !== $organization->id, 404);
        // Second verrou : le middleware du prefixe admin refuse deja quelqu'un
        // d'une autre Organization. On ne s'en remet pas a lui seul — la
        // strictesse tenant ne se deduit pas d'une couche qu'on ne controle pas
        // depuis ici.
        abort_if($request->user()?->organization_id !== $organization->id, 404);

        $configurator = app(LoopPresetConfigurator::class);

        abort_unless($configurator->canConfigure($request->user(), $loop), 403);

        return view('admin.loops.configure', [
            'loop' => $loop,
            'composition' => $configurator->describe($loop),
            // Dans la portee de l'Organization, comme le chemin plateforme.
            'types' => app(LoopTypeRegistry::class)->selectableFor($loop->type, $organization),
            'organization' => $organization,
            'backUrl' => route('organization.admin.loops.edit', [
                'organization' => $organization->slug, 'loop' => $loop->id,
            ]),
            'scopedRoutes' => [
                'compose' => route('organization.admin.loops.compose', [
                    'organization' => $organization->slug, 'loop' => $loop->id,
                ]),
                'preset' => route('organization.admin.loops.preset.apply', [
                    'organization' => $organization->slug, 'loop' => $loop->id,
                ]),
            ],
        ]);
    }

    public function composeLoopCards(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'action' => 'required|in:enable,disable,replace,restore,promote,demote',
            'card_key' => 'nullable|string',
            'incoming_key' => 'nullable|string',
        ]);

        $configurator = app(LoopPresetConfigurator::class);
        $user = $request->user();

        try {
            $message = match ($data['action']) {
                'enable' => tap(__('loops.preset_enabled'), fn () => $configurator->enable($user, $loop, $data['card_key'] ?? '')),
                'disable' => tap(__('loops.preset_disabled'), fn () => $configurator->disable($user, $loop, $data['card_key'] ?? '')),
                'replace' => tap(__('loops.preset_replaced'), fn () => $configurator->replace($user, $loop, $data['card_key'] ?? '', $data['incoming_key'] ?? '')),
                'promote' => tap(__('loops.tools_promoted'), fn () => $configurator->promote($user, $loop, $data['card_key'] ?? '')),
                'demote' => tap(__('loops.tools_demoted'), fn () => $configurator->demote($user, $loop, $data['card_key'] ?? '')),
                default => __('loops.preset_restored', ['count' => count($configurator->restorePreset($user, $loop))]),
            };
        } catch (PresetException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $message);
    }

    public function applyLoopPreset(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'type' => 'required|string',
            'deactivate_absent' => 'nullable|boolean',
        ]);

        try {
            app(LoopPresetConfigurator::class)->applyPreset(
                $request->user(), $loop, $data['type'], (bool) ($data['deactivate_absent'] ?? false),
            );
        } catch (PresetException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('loops.preset_applied', [
            'type' => app(LoopTypeRegistry::class)->label($data['type'], $loop->organization),
        ]));
    }

    /**
     * La politique de composition de l'Organization.
     *
     * Deux valeurs, et c'est tout : verrouille, ou proprietaires autorises.
     * Une delegation plus fine demanderait sa propre table, et personne ne l'a
     * demandee.
     */
    public function updateCompositionPolicy(Request $request, Organization $organization): RedirectResponse
    {
        abort_unless($request->user()?->is_admin || $organization->admin_id === $request->user()?->id, 403);

        $data = $request->validate([
            'policy' => ['required', Rule::in(Organization::COMPOSITION_POLICIES)],
        ]);

        $organization->update(['loop_composition_policy' => $data['policy']]);

        return back()->with('success', __('loops.preset_policy_saved'));
    }

    public function toggleLoopActive(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $lifecycle = app(LoopLifecycleService::class);
        $wasActive = $loop->isActive();

        $result = $wasActive
            ? $lifecycle->archive($request->user(), $loop)
            : $lifecycle->reactivate($request->user(), $loop);

        if ($result === LoopLifecycleService::RESULT_DENIED) {
            abort(403);
        }

        $action = $wasActive ? 'archived' : 'reactivated';

        return back()->with('success', __("navigation.org_admin_loop_{$action}"));
    }

    public function addLoopMember(Request $request, Organization $organization, Loop $loop): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'user_id' => [
                'required',
                Rule::exists('users', 'id')
                    ->where('organization_id', $organization->id)
                    ->whereNull('banned_at'),
            ],
            'role' => ['nullable', Rule::in(LoopRoleRegistry::CANONICAL)],
        ]);

        $user = User::assignable()->findOrFail($data['user_id']);
        // Checked again on the resolved model, not only through the validation
        // rule: tenant strictness is not something to infer from a query scope.
        abort_if($user->organization_id !== $organization->id, 422, __('loops.not_member'));

        try {
            // TASK-1693 bug L — meme regle que le SuperAdmin : l'admin
            // d'Organization qui ajoute quelqu'un decide sa demande.
            app(LoopService::class)->addMemberByUserId($loop, $data['user_id'], $data['role'] ?? LoopRoleRegistry::MEMBER, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('loops.member_added'));
    }

    public function removeLoopMember(Organization $organization, Loop $loop, LoopMember $member): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);
        abort_if($member->loop_id !== $loop->id, 404);

        app(LoopService::class)->removeMember($member);

        return back()->with('success', __('loops.member_removed'));
    }

    /**
     * TASK-1913 C5 — decider une demande d'adhesion depuis la page Boucles de
     * l'Organization. MEME service et MEME autorisation (`manageJoinRequests`)
     * que la Boucle elle-meme et que le SuperAdmin ; la demande doit
     * appartenir a CETTE Boucle de CETTE Organization.
     */
    public function acceptLoopJoinRequest(Request $request, Organization $organization, Loop $loop, string $joinRequest): RedirectResponse
    {
        return $this->decideLoopJoinRequest($request, $organization, $loop, $joinRequest, true);
    }

    public function rejectLoopJoinRequest(Request $request, Organization $organization, Loop $loop, string $joinRequest): RedirectResponse
    {
        return $this->decideLoopJoinRequest($request, $organization, $loop, $joinRequest, false);
    }

    private function decideLoopJoinRequest(Request $request, Organization $organization, Loop $loop, string $joinRequestId, bool $accepte): RedirectResponse
    {
        abort_if($loop->organization_id !== $organization->id, 404);

        $demande = LoopJoinRequest::query()->withoutGlobalScopes()
            ->whereKey($joinRequestId)
            ->where('loop_id', $loop->id)
            ->where('organization_id', $organization->id)
            ->firstOrFail();

        $this->authorize('manageJoinRequests', $loop);

        try {
            $accepte
                ? app(LoopService::class)->acceptJoinRequest($demande, $request->user())
                : app(LoopService::class)->rejectJoinRequest($demande, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back(fallback: route('organization.admin.loops', $organization))
            ->with('success', __($accepte ? 'admin.loop_join_request_accepted' : 'admin.loop_join_request_rejected'));
    }

    /** TASK-1913 C5 — l'acceptation groupee de C2, bornee a CETTE Organization. */
    public function acceptLoopJoinRequestsSelection(Request $request, Organization $organization, AcceptationGroupeeDesDemandes $acceptation): RedirectResponse
    {
        $ids = $request->validate([
            'demandes' => ['required', 'array', 'min:1', 'max:50'],
            'demandes.*' => ['required', 'string', 'distinct'],
        ])['demandes'];

        $demandes = $acceptation->enAttente($ids, (string) $organization->id);

        foreach ($demandes as $demande) {
            $this->authorize('manageJoinRequests', $demande->loop);
        }

        $acceptees = $acceptation->accepter($demandes, $request->user());

        return back(fallback: route('organization.admin.loops', $organization))
            ->with('success', trans_choice('admin.join_requests_grouped_accepted', $acceptees, ['count' => $acceptees]));
    }

    public function publishBlogPost(Organization $organization, BlogPost $blogPost): RedirectResponse
    {
        abort_if($blogPost->organization_id !== $organization->id, 404);

        $blogPost->update([
            'status' => 'published',
            'published_at' => now(),
        ]);

        return back()->with('success', __('navigation.org_admin_post_published'));
    }

    public function users(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = User::where('organization_id', $orgId);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->search.'%')
                    ->orWhere('email', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'banned' => $query->whereNotNull('banned_at'),
                'active' => $query->whereNull('banned_at'),
                // TASK-1938 C7 (demande Cyril, 07/12) — « a reactiver » : non bloque, aucune
                // connexion depuis 30 jours (jamais connecte compris). Meme regle que le
                // compteur du tableau de bord (`OrganizationDashboardMetrics::membresAReactiver`).
                'inactive' => OrganizationDashboardMetrics::membresAReactiver($query, now()),
                default => null,
            };
        }

        $direction = $request->direction === 'asc' ? 'asc' : 'desc';

        match ($request->sort) {
            'name' => $query->orderBy('name', $direction),
            'email' => $query->orderBy('email', $direction),
            'created_at' => $query->orderBy('created_at', $direction),
            'points_balance' => $query->orderBy('points_balance', $direction),
            'is_admin' => $query->orderBy('is_admin', $direction),
            'status' => $query->orderByRaw('banned_at IS NULL '.($direction === 'asc' ? 'ASC' : 'DESC').', banned_at '.$direction),
            default => $query->latest(),
        };

        $users = $query->paginate(25)->withQueryString();

        return view('admin.org.users', [
            'organization' => $organization,
            'users' => $users,
        ]);
    }

    /**
     * TASK-1716 — le SECOND chemin de reactivation trouve par l'audit.
     *
     * C'etait le plus dangereux des deux : un TOGGLE aveugle
     * (`$user->banned_at ? null : now()`). Sur un compte ferme par son
     * proprietaire, le bouton s'affichait « Debannir » et le clic rouvrait le
     * compte — un administrateur d'Organization n'a aucun moyen de deviner,
     * depuis cet ecran, qu'il ne regardait pas une sanction.
     *
     * Et contrairement au SuperAdmin, il n'obtient PAS d'action de
     * reouverture : arbitrer une fermeture volontaire n'est pas une
     * prerogative de tenant. Le refus renvoie vers le SuperAdmin, seul a
     * disposer de `reopenUser()`.
     */
    /**
     * TASK-1938 C8 (demande Cyril, 07/12) — « Se connecter sous » pour l'admin d'Organization,
     * « simplement de son organisation ». Une seule regle, lue par le bouton de la liste des
     * membres ET par `loginAsUser()` : la raison du refus, ou null si c'est permis.
     * Memes refus que le SuperAdmin (soi, banni, administrateur plateforme), plus : un compte
     * d'une autre Organization, l'administrateur de cette Organization, un compte ferme par son
     * proprietaire, et une session deja « connectee sous » (le retour perdrait le compte d'origine).
     */
    public static function refusConnexionSous(Organization $organization, User $cible, User $acteur): ?string
    {
        return match (true) {
            $cible->organization_id !== $organization->id => __('admin.login_as_other_organization'),
            $cible->id === $acteur->id => __('admin.login_as_self'),
            (bool) $cible->banned_at => __('admin.login_as_banned'),
            (bool) $cible->is_admin, $cible->id === $organization->admin_id => __('admin.login_as_admin'),
            $cible->estFermeVolontairement() => __('admin.login_as_closed'),
            session()->has('admin_original_id') => __('admin.login_as_nested'),
            default => null,
        };
    }

    public function loginAsUser(Request $request, Organization $organization, User $user): RedirectResponse
    {
        abort_if($user->organization_id !== $organization->id, 404);

        if ($refus = self::refusConnexionSous($organization, $user, auth()->user())) {
            return back()->with('error', $refus);
        }

        Log::info('org_admin.login_as', [
            'organization_id' => $organization->id,
            'admin_id' => auth()->id(),
            'user_id' => $user->id,
        ]);

        // Meme cle que le SuperAdmin : le bandeau « Connecte sous » et son bouton de retour
        // s'affichent partout ; le retour ramene a la liste des membres de CETTE Organization.
        // TASK-1950 correctif 4 — venu de l'annuaire, il ramene a la page de l'annuaire d'ou
        // l'on est parti (`retour`), avec la meme garde de chemin interne que `vers`.
        $retour = $request->input('retour');
        session()->put('admin_original_id', auth()->id());
        auth()->login($user);
        session()->regenerate();
        session()->put('admin_original_return', is_string($retour) && AdminController::estCheminInterne($retour)
            ? $retour
            : route('organization.admin.users', $organization, false));

        return redirect('/');
    }

    public function toggleUserBan(Organization $organization, User $user): RedirectResponse
    {
        abort_if($user->organization_id !== $organization->id, 404);

        if ($user->estFermeVolontairement()) {
            return back()->with('error', __('admin.users_closed_org_admin_refused'));
        }

        $user->update([
            'banned_at' => $user->banned_at ? null : now(),
        ]);

        $action = $user->banned_at ? 'banned' : 'unbanned';

        return back()->with('success', __("navigation.org_admin_user_{$action}"));
    }

    // ── User deletion dry-run (org-admin) ─────────────────────────────────────

    public function deletePreview(Organization $organization, User $user): View
    {
        abort_if($user->organization_id !== $organization->id, 404);

        $counts = $this->countUserRelations($organization, $user);

        $sameOrgUsers = User::where('organization_id', $organization->id)
            ->assignable()
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get();

        return view('admin.org.users.delete-preview', compact('organization', 'user', 'counts', 'sameOrgUsers'));
    }

    public function deleteUser(Request $request, Organization $organization, User $user): View
    {
        abort_if($user->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'confirmation' => 'required|string',
            'transfer_to' => [
                'nullable',
                'uuid',
                Rule::exists('users', 'id')
                    ->where('organization_id', $organization->id)
                    ->whereNull('banned_at'),
            ],
        ]);

        if ($data['confirmation'] !== $user->name) {
            return $this->deletePreview($organization, $user);
        }

        $counts = $this->countUserRelations($organization, $user);

        if (! empty($data['transfer_to'])) {
            $transferTo = User::assignable()->find($data['transfer_to']);
            if ($transferTo && $transferTo->organization_id === $organization->id) {
                $counts['transfer'] = $this->estimateTransferCounts($organization, $user, $data['transfer_to']);
            }
        }

        $counts['preview_only'] = true;

        $sameOrgUsers = User::where('organization_id', $organization->id)
            ->assignable()
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get();

        return view('admin.org.users.delete-preview', compact('organization', 'user', 'counts', 'sameOrgUsers'));
    }

    private function countUserRelations(Organization $organization, User $user): array
    {
        return app(UserDataLifecycleRegistry::class)->preview($user, $organization);
    }

    private function estimateTransferCounts(Organization $organization, User $user, string $transferToId): array
    {
        return app(UserDataLifecycleRegistry::class)->transferEstimate($user, $transferToId, $organization);
    }

    public function categories(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        $query = Category::where('organization_id', $orgId)
            ->with(['skills'])
            ->withCount(['services', 'serviceRequests', 'skills']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name_b2c', 'like', '%'.$request->search.'%')
                    ->orWhere('name_b2b', 'like', '%'.$request->search.'%');
            });
        }

        $categories = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.categories', [
            'organization' => $organization,
            'categories' => $categories,
        ]);
    }

    public function createCategory(Organization $organization): View
    {
        return view('admin.org.categories-form', [
            'organization' => $organization,
            'category' => null,
        ]);
    }

    public function storeCategory(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'name_b2c' => 'required|string|max:100',
            'name_b2b' => 'required|string|max:100',
            'color' => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
        ]);

        $data['slug'] = Str::slug($data['name_b2c']);
        $data['organization_id'] = $organization->id;
        $category = Category::create($data);

        if ($request->has('skills')) {
            $skillNames = array_filter($request->input('skills', []), fn ($name) => ! empty(trim($name)));
            foreach ($skillNames as $skillName) {
                $category->skills()->create([
                    'name' => $skillName,
                    'slug' => Str::slug($skillName),
                    'organization_id' => $organization->id,
                ]);
            }
        }

        return redirect()->route('organization.admin.categories', [
            'organization' => $organization->slug,
        ])->with('success', 'Catégorie créée.');
    }

    public function editCategory(Organization $organization, Category $category): View
    {
        abort_if($category->organization_id !== $organization->id, 404);

        $category->load('skills');

        return view('admin.org.categories-form', [
            'organization' => $organization,
            'category' => $category,
        ]);
    }

    public function updateCategory(Request $request, Organization $organization, Category $category): RedirectResponse
    {
        abort_if($category->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'name_b2c' => 'required|string|max:100',
            'name_b2b' => 'required|string|max:100',
            'color' => 'required|string|regex:/^#[0-9a-fA-F]{6}$/',
        ]);

        $data['slug'] = Str::slug($data['name_b2c']);
        $category->update($data);

        if ($request->has('skills')) {
            $skillNames = array_filter($request->input('skills', []), fn ($name) => ! empty(trim($name)));
            $existingSkills = $category->skills->keyBy('name');
            foreach ($skillNames as $skillName) {
                if (! $existingSkills->has($skillName)) {
                    $category->skills()->create([
                        'name' => $skillName,
                        'slug' => Str::slug($skillName),
                        'organization_id' => $organization->id,
                    ]);
                }
            }
            $skillsToDelete = $category->skills->whereNotIn('name', $skillNames);
            $skillsToDelete->each->delete();
        }

        return redirect()->route('organization.admin.categories', [
            'organization' => $organization->slug,
        ])->with('success', 'Catégorie mise à jour.');
    }

    public function destroyCategory(Organization $organization, Category $category): RedirectResponse
    {
        abort_if($category->organization_id !== $organization->id, 404);

        if ($category->services()->count() > 0 || $category->serviceRequests()->count() > 0) {
            return back()->with('error', 'Impossible de supprimer une catégorie utilisée par des services ou demandes.');
        }

        $category->skills()->delete();
        $category->delete();

        return redirect()->route('organization.admin.categories', [
            'organization' => $organization->slug,
        ])->with('success', 'Catégorie supprimée.');
    }

    public function storeCategorySkill(Request $request, Organization $organization, Category $category): RedirectResponse
    {
        abort_if($category->organization_id !== $organization->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:100',
        ]);

        Skill::create([
            'category_id' => $category->id,
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'organization_id' => $organization->id,
        ]);

        return back()->with('success', 'Compétence ajoutée.');
    }

    public function destroyCategorySkill(Organization $organization, Skill $skill): RedirectResponse
    {
        abort_if($skill->organization_id !== $organization->id, 404);

        $skill->delete();

        return back()->with('success', 'Compétence supprimée.');
    }

    public function reports(Request $request, Organization $organization): View
    {
        $orgId = $organization->id;
        // TASK-1904 (decision MASTER D3) — l'administrateur d'organisation ne
        // lit JAMAIS un signalement « Securite des enfants » : superadmin seul.
        $query = BugReport::where('organization_id', $orgId)->visibleByOrganizationAdmin()->with('reporter');

        if ($request->filled('category') && in_array($request->category, BugReport::CATEGORIES, true)) {
            $query->where('category', $request->category);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where('reason', 'like', '%'.$request->search.'%');
        }

        $bugReports = $query->latest()->paginate(25)->withQueryString();

        return view('admin.org.reports', [
            'organization' => $organization,
            'bugReports' => $bugReports,
        ]);
    }

    public function resolveBugReport(Organization $organization, BugReport $bugReport): RedirectResponse
    {
        abort_if($bugReport->organization_id !== $organization->id, 404);
        // TASK-1904 (D3) — ni lu ni resolu par l'organisation.
        abort_if($bugReport->isChildSafety(), 404);

        // TASK-1905 — l'auteur et la date de la resolution entrent dans l'historique.
        DB::transaction(function () use ($bugReport): void {
            $bugReport->update([
                'status' => 'resolved',
                'fixed_at' => now(),
            ]);
            $bugReport->recordAction(BugReportAction::RESOLVED, auth()->user());
        });

        return back()->with('success', __('navigation.org_admin_report_resolved'));
    }

    public function invitations(Organization $organization): View
    {
        $orgId = $organization->id;
        $referrals = Referral::where('organization_id', $orgId)
            // TASK-1926 C6 — la relation s'appelle `referred` : `referredUser`
            // n'existait pas et la page rendait une erreur 500.
            ->with(['referrer', 'referred'])
            ->latest()
            ->paginate(25);

        return view('admin.org.invitations', [
            'organization' => $organization,
            'referrals' => $referrals,
        ]);
    }

    public function translations(
        Request $request,
        Organization $organization,
        TranslationOverrideService $overrideService,
    ): View {
        $translationService = app(TranslationService::class);
        $entries = $translationService->all();
        $groups = collect($translationService->getGroups());

        $orgId = $organization->id;
        $activeGroup = $request->input('group', '_all');
        $activeStatus = $request->input('status', '_all');
        $search = $request->input('search', '');

        $overrides = TranslationOverride::query()
            ->forOrganization($orgId)
            ->with(['createdBy'])
            ->latest()
            ->get()
            ->keyBy(fn (TranslationOverride $o) => "{$o->group}.{$o->key}:{$o->locale}");

        $entries = $entries->filter(function ($entry) use ($activeGroup, $activeStatus, $search, $overrides): bool {
            if ($activeGroup !== '_all' && $entry['group'] !== $activeGroup) {
                return false;
            }
            if ($activeStatus === 'OVERRIDDEN') {
                $hasOverride = isset($overrides["{$entry['group']}.{$entry['key']}:fr"])
                    || isset($overrides["{$entry['group']}.{$entry['key']}:en"]);
                if (! $hasOverride) {
                    return false;
                }
            } elseif ($activeStatus !== '_all' && $entry['status'] !== $activeStatus) {
                return false;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $fr = is_array($entry['fr'] ?? null) ? '' : (string) ($entry['fr'] ?? '');
                $en = is_array($entry['en'] ?? null) ? '' : (string) ($entry['en'] ?? '');
                if (! str_contains(mb_strtolower($entry['group']), $needle)
                    && ! str_contains(mb_strtolower($entry['key']), $needle)
                    && ! str_contains(mb_strtolower($fr), $needle)
                    && ! str_contains(mb_strtolower($en), $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $overriddenCount = $entries->filter(fn ($e) => isset($overrides["{$e['group']}.{$e['key']}:fr"])
            || isset($overrides["{$e['group']}.{$e['key']}:en"])
        )->count();

        $remainingCount = $entries->count() - $overriddenCount;

        $stats = [
            'total' => $entries->count(),
            'ok' => $entries->where('status', 'OK')->count(),
            'missing_fr' => $entries->where('status', 'MISSING_FR')->count(),
            'missing_en' => $entries->where('status', 'MISSING_EN')->count(),
            'overridden' => $overriddenCount,
            'remaining' => $remainingCount,
        ];

        // TASK-1502 (P0 audit 1501) : la page rendait les 6 123 entrees d'un coup,
        // chacune avec sa modale et son formulaire — 128 Mo epuises, HTTP 500 pour
        // tout admin d'organisation. Les statistiques restent calculees sur
        // l'ensemble FILTRE (au-dessus) ; seul le RENDU est decoupe. Les filtres
        // (groupe, statut, recherche) survivent au changement de page.
        $perPage = 100;
        $currentPage = max(1, (int) $request->input('page', 1));
        $entries = new LengthAwarePaginator(
            $entries->slice(($currentPage - 1) * $perPage, $perPage)->values(),
            $entries->count(),
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.org.translations', [
            'organization' => $organization,
            'groups' => $groups,
            'entries' => $entries,
            'overrides' => $overrides,
            'activeGroup' => $activeGroup,
            'activeStatus' => $activeStatus,
            'search' => $search,
            'stats' => $stats,
        ]);
    }

    public function storeOverride(
        Request $request,
        Organization $organization,
        TranslationOverrideService $overrideService,
    ): RedirectResponse {
        $validated = $request->validate([
            'locale' => 'required|in:fr,en',
            'group' => 'required|string|max:100',
            'key' => 'required|string|max:100',
            'value' => 'required|string|max:1000',
        ]);

        $overrideService->set(
            group: $validated['group'],
            key: $validated['key'],
            locale: $validated['locale'],
            value: $validated['value'],
            organization: $organization,
            userId: auth()->id(),
        );

        return redirect()->route('organization.admin.translations', [
            'organization' => $organization->slug,
        ])->with('success', __('navigation.org_admin_translation_created'));
    }

    public function deactivateOverride(
        Organization $organization,
        TranslationOverride $translationOverride,
        TranslationOverrideService $overrideService,
    ): RedirectResponse {
        abort_if($translationOverride->organization_id !== $organization->id, 404);

        $overrideService->deactivate(
            group: $translationOverride->group,
            key: $translationOverride->key,
            locale: $translationOverride->locale,
            organization: $organization,
        );

        return back()->with('success', __('navigation.org_admin_translation_deactivated'));
    }

    public function resetOverride(
        Request $request,
        Organization $organization,
        TranslationOverrideService $overrideService,
    ): RedirectResponse {
        $validated = $request->validate([
            'group' => 'required|string|max:100',
            'key' => 'required|string|max:100',
        ]);

        $orgId = $organization->id;
        $count = TranslationOverride::query()
            ->where('organization_id', $orgId)
            ->where('group', $validated['group'])
            ->where('key', $validated['key'])
            ->where('is_active', true)
            ->count();

        if ($count === 0) {
            return back()->with('error', __('navigation.org_admin_translation_no_active'));
        }

        foreach (['fr', 'en'] as $locale) {
            $overrideService->deactivate(
                group: $validated['group'],
                key: $validated['key'],
                locale: $locale,
                organization: $organization,
            );
        }

        return back()->with('success', __('navigation.org_admin_translation_reset_done'));
    }

    /**
     * TASK-1212 (IA P4-lite) : configuration IA de l'Organization. Le
     * credential n'est jamais renvoye a la vue : seul son etat (definie / non
     * definie, date de mise a jour) est affiche.
     */
    public function ai(Organization $organization, AiUserCreditSettings $creditSettings, OrganizationAiEconomicUsage $usage): View
    {
        $setting = $organization->aiSetting;

        $monthStart = now()->startOfMonth();
        $monthlyCost = (float) AiInteraction::query()
            ->where('organization_id', $organization->id)
            ->where('created_at', '>=', $monthStart)
            ->where('created_at', '<', $monthStart->copy()->addMonth())
            ->where('cost_unknown', false)
            ->sum('cost_usd');

        return view('admin.org.ai', [
            'organization' => $organization,
            'setting' => $setting,
            'monthlyCost' => $monthlyCost,
            // TASK-1306 / TASK-1929 : qui gere le credential. Le formulaire de
            // cle n'apparait ici qu'en `organization_managed` (la propre cle de
            // l'Organization) ; le reste se regle sur la page SuperAdmin.
            'credentialMode' => OrganizationAiSetting::effectiveCredentialMode($setting),
            'isSuperAdmin' => (bool) request()->user()?->is_admin,
            'canEditCredential' => OrganizationAiSetting::effectiveCredentialMode($setting) === OrganizationAiSetting::CREDENTIAL_MODE_ORGANIZATION,
            // TASK-1229 : credit IA par utilisateur — reglage plateforme,
            // override d'Organization, politique effective, membres qui
            // approchent leur limite (des comptes et des noms de MEMBRES de
            // cette Organization, jamais un autre tenant).
            ...$this->userCreditViewData($organization, $creditSettings, $usage),
        ]);
    }

    /**
     * TASK-1229 : donnees du bloc « Credit IA par utilisateur » (page de
     * configuration IA de l'Organization).
     *
     * @return array<string, mixed>
     */
    private function userCreditViewData(Organization $organization, AiUserCreditSettings $creditSettings, OrganizationAiEconomicUsage $usage): array
    {
        $organization->unsetRelation('aiSetting');
        $platform = $creditSettings->platform();
        $policy = $creditSettings->policyFor($organization);
        $period = AiConsumptionFilters::currentMonth();
        $setting = $organization->aiSetting;

        $members = [];

        if (! $policy->isUnlimited()) {
            $uses = $usage->creditUsesByUser((string) $organization->id, $period->from, $period->to);
            $quota = (int) $policy->monthlyUses;
            $threshold = $quota > 0 ? $quota * $policy->alertPercent / 100 : 0;
            $near = array_filter($uses, static fn (int $count): bool => $count >= $threshold);

            if ($near !== []) {
                $names = User::query()
                    ->where('organization_id', $organization->id)
                    ->whereIn('id', array_keys($near))
                    ->pluck('name', 'id');

                foreach ($near as $userId => $count) {
                    if (! $names->has($userId)) {
                        continue;
                    }

                    $members[] = [
                        'user_id' => (string) $userId,
                        'name' => (string) $names->get($userId),
                        'used' => $count,
                        'quota' => $quota,
                        'blocked' => $count >= $quota,
                    ];
                }

                usort($members, static fn (array $a, array $b): int => $b['used'] <=> $a['used']);
            }
        }

        return [
            'creditPlatform' => $platform,
            'creditPolicy' => $policy,
            'creditMode' => $setting?->user_credit_mode ?? OrganizationAiSetting::USER_CREDIT_MODE_PLATFORM,
            'creditCustomUses' => $setting?->user_credit_monthly_uses,
            'creditPeriod' => $period,
            'creditMembersNearLimit' => $members,
            'creditLastChange' => $creditSettings->lastChange($organization),
        ];
    }

    /**
     * TASK-1229 : override d'Organization du credit IA par utilisateur —
     * reglage plateforme / valeur propre / illimite (inclus). Trace (auteur,
     * horodatage) par `AiUserCreditSettings`.
     */
    public function updateAiUserCredit(Request $request, Organization $organization, AiUserCreditSettings $creditSettings): RedirectResponse
    {
        $data = $request->validate([
            'user_credit_mode' => ['required', Rule::in(OrganizationAiSetting::USER_CREDIT_MODES)],
            'user_credit_monthly_uses' => [
                Rule::requiredIf(($request->input('user_credit_mode')) === OrganizationAiSetting::USER_CREDIT_MODE_CUSTOM),
                'nullable', 'integer', 'min:0', 'max:1000000',
            ],
        ]);

        $creditSettings->updateOrganization(
            $organization,
            $data['user_credit_mode'],
            isset($data['user_credit_monthly_uses']) && $data['user_credit_monthly_uses'] !== '' ? (int) $data['user_credit_monthly_uses'] : null,
            $request->user(),
        );

        return redirect()->route('organization.admin.ai', ['organization' => $organization->slug])
            ->with('success', __('admin.organization_ai_user_credit_saved'));
    }

    /**
     * TASK-1929 correctif 2 (decision Q3 revisee) — l'ecran IA de
     * l'Organization n'ecrit plus que SA PROPRE cle, et seulement quand le
     * mode est `organization_managed`. Le socle (provider, modele, budget,
     * interrupteur), le mode de cle et l'agent du profil se reglent sur la
     * page SuperAdmin « IA par Organization ».
     *
     * Garde SERVEUR, pour tout le monde, SuperAdmin compris : en
     * `platform_managed`, la cle se pose sur la page SuperAdmin. Une requete
     * forgee qui porterait provider ou modele n'ecrit que la cle (les autres
     * champs ne sont pas lus).
     */
    public function updateAi(Request $request, Organization $organization, SaveOrganizationAiSocle $socle): RedirectResponse
    {
        $existing = OrganizationAiSetting::query()->where('organization_id', $organization->id)->first();

        if (OrganizationAiSetting::effectiveCredentialMode($existing) !== OrganizationAiSetting::CREDENTIAL_MODE_ORGANIZATION) {
            abort(403);
        }

        $socle->saveKey($organization, $request->validate(SaveOrganizationAiSocle::keyRules()));

        return redirect()->route('organization.admin.ai', ['organization' => $organization->slug])
            ->with('success', __('admin.organization_ai_saved'));
    }

    public function identity(Organization $organization): View
    {
        return view('admin.org.identity', [
            'organization' => $organization,
        ]);
    }

    public function updateIdentity(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_logo' => 'nullable|boolean',
        ]);

        if ($request->boolean('remove_logo') && $organization->logo_path) {
            $this->deleteLogoFile($organization->logo_path);
            $organization->update(['logo_path' => null]);

            return redirect()->route('organization.admin.identity', [
                'organization' => $organization->slug,
            ])->with('success', __('admin.organization_logo_removed'));
        }

        if ($request->hasFile('logo')) {
            if ($organization->logo_path) {
                $this->deleteLogoFile($organization->logo_path);
            }

            $filename = Str::random(32).'.'.$request->file('logo')->extension();
            $path = $request->file('logo')->storeAs(
                'organization-logos/'.$organization->id,
                $filename,
                'public',
            );

            $organization->update(['logo_path' => $path]);

            // TASK-1873 — variante WebP 256 px du logo, hors requete.
            ProcessImageVariants::forUpload('organization_logo', $path ?: null, $organization->id);

            return redirect()->route('organization.admin.identity', [
                'organization' => $organization->slug,
            ])->with('success', __('admin.organization_logo_updated'));
        }

        return redirect()->route('organization.admin.identity', [
            'organization' => $organization->slug,
        ])->with('info', __('admin.organization_logo_no_change'));
    }

    private function deleteLogoFile(string $path): void
    {
        if (str_starts_with($path, 'organization-logos/') && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
            app(ImageVariantService::class)->forget($path);
        }
    }

    public function aiSupervision(Organization $organization): View
    {
        return $this->comingSoon($organization, __('navigation.org_admin_ai_supervision'));
    }

    public function memberAiProfiles(Organization $organization): View
    {
        return $this->comingSoon($organization, __('navigation.org_admin_member_ai_profiles'));
    }

    public function aiInteractions(Organization $organization): View
    {
        return $this->comingSoon($organization, __('navigation.org_admin_ai_interactions'));
    }

    /**
     * Console RAG read-only (TASK-1217) : ce que l'IA connait des Dossiers de
     * CETTE Organization, et si l'index est coherent.
     *
     * Le read model borne tout par `organization_id`. Ce qu'il ne decide pas,
     * et qui se decide ici : le droit d'OUVRIR une source. Etre admin
     * d'Organization ne donne aucun privilege sur `DossierPolicy` (verifie :
     * `admin_id` n'y apparait pas) — un admin peut donc legitimement voir
     * qu'un Dossier prive contient des connaissances indexees sans pouvoir en
     * lire le contenu. « Portee != sujet » : on expose l'etat, jamais le
     * contenu, et le lien n'apparait que si la policy l'autorise vraiment.
     */
    /**
     * Hub « IA & connaissances » (TASK-1223) : l'etat du systeme IA de
     * l'Organization en une page — configuration, comportement, connaissances,
     * consommation — avec des liens vers les consoles existantes. Read-only,
     * vocabulaire humain, aucune cle affichee, « — » pour l'inconnu.
     */
    public function aiCockpit(Organization $organization, OrganizationRagOverview $overview, OrganizationAiEconomicUsage $economics): View
    {
        $setting = OrganizationAiSetting::query()
            ->where('organization_id', $organization->id)
            ->first();

        $registry = app(CapabilityRegistry::class);
        $capabilityIds = [
            CapabilityRegistry::CLARIFY_HELP_REQUEST,
            CapabilityRegistry::LOOP_SUMMARY,
            CapabilityRegistry::LOOP_KNOWLEDGE_ANSWER,
        ];

        // Un prompt est « actif » pour la capability si un AdminAiPrompt actif
        // existe sur son scenario — la cascade summarize inclut ses variantes
        // localisees, exactement comme la resolution reelle (TASK-1221).
        $activeScenarios = AdminAiPrompt::query()
            ->where('is_active', true)
            ->pluck('scenario_id')
            ->all();

        $capabilities = array_map(static function (string $id) use ($registry, $activeScenarios): array {
            $definition = $registry->get($id);
            $promptActive = match ($id) {
                CapabilityRegistry::LOOP_SUMMARY => (bool) array_intersect(
                    ['chatloop_ai_summarize_fr', 'chatloop_ai_summarize_en', 'chatloop_ai_summarize'],
                    $activeScenarios,
                ),
                default => in_array($definition->promptKey, $activeScenarios, true),
            };

            return [
                'id' => $definition->id,
                'human_validation' => $definition->requiresHumanConfirmation,
                'read_only' => ! $definition->canWrite,
                'sources' => $definition->allowedSources,
                'prompt_active' => $promptActive,
            ];
        }, $capabilityIds);

        $monthStart = CarbonImmutable::now()->startOfMonth();

        return view('admin.org.ai-cockpit', [
            'organization' => $organization,
            'setting' => $setting,
            'ready' => $setting?->isUsable() ?? false,
            'constitutionVersion' => Constitution::VERSION,
            'capabilities' => $capabilities,
            // TASK-1227 : la doctrine active de l'Organization, ou aucune.
            'doctrine' => OrganizationAiDoctrine::activeFor((string) $organization->id),
            'rag' => $overview->summary($organization->id),
            'economics' => $economics->summary((string) $organization->id, $monthStart, $monthStart->addMonth()),
            'monthlyBudgetUsd' => $setting?->monthly_budget_usd,
        ]);
    }

    /**
     * Page « Comportement IA » (TASK-1227) : la Constitution BouclePro en
     * lecture seule, la doctrine de l'Organization (editable, versionnee),
     * les capabilities qui la suivent, la couverture du systeme nerveux et
     * le bac a sable « tester sans publier ». Tout est borne a CETTE
     * Organization ; aucune cle n'apparait.
     */
    /**
     * TASK-1481 — le plan de la gouvernance IA de cette Organization.
     *
     * READ ONLY, et volontairement mince : l'assemblage vit dans
     * `NervousSystemMap`, qui ne fait que LIRE les autorites existantes.
     * Aucune donnee n'est calculee ici, aucun secret n'y transite.
     */
    public function aiMap(Organization $organization, NervousSystemMap $map): View
    {
        return view('admin.org.ai-map', [
            'organization' => $organization,
            'nodes' => $map->forOrganization($organization),
            'isPlatformAdmin' => (bool) auth()->user()?->is_admin,
        ]);
    }

    public function aiBehavior(Organization $organization, NervousSystemCoverage $coverage): View
    {
        return view('admin.org.ai-behavior', $this->aiBehaviorViewData($organization, $coverage));
    }

    /**
     * @return array<string, mixed>
     */
    private function aiBehaviorViewData(Organization $organization, NervousSystemCoverage $coverage): array
    {
        $active = OrganizationAiDoctrine::activeFor((string) $organization->id);

        $history = OrganizationAiDoctrine::query()
            ->where('organization_id', $organization->id)
            ->with('author:id,name')
            ->orderByDesc('version')
            ->limit(20)
            ->get();

        return [
            'organization' => $organization,
            // TASK-1348 : ce que la composition sert REELLEMENT — la version
            // active en base, ou la graine de code quand il n'y en a aucune.
            // L'ecran ne doit pas montrer un texte que le prompt n'utilise pas.
            'platformConstitution' => $platformConstitution = PlatformAiConstitution::active(),
            'constitutionVersion' => $platformConstitution !== null
                ? 'v'.$platformConstitution->version
                : Constitution::VERSION,
            'constitutionText' => PlatformAiConstitution::activeTextOrSeed(),
            'constitutionIsSeed' => $platformConstitution === null,
            'orgConstitution' => $orgConstitution = OrganizationAiConstitution::activeFor((string) $organization->id),
            'orgConstitutionHistory' => OrganizationAiConstitution::query()
                ->where('organization_id', $organization->id)
                ->orderByDesc('version')
                ->with('author')
                ->limit(5)
                ->get(),
            'orgConstitutionHistoryTotal' => OrganizationAiConstitution::query()
                ->where('organization_id', $organization->id)
                ->count(),
            'orgConstitutionMaxChars' => OrganizationAiConstitution::maxChars(),
            'doctrine' => $active,
            'doctrineHistory' => $history,
            'doctrineHistoryTotal' => OrganizationAiDoctrine::query()->where('organization_id', $organization->id)->count(),
            'doctrineMaxChars' => OrganizationAiDoctrine::maxChars(),
            'coveredCapabilities' => $coverage->covered(),
            'inheritedFunctions' => $coverage->inherited(),
            'coveredCount' => $coverage->coveredCount(),
            'totalCount' => $coverage->totalCount(),
            'sandboxCapabilities' => OrganizationDoctrineSandbox::SUPPORTED,
            // Le resultat flashe n'est rendu que pour l'Organization qui l'a
            // produit (un admin de plusieurs Organizations ne le voit jamais
            // ailleurs — revue PASS A).
            'sandboxResult' => $this->sandboxResultFor($organization),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sandboxResultFor(Organization $organization): ?array
    {
        $result = session('doctrine_sandbox');

        if (! is_array($result) || ($result['organization_id'] ?? null) !== (string) $organization->id) {
            return null;
        }

        return $result;
    }

    /**
     * Enregistre une NOUVELLE version de la doctrine et l'active. Un texte
     * identique a la version active ne cree rien.
     */
    public function updateAiDoctrine(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.OrganizationAiDoctrine::maxChars()],
        ]);

        $before = OrganizationAiDoctrine::activeFor((string) $organization->id);
        $doctrine = OrganizationAiDoctrine::activate($organization, $data['body'], $request->user());

        $message = $before !== null && $before->is($doctrine)
            ? __('ai.behavior_doctrine_unchanged', ['version' => $doctrine->version])
            : __('ai.behavior_doctrine_saved', ['version' => $doctrine->version]);

        return redirect()
            ->route('organization.admin.ai-behavior', ['organization' => $organization->slug])
            ->with('success', $message);
    }

    /**
     * Ou revenir apres une ecriture de Constitution.
     *
     * Deux ecrans partagent cette autorite : le cockpit « Comportement IA » et
     * la page dediee. `url()->previous()` serait fragile ; on lit le referer
     * UNIQUEMENT pour distinguer deux routes CONNUES de cette application, et
     * on retombe sur le cockpit dans tous les autres cas. Aucune redirection
     * ne peut donc etre dirigee vers l'exterieur.
     */
    private function constitutionRedirectTarget(Request $request, Organization $organization): string
    {
        $dedicated = route('organization.admin.constitution', ['organization' => $organization->slug]);
        $cockpit = route('organization.admin.ai-behavior', ['organization' => $organization->slug]);

        return str_starts_with((string) $request->headers->get('referer'), $dedicated) ? $dedicated : $cockpit;
    }

    /**
     * TASK-1349 — page DEDIEE a la Constitution de cette organisation.
     *
     * Elle ne duplique AUCUNE logique : l'ecriture passe toujours par
     * `updateAiConstitution()` / `withdrawAiConstitution()` ci-dessous, donc
     * par `OrganizationAiConstitution::activate()`. Seule la surface change —
     * l'ecran « Comportement IA » reste le cockpit du systeme nerveux, celui-ci
     * ne montre que l'heritage et le texte propre.
     */
    public function aiConstitution(Organization $organization): View
    {
        $platform = PlatformAiConstitution::active();
        $constitution = OrganizationAiConstitution::activeFor((string) $organization->id);

        return view('admin.org.constitution', [
            'organization' => $organization,
            // Ce qui est REELLEMENT compose au-dessus de cette organisation.
            'platformText' => PlatformAiConstitution::activeTextOrSeed(),
            'platformVersion' => $platform !== null ? 'v'.$platform->version : Constitution::VERSION,
            'platformIsSeed' => $platform === null,
            'constitution' => $constitution,
            'constitutionMaxChars' => OrganizationAiConstitution::maxChars(),
            'history' => OrganizationAiConstitution::query()
                ->where('organization_id', $organization->id)
                ->orderByDesc('version')
                ->with('author')
                ->limit(5)
                ->get(),
            'historyTotal' => OrganizationAiConstitution::query()
                ->where('organization_id', $organization->id)
                ->count(),
            'isPublic' => (bool) $organization->ai_constitution_public,
        ]);
    }

    /**
     * TASK-1349 — l'opt-in de publication, et lui seul.
     *
     * Separe de l'ecriture du TEXTE : publier n'est pas ecrire, et confondre
     * les deux gestes ferait qu'enregistrer une version pourrait changer sa
     * visibilite sans qu'on l'ait demande. Le defaut reste PRIVE.
     */
    public function updateAiConstitutionPublication(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate([
            'ai_constitution_public' => ['required', 'boolean'],
        ]);

        $organization->update(['ai_constitution_public' => (bool) $data['ai_constitution_public']]);

        // On revient LA d'ou l'on vient : le cockpit et la page dediee portent
        // tous deux ce bouton, et ejecter l'administrateur de son ecran serait
        // une surprise a chaque bascule.
        return redirect()
            ->to($this->constitutionRedirectTarget($request, $organization))
            ->with('success', $data['ai_constitution_public']
                ? __('mycelium.publication_enabled')
                : __('mycelium.publication_disabled'));
    }

    /**
     * TASK-1348 — Constitution de CETTE Organization : nouvelle version, activee.
     *
     * Miroir exact de `updateAiDoctrine()`. L'Organization vient du route model
     * binding et `OrgAdminMiddleware` a deja verifie que l'acteur en est
     * l'administrateur (ou un Super Admin) : la cible est donc TOUJOURS
     * explicite, y compris pour un Super Admin, qui ne peut pas ecrire « en
     * general » mais seulement sur l'Organization qu'il a ouverte.
     */
    public function updateAiConstitution(Request $request, Organization $organization): RedirectResponse
    {
        // `constitution_body` et non `body` : la doctrine occupe deja `body`
        // sur la meme page, et `old()` est partage. Un nom commun laissait le
        // PRG du bac a sable recopier la doctrine dans le champ Constitution.
        $data = $request->validate([
            'constitution_body' => ['required', 'string', 'max:'.OrganizationAiConstitution::maxChars()],
        ]);

        $before = OrganizationAiConstitution::activeFor((string) $organization->id);
        $constitution = OrganizationAiConstitution::activate($organization, $data['constitution_body'], $request->user());

        $message = $before !== null && $before->is($constitution)
            ? __('ai.behavior_org_constitution_unchanged', ['version' => $constitution->version])
            : __('ai.behavior_org_constitution_saved', ['version' => $constitution->version]);

        // TASK-1349 : on revient LA d'ou l'on vient. Les deux ecrans partagent
        // cette autorite d'ecriture ; renvoyer toujours vers le cockpit
        // ejecterait l'administrateur de la page dediee a chaque publication.
        return redirect()
            ->to($this->constitutionRedirectTarget($request, $organization))
            ->with('success', $message);
    }

    /**
     * Retire la Constitution active de cette Organization : la composition
     * revient a « socle + Constitution plateforme + doctrine eventuelle ».
     * L'historique reste.
     */
    public function withdrawAiConstitution(Organization $organization): RedirectResponse
    {
        $withdrawn = OrganizationAiConstitution::withdraw($organization);

        return redirect()
            ->to($this->constitutionRedirectTarget(request(), $organization))
            ->with($withdrawn ? 'success' : 'info', $withdrawn
                ? __('ai.behavior_org_constitution_withdrawn')
                : __('ai.behavior_org_constitution_nothing_to_withdraw'));
    }

    /**
     * Retire la doctrine active : l'Organization revient a la composition
     * sans doctrine (identique a l'avant-TASK). L'historique reste.
     */
    public function withdrawAiDoctrine(Organization $organization): RedirectResponse
    {
        $withdrawn = OrganizationAiDoctrine::withdraw($organization);

        return redirect()
            ->route('organization.admin.ai-behavior', ['organization' => $organization->slug])
            ->with($withdrawn ? 'success' : 'info', $withdrawn
                ? __('ai.behavior_doctrine_withdrawn')
                : __('ai.behavior_doctrine_nothing_to_withdraw'));
    }

    /**
     * « Tester sans publier » : appel IA REEL avec la doctrine candidate,
     * comptabilise au ledger ; rien n'est active, aucune action metier.
     * PRG : le resultat voyage en session, le brouillon revient par old().
     */
    public function sandboxAiDoctrine(
        Request $request,
        Organization $organization,
        OrganizationDoctrineSandbox $sandbox,
    ): RedirectResponse {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:'.OrganizationAiDoctrine::maxChars()],
            // TASK-1348 : Constitution CANDIDATE, facultative — « tester sans
            // publier » vaut pour les deux textes, par le meme mecanisme.
            'constitution_body' => ['nullable', 'string', 'max:'.OrganizationAiConstitution::maxChars()],
            'capability' => ['required', 'string', Rule::in(OrganizationDoctrineSandbox::SUPPORTED)],
            'question' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $result = $sandbox->run(
            $organization,
            $request->user(),
            $data['capability'],
            (string) ($data['body'] ?? ''),
            $data['question'],
            $data['constitution_body'] ?? null,
        );

        return redirect()
            ->route('organization.admin.ai-behavior', ['organization' => $organization->slug])
            ->withInput($request->only(['body', 'constitution_body', 'capability', 'question']))
            ->with('doctrine_sandbox', $result->toArray());
    }

    /**
     * TASK-1533 — AI Context Inspector.
     *
     * Repondre a « pourquoi BouclePro a-t-il produit CETTE reponse ? » en
     * observant le pipeline REEL pendant qu'il fonctionne, et sans construire
     * un second moteur : la question emprunte `OrganizationDoctrineSandbox`,
     * donc le chemin canonique (registre -> ContexteIa -> ContextBuilder ->
     * ProviderResolver -> garde economique -> PromptRepository -> agent SDK
     * -> ledger), avec le credential de l'Organization.
     *
     * Ce que l'Inspector ajoute au bac a sable, ce n'est pas un calcul : c'est
     * la LECTURE de ce que le pipeline et le ledger ont deja ecrit.
     *
     * Le GET ne rend JAMAIS de resultat : il rend l'instrument a vide, mais
     * deja renseigne. La carte de contexte est construite ici, avant toute
     * question — c'est elle qui repond a « quelles autorites et quelles sources
     * cette fonction PEUT-ELLE mobiliser ? », question qui n'a pas besoin d'un
     * appel IA pour avoir une reponse vraie.
     *
     * Une seule surface canonique, Organization-scoped : l'Admin Organization
     * y entre depuis son cockpit, le SuperAdmin par le meme chemin
     * (`OrgAdminMiddleware` autorise deja `is_admin`). Aucun ecran plateforme
     * parallele, donc aucune seconde autorite.
     */
    public function aiContextInspector(
        Organization $organization,
        CapabilityRegistry $registry,
        ContextBuilder $contextBuilder,
        NervousSystemMap $map,
    ): View {
        return view('admin.org.ai-context-inspector', [
            'organization' => $organization,
            'capabilities' => OrganizationDoctrineSandbox::SUPPORTED,
            'contextMap' => $this->inspectorContextMap($organization, $registry, $contextBuilder, $map),
        ]);
    }

    /**
     * La carte de contexte, AVANT toute question. Zero appel IA, zero embedding.
     *
     * Trois familles, et elles ne se confondent pas (CDC 01 section 5) :
     *
     *  - `governance` : les autorites qui DICTENT. Elles viennent de
     *    `NervousSystemMap`, qui mesure deja `locked`/`configurable` a partir de
     *    l'existence d'une route d'ecriture — une verite qui se maintient seule.
     *    Filtrees aux quatre noeuds qui gouvernent reellement une reponse ;
     *    `provider`, `knowledge` et `consumption` decrivent l'execution et la
     *    depense, ils appartiennent au bandeau, pas a la gouvernance. Les y
     *    laisser aurait fait de cette colonne une copie de `ai-map`.
     *
     *  - `sources` : ce que la fonction a le droit de LIRE. L'union des
     *    `allowedSources` des capabilities executables ici, chacune sachant a
     *    quelles capabilities elle appartient — c'est ce qui permet a la carte
     *    de se re-eclairer au changement de fonction sans une seule requete.
     *    `implemented` est mesure sur `ContextBuilder::availableSources()` : une
     *    source declaree que ce builder ne sait pas produire est UNAVAILABLE,
     *    pas disponible-mais-vide.
     *
     *  - `deferred` : les briques du MASTER qui n'existent pas. Elles sont
     *    nommees parce qu'une absence declaree vaut mieux qu'un trou, jamais
     *    presentees comme actives (CDC 01 section 36.2).
     *
     * @return array<string, mixed>
     */
    private function inspectorContextMap(
        Organization $organization,
        CapabilityRegistry $registry,
        ContextBuilder $contextBuilder,
        NervousSystemMap $map,
    ): array {
        $governanceKeys = ['platform_constitution', 'organization_constitution', 'doctrine', 'capabilities'];

        $governance = array_values(array_filter(
            $map->forOrganization($organization),
            static fn (array $node): bool => in_array($node['key'], $governanceKeys, true),
        ));

        $available = $contextBuilder->availableSources();

        $capabilities = [];
        $sources = [];

        foreach (OrganizationDoctrineSandbox::SUPPORTED as $capability) {
            $allowed = $registry->get($capability)->allowedSources;
            $capabilities[$capability] = [
                'label' => __('ai.capability_label.'.$capability),
                'sources' => $allowed,
            ];

            foreach ($allowed as $source) {
                $sources[$source] ??= [
                    'key' => $source,
                    'implemented' => in_array($source, $available, true),
                    'capabilities' => [],
                ];
                $sources[$source]['capabilities'][] = $capability;
            }
        }

        return [
            'governance' => $governance,
            'capabilities' => $capabilities,
            'sources' => array_values($sources),
            // Etat RUNTIME : ce que le mode ISOLATED construit reellement. Le
            // membre existe (`ContexteIa` porte son identifiant et ses droits) ;
            // la Boucle n'est pas demandee (`loopId: null`) ; la page et la
            // conversation n'ont aucune source dans CE builder — c'est mesure
            // ci-dessous, pas decrete.
            'runtime' => [
                ['key' => 'member', 'state' => 'active'],
                ['key' => 'loop', 'state' => 'not_requested'],
                ['key' => 'page_context', 'state' => in_array(CapabilityRegistry::SOURCE_PAGE_CONTEXT, $available, true) ? 'not_requested' : 'unavailable'],
            ],
            // Uniquement des briques REELLEMENT absentes du repo : compilateur
            // de memoire (MASTER section 11), resolution d'entites (section 10),
            // verificateur d'affirmations (CDC section 18). La mise en relation
            // humaine, elle, EXISTE (`EligiblePeopleService`) : la nommer ici
            // serait un faux manque, aussi trompeur qu'une fausse branche
            // active.
            'deferred' => [
                ['key' => 'memory_compiler'],
                ['key' => 'entity_resolution'],
                ['key' => 'claim_verifier'],
            ],
        ];
    }

    /**
     * Execute la question sur le pipeline reel et rend le resultat INLINE.
     *
     * Pas de redirection, pas de flash. Le tour observe ne vit que dans la
     * reponse HTTP de la requete qui l'a demande : meme administrateur, meme
     * Organization, meme instant. Le cycle redirect/flash precedent obligeait a
     * garder un resultat en session — donc a le proteger d'un rendu sous une
     * autre Organization — et surtout il interdisait d'y faire transiter la
     * provenance, qui porte des extraits de documents du tenant. Rendre inline
     * supprime la classe de probleme au lieu de la garder.
     *
     * `no-store` pour la meme raison que `aiKnowledgeSourceChunks()` : ce
     * fragment contient du contenu documentaire, il n'a rien a faire dans un
     * cache ni dans un historique.
     *
     * La doctrine ACTIVE est composee (`asInspector`), pas un brouillon : c'est
     * la doctrine que le chemin de production injecte. Le bac a sable T1227,
     * lui, repond a l'autre question et garde son comportement.
     */
    public function runAiContextInspector(
        Request $request,
        Organization $organization,
        OrganizationDoctrineSandbox $sandbox,
        CapabilityRegistry $registry,
    ): Response {
        $data = $request->validate([
            'capability' => ['required', 'string', Rule::in(OrganizationDoctrineSandbox::SUPPORTED)],
            'question' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $result = $sandbox->run(
            $organization,
            $request->user(),
            $data['capability'],
            '',
            $data['question'],
            null,
            asInspector: true,
        )->toArray();

        $html = view('admin.org.partials.ai-context-inspector-run', [
            'organization' => $organization,
            'result' => $result,
            'allowedSources' => $registry->get($data['capability'])->allowedSources,
            'telemetry' => $this->inspectorTelemetryFor($organization, $result['correlation_id'] ?? null),
            'generatedAt' => now()->toIso8601String(),
        ])->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, private, max-age=0');
    }

    /**
     * La telemetrie REELLE du tour, relue sur le ledger canonique.
     *
     * Autorite : `ai_provider_invocations`, et pas `ai_interactions`. Les deux
     * existent, et ils ne disent pas la meme chose — le premier laisse ses
     * compteurs a NULL quand le fournisseur n'a rien rapporte, la ou le second
     * ecrit 0. Afficher ce 0 comme un nombre de jetons serait affirmer une
     * mesure qui n'a pas eu lieu, dans l'ecran meme dont le role est de ne
     * jamais faire cela.
     *
     * Un tour de connaissance ecrit jusqu'a DEUX lignes (la generation et la
     * requete d'embedding de la recherche documentaire) : elles sont rendues
     * separement, comme le fait deja la console de consommation.
     *
     * La latence est DERIVEE (`completed_at - started_at`) : aucune colonne de
     * duree n'existe sur cette table. Elle mesure le segment du fournisseur,
     * pas le temps de construction du contexte — la vue le dit.
     *
     * Elle est rendue en SECONDES, parce que c'est la precision que ces deux
     * colonnes portent reellement (mesure en base : des ecarts de 9.000000 et
     * 1.000000 seconde exactement). La calculer en millisecondes affichait
     * « 9000 ms » — une precision au millier pres qui n'a jamais ete mesuree,
     * dans l'ecran meme dont le role est de ne jamais affirmer cela.
     *
     * L'`organization_id` est reexige dans la requete alors que la correlation
     * est deja unique : une cle etrangere n'est pas une garde de tenant.
     *
     * @return list<array<string, mixed>>
     */
    private function inspectorTelemetryFor(Organization $organization, ?string $correlationId): array
    {
        if (! is_string($correlationId) || $correlationId === '') {
            return [];
        }

        return AiProviderInvocation::query()
            ->where('organization_id', $organization->id)
            ->where('correlation_id', $correlationId)
            ->orderBy('started_at')
            ->get()
            ->map(fn (AiProviderInvocation $invocation): array => [
                'operation' => $invocation->operation,
                'provider' => $invocation->provider,
                'model' => $invocation->model,
                'status' => $invocation->status,
                'input_tokens' => $invocation->input_tokens,
                'output_tokens' => $invocation->output_tokens,
                'total_tokens' => $invocation->total_tokens,
                'cost' => $invocation->cost_status === AiProviderInvocation::COST_KNOWN ? $invocation->provider_cost : null,
                'cost_status' => $invocation->cost_status,
                'cost_source' => $invocation->cost_source,
                'currency' => $invocation->currency,
                'latency_seconds' => $invocation->started_at !== null && $invocation->completed_at !== null
                    ? (int) round($invocation->started_at->diffInSeconds($invocation->completed_at))
                    : null,
            ])
            ->all();
    }

    /**
     * Observatoire des connaissances (TASK-1217 console, TASK-1226 vivant),
     * read-only : la page complete.
     */
    public function aiKnowledge(Organization $organization, OrganizationRagOverview $overview): View
    {
        return view('admin.org.ai-knowledge', $this->knowledgeObservatory($organization, $overview) + [
            'liveUrl' => route('organization.admin.ai-knowledge.live', ['organization' => $organization->slug]),
            // TASK-1307 : gabarit substitue cote client (type/id dynamiques
            // au clic « Inspecter ») — jamais de generation de route en JS.
            'sourceUrlTemplate' => route('organization.admin.ai-knowledge.source', ['organization' => $organization->slug, 'type' => '__TYPE__', 'source' => '__ID__']),
            'searchUrl' => route('organization.admin.ai-knowledge.search', ['organization' => $organization->slug]),
        ]);
    }

    /**
     * TASK-1226 : le fragment rafraichi par l'Observatoire (polling leger).
     *
     * Meme middleware, meme read model, meme partiel Blade que la page — une
     * seule source de rendu, donc jamais deux verites. Read-only strict :
     * aucun embedding, aucun appel provider, aucune lecture de fichier ; lire
     * l'Observatoire coute 0 appel IA. `no-store` : un poll ne se met jamais
     * en cache, ni cote navigateur ni cote proxy.
     */
    public function aiKnowledgeLive(Organization $organization, OrganizationRagOverview $overview): Response
    {
        $html = view('admin.org.partials.ai-knowledge-live', $this->knowledgeObservatory($organization, $overview))->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-cache, no-store, private');
    }

    /**
     * TASK-1307 : ce que BouclePro sait REELLEMENT d'une source — ses
     * chunks stockes (metadonnees + contenu extrait), jamais le vecteur
     * embedding. Read-only, zero appel provider.
     */
    public function aiKnowledgeSourceChunks(Organization $organization, string $type, string $source, OrganizationRagOverview $overview): Response
    {
        $data = $overview->chunksFor((string) $organization->id, $type, $source);

        abort_if($data === null, 404);

        $html = view('admin.org.partials.ai-knowledge-source', [
            'source' => $data,
        ])->render();

        // TASK-1515 : contenu de document d'un tenant — il n'a rien a faire
        // dans un cache, ni chez un intermediaire, ni dans l'historique. Le
        // meme entete est pose sur la porte plateforme (`admin.drives.chunks`).
        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, no-cache, private, max-age=0');
    }

    /**
     * TASK-1307 : recherche documentaire BRUTE — pgvector seul, AUCUNE
     * generation LLM. Diagnostic deterministe : rang, distance, source,
     * chunk. Cout : UN embedding de requete par soumission (jamais au
     * chargement de la page), trace par le meme ledger que le retrieval
     * servi aux membres — le meme garde economique s'applique (
     * `DossierSemanticSearchService::searchAcrossDossiers()`), rien n'est
     * contourne.
     */
    public function aiKnowledgeSearch(
        Request $request,
        Organization $organization,
        DossierSemanticSearchService $search,
        DossierSemanticSearchGate $gate,
        ProviderResolver $providers,
        DossierAccessScope $accessScope,
        DerivedChunkEligibility $derivedEligibility,
    ): View {
        $query = trim((string) $request->query('q', ''));
        $loopId = $request->query('loop_id');
        $loopId = is_string($loopId) && $loopId !== '' ? $loopId : null;

        $loops = Loop::query()
            ->where('organization_id', $organization->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        $result = ['ran' => false, 'reason' => null, 'rows' => []];

        if ($query !== '') {
            $result = $this->runRawKnowledgeSearch(
                $organization,
                $query,
                $loopId,
                $search,
                $gate,
                $providers,
                $accessScope,
                // TASK-1534 — l'outil de diagnostic montre ce que CET admin
                // obtiendrait, pas ce que le moteur contient. Un admin qui
                // n'est pas membre d'une Boucle privee ne doit pas y lire ce
                // qui s'y est dit, fut-ce par une page d'administration.
                $derivedEligibility->authorizedLoopIds((string) $organization->id, $request->user()),
            );
        }

        return view('admin.org.partials.ai-knowledge-search-result', [
            'organization' => $organization,
            'loops' => $loops,
            'query' => $query,
            'loopId' => $loopId,
            'result' => $result,
        ]);
    }

    /**
     * @return array{ran: bool, reason: ?string, rows: list<array<string, mixed>>}
     */
    private function runRawKnowledgeSearch(
        Organization $organization,
        string $query,
        ?string $loopId,
        DossierSemanticSearchService $search,
        DossierSemanticSearchGate $gate,
        ProviderResolver $providers,
        DossierAccessScope $accessScope,
        array $authorizedLoopIds,
    ): array {
        if (! $gate->isEnabledFor((string) $organization->id)) {
            return ['ran' => false, 'reason' => 'semantic_search_disabled', 'rows' => []];
        }

        $instance = $providers->resolveEmbeddingInstance((string) $organization->id);

        if ($instance === null) {
            return ['ran' => false, 'reason' => 'provider_not_configured', 'rows' => []];
        }

        $dossierIds = $this->searchableDossierIds($organization, $loopId, $accessScope);

        if ($dossierIds === []) {
            return ['ran' => false, 'reason' => 'no_dossier_in_scope', 'rows' => []];
        }

        // TASK-1307 : `candidateLimit` (20) montre le classement REEL
        // au-dela des 5 sources qu'un membre verrait citees — outil de
        // diagnostic seulement ; ce que le produit sert aux membres reste
        // borne a 5 (`DossierRetrievalSource`), inchange.
        $rows = $search->searchAcrossDossiers(
            (string) $organization->id,
            $dossierIds,
            $query,
            $instance,
            5,
            // TASK-1307 : chemin admin, sans capability canonique — meme
            // convention que le bac a sable de doctrine (TASK-1229) :
            // `capability` reste NULL (chemin herite), `feature` porte
            // l'identite du diagnostic.
            ['capability' => null, 'loop_id' => $loopId, 'feature' => 'admin_ai_knowledge_search'],
            20,
            null,
            $authorizedLoopIds,
        );

        $mapped = [];

        foreach ($rows as $index => $row) {
            $mapped[] = [
                'rank' => $index + 1,
                'distance' => round($row['distance'], 4),
                'source_type' => $row['source_type'],
                'title' => DossierSemanticSearchService::displayTitle($row),
                'dossier_name' => $row['dossier_name'],
                'chunk_index' => $row['chunk_index'],
                'extrait' => Str::limit(trim(preg_replace('/\s+/u', ' ', $row['content']) ?? ''), 240),
            ];
        }

        return ['ran' => true, 'reason' => null, 'rows' => $mapped];
    }

    /**
     * Dossiers sur lesquels la recherche documentaire admin peut porter.
     *
     * ## Ce que cette methode faisait, et pourquoi c'etait une fuite
     *
     * Elle rendait TOUS les Dossiers de l'Organization, sans policy — le
     * perimetre de la TABLE de l'Observatoire. Ce perimetre-la est correct
     * pour ce qu'il sert : l'admin voit l'ETAT de l'index (combien de
     * sources, quand indexees) sans que ce soit un droit de lecture sur le
     * contenu (doctrine TASK-1217). Mais la recherche BRUTE, elle, rend
     * `dossier_name`, le titre du document, la distance et 240 caracteres
     * d'EXTRAIT : c'est du contenu. Un admin pouvait donc lire, par la
     * recherche, l'interieur d'un Dossier prive qu'il ne peut pas ouvrir —
     * et `knowledgeObservatory()`, juste en dessous, applique justement la
     * policy a son lien « Ouvrir » pour cette raison exacte.
     *
     * Etre admin ne donne pas acces au contenu d'un Dossier prive. Le
     * perimetre d'un ETAT d'index et celui d'une LECTURE de contenu ne sont
     * pas le meme perimetre.
     *
     * ## La correction
     *
     * La politique du produit, et elle seule : `DossierAccessScope` applique
     * `DossierPolicy::view` pour l'utilisateur REELLEMENT authentifie, AVANT
     * tout embedding et toute requete pgvector. Aucune regle ACL n'est
     * recopiee ici — le resserrement par Boucle y est deja, sur le meme SQL
     * qu'avant (racine + partages `visibility = loop`), et va plus loin en
     * descendant dans les enfants.
     *
     * Sans utilisateur authentifie : aucun Dossier. Fail-closed.
     *
     * @return list<string>
     */
    private function searchableDossierIds(Organization $organization, ?string $loopId, DossierAccessScope $accessScope): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return $accessScope->accessibleDossierIds((string) $organization->id, $user, $loopId);
    }

    /**
     * Les donnees de l'Observatoire, partagees entre la page et le fragment.
     *
     * Le lien « Ouvrir » suit la `DossierPolicy` et elle seule : etre admin
     * ne donne pas acces au contenu d'un Dossier prive (TASK-1217). La policy
     * n'est evaluee que pour les Dossiers qui portent au moins une source, et
     * ses relations (`parent`, `loop`, `sharedWithLoop`) sont pre-attachees
     * depuis les Dossiers deja charges : `governingDossier()` et
     * `sharingAnchorIds()` remontent l'arbre en memoire, sans requete par
     * niveau. Le nombre de requetes ne depend donc pas du nombre de sources.
     *
     * @return array<string, mixed>
     */
    private function knowledgeObservatory(Organization $organization, OrganizationRagOverview $overview): array
    {
        $user = auth()->user();
        $sources = $overview->sources($organization->id);

        $dossiers = Dossier::query()
            ->where('organization_id', $organization->id)
            ->whereNull('deleted_at')
            ->get()
            ->keyBy('id');

        $loopIds = $dossiers
            ->flatMap(fn (Dossier $dossier): array => [$dossier->loop_id, $dossier->shared_with_loop_id])
            ->filter()
            ->unique()
            ->values();

        $loops = $loopIds->isEmpty()
            ? collect()
            : Loop::query()->where('organization_id', $organization->id)->whereIn('id', $loopIds->all())->get()->keyBy('id');

        foreach ($dossiers as $dossier) {
            $dossier->setRelation('parent', $dossier->parent_id !== null ? $dossiers->get($dossier->parent_id) : null);
            $dossier->setRelation('loop', $dossier->loop_id !== null ? $loops->get($dossier->loop_id) : null);
            $dossier->setRelation('sharedWithLoop', $dossier->shared_with_loop_id !== null ? $loops->get($dossier->shared_with_loop_id) : null);
        }

        $referencedDossierIds = array_unique(array_column($sources, 'dossier_id'));
        $gate = $user !== null ? Gate::forUser($user) : null;
        $openable = [];

        foreach ($referencedDossierIds as $dossierId) {
            $dossier = $dossiers->get($dossierId);

            // Un Dossier dont la racine gouvernante ne se resout pas dans le
            // perimetre (parent supprime, hors Organization, ou chaine plus
            // profonde que la borne) n'est jamais ouvrable d'ici : sa
            // `visibility` n'est qu'une copie faite a la creation, la
            // policy ne peut pas y lire une autorisation fiable.
            $openable[$dossierId] = $gate !== null
                && $dossier !== null
                && $this->governingRootIsResolved($dossier)
                && $gate->allows('view', $dossier);
        }

        $sources = array_map(function (array $source) use ($openable): array {
            $source['can_open'] = $openable[$source['dossier_id']] ?? false;

            return $source;
        }, $sources);

        return [
            'organization' => $organization,
            'summary' => $overview->summary($organization->id),
            'sources' => $sources,
            'perimeters' => $overview->perimeters($sources),
            'availability' => $overview->indexingAvailability($organization),
            'diagnostics' => $overview->diagnostics($organization->id),
            'generatedAt' => CarbonImmutable::now(),
            // TASK-1307 : liste des Boucles pour le selecteur de perimetre
            // de la recherche brute — meme collection deja chargee ici.
            'loops' => $loops->values(),
        ];
    }

    /**
     * Vrai si la remontee `parent` (pre-attachee depuis le perimetre de
     * l'Organization) atteint une vraie racine en moins de `Dossier::MAX_DEPTH`
     * niveaux — c'est-a-dire si `governingDossier()` repond sur une donnee
     * complete et non sur un enfant orphelin.
     */
    private function governingRootIsResolved(Dossier $dossier): bool
    {
        $current = $dossier;
        $depth = 0;

        while ($current->parent_id !== null && $depth < Dossier::MAX_DEPTH) {
            $parent = $current->relationLoaded('parent') ? $current->parent : null;

            if ($parent === null) {
                return false;
            }

            $current = $parent;
            $depth++;
        }

        return $current->parent_id === null;
    }

    /**
     * Console « Consommation IA » (TASK-1219), read-only.
     *
     * Rend ce que la garde economique compte deja pour CETTE Organization :
     * meme table, meme fenetre, meme forme en deux parts (cout connu d'un cote,
     * appels non mesurables de l'autre). Le read model porte le tenant et la
     * doctrine ; la page ne fait que choisir la periode et les dimensions.
     *
     * Le budget mensuel eventuel est lu depuis `organization_ai_settings` pour
     * situer le cout connu — jamais pour completer un cout manquant.
     */
    /**
     * TASK-1487 (AI Quality Q2) — « Qualite IA » : la console SŒUR de la
     * consommation.
     *
     * L'une dit COMBIEN l'IA a consomme. Celle-ci dit si l'on SAIT qu'elle
     * aide — et, aujourd'hui, la reponse honnete est surtout « non, et voici
     * pourquoi ».
     *
     * Elle applique a la qualite la regle que TASK-1219 avait posee pour le
     * cout : « 0 » dit « ca n'a rien coute », « — » dit « on ne sait pas ». Un
     * « 0 % utile » affiche sur zero retour dirait « l'IA n'aide personne »
     * alors que la verite est « personne n'a jamais ete interroge ».
     *
     * Bornee a CETTE Organization par `OrgAdminMiddleware` et par le rapport
     * lui-meme. Aucune conversation n'est lue.
     */
    public function aiQuality(Organization $organization, AiQualityReport $report): View
    {
        $to = CarbonImmutable::now();

        return view('admin.org.ai-quality', [
            'organization' => $organization,
            'quality' => $report->forOrganization($organization, $to->subDays(30), $to),
        ]);
    }

    public function aiConsumption(
        Request $request,
        Organization $organization,
        OrganizationAiConsumption $consumption,
        OrganizationAiEconomicUsage $usage,
    ): View {
        $filters = AiConsumptionFilters::fromRequest($request);
        $month = AiConsumptionFilters::currentMonth();

        // TASK-1228 : le budget mensuel n'a de sens que sur la fenetre de la
        // garde ; sur une periode personnalisee, « consomme » reste vrai mais
        // « reste » n'est pas calcule.
        $isCurrentMonth = $filters->from->equalTo($month->from) && $filters->to->equalTo($month->to);
        $economics = $usage->summary((string) $organization->id, $filters->from, $filters->to);
        $budget = $organization->aiSetting?->monthly_budget_usd;
        $budget = $budget !== null ? (float) $budget : null;

        // TASK-1229 : credit IA par utilisateur — politique effective de
        // l'Organization et utilisations creditees de chaque membre sur le
        // mois courant (jamais sur une periode personnalisee : le credit n'a
        // de sens que sur la fenetre du budget).
        $creditPolicy = app(AiUserCreditSettings::class)->policyFor($organization);
        $creditUses = $isCurrentMonth
            ? $usage->creditUsesByUser((string) $organization->id, $filters->from, $filters->to)
            : null;

        // TASK-1438 — SW-10 : le Shell Welcome de CETTE Organization, meme periode, meme doctrine que la garde.
        $guestShell = [
            'state' => app(GuestShellPolicyService::class)->state($organization),
            'usage' => app(GuestShellUsageService::class)->organizationUsage($organization, $filters->from, $filters->to),
            // TASK-1441 (MASTER Q69) : le mode choisi par le SuperAdmin et la decision EFFECTIVE sur l'accueil public — lecture seule.
            'display' => app(GuestShellDisplayModeResolver::class)->resolve($organization, app(GuestPageContextResolver::class)->organizationHome($organization)),
        ];

        return view('admin.org.ai-consumption', [
            'organization' => $organization,
            'guestShell' => $guestShell,
            'filters' => $filters,
            'isCurrentMonth' => $isCurrentMonth,
            'economics' => $economics,
            'economicsByUser' => $usage->byUser((string) $organization->id, $filters->from, $filters->to),
            // TASK-1258 : « Fonctions les plus consommatrices » — la MEME autorite,
            // groupee par process, org-wide sur la periode (comme le bloc budget :
            // les filtres de dimension ne s'y appliquent pas).
            'economicsByProcess' => $usage->generationByProcess((string) $organization->id, $filters->from, $filters->to),
            'creditPolicy' => $creditPolicy,
            'creditUses' => $creditUses,
            'budget' => [
                'monthly_usd' => $budget,
                'consumed_usd' => $economics['total_known_cost_usd'],
                // Reste = budget - MESURE ; les inconnus sont comptes a cote,
                // jamais soustraits ni supposes nuls. Sans aucune mesure, la
                // garde n'a rien retranche : reste = budget, 0 % — une seule
                // regle pour les deux chiffres (revue PASS B). Le pourcentage
                // n'est PAS plafonne : 250 % consomme s'affiche 250 %.
                'remaining_usd' => $isCurrentMonth && $budget !== null
                    ? $budget - (float) ($economics['total_known_cost_usd'] ?? 0.0)
                    : null,
                'percent' => $isCurrentMonth && $budget !== null && $budget > 0
                    ? round((float) ($economics['total_known_cost_usd'] ?? 0.0) / $budget * 100, 1)
                    : null,
            ],
            // Le budget et la ventilation portent sur TOUTE l'Organization : les
            // filtres de dimension (utilisateur, process, modele, fournisseur)
            // ne s'y appliquent pas — l'ecran le dit quand ils sont poses.
            'economicsIgnoreDimensionFilters' => $filters->userId !== null || $filters->process !== null || $filters->model !== null || $filters->provider !== null,
            'summary' => $consumption->summary($organization->id, $filters),
            'byProcess' => $consumption->byProcess($organization->id, $filters),
            'byModel' => $consumption->byModel($organization->id, $filters),
            'byProvider' => $consumption->byProvider($organization->id, $filters),
            'byUser' => $consumption->byUser($organization->id, $filters),
            'byDay' => $consumption->byDay($organization->id, $filters),
            'available' => $consumption->availableFilters($organization->id, $filters),
            'monthlyBudgetUsd' => $organization->aiSetting?->monthly_budget_usd,
        ]);
    }

    // ── Design / Homepage ───────────────────────────────────────────────────────

    public function homepage(Organization $organization): View
    {
        return view('admin.org.homepage', compact('organization'));
    }

    public function updateHomepage(Request $request, Organization $organization): RedirectResponse
    {
        $validated = $request->validate([
            'homepage_template' => ['nullable', 'string', Rule::in(['default', 'bouclepro_hero_v2', 'artscilab_hero', 'ofsh_hero'])],
            'subheadline' => ['nullable', 'string', 'max:500'],
            'card_create_label' => ['nullable', 'string', 'max:100'],
            'card_meet_label' => ['nullable', 'string', 'max:100'],
            'card_help_label' => ['nullable', 'string', 'max:100'],
            'card_offer_label' => ['nullable', 'string', 'max:100'],
            'ai_note' => ['nullable', 'string', 'max:255'],
            'primary_cta_label' => ['nullable', 'string', 'max:100'],
            'primary_cta_url' => ['nullable', 'string', 'max:500'],
            'secondary_cta_label' => ['nullable', 'string', 'max:100'],
            'secondary_cta_url' => ['nullable', 'string', 'max:500'],
            'headline_solid' => ['nullable', 'string', 'max:100'],
            'headline_outline' => ['nullable', 'string', 'max:200'],
            'card_1_label' => ['nullable', 'string', 'max:100'],
            'card_2_label' => ['nullable', 'string', 'max:100'],
            'card_3_label' => ['nullable', 'string', 'max:100'],
            'card_4_label' => ['nullable', 'string', 'max:100'],
        ]);

        foreach (['primary_cta_url', 'secondary_cta_url'] as $urlField) {
            if (! empty($validated[$urlField]) && ! $this->isSafeHomepageUrl($validated[$urlField])) {
                return back()->withErrors([$urlField => 'URL invalide. Utilise une URL interne relative ou une URL HTTPS.'])->withInput();
            }
        }

        $template = $validated['homepage_template'] ?? null;

        $settings = [];
        foreach (['subheadline', 'card_create_label', 'card_meet_label', 'card_help_label', 'card_offer_label', 'ai_note', 'primary_cta_label', 'primary_cta_url', 'secondary_cta_label', 'secondary_cta_url', 'headline_solid', 'headline_outline', 'card_1_label', 'card_2_label', 'card_3_label', 'card_4_label'] as $field) {
            if (filled($validated[$field] ?? null)) {
                $settings[$field] = $validated[$field];
            }
        }

        $organization->update([
            'homepage_template' => $template,
            'homepage_settings' => ! empty($settings) ? $settings : null,
        ]);

        return redirect()->route('organization.admin.homepage', $organization)
            ->with('success', 'Page d\'accueil mise à jour.');
    }

    private function isSafeHomepageUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https';
    }

    // ── Design / Themes ─────────────────────────────────────────────────────────

    public function themes(Request $request, Organization $organization): View
    {
        $mainOrgId = Organization::orderBy('created_at')->value('id');
        $themes = Theme::with('organization')
            ->whereIn('organization_id', [$organization->id, $mainOrgId])
            ->orderBy('is_default', 'desc')
            ->orderBy('label')
            ->get();

        $currentTheme = null;
        if ($request->filled('theme')) {
            $currentTheme = $themes->firstWhere('key', $request->theme);
        }
        if (! $currentTheme) {
            $currentTheme = $themes->firstWhere('is_default', true) ?? $themes->first();
        }

        $themeKeys = $themes->pluck('key')->values()->all();
        $currentIndex = array_search($currentTheme->key, $themeKeys);
        $prevTheme = $currentIndex > 0 ? $themes[$currentIndex - 1] : null;
        $nextTheme = $currentIndex < count($themeKeys) - 1 ? $themes[$currentIndex + 1] : null;

        return view('admin.org.themes.index', compact('organization', 'themes', 'currentTheme', 'prevTheme', 'nextTheme'));
    }

    public function themesCreate(Organization $organization): View
    {
        return view('admin.org.themes.create', compact('organization'));
    }

    public function themesStore(Request $request, Organization $organization): RedirectResponse
    {
        if ($request->has('tokens') && is_string($request->tokens)) {
            $request->merge(['tokens' => json_decode($request->tokens, true) ?? []]);
        }
        if ($request->has('dark_tokens') && is_string($request->dark_tokens)) {
            $request->merge(['dark_tokens' => json_decode($request->dark_tokens, true) ?? []]);
        }

        $data = $request->validate([
            'key' => 'required|string|max:50|unique:themes,key',
            'label' => 'required|string|max:100',
            'description' => 'nullable|string',
            'tokens' => ['required', 'array', function ($attribute, $value, $fail) {
                foreach ($value as $key => $color) {
                    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                        $fail("Le token « {$key} » doit être une couleur hexadécimale valide.");
                    }
                }
            }],
            'dark_tokens' => ['nullable', 'array', function ($attribute, $value, $fail) {
                foreach ($value as $key => $color) {
                    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                        $fail("Le token sombre « {$key} » doit être une couleur hexadécimale valide.");
                    }
                }
            }],
        ]);

        $data['organization_id'] = $organization->id;
        $data['is_default'] = false;
        $data['dark_tokens'] = $data['dark_tokens'] ?? [];

        $theme = Theme::create($data);
        Theme::regenerateCache();

        return redirect()->route('organization.admin.themes', [$organization, 'theme' => $theme->key])
            ->with('success', 'Thème « '.$theme->label.' » créé.');
    }

    public function themesEdit(Organization $organization, Theme $theme): View
    {
        abort_if($theme->organization_id !== $organization->id, 403, 'Tu ne peux modifier que tes propres thèmes.');

        return view('admin.org.themes.edit', compact('organization', 'theme'));
    }

    public function themesUpdate(Request $request, Organization $organization, Theme $theme): RedirectResponse
    {
        abort_if($theme->organization_id !== $organization->id, 403, 'Tu ne peux modifier que tes propres thèmes.');

        if ($request->has('tokens') && is_string($request->tokens)) {
            $request->merge(['tokens' => json_decode($request->tokens, true) ?? []]);
        }
        if ($request->has('dark_tokens') && is_string($request->dark_tokens)) {
            $request->merge(['dark_tokens' => json_decode($request->dark_tokens, true) ?? []]);
        }

        $data = $request->validate([
            'key' => ['required', 'string', 'max:50', Rule::unique('themes', 'key')->ignore($theme->id)],
            'label' => 'required|string|max:100',
            'description' => 'nullable|string',
            'tokens' => ['required', 'array', function ($attribute, $value, $fail) {
                foreach ($value as $key => $color) {
                    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                        $fail("Le token « {$key} » doit être une couleur hexadécimale valide.");
                    }
                }
            }],
            'dark_tokens' => ['nullable', 'array', function ($attribute, $value, $fail) {
                foreach ($value as $key => $color) {
                    if (! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                        $fail("Le token sombre « {$key} » doit être une couleur hexadécimale valide.");
                    }
                }
            }],
        ]);
        $data['dark_tokens'] = $data['dark_tokens'] ?? [];

        $theme->update($data);
        Theme::regenerateCache();

        return redirect()->route('organization.admin.themes', [$organization, 'theme' => $theme->key])
            ->with('success', 'Thème « '.$theme->label.' » mis à jour.');
    }

    public function themesDestroy(Organization $organization, Theme $theme): RedirectResponse
    {
        abort_if($theme->organization_id !== $organization->id, 403, 'Tu ne peux supprimer que tes propres thèmes.');

        if ($theme->is_default) {
            return back()->with('error', 'Impossible de supprimer le thème par défaut.');
        }

        Organization::where('theme_id', $theme->id)->update(['theme_id' => null]);

        $theme->delete();
        Theme::regenerateCache();

        return redirect()->route('organization.admin.themes', [$organization])
            ->with('success', 'Thème « '.$theme->label.' » supprimé.');
    }

    public function themesAssign(Organization $organization, Theme $theme): RedirectResponse
    {
        $mainOrgId = Organization::orderBy('created_at')->value('id');
        abort_if(
            $theme->organization_id !== $organization->id && $theme->organization_id !== $mainOrgId,
            403,
            'Ce thème ne peut pas être sélectionné pour cette organisation.'
        );

        $organization->update(['theme_id' => $theme->id]);

        return redirect()->route('organization.admin.themes', [$organization, 'theme' => $theme->key])
            ->with('success', 'Thème « '.$theme->label.' » appliqué.');
    }

    // ── Login history ─────────────────────────────────────────────────────────

    public function loginHistory(Request $request, Organization $organization): View
    {
        $query = LoginLog::where('organization_id', $organization->id)
            ->with('user');

        if ($request->filled('search')) {
            $query->whereHas('user', function ($q) use ($request) {
                $q->where('name', 'like', '%'.$request->search.'%')
                    ->orWhere('email', 'like', '%'.$request->search.'%');
            });
        }

        // TASK-1938 C3 (demande Cyril, 07/12) — « Par personne », comme le superadmin (C2) : la
        // suite de la carte « Qui se connecte le plus (30 jours) » du tableau de bord de
        // l'organisation. Fenetre de 7, 30 (defaut) ou 90 jours ; meme recherche que la liste.
        $parPersonne = $request->input('vue') === 'personnes';
        $jours = in_array((int) $request->input('jours'), [7, 30, 90], true) ? (int) $request->input('jours') : 30;

        if ($parPersonne) {
            $personnes = $query->setEagerLoads([])
                ->where('login_logs.created_at', '>=', now()->subDays($jours))
                ->selectRaw('login_logs.user_id, COUNT(*) as logins, MAX(login_logs.created_at) as derniere')
                ->groupBy('login_logs.user_id')
                ->orderByDesc('logins')
                ->orderByDesc('derniere')
                ->paginate(25)->withQueryString();

            return view('admin.org.login-history.index', [
                'organization' => $organization,
                'parPersonne' => true,
                'jours' => $jours,
                'personnes' => $personnes,
                'membres' => User::whereIn('id', $personnes->pluck('user_id'))->get()->keyBy('id'),
            ]);
        }

        $direction = $request->direction === 'asc' ? 'asc' : 'desc';

        match ($request->sort) {
            'user' => $query->orderBy(
                User::select('name')->whereColumn('id', 'login_logs.user_id')->limit(1),
                $direction
            ),
            'ip_address' => $query->orderBy('ip_address', $direction),
            default => $query->latest('created_at'),
        };

        $loginLogs = $query->paginate(25)->withQueryString();

        return view('admin.org.login-history.index', [
            'organization' => $organization,
            'loginLogs' => $loginLogs,
            'parPersonne' => false,
            'jours' => $jours,
        ]);
    }

    public function loginHistoryUser(Request $request, Organization $organization, User $user): View
    {
        abort_if($user->organization_id !== $organization->id, 404);

        $logs = LoginLog::where('user_id', $user->id)
            ->where('organization_id', $organization->id)
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('admin.org.login-history.user', [
            'organization' => $organization,
            'user' => $user,
            'logs' => $logs,
        ]);
    }

    /**
     * TASK-1694 bug AB — la liste montre CE QUE CETTE ORGANIZATION ENVOIE.
     *
     * ## L'impasse corrigee
     *
     * Cyril : « l'utilisateur n'a aucun bouton Creer et une liste vide — c'est
     * donc une impasse pour lui ». C'etait exact : cet ecran ne listait que les
     * lignes rattachees a l'Organization, et depuis le bug N le seeder n'en cree
     * plus aucune. OFSH voyait donc un tableau vide, sans aucun geste possible.
     *
     * ## Une seule ligne par (slug, langue), et la SOURCE est dite
     *
     * Pas deux tableaux. La question que se pose un administrateur est « quel
     * email part de chez moi, et d'ou vient-il ? » — pas « quelles lignes
     * existent en base ». Chaque gabarit apparait donc UNE fois :
     *
     *   · l'Organization l'a adapte  -> sa version, action « Modifier » ;
     *   · sinon                      -> la version Plateforme, action « Adapter ».
     *
     * C'est aussi ce qui rend l'ecran honnete : il montre la version qui part
     * REELLEMENT, celle que le resolveur du bug M choisirait.
     *
     * ## On ne modifie pas un gabarit Global depuis ici
     *
     * Decision de Cyril : « on ne peut pas modifier les emails global, mais on
     * peut les cloner ». Une Organization qui editerait la ligne globale
     * changerait l'email de TOUTES les autres — l'ecran ne propose donc jamais
     * ce geste.
     */
    public function systemEmailTemplates(Request $request, Organization $organization): View
    {
        // TASK-1694 bug R — la capacite est gouvernee par l'Organization.
        //
        // Demande de Cyril : « desactiver le fait qu'une organisation puisse
        // modifier les emails types », avec une case a cocher dans la
        // configuration. Le refus est au SERVEUR : l'entree de menu disparait,
        // mais une garde de vue n'est pas une protection — l'adresse resterait
        // atteignable.
        //
        // 403 et non 404 : l'ecran EXISTE, et la garde de tenant qui rend 404
        // (voir plus bas) repond a une autre question. Confondre les deux
        // rendrait illisible ce qui est refuse et pourquoi.
        abort_unless($organization->canEditSystemEmails(), 403);

        $locale = $request->input('locale', $organization->locale);

        $filtreLangue = fn ($query) => $locale ? $query->where('locale', $locale) : $query;

        $propres = $filtreLangue(
            SystemEmailTemplate::query()->where('organization_id', $organization->id)
        )->get();

        $adaptes = $propres->map(fn (SystemEmailTemplate $t) => $t->slug.'|'.$t->locale)->all();

        $globaux = $filtreLangue(
            SystemEmailTemplate::query()->whereNull('organization_id')
        )->get()->reject(
            fn (SystemEmailTemplate $t) => in_array($t->slug.'|'.$t->locale, $adaptes, true)
        );

        $templates = $propres
            ->map(fn (SystemEmailTemplate $t) => ['template' => $t, 'adapte' => true])
            ->concat($globaux->map(fn (SystemEmailTemplate $t) => ['template' => $t, 'adapte' => false]))
            ->sortBy([
                fn (array $a, array $b) => ($a['template']->locale ?? '') <=> ($b['template']->locale ?? ''),
                fn (array $a, array $b) => $a['template']->name <=> $b['template']->name,
            ])
            ->values();

        return view('admin.org.system-email-templates', [
            'organization' => $organization,
            'templates' => $templates,
            'currentLocale' => $locale,
        ]);
    }

    /**
     * TASK-1694 bug AB — CLONER un gabarit Global vers cette Organization.
     *
     * ## Ce que ce geste fait, et ne fait pas
     *
     * Il copie le texte de la ligne Plateforme dans une ligne propre a
     * l'Organization. La ligne Global n'est pas touchee : la modifier changerait
     * l'email de toutes les autres Organizations.
     *
     * ## Nee DESACTIVEE
     *
     * Invariant de TASK-1681, et il compte ici : tant que la copie est decochee,
     * le resolveur (bug M) continue de servir la version Plateforme. L'admin
     * relit son texte, puis l'active explicitement. Une copie active d'emblee
     * remplacerait l'email sans que personne ne l'ait relu.
     *
     * ## `firstOrCreate`, et la source doit etre GLOBALE
     *
     * Pas de doublon si le geste est rejoue. Et la source est verifiee globale :
     * cloner la ligne d'une AUTRE Organization ferait franchir une frontiere de
     * tenant a un texte — 404, comme la garde voisine.
     */
    public function adaptSystemEmailTemplate(Organization $organization, SystemEmailTemplate $systemEmailTemplate): RedirectResponse
    {
        // TASK-1694 bug R — meme garde que la liste, au SERVEUR.
        abort_unless($organization->canEditSystemEmails(), 403);

        abort_if($systemEmailTemplate->organization_id !== null, 404);

        $copie = SystemEmailTemplate::firstOrCreate(
            [
                'organization_id' => $organization->id,
                'locale' => $systemEmailTemplate->locale,
                'slug' => $systemEmailTemplate->slug,
            ],
            [
                'name' => $systemEmailTemplate->name,
                'subject' => $systemEmailTemplate->subject,
                'content_html' => $systemEmailTemplate->content_html,
                'variables' => $systemEmailTemplate->variables,
                'enabled' => false,
            ],
        );

        return redirect()
            ->route('organization.admin.system-email-templates.edit', [$organization, $copie])
            ->with(
                $copie->wasRecentlyCreated ? 'success' : 'info',
                $copie->wasRecentlyCreated
                    ? __('admin.system_email_adapted')
                    : __('admin.system_email_adapt_exists'),
            );
    }

    public function editSystemEmailTemplate(Organization $organization, SystemEmailTemplate $systemEmailTemplate): View
    {
        // TASK-1694 bug R — meme garde que la liste, au SERVEUR.
        abort_unless($organization->canEditSystemEmails(), 403);

        abort_if($systemEmailTemplate->organization_id !== $organization->id, 404);

        return view('admin.org.system-email-template-edit', [
            'organization' => $organization,
            'systemEmailTemplate' => $systemEmailTemplate,
        ]);
    }

    public function updateSystemEmailTemplate(Request $request, Organization $organization, SystemEmailTemplate $systemEmailTemplate): RedirectResponse
    {
        // TASK-1694 bug R — meme garde que la liste, au SERVEUR.
        abort_unless($organization->canEditSystemEmails(), 403);

        abort_if($systemEmailTemplate->organization_id !== $organization->id, 404);

        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'content_html' => 'required|string',
            'enabled' => 'boolean',
        ]);

        $validated['enabled'] = $request->boolean('enabled');

        $systemEmailTemplate->update($validated);

        return redirect()->route('organization.admin.system-email-templates', $organization)
            ->with('success', __('admin.emailer_updated'));
    }

    private function comingSoon(Organization $organization, string $sectionName): View
    {
        return view('admin.org.coming-soon', [
            'organization' => $organization,
            'sectionName' => $sectionName,
        ]);
    }
}
