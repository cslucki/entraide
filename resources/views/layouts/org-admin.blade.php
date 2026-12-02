<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ ($organization->global_color_mode ?? 'dark') === 'dark' ? 'dark' : '' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? __('navigation.org_admin') }} — {{ $organization->name }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        {{-- TASK-1471 : meme source que `layouts/app` et le composant `theme-tokens`. --}}
        @php
            $bp = bp_themes();
            $bpThemes = $bp['themes'];
            $bpDefaultTheme = $bp['default'];
        @endphp

        <script>
            {{-- TASK-1734 — meme purge par compte que `layouts/app` : un
                 override laisse par un AUTRE compte ne survit pas ici non
                 plus. Commentaire BLADE, pas JavaScript : voir `layouts/app`. --}}
            var bpThemeAccount = @json(auth()->id() !== null ? (string) auth()->id() : null);
            if (bpThemeAccount && localStorage.bpThemeAccount !== bpThemeAccount) {
                localStorage.removeItem('theme');
                localStorage.removeItem('bpTheme');
                localStorage.bpThemeAccount = bpThemeAccount;
            }
            var orgThemeKey = @json($organization->theme?->key) || @json($bpDefaultTheme);
            document.documentElement.dataset.bpTheme = localStorage.bpTheme || orgThemeKey;

            if (localStorage.theme === 'dark' || (!('theme' in localStorage) && @json($organization->global_color_mode ?? 'dark') === 'dark')) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        </script>

        {{-- TASK-1471 : le producteur unique. Cette vue portait CINQ blocs contre
             quatre dans `layouts/app` : un `.dark[data-bp-theme="<defaut>"]`
             explicite que la boucle suivante regenerait deja, aux memes valeurs.
             Cette redondance disparait sans changer une seule valeur calculee. --}}
        <x-theme-tokens />
        {{-- TASK-1737 — le contrat d'installabilite PWA, declare une seule fois. --}}
        <x-pwa-head />
        <x-pwa-boot />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="font-sans antialiased bg-gray-100 dark:bg-gray-900">
        {{-- TASK-1654 — le MEME bandeau que le layout membre.

             Trouve en revue adverse : `OrgAdminMiddleware` autorise le compte
             dont l'id est `organizations.admin_id`, et MASTER autorise
             explicitement un persona administrateur de SA sandbox. Un tel
             persona atteignait donc ces pages SANS bandeau et SANS bouton de
             sortie — alors que le bandeau doit etre visible partout pendant le
             mode.

             Inclus, jamais recopie : deux bandeaux divergeraient, et c'est
             exactement la faute que la Phase 0 de cette TASK a corrigee
             ailleurs. --}}
        <x-persona-banner />

        <div x-data="{ sidebarOpen: false, pinned: localStorage.getItem('org_admin_sidebar_pinned') === 'true', togglePin() { this.pinned = !this.pinned; localStorage.setItem('org_admin_sidebar_pinned', this.pinned); } }" class="flex min-h-screen">
            <!-- Overlay backdrop (mobile only) -->
            <div x-show="sidebarOpen" @click="sidebarOpen = false"
                 class="fixed inset-0 z-40 bg-black/50 lg:hidden"
                 x-transition.opacity>
            </div>

            <!-- Sidebar — TASK-1505 : toujours sombre, texte blanc, aux couleurs du
                 theme choisi (jetons `--bp-sidebar-*`, palette SOMBRE du theme, emis
                 hors de `.dark` par `x-theme-tokens`). Aucune couleur figee ici. -->
            <aside :class="sidebarOpen ? '!flex !flex-col' : 'hidden'"
                   class="lg:flex lg:flex-col fixed inset-y-0 left-0 z-50 w-64 bp-org-sidebar
                          transition-transform duration-300 ease-in-out
                          lg:translate-x-0 lg:static lg:w-60 lg:z-auto">
                <!-- Brand header -->
                <div class="px-5 py-5 border-b bp-sb-border">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-lg font-bold text-white">{{ $organization->name }}</span>
                            <span class="text-xs px-1.5 py-0.5 rounded font-medium text-white" style="background-color: var(--bp-sidebar-accent)">{{ __('navigation.org_admin_badge') }}</span>
                        </div>
                        <button @click="togglePin()"
                                :title="pinned ? 'Dépingler le menu' : 'Épingler le menu'"
                                class="p-1.5 rounded-lg transition bp-sb-link"
                                :class="pinned ? '' : ''"
                                :style="pinned ? 'color: var(--bp-sidebar-accent)' : ''">
                            <svg x-show="pinned" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <svg x-show="!pinned" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                            </svg>
                        </button>
                    </div>
                    <p class="text-xs bp-sb-muted mt-1 truncate">{{ auth()->user()->full_name }}</p>
                    <div class="mt-2 flex items-center gap-0.5 rounded-full bp-sb-pill px-1 py-0.5 text-[10px] font-bold uppercase tracking-wide" aria-label="{{ __('navigation.language_switcher') }}">
                        @foreach(['en' => 'EN', 'fr' => 'FR'] as $locale => $label)
                            <form method="POST" action="{{ route('locale.switch', ['locale' => $locale]) }}" class="inline">
                                @csrf
                                <button type="submit"
                                    class="rounded-full px-1.5 py-0.5 transition {{ app()->getLocale() === $locale ? 'bp-sb-active shadow-sm' : 'bp-sb-muted hover:text-white' }}"
                                    
                                    aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">
                                    {{ $label }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>

                <nav @click="if ($event.target.closest('a')) { pinned || (sidebarOpen = false) }" class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
                    <!-- Voir l'organisation -->
                    <a href="{{ route('organization.home', ['organization' => $organization->slug]) }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition mb-3
                              bp-sb-link border bp-sb-border">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span>{{ $organization->name }}</span>
                    </a>
                    @php
                        $isActive = fn($route) => request()->routeIs($route, $route.'.*');
                        $isGroupActive = fn($items) => collect($items)->contains(fn($i) => $isActive($i['route']));

                        $exchangesItems = [
                            ['route' => 'organization.admin.services', 'label' => __('navigation.org_admin_services'), 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                            ['route' => 'organization.admin.requests', 'label' => __('navigation.org_admin_requests'), 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
                            // TASK-1916 C4 — envois de demandes d'aide dans les Boucles, a valider.
                            ['route' => 'organization.admin.requests-moderation', 'label' => __('requests.relay_moderation.nav'), 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                            ['route' => 'organization.admin.transactions', 'label' => __('navigation.org_admin_transactions'), 'icon' => 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z'],
                        ];
                        $contentItems = [
                            // TASK-1513 : l'inventaire des fichiers de l'Organization. Dans « Contenu »,
                            // et non dans « IA » : c'est un inventaire de contenu, et cette page existe
                            // justement pour ne plus etre une sous-partie de la console IA.
                            ['route' => 'organization.admin.drives', 'label' => __('drives.nav'), 'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                            ['route' => 'organization.admin.blog', 'label' => __('navigation.org_admin_blog'), 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
                            ['route' => 'organization.admin.categories', 'label' => __('navigation.org_admin_categories'), 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                        ];
                        // TASK-1913 C5 (demande Cyril) — une section dediee « Boucles »,
                        // comme celle du SuperAdmin (TASK-1803). La page Boucles y quitte
                        // « Communaute ».
                        $loopsItems = [
                            ['route' => 'organization.admin.loops', 'label' => __('navigation.org_admin_loops'), 'icon' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4'],
                        ];
                        $communityItems = [
                            ['route' => 'organization.admin.users', 'label' => __('navigation.org_admin_users'), 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z'],
                        ];
                        // TASK-1416 (CRM-4) : « Relations », le Mini-CRM de l'Organization.
                        $relationsItems = [
                            // TASK-1424 (CRM-14) : « Aujourd'hui », l'entree par defaut.
                            ['route' => 'organization.admin.crm.today', 'label' => __('navigation.org_admin_crm_today'), 'icon' => 'M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z'],
                            ['route' => 'organization.admin.crm.contacts', 'label' => __('navigation.org_admin_relations'), 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                            ['route' => 'organization.admin.crm.statuses', 'label' => __('navigation.org_admin_crm_statuses'), 'icon' => 'M4 6h16M4 12h16M4 18h7'],
                            // TASK-1446 : les parcours d'acquisition (AcquisitionJourney foundation).
                            ['route' => 'organization.admin.acquisition', 'label' => __('navigation.org_admin_acquisition'), 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                            // TASK-1450 : les ateliers (Workshop domain foundation). Icone dont le path SVG ne contient aucune sequence de montant : T1228 mesure des montants ABSENTS de la page OrgAdmin (assertDontSee) et un path SVG peut les fournir par accident (CI rouge du 08/09).
                            ['route' => 'organization.admin.workshops', 'label' => __('navigation.org_admin_workshops'), 'icon' => 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z'],
                        ];
                        // TASK-1924 (demande Cyril, 01/12) — une section « Email », comme
                        // « Email&Messages » du SuperAdmin : les outils d'email de
                        // l'Organization, limites a ses membres. « Modeles email » y quitte
                        // « Relations », l'historique des messages « Communaute ».
                        $emailItems = [
                            ['route' => 'organization.admin.crm.templates', 'label' => __('navigation.org_admin_crm_templates'), 'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
                            ['route' => 'organization.admin.newsletter', 'label' => __('org_email.newsletter_nav'), 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
                            // TASK-1925 R4 — les relances, sous la newsletter (comme le rail SuperAdmin).
                            ['route' => 'organization.admin.relances', 'label' => __('relances.nav'), 'icon' => 'M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99'],
                            ['route' => 'organization.admin.messages', 'label' => __('navigation.org_admin_messages_history'), 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-3 3-3-3z'],
                            ['route' => 'organization.admin.email-bulksending', 'label' => __('org_email.bulk_nav'), 'icon' => 'M12 19l9 2-9-18-9 18 9-2zm0 0v-8'],
                            ['route' => 'organization.admin.email-logs', 'label' => __('org_email.logs_nav'), 'icon' => 'M3 19v-8.93a2 2 0 01.89-1.664l7-4.666a2 2 0 012.22 0l7 4.666A2 2 0 0121 10.07V19M3 19a2 2 0 002 2h14a2 2 0 002-2M3 19l6.75-4.5M21 19l-6.75-4.5M3 10l6.75 4.5M21 10l-6.75 4.5m0 0l-1.14.76a2 2 0 01-2.22 0l-1.14-.76'],
                        ];
                        $adminItems = [
                            ['route' => 'organization.admin.identity', 'label' => __('navigation.org_admin_identity'), 'icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z'],
                            ['route' => 'organization.admin.reports', 'label' => __('navigation.org_admin_reports'), 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                            ['route' => 'organization.admin.invitations', 'label' => __('navigation.org_admin_invitations'), 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2zM15 11a3 3 0 11-6 0 3 3 0 016 0z'],
                            ['route' => 'organization.admin.translations', 'label' => __('navigation.org_admin_translations'), 'icon' => 'M3 5h12M9 3v2m1.048 9.5A18.022 18.022 0 016.412 9m6.088 9h7M11 21l5-10 5 10M12.751 5C11.783 10.77 8.07 15.61 3 18.129'],
                            ['route' => 'organization.admin.stats.login-history', 'label' => 'Connexions', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                        ];

                        // TASK-1694 bug R — l'entree « emails types » n'apparait que si
                        // l'Organization a la capacite (case a cocher dans sa
                        // configuration SuperAdmin). Masquer n'est PAS garder : le refus
                        // est au serveur, dans `OrgAdminController`.
                        if ($organization->canEditSystemEmails()) {
                            $adminItems[] = ['route' => 'organization.admin.system-email-templates', 'label' => __('admin.emailer_system'), 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'];
                        }
                        // TASK-1305 : ordre = parcours naturel (etat -> configurer -> comportement
                        // -> connaissances -> consommation). ai-supervision / member-ai-profiles /
                        // ai-interactions restent des comingSoon() : masquees du menu tant qu'elles
                        // ne sont pas reelles — routes et controllers conserves, uniquement retires
                        // de la navigation. Identique pour toute Organization, `main` incluse :
                        // aucune branche `if main`.
                        $orgIaItems = [
                            // TASK-1223 : hub d'etat — le point d'entree.
                            ['route' => 'organization.admin.ai-cockpit', 'label' => __('navigation.org_admin_ai_cockpit'), 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
                            // TASK-1212 / TASK-1305 : configuration du credential — deplacee
                            // depuis le groupe Administration, elle vit desormais dans le
                            // parcours IA lui-meme, juste apres le hub d'etat.
                            ['route' => 'organization.admin.ai', 'label' => __('navigation.org_admin_ai'), 'icon' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z'],
                            // TASK-1227 : Constitution, doctrine de l'Organization, couverture
                            ['route' => 'organization.admin.ai-behavior', 'label' => __('navigation.org_admin_ai_behavior'), 'icon' => 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z'],
                            // TASK-1349 : page DEDIEE a la Constitution — juste apres le
                            // cockpit qu'elle specialise. Meme autorite d'ecriture, un
                            // ecran a elle : principes propres, heritage du Mycelium,
                            // et le choix de publier ou non.
                            ['route' => 'organization.admin.constitution', 'label' => __('navigation.org_admin_ai_constitution'), 'icon' => 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z'],
                            // TASK-1217 : console RAG read-only
                            ['route' => 'organization.admin.ai-knowledge', 'label' => __('navigation.org_admin_ai_knowledge'), 'icon' => 'M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25'],
                            // TASK-1219 : console de consommation IA read-only
                            ['route' => 'organization.admin.ai-consumption', 'label' => __('navigation.org_admin_ai_consumption'), 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                            // TASK-1487 : la console SŒUR de la consommation. L'une dit
                            // COMBIEN, l'autre dit si l'on SAIT que ca aide, et elles se
                            // lisent l'une apres l'autre. Sans cette entree, la console
                            // n'etait atteignable que par son URL — exactement le defaut
                            // constate le meme jour sur le libelle des consommateurs.
                            ['route' => 'organization.admin.ai-quality', 'label' => __('navigation.org_admin_ai_quality'), 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                            // TASK-1533 : l'Inspector ferme le parcours. Les entrees
                            // au-dessus REGLENT (credential, doctrine, Constitution) ou
                            // COMPTENT (connaissances, consommation, qualite) ; celle-ci
                            // ne fait ni l'un ni l'autre — elle regarde un tour passer.
                            ['route' => 'organization.admin.ai-context-inspector', 'label' => __('navigation.org_admin_ai_context_inspector'), 'icon' => 'M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z'],
                        ];
                    @endphp

                    <!-- Dashboard -->
                    @php $active = $isActive('organization.admin.dashboard'); @endphp
                    <a href="{{ route('organization.admin.dashboard', ['organization' => $organization->slug]) }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition mb-2
                               {{ $active ? 'bp-sb-active' : 'bp-sb-link' }}">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        {{ __('navigation.dashboard') }}
                    </a>

                    <!-- Boucles (TASK-1913 C5) -->
                    @php $loopsGroupActive = $isGroupActive($loopsItems); @endphp
                    <div x-data="{ open: {{ $loopsGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_loops_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_loops_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $loopsGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_loops') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($loopsItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Exchanges -->
                    @php $exchangesGroupActive = $isGroupActive($exchangesItems); @endphp
                    <div x-data="{ open: {{ $exchangesGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_exchanges_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_exchanges_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $exchangesGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_exchanges') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($exchangesItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Content -->
                    @php $contentGroupActive = $isGroupActive($contentItems); @endphp
                    <div x-data="{ open: {{ $contentGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_content_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_content_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $contentGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_content') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($contentItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Relations (TASK-1416) -->
                    @php $relationsGroupActive = $isGroupActive($relationsItems); @endphp
                    <div x-data="{ open: {{ $relationsGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_relations_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_relations_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $relationsGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_relations') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($relationsItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Community -->
                    @php $communityGroupActive = $isGroupActive($communityItems); @endphp
                    <div x-data="{ open: {{ $communityGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_community_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_community_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $communityGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_community') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($communityItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Email (TASK-1924) -->
                    @php $emailGroupActive = $isGroupActive($emailItems); @endphp
                    <div x-data="{ open: {{ $emailGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_email_open') !== 'false'" }} }" data-org-admin-email-section>
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_email_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $emailGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_email') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($emailItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Administration -->
                    @php $adminGroupActive = $isGroupActive($adminItems); @endphp
                    <div x-data="{ open: {{ $adminGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_admin_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_admin_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $adminGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_section_administration') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($adminItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Design / Homepage + Themes -->
                    @php
                        $designItems = [
                            ['route' => 'organization.admin.homepage', 'label' => __('navigation.org_admin_homepage'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                            ['route' => 'organization.admin.themes', 'label' => __('navigation.org_admin_themes'), 'icon' => 'M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828L10.828 18.83'],
                        ];
                        $designGroupActive = $isGroupActive($designItems);
                    @endphp
                    <div x-data="{ open: {{ $designGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_design_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_design_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $designGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_design') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($designItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- IA -->
                    {{-- TASK-1926 C7 (demande Cyril, 01/12) — quand le SuperAdmin a coupe
                         l'IA de cette Organization, la section IA du rail disparait.
                         TASK-1929 correctif 3 : « l'IA de l'Organization » est son
                         SOCLE (`is_enabled`, page « IA par Organization »), plus
                         l'assistant seul. Couper l'assistant laisse donc ici l'ecran
                         de la cle et du credit des membres. Meme regle cote serveur :
                         `EnsureOrganizationAiSocle` sur ces routes. --}}
                    @if(\App\Support\Ai\OrganizationAiSocle::isOn($organization))
                    @php $iaGroupActive = $isGroupActive($orgIaItems); @endphp
                    <div x-data="{ open: {{ $iaGroupActive ? 'true' : "localStorage.getItem('org_admin_sidebar_ia_open') !== 'false'" }} }" data-org-admin-ia-section>
                        <button @click.stop="open = !open; localStorage.setItem('org_admin_sidebar_ia_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $iaGroupActive ? 'bp-sb-group-active' : 'bp-sb-group' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('navigation.org_admin_ia') }}</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($orgIaItems as $item)
                            @php $itemActive = $isActive($item['route']); @endphp
                            <a href="{{ route($item['route'], ['organization' => $organization->slug]) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                       {{ $itemActive ? 'bp-sb-active' : 'bp-sb-link' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </nav>

                <!-- Retour à l'organisation -->
                <div class="px-3 pb-4 border-t bp-sb-border pt-3 space-y-1">
                    <a href="{{ route('organization.home', ['organization' => $organization->slug]) }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm bp-sb-link transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                        {{ __('navigation.org_admin_back_to_org') }}
                    </a>
                </div>
            </aside>

            <!-- Main content -->
            <div class="flex-1 flex flex-col min-w-0">
                <!-- Top bar -->
                <header class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-3 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 rounded-lg focus:outline-none focus:ring-2" style="--tw-ring-color: var(--bp-primary)">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                            </svg>
                        </button>
                        <h1 class="font-semibold text-gray-900 dark:text-gray-100">{{ $title ?? __('navigation.org_admin') }}</h1>
                    </div>
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ now()->format('d/m/Y') }}</span>
                </header>

                <main class="flex-1 p-6 overflow-auto">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <!-- Toast notifications -->
        @if(session('success') || session('error') || session('info'))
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
            <div class="flex items-center gap-3 text-white px-4 py-3 rounded-xl" style="background-color: var(--bp-primary)">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p class="text-sm font-medium flex-1">{{ session('info') }}</p>
                <button @click="show = false" class="opacity-70 hover:opacity-100 text-xl leading-none">&times;</button>
            </div>
            @endif
        </div>
        @endif

        @stack('scripts')
        @livewireScripts
    </body>
</html>
