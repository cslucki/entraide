@props(['showInternalNavigation' => true, 'unreadNotifications' => null])
@inject('_aiGate', 'App\\Support\\Ai\\AiSurfaceGate')

@php
    $routeName = request()->route()?->getName() ?? '';
    // TASK-1698 — le repli que ce fichier n'avait pas.
    //
    // `$routeUrl()` ne borne que si `$organizationRouteParam` est renseigne.
    // Il ne l'etait QUE par le parametre d'URL : sur toute page sans prefixe
    // (`/profile/edit`, `/verify-email`, `/dashboard`…), les **20** liens de
    // cette barre qui passent par le helper rendaient l'URL GLOBALE — et
    // `ResolveUrlOrganization` lie alors l'Organization PAR DEFAUT.
    //
    // Le helper n'etait donc pas mal employe : son ENTREE etait vide. C'est
    // pourquoi convertir trois liens de plus n'avait rien change avant cette
    // ligne.
    //
    // `app-side-nav` porte ce repli depuis toujours (sa ligne 9). On l'aligne,
    // avec une difference ASSUMEE : le rail prefere l'Organization que la
    // personne ADMINISTRE (`$adminOrganization`), cette barre prend celle dont
    // elle est MEMBRE — c'est deja l'expression qu'elle utilise plus bas pour
    // les notifications (T1374). Un administrateur d'une autre Organization
    // verra donc deux cibles differentes entre le rail et la barre : ecart
    // connu, hors de ce correctif.
    $organizationRouteParam = request()->route('organization')
        ?: (auth()->check() ? auth()->user()?->organization?->slug : null);

    // TASK-1374 — le Centre doit etre atteignable sur mobile.
    //
    // Le rail est `hidden md:flex` : sans cette entree, un membre qui recoit une
    // invitation sur telephone ne voit rien et ne peut rien ouvrir. La recette a
    // mesure zero lien visible a 390px.
    //
    // MEME expression d'Organization que `app-side-nav` et
    // `NotificationCenterController` : sur la route non prefixee, l'Organization
    // « courante » est celle par defaut de la plateforme, et trois surfaces qui
    // divergeraient se contrediraient.
    $notificationsOrganization = auth()->check()
        ? (auth()->user()->organization ?? currentOrganization())
        : null;
    // TASK-1813 correctif 03 — voir `app-side-nav` : le layout calcule, les
    // surfaces recoivent. Repli d'origine intact, pour le layout invite qui
    // ne passe rien.
    $mobileUnreadNotifications = $unreadNotifications ?? ($notificationsOrganization
        ? auth()->user()->unreadNotificationsCount((string) $notificationsOrganization->id)
        : 0);
    $canSeeFlux = auth()->check() && auth()->user()->can('create', \App\Models\FeedPost::class);

    // TASK-1725 (demande Cyril, 29/10) — l'Organization qui decide si l'entree
    // « Mon profil IA » parait.
    //
    // La garde suit la MEME precedence que `$organizationRouteParam` ci-dessus,
    // donc que la destination du lien : le parametre d'URL s'il existe, sinon
    // l'Organization du MEMBRE.
    //
    // Et jamais `currentOrganization()` en premier : sur une route non prefixee
    // elle rend l'Organization PAR DEFAUT de la plateforme — le commentaire de
    // `$notificationsOrganization` juste au-dessus le dit deja pour le badge.
    // La garde jugerait « main » pendant que le lien pointe vers le tenant du
    // membre, et l'entree disparaitrait pour quelqu'un dont l'IA est allumee.
    // Mesure faite sur le rail : c'est exactement ce qui s'est produit.
    $aiMenuOrganization = request()->route('organization')
        ? currentOrganization()
        : (auth()->check() ? (auth()->user()->organization ?? currentOrganization()) : null);

    // TASK-1725 (demande Cyril, 29/10) — le selecteur FR/EN suit le drapeau
    // « site multilingue ». MEME Organization que la garde IA ci-dessus, donc
    // meme precedence que les liens de cette barre.
    //
    // Cyril a demande explicitement les versions bureau ET mobile : un reglage
    // nomme « site multilingue » qui ne vaudrait que sur certaines tailles
    // d'ecran serait un piege a recette — le selecteur aurait disparu du rail et
    // survecu ici, pour la meme Organization.
    //
    // `?? false` comme le defaut de la colonne : deux replis opposes entre la
    // base et la vue finiraient par se contredire.
    $multilingue = (bool) ($aiMenuOrganization?->multilingual_enabled ?? false);

    if (! $organizationRouteParam && request()->routeIs('organization.*') && isset($currentOrganization)) {
        $organizationRouteParam = $currentOrganization;
    }

    $routeUrl = function (string $rootRoute, ?string $organizationRoute = null, array $params = []) use ($organizationRouteParam): string {
        if ($organizationRouteParam && $organizationRoute && Route::has($organizationRoute)) {
            return route($organizationRoute, ['organization' => $organizationRouteParam] + $params);
        }

        return route($rootRoute, $params);
    };
    $bugReportUrl = $routeUrl('bug-reports.index', 'organization.bug-reports.index');

    $levelOneTitles = [
        'home' => __('navigation.home'),
        'organization.home' => __('navigation.home'),
        'explorer' => __('navigation.exchanges'),
        'organization.explorer' => __('navigation.exchanges'),
        'boucles.index' => __('navigation.loops'),
        'loops.index' => __('navigation.loops'),
        'organization.loops.index' => __('navigation.loops'),
        // TASK-1885 C8 (demande Cyril, 22/11) — « Flux - <Organisation> ».
        'organization.flux' => currentOrganization() ? __('feed.title_with_org', ['org' => currentOrganization()->name]) : __('navigation.feed'),
        'flux' => currentOrganization() ? __('feed.title_with_org', ['org' => currentOrganization()->name]) : __('navigation.feed'),
        'organization.flux.create' => __('navigation.new_announcement'),
        'blog.index' => __('navigation.blog'),
        'organization.blog.index' => __('navigation.blog'),
        'mentions-legales' => __('navigation.legal_notices'),
        'dashboard' => __('navigation.dashboard'),
        'organization.dashboard' => __('navigation.dashboard'),
        'login' => __('navigation.login'),
        'organization.login' => __('navigation.login'),
    ];

    $isLevelOne = array_key_exists($routeName, $levelOneTitles);
    $routeTitle = null;

    if (! $isLevelOne) {
        if (request()->routeIs('dashboard.services', 'organization.dashboard.services')) {
            $routeTitle = __('dashboard.my_services_page_title');
        } elseif (request()->routeIs('dashboard.requests', 'organization.dashboard.requests')) {
            $routeTitle = __('dashboard.my_requests_page_title');
        } elseif (request()->routeIs('dashboard.services.detail', 'organization.dashboard.services.detail')) {
            // TASK-1935 P24 — la page vers laquelle le retour ramene, comme sur ordinateur.
            $routeTitle = __('dashboard.my_services_page_title');
        } elseif (request()->routeIs('dashboard.requests.detail', 'organization.dashboard.requests.detail')) {
            // TASK-1935 P24 — la page vers laquelle le retour ramene, comme sur ordinateur.
            $routeTitle = __('dashboard.my_requests_page_title');
        } elseif (request()->routeIs('services.show', 'organization.services.show')) {
            // TASK-1935 P7 (suite) — « Entraide », comme pour une demande.
            $routeTitle = __('navigation.exchanges');
        } elseif (request()->routeIs('services.create', 'organization.services.create')) {
            $routeTitle = __('marketplace.service_create_heading');
        } elseif (request()->routeIs('services.edit', 'organization.services.edit')) {
            $routeTitle = __('services.edit.heading');
        } elseif (request()->routeIs('requests.show', 'organization.requests.show')) {
            // TASK-1935 P7 — « Entraide », la page vers laquelle le retour ramene.
            $routeTitle = __('navigation.exchanges');
        } elseif (request()->routeIs('requests.create', 'organization.requests.create')) {
            $routeTitle = __('navigation.make_request', ['request' => __('navigation.services')]);
        } elseif (request()->routeIs('requests.edit', 'organization.requests.edit')) {
            $routeTitle = __('requests.edit.heading');
        } elseif (request()->routeIs('blog.show', 'organization.blog.show')) {
            $routeTitle = request()->route('post')?->title;
        } elseif (request()->routeIs('blog.create', 'organization.blog.create')) {
            $routeTitle = __('navigation.write_article');
        } elseif (request()->routeIs('blog.edit', 'organization.blog.edit')) {
            $routeTitle = __('navigation.edit_article');
        } elseif (request()->routeIs('blog.my-posts', 'organization.blog.my-posts')) {
            $routeTitle = __('navigation.my_articles');
        } elseif (request()->routeIs('profile.show', 'organization.profile.show')) {
            // `name` porte le nom de FAMILLE depuis TASK-1399 ; c'est `fullName`
            // que le produit affiche. Lire la colonne brute donnait « Okafor »
            // la ou le reste de la page dit « Sam Okafor ».
            $routeTitle = request()->route('user')?->fullName;
        } elseif (request()->routeIs('profile.edit', 'organization.profile.edit')) {
            $routeTitle = __('navigation.settings');
        } elseif (request()->routeIs('loops.show', 'organization.loops.show')) {
            $routeTitle = request()->route('loop')?->name;
        } elseif (request()->routeIs('loops.create', 'organization.loops.create')) {
            $routeTitle = __('navigation.create_loop');
        } elseif (request()->routeIs('loops.latest-messages', 'organization.loops.latest-messages')) {
            // TASK-1801 correctif 07 (demande de Cyril) — « Boucles », pas
            // le repli « BouclePro » : cette route n'etait ni dans
            // `$levelOneTitles` ni dans cette chaine, donc `$routeTitle`
            // restait `null` et `$displayTitle` retombait sur
            // `config('app.name')`. La fleche de retour, elle, existait
            // deja (chaine `loops.*`/`organization.loops.*` plus bas) : on
            // ne touche qu'au TITRE.
            $routeTitle = __('navigation.loops');
        } elseif (request()->routeIs('messages.*', 'organization.messages.*')) {
            $routeTitle = __('navigation.messages');
        } elseif (request()->routeIs('points.*', 'organization.points.*')) {
            $routeTitle = __('navigation.points_history');
        } elseif (request()->routeIs('favorites.*', 'organization.favorites.*')) {
            $routeTitle = __('navigation.favorites');
        } elseif (request()->routeIs('bug-reports.*', 'organization.bug-reports.*')) {
            $routeTitle = __('navigation.reported_bugs');
        }
    }

    // TASK-1707 M5 — « BouclePro » au lieu d'un retour.
    //
    // Cyril, captures a l'appui : « Sur Dossiers et Agenda, la barre haute
    // affiche BouclePro. Un simple ‹ renvoyant vers la homepage, comme sur les
    // autres ecrans. »
    //
    // Ces deux routes ne figurent ni dans `$levelOneTitles` ni dans la chaine
    // des `$routeTitle` : le repli terminal `config('app.name')` s'appliquait,
    // et aucune branche ne leur donnait de `$backHref`. La barre n'etait donc
    // ni un titre ni une navigation — juste le nom de la plateforme.
    //
    // Ces deux pages portent DEJA leur propre `<h1>` (« Documents »,
    // « Agenda »), a tous les calibres. Y remettre un titre dans la barre
    // creerait le doublon que M6 demande justement de supprimer sur le Blog.
    // La barre ne porte donc ici QUE la fleche — ce que demande le « juste
    // un ‹ ».
    $titrePorteParLaPage = request()->routeIs(
        'organization.dossiers.index',
        'events.agenda',
        'organization.events.agenda',
        // TASK-1707 — les deux pages de detail d'un Dossier. Leur retour va a
        // l'INDEX et non a l'accueil, d'ou la separation des deux listes
        // ci-dessous.
        //
        // `edit` porte son propre `<h1>` (« Modifier le dossier »).
        //
        // `show` n'en porte pas, et la barre ne le titre pourtant PAS — c'est
        // delibere, et c'est une correction de mon premier jet. Titrer cette
        // page obligeait a CHARGER le Dossier ici, or `dossiers.show` rend
        // aussi la page d'acces refuse, sur la MEME route. Le controleur dit
        // en clair ce que cela casse : « La vue ne recoit PAS `$dossier` :
        // elle ne peut donc rien divulguer de ce qui a ete demande, et
        // `driveSurface()` n'est jamais atteint, donc rien du Dossier n'est
        // meme charge pour l'ecran. » Ma branche affichait son nom a qui on
        // venait de refuser l'acces ; les deux gardes de TASK-1145 ont rougi.
        //
        // Le nom du Dossier reste visible dans le CORPS de la page
        // (`dossiers/show.blade.php:395`), ou il n'est rendu que pour qui y a
        // droit. C'est la bonne place : l'autorisation appartient a la vue que
        // le controleur choisit, pas a une barre commune a toutes les pages.
        'organization.dossiers.show',
        'organization.dossiers.edit',
    );

    $displayTitle = $titrePorteParLaPage
        ? null
        : ($levelOneTitles[$routeName] ?? ($routeTitle ?: ($title ?? config('app.name'))));
    $backHref = null;

    if (! $isLevelOne) {
        if (request()->routeIs('dashboard.services.detail', 'organization.dashboard.services.detail')) {
            $backHref = $routeUrl('dashboard.services', 'organization.dashboard.services');
        } elseif (request()->routeIs('dashboard.requests.detail', 'organization.dashboard.requests.detail')) {
            $backHref = $routeUrl('dashboard.requests', 'organization.dashboard.requests');
        } elseif (request()->routeIs('dashboard.services', 'dashboard.requests', 'organization.dashboard.services', 'organization.dashboard.requests')) {
            $backHref = $routeUrl('dashboard', 'organization.dashboard');
        } elseif (request()->routeIs('services.*', 'requests.*', 'organization.services.*', 'organization.requests.*')) {
            $tab = request()->routeIs('services.*', 'organization.services.*') ? 'services' : 'requests';
            $backHref = $routeUrl('explorer', 'organization.explorer').'?tab='.$tab;
        } elseif (request()->routeIs('blog.*', 'organization.blog.*')) {
            $backHref = $routeUrl('blog.index', 'organization.blog.index');
        } elseif (request()->routeIs('loops.*', 'organization.loops.*')) {
            $_org = app()->bound('current_organization') ? app('current_organization') : null;
            if ($_org && $_org->isMonoLoop()) {
                $backHref = auth()->check() ? $routeUrl('home', 'organization.home') : route('home');
            } else {
                // TASK-1281 : la route courte resout l'Organization par
                // defaut — depuis /org/{slug}/loops/... le retour renvoyait
                // vers les Boucles d'une autre Organization.
                $backHref = auth()->check() && Route::has('loops.index') ? $routeUrl('loops.index', 'organization.loops.index') : route('boucles.index');
            }
        } elseif (request()->routeIs('messages.show', 'organization.messages.show')) {
            // TASK-1693 bug AQ — depuis une conversation, le retour mene a la
            // LISTE des conversations, pas au tableau de bord.
            //
            // La conversation est le second niveau de la Messagerie : renvoyer
            // au tableau de bord sautait un cran, et c'est ce qui rendait
            // indispensable la seconde fleche posee dans l'en-tete du fil.
            // Une seule fleche desormais, celle de la barre du haut, et elle
            // remonte d'UN niveau.
            $backHref = $routeUrl('messages.index', 'organization.messages.index');
            // TASK-1935 P26 — la liste restreinte a une annonce le reste au retour.
            if (\Illuminate\Support\Str::isUuid((string) request()->query('annonce'))) {
                $backHref .= '?annonce='.request()->query('annonce');
            }
        } elseif (request()->routeIs('messages.*', 'points.*', 'favorites.*', 'profile.*', 'invitations.*', 'agent-ia.*', 'organization.messages.*', 'organization.points.*', 'organization.favorites.*', 'organization.profile.*', 'organization.invitations.*', 'organization.agent-ia.*')) {
            $backHref = auth()->check() ? $routeUrl('dashboard', 'organization.dashboard') : route('home');
        } elseif (request()->routeIs('bug-reports.*', 'organization.bug-reports.*')) {
            $backHref = $routeUrl('home', 'organization.home');
        } elseif (request()->routeIs('dossiers.show', 'dossiers.edit', 'organization.dossiers.show', 'organization.dossiers.edit')) {
            // Un cran, pas deux : depuis un Dossier on remonte a la liste des
            // Dossiers, et c'est de la liste que l'on rejoint l'accueil (M5).
            // La route n'existe QUE bornee a l'Organization, donc pas de
            // `$routeUrl()` ici : son repli vers la route courte leverait.
            $backHref = $organizationRouteParam && Route::has('organization.dossiers.index')
                ? route('organization.dossiers.index', ['organization' => $organizationRouteParam])
                : null;
        }
    }

    // Pose APRES la chaine ci-dessus, et hors du `! $isLevelOne` : la fleche
    // doit exister meme sur une route de niveau un.
    // TASK-1707 M6 — le Blog garde SON titre dans la barre (c'est l'unique
    // occurrence desormais : le `<h1>` de la page ne se rend plus qu'a partir
    // de `md`, la ou cette barre disparait) et gagne le meme retour.
    //
    // D'ou la separation des deux predicats : « la page porte le titre » et
    // « la barre mene a l'accueil » ne sont pas la meme chose.
    $retourVersAccueil = request()->routeIs(
        'organization.dossiers.index',
        'events.agenda',
        'organization.events.agenda',
        'blog.index',
        'organization.blog.index',
    );

    if ($retourVersAccueil) {
        $backHref = auth()->check() ? $routeUrl('home', 'organization.home') : route('home');
    }

    // TASK-1782 — le tableau de bord gagne sa fleche de retour.
    //
    // `dashboard` et `organization.dashboard` figurent tous deux dans
    // `$levelOneTitles` : `$isLevelOne` vaut donc vrai, la chaine ci-dessus est
    // sautee, et aucune branche ne leur donnait de `$backHref`. Meme cause que
    // les Dossiers et l'Agenda en TASK-1707 M5, meme remede — hors du garde.
    //
    // La destination vient de `accueilDuCompteAuthentifie()`, et NON de
    // `$routeUrl('home', 'organization.home')` comme la branche voisine. La
    // raison est le defaut mesure en TASK-1281 : `$routeUrl()` lit le PREFIXE
    // DE LA ROUTE, et `/dashboard` — la route courte — n'en porte aucun. Son
    // repli resout l'Organization par DEFAUT, et un membre d'OFSH venu de
    // `/dashboard` serait renvoye chez un autre tenant. L'identite
    // authentifiee, elle, ne se trompe pas de locataire.
    //
    // Le repli `?: route('home')` couvre les quatre refus du helper : sans lui,
    // un superadmin ou un membre de l'Organization par defaut perdrait la
    // fleche que cette TASK vient d'ajouter.
    //
    // Ce composant est `md:hidden` : le retour desktop ne passe pas par ici et
    // reste donc intact.
    if (request()->routeIs('dashboard', 'organization.dashboard')) {
        $backHref = accueilDuCompteAuthentifie() ?: route('home');
    }
