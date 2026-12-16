<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- TASK-1737 — le contrat d'installabilite PWA, declare une seule fois. --}}
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? 'Administration' }} — {{ optional(currentOrganization() ?? auth()->user()?->organization)->name ?? config('app.name', 'Entraide') }}</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="font-sans antialiased bg-gray-100 dark:bg-gray-900">
        <div x-data="{ sidebarOpen: false, pinned: localStorage.getItem('admin_sidebar_pinned') === 'true', togglePin() { this.pinned = !this.pinned; localStorage.setItem('admin_sidebar_pinned', this.pinned); } }" class="flex min-h-screen">
            <!-- Overlay backdrop (mobile only) -->
            <div x-show="sidebarOpen" @click="sidebarOpen = false"
                 class="fixed inset-0 z-40 bg-black/50 lg:hidden"
                 x-transition.opacity>
            </div>

            <!-- Sidebar -->
            <aside :class="sidebarOpen ? '!flex !flex-col' : 'hidden'"
                   class="lg:flex lg:flex-col fixed inset-y-0 left-0 z-50 w-64 bg-gray-900 text-gray-200
                          transition-transform duration-300 ease-in-out
                          lg:translate-x-0 lg:static lg:w-60 lg:z-auto">

                <!-- Brand header -->
                <div class="px-5 py-5 border-b border-gray-700">
                    <div class="flex items-center justify-between">
                        <a href="{{ route('home') }}" class="flex items-center gap-2">
                            <span class="text-lg font-bold text-white">Entraide</span>
                            <span class="text-xs bg-red-600 text-white px-1.5 py-0.5 rounded font-medium">Admin</span>
                        </a>
                        <button @click="togglePin()"
                                :title="pinned ? 'Désépingler le menu' : 'Épingler le menu'"
                                class="p-1.5 rounded-lg transition hover:bg-gray-700 text-gray-400 hover:text-white"
                                :class="pinned ? 'text-indigo-400' : ''">
                            <svg x-show="pinned" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <svg x-show="!pinned" x-cloak class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                            </svg>
                        </button>
                    </div>
                    {{-- TASK-1913 C12 — la version deployee, lue du fichier `VERSION`
                         (VersionServiceProvider), comme le pied de page du site. --}}
                    <div class="mt-1 flex items-center justify-between gap-2 text-xs text-gray-500">
                        <p class="truncate">{{ auth()->user()->full_name }}</p>
                        <span class="shrink-0 tabular-nums" data-marqueur="version-application">{{ __('navigation.version') }} {{ config('app.version') }}</span>
                    </div>
                </div>

                <nav @click="if ($event.target.closest('a')) { pinned || (sidebarOpen = false) }" class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
                    @php
                        $emailItems = [
                            // TASK-1795 correctif 5 (demande Cyril) — « Messages »
                            // quitte les ECHANGES pour cette section, qui devient
                            // « Email&Messages ».
                            //
                            // Il y etait parce qu'un message naissait d'un echange.
                            // Ce n'est plus vrai : les discussions privees vivent
                            // dans la meme table sans echange derriere (correctif 4),
                            // et ce qu'on consulte ici c'est une CORRESPONDANCE —
                            // la meme chose que l'historique d'emails juste en
                            // dessous. L'entree passe en tete : c'est elle qu'on
                            // vient chercher le plus souvent.
                            ['route' => 'admin.messages', 'label' => __('admin.emailer_messages_history'), 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
                            ['route' => 'admin.email-templates', 'label' => __('admin.emailer_templates'), 'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
                            // TASK-1803 — « Envoi emails » : cibler toutes les
                            // Organizations ou une seule, tous les membres ou
                            // seulement ceux sans presentation, contenu libre
                            // ou modele existant.
                            // TASK-1883 — newsletter des demandes et propositions d'aide.
                            ['route' => 'admin.newsletter', 'label' => 'Newsletter', 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
                            // TASK-1937 (demande Cyril, 07/12) — en-tete HTML des emails, par organisation.
                            ['route' => 'admin.email-headers', 'label' => __('admin.email_headers_nav'), 'icon' => 'M4 5a1 1 0 011-1h14a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h6a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM16 14h4M16 18h4'],
                            // TASK-1925 (demande Cyril, 01/12) — relances ciblees, sous la newsletter.
                            ['route' => 'admin.relances', 'label' => __('relances.nav'), 'icon' => 'M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99'],
                            ['route' => 'admin.email-bulksending', 'label' => __('admin.emailer_bulksending'), 'icon' => 'M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5'],
                            // TASK-1788 correctif 11 (demande Cyril) — le cockpit a
                            // quitte l'Emailer pour la section « Notifications »,
                            // regroupe avec les deux autres outils qui parlent de
                            // notifications plutot que d'email.
                            ['route' => 'admin.email-logs', 'label' => __('admin.emailer_history'), 'icon' => 'M3 19v-8.93a2 2 0 01.89-1.664l7-4.666a2 2 0 012.22 0l7 4.666A2 2 0 0121 10.07V19M3 19a2 2 0 002 2h14a2 2 0 002-2M3 19l6.75-4.5M21 19l-6.75-4.5M3 10l6.75 4.5M21 10l-6.75 4.5m0 4.5v-4.5m0 4.5l-6.75-4.5M21 10l-6.75 4.5'],
                            ['route' => 'admin.email-test', 'label' => __('admin.emailer_test'), 'icon' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                            ['route' => 'admin.system-email-templates', 'label' => __('admin.emailer_system_rail'), 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'],
                        ];
                        $echangesItems = [
                            ['route' => 'admin.services', 'label' => 'Services', 'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
                            ['route' => 'admin.transactions', 'label' => 'Transactions', 'icon' => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4'],
                            // TASK-1808 §2 — le cockpit des evaluations, juste apres les
                            // Transactions dont elles decoulent : on cherche un avis la ou
                            // on cherche l'echange qu'il commente.
                            ['route' => 'admin.reviews', 'label' => 'Évaluations', 'icon' => 'M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z'],
                            ['route' => 'admin.requests', 'label' => 'Demandes', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
                            // TASK-1916 C4 — envois de demandes d'aide dans les Boucles, a valider.
                            ['route' => 'admin.requests-moderation', 'label' => __('requests.relay_moderation.nav'), 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                            // TASK-1667 — le grand livre des points. Il appartient aux
                            // ECHANGES : les points y naissent et s'y depensent. Ecran de
                            // LECTURE SEULE, qui explique pourquoi une ecriture empeche la
                            // suppression d'un compte.
                            ['route' => 'admin.points', 'label' => __('admin.points_nav'), 'icon' => 'M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25'],
                            ['route' => 'admin.tags', 'label' => 'Tags', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                            // TASK-1456 : ateliers, vue transversale (icone a coordonnees entieres :
                            // aucune sequence de montant, cf. T1450/T1228).
                            // TASK-1500 : les Ateliers quittent « IA » pour « Echanges ». Un atelier
                            // est une rencontre entre membres, pas une fonction d'intelligence
                            // artificielle : il n'etait dans IA que parce que la campagne Growth qui
                            // l'a cree y vivait.
                            // TASK-1752 : le Flux, toutes Organizations.
                            ['route' => 'admin.feed', 'label' => __('admin.feed_nav'), 'icon' => 'M4 6h16M4 12h16M4 18h7'],
                            ['route' => 'admin.workshops', 'label' => __('admin.workshops_nav'), 'icon' => 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z'],
                        ];

                        // Platform-level tools: an Organization administrator
                        // reaches this layout too, and these screens answer 403.
                        // A link that can only refuse is worse than no link.
                        if (! auth()->user()?->is_admin) {
                            $echangesItems = array_values(array_filter(
                                $echangesItems,
                                fn ($item) => ! in_array($item['route'], ['admin.workshops', 'admin.feed'], true),
                            ));
                        }

                        // TASK-1803 (demande Cyril) — une section dediee « Boucles »,
                        // qui regroupe ce qui vivait disperse dans « Echanges ».
                        // « admin.loops » reste accessible a tout admin, les 3 autres
                        // restent reserves au SuperAdmin plateforme — exactement le
                        // partage qui existait deja avant ce correctif, seul le
                        // GROUPEMENT visuel change.
                        $boucleItems = [
                            ['route' => 'admin.loops', 'label' => 'Boucles', 'icon' => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4'],
                            // TASK-1913 C9 — les Sondages de toutes les Organizations.
                            ['route' => 'admin.surveys', 'label' => __('admin.surveys_nav'), 'icon' => 'M3 13h4v8H3v-8zm7-6h4v14h-4V7zm7-4h4v18h-4V3z'],
                            // TASK-1913 C10 — les Evenements de Boucle de toutes les Organizations.
                            ['route' => 'admin.loop-events', 'label' => __('admin.loop_events_nav'), 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                            // TASK-1718 volet 2, deplacee par TASK-1913 C10 (demande Cyril) :
                            // la Roadmap transversale quitte « Echanges » pour « Boucles »,
                            // dont elle rassemble le contenu.
                            ['route' => 'admin.roadmap', 'label' => __('admin.roadmap_nav'), 'icon' => 'M9 12l2 2 4-4m-6 8h8a2 2 0 002-2V6a2 2 0 00-2-2H9a2 2 0 00-2 2v10a2 2 0 002 2zM5 8H4a1 1 0 00-1 1v10a1 1 0 001 1h1'],
                            ['route' => 'admin.loop-types', 'label' => __('loops.types_admin_title'), 'icon' => 'M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 6A2.25 2.25 0 0 1 15.75 3.75H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z'],
                            ['route' => 'admin.loop-permissions', 'label' => 'Permissions Boucles', 'icon' => 'M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z'],
                            // TASK-1614 : ou chaque plugin de Boucle est disponible.
                            // Surface PLATEFORME, SuperAdmin uniquement : filtree plus bas
                            // comme loop-types et loop-permissions, parce qu'un lien qui ne
                            // sait que refuser est pire que pas de lien.
                            ['route' => 'admin.loop-plugins', 'label' => __('loops.plugins_admin_title'), 'icon' => 'M14.25 6.087c0-.355.186-.676.401-.959.221-.29.349-.634.349-1.003 0-1.036-1.007-1.875-2.25-1.875s-2.25.84-2.25 1.875c0 .369.128.713.349 1.003.215.283.401.604.401.959v0a.64.64 0 0 1-.657.643 48.39 48.39 0 0 1-4.163-.3c.186 1.613.293 3.25.315 4.907a.656.656 0 0 1-.658.663v0c-.355 0-.676-.186-.959-.401a1.647 1.647 0 0 0-1.003-.349c-1.036 0-1.875 1.007-1.875 2.25s.84 2.25 1.875 2.25c.369 0 .713-.128 1.003-.349.283-.215.604-.401.959-.401v0c.31 0 .555.26.532.57a48.039 48.039 0 0 1-.642 5.056c1.518.19 3.058.309 4.616.354a.64.64 0 0 0 .657-.643v0c0-.355-.186-.676-.401-.959a1.647 1.647 0 0 1-.349-1.003c0-1.035 1.008-1.875 2.25-1.875 1.243 0 2.25.84 2.25 1.875 0 .369-.128.713-.349 1.003-.215.283-.4.604-.4.959v0c0 .333.277.599.61.58a48.1 48.1 0 0 0 5.427-.63 48.05 48.05 0 0 0 .582-4.717.532.532 0 0 0-.533-.57v0c-.355 0-.676.186-.959.401-.29.221-.634.349-1.003.349-1.035 0-1.875-1.007-1.875-2.25s.84-2.25 1.875-2.25c.369 0 .713.128 1.003.349.283.215.604.401.959.401v0a.656.656 0 0 0 .658-.663 48.422 48.422 0 0 0-.37-5.36c-1.886.342-3.81.574-5.766.689a.578.578 0 0 1-.61-.58v0Z'],
                        ];

                        if (! auth()->user()?->is_admin) {
                            $boucleItems = array_values(array_filter(
                                $boucleItems,
                                fn ($item) => ! in_array($item['route'], ['admin.loop-types', 'admin.loop-plugins', 'admin.loop-permissions', 'admin.surveys', 'admin.loop-events', 'admin.roadmap'], true),
                            ));
                        }

                        // TASK-1792 — section dediee « Blog », demandee par MASTER :
                        // Blog et Todos Blog QUITTENT « Echanges » (sans doublon),
                        // rejoints par l'entree « Import RSS », qui ouvre desormais
                        // le gestionnaire individuel (`outils.import-rss.sources`,
                        // TASK-1790) plutot que l'ecran en lot — celui-ci reste
                        // atteignable par son lien reciproque existant.
                        $blogItems = [
                            ['route' => 'admin.blog', 'label' => 'Blog', 'icon' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z'],
                            ['route' => 'admin.todo', 'label' => __('blog.admin_todo_menu'), 'icon' => 'M9 12l2 2 4-4M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z'],
                            ['route' => 'admin.outils.import-rss.sources', 'label' => __('admin.import_rss.sources.nav_label'), 'icon' => 'M4 6h16M4 12h16M4 18h7'],
                        ];

                        // Meme garde que les items SuperAdmin de $echangesItems juste
                        // au-dessus : « Import RSS » repond 403 a un admin d'Organization
                        // (groupe de route `admin`), donc on ne l'affiche pas pour lui.
                        // Blog/Todos Blog restent visibles : inchange depuis toujours.
                        if (! auth()->user()?->is_admin) {
                            $blogItems = array_values(array_filter(
                                $blogItems,
                                fn ($item) => $item['route'] !== 'admin.outils.import-rss.sources',
                            ));
                        }

                        // TASK-1788 correctif 11 (demande Cyril) — section dediee,
                        // les trois ecrans SuperAdmin qui parlent de notifications :
                        // l'outil de TEST (envoyer un essai), le cockpit (compter les
                        // livraisons, dans l'Emailer jusqu'ici) et la gestion des
                        // notifications elles-memes (voir/basculer leur lecture/
                        // supprimer). Les trois vivaient chacun dans une section qui
                        // ne parlait pas d'eux en premier.
                        //
                        // TASK-1823 (demande Cyril) — ils sont CINQ. L'inspecteur
                        // des notifications emises et la console « Appareils Push »
                        // etaient restes dans « Outils », alors qu'ils ne parlent
                        // que de notifications — et que T1823 vient precisement de
                        // les relier l'un a l'autre par deux liens croises. Un
                        // rail qui separe deux ecrans qu'on parcourt ensemble fait
                        // perdre le fil a chaque aller-retour.
                        //
                        // L'ordre suit le CHEMIN du diagnostic : envoyer un essai,
                        // compter les livraisons, lire une ligne precise, inspecter
                        // les appareils, puis gerer les notifications elles-memes.
                        $notifsItems = [
                            ['route' => 'admin.outils.test-notification', 'label' => __('admin.push_test_title_page'), 'icon' => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z'],
                            ['route' => 'admin.notifications-cockpit', 'label' => __('admin.notifications_cockpit'), 'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'],
                            ['route' => 'admin.outils.notifications', 'label' => __('admin.notif_inspector_title'), 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                            ['route' => 'admin.outils.my-push-devices', 'label' => __('admin.all_push_devices_nav_label'), 'icon' => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z'],
                            ['route' => 'admin.notifications', 'label' => __('admin.notifications_admin_nav'), 'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'],
                            // TASK-1921 — les TEXTES des Push, comme « Template email système » pour les emails.
                            ['route' => 'admin.system-notification-templates', 'label' => __('admin.system_notification_nav'), 'icon' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z'],
                        ];

                        $orgItems = [
                            ['route' => 'admin.organizations', 'label' => 'Organisations', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857A17.983 17.983 0 0112 16c-2.071 0-4.065.332-5.932.943A3 3 0 001 20h5v2a3 3 0 005.356 1.857A17.983 17.983 0 0112 18c2.071 0 4.065.332 5.932.943A3 3 0 0017 20z'],
                            // TASK-1913 C3 — « Utilisateurs » a quitte ce groupe : entree
                            // autonome en haut du rail, sous le tableau de bord de l'org.
                            // TASK-1506 : ce que sert la RACINE de la plateforme.
                            ['route' => 'admin.homepage', 'label' => __('admin.root_destination_nav'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                            // TASK-1514 : les fichiers de toutes les Organizations.
                            ['route' => 'admin.drives', 'label' => __('drives.title'), 'icon' => 'M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z'],
                            // TASK-1425 (CRM-15) : agregats CRM par Organization.
                            ['route' => 'admin.crm.overview', 'label' => __('admin.crm_overview_menu'), 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                            ['route' => 'admin.categories', 'label' => 'Catégories', 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
                            ['route' => 'admin.reports', 'label' => 'Signalements ciblés', 'icon' => 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z'],
                            ['route' => 'admin.bug-reports', 'label' => 'Signalements', 'icon' => 'M11.42 15.17L17.25 21A2.652 2.652 0 0021 17.25l-5.83-5.83M11.42 15.17l2.5-2.5a3.375 3.375 0 00-4.773-4.773l-2.5 2.5m4.773 4.773l-4.773-4.773m0 0L3 6.75m3.647 3.647L3 14.25'],
                            ['route' => 'admin.referrals', 'label' => 'Invitations', 'icon' => 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z'],
                            ['route' => 'admin.organization-requests', 'label' => 'Demandes plateforme', 'icon' => 'M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z'],
                            ['route' => 'admin.translations', 'label' => 'Traductions', 'icon' => 'M3 5h12M9 3v2m0 4h.01M9 11h.01M9 15h.01M9 17h.01M12 3v3m0 4v11m-7-3a7 7 0 0114 0'],
                        ];

                        // --- Listes hoistees (TASK-1659, arbitrage MASTER 01/10) ---
                        // Elles vivaient juste avant leur propre groupe. Les monter ici
                        // ne change ni leur contenu, ni leur ordre, ni leur groupe : c'est
                        // la seule facon pour le predicat ci-dessous de connaitre TOUTES
                        // les entrees avant que le premier groupe ne soit rendu.

                        $outilsItems = [
                            // TASK-1659 — outil SuperAdmin dedie : invitation par e-mail,
                            // sans mot de passe transmis. Distinct de `admin.users.create`
                            // (creation manuelle avec mot de passe saisi), qui reste dans
                            // « Organisations » avec le reste de la gestion des comptes.
                            ['route' => 'admin.users.bulk-create', 'label' => 'Création de comptes en masse', 'icon' => 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z'],
                            // TASK-1882 — clonage d'un compte vers une autre Organization.
                            ['route' => 'admin.outils.clonage-de-comptes', 'label' => 'Clonage de comptes', 'icon' => 'M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z'],
                            ['route' => 'admin.outils.assign-data', 'label' => __('admin.assign_data.nav_label'), 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
                            // TASK-1928 — le type des « Autres liens » des profils.
                            ['route' => 'admin.outils.assign-links-type', 'label' => __('admin.assign_links_type.nav_label'), 'icon' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'],
                            ['route' => 'admin.outils.fix-categories', 'label' => 'Fix catégories', 'icon' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15'],
                            // TASK-1630 — diagnostic et purge des arborescences legacy.
                            ['route' => 'admin.outils.dossiers', 'label' => __('admin.dossiers_cleanup.nav_label'), 'icon' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z'],
                            // TASK-1632 — cockpit d'integrite, en lecture seule.
                            ['route' => 'admin.outils.integrite', 'label' => __('admin.integrity.nav_label'), 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                            // TASK-1873 — optimisation des images (variantes WebP, rattrapage borne).
                            ['route' => 'admin.images', 'label' => __('admin.image_optimizer.nav_label'), 'icon' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z'],
                            // TASK-1909 — supervision du worker planifie (indexation IA des articles, texte des PDF).
                            ['route' => 'admin.outils.files-attente', 'label' => __('admin.queue_console.nav_label'), 'icon' => 'M4 6h16M4 10h16M4 14h10M4 18h7m9-4v6m0 0l-2-2m2 2l2-2'],
                            // TASK-1744 (demande Cyril, 02/11) — lire les
                            // notifications emises et en rejouer une.
                            //
                            // TASK-1788 correctif 11 (demande Cyril) — l'outil de
                            // TEST Web Push (qui vivait ici, voisin de celui-ci) a
                            // rejoint la section « Notifications » avec le cockpit.
                            //
                            // TASK-1823 (demande Cyril) — l'INSPECTEUR et la
                            // console « Appareils Push » l'y rejoignent a leur
                            // tour. Ils ne sont plus ici : le regroupement amorce
                            // par T1788 est acheve, et les cinq ecrans qui parlent
                            // de notifications tiennent enfin ensemble.
                            // TASK-1646 — Scenario Manager. Entree canonique du produit
                            // (CDC 5.1 : « Outils -> Scenarios », et non « IA »).
                            ['route' => 'admin.outils.scenarios', 'label' => __('admin.scenario_manager.nav_label'), 'icon' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10'],
                            // TASK-1646 — le moteur historique (TASK-1240/1241) descend de
                            // « IA » vers « Outils » avec le reste du chantier. Il reste
                            // accessible et fonctionnel : le CDC l'autorise explicitement
                            // (6.4 « rester accessibles temporairement dans une section
                            // Legacy », 32.1 « restent fonctionnels tant qu'ils sont
                            // utiles »). Le libelle porte « legacy » pour qu'on ne le
                            // confonde pas avec l'entree ci-dessus.
                            ['route' => 'admin.scenario-packs', 'label' => __('admin.scenario_manager.legacy_nav_label'), 'icon' => 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
                        ];

                        // TASK-1821 — « Appareils Push » lit et peut retirer les
                        // abonnements d'AUTRUI : l'entree disparait pour un compte
                        // que la garde serveur (`superadmin-push-all-devices`)
                        // refuserait, plutot que de mener a un 403.
                        if (! \Illuminate\Support\Facades\Gate::allows('superadmin-push-all-devices')) {
                            // TASK-1823 — l'entree a migre vers `$notifsItems` :
                            // le filtre la suit. Laisse sur `$outilsItems`, il
                            // serait devenu un no-op SILENCIEUX, et le lien
                            // serait reapparu pour des comptes que la garde
                            // refuse.
                            $notifsItems = array_values(array_filter(
                                $notifsItems,
                                static fn (array $item): bool => $item['route'] !== 'admin.outils.my-push-devices',
                            ));
                        }

                        $statsItems = [
                            ['route' => 'admin.stats.login-history', 'label' => 'Connexions', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                            // TASK-1950 C11 — appareils qui utilisent BouclePro en appli.
                            ['route' => 'admin.stats.app', 'label' => 'Appli installée', 'icon' => 'M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z'],
                            // TASK-1500 : ce qui MESURE rejoint « Stats, Logs et compta ». Ces cinq
                            // ecrans ne reglent rien — ils rendent compte : consommation par
                            // utilisateur, consommation globale, couts/performances, historique des
                            // interactions, et l'observabilite Shell Welcome toutes organisations.
                            // Ils vivaient dans « IA » parce qu'ils parlent d'IA, pas parce qu'on
                            // s'en sert pour la configurer.
                            ['route' => 'admin.ia-usage-by-user', 'label' => 'Utilisation par user', 'icon' => 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z'],
                            ['route' => 'admin.ia-usage', 'label' => 'Utilisation IA', 'icon' => 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z'],
                            ['route' => 'admin.ai-benchmark', 'label' => 'Benchmark IA', 'icon' => 'M13 17h8m0 0V9m0 8l-8-8-4 4-6-6'],
                            ['route' => 'admin.ai-interactions', 'label' => 'Historique IA', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
                            // TASK-1581 : la vue lecteur d'un tour IA (Inspector V0, read-only).
                            ['route' => 'admin.ai-turns', 'label' => 'Inspector IA', 'icon' => 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z'],
                            ['route' => 'admin.guest-shell', 'label' => __('admin.guest_shell_observability_nav'), 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
                        ];

                        $iaItems = [];
                        // TASK-1270/TASK-1305 : point d'entree transverse — chaque Organization,
                        // y compris `main`, avec un lien vers sa surface canonique.
                        $iaItems[] = ['route' => 'admin.ai-organizations', 'label' => 'Organizations & IA', 'icon' => 'M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456z'];
                        // TASK-1929 : « IA par Organization » — toutes les fonctions IA d'UNE
                        // Organization, juste apres la liste transverse (cahier §3.1).
                        $iaItems[] = ['route' => 'admin.ai-config-organisation', 'label' => __('admin.ai_org_config.nav_label'), 'icon' => 'M4 6h16M4 12h10M4 18h7M17 15l2 2 4-4'];
                        $iaItems[] = ['route' => 'admin.ai-config', 'label' => __('admin.ai_config_title'), 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z'];
                        // TASK-1929 correctif 2 (decision Q10) : « Config. Shell Welcome » est
                        // retiree ; la politique se regle sur « IA par Organization ».
                        $iaItems[] = ['route' => 'admin.usage-references', 'label' => __('admin.usage_reference_nav'), 'icon' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253'];
                        $iaItems[] = ['route' => 'admin.shortcuts', 'label' => __('admin.shortcut_nav'), 'icon' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1'];
                        // TASK-1229 : credit IA par utilisateur (plateforme).
                        $iaItems[] = ['route' => 'admin.ai-monetization', 'label' => __('admin.ai_monetization_nav'), 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'];
                        // TASK-1487 : « Qualite IA » cote plateforme. Sans cette
                        // entree la console n'etait atteignable que par son URL.
                        $iaItems[] = ['route' => 'admin.ai-quality', 'label' => __('ai.quality_title'), 'icon' => 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'];
                        $iaItems[] = ['route' => 'admin.ai-prompts', 'label' => 'Prompts IA', 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'];
                        $iaItems[] = ['route' => 'admin.ai-review-queue', 'label' => 'File modération', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'];
                        // Autres outils IA existants.
                        $iaItems[] = ['route' => 'admin.member-ai-profiles', 'label' => 'Agents profil IA', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'];
                        $iaItems[] = ['route' => 'admin.ai-supervision', 'label' => 'Supervision IA', 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'];
                        // TASK-1646 : « Scenario packs » a QUITTE cette section pour
                        // « Outils ». Un scenario est un outil de simulation, de QA, de
                        // demonstration et de formation : l'IA peut en produire, mais les
                        // scenarios ne sont pas une sous-fonction de l'IA (CDC Scenario
                        // Manager 5.1). Meme mouvement que TASK-1500 pour les Ateliers.
                        // Ne pas readditionner ici.
                        if (!app()->isProduction()) {
                            $iaItems[] = ['route' => 'admin.ia-design-lab', 'label' => 'Lab IA', 'icon' => 'M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z'];
                        }

                        // =====================================================================
                        // TASK-1659 (arbitrage MASTER 01/10) — LE predicat de navigation.
                        //
                        // Un nom de route en nommant un autre : `admin.users` est le PREFIXE
                        // de `admin.users.bulk-create`, et un joker `.*` naif allumait donc
                        // « Utilisateurs » — puis tout son groupe — alors qu'on etait sur
                        // une entree a part entiere. Defaut rencontre deux fois.
                        //
                        // La regle generique qui le ferme : LE PLUS SPECIFIQUE GAGNE. Une
                        // entree ne revendique une route plus profonde que si AUCUNE autre
                        // entree de la navigation ne la nomme plus precisement. Une entree
                        // parente garde donc ses descendants ordinaires (« Utilisateurs »
                        // reste allume sur `admin.users.create`, qui n'a pas d'entree), et
                        // lache ceux qui ont la leur.
                        //
                        // Rien n'est code en dur : deplacer une entree d'une section a
                        // l'autre, ou en imbriquer une nouvelle, ne reveille pas le defaut.
                        // C'est pour cela que les listes sont hoistees plus haut — le
                        // predicat doit toutes les connaitre avant le premier rendu.
                        // =====================================================================
                        $designItems = [
                            ['route' => 'admin.homepages', 'label' => 'Homepage', 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                            ['route' => 'admin.themes', 'label' => 'Thèmes', 'icon' => 'M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828L10.828 18.83'],
                        ];

                        $navRoutes = collect([$designItems, $emailItems, $boucleItems, $echangesItems, $blogItems, $notifsItems, $orgItems, $outilsItems, $statsItems, $iaItems])
                            ->flatten(1)
                            ->pluck('route')
                            ->push('admin.dashboard')   // l'entree autonome compte aussi
                            ->push('admin.users')       // TASK-1913 C3 — autonome elle aussi
                            ->unique()
                            ->all();

                        $isNavActive = function (string $route) use ($navRoutes) {
                            if (! request()->routeIs($route, $route.'.*')) {
                                return false;
                            }

                            // Exact : personne ne peut etre plus specifique.
                            if (request()->routeIs($route)) {
                                return true;
                            }

                            // Match par descendance : on ne la revendique que si aucune
                            // autre entree, strictement plus profonde, ne la nomme.
                            foreach ($navRoutes as $autre) {
                                if ($autre !== $route
                                    && str_starts_with($autre, $route.'.')
                                    && request()->routeIs($autre, $autre.'.*')) {
                                    return false;
                                }
                            }

                            return true;
                        };

                        $isGroupActive = fn($items) => collect($items)->contains(fn($i) => $isNavActive($i['route']));
                    @endphp

                    <!-- Tableau de bord (standalone) -->
                    @php $active = $isNavActive('admin.dashboard'); @endphp
                    <a href="{{ route('admin.dashboard') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition mb-2
                               {{ $active ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                        </svg>
                        Tableau de bord
                    </a>

                    {{-- TASK-1694 bug AN — le tableau de bord de l'Organization PAR DEFAUT.
                         Demande de Cyril : « un lien vers les dashboard admin organisation
                         scopee, exemple /org/main/admin/, en dessous de Tableau de bord ».

                         L'Organization vient de `DefaultOrganizationResolver` — l'autorite
                         qui repond deja a cette question partout ailleurs. Aucune regle
                         nouvelle ici : elle choisit l'Organization marquee par defaut, et a
                         defaut la premiere active.

                         Le lien N'EXISTE PAS si elle rend `null`. Une base sans aucune
                         Organization — une installation neuve, un test — produirait sinon
                         une URL a parametre manquant, c'est-a-dire une erreur de rendu sur
                         TOUTES les pages de l'administration, pour un lien d'agrement.

                         Pas d'etat « actif » : cette destination quitte l'administration
                         plateforme. La marquer active ferait croire qu'on y est encore.

                         Bloc `@php … @endphp` et JAMAIS `@php(…)` en ligne — piege deja
                         documente dans `organization/partials/hero-next-events.blade.php`,
                         et dans lequel je suis tombe quand meme : Blade extrait les blocs
                         bruts AVANT les directives, avec une regex NON GOURMANDE de `@php`
                         a `@endphp`. Un `@php(…)` en ligne pose plus haut que le premier
                         `@endphp` du fichier OUVRE ce bloc, et tout ce qui les separe est
                         avale en PHP brut. Mesure : la page rendait un 500
                         « Undefined variable $groupActive » — l'erreur sortait 17 lignes
                         plus bas, dans un bloc que je n'avais pas touche. --}}
                    @php
                        $_orgParDefaut = \App\Support\Tenancy\DefaultOrganizationResolver::resolve();
                    @endphp
                    @if($_orgParDefaut)
                        <a href="{{ route('organization.admin.dashboard', ['organization' => $_orgParDefaut->slug]) }}"
                           class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition mb-2 text-gray-400 hover:text-white hover:bg-gray-800"
                           data-admin-nav-org-dashboard="{{ $_orgParDefaut->slug }}"
                           title="{{ $_orgParDefaut->name }}">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                            </svg>
                            {{ __('admin.org_dashboard_nav') }}
                        </a>
                    @endif

                    {{-- TASK-1913 C3 (demande Cyril) — « Utilisateurs » remonte en haut du
                         rail, sous le tableau de bord de l'Organization. Il garde sa couleur
                         (TASK-1694 bug AM : « j'y vais souvent ») tant qu'il n'est pas actif. --}}
                    @php $active = $isNavActive('admin.users'); @endphp
                    <a href="{{ route('admin.users') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm transition mb-2
                              {{ $active ? 'bg-indigo-600 text-white' : 'text-amber-300 font-semibold hover:text-amber-200 hover:bg-amber-500/10' }}"
                       data-admin-nav-accent="admin.users" data-admin-nav-users>
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                        Utilisateurs
                    </a>

                    <!-- Design group -->
                    @php $groupActive = $isGroupActive($designItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_design_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_design_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Design</span>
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
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Emailer group -->
                    @php $groupActive = $isGroupActive($emailItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_email_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_email_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">{{ __('admin.emailer_title') }}</span>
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
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Échanges group -->
                    @php $groupActive = $isGroupActive($echangesItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_echanges_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_echanges_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Échanges</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($echangesItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Boucles group (TASK-1803) -->
                    @php $groupActive = $isGroupActive($boucleItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_boucles_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_boucles_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Boucles</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($boucleItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Blog group -->
                    {{-- TASK-1792 — section dediee, demandee par MASTER : Blog et
                         Todos Blog viennent de « Echanges », rejoints par « Import
                         RSS » (gestionnaire individuel, TASK-1790). --}}
                    @php $groupActive = $isGroupActive($blogItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_blog_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_blog_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Blog</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($blogItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Notifications group -->
                    {{-- TASK-1788 correctif 11 (demande Cyril) — section dediee du
                         rail, les trois ecrans SuperAdmin qui parlent de
                         notifications : outil de test, cockpit et gestion. --}}
                    @php $groupActive = $isGroupActive($notifsItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_notifs_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_notifs_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            {{-- `data-marqueur`, pas le texte brut : la page
                                 `/admin/notifications` elle-meme porte un
                                 `<title>` et un `<h1>` « Notifications », qui
                                 auraient fait reussir une assertion sur le seul
                                 texte sans jamais lire le rail. --}}
                            <span class="text-xs font-semibold uppercase tracking-wider" data-marqueur="rail-section-notifications">Notifications</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($notifsItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Organisations group -->
                    @php $groupActive = $isGroupActive($orgItems); @endphp
                    <div x-data="{ open: {{ $groupActive ? 'true' : "localStorage.getItem('sidebar_org_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_org_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $groupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Organisations</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($orgItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            {{-- TASK-1694 bug AM — une entree marquee `accent` garde sa
                                 couleur propre tant qu'elle n'est PAS active. Active, elle
                                 reprend le fond commun : l'indication « vous etes ici »
                                 doit rester la meme partout, sinon deux entrees actives ne
                                 se ressembleraient plus. --}}
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive
                                          ? 'bg-indigo-600 text-white'
                                          : (($item['accent'] ?? false)
                                              ? 'text-amber-300 font-semibold hover:text-amber-200 hover:bg-amber-500/10'
                                              : 'text-gray-400 hover:text-white hover:bg-gray-800') }}"
                               @if($item['accent'] ?? false) data-admin-nav-accent="{{ $item['route'] }}" @endif>
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                                @if($item['route'] === 'admin.reports' && ($pendingReportsCount ?? 0) > 0)
                                <span class="ml-auto bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center font-bold">{{ $pendingReportsCount }}</span>
                                @endif
                                @if($item['route'] === 'admin.bug-reports' && ($pendingChildSafetyReportsCount ?? 0) > 0)
                                <span class="ml-auto bg-red-700 text-white text-xs rounded-full px-1.5 h-5 flex items-center justify-center font-bold ring-2 ring-red-300" title="{{ __('bugs.categories.child_safety') }}" data-admin-child-safety-count>{{ $pendingChildSafetyReportsCount }}</span>
                                @endif
                                @if($item['route'] === 'admin.bug-reports' && ($pendingBugReportsCount ?? 0) > 0)
                                <span class="ml-auto bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center font-bold">{{ $pendingBugReportsCount }}</span>
                                @endif
                                @if($item['route'] === 'admin.organization-requests' && ($pendingOrganizationRequestsCount ?? 0) > 0)
                                <span class="ml-auto bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center font-bold">{{ $pendingOrganizationRequestsCount }}</span>
                                @endif
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Outils group -->
                    @php
                        $outilsGroupActive = $isGroupActive($outilsItems);
                    @endphp
                    <div x-data="{ open: {{ $outilsGroupActive ? 'true' : "localStorage.getItem('sidebar_outils_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_outils_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $outilsGroupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Outils</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($outilsItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Stats group -->
                    @php
                        $statsGroupActive = $isGroupActive($statsItems);
                    @endphp
                    <div x-data="{ open: {{ $statsGroupActive ? 'true' : "localStorage.getItem('sidebar_stats_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_stats_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $statsGroupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">Stats, Logs et compta</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($statsItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- IA group (TASK-1305 : ordre = parcours SuperAdmin, point d'entree
                         cross-org Organizations & IA en tete, reglages plateforme juste apres) -->
                    @php
                        $iaGroupActive = $isGroupActive($iaItems);
                    @endphp
                    <div x-data="{ open: {{ $iaGroupActive ? 'true' : "localStorage.getItem('sidebar_ia_open') !== 'false'" }} }">
                        <button @click.stop="open = !open; localStorage.setItem('sidebar_ia_open', open)"
                                class="flex items-center gap-2 w-full px-3 py-2 rounded-lg text-sm transition text-left
                                       {{ $iaGroupActive ? 'text-indigo-400' : 'text-gray-500 hover:text-gray-300' }}">
                            <svg class="w-3 h-3 transition-transform duration-200 flex-shrink-0"
                                 :class="{'rotate-180': !open}"
                                 fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                            <span class="text-xs font-semibold uppercase tracking-wider">IA</span>
                        </button>
                        <div x-show="open" x-cloak
                             x-transition:enter="transition ease-out duration-200"
                             x-transition:enter-start="opacity-0 scale-y-95"
                             x-transition:enter-end="opacity-100 scale-y-100"
                             x-transition:leave="transition ease-in duration-150"
                             x-transition:leave-start="opacity-100 scale-y-100"
                             x-transition:leave-end="opacity-0 scale-y-95"
                             class="origin-top">
                            @foreach($iaItems as $item)
                            @php $itemActive = $isNavActive($item['route']); @endphp
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center gap-3 px-3 py-2 pl-7 rounded-lg text-sm transition
                                      {{ $itemActive ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:text-white hover:bg-gray-800' }}">
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/>
                                </svg>
                                {{ $item['label'] }}
                            </a>
                            @endforeach
                        </div>
                    </div>
                </nav>

                <!-- Retour à l'app + Déconnexion -->
                @php
                    $returnOrg = auth()->user()->organization;
                    $returnUrl = $returnOrg
                        ? route('organization.dashboard', ['organization' => $returnOrg->slug])
                        : url('/dashboard');
                @endphp
                <div class="px-3 pb-4 border-t border-gray-700 pt-3 space-y-1">
                    <a href="{{ $returnUrl }}" class="flex items-center gap-3 px-3 py-2 rounded-lg text-sm text-gray-400 hover:text-white hover:bg-gray-800 transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/></svg>
                        Retour à l'app
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex items-center gap-3 w-full px-3 py-2 rounded-lg text-sm text-gray-400 hover:text-white hover:bg-gray-800 transition">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            {{ __('auth.logout') }}
                        </button>
                    </form>
                </div>
            </aside>

            <!-- Main content -->
            <div class="flex-1 flex flex-col min-w-0">
                <!-- Top bar -->
                <header class="bg-white dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 px-6 py-3 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <button @click="sidebarOpen = !sidebarOpen" class="lg:hidden p-2 text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                            </svg>
                        </button>
                        <h1 class="font-semibold text-gray-900 dark:text-gray-100">{{ $title ?? 'Administration' }}</h1>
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
        {{-- TASK-1753 — un toast qui porte un LIEN ne s'efface pas tout seul.

             La decision n°3 de Cyril demande un flash avec un lien « voir la
             fiche ». Mesure : ce bandeau rend `{{ session('success') }}`, donc
             ECHAPPE — une ancre glissee dans le message sortirait en texte brut.
             L'URL voyage par une cle de session distincte, `flash_action`, et
             c'est ici qu'elle devient une vraie ancre.

             Et un lien qui disparait au bout de 4,5 secondes n'est pas un lien :
             le compte a rebours n'est arme que lorsqu'il n'y a rien a cliquer.
             Sans `flash_action`, le comportement est inchange — la bascule est
             purement additive. --}}
        <div x-data="{ show: true }" x-show="show"
             @if(! session('flash_action')) x-init="setTimeout(() => show = false, 4500)" @endif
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
                <p class="text-sm font-medium flex-1">
                    {{ session('success') }}
                    @if(session('flash_action'))
                        <a href="{{ session('flash_action')['url'] }}"
                           class="ml-1 whitespace-nowrap font-semibold underline underline-offset-2 hover:no-underline"
                           data-flash-action>{{ session('flash_action')['label'] }}</a>
                    @endif
                </p>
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
        @livewireScripts
    </body>
</html>
