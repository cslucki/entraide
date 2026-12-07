<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\LoopJoinRequest;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\LoopRoadmapItem;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dossiers\DossierTreePurger;
use App\Services\LoopGovernanceService;
use App\Services\LoopManifestoService;
use App\Services\Loops\AcceptationGroupeeDesDemandes;
use App\Services\Loops\LoopCardCompositionService;
use App\Services\Loops\LoopLifecycleService;
use App\Services\Loops\LoopPluginActivation;
use App\Services\Loops\LoopPresetConfigurator;
use App\Services\Loops\PresetException;
use App\Services\LoopService;
use App\Support\Admin\FiltreParPersonne;
use App\Support\Images\ImageVariantService;
use App\Support\Loops\CouvertureDeBoucle;
use App\Support\Loops\DemandesDAdhesionEnAttente;
use App\Support\Loops\LoopCardRegistry;
use App\Support\Loops\LoopPermissionResolver;
use App\Support\Loops\LoopRoleRegistry;
use App\Support\Loops\LoopTypeRegistry;
use App\Support\Tenancy\DefaultOrganizationResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminLoopController extends Controller
{
    // TASK-1725 — l'image de couverture, TROISIEME consommateur du meme trait
    // apres `LoopController` et `OrgAdminController`. C'est ici que
    // l'extraction paie : la regle de nommage du fichier, la suppression de
    // l'ancienne image et la garde `loop-covers/` ne sont ecrites qu'une fois
    // pour trois ecrans.
    use CouvertureDeBoucle;

    public function __construct(
        private readonly LoopService $loopService,
    ) {}

    public function index(Request $request): View
    {
        $organizations = $this->adminOrganizations();
        $selectedOrganizationId = $this->selectedAdminOrganizationId($request);

        // Le parametre arrive de l'URL — forme puis existence, comme scope()
        // sur l'ecran des types. `organizations.id` est une colonne `uuid` :
        // PostgreSQL refuse la comparaison avec une chaine forgee et leve
        // `22P02`, une 500 la ou il faut une 404. SQLite compare comme du
        // texte : le defaut ne se voyait qu'en production.
        $selectedOrganization = null;

        if ($selectedOrganizationId !== 'all') {
            abort_unless(Str::isUuid($selectedOrganizationId), 404);

            $selectedOrganization = $organizations->firstWhere('id', $selectedOrganizationId);

            abort_unless($selectedOrganization !== null, 404);
        }

        $registry = app(LoopTypeRegistry::class);

        // Le filtre ne propose que ce que la portee affichee connait : chez
        // une Organization, les types communs et les siens — jamais le type
        // prive d'une voisine ; sur « Toutes les organisations », le
        // catalogue entier, types crees compris.
        $typeOptions = [];

        foreach (array_keys($selectedOrganization ? $registry->all($selectedOrganization) : $registry->fullCatalogue()) as $key) {
            $typeOptions[$key] = $registry->label($key, $selectedOrganization);
        }

        // Un type que la portee affichee ne propose pas — forge, ou alias
        // legacy — n'est pas un filtre : le selecteur afficherait « Tous les
        // types » au-dessus d'une liste qui ne le serait pas.
        $selectedType = (string) $request->input('type', '');

        if (! array_key_exists($selectedType, $typeOptions)) {
            $selectedType = '';
        }

        // Everything the list shows is counted in the query rather than walked
        // per row: members, invitations (total and pending) and cards. `cards`
        // is eager-loaded once for the badges — 25 rows, no N+1.
        // TASK-1761 point 5 — les PROPRIETAIRES, pas le createur. `owner()` est
        // marque @deprecated dans le modele : « a Loop can have several owners
        // and there is no business notion of a primary owner ». On charge donc
        // la relation plurielle, et la vue les affiche tous.
        //
        // `banned_at` et `is_admin` voyagent avec : ce sont les deux refus de
        // `loginAsUser()`. Les lire ici evite d'offrir un bouton qui echouera.
        $query = Loop::with([
            'creator:id,name,first_name,email',
            'organization:id,name,slug',
            'cards',
            'owners.user:id,name,first_name,email,is_admin,banned_at',
        ])
            ->withCount([
                'activeMembers',
                'invitations',
                'invitations as pending_invitations_count' => fn ($q) => $q->where('status', LoopInvitation::STATUS_PENDING),
                'cards as enabled_cards_count' => fn ($q) => $q->where('enabled', true),
            ])
            ->latest();

        if ($selectedOrganization !== null) {
            $query->where('organization_id', $selectedOrganization->id);
        }

        if ($selectedType !== '') {
            // Les memes valeurs stockees que countLoopsOfType() : le lien venu
            // de /admin/loop-types doit rendre exactement le compte annonce.
            $query->whereIn('type', $registry->storedTypeValues($selectedType));
        }

        // TASK-1936 etape 3 — les Boucles qu'une personne a CREEES (`user_id`) ou dont elle est
        // MEMBRE (`membre_id`, toute adhesion : meme perimetre que le compte de la Fiche membre).
        $createur = FiltreParPersonne::appliquer($query, $request, 'user_id', 'created_by');
        $membre = FiltreParPersonne::appliquer($query, $request, 'membre_id',
            fn ($q, string $userId) => $q->whereHas('members', fn ($m) => $m->where('user_id', $userId)));

        $loops = $query->paginate(25)->withQueryString();

        $loops->load(['messages' => fn ($q) => $q->latest()->limit(1)]);

        return view('admin.loops.index', [
            'loops' => $loops,
            // TASK-1761 point 3 — la MEME carte que sur le tableau de bord,
            // bornee a l'Organization choisie dans le filtre : sous une page
            // deja filtree, des demandes d'ailleurs seraient un contresens.
            'demandesDAdhesion' => DemandesDAdhesionEnAttente::lister($selectedOrganization?->id),
            // TASK-1761 point 4 — une seule requete groupee pour toute la
            // page, et non un compte par ligne.
            'demandesParBoucle' => DemandesDAdhesionEnAttente::compterParBoucle($selectedOrganization?->id),
            'organizations' => $organizations,
            'selectedOrganizationId' => $selectedOrganizationId,
            'selectedOrganization' => $selectedOrganization,
            'selectedType' => $selectedType,
            'typeOptions' => $typeOptions,
            // Deux chiffres, pas un dashboard. Le premier ne bouge jamais :
            // c'est la reference du parc entier, quels que soient les filtres.
            // Le second suit l'Organization **choisie dans le filtre** — pas le
            // contexte de requete — et le filtre Type ne le change pas non
            // plus : c'est le total de l'Organization, pas celui de la page.
            'totalLoops' => Loop::query()->count(),
            'organizationLoops' => $selectedOrganization
                ? Loop::query()->where('organization_id', $selectedOrganization->id)->count()
                : null,
            // Only what may be chosen. A Loop still on a withdrawn type keeps
            // it in its own selector — see selectableFor() in the view.
            'loopTypes' => $registry->available(),
            'filtrePersonne' => $createur
                ? ['personne' => $createur, 'role' => __('admin.filtered_role_creator')]
                : ($membre ? ['personne' => $membre, 'role' => __('admin.filtered_role_member')] : null),
        ]);
    }

    /**
     * Change a Loop's type and apply the new preset.
     *
     * Additive only: missing cards are added, nothing is ever removed and no
     * content is touched. The admin is told exactly what was added.
     */
    public function updateType(Request $request, Loop $loop): RedirectResponse
    {
        $registry = app(LoopTypeRegistry::class);

        $type = (string) $request->input('type');

        if (! $registry->exists($type)) {
            return back()->with('error', __('loops.type_invalid'));
        }

        // La regle est **lue au registre** et non redite ici : c'est la
        // duplication qui avait laisse les deux autres chemins sans garde.
        if (! $registry->isAssignableTo($type, $loop->type)) {
            return back()->with('error', __('loops.type_unavailable'));
        }

        $loop->update(['type' => $type]);
        $added = $registry->applyPreset($loop->fresh());

        return back()->with('success', $added === []
            ? __('loops.type_changed_no_card')
            : __('loops.type_changed', [
                'cards' => collect($added)->map(fn ($k) => $registry->cardLabel($k))->implode(', '),
            ]));
    }

    /**
     * Turn one card on or off for one Loop.
     *
     * The permission is `loops.manage_cards`, declared since TASK-1079 and
     * until now without a single consumer. Every write goes through
     * LoopCardCompositionService: nothing here touches LoopCard directly.
     */
    public function updateCards(Request $request, Loop $loop): RedirectResponse
    {
        // Tenant-scoped even for a super-admin: the write always resolves
        // through the Loop's own Organization.
        $this->assertOrgAccess($loop);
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
     * Le configurateur d'une Boucle : preset, emplacements, catalogue.
     *
     * Etend l'ecran de composition livre par TASK-1083 plutot que d'en ouvrir un
     * second : meme service d'ecriture, meme registre, meme comptage.
     */
    public function configure(Request $request, Loop $loop): View
    {
        $this->assertOrgAccess($loop);

        $configurator = app(LoopPresetConfigurator::class);

        abort_unless($configurator->canConfigure($request->user(), $loop), 403);

        // TASK-1616 — les PLUGINS, a cote des Cards et jamais confondus avec
        // elles. `describeFor()` rend un tableau VIDE si l'Organization de la
        // Boucle n'a pas la disponibilite : le plugin est alors absent de
        // l'ecran, il n'y figure pas eteint.
        $activation = app(LoopPluginActivation::class);

        return view('admin.loops.configure', [
            'loop' => $loop,
            'composition' => $configurator->describe($loop),
            'plugins' => $activation->describeFor($loop),
            // Blade RESERVE `$loop` : la premiere `@foreach` de la vue y ecrit
            // `$__env->getLastLoop()`, donc `null` hors boucle. La Boucle est
            // donc aussi servie sous un nom que Blade ne touche pas — sinon le
            // partial recevrait `null` (lecon TASK-1585).
            'pluginLoop' => $loop,
            'pluginActivation' => $activation,
            'pluginAdminScope' => true,
            // Dans la portee de la Boucle : elle seule dit quels types existent
            // ici, et sous quel mot.
            'types' => app(LoopTypeRegistry::class)->selectableFor($loop->type, $loop->organization),
            'organization' => $loop->organization,
            'backUrl' => route('admin.loops.edit', $loop),
        ]);
    }

    /**
     * Activer, desactiver ou remplacer une Card ; restaurer le preset.
     *
     * Une seule route pour quatre gestes : ils partagent leurs verifications, et
     * les separer aurait multiplie les portes d'entree a garder.
     */
    public function composeCards(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        $data = $request->validate([
            'action' => 'required|in:enable,disable,replace,restore,promote,demote',
            'card_key' => 'nullable|string',
            'incoming_key' => 'nullable|string',
        ]);

        $configurator = app(LoopPresetConfigurator::class);
        $user = $request->user();

        try {
            $message = match ($data['action']) {
                'enable' => $this->doEnable($configurator, $user, $loop, $data['card_key'] ?? ''),
                'disable' => $this->doDisable($configurator, $user, $loop, $data['card_key'] ?? ''),
                'replace' => $this->doReplace($configurator, $user, $loop, $data['card_key'] ?? '', $data['incoming_key'] ?? ''),
                // Mettre en avant / retirer des principaux : jamais une
                // activation, jamais une desactivation (TASK-1124).
                'promote' => tap(__('loops.tools_promoted'), fn () => $configurator->promote($user, $loop, $data['card_key'] ?? '')),
                'demote' => tap(__('loops.tools_demoted'), fn () => $configurator->demote($user, $loop, $data['card_key'] ?? '')),
                default => __('loops.preset_restored', [
                    'count' => count($configurator->restorePreset($user, $loop)),
                ]),
            };
        } catch (PresetException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $message);
    }

    /** Appliquer un preset, avec ou sans desactivation des Cards absentes. */
    public function applyPreset(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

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

    private function doEnable(LoopPresetConfigurator $c, $user, Loop $loop, string $key): string
    {
        $c->enable($user, $loop, $key);

        return __('loops.preset_enabled');
    }

    private function doDisable(LoopPresetConfigurator $c, $user, Loop $loop, string $key): string
    {
        $c->disable($user, $loop, $key);

        return __('loops.preset_disabled');
    }

    private function doReplace(LoopPresetConfigurator $c, $user, Loop $loop, string $outgoing, string $incoming): string
    {
        $c->replace($user, $loop, $outgoing, $incoming);

        return __('loops.preset_replaced');
    }

    public function archive(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        $result = app(LoopLifecycleService::class)->archive($request->user(), $loop);

        abort_if($result === LoopLifecycleService::RESULT_DENIED, 403);

        return redirect()->route('admin.loops.edit', $loop)->with(
            $result === LoopLifecycleService::RESULT_OK ? 'success' : 'error',
            $result === LoopLifecycleService::RESULT_OK
                ? __('loops.archive_done')
                : __('loops.archive_already'),
        );
    }

    public function restore(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        $result = app(LoopLifecycleService::class)->reactivate($request->user(), $loop);

        abort_if($result === LoopLifecycleService::RESULT_DENIED, 403);

        return redirect()->route('admin.loops.edit', $loop)->with(
            $result === LoopLifecycleService::RESULT_OK ? 'success' : 'error',
            $result === LoopLifecycleService::RESULT_OK
                ? __('loops.reactivate_done')
                : __('loops.reactivate_already'),
        );
    }

    private function isSuperAdmin(): bool
    {
        return auth()->user()?->is_admin ?? false;
    }

    private function adminOrganizations(): Collection
    {
        return Organization::orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_default']);
    }

    private function selectedAdminOrganizationId(Request $request): string
    {
        if ($request->input('organization_id') === 'all') {
            return 'all';
        }

        if ($request->filled('organization_id')) {
            return (string) $request->input('organization_id');
        }

        if ($this->isSuperAdmin()) {
            return 'all';
        }

        return (string) (auth()->user()?->organization_id
            ?? DefaultOrganizationResolver::resolve()?->getKey()
            ?? 'all');
    }

    public function create(): View
    {
        $user = auth()->user();

        if ($this->isSuperAdmin()) {
            $organizations = Organization::orderBy('name')->get(['id', 'name']);

            // TASK-1681 (BUG 2) : sans `first_name` charge, full_name
            // retombe sur `name` seul — le prenom manquait au selecteur.
            $users = User::assignable()
                ->with('organization:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'first_name', 'email', 'organization_id']);

            return view('admin.loops.create', [
                'users' => $users,
                'organizations' => $organizations,
                'loopTypes' => app(LoopTypeRegistry::class)->available(),
            ]);
        }

        $orgId = $user->organization_id;

        if (! $orgId) {
            abort(404);
        }

        $users = User::assignable()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'name', 'first_name', 'email']);

        return view('admin.loops.create', [
            'users' => $users,
            'loopTypes' => app(LoopTypeRegistry::class)->available(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = auth()->user();

        if ($this->isSuperAdmin()) {
            $data = $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'nullable|string|max:5000',
                'visibility' => 'required|in:public,private',
                // TASK-1679 — responsable optionnel pour le SuperAdmin seul :
                // une Boucle se provisionne avant que son responsable metier
                // n'existe comme compte (cas OFSH). S'il est fourni, les
                // gardes existantes restent entieres.
                'owner_id' => [
                    'nullable',
                    Rule::exists('users', 'id')->whereNull('banned_at'),
                ],
                'organization_id' => 'required|exists:organizations,id',
                'type' => ['nullable', Rule::in(app(LoopTypeRegistry::class)->availableKeys())],
            ]);

            $owner = null;

            if (! empty($data['owner_id'])) {
                $owner = User::assignable()->findOrFail($data['owner_id']);

                if ($owner->organization_id !== $data['organization_id']) {
                    abort(403, __('admin.owner_must_belong_to_org'));
                }
            }

            $loop = $this->loopService->createLoopForOrg(
                $owner,
                $data['organization_id'],
                $data['name'],
                $data['description'] ?? null,
                $data['visibility'],
                null,
                Loop::ACCESS_REQUEST,
                $data['type'] ?? null,
                creator: $user,
            );

            return redirect()->route('admin.loops.edit', $loop)
                ->with('success', 'Boucle créée avec succès.');
        }

        $orgId = $user->organization_id;

        if (! $orgId) {
            abort(404);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'visibility' => 'required|in:public,private',
            'owner_id' => [
                'required',
                Rule::exists('users', 'id')
                    ->where('organization_id', $orgId)
                    ->whereNull('banned_at'),
            ],
            'type' => ['nullable', Rule::in(app(LoopTypeRegistry::class)->availableKeys())],
        ]);

        $owner = User::assignable()->findOrFail($data['owner_id']);

        if ($owner->organization_id !== $orgId) {
            abort(403, __('admin.owner_must_belong_to_org'));
        }

        $loop = $this->loopService->createLoop(
            $owner,
            $data['name'],
            $data['description'] ?? null,
            $data['visibility'],
            null,
            Loop::ACCESS_REQUEST,
            null,
            $data['type'] ?? null,
        );

        return redirect()->route('admin.loops.edit', $loop)
            ->with('success', 'Boucle créée avec succès.');
    }

    /**
     * Read-only overview of a Loop from the admin.
     *
     * Everything that matters about a Loop on one page — identity, type, cards,
     * governance, Manifesto, invitations — so an administrator can see what a
     * Loop *is* without entering its workspace and without the risk of touching
     * anything. Nothing here mutates.
     */
    public function show(Loop $loop): View
    {
        $this->assertOrgAccess($loop);

        $loop->load([
            'organization', 'creator', 'categories',
            'owners.user', 'activeMembers.user', 'cards',
            'manifesto.user',
        ]);
        $loop->loadCount([
            'activeMembers',
            'invitations',
            'invitations as pending_invitations_count' => fn ($q) => $q->where('status', LoopInvitation::STATUS_PENDING),
        ]);

        $registry = app(LoopTypeRegistry::class);

        return view('admin.loops.show', [
            'boucle' => $loop,
            'typeLabel' => $registry->label($loop->type, $loop->organization),
            'presetCards' => $registry->cardsFor($loop->type, $loop->organization),
            // activeCardsFor(), not the raw relation: Loops predating the
            // loop_cards table fall back to their type preset, so reading the
            // relation showed them as having no cards while the workspace
            // rendered four.
            'activeCards' => $registry->activeCardsFor($loop),
            'composition' => app(LoopCardCompositionService::class)->compositionFor($loop),
            'cardCatalogue' => app(LoopCardRegistry::class)->manageableCatalogue(),
            // Whether "Outils" would actually accept this admin — same
            // expression edit() already uses for its own link, kept in step
            // so the two screens never disagree about who may configure.
            'canConfigureCards' => ! $loop->isArchived()
                && app(LoopPresetConfigurator::class)->canConfigure(auth()->user(), $loop),
            // A glance at what each card actually holds, so the overview answers
            // "what is in this Loop" without opening the workspace.
            'cardPreview' => [
                'core.members' => $loop->active_members_count,
                'core.roadmap' => LoopRoadmapItem::where('loop_id', $loop->id)->count(),
                'core.manifesto' => $loop->manifesto?->title,
                'core.ai_summary' => $loop->messages()->count(),
            ],
            'manifestoSources' => app(LoopManifestoService::class)->sourcesFor($loop),
            'invitations' => $loop->invitations()->with('sender')->latest()->limit(10)->get(),
            // TASK-1680 — les demandes d'adhesion PENDING de CETTE Boucle.
            // La page reste en lecture : les boutons POSTent vers les routes
            // tenant org-scopees, dont l'autorite est la policy
            // manageJoinRequests (resolveur canonique) — pas cet ecran.
            'pendingJoinRequests' => LoopJoinRequest::where('loop_id', $loop->id)
                ->where('status', LoopJoinRequest::STATUS_PENDING)
                ->with('user')
                ->oldest()
                ->get(),
            // The workspace requires an active membership and deliberately has
            // no super-admin bypass (TASK-1073/1074), so the link is offered
            // only when it would actually open — it used to 404.
            'canEnterWorkspace' => auth()->user()?->can('viewWorkspace', $loop) ?? false,
        ]);
    }

    public function edit(Loop $loop): View
    {
        $this->assertOrgAccess($loop);

        // TASK-1681 — les candidats d'une Boucle sont les utilisateurs de SON
        // Organization, jamais le parc entier : la branche SuperAdmin listait
        // toutes les Organizations et laissait choisir un etranger que le
        // serveur refusait ensuite (recette OFSH, BUG 3). L'Organization d'une
        // Boucle etant fixee, une seule requete sert tous les roles.
        // `first_name` est selectionne EXPLICITEMENT : l'accesseur full_name
        // retombe en silence sur `name` seul quand la colonne n'est pas
        // chargee — c'etait le prenom manquant du selecteur (BUG 2).
        $users = User::assignable()
            ->where('organization_id', $loop->organization_id)
            ->with('organization:id,name')
            ->orderBy('name')
            ->get(['id', 'name', 'first_name', 'email', 'organization_id']);

        $loop->load(['members.user', 'creator', 'organization']);

        // TASK-1693 bug M — les demandes EN ATTENTE, que cette fiche ne montrait
        // pas du tout.
        //
        // Elle affichait les membres et laissait en ajouter, mais taisait les
        // personnes qui en avaient fait la demande : un administrateur venu
        // regler le cas d'un demandeur ne voyait aucune trace de lui, et
        // l'ajoutait « a la main » sans savoir qu'une demande existait. C'est
        // ainsi que la Boucle `ofsh` s'est retrouvee avec des membres actifs
        // portant encore une demande ouverte (bug L).
        //
        // Seules les demandes PENDING : les decisions passees appartiennent a
        // l'historique, pas a un ecran d'action.
        $demandesEnAttente = LoopJoinRequest::query()
            ->where('loop_id', $loop->id)
            ->where('status', LoopJoinRequest::STATUS_PENDING)
            ->with('user:id,name,first_name,email')
            ->orderBy('created_at')
            ->get();

        $boucle = $loop;

        // La capacite reelle, pas une supposition : le bouton « Modifier les
        // outils » n'apparait que si le configurateur acceptera — et jamais
        // sur une archivee, que assertConfigurable() refuserait de toute
        // facon cote ecriture.
        $canConfigureCards = ! $loop->isArchived()
            && app(LoopPresetConfigurator::class)->canConfigure(auth()->user(), $loop);

        return view('admin.loops.edit', compact('boucle', 'users', 'canConfigureCards', 'demandesEnAttente'));
    }

    public function update(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'visibility' => 'required|in:public,private',
            // TASK-1717 — l'enonce citait explicitement le SuperAdmin comme
            // porte d'entree du slug.
            //
            // La borne d'unicite est l'Organization DE LA BOUCLE, pas celle du
            // SuperAdmin : depuis l'administration il modifie une Boucle d'un
            // autre tenant que le sien, et verifier dans le sien repondrait a
            // une autre question. La regle est lue au modele, seule autorite.
            'slug' => Loop::slugRules((string) $loop->organization_id, $loop),
            // TASK-1872 correctif 07 — deleguer la composition de CETTE
            // Boucle. Trois etats, donc `nullable` : « herite »,
            // « autorise », « refuse ». Voir `LoopPresetConfigurator`.
            'owner_may_compose' => ['nullable', 'in:0,1'],
            // TASK-1885 C7 — le Pitch, aussi gere par le SuperAdmin.
            'pitch' => Loop::pitchRules(),
            // TASK-1725 (demande Cyril, 29/10) — « on ne peut pas
            // inserer/modifier/supprimer l'image de couverture dans le
            // superadmin ». Les regles viennent du trait, elles ne sont pas
            // reecrites : trois ecrans, une seule definition.
        ] + $this->reglesDeCouverture());

        // TASK-1872 correctif 07 — la chaine vide du `<select>` veut dire
        // « herite », et doit atterrir en `null`. Sans cette ligne elle
        // deviendrait `false` au cast booleen, c'est-a-dire un REFUS explicite
        // pose par un formulaire ou personne n'a rien choisi.
        $data['owner_may_compose'] = ($data['owner_may_compose'] ?? '') === ''
            ? null
            : (bool) $data['owner_may_compose'];

        // Champ vide = adresse INCHANGEE. Une URL publique ne doit pas
        // disparaitre parce qu'on a corrige une description.
        if (empty($data['slug'])) {
            unset($data['slug']);
        }

        // TASK-1725 — `false` veut dire « n'y touche pas », `null` « efface ».
        // Les confondre supprimerait le FICHIER a chaque enregistrement ou le
        // champ reste vide, c'est-a-dire presque tous.
        $couverture = $this->couvertureDemandee($request, $loop);

        if ($couverture !== false) {
            $data['cover_image_path'] = $couverture;
        }

        // Les champs du formulaire qui ne sont pas des colonnes ne descendent
        // pas au service : il ecrirait `cover_image` et `remove_cover_image`
        // dans la table.
        unset($data['cover_image'], $data['remove_cover_image']);

        // TASK-1885 C7 — absent = inchange ; vide = efface.
        if (array_key_exists('pitch', $data)) {
            $data['pitch'] = Loop::normaliserPitch($data['pitch']);
        }

        $this->loopService->updateLoop($loop, $data);

        return redirect()->route('admin.loops.edit', $loop)
            ->with('success', 'Boucle mise à jour.');
    }

    /**
     * TASK-1693 bug M — decider une demande d'adhesion SANS quitter l'ecran.
     *
     * `LoopController::acceptJoinRequest()` existe et fait le bon travail, mais
     * il renvoie toujours vers la Boucle elle-meme. Depuis l'administration,
     * cela ejecterait le SuperAdmin de son ecran — et, s'il n'est pas membre de
     * la Boucle, vers la page de PRESENTATION, ce qui ressemblerait a une
     * erreur.
     *
     * Ces deux actions ne portent donc AUCUNE regle metier : elles appellent le
     * meme service, avec la meme autorisation (`manageJoinRequests`, ou le
     * SuperAdmin passe par l'autorite plateforme du resolveur canonique), et
     * reviennent sur la fiche. Dupliquer la decision aurait cree un second
     * systeme ; la deleguer n'en cree aucun.
     */
    public function acceptJoinRequest(Request $request, Loop $loop, LoopJoinRequest $joinRequest): RedirectResponse
    {
        return $this->decideJoinRequest($request, $loop, $joinRequest, true);
    }

    public function rejectJoinRequest(Request $request, Loop $loop, LoopJoinRequest $joinRequest): RedirectResponse
    {
        return $this->decideJoinRequest($request, $loop, $joinRequest, false);
    }

    private function decideJoinRequest(Request $request, Loop $loop, LoopJoinRequest $joinRequest, bool $accepte): RedirectResponse
    {
        // La demande doit appartenir a CETTE Boucle : deux identifiants dans
        // l'URL, et rien ne garantit qu'ils aillent ensemble. Sans ce controle,
        // la fiche d'une Boucle deciderait de la demande d'une autre.
        if ($joinRequest->loop_id !== $loop->id) {
            abort(404);
        }

        $this->authorize('manageJoinRequests', $loop);

        try {
            if ($accepte) {
                $this->loopService->acceptJoinRequest($joinRequest, $request->user());
            } else {
                $this->loopService->rejectJoinRequest($joinRequest, $request->user());
            }
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // TASK-1761 point 2 — `back()`, pour que la decision prise depuis la carte
        // du tableau de bord ne quitte pas le tableau de bord.
        //
        // **Avec un repli explicite sur la fiche de la Boucle.** Mon commentaire
        // precedent affirmait que `back()` suffisait « puisque depuis la fiche,
        // back() EST la fiche ». C'est vrai dans un navigateur et FAUX des qu'il
        // n'y a pas de referent : `back()` rend alors la racine du site. La CI
        // l'a montre sur deux tests de T1693 qui ne posent pas de referent.
        //
        // Le repli restitue exactement le comportement d'avant la TASK.
        return back(fallback: route('admin.loops.edit', $loop))
            ->with('success', __($accepte ? 'admin.loop_join_request_accepted' : 'admin.loop_join_request_rejected'));
    }

    /**
     * TASK-1913 C2 — accepte en une fois les demandes cochees d'une meme
     * personne (carte « Demandes a rejoindre une Boucle »).
     *
     * Chaque demande passe par le MEME service et la MEME autorisation que
     * l'acceptation unitaire (`manageJoinRequests` sur SA Boucle). Les
     * demandes d'une meme personne dans une meme Organization, des qu'elles
     * sont plusieurs, ne recoivent ni email ni Push par Boucle : un seul email
     * groupe part ensuite. Une demande seule suit le chemin habituel.
     */
    public function acceptJoinRequestsSelection(Request $request, AcceptationGroupeeDesDemandes $acceptation): RedirectResponse
    {
        $ids = $request->validate([
            'demandes' => ['required', 'array', 'min:1', 'max:50'],
            'demandes.*' => ['required', 'string', 'distinct'],
        ])['demandes'];

        $demandes = $acceptation->enAttente($ids);

        foreach ($demandes as $demande) {
            $this->authorize('manageJoinRequests', $demande->loop);
        }

        $acceptees = $acceptation->accepter($demandes, $request->user());

        return back(fallback: route('admin.dashboard'))
            ->with('success', trans_choice('admin.join_requests_grouped_accepted', $acceptees, ['count' => $acceptees]));
    }

    public function addMember(Request $request, Loop $loop): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        $request->validate([
            'user_id' => [
                'required',
                Rule::exists('users', 'id')
                    ->where('organization_id', $loop->organization_id)
                    ->whereNull('banned_at'),
            ],
            'role' => ['nullable', Rule::in(LoopRoleRegistry::CANONICAL)],
        ], [
            // TASK-1681 (BUG 3) — une requete forgee avec un utilisateur d'une
            // autre Organization recevait « The selected user id is invalid » :
            // exact mais mutique. La garde ne bouge pas, le message si.
            'user_id.exists' => __('admin.loop_member_must_belong_to_org'),
        ]);

        $userId = $request->input('user_id');
        $role = (string) $request->input('role', LoopRoleRegistry::MEMBER);

        try {
            // TASK-1693 bug L — l'administrateur est le DECIDEUR : la demande
            // en attente se solde a son nom, et le demandeur en est notifie.
            $this->loopService->addMemberByUserId($loop, $userId, $role, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.loops.edit', $loop)
            ->with('success', 'Membre ajouté à la boucle.');
    }

    /**
     * TASK-1693 bug O — transferer la propriete en un geste.
     *
     * Le chemin existant demandait DEUX actions dans DEUX endroits de l'ecran :
     * promouvoir un second proprietaire, puis revenir retrograder le premier.
     * Entre les deux, la Boucle avait deux proprietaires — un etat que personne
     * n'avait voulu.
     *
     * Le service fait les deux ecritures dans UNE transaction, avec le meme
     * verrou que les autres gestes : l'invariant « au moins un proprietaire
     * actif » n'est jamais rompu, et aucun etat intermediaire n'existe.
     */
    public function transferOwnership(Request $request, Loop $loop, LoopMember $member): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        abort_if($member->loop_id !== $loop->id, 404);

        $data = $request->validate([
            'successor_id' => ['required', 'uuid'],
        ]);

        // Le successeur doit appartenir a CETTE Boucle : l'identifiant vient
        // d'un `select` que rien n'empeche de forger.
        $successeur = LoopMember::where('loop_id', $loop->id)
            ->where('id', $data['successor_id'])
            ->first();

        abort_if($successeur === null, 404);

        $result = app(LoopGovernanceService::class)->transferOwnership($member, $successeur);

        return redirect()->route('admin.loops.edit', $loop)->with(
            $result === LoopGovernanceService::RESULT_OK ? 'success' : 'error',
            match ($result) {
                LoopGovernanceService::RESULT_OK => __('loops.governance_ownership_transferred'),
                default => __('loops.governance_refused'),
            },
        );
    }

    /**
     * Change a member's role from the global admin.
     *
     * Every transition goes through the governance service, so the last-owner
     * invariant is applied here exactly as everywhere else.
     */
    public function updateMemberRole(Request $request, Loop $loop, LoopMember $member): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        abort_if($member->loop_id !== $loop->id, 404);

        $role = (string) $request->input('role');

        // TASK-1693 bug P — la derogation « dernier proprietaire » doit etre
        // DEMANDEE par la requete, champ `allow_last_owner`. Un changement de
        // role ordinaire continue donc de se faire refuser, et seul le bouton
        // qui porte la confirmation explicite peut orpheliner une Boucle.
        $result = app(LoopGovernanceService::class)->changeRole($member, $role, $request->boolean('allow_last_owner'));

        return redirect()->route('admin.loops.edit', $loop)->with(
            $result === LoopGovernanceService::RESULT_OK ? 'success' : 'error',
            match ($result) {
                LoopGovernanceService::RESULT_OK => __('loops.governance_changed'),
                LoopGovernanceService::RESULT_LAST_OWNER => __('loops.governance_refused_last_owner'),
                default => __('loops.governance_refused'),
            },
        );
    }

    public function removeMember(Loop $loop, LoopMember $member): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        if ($member->loop_id !== $loop->id) {
            abort(404);
        }

        $result = app(LoopGovernanceService::class)->removeMember($member);

        if ($result === LoopGovernanceService::RESULT_LAST_OWNER) {
            return back()->with('error', __('loops.governance_refused_last_owner'));
        }

        return redirect()->route('admin.loops.edit', $loop)
            ->with('success', __('loops.governance_removed'));
    }

    public function files(Loop $loop): View
    {
        $this->assertOrgAccess($loop);

        $messages = $loop->messages()
            ->with('sender')
            ->latest()
            ->paginate(25);

        return view('admin.loops.files', compact('loop', 'messages'));
    }

    /**
     * Supprimer une Boucle — et la branche de Dossiers qu'elle traine encore.
     *
     * `Loop` n'a pas de SoftDeletes : la ligne part pour de bon, et
     * `dossiers.loop_id` est en CASCADE — la racine documentaire suit. Mais
     * `dossiers.parent_id` est en **SET NULL** : les eventuels sous-dossiers
     * de cette racine n'etaient pas detruits, ils etaient ORPHELINES. Chacun
     * se retrouvait alors avec `parent_id`, `owner_id` et `loop_id` tous les
     * trois vides — la seule combinaison que `dossiers_holder_xor` refuse —
     * et PostgreSQL rendait `SQLSTATE[23514]`. Le SuperAdmin recevait un 500,
     * et la Boucle restait la.
     *
     * Le cas est LEGACY : depuis TASK-1629 plus personne ne cree de
     * sous-dossier. Il reste vrai pour tout ce qui existe deja, donc la
     * branche est purgee AVANT que la Boucle ne parte, par le meme service
     * que l'outil SuperAdmin — une seule logique, pas deux qui divergent.
     *
     * Aucune promotion d'enfant en racine, aucun `parent_id` mis a NULL a la
     * main, aucune branche orpheline conservee : la branche s'en va avec sa
     * Boucle.
     */
    public function destroy(Loop $loop, DossierTreePurger $purger): RedirectResponse
    {
        $this->assertOrgAccess($loop);

        // TASK-1927 — la suppression en requete ne declenche aucun evenement :
        // les images sont relevees AVANT, leurs versions reduites retirees
        // une fois la Boucle partie.
        $images = $loop->messages()->whereNotNull('image_path')
            ->get(['id', 'image_path', 'metadata', 'deleted_at'])
            ->flatMap(fn (LoopMessage $message) => $message->imagePaths())
            ->unique()->values();

        $loop->messages()->delete();

        // `withTrashed()` : une racine deja soft-deletee garde sa ligne, donc
        // garde ses enfants, donc garde le crash intact.
        $racine = Dossier::withTrashed()->where('loop_id', $loop->getKey())->first();

        if ($racine !== null) {
            $purger->purge([$racine]);
        }

        $loop->delete();

        $images->each(fn (string $chemin) => app(ImageVariantService::class)->forget($chemin));

        return redirect()->route('admin.loops')
            ->with('success', 'Boucle supprimée.');
    }

    private function assertOrgAccess(Loop $loop): void
    {
        $user = auth()->user();

        if ($user->is_admin) {
            return;
        }

        $orgId = $user->organization_id;

        if (! $orgId || $loop->organization_id !== $orgId) {
            abort(404);
        }
    }
}
