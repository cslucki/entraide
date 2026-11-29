@props(['unreadNotifications' => null])
@inject('_aiGate', 'App\\Support\\Ai\\AiSurfaceGate')
@php
    $currentRoute = request()->route()?->getName() ?? '';
    $currentOrganization = currentOrganization();
    $adminOrganization = auth()->check()
        ? \App\Models\Organization::where('admin_id', auth()->id())->first()
        : null;
    $menuOrganization = $adminOrganization ?? (auth()->check() ? auth()->user()->organization : null) ?? $currentOrganization;
    $organizationRouteParam = request()->route('organization') ?: (auth()->check() ? $menuOrganization?->slug : null);
    $usesDefaultOrganizationRoute = (bool) $menuOrganization?->is_default;
    $unreadMessagesCount = auth()->check() ? auth()->user()->unreadMessagesCount() : 0;

    // TASK-1373 — le compteur de notifications non lues.
    //
    // L'Organization du MEMBRE d'abord, et dans cet ordre : sur la route non
    // prefixee, l'« Organization courante » est celle par defaut de la
    // plateforme, et le badge compterait alors les notifications d'un tenant
    // qui n'est pas le sien. C'est la MEME expression que
    // NotificationCenterController::acteur() — si les deux divergeaient, le
    // badge et la page se contrediraient.
    $notificationsOrganization = auth()->check()
        ? (auth()->user()->organization ?? $currentOrganization)
        : null;
    // TASK-1813 correctif 03 — le layout a deja calcule ce compte pour la
    // page entiere. Le repli ci-dessous est l'expression d'origine, intacte :
    // ce composant reste rendable seul.
    $unreadNotificationsCount = $unreadNotifications ?? ($notificationsOrganization
        ? auth()->user()->unreadNotificationsCount((string) $notificationsOrganization->id)
        : 0);
    $loopsEnabled = $currentOrganization?->loops_enabled ?? $menuOrganization?->loops_enabled ?? true;

    // TASK-1725 (demande Cyril, 29/10) — le selecteur FR/EN suit le drapeau
    // « site multilingue » de l'Organization.
    //
    // MEME precedence que la garde IA plus bas, donc que la destination des liens
    // de ce rail : le parametre d'URL s'il existe, sinon `$menuOrganization`.
    // Jamais `currentOrganization()` en premier — sur une page sans prefixe elle
    // rend l'Organization PAR DEFAUT de la plateforme, et le rail jugerait « main »
    // pour un membre d'un autre locataire. Defaut mesure sur la garde IA de cette
    // meme TASK.
    //
    // `?? false` et non `?? true` : sans Organization resolue il n'y a aucun site
    // multilingue a servir, et le defaut de la colonne est lui aussi FAUX. Deux
    // replis opposes entre la colonne et la vue finiraient par se contredire.
    $organizationDuRail = request()->route('organization') ? $currentOrganization : $menuOrganization;
    $multilingue = (bool) ($organizationDuRail?->multilingual_enabled ?? false);

    $routeUrl = function (string $rootRoute, ?string $organizationRoute = null) use ($organizationRouteParam): string {
        if ($organizationRouteParam && $organizationRoute && Route::has($organizationRoute)) {
            return route($organizationRoute, ['organization' => $organizationRouteParam]);
        }

        return route($rootRoute);
    };

    // ── Le raccourci « Coopérer » ───────────────────────────────────────────
    //
    // Cinq entrees dans la langue de qui les lit — « J'ai besoin d'aide »,
    // pas « Demandes ». Ce sont les memes intentions que les bulles de la page
    // d'accueil, et elles en reprennent les teintes : c'est ce qui fait qu'on
    // les reconnait sans les relire.
    $coopActions = auth()->check() ? [
        [
            'url' => $routeUrl('requests.create', 'organization.requests.create'),
            'label' => __('navigation.fab_need_help'),
            'hint' => __('navigation.fab_need_help_hint'),
            'tone' => 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
            'icon' => 'M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z',
        ],
        [
            'url' => $routeUrl('services.create', 'organization.services.create'),
            'label' => __('navigation.fab_offer_help'),
            'hint' => __('navigation.fab_offer_help_hint'),
            'tone' => 'bg-sky-100 text-sky-600 dark:bg-sky-500/20 dark:text-sky-300',
            'icon' => 'M10.05 4.575a1.575 1.575 0 1 0-3.15 0v3m3.15-3v-1.5a1.575 1.575 0 0 1 3.15 0v1.5m-3.15 0 .075 5.925m3.075.75V4.575m0 0a1.575 1.575 0 0 1 3.15 0V15M6.9 7.575a1.575 1.575 0 1 0-3.15 0v8.175a6.75 6.75 0 0 0 6.75 6.75h2.018a5.25 5.25 0 0 0 3.712-1.538l1.732-1.732a5.25 5.25 0 0 0 1.538-3.712l.003-2.024a.668.668 0 0 1 .198-.471 1.575 1.575 0 1 0-2.228-2.228 3.818 3.818 0 0 0-1.12 2.687M6.9 7.575V12',
        ],
        [
            'url' => $routeUrl('loops.index', 'organization.loops.index'),
            'label' => __('navigation.fab_create_link'),
            'hint' => __('navigation.fab_create_link_hint'),
            'tone' => 'bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300',
            'icon' => 'M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244',
        ],
        [
            'url' => $routeUrl('members.index', 'organization.members.index'),
            'label' => __('navigation.fab_explore'),
            'hint' => __('navigation.fab_explore_hint'),
            'tone' => 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
            'icon' => 'M12 18v-5.25m0 0a6.01 6.01 0 0 0 1.5-.189m-1.5.189a6.01 6.01 0 0 1-1.5-.189m3.75 7.478a12.06 12.06 0 0 1-4.5 0m3.75 2.383a14.406 14.406 0 0 1-3 0M14.25 18v-.192c0-.983.658-1.823 1.508-2.316a7.5 7.5 0 1 0-7.517 0c.85.493 1.509 1.333 1.509 2.316V18',
        ],
        [
            'url' => $routeUrl('events.agenda', 'organization.events.agenda'),
            'label' => __('navigation.fab_meet'),
            'hint' => __('navigation.fab_meet_hint'),
            'tone' => 'bg-violet-100 text-violet-600 dark:bg-violet-500/20 dark:text-violet-300',
            'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0V11.25A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5',
        ],
    ] : [];

    // TASK-1879 (demande Cyril, 22/11) — « Je fais une annonce », en tete : le
    // composeur du Flux (#ecrire l'amene et le focalise) ; l'administrateur de
    // l'Organization garde sa page de creation complete.
    $_coopOrg = currentOrganization();
    if (auth()->check() && $_coopOrg !== null && auth()->user()->can('create', \App\Models\FeedPost::class)) {
        $_coopProprietaire = auth()->id() === $_coopOrg->admin_id || auth()->user()->is_admin;
        array_unshift($coopActions, [
            'url' => $_coopProprietaire
                ? $routeUrl('flux.create', 'organization.flux.create')
                : $routeUrl('flux', 'organization.flux').'#ecrire',
            'label' => __('navigation.fab_announce'),
            'hint' => __('navigation.fab_announce_hint'),
            'tone' => 'bg-indigo-100 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300',
            'icon' => config('navigation_icons.feed'),
        ]);
    }

    // TASK-1500 — UNE seule liste, connecte ou non.
    //
    // Le rail portait deux listes : huit entrees pour un membre, quatre pour un
    // visiteur. Or un visiteur ne rencontre ce composant qu'a un seul endroit,
    // le Shell Welcome (`layouts/app` ne le monte que sous `@auth`), et
    // l'arbitrage du 10/09 veut que ce rail soit LE MEME que celui de
    // l'application — au pixel. Mesure sur l'Organization publique `main`,
    // visiteur sans cookie : sept des huit destinations redirigent vers
    // `/login`. C'est voulu : la redirection est l'entonnoir d'inscription
    // construit par TASK-1453/TASK-1464, et un rail a moitie vide se lisait
    // comme une page cassee. Ce qui depend d'une session (compteurs, avatar,
    // « Cooperer ») reste garde par `@auth` plus bas ; la LISTE, elle, ne
    // depend plus de rien.
    $items = [
        [
            'url' => $organizationRouteParam && Route::has('organization.flux') ? route('organization.flux', ['organization' => $organizationRouteParam]) : route('dashboard'),
            'active' => ['flux', 'organization.flux'],
            'label' => __('navigation.feed'),
            'hint' => __('navigation.announcements'),
            'icon' => config('navigation_icons.feed'),
            // Arbitrage Cyril 10/09 : l'entree se montre TOUJOURS, connecte ou non.
            // C'est la page qui applique les droits (policy `create FeedPost`),
            // pas le rail — un rail qui cache ce qu'on n'a pas le droit de faire
            // cache aussi ce qui existe. Le menu avatar porte sa propre
            // garde (`components/menu-utilisateur`, TASK-1910 C9).
            'visible' => true,
            'tone' => 'flux',
        ],
        [
            'url' => $routeUrl('loops.index', 'organization.loops.index'),
            'active' => ['loops', 'organization.loops'],
            'label' => __('navigation.loops'),
            'hint' => 'ChatLoop',
            'icon' => config('navigation_icons.loops'),
            'visible' => $loopsEnabled,
        ],
        [
            // L'agenda suit les Boucles : c'est la qu'on organise, ici qu'on
            // retrouve. Meme condition d'affichage — sans Boucles, il n'y a
            // rien a montrer.
            'url' => $routeUrl('events.agenda', 'organization.events.agenda'),
            'active' => ['events.agenda', 'organization.events.agenda'],
            'label' => __('navigation.agenda'),
            'hint' => __('navigation.agenda_hint'),
            'icon' => config('navigation_icons.agenda'),
            'visible' => $loopsEnabled,
        ],
        [
            'url' => $routeUrl('explorer', 'organization.explorer'),
            'active' => ['explorer', 'organization.explorer'],
            'label' => __('navigation.exchanges'),
            'hint' => __('navigation.services'),
            'icon' => config('navigation_icons.exchanges'),
        ],
        [
            'url' => $routeUrl('messages.index', 'organization.messages.index'),
            // TASK-1703 — `organization.messages` MANQUAIT, et c'est tout le
            // defaut : sous `/org/{slug}/messages` la route courante est
            // `organization.messages.index`, qui n'apparie pas « messages ».
            // L'icone etait donc la seule du rail a ne jamais s'allumer.
            //
            // Toutes les autres entrees nomment leurs DEUX variantes
            // (`['flux', 'organization.flux']`, `['loops', 'organization.loops']`…) :
            // celle-ci n'en nommait qu'une. La barre basse mobile, elle, prefixe
            // automatiquement — d'ou une messagerie correctement surlignee sur
            // telephone et jamais sur desktop.
            'active' => ['messages', 'organization.messages'],
            'label' => __('navigation.messaging'),
            'hint' => __('navigation.messages'),
            'icon' => config('navigation_icons.messaging'),
            'badge' => $unreadMessagesCount,
            // TASK-1693 bug V — ce point de menu portait un badge SANS clef :
            // aucun `data-nav-badge-*` n'etait donc emis, et le badge de la
            // messagerie restait le seul non mesurable du rail. Meme idiome
            // que `notifications` (TASK-1373), qui l'etait deja.
            'key' => 'messages',
        ],
        [
            'url' => $routeUrl('members.index', 'organization.members.index'),
            'active' => ['members', 'organization.members', 'profile.show'],
            'label' => __('navigation.directory'),
            'hint' => __('navigation.members'),
            'icon' => config('navigation_icons.directory'),
        ],
        [
            'url' => $routeUrl('blog.index', 'organization.blog.index'),
            'active' => ['blog', 'organization.blog'],
            'label' => __('navigation.blog'),
            'hint' => __('navigation.articles'),
            'icon' => config('navigation_icons.blog'),
        ],
        [
            'url' => $organizationRouteParam && Route::has('organization.dossiers.index') ? route('organization.dossiers.index', ['organization' => $organizationRouteParam]) : '#',
            'active' => ['organization.dossiers'],
            'label' => __('navigation.my_dossiers'),
            'hint' => __('navigation.my_dossiers'),
            'icon' => config('navigation_icons.my_dossiers'),
            'visible' => (bool) $organizationRouteParam && Route::has('organization.dossiers.index'),
        ],
    ];

    $items = array_values(array_filter($items, fn (array $item): bool => $item['visible'] ?? true));

    $isActive = function (array $item) use ($currentRoute): bool {
        foreach (($item['active_exclude'] ?? []) as $pattern) {
            if ($currentRoute === $pattern || str_starts_with($currentRoute, $pattern.'.')) {
                return false;
            }
        }

        $patterns = $item['active'];

        foreach ($patterns as $pattern) {
            if ($currentRoute === $pattern || str_starts_with($currentRoute, $pattern.'.')) {
                return true;
            }
        }

        return false;
    };

    $themes = config('bouclepro_themes.themes', []);
    $currentLocale = app()->getLocale();
