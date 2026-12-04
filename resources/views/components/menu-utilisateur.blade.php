{{--
    TASK-1910 C9 — LE menu avatar, en UN exemplaire.

    Cyril, 28/11 : le menu avatar des homepages personnalisees (main,
    launchpals, ofsh) n'offrait que 6 entrees ; il doit etre « a l'identique
    du menu avatar dans le rail gauche, en utilisant le meme composant. Ainsi
    quand on fera une modification cela apparaitra a deux niveaux ».

    ## Une liste, deux habillages

    Les ENTREES — ordre, conditions, liens, icones, marqueurs — sont
    calculees ICI, une fois. Seul l'HABILLAGE varie par `variant` :

    - `rail`    : le rail applicatif (Tailwind + Alpine, `@click="open = false"`) ;
    - `accueil` : les homepages autonomes (`hero-v2`, `artscilab-hero`,
                  `ofsh-hero`), qui ne chargent NI Tailwind NI Alpine : leurs
                  classes `bpam-` vivent dans `organization/partials/account-menu`.

    Ajouter, retirer ou conditionner une entree se fait donc dans CE fichier,
    et vaut pour les deux surfaces. Meme discipline que `my-organizations-menu`
    (T1734).

    Les precedences (`$organizationRouteParam`, `$organizationDuRail`, garde IA)
    sont celles du rail, recopiees de `app-side-nav` avec leurs raisons
    (T1697, T1698, T1725, T1749) : voir les commentaires de ce fichier-la.
--}}
@props(['variant' => 'rail'])
@inject('_aiGate', 'App\\Support\\Ai\\AiSurfaceGate')
@auth
@php
    $_moi = auth()->user();
    $_orgCourante = currentOrganization();
    $_orgAdmin = \App\Models\Organization::where('admin_id', $_moi->id)->first();
    $_orgMenu = $_orgAdmin ?? $_moi->organization ?? $_orgCourante;
    $_orgParam = request()->route('organization') ?: $_orgMenu?->slug;
    $_orgDuRail = request()->route('organization') ? $_orgCourante : $_orgMenu;
    // TASK-1913 C1 — l'Organization dont ce compte ouvre l'administration :
    // la premiere qu'il administre ; pour le superadmin, seulement celle ou il
    // se trouve (il peut en administrer plusieurs).
    $_orgAdminIci = $_moi->is_admin
        ? ($_orgDuRail && $_orgDuRail->admin_id === $_moi->id ? $_orgDuRail : null)
        : $_orgAdmin;
    $_scope = function (string $orgRoute, string $globalRoute, array $params = []) use ($_orgParam): string {
        return $_orgParam && Route::has($orgRoute)
            ? route($orgRoute, ['organization' => $_orgParam] + $params)
            : route($globalRoute, $params);
    };

    $_icones = [
        // Icones du rail (cloche, Boucles) pour les deux entrees propres aux homepages.
        'notifications' => '<path d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/>',
        'loops' => '<path d="'.config('navigation_icons.loops').'"/>',
        // TASK-1916 C1 — Flux, Entraide et Blog des homepages : icones du rail.
        'flux_rail' => '<path d="'.config('navigation_icons.feed').'"/>',
        'exchanges' => '<path d="'.config('navigation_icons.exchanges').'"/>',
        'blog' => '<path d="'.config('navigation_icons.blog').'"/>',
        // TASK-1934 C3 — Annuaire, Agenda, Dossiers, Messagerie des homepages : icones du rail.
        'directory' => '<path d="'.config('navigation_icons.directory').'"/>',
        'agenda' => '<path d="'.config('navigation_icons.agenda').'"/>',
        'dossiers' => '<path d="'.config('navigation_icons.my_dossiers').'"/>',
        'messaging' => '<path d="'.config('navigation_icons.messaging').'"/>',
        'dashboard' => '<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-4 0a1 1 0 01-1-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 01-1 1"/>',
        'feed' => '<path d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h7l2 2h5a2 2 0 012 2v10a2 2 0 01-2 2z"/>',
        'profile' => '<path d="M15.75 7.5a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z"/><path d="M4.5 20.25a8.25 8.25 0 1116.5 0"/>',
        'ai_profile' => '<path d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/>',
        'settings' => '<path d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.573c1.757.426 1.757 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.065c-.426 1.757-2.924 1.757-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.573c-1.757-.426-1.757-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.573-1.065z"/><path d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>',
        'my_ai_usage' => '<path d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>',
        'points_history' => '<path d="M12 6v6l4 2"/><path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'invitations' => '<path d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />',
        'favorites' => '<path d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111 5.52.442a.563.563 0 01.32.988l-4.205 3.602 1.285 5.385a.562.562 0 01-.84.61L12 16.75l-4.725 2.887a.562.562 0 01-.84-.61l1.285-5.385-4.205-3.602a.563.563 0 01.32-.988l5.52-.442 2.125-5.111z"/>',
        'about' => '<path d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.178-.43.326-.67.442-.745.361-1.451.999-1.451 1.827v.75"/><path d="M12 18h.01"/><path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>',
        'report_bug' => '<path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>',
        'administration' => '<path d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m0 0v10m6-14v2m0 0a2 2 0 100 4m0-4a2 2 0 110 4m0 0v8M6 6v8m0 0a2 2 0 100 4m0-4a2 2 0 110 4m0 0v2"/>',
        'org_admin' => '<path d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m0 0v10m6-14v2m0 0a2 2 0 100 4m0-4a2 2 0 110 4m0 0v8M6 6v8m0 0a2 2 0 100 4m0-4a2 2 0 110 4m0 0v2"/>',
        'logout' => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"/><path d="M10 17l5-5-5-5"/><path d="M15 12H3"/>',
        'legal_notices' => '<path d="M9 12h6m-6 4h6"/><path d="M5 3h10l4 4v17H5z"/><path d="M15 3v4h4"/>',
    ];

    // Chaque entree : url, libelle, icone, ton (null = neutre), marqueur.
    // `section` separe les groupes, comme les filets du rail.
    $_sections = [
        array_values(array_filter([
            ['url' => route('dashboard'), 'label' => __('navigation.dashboard'), 'icone' => 'dashboard', 'ton' => 'sky', 'marqueur' => 'data-user-menu-dashboard'],
            // Les homepages n'ont PAS de rail : la cloche et l'icone « Boucles »
            // du rail y deviennent deux entrees du menu (la premiere demandee
            // par Cyril en TASK-1745, en deuxieme position). Rien d'autre ne
            // differe entre les deux surfaces.
            $variant === 'accueil'
                ? ['url' => $_scope('organization.notifications.index', 'notifications.index'), 'label' => __('navigation.notifications'), 'icone' => 'notifications', 'marqueur' => 'data-user-menu-notifications']
                : null,
            // TASK-1916 C1 — homepages : Flux puis Entraide juste apres la cloche,
            // avec les icones du rail ; Blog avant « Mon profil public ». Sur le
            // rail, seul Flux s'affiche ici (meme place, meme icone qu'avant).
            $_orgParam && ($variant === 'accueil' || $_moi->can('create', \App\Models\FeedPost::class))
                ? ['url' => route('organization.flux', ['organization' => $_orgParam]), 'label' => __('navigation.feed'), 'icone' => $variant === 'accueil' ? 'flux_rail' : 'feed', 'ton' => 'emerald', 'marqueur' => 'data-user-menu-flux']
                : null,
            $variant === 'accueil'
                ? ['url' => $_scope('organization.explorer', 'explorer'), 'label' => __('navigation.exchanges'), 'icone' => 'exchanges', 'marqueur' => 'data-user-menu-entraide']
                : null,
            $variant === 'accueil' && ($_orgCourante?->loops_enabled ?? $_orgMenu?->loops_enabled ?? true)
                ? ['url' => $_scope('organization.loops.index', 'loops.index'), 'label' => __('navigation.loops'), 'icone' => 'loops', 'marqueur' => 'data-user-menu-loops']
                : null,
            // TASK-1934 C3 (demande Cyril, 04/12) — sous « Boucles », les quatre
            // destinations du rail qui manquaient aux homepages : Annuaire, Agenda
            // (qui suit les Boucles, meme condition que le rail), Dossiers (seulement
            // si l'Organization les porte) et Messagerie. Memes icones, memes routes.
            $variant === 'accueil'
                ? ['url' => $_scope('organization.members.index', 'members.index'), 'label' => __('navigation.directory'), 'icone' => 'directory', 'marqueur' => 'data-user-menu-directory']
                : null,
            $variant === 'accueil' && ($_orgCourante?->loops_enabled ?? $_orgMenu?->loops_enabled ?? true)
                ? ['url' => $_scope('organization.events.agenda', 'events.agenda'), 'label' => __('navigation.agenda'), 'icone' => 'agenda', 'marqueur' => 'data-user-menu-agenda']
                : null,
            $variant === 'accueil' && $_orgParam && Route::has('organization.dossiers.index')
                ? ['url' => route('organization.dossiers.index', ['organization' => $_orgParam]), 'label' => __('navigation.my_dossiers'), 'icone' => 'dossiers', 'marqueur' => 'data-user-menu-dossiers']
                : null,
            $variant === 'accueil'
                ? ['url' => $_scope('organization.messages.index', 'messages.index'), 'label' => __('navigation.messaging'), 'icone' => 'messaging', 'marqueur' => 'data-user-menu-messages']
                : null,
            availabilityIsShown() ? ['type' => 'disponibilite'] : null,
            $variant === 'accueil'
                ? ['url' => $_scope('organization.blog.index', 'blog.index'), 'label' => __('navigation.blog'), 'icone' => 'blog', 'marqueur' => 'data-user-menu-blog']
                : null,
            ['url' => $_orgParam ? route('organization.profile.show', ['organization' => $_orgParam, 'user' => $_moi->profileRouteKey()]) : route('profile.show', $_moi->profileRouteKey()), 'label' => __('navigation.profile'), 'icone' => 'profile'],
            $_aiGate->memberAgentAvailableFor(request()->route('organization') ? $_orgCourante : $_orgMenu)
                ? ['url' => $_scope('organization.agent-ia.wizard', 'agent-ia.wizard'), 'label' => __('navigation.ai_profile'), 'icone' => 'ai_profile', 'marqueur' => 'data-side-nav-ai-wizard']
                : null,
            ['url' => $_scope('organization.profile.edit', 'profile.edit'), 'label' => __('navigation.settings'), 'icone' => 'settings', 'marqueur' => 'data-user-menu-profile'],
            $_aiGate->availableHere()
                ? ['url' => $_scope('organization.profile.ai-usage', 'profile.ai-usage'), 'label' => __('navigation.my_ai_usage'), 'icone' => 'my_ai_usage', 'marqueur' => 'data-nav-ai-usage']
                : null,
            ['url' => $_scope('organization.points.index', 'points.index'), 'label' => __('navigation.points_history'), 'icone' => 'points_history'],
            ['url' => $_scope('organization.invitations.index', 'invitations.index'), 'label' => __('navigation.invitations'), 'icone' => 'invitations'],
            ['url' => $_scope('organization.favorites.index', 'favorites.index'), 'label' => __('navigation.favorites'), 'icone' => 'favorites', 'marqueur' => 'data-user-menu-favorites'],
        ])),
        array_values(array_filter([
            ['url' => $_scope('organization.about', 'about'), 'label' => __('navigation.about'), 'icone' => 'about', 'marqueur' => 'data-side-nav-about'],
            ['url' => $_scope('organization.bug-reports.index', 'bug-reports.index'), 'label' => __('navigation.report_bug'), 'icone' => 'report_bug'],
            // TASK-1913 C1 — le superadmin voit « Superadmin » ET, s'il administre
            // l'Organization ou il se trouve, l'administration de celle-ci.
            $_moi->is_admin
                ? ['url' => route('admin.dashboard'), 'label' => __('navigation.superadmin'), 'icone' => 'administration', 'ton' => 'admin', 'marqueur' => 'data-user-menu-superadmin']
                : null,
            $_orgAdminIci
                ? ['url' => route('organization.admin.dashboard', ['organization' => $_orgAdminIci->slug]), 'label' => __('navigation.org_admin'), 'icone' => 'org_admin', 'ton' => 'admin', 'marqueur' => 'data-user-menu-org-admin']
                : null,
        ])),
    ];

    $_disponible = (bool) $_moi->is_available;
    $_urlDisponibilite = $_scope('organization.profile.availability', 'profile.availability');
    $_urlDeconnexion = $_orgCourante ? route('organization.logout', $_orgCourante) : route('logout');
    $_urlMentions = organizationScopedUrl('mentions-legales', 'organization.mentions-legales');

    $_tonsRail = [
        null => ['a' => 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700', 'svg' => 'text-gray-500 dark:text-gray-400'],
        'sky' => ['a' => 'font-semibold text-sky-700 hover:bg-sky-50 dark:text-sky-300 dark:hover:bg-sky-950/40', 'svg' => 'text-sky-600 dark:text-sky-300'],
        'emerald' => ['a' => 'font-semibold text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40', 'svg' => 'text-emerald-600 dark:text-emerald-300'],
        'admin' => ['a' => 'font-medium text-purple-700 hover:bg-purple-50 dark:text-purple-300 dark:hover:bg-purple-900/30', 'svg' => ''],
    ];
    $_svg = fn (string $cle, string $classe) => '<svg class="'.$classe.'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$_icones[$cle].'</svg>';
@endphp

@if($variant === 'rail')
    <div class="flex items-center gap-3 px-4 pb-3 pt-2">
        <img src="{{ $_moi->avatar_url }}" class="h-10 w-10 rounded-full object-cover" alt="{{ $_moi->full_name }}">
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $_moi->full_name }}</p>
            @if($_orgDuRail?->name)
                <p class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $_orgDuRail->name }}</p>
            @endif
        </div>
    </div>

    @foreach($_sections as $_entrees)
        <div class="border-t border-gray-100 py-2 dark:border-gray-700" data-user-menu-section>
            @foreach($_entrees as $_e)
                @if(($_e['type'] ?? null) === 'disponibilite')
                    <form method="POST" action="{{ $_urlDisponibilite }}" data-availability-toggle>
                        @csrf
                        @method('PATCH')
                        <button type="submit" @click="open = false" class="flex w-full items-center gap-3 px-4 py-2 text-left text-sm font-semibold transition {{ $_disponible ? 'text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                            <span class="h-2.5 w-2.5 rounded-full {{ $_disponible ? 'bg-emerald-500' : 'bg-gray-400 dark:bg-gray-500' }}"></span>
                            <span>{{ $_disponible ? __('dashboard.available') : __('dashboard.unavailable') }}</span>
                        </button>
                    </form>
                @else
                    <a href="{{ $_e['url'] }}" {{ $_e['marqueur'] ?? '' }} @click="open = false" class="flex items-center gap-3 px-4 py-2 text-sm transition {{ $_tonsRail[$_e['ton'] ?? null]['a'] }}">
                        {!! $_svg($_e['icone'], trim('h-5 w-5 '.$_tonsRail[$_e['ton'] ?? null]['svg'])) !!}
                        <span>{{ $_e['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    @endforeach

    <x-my-organizations-menu variant="side" />
    <div class="border-t border-gray-100 pt-2 dark:border-gray-700">
        <form method="POST" action="{{ $_urlDeconnexion }}">
            @csrf
            <button type="submit" @click="open = false" class="flex w-full items-center gap-3 px-4 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">
                {!! $_svg('logout', 'h-5 w-5 text-gray-500 dark:text-gray-400') !!}
                <span>{{ __('navigation.logout') }}</span>
            </button>
        </form>
        <a href="{{ $_urlMentions }}" @click="open = false" class="mt-1 flex items-center gap-3 px-4 py-2 text-xs text-gray-500 transition hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700">
            {!! $_svg('legal_notices', 'h-4 w-4') !!}
            <span>{{ __('navigation.legal_notices') }}</span>
        </a>
        <p class="px-4 pb-1 pt-2 text-[11px] font-medium text-gray-400 dark:text-gray-500">
            {{ __('navigation.version') }} {{ config('app.version') }}
        </p>
    </div>
@else
    {{-- variant 'accueil' : classes `bpam-` de `organization/partials/account-menu`. --}}
    <div class="bpam-head">
        <img src="{{ $_moi->avatar_url }}" alt="" class="bpam-head-avatar" aria-hidden="true">
        <span class="bpam-head-text">
            <strong>{{ $_moi->full_name }}</strong>
            @if($_orgDuRail?->name)
                <span>{{ $_orgDuRail->name }}</span>
            @endif
        </span>
        {{-- TASK-1934 C3 (demande Cyril, 04/12) — le basculeur clair / sombre du rail,
             en haut du menu, a cote de l'avatar. Pas de Tailwind ni d'Alpine ici :
             le script de `account-menu` pose `html.dark` et `localStorage.theme`
             (le meme reglage que le rail). --}}
        <button type="button" class="bpam-mode" data-bpam-mode aria-pressed="false" aria-label="{{ __('navigation.toggle_display_mode') }}" title="{{ __('navigation.toggle_display_mode') }}">
            <svg class="bpam-mode-lune" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 1012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            <svg class="bpam-mode-soleil" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
        </button>
    </div>

    @foreach($_sections as $_i => $_entrees)
        <div class="bpam-section {{ $_i > 0 ? 'bpam-section--sep' : '' }}" data-user-menu-section>
            @foreach($_entrees as $_e)
                @if(($_e['type'] ?? null) === 'disponibilite')
                    <form method="POST" action="{{ $_urlDisponibilite }}" data-availability-toggle>
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="bpam-item {{ $_disponible ? 'bpam-item--emerald' : '' }}">
                            <span class="bpam-pastille {{ $_disponible ? 'bpam-pastille--on' : '' }}"></span>
                            <span>{{ $_disponible ? __('dashboard.available') : __('dashboard.unavailable') }}</span>
                        </button>
                    </form>
                @else
                    <a href="{{ $_e['url'] }}" {{ $_e['marqueur'] ?? '' }} class="bpam-item {{ isset($_e['ton']) ? 'bpam-item--'.$_e['ton'] : '' }}">
                        {!! $_svg($_e['icone'], 'bpam-icon') !!}
                        <span>{{ $_e['label'] }}</span>
                    </a>
                @endif
            @endforeach
        </div>
    @endforeach

    <x-my-organizations-menu variant="accueil" />
    {{-- TASK-1913 C13 (Cyril, 29/11) — ni « Informations legales & securite »
         ni numero de version dans le menu des homepages personnalisees ; le
         rail, lui, les garde. --}}
    <div class="bpam-section bpam-section--sep" data-user-menu-deconnexion>
        <form method="POST" action="{{ $_urlDeconnexion }}">
            @csrf
            <button type="submit" class="bpam-item">
                {!! $_svg('logout', 'bpam-icon') !!}
                <span>{{ __('navigation.logout') }}</span>
            </button>
        </form>
    </div>
@endif
@endauth
