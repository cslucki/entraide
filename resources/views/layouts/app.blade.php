@php
    // AppLayout transmet cette propriete ; les pages Livewire qui utilisent
    // directement `layouts::app` ne passent pas par le composant PHP.
    // `??` preserve explicitement false sur la homepage publique.
    $showInternalNavigation = (bool) ($showInternalNavigation ?? true);

    // TASK-1939 (demande Cyril, 08/12) — pages publiques scopees (`/app`, pages legales) :
    // pour un VISITEUR, la page prend le fond de la vitrine de SON Organization (meme
    // feuille que les portes de connexion, `bp-door-backgrounds.css`), un en-tete
    // FR/EN + clair/sombre + Connexion et le pied de page des accueils. Un membre
    // connecte garde la navigation de l'application (decision Cyril).
    $_vitrineOrg = ($publicShell ?? false) && ! auth()->check() && request()->route('organization')
        ? currentOrganization()
        : null;
    $_vitrine = $_vitrineOrg !== null;
    $_porte = $_vitrine ? (string) ($_vitrineOrg->homepage_template ?: 'bouclepro_hero_v2') : null;
    // Demande Cyril (08/12) : sur la vitrine ArtSciLab (launchpals), le degrade reste TOUJOURS
    // et le bouton clair/sombre disparait : la page est en clair, quoi qu'ait choisi le visiteur.
    $_vitrineSansSombre = $_porte === 'artscilab_hero';

    // TASK-1813 correctif 03 — le badge « notifications non lues » etait
    // calcule DEUX fois par page : une fois par le rail (`app-side-nav`), une
    // fois par la barre mobile (`mobile-topbar`), pour le meme compte.
    //
    // Ce n'est PAS un cache : c'est une valeur calculee une fois et passee
    // aux deux surfaces. Rien n'est retenu, rien ne peut perimer. Un compteur
    // de non-lus est un STATUT, et la doctrine de `ScopedReadCache` interdit
    // nommement d'y memoriser un statut — la bonne reponse etait donc de ne
    // pas memoriser du tout, mais de ne calculer qu'une fois.
    //
    // L'expression est celle des deux composants, mot pour mot, et chacun la
    // garde en repli : aucune surface ne peut diverger, et chacun reste
    // rendable seul (le layout invite ne passe rien).
    $layoutNotificationsOrganization = auth()->check()
        ? (auth()->user()->organization ?? currentOrganization())
        : null;
    $layoutUnreadNotifications = $layoutNotificationsOrganization
        ? auth()->user()->unreadNotificationsCount((string) $layoutNotificationsOrganization->id)
        : 0;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ ($globalColorMode ?? 'dark') === 'dark' ? 'dark' : '' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        {{-- TASK-1737 : le contrat PWA (manifest, couleur de chrome, metas
             Apple) est declare plus bas, avec les favicons. Il etait ecrit ICI
             en partie et LA en partie, dans les deux layouts, et les deux
             copies avaient deja diverge. --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @auth
        <meta name="user-id" content="{{ auth()->id() }}">
        @endauth

        {{-- TASK-1610 — identite de la page : titre, description, apercu social.

             Trois defauts mesures, corriges ici et ICI SEULEMENT (c'est la
             seule source vivante : les 22 autres `name="description"` du depot
             sont des CHAMPS DE FORMULAIRE, et `layouts/guest` n'a qu'un titre).

             1. La description de repli portait l'ancien positionnement du
                produit (l'echange de competences entre professionnels).

                Ce texte n'est volontairement PAS recopie ici : une garde de
                TASK-1610 balaye les sources servies et refuserait le fichier.
                La citation exacte vit dans le TASK file, qui n'est pas servi.
             2. Le bloc OG etait enveloppe dans `@isset($ogTitle)` : une page
                qui n'en definit pas — le logigramme, par exemple — n'emettait
                AUCUNE balise `og:*`. WhatsApp se rabattait alors sur la
                `meta description`, donc sur l'ancien slogan. C'est la cause
                exacte de l'apercu signale sur `/org/launchpals/flowchart`.
             3. Le titre ignorait l'Organization.

             Les valeurs posees par une page restent PRIORITAIRES : ces trois
             variables ne sont que des replis. --}}
        @php
            $bpNomPlateforme = config('app.name', 'Entraide');

            // `brandOrganizationName` est deja partage avec TOUTES les vues par
            // le `View::composer('*')` d'AppServiceProvider : aucune
            // architecture nouvelle. Mais il retombe sur l'Organization PAR
            // DEFAUT hors contexte scope, et celle-ci se nomme « BouclePro » —
            // d'ou « BouclePro | BouclePro » si on ne s'en garde pas.
            $bpOrganisation = $brandOrganizationName ?? null;
            $bpOrganisationDistincte = filled($bpOrganisation)
                && mb_strtolower(trim($bpOrganisation)) !== mb_strtolower(trim($bpNomPlateforme));

            // « Logigramme · LaunchPals | BouclePro », sinon « Logigramme | BouclePro ».
            // La LANGUE du titre de page reste celle de la page : on ne compose
            // que le gabarit, jamais le libelle.
            $bpTitrePage = isset($title) && filled($title) ? trim($title) : null;
            $bpTitre = collect([
                    $bpTitrePage,
                    $bpOrganisationDistincte ? $bpOrganisation : null,
                ])->filter()->implode(' · ');
            $bpTitre = filled($bpTitre) ? $bpTitre.' | '.$bpNomPlateforme : $bpNomPlateforme;

            $bpDescription = isset($description) && filled($description)
                ? $description
                : 'Intelligence augmented by your peers.';
        @endphp

        <title>{{ $bpTitre }}</title>
        <meta name="description" content="{{ $bpDescription }}">

        {{-- L'apercu social est emis SANS CONDITION : c'est precisement son
             absence qui laissait les reseaux inventer un resume. --}}
        <meta property="og:title" content="{{ $ogTitle ?? $bpTitre }}">
        <meta property="og:description" content="{{ $ogDescription ?? $bpDescription }}">
        <meta property="og:type" content="website">
        {{-- `og:url` est DECLARATIF, jamais deduit de la requete.

             Une premiere version emettait `url()->current()` par defaut. La
             garde de TASK-1145 l'a refusee, et elle avait raison : sur le refus
             d'acces a un Dossier, l'URL courante PORTE l'identifiant refuse, et
             le layout le reinjectait dans le HTML.

             `dossiers/acces-refuse` tient sa promesse par l'ABSENCE DE DONNEE —
             la vue ne recoit jamais le Dossier, donc elle ne peut rien en dire.
             Aller chercher une source ambiante que la vue n'a pas choisie
             contournait cette garantie par le bas.

             Une page qui veut cette balise la DECLARE. Les reseaux traitent de
             toute facon l'URL qu'ils ont chargee comme canonique : l'apercu
             social reste complet sans elle. --}}
        @isset($ogUrl)
        <meta property="og:url" content="{{ $ogUrl }}">
        @endisset
        {{-- TASK-1611 : `canonical` suit EXACTEMENT la regle de `og:url` —
             declaree par la page, jamais deduite de l'URL ambiante. --}}
        @isset($canonicalUrl)
        <link rel="canonical" href="{{ $canonicalUrl }}">
        @endisset
        <meta property="og:site_name" content="{{ $bpNomPlateforme }}">
        <meta property="og:image" content="{{ $ogImage ?? asset('brand/bouclepro-symbol-64.png') }}">
        {{-- TASK-1611 : les precisions d'image, uniquement quand la page les
             CONNAIT. Les reseaux reservent la vignette sur ces valeurs avant
             d'avoir telecharge le fichier ; les inventer serait pire que se
             taire. --}}
        @isset($ogImageAlt)
        <meta property="og:image:alt" content="{{ $ogImageAlt }}">
        @endisset
        @isset($ogImageType)
        <meta property="og:image:type" content="{{ $ogImageType }}">
        @endisset
        @isset($ogImageWidth)
        <meta property="og:image:width" content="{{ $ogImageWidth }}">
        @endisset
        @isset($ogImageHeight)
        <meta property="og:image:height" content="{{ $ogImageHeight }}">
        @endisset

        {{-- TASK-1611 : `summary` reste le defaut — une vignette carree de
             marque ne remplit pas une grande carte. Une page qui fournit un
             VRAI visuel demande `summary_large_image`. --}}
        <meta name="twitter:card" content="{{ $twitterCard ?? 'summary' }}">
        <meta name="twitter:title" content="{{ $ogTitle ?? $bpTitre }}">
        <meta name="twitter:description" content="{{ $ogDescription ?? $bpDescription }}">
        <meta name="twitter:image" content="{{ $ogImage ?? asset('brand/bouclepro-symbol-64.png') }}">
        @isset($ogImageAlt)
        <meta name="twitter:image:alt" content="{{ $ogImageAlt }}">
        @endisset
        @isset($jsonLd)
        <script type="application/ld+json">{!! $jsonLd !!}</script>
        @endisset

        <!-- Favicon BouclePro -->
        <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
        <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png" />
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png" />
        <link rel="shortcut icon" href="/favicon.ico" />

        {{-- TASK-1737 — le contrat d'installabilite, declare une seule fois
             pour tout le depot. Voir les docblocs des deux composants. --}}
        <x-pwa-head />
        <x-pwa-boot />

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        {{-- TASK-1885 C7 (demande Cyril, 23/11) — 900 pour le Pitch des Boucles,
             en extra gras. Une graisse declaree n'est telechargee que si un texte
             l'utilise : les autres pages ne paient rien. --}}
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,900&display=swap" rel="stylesheet" />

        {{-- TASK-1471 : la MEME source que le composant `theme-tokens` et que
             `layouts/org-admin` — le bloc de chargement etait recopie ici. --}}
        @php
            $bp = bp_themes();
            $bpThemes = $bp['themes'];
            $bpDefaultTheme = $bp['default'];
        @endphp

        <!-- Scripts -->
        <script>
            window.bpThemes = @json(collect($bpThemes)->map(fn ($theme) => ['label' => $theme['label']])->all());
            window.bpDefaultTheme = @json($bpDefaultTheme);
            {{-- TASK-1734 — les overrides du navigateur (`localStorage.theme`,
                 `localStorage.bpTheme`) appartiennent au COMPTE qui les a
                 poses. Sans cette purge, un choix fait sur un compte survivait
                 a la bascule : l'apparence d'un tenant restait appliquee dans
                 le suivant, pour toujours. Identite differente -> purge, et
                 les reglages du tenant d'arrivee reprennent la main. Meme bloc
                 dans `org-admin` et `organization/shell-first` ; `guest` reste
                 intouche (pas d'identite a comparer).

                 Commentaire BLADE et nom `bpThemeAccount`, deliberement : un
                 commentaire JavaScript serait RENDU dans chaque page, et des
                 tests de surface interdisent certains mots au HTML — le nom
                 `...Owner` contenait « Owner » (loops.role_owner) et a rougi
                 la CI. Rien de ce bloc ne doit emettre de texte visible. --}}
            var bpThemeAccount = @json(auth()->id() !== null ? (string) auth()->id() : null);
            if (bpThemeAccount && localStorage.bpThemeAccount !== bpThemeAccount) {
                localStorage.removeItem('theme');
                localStorage.removeItem('bpTheme');
                localStorage.bpThemeAccount = bpThemeAccount;
            }
            var orgThemeKey = @json(optional($currentOrganization ?? null)?->theme?->key) || window.bpDefaultTheme;
            document.documentElement.dataset.bpTheme = localStorage.bpTheme || orgThemeKey;

            {{-- TASK-1939 — en vitrine, le CLAIR par defaut (le fond de l'Organization ne se voit
                 qu'en clair) ; le sombre seulement si le visiteur l'a choisi. --}}
            if (! @json($_vitrineSansSombre) && (localStorage.theme === 'dark' || (!('theme' in localStorage) && @json($_vitrine ? 'light' : ($globalColorMode ?? 'dark')) === 'dark'))) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @if($_vitrine)
            <link rel="stylesheet" href="{{ asset('css/bp-door-backgrounds.css') }}?v={{ filemtime(public_path('css/bp-door-backgrounds.css')) }}">
            <style>
                .dark body[data-bp-door]{background:var(--bp-page) none !important}
                .dark body[data-bp-door]::before{display:none}
                html:not(.dark) body[data-bp-door] [data-legal-page],
                html:not(.dark) body[data-bp-door] [data-google-play-page]{background:rgba(255,255,255,.94);border-color:rgba(255,255,255,.7)}
                .dark body[data-bp-door="artscilab_hero"] footer,.dark body[data-bp-door="artscilab_hero"] footer *,
                .dark body[data-bp-door="artscilab_hero"] [data-guest-brand] > div > div{color:inherit !important;text-shadow:none}
            </style>
        @endif

        @php
            $org = app()->bound('current_organization') ? app('current_organization') : null;
        @endphp
        @if($org && $org->header_javascript_enabled && $org->header_javascript)
            {!! $org->header_javascript !!}
        @endif

        @stack('head')

        {{-- TASK-1471 : le producteur unique des variables CSS de theme. --}}
        <x-theme-tokens />

        <style>
            /* Mobile safe areas */
            .mobile-safe-top { padding-top: 0; }
            .mobile-safe-bottom-auth { padding-bottom: 0; }

            /* TASK-1693 bug AD — la hauteur de la barre d'outils, a UN endroit.
               Elle etait recopiee en dur (`4rem`) partout ou une page devait
               s'en defalquer. Quand le bug AC l'a retiree des conversations,
               `messages/index` a continue de la soustraire : d'ou une bande
               vide sous le composeur. La variable suit `data-bp-shell-bottom-nav`,
               donc la MEME decision que la barre elle-meme. */
            :root { --bp-bottom-nav: 0px; }
            [data-bp-shell-bottom-nav="0"] { --bp-bottom-nav: 0px; }

            @media (max-width: 767px) {
                .mobile-safe-top { padding-top: calc(3.5rem + env(safe-area-inset-top, 0px)); }
                [data-bp-shell-bottom-nav="1"] { --bp-bottom-nav: calc(4rem + env(safe-area-inset-bottom, 0px)); }
                .mobile-safe-bottom-auth { padding-bottom: var(--bp-bottom-nav); }
            }
        </style>
    </head>
        @php
            // TASK-1693 bug AC — dans une conversation ouverte sur mobile, le
            // bas de l'ecran revient au COMPOSEUR, pas a la barre d'outils.
            //
            // Elle occupait 4rem + la zone de securite sous un champ de saisie
            // deja serre, et poussait le clavier a recouvrir le fil. On ecrit
            // : la navigation attend. Le retour vers la liste reste a portee —
            // la fleche en haut a gauche de l'en-tete.
            //
            // Condition exprimee en NOMS DE ROUTE, cote serveur : la liste
            // (`messages.index`) garde sa barre, seule la conversation la
            // retire.
            $_conversationOuverte = request()->routeIs('messages.show', 'organization.messages.show');
        @endphp
    <body class="font-sans antialiased" @if($_vitrine) data-bp-door="{{ $_porte }}" @endif>
        {{-- TASK-1654 — le bandeau du mode persona, en UN seul endroit.
             Voir `components/persona-banner.blade.php` : il est aussi inclus par
             le layout org-admin, qu'un persona administrateur de SA sandbox
             peut atteindre. --}}
        <x-persona-banner />

        {{-- Bandeau « Connecté sous » : un seul composant, aussi injecte sur toutes les
             autres pages par `InjectImpersonationBanner` (TASK-1935 correctif 2). --}}
        <x-impersonation-banner />

        {{-- Mobile shell (hidden md:block) --}}
        <x-mobile-topbar title="{{ isset($title) && filled($title) ? $title : config('app.name') }}" :brand-name="$brandOrganizationName ?? null" :show-internal-navigation="$showInternalNavigation" :unread-notifications="$layoutUnreadNotifications" />
        @if($showInternalNavigation && ! $_conversationOuverte)
        <x-mobile-bottom-nav />
        <x-mobile-fab />
        @endif
        @if($showInternalNavigation)
        {{-- TASK-1231 : FAB « BouclePro IA » — layout membre uniquement (jamais
             guest / admin / org-admin). Contexte calcule cote serveur. --}}
        <x-ai-fab :hide-on-mobile="$_conversationOuverte" />
        {{-- TASK-1315 : le Shell « BouclePro IA ». Monte ici, donc remonte a
             chaque page — l'application ne fait aucune navigation SPA. Ce qui
             survit a la navigation est le FIL, relu en base a chaque montage,
             pas l'etat de ce composant.

             Le montage est CONDITIONNE : sur une page dont l'objet a ete refuse
             a l'utilisateur, le Shell ne se monte pas du tout. Monter un
             composant Livewire y inscrirait son instantane, dont `memo.path` —
             l'URL courante, qui porte l'identifiant refuse (TASK-1145). --}}
        @auth
        @if(app(\App\Support\Ai\AiFabContext::class)->shouldMountShell(request(), auth()->user()))
        <livewire:ai-shell />
        @endif
        @endauth

        @endif

        {{-- TASK-1693 bug AQ — le RAIL GAUCHE sort de la condition de
             conversation.

             Au bug AC j'ai ajoute `&& ! $_conversationOuverte` a UNE condition
             qui enveloppait cinq elements. L'intention ne portait que sur le
             bas de l'ecran d'un TELEPHONE ; elle a emporte le rail de
             l'ORDINATEUR, qui n'a rien a voir avec le clavier ni avec la place
             sous le composer. Ouvrir une conversation faisait donc disparaitre
             toute la navigation laterale — et laissait a sa place la gouttiere
             de 5rem que `md:pl-20` reserve de toute facon.

             Le rail revient donc a sa condition d'origine : `$showInternalNavigation`. --}}
        @if($showInternalNavigation)
        <x-app-side-nav :unread-notifications="$layoutUnreadNotifications" />
        @endif

        {{-- TASK-1693 bug AC — `data-bp-shell-bottom-nav` dit si la marge
             basse reservee a la barre d'outils est APPLIQUEE. Point d'ancrage,
             sans effet de rendu : la classe `mobile-safe-bottom-auth` figure
             de toute facon dans la feuille de style du document, et une
             assertion sur son seul nom ne distinguerait pas sa DEFINITION de
             son APPLICATION. Meme idiome que `data-bp-mobile-nav` (T1609). --}}
        <div data-bp-shell-bottom-nav="{{ $showInternalNavigation && ! $_conversationOuverte ? '1' : '0' }}"
             class="min-h-screen flex flex-col {{ $_vitrine ? '' : 'bg-[var(--bp-page)]' }} pt-0 pb-0 md:pb-0 mobile-safe-top {{ $showInternalNavigation ? 'md:pl-20' : '' }} {{ $showInternalNavigation && ! $_conversationOuverte ? 'mobile-safe-bottom-auth' : '' }}">

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white dark:bg-gray-800 shadow">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            @if($_vitrine)
                <x-org-public-header :sans-sombre="$_vitrineSansSombre" />
            @endif

            <!-- Page Content -->
            <main class="flex-1 {{ $_vitrine ? '' : 'md:min-h-screen' }}">
                @hasSection('content')
                    @yield('content')
                @else
                    {{ $slot ?? '' }}
                @endif
            </main>

            @if($_vitrine)
                @include('partials.footer')
            @endif

            
        </div>
        <!-- Toast notifications globales -->
        @if((session('success') && session('success') !== 'Message envoyé.') || session('error') || session('info'))
        <div x-data="{ show: true }" x-show="show"
             x-init="setTimeout(() => show = false, 4500)"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 translate-y-3"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 translate-y-3"
             class="fixed bottom-5 right-5 z-50 max-w-sm w-full shadow-xl"
             x-cloak>
            @if(session('success'))
            <div class="flex items-center gap-3 bg-green-600 text-white px-4 py-3 rounded-xl">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <p class="text-sm font-medium flex-1">{{ session('success') }}</p>
                <button @click="show = false" class="opacity-70 hover:opacity-100 text-xl leading-none">&times;</button>
            </div>
            @elseif(session('error'))
            <div class="flex items-center gap-3 bg-red-600 text-white px-4 py-3 rounded-xl">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                <p class="text-sm font-medium flex-1">{{ session('error') }}</p>
                <button @click="show = false" class="opacity-70 hover:opacity-100 text-xl leading-none">&times;</button>
            </div>
            @elseif(session('info'))
            <div class="flex items-center gap-3 bg-indigo-600 text-white px-4 py-3 rounded-xl">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p class="text-sm font-medium flex-1">{{ session('info') }}</p>
                <button @click="show = false" class="opacity-70 hover:opacity-100 text-xl leading-none">&times;</button>
            </div>
            @endif
        </div>
        @endif

        @stack('scripts')

        <livewire:styles />

        <livewire:scripts />
        {{-- TASK-1737 — l'invitation a installer ; `PwaInstallContext` decide de sa forme, ou de son absence. --}}
    <x-pwa-install />

    {{-- TASK-1745 — « Activer les notifications », au premier lancement de
         la PWA installee. Le composant decide lui-meme de son absence :
         capacite inexistante, visiteur anonyme, onglet ordinaire, appareil
         deja abonne ou refus deja exprime. --}}
    <x-push-first-run
        :url-push="route('notifications.push.show')"
        :annonce-les-notifications="\App\Support\Pwa\PwaInstallContext::annonceLesNotifications()" />
</body>
</html>