@endphp

{{-- TASK-1625 — CAUSE RACINE du menu Avatar masque.

     Le panneau du menu est `absolute z-50` (`components/dropdown.blade.php`),
     mais ce `<header>` est `fixed` AVEC un `z-index` : il ouvre donc un
     CONTEXTE D'EMPILEMENT, et le 50 du panneau ne vaut plus qu'entre freres
     du header. Face au reste de la page, tout le menu peint a la couche du
     header. Passaient donc AU-DESSUS de lui : le FAB « + » (z-50), le FAB IA,
     les toasts (z-50), et meme la barre basse — a z-40 egal, elle est montee
     APRES dans le DOM (`layouts/app.blade.php:198` puis `:199`).

     Monter un z-index enorme sur le panneau n'y aurait rien change : un
     enfant ne sort pas du contexte de son parent. Ce qui doit monter, c'est
     LE HEADER.

     Mais pas en permanence : a `z-[60]` fixe, il passerait aussi devant les
     vraies modales `fixed inset-0 z-50`. Il ne monte donc QUE pendant que son
     menu est ouvert, et redescend a la fermeture. Il reste sous les dialogues
     `z-[70]` du depot, comme demande. --}}
<header x-data="{ menuOuvert: false }"
        @dropdown-open-changed="menuOuvert = $event.detail.open"
        :class="menuOuvert ? 'z-[60]' : 'z-40'"
        class="md:hidden fixed top-0 inset-x-0 z-40 bg-white dark:bg-gray-900 border-b border-gray-200 dark:border-gray-700 pt-[env(safe-area-inset-top)]">
    <div class="flex items-center justify-between h-14 px-4 gap-3">
        <div class="flex min-w-0 items-center gap-3">
            @if(request()->routeIs('login', 'organization.login'))
            {{-- TASK-1605 — meme regle que partout : la marque reste dans
                 l'Organization de l'URL. Ce bloc n'est rendu que sur la route de
                 connexion (garde ci-dessus) ; ailleurs la barre affiche un bouton
                 retour. --}}
            <a href="{{ organizationScopedUrl('home', 'organization.home') }}" class="flex items-center gap-2 min-w-0" aria-label="{{ __('navigation.home') }} {{ $brandOrganizationName ?? config('app.name') }}">
                <img src="{{ $brandLogoUrl }}" alt="" class="h-9 w-9 shrink-0">
                <span class="truncate text-base font-bold text-gray-900 dark:text-gray-100">{{ $brandOrganizationName ?? config('app.name') }}</span>
            </a>
            @elseif($backHref)
            {{-- TASK-1693 bug AQ — `data-bp-topbar-back` porte la DESTINATION.
                 Sans lui, une assertion ne peut que chercher l'adresse quelque
                 part dans la page : elle y figure aussi via le rail et les
                 liens de la liste, donc elle resterait verte avec une fleche
                 pointant ailleurs. Mon premier test faisait exactement cela. --}}
            <a href="{{ $backHref }}" data-bp-topbar-back="{{ $backHref }}" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600 hover:bg-indigo-100 dark:bg-indigo-950 dark:text-indigo-300 dark:hover:bg-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900" aria-label="{{ __('ui.back') }}">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </a>
            @endif
            @if(filled($displayTitle) && ! request()->routeIs('login', 'organization.login'))
            <h1 class="truncate text-lg font-semibold text-gray-900 dark:text-gray-100 tracking-tight">{{ $displayTitle }}</h1>
            @endif
        </div>
        <div class="flex items-center gap-2.5">
             @if(auth()->check() && $showInternalNavigation)
             {{-- TASK-1725 — selecteur FR/EN sous le drapeau « site multilingue ». --}}
             @if($multilingue)
             <div class="flex shrink-0 items-center gap-0.5 rounded-full bg-gray-100 dark:bg-gray-800 px-1 py-0.5 text-[9px] font-bold uppercase tracking-wide ring-1 ring-gray-200 dark:ring-gray-700" aria-label="{{ __('navigation.language_switcher') }}">
                 @foreach(['en' => 'EN', 'fr' => 'FR'] as $locale => $label)
                      <form method="POST" action="{{ route('locale.switch', ['locale' => $locale]) }}" onsubmit="this.redirect_to.value = window.location.href">
                          @csrf
                          <input type="hidden" name="redirect_to" value="">
                          <button type="submit"
                             class="rounded-full px-1.5 py-0.5 transition {{ app()->getLocale() === $locale ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}"
                             aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">
                             {{ $label }}
                         </button>
                     </form>
                 @endforeach
             </div>
             @endif
             <button type="button" @click="$store.darkMode.toggle()" class="w-9 h-9 shrink-0 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-600 dark:text-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900" aria-label="{{ __('navigation.toggle_display_mode') }}">
                <svg class="block w-5 h-5 dark:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                <svg class="hidden w-5 h-5 dark:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </button>

            {{-- TASK-1625 — les Notifications passent au premier rang.

                 Elles etaient a DEUX taps, derriere l'avatar. La route et le
                 compteur existent deja tous les deux : `$mobileUnreadNotifications`
                 est calcule en tete de ce fichier depuis TASK-1374, avec la
                 MEME expression d'Organization que le rail et le controleur.
                 Aucun backend n'est ajoute. --}}
            <a href="{{ $organizationRouteParam && Route::has('organization.notifications.index') ? route('organization.notifications.index', ['organization' => $organizationRouteParam]) : route('notifications.index') }}"
               data-mobile-topbar-notifications
               class="relative w-9 h-9 shrink-0 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-600 dark:text-gray-200 transition-colors hover:text-gray-900 dark:hover:text-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900"
               aria-label="{{ __('navigation.notifications') }}"
               title="{{ __('navigation.notifications') }}">
                <svg class="block w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="{{ config('navigation_icons.notifications') }}" />
                </svg>
                @if($mobileUnreadNotifications > 0)
                <span data-mobile-topbar-notifications-unread="{{ $mobileUnreadNotifications }}"
                      class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-bold leading-none text-white ring-2 ring-white dark:ring-gray-900">
                    {{ $mobileUnreadNotifications > 9 ? '9+' : $mobileUnreadNotifications }}
                </span>
                @endif
                {{-- TASK-1843 — meme point de montage que le rail (`app-side-nav`),
                     voir son commentaire : rendu serveur ci-dessus INCHANGE, JS
                     additif et OFF par defaut. `style="display:none"` plutot que
                     l'attribut `hidden`, pour la meme raison de specificite CSS
                     face a `flex`. --}}
                <span data-realtime-badge-mount="notifications-mobile"
                      style="display:none"
                      aria-hidden="true"
                      class="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-[9px] font-bold leading-none text-white ring-2 ring-white dark:ring-gray-900"></span>
            </a>

            <x-dropdown align="right" width="w-72" contentClasses="py-2 bg-white dark:bg-gray-800">
                <x-slot name="trigger">
                    <button class="flex items-center gap-1 rounded-full focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900" aria-label="{{ __('navigation.open_user_menu') }}">
                        <img src="{{ auth()->user()->avatar_url }}" class="w-9 h-9 rounded-full border-2 border-indigo-300 dark:border-indigo-700 object-cover" alt="{{ auth()->user()->full_name }}">
                        <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-400" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </button>
                </x-slot>

                <x-slot name="content">
                    <div class="px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                        {{-- TASK-1625 — le solde de points a ete retire d'ici :
                             il menait a la MEME page que « Mes points », trois
                             lignes plus bas. Deux chemins vers une seule
                             destination font hesiter au lieu d'aider. --}}
                        <div class="text-sm font-semibold text-gray-900 dark:text-gray-100 truncate">{{ auth()->user()->full_name }}</div>
                    </div>

                    <a href="{{ $routeUrl('dashboard', 'organization.dashboard') }}" class="block w-full px-4 py-2 text-start text-sm font-semibold leading-5 text-sky-700 transition duration-150 ease-in-out hover:bg-sky-50 focus:bg-sky-50 focus:outline-none dark:text-sky-300 dark:hover:bg-sky-950/40 dark:focus:bg-sky-950/40">
                        {{ __('navigation.dashboard') }}
                    </a>
                    {{-- TASK-1625 — Flux a quitte ce menu : il a son onglet dans la
                         barre basse, sous le pouce. Le garder ici doublait une
                         destination deja permanente a l'ecran. --}}
                    {{-- TASK-1694 bug AE — meme bascule que le rail gauche, meme garde.
                         Deux copies du meme geste : les oublier a moitie laisserait la
                         fonctionnalite vivante sur smartphone. --}}
                    @if(availabilityIsShown())
                    <form method="POST" action="{{ $routeUrl('profile.availability', 'organization.profile.availability') }}"
                          data-availability-toggle>
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="block w-full px-4 py-2 text-start text-sm font-semibold leading-5 transition duration-150 ease-in-out focus:outline-none {{ auth()->user()->is_available ? 'text-emerald-700 hover:bg-emerald-50 focus:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950/40 dark:focus:bg-emerald-950/40' : 'text-gray-600 hover:bg-gray-100 focus:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700 dark:focus:bg-gray-700' }}">
                            <span class="mr-2 inline-block h-2 w-2 rounded-full align-middle {{ auth()->user()->is_available ? 'bg-emerald-500' : 'bg-gray-400 dark:bg-gray-500' }}"></span>
                            {{ auth()->user()->is_available ? __('dashboard.available') : __('dashboard.unavailable') }}
                        </button>
                    </form>
                    @endif
                    <x-dropdown-link :href="$organizationRouteParam ? route('organization.profile.show', ['organization' => $organizationRouteParam, 'user' => auth()->user()->profileRouteKey()]) : route('profile.show', auth()->user()->profileRouteKey())">{{ __('navigation.profile') }}</x-dropdown-link>
                    {{-- TASK-1725 — l'autorite UNIQUE, pas le seul choix produit.
                         `ai_profiles_enabled` seul ignorait l'interrupteur maitre
                         « Activer les fonctions IA » : l'entree restait au menu d'une
                         Organization dont l'IA est eteinte, et menait a un assistant
                         que le serveur refuse. Meme defaut qu'en TASK-1693 bug AF. --}}
                    @if($_aiGate->memberAgentAvailableFor($aiMenuOrganization))
                    <x-dropdown-link :href="$routeUrl('agent-ia.wizard', 'organization.agent-ia.wizard')" data-topbar-ai-wizard>{{ __('navigation.ai_profile') }}</x-dropdown-link>
                    @endif
                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                    {{-- TASK-1625 — Notifications a quitte ce menu : la cloche du
                         header, avec son badge, la rend accessible en UN tap au
                         lieu de deux. Le compteur `$mobileUnreadNotifications`
                         reste calcule en tete de fichier, il sert maintenant la
                         cloche. --}}
                    {{-- TASK-1698 — trois entrees de ce menu appelaient `route()`
                         NU la ou leurs voisines immediates passaient deja par
                         `$routeUrl`. Le helper etait la, applique a trois liens
                         et pas aux trois autres : un oubli, pas une decision.
                         Sans prefixe, `ResolveUrlOrganization` lie
                         l'Organization PAR DEFAUT et l'on change de locataire
                         sans s'en apercevoir. --}}
                    <x-dropdown-link :href="$routeUrl('points.index', 'organization.points.index')">{{ __('navigation.points_history') }}</x-dropdown-link>
                    <x-dropdown-link :href="$routeUrl('invitations.index', 'organization.invitations.index')">{{ __('navigation.invitations') }}</x-dropdown-link>
                    <x-dropdown-link :href="$routeUrl('favorites.index', 'organization.favorites.index')" data-topbar-favorites>{{ __('navigation.favorites') }}</x-dropdown-link>
                    {{-- TASK-1281 : org-scoped, sinon « Mes articles » s'ouvre dans l'Organization par defaut --}}
                    <x-dropdown-link :href="$routeUrl('blog.my-posts', 'organization.blog.my-posts')">{{ __('navigation.my_articles') }}</x-dropdown-link>
                    <x-dropdown-link :href="$routeUrl('profile.edit', 'organization.profile.edit')" data-topbar-settings>{{ __('navigation.settings') }}</x-dropdown-link>
                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                    {{-- TASK-1725 (demande Cyril, 29/10) — « A propos » remplace
                         « Mentions legales » dans le menu avatar mobile.

                         `$routeUrl` et non `organizationScopedUrl` : ce dernier lit
                         `request()->segment(1)` et retombe donc sur la route GLOBALE sur
                         toute page sans prefixe — `/dashboard`, `/profile/edit`. Le helper
                         de ce fichier, lui, porte le repli vers l'Organization du MEMBRE
                         (TASK-1698). La demande dit « pointe vers /org/{slug}/about » : il
                         faut donc celui qui sait quel slug. --}}
                    <x-dropdown-link :href="$routeUrl('about', 'organization.about')" data-topbar-about>{{ __('navigation.about') }}</x-dropdown-link>
                    <a href="{{ $bugReportUrl }}" class="block w-full px-4 py-2 text-start text-sm font-semibold leading-5 text-amber-700 transition duration-150 ease-in-out hover:bg-amber-50 focus:bg-amber-50 focus:outline-none dark:text-amber-300 dark:hover:bg-amber-950/40 dark:focus:bg-amber-950/40">
                        {{ __('navigation.report_bug') }}
                    </a>
                    @if(auth()->user()->is_admin)
                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                    <x-dropdown-link :href="route('admin.dashboard')"><span class="text-purple-600 dark:text-purple-400 font-medium">{{ __('navigation.administration') }}</span></x-dropdown-link>
                    @endif
                    {{-- TASK-1734 — « Mes organisations » remplace les deux
                         entrees de T1730/T1731, desormais dans Profil ->
                         Securite. Meme section qu'aux deux autres surfaces. --}}
                    <x-my-organizations-menu variant="dropdown" />
                    <div class="border-t border-gray-100 dark:border-gray-700 my-1"></div>
                    <form method="POST" action="{{ $currentOrganization ? route('organization.logout', $currentOrganization) : route('logout') }}">
                        @csrf
                        <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">{{ __('navigation.logout') }}</x-dropdown-link>
                    </form>
                </x-slot>
            </x-dropdown>
             @else
             {{-- TASK-1725 — selecteur FR/EN sous le drapeau « site multilingue ». --}}
             @if($multilingue)
             <div class="flex shrink-0 items-center gap-0.5 rounded-full bg-gray-100 dark:bg-gray-800 px-1 py-0.5 text-[9px] font-bold uppercase tracking-wide ring-1 ring-gray-200 dark:ring-gray-700" aria-label="{{ __('navigation.language_switcher') }}">
                 @foreach(['en' => 'EN', 'fr' => 'FR'] as $locale => $label)
                      <form method="POST" action="{{ route('locale.switch', ['locale' => $locale]) }}" onsubmit="this.redirect_to.value = window.location.href">
                          @csrf
                          <input type="hidden" name="redirect_to" value="">
                          <button type="submit"
                             class="rounded-full px-1.5 py-0.5 transition {{ app()->getLocale() === $locale ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}"
                             aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">
                             {{ $label }}
                         </button>
                     </form>
                 @endforeach
             </div>
             @endif
             <button @click="$store.darkMode.toggle()" class="w-9 h-9 shrink-0 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-gray-600 dark:text-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900" aria-label="{{ __('navigation.toggle_display_mode') }}">
                <svg class="block w-5 h-5 dark:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                <svg class="hidden w-5 h-5 dark:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            </button>
            @unless(request()->routeIs('login', 'organization.login'))
            <a href="{{ $routeUrl('login', 'organization.login') }}" class="inline-flex items-center rounded-full bg-indigo-600 px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:focus:ring-offset-gray-900">
                {{ __('navigation.login') }}
            </a>
            @endunless
             @endif
        </div>
    </div>
</header>