@endphp

{{-- TASK-1693 bug AQ — `data-bp-side-nav` : point d'ancrage pour mesurer que
     le rail est RENDU. Sans marqueur, une assertion ne pourrait viser que des
     classes utilitaires partagees par d'autres blocs. --}}
<aside x-data data-bp-side-nav class="hidden md:flex fixed inset-y-0 left-0 z-40 w-20 flex-col items-center border-r border-[var(--bp-border)] bg-[var(--bp-surface)]/95 text-[var(--bp-muted)] shadow-[8px_0_24px_rgba(15,23,42,0.05)] backdrop-blur">
    <div class="flex h-full w-full flex-col items-center py-3">
        <a href="{{ $organizationRouteParam ? route('organization.home', ['organization' => $organizationRouteParam]) : route('home') }}" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[var(--bp-panel)] shadow-sm ring-1 ring-[var(--bp-border)] transition hover:scale-105" aria-label="BouclePro">
            <img src="{{ $brandLogoUrl }}" alt="" class="h-7 w-7" aria-hidden="true">
        </a>

        @if($multilingue)
        <div class="mt-1.5 flex shrink-0 items-center gap-0.5 rounded-full bg-[var(--bp-panel)] px-1 py-0.5 text-[9px] font-bold uppercase tracking-wide ring-1 ring-[var(--bp-border)]" aria-label="{{ __('navigation.language_switcher') }}">
            @foreach(['en' => 'EN', 'fr' => 'FR'] as $locale => $label)
                <form method="POST" action="{{ route('locale.switch', ['locale' => $locale]) }}" onsubmit="this.redirect_to.value = window.location.href">
                    @csrf
                    <input type="hidden" name="redirect_to" value="">
                    <button type="submit"
                        class="rounded-full px-1.5 py-0.5 transition {{ $currentLocale === $locale ? 'bg-[var(--bp-primary)] text-white shadow-sm' : 'text-[var(--bp-muted)] hover:text-[var(--bp-text)]' }}"
                        aria-current="{{ $currentLocale === $locale ? 'true' : 'false' }}">
                        {{ $label }}
                    </button>
                </form>
            @endforeach
        </div>
        @endif

        {{-- ── « Coopérer » ──────────────────────────────────────────────────
             Le seul bouton plein du rail : ce qu'on vient faire ici commence
             presque toujours par une de ces cinq intentions.

             Le panneau s'ouvre à côté et non en dessous — le rail est étroit,
             et une liste posée dedans écraserait la navigation. --}}
        @if($coopActions !== [])
            <div x-data="{ open: false }"
                 x-on:keydown.escape.window="open = false"
                 class="relative mt-2 shrink-0">
                <button type="button"
                        x-on:click="open = ! open"
                        x-bind:aria-expanded="open ? 'true' : 'false'"
                        {{-- La couleur des boutons du site, pas celle des jetons
                             de theme : `--bp-primary` vaut un vert sombre dans
                             certains themes, et le bouton principal aurait alors
                             cesse de ressembler a tous les autres. --}}
                        {{-- La meme taille que les tuiles de la nav : c'est sa
                             couleur qui le designe comme l'action principale,
                             pas son encombrement. --}}
                        class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-white shadow-md shadow-indigo-600/30 transition hover:scale-105 hover:bg-indigo-700 focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2"
                        aria-label="{{ __('navigation.fab_label') }}"
                        title="{{ __('navigation.fab_label') }}">
                    <svg class="h-4 w-4 transition-transform duration-200" x-bind:class="open && 'rotate-45'"
                         fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                    </svg>
                </button>

                <div x-show="open" x-cloak
                     x-on:click.outside="open = false"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 -translate-x-2"
                     x-transition:enter-end="opacity-100 translate-x-0"
                     class="absolute left-full top-0 z-50 ml-3 w-64 overflow-hidden rounded-2xl border border-[var(--bp-border)] bg-[var(--bp-panel)] p-1.5 shadow-2xl">
                    <p class="px-2.5 pb-1.5 pt-1 text-[10px] font-bold uppercase tracking-wide text-[var(--bp-muted)]">
                        {{ __('navigation.fab_label') }}
                    </p>
                    @foreach($coopActions as $action)
                        {{-- `open = false` : « Je fais une annonce » vise la page COURANTE
                             (#ecrire) quand on est deja sur le Flux. --}}
                        <a href="{{ $action['url'] }}" x-on:click="open = false"
                           class="flex items-center gap-3 rounded-xl px-2.5 py-2 transition hover:bg-[var(--bp-surface)]">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $action['tone'] }}">
                                <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $action['icon'] }}"/>
                                </svg>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-bold leading-tight text-[var(--bp-text)]">{{ $action['label'] }}</span>
                                <span class="block truncate text-[11px] leading-tight text-[var(--bp-muted)]">{{ $action['hint'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- min-h-0 : sans lui, un flex-1 refuse de descendre sous la hauteur de
             son contenu et pousse l'avatar hors de l'écran. Avec, le rail défile
             et le bas reste toujours atteignable. --}}
        <nav class="mt-3 flex w-full min-h-0 flex-1 flex-col items-center overflow-y-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" aria-label="{{ __('navigation.main_navigation') }}">
            @foreach($items as $item)
                @php
                    $active = $isActive($item);
                    $isFlux = ($item['tone'] ?? null) === 'flux';
                    $itemTextClass = $isFlux
                        ? ($active ? 'text-emerald-700 dark:text-emerald-300' : 'text-emerald-600 hover:text-emerald-800 dark:text-emerald-400 dark:hover:text-emerald-200')
                        : ($active ? 'text-[var(--bp-primary)]' : 'text-[var(--bp-muted)] hover:text-[var(--bp-text)]');
                    $iconClass = $isFlux
                        ? ($active ? 'bg-transparent text-emerald-700 dark:text-emerald-300' : 'bg-transparent text-emerald-600 group-hover:bg-[var(--bp-panel)] group-hover:text-emerald-800 group-hover:shadow-sm dark:text-emerald-400 dark:group-hover:text-emerald-200')
                        : ($active ? 'bg-[color-mix(in_srgb,var(--bp-primary)_14%,transparent)] text-[var(--bp-primary)] shadow-sm' : 'bg-transparent group-hover:bg-[var(--bp-panel)] group-hover:shadow-sm');
                    $activeIndicatorClass = $isFlux ? 'bg-emerald-500' : 'bg-[var(--bp-primary)]';
                @endphp
                {{-- TASK-1703 — l'etat ACTIF devient mesurable.
                     Jusqu'ici il ne vivait que dans une chaine de classes
                     Tailwind. L'asserter la-dessus est fragile — lecon du bug
                     AQ de TASK-1693 : « viser le MARQUEUR du rail, pas sa
                     chaine de classes, qui cassait des qu'un attribut etait
                     ajoute ». Meme idiome que `data-nav-badge-*`, deja ici.
                     `key` n'est renseigne que sur la messagerie aujourd'hui ;
                     les autres entrees ne portent donc pas le marqueur, et
                     c'est sans consequence : il n'y a rien a mesurer ou il n'y
                     a pas de clef. --}}
                <a href="{{ $item['url'] }}"
                   @isset($item['key'])
                       data-side-nav-item="{{ $item['key'] }}"
                       data-side-nav-active="{{ $active ? '1' : '0' }}"
                   @endisset
                   class="group relative flex w-full shrink-0 flex-col items-center px-1 py-0.5 text-[9px] font-medium leading-none transition {{ $itemTextClass }}"
                   title="{{ $item['label'] }}">
                    <span class="relative flex h-8 w-8 items-center justify-center rounded-lg transition {{ $iconClass }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="{{ $item['icon'] }}" />
                        </svg>
                        @if(($item['badge'] ?? 0) > 0)
                            {{-- TASK-1373 — `data-nav-badge-{cle}` porte la valeur BRUTE.
                                 Le texte visible, lui, est plafonne a « 9+ » : l'asserter
                                 reviendrait a tester le plafond, pas le compte. Et un
                                 `assertSee('3')` nu passerait pour n'importe quel « 3 » de
                                 la page. L'attribut est la seule mesure honnete des deux. --}}
                            <span @if(isset($item['key'])) data-nav-badge-{{ $item['key'] }}="{{ $item['badge'] }}" @endif
                                  class="absolute -right-1 -top-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-red-500 px-1 text-[8px] font-bold leading-none text-white ring-2 ring-[var(--bp-surface)]">
                                {{ $item['badge'] > 9 ? '9+' : $item['badge'] }}
                            </span>
                        @endif
                        @if(($item['key'] ?? null) === 'messages')
                            {{-- TASK-1847 — point de montage TOUJOURS present, cache par
                                 defaut : meme idiome que `data-realtime-badge-mount=
                                 "notifications-rail"` (TASK-1843). `messages-unread-
                                 badge-realtime.js` (pilote Reverb, OFF par defaut) l'utilise
                                 pour mettre a jour le badge de MESSAGES non lus sans
                                 recharger la page. Le rendu serveur ci-dessus reste
                                 INCHANGE — ce `<span>` ne porte jamais `data-nav-badge-
                                 messages` tant que le JS n'a pas agi. --}}
                            <span data-realtime-badge-mount="messages-rail"
                                  style="display:none"
                                  aria-hidden="true"
                                  class="absolute -right-1 -top-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-red-500 px-1 text-[8px] font-bold leading-none text-white ring-2 ring-[var(--bp-surface)]"></span>
                        @endif
                    </span>
                    <span class="mt-0.5 leading-none">{{ $item['label'] }}</span>
                    @if($active)
                        <span class="absolute right-0 top-1/2 h-6 w-0.5 -translate-y-1/2 rounded-l-full {{ $activeIndicatorClass }}"></span>
                    @endif
                </a>
            @endforeach
        </nav>

        {{-- shrink-0 : ce bloc ne se comprime jamais. Les deux réglages et
             surtout l'avatar restent visibles quel que soit le nombre d'entrées
             au-dessus — c'est la nav qui défile, pas le bas du rail. --}}
        <div class="mt-2 flex shrink-0 flex-col items-center gap-1.5 border-t border-[var(--bp-border)] pt-2">
            @auth
                {{-- TASK-1411 — Notifications vit dans la zone BASSE du rail, avec les
                     reglages et l'avatar : c'est un signal personnel, pas une entree
                     de navigation metier. L'item a ete RETIRE de $items (aucune
                     duplication). Tout ce que TASK-1373 mesure est preserve a
                     l'identique : `data-nav-badge-notifications` porte la valeur
                     BRUTE, le texte visible est plafonne a « 9+ », et l'attribut
                     disparait a zero. `active` porte les DEUX noms de route, comme
                     avant : 'notifications' ne matche pas
                     'organization.notifications.index'. --}}
                @php
                    $notificationsActive = $isActive(['active' => ['notifications', 'organization.notifications']]);
                @endphp
                <a href="{{ $routeUrl('notifications.index', 'organization.notifications.index') }}"
                   data-side-nav-notifications
                   class="group relative flex w-full shrink-0 flex-col items-center px-1 py-0.5 text-[9px] font-medium leading-none transition {{ $notificationsActive ? 'text-[var(--bp-primary)]' : 'text-[var(--bp-muted)] hover:text-[var(--bp-text)]' }}"
                   title="{{ __('navigation.notifications_hint') }}"
                   aria-label="{{ __('navigation.notifications') }}"
                   @if($notificationsActive) aria-current="page" @endif>
                    <span class="relative flex h-8 w-8 items-center justify-center rounded-lg transition {{ $notificationsActive ? 'bg-[color-mix(in_srgb,var(--bp-primary)_14%,transparent)] text-[var(--bp-primary)] shadow-sm' : 'bg-transparent group-hover:bg-[var(--bp-panel)] group-hover:shadow-sm' }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="{{ config('navigation_icons.notifications') }}" />
                        </svg>
                        @if($unreadNotificationsCount > 0)
                            <span data-nav-badge-notifications="{{ $unreadNotificationsCount }}"
                                  class="absolute -right-1 -top-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-red-500 px-1 text-[8px] font-bold leading-none text-white ring-2 ring-[var(--bp-surface)]">
                                {{ $unreadNotificationsCount > 9 ? '9+' : $unreadNotificationsCount }}
                            </span>
                        @endif
                        {{-- TASK-1843 — point de montage TOUJOURS present, cache par
                             defaut : `notifications-badge-realtime.js` (pilote Reverb,
                             OFF par defaut) l'utilise pour mettre a jour le badge sans
                             recharger la page. Le rendu serveur ci-dessus reste
                             INCHANGE — ce `<span>` ne porte jamais
                             `data-nav-badge-notifications` tant que le JS n'a pas agi,
                             ce qui laisse intactes les assertions existantes
                             (TASK-1373/1374/1411) sur l'absence de cet attribut a zero. --}}
                        {{-- `style="display:none"` et non l'attribut `hidden` : ce
                             `<span>` porte aussi `flex` (meme specificite CSS que la
                             regle UA `[hidden]`), qui l'aurait sinon gagnee sur
                             certains ordres de build Tailwind. Un style EN LIGNE n'a
                             pas ce probleme. --}}
                        <span data-realtime-badge-mount="notifications-rail"
                              style="display:none"
                              aria-hidden="true"
                              class="absolute -right-1 -top-1 flex h-3.5 min-w-3.5 items-center justify-center rounded-full bg-red-500 px-1 text-[8px] font-bold leading-none text-white ring-2 ring-[var(--bp-surface)]"></span>
                    </span>
                    <span class="mt-0.5 leading-none">{{ __('navigation.notifications') }}</span>
                    @if($notificationsActive)
                        <span class="absolute right-0 top-1/2 h-6 w-0.5 -translate-y-1/2 rounded-l-full bg-[var(--bp-primary)]"></span>
                    @endif
                </a>
            @endauth

            <button type="button" @click="$store.visualTheme.next()" class="flex w-9 flex-col items-center rounded-lg border border-[var(--bp-border)] bg-[var(--bp-panel)] px-0.5 py-0.5 text-[7px] font-semibold uppercase tracking-wide text-[var(--bp-muted)] shadow-sm transition hover:text-[var(--bp-text)]" aria-label="{{ __('navigation.change_theme') }}">
                <span class="h-1.5 w-1.5 rounded-full bg-[var(--bp-primary)] ring-2 ring-[var(--bp-surface-soft)]" aria-hidden="true"></span>
                <span class="mt-0.5 leading-none" x-text="$store.visualTheme.label()">Sable</span>
            </button>

            <button type="button" @click="$store.darkMode.toggle()" class="flex h-7 w-7 items-center justify-center rounded-lg border border-[var(--bp-border)] bg-[var(--bp-panel)] text-[var(--bp-muted)] shadow-sm transition hover:text-[var(--bp-text)]" aria-label="{{ __('navigation.toggle_display_mode') }}">
                <svg class="h-3 w-3 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 1012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                <svg class="hidden h-3 w-3 dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </button>

            @auth
                <x-dropdown align="left-up" width="w-64" contentClasses="py-2 bg-white dark:bg-gray-800">
                    <x-slot name="trigger">
                        <button class="relative flex h-9 w-9 items-center justify-center rounded-full ring-2 ring-white transition hover:scale-105 dark:ring-gray-800" aria-label="{{ __('navigation.user_menu') }}">
                            <img src="{{ Auth::user()->avatar_url }}" class="h-8 w-8 rounded-full object-cover" alt="{{ Auth::user()->full_name }}">
                            {{-- TASK-1694 bug AF — la pastille de l'avatar, signalee par
                                 Cyril le 24/10 : elle survivait a la desactivation du bug AE.

                                 Et elle portait un SECOND defaut, pire : elle ne lisait PAS
                                 `is_available`. Elle etait verte en dur, quelle que soit la
                                 disponibilite reelle — un indicateur qui ne mesure rien, pose
                                 a cote d'une bascule qui, elle, dit la verite. Les deux se
                                 contredisaient a l'ecran.

                                 Elle suit desormais la meme valeur et les memes couleurs que
                                 la bascule du menu, juste en dessous. --}}
                            @if(availabilityIsShown())
                                <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full border-2 border-[var(--bp-surface)] {{ Auth::user()->is_available ? 'bg-emerald-500' : 'bg-gray-400 dark:bg-gray-500' }}"
                                      data-availability-dot="{{ Auth::user()->is_available ? 'available' : 'unavailable' }}"></span>
                            @endif
                        </button>
                    </x-slot>
                    <x-slot name="content">
                        {{-- TASK-1910 C9 — le contenu du menu vit dans UN composant,
                             partage avec les homepages personnalisees. --}}
                        <x-menu-utilisateur variant="rail" />
                    </x-slot>
                </x-dropdown>
            @else
                <a href="{{ $routeUrl('login', 'organization.login') }}" class="flex h-11 w-11 items-center justify-center rounded-2xl bg-[var(--bp-primary)] text-white shadow-sm transition hover:bg-[var(--bp-primary-deep)]" aria-label="{{ __('navigation.login') }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
                </a>
            @endauth
        </div>
    </div>
</aside>
