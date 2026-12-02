<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureProfileComplete;
use App\Models\AiConfig;
use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\LoopJoinRequest;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\Referral;
use App\Models\User;
use App\Services\Ai\ClarifyUserHelpRequestService;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\LoopKnowledgeAnswerService;
use App\Services\ChatLoop\ChatLoopAiService;
use App\Services\HelpRequestRelayService;
use App\Services\LoopGovernanceService;
use App\Services\LoopMessageService;
use App\Services\Loops\LoopLifecycleService;
use App\Services\Loops\LoopPresetConfigurator;
use App\Services\LoopService;
use App\Support\Ai\AiExecutionPath;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiFeatureGate;
use App\Support\Ai\AiRefusedException;
use App\Support\Loops\CouvertureDeBoucle;
use App\Support\Loops\HelpRequestHandoff;
use App\Support\Loops\LoopCardRegistry;
use App\Support\Loops\LoopPermissionResolver;
use App\Support\Loops\LoopRoleRegistry;
use App\Support\Loops\LoopSearch;
use App\Support\Loops\LoopTypeRegistry;
use App\Support\Loops\VisibleLoops;
use App\Support\Tenancy\CurrentOrganization;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LoopController extends Controller
{
    use CouvertureDeBoucle;

    /**
     * Combien d'outils la barre de ChatLoop montre directement.
     *
     * **Ce n'est pas la regle des outils mis en avant** (trois au plus,
     * TASK-1124), qui vit dans `LoopCardCompositionService::MAX_PRIMARY` et
     * n'a pas bouge. Ici on ne parle que de place a l'ecran.
     */
    private const TOOLBAR_VISIBLE = 5;

    public function __construct(
        private readonly LoopService $loopService,
        private readonly LoopMessageService $loopMessageService,
        private readonly ChatLoopAiService $chatLoopAiService,
        private readonly AiProvider $aiProvider,
        private readonly HelpRequestHandoff $helpRequestHandoff,
    ) {}

    private function resolveOrganization(): Organization
    {
        $organization = CurrentOrganization::get();

        if ($organization) {
            assert($organization instanceof Organization);

            return $organization;
        }

        $user = auth()->user();

        if (! $user->organization) {
            abort(404);
        }

        assert($user->organization instanceof Organization);

        return $user->organization;
    }

    /**
     * APPARTENANCE au tenant. Inchangee.
     *
     * Appelee vingt-trois fois dans ce controleur, sur des gestes qui supposent
     * d'ETRE de la maison : creer une Boucle, la modifier, inviter, rejoindre,
     * quitter, ecrire, archiver. Un SuperAdmin plateforme n'y est PAS exempte —
     * inspecter un tenant n'est pas y participer.
     *
     * TASK-1658 avait d'abord branche cette methode sur
     * `canAccessOrganization()`. C'etait trop large : l'exemption se propageait
     * aux vingt-trois sites, dont `create`, `store`, `join` et `leave`. Cinq
     * tests existants l'ont refuse, dont un sans ambiguite —
     * « loops create returns 404 for admin without organization ». Voir
     * {@see assertUserCanInspectOrganization()} pour la lecture.
     */
    private function assertUserBelongsToOrganization(Organization $organization): void
    {
        $user = auth()->user();

        $orgId = $user->organization_id;
        if ($orgId !== $organization->id) {
            abort(404);
        }
    }

    /**
     * TASK-1658 — INSPECTION du tenant : appartenance OU SuperAdmin plateforme.
     *
     * Reservee aux surfaces de LECTURE que le SuperAdmin doit pouvoir consulter
     * sans etre membre. Elle porte un nom different de
     * {@see assertUserBelongsToOrganization()} a dessein : la difference entre
     * les deux est la frontiere entre consulter et agir, et un nom unique pour
     * les deux l'aurait effacee.
     *
     * Employee au seul `index()` — le catalogue des Boucles, l'une des deux
     * surfaces que la recette humaine a trouvees en 404.
     */
    private function assertUserCanInspectOrganization(Organization $organization): void
    {
        abort_unless(auth()->user()?->canAccessOrganization($organization), 404);
    }

    /**
     * TASK-1680 — ADMINISTRATION plateforme : appartenance OU SuperAdmin.
     *
     * Troisieme geste, troisieme nom (doctrine T1658) : consulter
     * ({@see assertUserCanInspectOrganization}), agir en membre
     * ({@see assertUserBelongsToOrganization}), et ici administrer une
     * decision de gouvernance depuis la plateforme. Meme predicat que
     * l'inspection, mais reservee aux mutations dont l'autorite REELLE est
     * le `authorize()` qui suit (policy -> resolveur canonique) : cette
     * garde ne fait que fermer la porte aux anonymes et aux etrangers
     * ordinaires AVANT que la policy ne parle. L'employer sans authorize()
     * en aval serait un contresens.
     */
    private function assertUserCanAdministerOrganization(Organization $organization): void
    {
        abort_unless(auth()->user()?->canAccessOrganization($organization), 404);
    }

    private function resolveOrganizationId(): string
    {
        $organizationId = CurrentOrganization::id();

        if ($organizationId) {
            return $organizationId;
        }

        $user = auth()->user();

        if ($orgId = $user->organization_id) {
            return $orgId;
        }

        abort(403);
    }

    /**
     * La seule Boucle qu'une valeur venue du navigateur ou d'un provider peut
     * designer : active, dans cette Organization, et dont l'utilisateur est
     * membre actif. Tout le reste vaut null — y compris un identifiant qui
     * n'est pas un UUID, comme en produisent les scenarios du FakeAIProvider.
     * Le garde `isUuid` n'est pas cosmetique : comparer une chaine arbitraire
     * a une colonne uuid leve une exception sur PostgreSQL.
     */
    private function publishableLoopOrNull(mixed $loopId, Organization $organization, User $user): ?Loop
    {
        if (! is_string($loopId) || ! Str::isUuid($loopId)) {
            return null;
        }

        return Loop::query()
            ->where('id', $loopId)
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
            ->first();
    }

    /**
     * Une suggestion n'atteint l'ecran que si elle designe une Boucle que
     * l'utilisateur peut reellement utiliser. Le libelle est relu en base :
     * l'IA propose un identifiant, jamais un nom qui fait autorite.
     *
     * TASK-1321 : c'est le DERNIER point de validation avant l'ecran et le
     * handoff — le point qui compte le plus. `provenance.verified` n'est
     * JAMAIS repris tel quel de la couche precedente (elle pourrait avoir ete
     * produite par le repli deterministe `FakeAIProvider`, dont les Boucles
     * de scenario sont fictives) : il est reconstruit ici a partir du seul
     * fait que cette methode vient elle-meme de confirmer,
     * `publishableLoopOrNull()` = appartenance active reelle. Seul
     * `provenance.ai_wording` (texte du modele, jamais une preuve) traverse
     * tel quel depuis la couche precedente, toujours marque `verified: false`.
     *
     * @return array{id: string, label: string, provenance: array{verified: list<array{type: string, loop_id: string}>, ai_wording: array{text: string, verified: false}|null}}|null
     */
    private function validatedSuggestedLoopFor(mixed $suggested, Organization $organization, User $user): ?array
    {
        if (! is_array($suggested)) {
            return null;
        }

        $loop = $this->publishableLoopOrNull($suggested['id'] ?? null, $organization, $user);

        if ($loop === null) {
            return null;
        }

        $aiWordingText = trim((string) ($suggested['provenance']['ai_wording']['text'] ?? ''));

        return [
            'id' => $loop->id,
            'label' => $loop->name,
            'provenance' => [
                'verified' => [
                    ['type' => 'active_membership', 'loop_id' => $loop->id],
                ],
                'ai_wording' => $aiWordingText !== '' ? ['text' => $aiWordingText, 'verified' => false] : null,
            ],
        ];
    }

    /**
     * L'URL d'une page de Boucle, sur la surface d'ou l'on vient.
     *
     * Surface org-scoped (`/org/{organization}/...`) : l'Organization de la
     * requete. Surface courte (`/loops`, `/loops/{loop}/...`) : la route courte,
     * inchangee. Routes plates (`/join-requests/{joinRequest}/accept`,
     * `/loop-members/{member}/role`...) : la requete ne porte ni segment
     * `{organization}` ni segment `loops`, elle ne dit donc pas d'ou l'on vient
     * — mais la Boucle, elle, appartient a exactement une Organization. Avant
     * TASK-1277 ces routes retombaient sur la route courte, qui resout `main` :
     * accepter, refuser ou annuler une demande d'adhesion depuis
     * `/org/{slug}/loops/{loop}` finissait en 404 sur `/loops/{loop}`.
     *
     * Le discriminant est l'URI de la route, pas son nom : `loops.members.role`
     * est nommee sous `loops.` mais vit sur `/loop-members/...`, elle est plate.
     */
    private function loopRoute(string $route, Loop $loop): string
    {
        $organization = request()->route('organization');

        if ($organization && request()->routeIs('organization.*')) {
            return route('organization.'.$route, [
                'organization' => $organization,
                'loop' => $loop,
            ]);
        }

        $uri = request()->route()?->uri() ?? '';

        if ($uri === 'loops' || str_starts_with($uri, 'loops/')) {
            return route($route, $loop);
        }

        return route('organization.'.$route, [
            'organization' => $loop->organization,
            'loop' => $loop,
        ]);
    }

    /**
     * TASK-1680 — meme idiome que {@see resolveRouteLoop()} : les routes
     * org-scopees passent {organization} en premier parametre, les routes
     * courtes passent la demande seule.
     */
    private function resolveRouteJoinRequest(LoopJoinRequest|Organization|string $joinRequestOrOrganization, ?LoopJoinRequest $joinRequest = null): LoopJoinRequest
    {
        if ($joinRequestOrOrganization instanceof LoopJoinRequest) {
            return $joinRequestOrOrganization;
        }

        if ($joinRequest instanceof LoopJoinRequest) {
            return $joinRequest;
        }

        abort(404);
    }

    private function resolveRouteLoop(Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): Loop
    {
        if ($loopOrOrganization instanceof Loop) {
            return $loopOrOrganization;
        }

        if ($loop instanceof Loop) {
            return $loop;
        }

        abort(404);
    }

    public function index(): View|RedirectResponse
    {
        $organizationId = $this->resolveOrganizationId();
        $organization = $this->resolveOrganization();
        $this->assertUserCanInspectOrganization($organization);

        $user = auth()->user();

        // Mono-loop mode: redirect to primary loop if defined
        if ($organization->isMonoLoop()) {
            if ($organization->primary_loop_id) {
                $primaryLoop = $organization->primaryLoop;

                if ($primaryLoop && $primaryLoop->organization_id === $organization->id) {
                    return redirect($this->loopRoute('loops.show', $primaryLoop));
                }
            }

            return view('loops.index', [
                'loops' => collect(),
                'canCreate' => false,
                'noPrimaryLoopWarning' => true,
                // Meme sans Boucle a lister, la vue construit ses onglets de
                // type : elle a besoin de la portee pour les nommer.
                'organization' => $organization,
            ]);
        }

        // Multi-loop mode: show list, redirect if single accessible loop
        $loops = $this->getAccessibleLoopsQuery($organizationId, $user)->get();

        // Les Boucles archivees, pour ceux qui ont le droit de les revoir. Elles
        // ne sont pas melees aux actives : l'archive est une seconde liste, pas
        // une ligne grisee au milieu du catalogue.
        $archivedLoops = $this->archivedLoopsFor($organizationId, $user);

        if ($loops->count() === 1 && $archivedLoops->isEmpty()) {
            return redirect($this->loopRoute('loops.show', $loops->first()));
        }

        $canCreate = $user->can('create', [Loop::class, $organization]);

        // Only the domains actually used by the listed Loops: a filter offering
        // empty options would be noise on a ~200-people Organization.
        $filterDomains = $loops->pluck('categories')->flatten()->unique('id')
            ->sortBy(fn ($c) => $c->displayName('loops'))->values();

        // TASK-1864 — deux presentations du MEME catalogue : `grid` (cartes,
        // par defaut) et `list`. Toute autre valeur retombe sur `grid` : le
        // parametre choisit un gabarit, jamais un perimetre — la liste des
        // Boucles et leurs droits ne dependent pas de lui.
        $catalogView = request()->query('view') === 'list' ? 'list' : 'grid';

        if ($catalogView === 'list') {
            // Le dernier message humain, et SEULEMENT pour les Boucles dont
            // cette personne est membre : un non-membre ne lit jamais un
            // apercu de conversation (« privee » = contenu reserve aux
            // membres, TASK-1075). Une requete pour toutes ces Boucles, bornee
            // a UN message par Boucle (`limit(1)` -> fenetre par Boucle) —
            // jamais la conversation entiere tronquee apres coup.
            $loops->where('is_member', true)->load([
                'recentHumanMessages' => fn ($query) => $query
                    ->where('organization_id', $organizationId)
                    ->limit(1)
                    ->with('sender'),
            ]);
        }

        // `organization` part avec le reste : les onglets de type se nomment
        // **dans la portee**, et un type cree par cette Organization doit y
        // avoir son onglet — `all()` sans portee ne le connait pas.
        return view('loops.index', compact('loops', 'filterDomains', 'archivedLoops', 'organization', 'catalogView'))
            ->with('canCreate', $canCreate);
    }

    /**
     * TASK-1865 — l'APERCU d'une Boucle : un fragment HTML (sans layout), charge
     * a la demande par le tiroir de la grille et les volets de la liste.
     *
     * Aucune regle n'est ecrite ici, toutes sont deleguees :
     * - tenant : appartenance (`assertUserBelongsToOrganization`) ET Boucle de
     *   cette Organization, verifiee ICI — le binding `{loop}` ne filtre pas
     *   par tenant sur la route nue (AppServiceProvider). Pas de bypass
     *   SuperAdmin : inspecter un tenant n'est pas y lire un apercu ;
     * - perimetre : `VisibleLoops`, restreint a CETTE Boucle — donc active
     *   seulement, et avec les annotations d'acces du catalogue ;
     * - contenu reserve : `LoopPolicy::viewWorkspace`, seule autorite. Sans
     *   elle, ni message ni membre nominatif n'est meme CHARGE.
     */
    public function preview(Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): View
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = auth()->user();

        $item = app(VisibleLoops::class)
            ->query((string) $organization->id, $user)
            ->whereKey($loop->getKey())
            ->first();

        // Archivee, inactive ou hors catalogue : rien a montrer, et rien a dire
        // de son existence.
        abort_if($item === null, 404);

        // Le perimetre des membres a MONTRER (TASK-1802) : adhesion active,
        // tenant explicite, titulaire encore dans l'Organization de la Boucle.
        // Le compteur affiche emploie exactement le meme, dans les deux etats.
        $membersQuery = fn () => LoopMember::query()
            ->where('loop_id', $item->id)
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->currentlyInLoopOrganization();

        $memberCount = $membersQuery()->count();

        $canRead = $user->can('viewWorkspace', $item);
        $messages = collect();
        $members = collect();

        if ($canRead) {
            $messages = $item->recentHumanMessages()
                ->where('organization_id', $organization->id)
                ->limit(5)
                ->with('sender')
                ->get();

            $members = $membersQuery()
                ->with('user')
                ->orderByRaw("case when role = 'owner' then 0 else 1 end")
                ->orderBy('joined_at')
                ->orderBy('id')
                ->limit(12)
                ->get();
        }

        return view('loops.partials.preview', [
            'item' => $item,
            'canRead' => $canRead,
            'messages' => $messages,
            'members' => $members,
            'memberCount' => $memberCount,
            // TASK-1885 C4 — vide sans $canRead : aucun membre charge.
            'joinReasons' => LoopJoinRequest::joinReasonsFor($loop, $members->pluck('user_id')),
        ]);
    }

    /**
     * TASK-1801 correctif 05 — « Derniers messages », en PAGE (pas en popup :
     * demande de Cyril apres une premiere version en modale).
     *
     * La Boucle est mise en avant (son visuel, son nom — l'inverse de la
     * version modale, qui mettait l'auteur en avant) : une section par
     * Boucle ou cette personne est membre ET qui porte au moins un message,
     * chacune listant ses 3 messages humains les plus recents, avec lien
     * direct vers le message dans la Boucle (`?message=`).
     *
     * Les quatre memes regles que la version modale, inchangees :
     * - `is_member` (role indifferent, pose par `VisibleLoops`) ;
     * - Boucles ARCHIVEES deja exclues de `$loops` ;
     * - aucun humain derriere (`sender_id` NULL, message IA) exclu ;
     * - une Boucle sans message n'a simplement pas de section.
     */
    public function latestMessages(): View
    {
        $organizationId = $this->resolveOrganizationId();
        $organization = $this->resolveOrganization();
        $this->assertUserCanInspectOrganization($organization);

        $user = auth()->user();

        $loops = $organization->isMonoLoop()
            ? collect()
            : $this->getAccessibleLoopsQuery($organizationId, $user)->get();

        $loopsMembre = $loops->where('is_member', true)->values();

        $loopsAvecMessages = collect();

        if ($loopsMembre->isNotEmpty()) {
            $messagesParBoucle = LoopMessage::query()
                ->whereIn('loop_id', $loopsMembre->pluck('id'))
                ->where('organization_id', $organizationId)
                ->humanVisible()
                ->with('sender')
                ->latest('created_at')
                // TASK-1872 correctif 08 — DEPARTAGE DETERMINISTE.
                //
                // Deux messages de la meme seconde laissaient l'ordre au
                // hasard du plan d'execution : la selection des trois pouvait
                // changer d'un rafraichissement a l'autre, et l'inversion
                // d'affichage ci-dessous aurait rendu ce hasard VISIBLE. Les
                // identifiants sont des UUIDv7 (`HasUuids` rend `Str::uuid7()`
                // dans cette version) : ils sont ordonnables dans le temps, et
                // departagent donc sans inventer de critere etranger.
                ->orderByDesc('id')
                ->get()
                ->groupBy('loop_id');

            $loopsAvecMessages = $loopsMembre
                ->filter(fn ($loop) => $messagesParBoucle->has($loop->id))
                ->map(function ($loop) use ($messagesParBoucle) {
                    // Les TROIS PLUS RECENTS : la selection se fait sur la
                    // collection decroissante, et elle ne change pas.
                    $troisPlusRecents = $messagesParBoucle->get($loop->id)->take(3);

                    return [
                        'loop' => $loop,
                        /* TASK-1872 correctif 08 — la cle de tri des Boucles est
                           CALCULEE ICI, avant toute inversion.
                           ==========================================
                           Demande de Cyril : « les messages au sein d'une
                           boucle sont classes par ordre decroissant de date,
                           il faudrait faire l'inverse. » Le classement des
                           BOUCLES, lui, ne change pas : la plus recemment
                           active reste en tete.

                           Le code lisait cette activite sur `messages->first()`
                           « puisque la collection est deja triee ». Inverser
                           l'affichage aurait fait de `first()` le message le
                           plus ANCIEN du groupe : les Boucles se seraient
                           reordonnees en silence, sans que rien ne le
                           signale. On fige donc la valeur pendant qu'elle est
                           encore juste, au lieu de la rededuire apres coup. */
                        'activite' => $troisPlusRecents->first()->created_at,
                        /* Le message le PLUS RECENT, nomme.
                           --------------------------------
                           Le clic sur la couverture y mene — « emmene-moi la
                           ou la conversation en est ». La vue le lisait sur
                           `messages->first()`, ce qui etait juste tant que la
                           collection etait decroissante ; apres inversion,
                           elle aurait mene au plus ANCIEN des trois, sans
                           erreur et sans rien signaler. Nommer la destination
                           rend la vue INDEPENDANTE du sens d'affichage. */
                        'dernier' => $troisPlusRecents->first(),
                        // Du plus ANCIEN au plus recent : on lit un extrait de
                        // conversation, et une conversation se lit dans le sens
                        // ou elle s'est tenue.
                        'messages' => $troisPlusRecents->reverse()->values(),
                    ];
                })
                // La Boucle la plus RECEMMENT active d'abord — sur la valeur
                // FIGEE plus haut, jamais relue sur `messages`, qui est
                // desormais croissante.
                ->sortByDesc(fn (array $entree) => $entree['activite'])
                ->values();
        }

        return view('loops.latest-messages', [
            'organization' => $organization,
            'aAuMoinsUneBoucle' => $loopsMembre->isNotEmpty(),
            'loopsAvecMessages' => $loopsAvecMessages,
        ]);
    }

    /**
     * TASK-1885 C9 (demande Cyril, 22/11) — rechercher dans MES Boucles
     * (messages, articles, dossiers, evenements). Meme perimetre que
     * « Derniers messages » : les Boucles ou la personne est membre.
     */
    public function search(Request $request): View
    {
        $organizationId = $this->resolveOrganizationId();
        $organization = $this->resolveOrganization();
        $this->assertUserCanInspectOrganization($organization);

        $terme = trim(Str::limit((string) $request->query('q', ''), LoopSearch::MAX, ''));

        $loopsMembre = $organization->isMonoLoop()
            ? collect()
            : $this->getAccessibleLoopsQuery($organizationId, auth()->user())->get()->where('is_member', true)->values();

        $resultats = app(LoopSearch::class)->rechercher($terme, $loopsMembre, (string) $organizationId);

        return view('loops.search', [
            'organization' => $organization,
            'terme' => $terme,
            'tropCourt' => $terme !== '' && mb_strlen($terme) < LoopSearch::MIN,
            'aAuMoinsUneBoucle' => $loopsMembre->isNotEmpty(),
            'resultats' => $resultats,
            'total' => $resultats->sum('total'),
        ]);
    }

    /**
     * Les Boucles archivees que cette personne peut encore consulter.
     *
     * `loops.archive` sert de critere : qui peut archiver peut relire ce qu'il a
     * archive. Un membre simple n'en voit aucune — pour lui, la Boucle a
     * simplement quitte la liste.
     *
     * @return \Illuminate\Support\Collection<int, Loop>
     */
    private function archivedLoopsFor(string $organizationId, $user): \Illuminate\Support\Collection
    {
        $resolver = app(LoopPermissionResolver::class);

        return Loop::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'archived')
            ->with('owners.user')
            ->withCount('activeMembers')
            ->latest('archived_at')
            ->get()
            ->filter(fn (Loop $loop) => $resolver->can($user, $loop, 'loops.archive'))
            ->values();
    }

    /**
     * The catalog: every active Loop of the Organization is discoverable,
     * whether the user is a member or not (TASK-1075 — "privée" no longer
     * means "hidden", it means "content locked to members"). Membership and
     * pending-request state are annotated via correlated EXISTS subqueries
     * so the view can render the right CTA without N+1 queries.
     *
     * TASK-1364 — la requete vit desormais dans `VisibleLoops`, pour que le
     * Shell nomme EXACTEMENT les Boucles que cette page montre. Le catalogue
     * n'a pas change : la primitive porte la meme requete, mot pour mot.
     */
    private function getAccessibleLoopsQuery(string $organizationId, $user)
    {
        return app(VisibleLoops::class)->query($organizationId, $user);
    }

    public function create(): View
    {
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);
        $this->authorize('create', [Loop::class, $organization]);

        return view('loops.create', [
            'domains' => $this->organizationDomains($organization),
            'organization' => $organization,
            // Les types **ouverts a cette Organization** : un type ouvert pour
            // elle seule doit apparaitre, un type ferme chez elle doit
            // disparaitre.
            'loopTypes' => app(LoopTypeRegistry::class)->available($organization),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);
        $this->authorize('create', [Loop::class, $organization]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'tagline' => 'nullable|string|max:140',
            'description' => 'nullable|string|max:5000',
            'access_mode' => ['nullable', Rule::in(Loop::ACCESS_MODES)],
            'cover_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'category_ids' => 'nullable|array|max:'.Loop::MAX_DOMAINS,
            'category_ids.*' => 'string',
            'type' => ['nullable', Rule::in(app(LoopTypeRegistry::class)->availableKeys())],
            // TASK-1717 — le slug se choisit DES la creation.
            'slug' => Loop::slugRules($organization->id),
        ]);

        $loop = $this->loopService->createLoop(
            $request->user(),
            $data['name'],
            $data['description'] ?? null,
            'private',
            $data['tagline'] ?? null,
            $data['access_mode'] ?? Loop::ACCESS_REQUEST,
            null,
            $data['type'] ?? null,
        );

        // TASK-1717 — le slug demande REMPLACE celui que le service vient de
        // deriver du nom. On ne touche pas a `createLoop()` : sa signature est
        // appelee de huit endroits, et lui ajouter un parametre ferait payer
        // sept appelants pour un besoin qui n'en concerne qu'un. La validation
        // ci-dessus a deja prouve l'unicite dans cette Organization.
        if (! empty($data['slug']) && $data['slug'] !== $loop->slug) {
            $loop->update(['slug' => $data['slug']]);
        }

        $loop->categories()->sync($this->resolveDomainIds($organization, $data['category_ids'] ?? []));

        if ($request->hasFile('cover_image')) {
            $loop->update(['cover_image_path' => $this->rangerCouverture($request, $loop)]);
        }

        // TASK-1076: optional post-creation step. Never blocking — the screen
        // offers "Plus tard" and "Ouvrir la Boucle".
        return redirect($this->loopRoute('loops.invite', $loop))
            ->with('success', __('loops.created_success'));
    }

    public function edit(Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): View
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $loop);

        $loop->load('categories');

        return view('loops.edit', [
            'loop' => $loop,
            'domains' => $this->organizationDomains($organization),
        ]);
    }

    public function update(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $loop);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'tagline' => 'nullable|string|max:140',
            // TASK-1885 C7 — le Pitch, sur l'ecran de modification.
            'pitch' => Loop::pitchRules(),
            'description' => 'nullable|string|max:5000',
            'access_mode' => ['nullable', Rule::in(Loop::ACCESS_MODES)],
            'cover_image' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048',
            'remove_cover_image' => 'nullable|boolean',
            'category_ids' => 'nullable|array|max:'.Loop::MAX_DOMAINS,
            'category_ids.*' => 'string',
            // TASK-1717 — `ignore($loop)` : reenregistrer le formulaire sans
            // toucher au slug ne doit pas le declarer en collision avec
            // lui-meme.
            'slug' => Loop::slugRules($organization->id, $loop),
        ]);

        // Champ laisse vide = slug INCHANGE. Le retirer du lot plutot que
        // d'ecrire `null` : la colonne est `NOT NULL`, et surtout une URL
        // publique ne doit pas disparaitre parce qu'on a corrige une faute de
        // frappe dans la description.
        if (empty($data['slug'])) {
            unset($data['slug']);
        }

        // Absent du formulaire = INCHANGE ; vide = efface.
        if (array_key_exists('pitch', $data)) {
            $data['pitch'] = Loop::normaliserPitch($data['pitch']);
        }

        // TASK-1725 — le `false` distingue « n'y touche pas » de « efface ». Les
        // confondre effacerait la couverture a chaque enregistrement du
        // formulaire ou le champ reste vide, c'est-a-dire presque toujours.
        $couverture = $this->couvertureDemandee($request, $loop);

        if ($couverture !== false) {
            $data['cover_image_path'] = $couverture;
        }

        $loop->categories()->sync($this->resolveDomainIds($organization, $data['category_ids'] ?? []));

        unset($data['cover_image'], $data['remove_cover_image'], $data['category_ids']);

        $this->loopService->updateLoop($loop, $data);

        // TASK-1076: editing is started from the catalog, so we come back to it
        // (with ?updated=<id> to highlight the card) instead of dropping the user
        // into the workspace. The AdminLoopController flow is untouched.
        return redirect($this->loopsIndexRoute(['updated' => $loop->id]))
            ->with('success', __('loops.catalog_updated'));
    }

    /**
     * Optional "invite people" step shown right after a Loop is created.
     * Restricted to whoever may manage the Loop (owner / Organization admin) —
     * a standard member never reaches it.
     */
    public function invite(Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): View
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('addMembers', $loop);

        return view('loops.invite', [
            'loop' => $loop,
            'candidates' => $this->loopService->invitableOrganizationMembers($loop),
            'pendingInvitations' => $this->loopInvitationsFor($loop),
        ]);
    }

    /**
     * E-mail invitations of this Loop, through the shared visibility scope so
     * this screen, the Members Card and the Organization tracking page always
     * agree on who sees what and on what a revocation looks like.
     *
     * @return Collection<int, LoopInvitation>
     */
    private function loopInvitationsFor(Loop $loop): Collection
    {
        return LoopInvitation::visibleTo(auth()->user())
            ->where('loop_id', $loop->id)
            ->latest()
            ->get();
    }

    public function storeMembers(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('addMembers', $loop);

        $data = $request->validate([
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'string',
        ]);

        // Re-scope server-side: only active users of THIS Organization, whatever
        // the form posted.
        $userIds = $this->loopService->invitableOrganizationMembers($loop)
            ->whereIn('id', $data['user_ids'])
            ->pluck('id')
            ->all();

        $result = $this->loopService->addMembersFromOrganization($loop, $userIds, $request->user());

        return redirect($this->loopRoute('loops.invite', $loop))
            ->with('success', trans_choice('loops.invite_members_added', $result['added'], ['count' => $result['added']]));
    }

    /** Active Organization members who are not active members of this Loop yet. */

    /** Domains (Annuaire referential) selectable for this Organization. */
    private function organizationDomains(Organization $organization)
    {
        return Category::where('organization_id', $organization->id)
            ->orderBy('name_b2c')
            ->get();
    }

    /**
     * Keep only domain ids that really belong to this Organization, capped at
     * MAX_DOMAINS. Tenant scoping is enforced here, server-side: a forged
     * category_ids payload pointing at another Organization is silently dropped
     * rather than trusted from the form.
     */
    private function resolveDomainIds(Organization $organization, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Category::where('organization_id', $organization->id)
            ->whereIn('id', $ids)
            ->limit(Loop::MAX_DOMAINS)
            ->pluck('id')
            ->all();
    }

    /**
     * URL of the Loop catalog, preserving the organization-prefixed route group
     * when the current request is inside it.
     */
    private function loopsIndexRoute(array $query = []): string
    {
        $organization = request()->route('organization');

        if ($organization && request()->routeIs('organization.*') && Route::has('organization.loops.index')) {
            return route('organization.loops.index', array_merge(['organization' => $organization], $query));
        }

        return route('loops.index', $query);
    }

    public function show(Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): View|RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();

        // TASK-1679 — INSPECTION, pas appartenance : le SuperAdmin plateforme
        // doit pouvoir VOIR une Boucle qu'il vient de creer dans un tenant
        // etranger (le bouton « Voir la Boucle » de l'admin rendait 404).
        // Doctrine T1658 : cette garde-ci ne s'emploie que sur des surfaces de
        // LECTURE — toutes les ecritures de ce controleur (storeMessage,
        // join-requests, invitations…) gardent assertUserBelongsToOrganization.
        $this->assertUserCanInspectOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = auth()->user();

        $isMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        // TASK-1880 (demande Cyril, 22/11) — un membre qui a rejoint la Boucle
        // sans faire sa presentation (cas present en PROD) la fait d'abord.
        if ($isMember && EnsureProfileComplete::estIncomplet($user)) {
            return EnsureProfileComplete::redirection(request());
        }

        // La Boucle primaire ouvre son workspace aux membres de SON
        // Organization sans membership. Le SuperAdmin hors tenant n'en herite
        // pas : inspecter n'est pas participer (T1658) — il voit la page de
        // presentation, comme tout non-membre.
        $isPrimaryLoop = $organization->primary_loop_id === $loop->id
            && $user->organization_id === $organization->id;

        if (! $isMember && ! $isPrimaryLoop) {
            // TASK-1075: "privée" no longer means hidden from non-members —
            // it means the workspace content is locked. Every non-member
            // sees the presentation card instead of a hard 404, except for
            // archived Loops which are never independently discoverable.
            if (! $loop->isActive()) {
                abort(404);
            }

            return $this->showPresentation($loop, $user);
        }

        $loop->load(['members.user']);

        $eligibleReferrals = $this->loopService->getEligibleReferrals($user, $loop);

        // TASK-1929 correctif 4 — meme regle que `analyzeHelpIntention()`.
        $clarificationEnabled = AiConfig::get('clarification_enabled', false)
            && AiFeatureGate::allows($loop->organization_id, AiFeature::CLARIFY);

        // TASK-1211 : la clarification deposee par « Qui peut m'aider ? » est
        // lue ICI, une seule fois, par l'ecran qui l'affiche — jamais via un
        // flash de session, que le poll de ChatLoop consommerait avant lui.
        $helpRequest = $this->helpRequestHandoff->pull($user, $loop);

        $canManageJoinRequests = $user->can('manageJoinRequests', $loop);
        $pendingJoinRequests = $canManageJoinRequests
            ? LoopJoinRequest::where('loop_id', $loop->id)
                ->where('status', LoopJoinRequest::STATUS_PENDING)
                ->with('user')
                ->oldest()
                ->get()
            : collect();

        $loopInvitations = $canManageJoinRequests ? $this->loopInvitationsFor($loop) : collect();

        // TASK-1916 C4 — le proprietaire (ou un administrateur) voit, dans sa
        // Boucle, les demandes d'aide qui attendent sa validation pour y etre
        // envoyees. Ceux qui envoient sans attendre sont ceux qui decident.
        $relaisService = app(HelpRequestRelayService::class);
        $relaisEnAttente = $relaisService->envoieDirectement($user, $loop)
            ? $relaisService->enAttente((string) $loop->organization_id, $loop)
            : collect();

        // Governance controls follow the resolved permissions, never a role
        // label read in Blade (TASK-1079 CP5ter).
        $resolver = app(LoopPermissionResolver::class);
        $governance = [
            'owners' => $resolver->can($user, $loop, 'loops.manage_owners'),
            'facilitators' => $resolver->can($user, $loop, 'loops.manage_facilitators'),
            'remove' => $resolver->can($user, $loop, 'loop_members.remove'),
        ];

        return view('loops.show', compact(
            'loop', 'eligibleReferrals', 'isMember', 'clarificationEnabled',
            'canManageJoinRequests', 'pendingJoinRequests', 'loopInvitations', 'governance', 'relaisEnAttente',
        ) + [
            'helpRequestAnalysis' => $helpRequest['analysis'] ?? null,
            'helpRequestIntention' => $helpRequest['intention'] ?? null,
            // TASK-1210 : les Boucles ou l'utilisateur peut publier une demande.
            // Meme perimetre que la source `user.loops` du Context Builder —
            // membre actif, Boucle active, Organization courante — pour que le
            // selecteur n'offre jamais plus que ce que l'IA a pu voir.
            'publishableLoops' => $isMember
                ? Loop::query()
                    ->where('organization_id', $loop->organization_id)
                    ->where('status', 'active')
                    ->whereHas('members', fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'workspaceCards' => $this->workspaceCardsFor($loop, $user),
            // Les outils **mis en avant** et les autres (TASK-1124). La barre
            // montrait `take(3)` : la 4e Card active etait introuvable. Les
            // deux collections sortent du meme ensemble visible, donc rien ne
            // peut apparaitre ici qui ne soit pas dans `workspaceCards`.
            'primaryCards' => $this->workspaceCardsFor($loop, $user, 'primary'),
            'secondaryCards' => $this->workspaceCardsFor($loop, $user, 'secondary'),
            // La barre : ce qui tient devant, et ce qui deborde. **Aucune
            // regle metier ici** — `primary_rank` n'est ni lu autrement ni
            // ecrit. On decoupe simplement la meme liste (mis en avant
            // d'abord, puis les autres actifs) a la limite d'affichage.
            ...$this->toolbarSplit($loop, $user),
            // Le cadre permanent et les actions IA de ChatLoop : declares dans
            // le meme registre, mais rendus ailleurs qu'en grille (TASK-1090).
            'frameCards' => $this->placedCardsFor($loop, $user, 'frame'),
            'chatActionCards' => $this->placedCardsFor($loop, $user, 'chat'),
            // Le cycle de vie : qui peut archiver, et ce que l'archivage
            // toucherait. Calcule ici pour que la modale annonce des chiffres
            // reels plutot qu'une formule vague.
            'canArchiveLoop' => app(LoopLifecycleService::class)->canArchive($user, $loop),
            // « Personnaliser ma Boucle » : la capacite **reelle**, celle que
            // le service appliquera — proprietaire autorise par son
            // Organization, ou administrateur — et jamais sur une archivee.
            'canCustomiseTools' => ! $loop->isArchived()
                && app(LoopPresetConfigurator::class)->canConfigure($user, $loop),
            'archiveImpact' => app(LoopLifecycleService::class)->impactOf($loop),
            // La vue rend chaque Card depuis le registre : plus aucune condition
            // sur une cle de Card dans le Blade.
            'cardRegistry' => app(LoopCardRegistry::class),
        ]);
    }

    /**
     * Ce que la barre d'outils montre, et ce qu'elle renvoie au debordement.
     *
     * **Cinq outils accessibles directement** (TASK-1128) : les mis en avant
     * d'abord, puis les autres outils actifs, dans l'ordre. Au-dela, le reste
     * passe au debordement — le meme deplie qu'avant, qui n'apparait plus du
     * tout quand tout tient.
     *
     * **Rien de metier ne se decide ici, et c'est le point important.** Cinq
     * outils *visibles* n'est pas cinq outils *mis en avant* : la regle de
     * TASK-1124 reste a trois, `primary_rank` n'est ni lu autrement ni ecrit,
     * et aucune migration n'accompagne ce changement. La limite est un choix
     * d'affichage, rien d'autre.
     *
     * @return array{toolbarCards: \Illuminate\Support\Collection<int, array<string, mixed>>, toolbarOverflow: \Illuminate\Support\Collection<int, array<string, mixed>>}
     */
    private function toolbarSplit(Loop $loop, User $user): array
    {
        $ordonnes = $this->workspaceCardsFor($loop, $user, 'primary')
            ->concat($this->workspaceCardsFor($loop, $user, 'secondary'))
            ->values();

        return [
            'toolbarCards' => $ordonnes->take(self::TOOLBAR_VISIBLE)->values(),
            'toolbarOverflow' => $ordonnes->slice(self::TOOLBAR_VISIBLE)->values(),
        ];
    }

    /**
     * The cards a given user actually sees in a given Loop's workspace.
     *
     * The three filters — composition, renderer, read permission — now live in
     * LoopCardRegistry, with the catalogue that declares them. This method keeps
     * only what is genuinely about *this screen*: who is entitled to see a
     * workspace at all.
     *
     * Read-only: nothing here writes to loop_cards.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function workspaceCardsFor(Loop $loop, User $user, string $subset = 'all'): \Illuminate\Support\Collection
    {
        // A non-member never reaches the workspace cards; a super-admin does,
        // matching the previous behaviour of this screen.
        $isActiveMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $isActiveMember && ! $user->is_admin) {
            return collect();
        }

        $registry = app(LoopCardRegistry::class);

        return match ($subset) {
            'primary' => $registry->primaryWorkspaceCardsFor($loop, $user),
            'secondary' => $registry->secondaryWorkspaceCardsFor($loop, $user),
            default => $registry->workspaceCardsFor($loop, $user),
        };
    }

    /**
     * Les Cards rendues hors de la grille : cadre permanent, actions ChatLoop.
     *
     * Meme porte d'entree que la grille — un non-membre n'y accede pas — pour
     * qu'on ne puisse pas contourner la regle en passant par le cadre.
     *
     * @param  'frame'|'chat'  $placement
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function placedCardsFor(Loop $loop, User $user, string $placement): \Illuminate\Support\Collection
    {
        $isActiveMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $isActiveMember && ! $user->is_admin) {
            return collect();
        }

        $registry = app(LoopCardRegistry::class);

        return $placement === 'frame'
            ? $registry->frameCardsFor($loop, $user)
            : $registry->chatActionCardsFor($loop, $user);
    }

    /**
     * Archiver sa propre Boucle, depuis le workspace.
     *
     * Distincte de update() : la garde de LoopPolicy::update refuse une Boucle
     * archivee, ce qui rendrait la reactivation inaccessible a la seule
     * personne censee pouvoir la demander. L'autorisation vient du resolveur,
     * via `loops.archive`.
     */
    public function archive(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);
        abort_if($loop->organization_id !== $organization->id, 404);

        $result = app(LoopLifecycleService::class)->archive($request->user(), $loop);

        abort_if($result === LoopLifecycleService::RESULT_DENIED, 403);

        return redirect()
            ->route('organization.loops.show', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with(
                $result === LoopLifecycleService::RESULT_OK ? 'success' : 'error',
                $result === LoopLifecycleService::RESULT_OK
                    ? __('loops.archive_done')
                    : __('loops.archive_already'),
            );
    }

    public function reactivate(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);
        abort_if($loop->organization_id !== $organization->id, 404);

        $result = app(LoopLifecycleService::class)->reactivate($request->user(), $loop);

        abort_if($result === LoopLifecycleService::RESULT_DENIED, 403);

        return redirect()
            ->route('organization.loops.show', ['organization' => $organization->slug, 'loop' => $loop->id])
            ->with(
                $result === LoopLifecycleService::RESULT_OK ? 'success' : 'error',
                $result === LoopLifecycleService::RESULT_OK
                    ? __('loops.reactivate_done')
                    : __('loops.reactivate_already'),
            );
    }

    private function showPresentation(Loop $loop, $user): View
    {
        $loop->loadCount('activeMembers');
        $loop->load(['owner.user', 'owners.user', 'categories']);

        $pendingRequest = LoopJoinRequest::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', LoopJoinRequest::STATUS_PENDING)
            ->first();

        // Resolved here rather than in the view, so a private or unpublished
        // Manifesto never reaches the response at all — not as markup, not in a
        // meta tag, not anywhere in the DOM. hasPublicManifesto() requires both
        // a non-private Loop and an explicitly published article; the Manifesto
        // is never a fallback for a missing description.
        $publicManifesto = $loop->hasPublicManifesto() ? $loop->manifesto : null;

        return view('loops.presentation', [
            'loop' => $loop,
            'pendingRequest' => $pendingRequest,
            'publicManifesto' => $publicManifesto,
        ]);
    }

    public function join(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $alreadyActive = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if ($alreadyActive) {
            return redirect($this->loopRoute('loops.show', $loop))
                ->with('info', __('loops.already_member'));
        }

        // access_mode=open required — defense in depth, the button is only
        // ever shown for open Loops, but a direct POST must be refused too.
        $this->authorize('join', $loop);

        $this->loopService->joinOpenLoop($loop, $user);

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', __('loops.joined'));
    }

    public function storeJoinRequest(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('requestToJoin', $loop);

        $data = $request->validate([
            'message' => 'nullable|string|max:500',
        ]);

        try {
            $this->loopService->requestToJoin($loop, $request->user(), $data['message'] ?? null);
        } catch (\RuntimeException $e) {
            return redirect($this->loopRoute('loops.show', $loop))->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', __('loops.join_request_sent'));
    }

    public function cancelJoinRequest(Request $request, LoopJoinRequest $joinRequest): RedirectResponse
    {
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($joinRequest->organization_id !== $organization->id) {
            abort(404);
        }

        if ($joinRequest->user_id !== $request->user()->id) {
            abort(404);
        }

        $loop = $joinRequest->loop;

        try {
            $this->loopService->cancelJoinRequest($joinRequest);
        } catch (\RuntimeException $e) {
            return redirect($this->loopRoute('loops.show', $loop))->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('info', __('loops.join_request_cancelled'));
    }

    public function acceptJoinRequest(Request $request, LoopJoinRequest|Organization|string $joinRequestOrOrganization, ?LoopJoinRequest $joinRequest = null): RedirectResponse
    {
        $joinRequest = $this->resolveRouteJoinRequest($joinRequestOrOrganization, $joinRequest);
        $organization = $this->resolveOrganization();

        // TASK-1680 — le SuperAdmin administre les adhesions d'un tenant qui
        // n'est pas le sien. L'autorite reelle reste le authorize() ci-dessous
        // (resolveur canonique : etranger ordinaire refuse, membre sans
        // permission refuse, archive refusee). Le membership cree est celui du
        // DEMANDEUR, jamais de l'acteur.
        $this->assertUserCanAdministerOrganization($organization);

        if ($joinRequest->organization_id !== $organization->id) {
            abort(404);
        }

        $loop = $joinRequest->loop;

        $this->authorize('manageJoinRequests', $loop);

        try {
            $this->loopService->acceptJoinRequest($joinRequest, $request->user());
        } catch (\RuntimeException $e) {
            return redirect($this->loopRoute('loops.show', $loop))->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', __('loops.join_request_accepted'));
    }

    public function rejectJoinRequest(Request $request, LoopJoinRequest|Organization|string $joinRequestOrOrganization, ?LoopJoinRequest $joinRequest = null): RedirectResponse
    {
        $joinRequest = $this->resolveRouteJoinRequest($joinRequestOrOrganization, $joinRequest);
        $organization = $this->resolveOrganization();

        // TASK-1680 — meme ouverture que acceptJoinRequest(), meme autorite
        // reelle en aval (authorize -> resolveur canonique).
        $this->assertUserCanAdministerOrganization($organization);

        if ($joinRequest->organization_id !== $organization->id) {
            abort(404);
        }

        $loop = $joinRequest->loop;

        $this->authorize('manageJoinRequests', $loop);

        try {
            $this->loopService->rejectJoinRequest($joinRequest, $request->user());
        } catch (\RuntimeException $e) {
            return redirect($this->loopRoute('loops.show', $loop))->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('info', __('loops.join_request_rejected'));
    }

    public function leave(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $member = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $member) {
            return redirect($this->loopRoute('loops.show', $loop))
                ->with('info', __('loops.not_member'));
        }

        // Through the governance service, never a direct mutation: a controller
        // writing the row itself would sidestep the last-owner invariant. An
        // owner may now leave as long as another active one remains.
        $result = app(LoopGovernanceService::class)->leave($loop, $user->id);

        if ($result === LoopGovernanceService::RESULT_LAST_OWNER) {
            return redirect($this->loopRoute('loops.show', $loop))
                ->with('error', __('loops.last_owner_cannot_leave'));
        }

        $orgSlug = request()->route('organization');
        $indexRoute = $orgSlug && Route::has('organization.loops.index')
            ? route('organization.loops.index', ['organization' => $orgSlug])
            : route('loops.index');

        return redirect($indexRoute)
            ->with('success', __('loops.left'));
    }

    public function analyzeHelpIntention(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $isMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $isMember) {
            abort(404);
        }

        $data = $request->validate([
            'intention' => 'required|string|min:3|max:2000',
        ]);

        // TASK-1929 correctif 4 — sous l'interrupteur global (arret d'urgence),
        // celui de l'Organization : coupee ici, meme degradation.
        $clarificationEnabled = AiConfig::get('clarification_enabled', false)
            && AiFeatureGate::allows($organization, AiFeature::CLARIFY);

        // TASK-1322 (Core-2) : l'absence d'IA ne bloque jamais le parcours.
        // Avant, ce gate redirigeait avec une erreur — une impasse. Desormais
        // il degrade : les mots du membre (jamais un contenu invente) partent
        // en brouillon vers le formulaire canonique, exactement le meme trajet
        // que « Continuer ma demande » (prepareHelpRequest). Aucun appel
        // provider, aucune publication : la creation reste un acte humain
        // explicite (RequestController::store()).
        if (! $clarificationEnabled) {
            $this->helpRequestHandoff->storeDraft($user, $organization, [
                'title' => '',
                'description' => $data['intention'],
                'relay_loop_id' => $loop->id,
                'category_id' => null,
                // TASK-1553 — aucun modele n'est intervenu sur ce chemin :
                // `ai_wording` reste `null`, et la carte ne montrera donc que
                // le fait. Fabriquer une formulation ici ferait passer une
                // degradation pour une suggestion.
                'provenance' => [
                    'origin' => 'loop_clarification_unavailable',
                    'verified' => [['type' => 'active_membership', 'loop_id' => (string) $loop->id]],
                    'ai_wording' => null,
                ],
            ]);

            return redirect()->route('organization.requests.create', [
                'organization' => $organization->slug,
            ])->with('info', __('loops.help_request_ai_unavailable'));
        }

        // TASK-1210 : la clarification se fait DANS un contexte — cet
        // utilisateur, cette Organization, ses Boucles — sans quoi l'IA ne peut
        // suggerer aucun cercle. Le service retombe seul sur la clarification
        // deterministe si l'IA est indisponible.
        //
        // TASK-1322 : une seule indisponibilite pre-appel echappait encore au
        // repli du service — aucun AdminAiPrompt actif (DomainException de
        // clarifyInstructions()), un 500 pour le membre. Ici elle degrade
        // comme les autres. Les surfaces qui veulent ce refus EXPLICITE le
        // gardent : formulate() repond 503, le Shell repond « indisponible » —
        // toutes deux catchent deja cette exception elles-memes.
        try {
            $result = $this->aiProvider instanceof ClarifyUserHelpRequestService
                ? $this->aiProvider->clarifyForLoop($loop, $user, $data['intention'])
                : $this->aiProvider->analyze($data['intention']);
        } catch (DomainException) {
            $result = $this->aiProvider->analyze($data['intention']);
        }

        if ($result->isBlocked()) {
            return redirect($this->loopRoute('loops.show', $loop))
                ->with('help_request_error', $result->fallback['reason'] ?? 'Cette demande ne peut pas être publiée.');
        }

        // La suggestion est validee ICI, quel que soit le chemin qui l'a
        // produite. Le chemin SDK valide deja contre la liste offerte au
        // modele ; le repli deterministe (FakeAIProvider) renvoie lui des
        // identifiants de scenario qui ne designent aucune Boucle reelle.
        // Sans ce filtre, l'ecran collait la justification d'une Boucle
        // imaginaire sur une preselection choisie par defaut du navigateur.
        $analysis = $result->toArray();
        $analysis['suggested_loop'] = $this->validatedSuggestedLoopFor(
            $analysis['suggested_loop'] ?? null,
            $organization,
            $user,
        );

        // Hors session : entre ce POST et l'ecran redirige, ChatLoop poll et
        // un flash n'y survivrait pas (voir HelpRequestHandoff).
        $this->helpRequestHandoff->store($user, $loop, $analysis, $data['intention']);

        return redirect($this->loopRoute('loops.show', $loop));
    }

    /**
     * TASK-1213 (RAG V1) : reponse documentaire sourcee, read-only, JSON.
     * L'appartenance active a la Boucle et l'Organization sont verifiees ici et
     * a nouveau dans le service ; les sources viennent du Context Builder.
     */
    public function knowledge(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): JsonResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $isMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $isMember) {
            abort(404);
        }

        if (! config('ai.chatloop.enabled', true)) {
            abort(404);
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            // TASK-1568 / V0-G — ce point d'entree est l'endpoint JSON, pas le
            // composeur : il porte son PROPRE nom. V0-A le tracait
            // `loop_chat.dossiers` parce que le moteur derivait le chemin du
            // mode — la regression que cette TASK corrige (C15).
            $answer = app(LoopKnowledgeAnswerService::class)->answer($loop, $user, $data['question'], executionPath: AiExecutionPath::LOOP_CONTROLLER_KNOWLEDGE_JSON);
        } catch (AiRefusedException $exception) {
            // TASK-1229 : refus AVANT appel, avec son code stable (credit
            // utilisateur epuise / budget Organization atteint / IA non
            // configuree) — l'ecran choisit le bon message et, pour le credit,
            // le bouton « Voir les offres ».
            return response()->json([
                'error' => $exception->getMessage(),
                'code' => $exception->refusalCode,
                'offers_url' => $exception->offersUrl($organization),
            ], 422);
        } catch (\RuntimeException $exception) {
            return response()->json(['error' => $exception->getMessage()], 422);
        }

        return response()->json($answer->toArray());
    }

    public function prepareHelpRequest(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $isMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();

        if (! $isMember) {
            abort(404);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'need' => ['required', 'string', 'max:2000'],
            'relay_loop_id' => ['bail', 'nullable', 'uuid'],
            'suggested_category_id' => ['bail', 'nullable', 'uuid'],
        ]);

        $relayLoopId = $data['relay_loop_id'] ?? null;
        $cible = $relayLoopId !== null
            ? $this->publishableLoopOrNull($relayLoopId, $organization, $user)
            : null;

        if ($relayLoopId !== null && $cible === null) {
            return back()
                ->withInput()
                ->with('help_request_error', __('loops.help_request_loop_invalid'));
        }

        // La categorie suggeree par l'IA voyage avec le reste, mais seulement
        // si elle appartient a cette Organization : sinon elle est simplement
        // absente et l'humain choisit dans le formulaire.
        $suggestedCategoryId = $data['suggested_category_id'] ?? null;
        $categorie = $suggestedCategoryId !== null
            ? Category::query()
                ->whereKey($suggestedCategoryId)
                ->where('organization_id', $organization->id)
                ->first(['id'])
            : null;

        // Ce clic ne publie plus rien : il transfere seulement la proposition
        // vers le vrai formulaire metier. `relay_loop_id` et `category_id`
        // restent transitoires et seront revalides une seconde fois au submit
        // qui cree la ServiceRequest. Le brouillon voyage hors session, comme
        // l'analyse : ce clic quitte une page qui poll (voir HelpRequestHandoff).
        $this->helpRequestHandoff->storeDraft($user, $organization, [
            'title' => $data['title'],
            'description' => $data['need'],
            'relay_loop_id' => $cible?->id,
            'category_id' => $categorie?->id,
            // TASK-1553 — la modale de clarification affichait DEJA ces deux
            // niveaux (T1321) ; ils voyagent desormais jusqu'au formulaire, au
            // lieu de s'arreter a l'ecran precedent. Le fait est celui que
            // `publishableLoopOrNull()` vient d'etablir ; la formulation du
            // modele n'est pas postee par ce formulaire, donc elle reste
            // `null` — on ne la reconstruit pas.
            'provenance' => [
                'origin' => 'loop_clarification',
                'verified' => $cible === null
                    ? []
                    : [['type' => 'active_membership', 'loop_id' => (string) $cible->id]],
                'ai_wording' => null,
            ],
        ]);

        return redirect()->route('organization.requests.create', [
            'organization' => $organization->slug,
        ]);
    }

    /**
     * Change a member's role from the workspace.
     *
     * Gated by the resolved permission, not by the actor's role label, and the
     * transition itself goes through the governance service — so the last-owner
     * invariant applies here exactly as in the admin screens.
     */
    public function updateMemberRole(Request $request, LoopMember $member): RedirectResponse
    {
        // The Loop comes from the membership's own relation, not from a route
        // segment — see the routing comment.
        $loop = $member->loop;
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        abort_if($loop === null || $loop->organization_id !== $organization->id, 404);

        $targetRole = (string) $request->input('role');
        $resolver = app(LoopPermissionResolver::class);

        // Touching an owner — in either direction — requires the owner
        // permission; facilitator transitions require the facilitator one.
        $needsOwnerRight = $targetRole === 'owner'
            || app(LoopRoleRegistry::class)->canonical($member->role) === 'owner';

        $permission = $needsOwnerRight ? 'loops.manage_owners' : 'loops.manage_facilitators';

        abort_unless($resolver->can($request->user(), $loop, $permission), 403);

        $result = app(LoopGovernanceService::class)->changeRole($member, $targetRole);

        return redirect($this->loopRoute('loops.show', $loop))->with(
            $result === LoopGovernanceService::RESULT_OK ? 'success' : 'error',
            match ($result) {
                LoopGovernanceService::RESULT_OK => __('loops.governance_changed'),
                LoopGovernanceService::RESULT_LAST_OWNER => __('loops.governance_refused_last_owner'),
                default => __('loops.governance_refused'),
            },
        );
    }

    public function addMember(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $user = $request->user();

        $currentMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $currentMember || ! in_array($currentMember->role, ['owner', 'moderator'])) {
            abort(404);
        }

        $data = $request->validate([
            'referral_id' => 'required|string|exists:referrals,id',
        ]);

        $referral = Referral::findOrFail($data['referral_id']);

        try {
            $this->loopService->addReferralToLoop($loop, $user, $referral);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', 'Membre ajouté à la boucle.');
    }

    public function storeMessage(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $data = $request->validate([
            'body' => 'required|string|max:5000',
        ]);

        try {
            $this->loopMessageService->sendUserMessage(
                $loop,
                $request->user(),
                $data['body'],
            );
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', 'Message envoyé.');
    }

    public function askAi(Request $request, Loop|Organization|string $loopOrOrganization, ?Loop $loop = null): RedirectResponse
    {
        $loop = $this->resolveRouteLoop($loopOrOrganization, $loop);
        $organization = $this->resolveOrganization();
        $this->assertUserBelongsToOrganization($organization);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        $data = $request->validate([
            'action' => 'required|string|in:answer,ask',
            'question' => 'required_if:action,ask|string|max:500',
        ]);

        if (! config('ai.chatloop.enabled', true)) {
            abort(404);
        }

        try {
            if ($data['action'] === 'ask') {
                $this->chatLoopAiService->ask($loop, $request->user(), trim((string) ($data['question'] ?? '')));
            } else {
                $this->chatLoopAiService->answer($loop, $request->user());
            }
        } catch (AiRefusedException $e) {
            // TASK-1231 (lot 0) : le refus de la garde porte son code et, si le
            // credit personnel est epuise ET que la plateforme le propose, la
            // porte de sortie « Voir les offres » — la meme que les trois
            // surfaces de la 1229. Rien de neuf : offersUrl() decide.
            $redirect = redirect($this->loopRoute('loops.show', $loop))
                ->with('error', $e->getMessage())
                ->with('ai_refusal_code', $e->refusalCode);

            if (($offersUrl = $e->offersUrl($organization)) !== null) {
                $redirect->with('ai_offers_url', $offersUrl);
            }

            return $redirect;
        } catch (\RuntimeException $e) {
            return redirect($this->loopRoute('loops.show', $loop))
                ->with('error', $e->getMessage());
        }

        return redirect($this->loopRoute('loops.show', $loop))
            ->with('success', $data['action'] === 'ask' ? __('loops.ai_question_requested') : __('loops.ai_answer_requested'));
    }
}
