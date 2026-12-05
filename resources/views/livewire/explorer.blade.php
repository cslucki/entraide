<div>
    <style>
        .no-scrollbar::-webkit-scrollbar { display: none; }
    </style>
    <!-- Tabs + bouton publier -->
    <div class="flex items-center justify-between border-b border-gray-200 dark:border-gray-700 mb-6">
        <div class="flex min-w-0 overflow-x-auto no-scrollbar" style="scrollbar-width: none;">
            <button wire:click="switchTab('requests')"
                class="shrink-0 whitespace-nowrap px-4 sm:px-6 py-3 text-sm font-medium transition {{ $tab === 'requests' ? 'border-b-2 border-indigo-600 text-indigo-600' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400' }}">
                {{ __('explorer.requests') }}
            </button>
            <button wire:click="switchTab('services')"
                class="shrink-0 whitespace-nowrap px-4 sm:px-6 py-3 text-sm font-medium transition {{ $tab === 'services' ? 'border-b-2 border-indigo-600 text-indigo-600' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400' }}">
                {{ __('explorer.services') }}
            </button>
            {{-- TASK-1916 C3 — les archives des entraides, un onglet comme les deux autres. --}}
            <button wire:click="switchTab('completed')" data-explorer-tab="completed"
                class="shrink-0 whitespace-nowrap px-4 sm:px-6 py-3 text-sm font-medium transition {{ $tab === 'completed' ? 'border-b-2 border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-300' : 'text-gray-500 hover:text-gray-700 dark:text-gray-400' }}">
                {{ __('explorer.completed') }}
            </button>
        </div>
        @php
            $_orgSlug = $organization?->slug;
            $_servicesCreateHref = $_orgSlug ? route('organization.services.create', ['organization' => $_orgSlug]) : route('services.create');
            $_requestsCreateHref = $_orgSlug ? route('organization.requests.create', ['organization' => $_orgSlug]) : route('requests.create');
        @endphp
        {{-- TASK-1812 correctif 01 — sur smartphone, ce bouton fait doublon
             avec le FAB (`components/mobile-fab.blade.php`), qui propose deja
             « Demander/Proposer de l'aide ». Le FAB est `md:hidden` : ce
             bouton prend le relais a partir de `md`, jamais avant, pour ne
             jamais laisser l'ecran sans aucun moyen de creer. --}}
        @auth
        <div class="pb-1">
            @if($tab === 'services')
            <a href="{{ $_servicesCreateHref }}" class="hidden md:inline-flex items-center justify-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-lg transition active:scale-95">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>{{ __('explorer.offer_service') }}</span>
            </a>
            @else
            <a href="{{ $_requestsCreateHref }}" class="hidden md:inline-flex items-center justify-center gap-2 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-lg transition active:scale-95">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>{{ __('explorer.create_request', ['request' => __('explorer.request')]) }}</span>
            </a>
            @endif
        </div>
        @endauth
    </div>

    {{-- TASK-1812 correctif 01 — raccourcis vers les listes personnelles de
         l'utilisateur. Les trois pages existent deja (`dashboard.requests`,
         `dashboard.services`, `favorites.index`) : on y ajoute seulement un
         acces direct depuis l'Entraide. Scrollable horizontalement sur
         smartphone (meme recette que la rangee de categories plus bas),
         `md:overflow-visible` au-dela puisque la largeur suffit alors. --}}
    @auth
    @php
        $_myRequestsHref = $_orgSlug ? route('organization.dashboard.requests', ['organization' => $_orgSlug]) : route('dashboard.requests');
        $_myServicesHref = $_orgSlug ? route('organization.dashboard.services', ['organization' => $_orgSlug]) : route('dashboard.services');
        $_myFavoritesHref = $_orgSlug ? route('organization.favorites.index', ['organization' => $_orgSlug]) : route('favorites.index');
    @endphp
    <div class="flex gap-2 overflow-x-auto md:overflow-visible pb-2 md:pb-0 mb-4 -mx-2 md:mx-0 px-2 md:px-0 no-scrollbar" style="scrollbar-width: none; -ms-overflow-style: none;">
        <a href="{{ $_myRequestsHref }}" class="shrink-0 inline-flex items-center gap-2 px-4 py-2 h-10 rounded-full text-sm font-medium border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:border-indigo-400 hover:text-indigo-600 dark:hover:text-indigo-300 transition whitespace-nowrap active:scale-95">
            <svg class="w-4 h-4 text-orange-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ __('dashboard.my_requests') }}
        </a>
        <a href="{{ $_myServicesHref }}" class="shrink-0 inline-flex items-center gap-2 px-4 py-2 h-10 rounded-full text-sm font-medium border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:border-indigo-400 hover:text-indigo-600 dark:hover:text-indigo-300 transition whitespace-nowrap active:scale-95">
            <svg class="w-4 h-4 text-indigo-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            {{ __('dashboard.my_services') }}
        </a>
        <a href="{{ $_myFavoritesHref }}" class="shrink-0 inline-flex items-center gap-2 px-4 py-2 h-10 rounded-full text-sm font-medium border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 hover:border-indigo-400 hover:text-indigo-600 dark:hover:text-indigo-300 transition whitespace-nowrap active:scale-95">
            <svg class="w-4 h-4 text-red-400 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
            {{ __('dashboard.my_favorites') }}
        </a>
    </div>
    @endauth

    <!-- Filtres -->
    <div class="mb-6 space-y-3">
        <!-- Recherche + Tri -->
        <div class="flex gap-3 overflow-x-auto md:overflow-visible pb-2 md:pb-0 -mx-2 md:mx-0 px-2 md:px-0 no-scrollbar" style="scrollbar-width: none; -ms-overflow-style: none;">
            <div class="relative shrink-0 w-48 sm:flex-1 sm:min-w-[200px]">
                <input wire:model.live.debounce.300ms="search" type="text" placeholder="{{ __('explorer.search_placeholder') }}"
                    class="w-full pl-9 pr-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-transparent text-sm">
                <svg class="absolute left-3 top-2.5 w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
            @if($tab !== 'completed')
            <select wire:model.live="sortBy"
                class="shrink-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-sm">
                <option value="latest">{{ __('explorer.sort_latest') }}</option>
                <option value="points_asc">{{ __('explorer.sort_points_asc') }}</option>
                <option value="points_desc">{{ __('explorer.sort_points_desc') }}</option>
                <option value="rating">{{ __('explorer.sort_rating') }}</option>
            </select>
            @endif
            <select wire:model.live="deliveryMode"
                class="shrink-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-sm">
                <option value="">{{ __('explorer.delivery_all') }}</option>
                <option value="remote">{{ __('explorer.delivery_remote') }}</option>
                <option value="onsite">{{ __('explorer.delivery_onsite') }}</option>
            </select>
            @if($tab === 'services')
            <select wire:model.live="minRating"
                class="shrink-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 text-sm">
                <option value="0">{{ __('explorer.ratings_all') }}</option>
                <option value="1">★ ≥ 1</option>
                <option value="2">★★ ≥ 2</option>
                <option value="3">★★★ ≥ 3</option>
                <option value="4">★★★★ ≥ 4</option>
                <option value="5">★★★★★ = 5</option>
            </select>
            @endif
        </div>

        <!-- Catégories -->
        <div class="flex items-center gap-2"
            x-data="{
                canScrollLeft: false,
                canScrollRight: false,
                updateCategoryScroll() {
                    const el = this.$refs.categoryScroller;
                    this.canScrollLeft = el.scrollLeft > 1;
                    this.canScrollRight = el.scrollLeft + el.clientWidth < el.scrollWidth - 1;
                },
                scrollCategories(direction) {
                    const el = this.$refs.categoryScroller;
                    el.scrollBy({ left: direction * Math.round(el.clientWidth * 0.75), behavior: 'smooth' });
                    window.setTimeout(() => this.updateCategoryScroll(), 250);
                },
            }"
            x-init="$nextTick(() => updateCategoryScroll()); window.addEventListener('resize', () => updateCategoryScroll())"
            wire:key="category-scroller-{{ $tab }}-{{ count($selectedCategories) }}-{{ count($selectedSkills) }}-{{ $search }}-{{ $deliveryMode }}-{{ $minRating }}">
            <button type="button"
                :class="canScrollLeft ? 'hidden md:inline-flex' : 'hidden'"
                class="h-9 w-9 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:border-indigo-500 dark:hover:text-indigo-300"
                aria-label="{{ __('ui.scroll_left') }}"
                @click="scrollCategories(-1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </button>

            <div x-ref="categoryScroller" @scroll="updateCategoryScroll()" class="flex min-w-0 flex-1 overflow-x-auto snap-x gap-2 pb-2 -mx-2 px-2 no-scrollbar" style="scrollbar-width: none; -ms-overflow-style: none;">
                @foreach($categories as $cat)
                <button wire:click="toggleCategory('{{ $cat->id }}')"
                    class="shrink-0 px-4 py-2 h-10 rounded-full text-sm font-medium border transition whitespace-nowrap {{ in_array($cat->id, $selectedCategories) ? 'text-white border-transparent shadow-sm' : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:border-indigo-400 active:scale-95' }}"
                    style="{{ in_array($cat->id, $selectedCategories) ? 'background-color:'.$cat->color.';border-color:'.$cat->color : '' }}">
                    {{ $cat->displayName('transactions') }}
                </button>
                @endforeach
                @if(!empty($selectedCategories) || $tagFilter || $deliveryMode || $search || $minRating || !empty($selectedSkills))
                <button wire:click="$set('selectedCategories', []); $set('tagFilter', ''); $set('deliveryMode', ''); $set('search', ''); $set('minRating', 0); $set('selectedSkills', [])"
                    class="shrink-0 px-4 py-2 h-10 rounded-full text-xs font-medium border border-red-300 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20 whitespace-nowrap active:scale-95">
                    {{ __('explorer.reset_filters') }}
                </button>
                @endif
            </div>

            <button type="button"
                :class="canScrollRight ? 'hidden md:inline-flex' : 'hidden'"
                class="h-9 w-9 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:border-indigo-500 dark:hover:text-indigo-300"
                aria-label="{{ __('ui.scroll_right') }}"
                @click="scrollCategories(1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>

        <!-- Compétences (sous-filtre quand une catégorie est sélectionnée) -->
        @if(!empty($selectedCategories))
        @php $visibleSkills = $categories->whereIn('id', $selectedCategories)->flatMap(fn($c) => $c->skills); @endphp
        @if($visibleSkills->isNotEmpty())
        {{-- TASK-1910 C6 — la rangee des sous-categories defile comme celle des
             categories : fleches a partir de `md` (sans elles, une souris ne
             peut pas faire defiler une rangee sans barre de defilement), glisser
             au doigt sur smartphone. --}}
        <div class="flex items-center gap-2 ml-2 pl-2 border-l-2 border-indigo-200 dark:border-indigo-700" data-explorer-skills
            x-data="{
                canScrollLeft: false,
                canScrollRight: false,
                update() {
                    const el = this.$refs.skillScroller;
                    this.canScrollLeft = el.scrollLeft > 1;
                    this.canScrollRight = el.scrollLeft + el.clientWidth < el.scrollWidth - 1;
                },
                scroll(direction) {
                    const el = this.$refs.skillScroller;
                    el.scrollBy({ left: direction * Math.round(el.clientWidth * 0.75), behavior: 'smooth' });
                    window.setTimeout(() => this.update(), 250);
                },
            }"
            x-init="$nextTick(() => update()); window.addEventListener('resize', () => update())"
            wire:key="skill-scroller-{{ $tab }}-{{ implode('-', $selectedCategories) }}-{{ count($selectedSkills) }}">
            <span class="self-center text-xs text-gray-400 dark:text-gray-500 shrink-0">{{ __('explorer.skills_label') }}</span>
            <button type="button" data-skills-scroll-left
                :class="canScrollLeft ? 'hidden md:inline-flex' : 'hidden'"
                class="h-8 w-8 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:border-indigo-500 dark:hover:text-indigo-300"
                aria-label="{{ __('ui.scroll_left') }}" @click="scroll(-1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
            </button>
            <div x-ref="skillScroller" @scroll="update()" class="flex min-w-0 flex-1 overflow-x-auto snap-x gap-2 py-1 no-scrollbar" style="scrollbar-width: none; -ms-overflow-style: none;">
                @foreach($visibleSkills as $skill)
                <button wire:click="toggleSkill('{{ $skill->id }}')"
                    class="shrink-0 px-3 py-1.5 h-9 rounded-full text-xs font-medium border transition whitespace-nowrap {{ in_array($skill->id, $selectedSkills) ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm active:scale-95' : 'bg-white dark:bg-gray-800 text-gray-600 dark:text-gray-400 border-gray-200 dark:border-gray-600 hover:border-indigo-400 active:scale-95' }}">
                    {{ $skill->name }}
                </button>
                @endforeach
            </div>
            <button type="button" data-skills-scroll-right
                :class="canScrollRight ? 'hidden md:inline-flex' : 'hidden'"
                class="h-8 w-8 shrink-0 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-500 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400 dark:hover:border-indigo-500 dark:hover:text-indigo-300"
                aria-label="{{ __('ui.scroll_right') }}" @click="scroll(1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
            </button>
        </div>
        @endif
        @endif

        <!-- Tag actif -->
        @if($tagFilter)
        <div class="flex items-center gap-2">
            <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('explorer.tag_label') }}</span>
            <span class="flex items-center gap-1 px-2 py-0.5 bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300 rounded text-sm">
                #{{ $tagFilter }}
                <button wire:click="$set('tagFilter', '')" class="ml-1 text-indigo-400 hover:text-indigo-700">×</button>
            </span>
        </div>
        @endif


    </div>

    {{-- TASK-1697 — le filtre par auteur est pose par une URL venue de
         l'annuaire. Sans ce bandeau, on atterrit sur une liste filtree sans
         savoir POURQUOI ni comment en sortir. --}}
    @if($membreFiltre)
    <div class="mb-5 flex flex-wrap items-center gap-2" data-member-filter="{{ $membreFiltre->id }}">
        <span class="inline-flex items-center gap-2 rounded-full bg-indigo-50 dark:bg-indigo-900/20 px-3 py-1 text-xs font-medium text-indigo-700 dark:text-indigo-300">
            {{ __('explorer.member_filter_label', ['name' => $membreFiltre->fullName]) }}
            <button type="button" wire:click="clearMember" data-member-filter-clear
                    title="{{ __('explorer.member_filter_clear') }}"
                    aria-label="{{ __('explorer.member_filter_clear') }}"
                    class="text-indigo-500 hover:text-indigo-800 dark:hover:text-indigo-100">&times;</button>
        </span>
    </div>
    @elseif($filtreImpossible)
    <div class="mb-5" data-member-filter-unknown>
        <span class="inline-flex items-center gap-2 rounded-full bg-amber-50 dark:bg-amber-900/20 px-3 py-1 text-xs font-medium text-amber-800 dark:text-amber-300">
            {{ __('explorer.member_filter_unknown') }}
            <button type="button" wire:click="clearMember" data-member-filter-clear
                    title="{{ __('explorer.member_filter_clear') }}"
                    class="text-amber-600 hover:text-amber-900 dark:hover:text-amber-100">&times;</button>
        </span>
    </div>
    @endif

    <!-- Résultats -->
    <div wire:loading.class="opacity-50 transition-opacity">
        @if($tab === 'services')
            @if($items->isEmpty())
                <p class="text-center text-gray-500 dark:text-gray-400 py-16">{{ __('explorer.no_services') }}</p>
            @else
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
                    @foreach($items as $service)
                    <div class="{{ auth()->id() === $service->user_id ? 'bg-indigo-50 dark:bg-indigo-900/20 border-indigo-300 dark:border-indigo-700' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700' }} rounded-xl shadow-sm border hover:shadow-md transition overflow-hidden flex flex-col active:scale-[0.98] relative" data-explorer-card>
                        {{-- TASK-1910 C6 — TOUTE la carte mene au detail : le lien est
                             « etire » sur la carte (pseudo-element `after:inset-0`). Le
                             profil, le favori et les tags passent au-dessus (`relative z-10`). --}}
                        <a href="{{ $_orgSlug ? route('organization.services.show', ['organization' => $_orgSlug, 'service' => $service->publicRouteKey()]) : route('services.show', $service->publicRouteKey()) }}" class="block p-4 sm:p-5 flex-1 after:absolute after:inset-0 after:content-['']" data-explorer-card-link>
                            <div class="flex items-center justify-between mb-3">
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" style="background-color:{{ $service->category->color }}">
                                    {{ $service->category->displayName('transactions') }}
                                </span>
                                {{-- TASK-1754 §9.1 — les cartes de l'explorateur disent le temps. --}}
                                <span class="text-indigo-600 dark:text-indigo-400 font-bold text-sm" data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::libelle($service->points_cost) }}</span>
                                {{-- TASK-1756 — le grand nombre d'un atelier est le temps de
                                     la SEANCE ENTIERE. Sans cette mention, la carte annonce
                                     « 45 min » pour une place qui en coute 15 : exactement le
                                     defaut corrige sur la page d'annonce, sur l'autre surface
                                     ou le membre decide de cliquer. --}}
                                @if(\App\Support\Entraide\Atelier::estGroupe($service))
                                    <span class="block text-[11px] font-normal text-gray-500 dark:text-gray-400"
                                          data-entraide-atelier-carte>
                                        {{ __('entraide.atelier.carte', ['temps' => \App\Support\Entraide\TempsPartage::duree(\App\Support\Entraide\Atelier::partMaximale($service), offertSiZero: false)]) }}
                                    </span>
                                @endif
                            </div>
                            <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-1 line-clamp-1">{{ $service->title }}</h3>
                            <p class="text-gray-500 dark:text-gray-400 text-sm line-clamp-2 mb-3">{{ $service->description }}</p>
                            <div class="flex flex-wrap gap-1 mb-3">
                                @foreach($service->skills->take(3) as $skill)
                                <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded text-xs">{{ $skill->name }}</span>
                                @endforeach
                            </div>
                            <!-- Tags cliquables -->
                            @if($service->tags->isNotEmpty())
                            <div class="flex flex-wrap gap-1 mb-3">
                                @foreach($service->tags as $tag)
                                <button wire:click.prevent="filterByTag('{{ $tag->slug }}')" type="button"
                                    class="relative z-10 px-2 py-0.5 rounded text-xs transition {{ $tagFilter === $tag->slug ? 'bg-indigo-600 text-white' : 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-300 hover:bg-indigo-100' }}">
                                    #{{ $tag->name }}
                                </button>
                                @endforeach
                            </div>
                            @endif
                        </a>
                        <div class="px-4 sm:px-5 pb-4 flex items-center justify-between">
                            <a href="{{ $_orgSlug ? route('organization.profile.show', ['organization' => $_orgSlug, 'user' => $service->user->profileRouteKey()]) : route('profile.show', $service->user->profileRouteKey()) }}"
                               data-explorer-card-profile
                               class="relative z-10 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                                <img src="{{ $service->user->avatar_url }}" class="w-5 h-5 rounded-full" alt="">
                                {{ $service->user->fullName }}
                                @if($service->user->rating)
                                <span class="text-yellow-500">★ {{ number_format($service->user->rating, 1) }}</span>
                                @endif
                            </a>
                            @auth
                            @if(auth()->id() !== $service->user_id)
                            <form method="POST" action="{{ $_orgSlug ? route('organization.favorites.toggle', ['organization' => $_orgSlug, 'service' => $service]) : route('favorites.toggle', $service) }}" class="relative z-10">
                                @csrf
                                @php $faved = isset($favoritedIds[$service->id]); @endphp
                                <button type="submit" title="{{ $faved ? __('explorer.remove_favorite') : __('explorer.add_favorite') }}"
                                    class="{{ $faved ? 'text-red-500' : 'text-gray-300 hover:text-red-400' }} transition">
                                    <svg class="w-5 h-5 fill-current" viewBox="0 0 24 24"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                </button>
                            </form>
                            @endif
                            @endauth
                        </div>
                    </div>
                    @endforeach
                </div>

                <!-- Scroll infini -->
                @if($hasMore)
                <div class="mt-6 sm:mt-8 text-center">
                    <button wire:click="loadMore" class="w-full sm:w-auto px-6 py-3 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition active:scale-[0.98]">
                        <span wire:loading.remove wire:target="loadMore">{{ __('explorer.load_more') }}</span>
                        <span wire:loading wire:target="loadMore">{{ __('ui.loading') }}</span>
                    </button>
                </div>
                @endif
            @endif
        @elseif($tab === 'completed')
            {{-- TASK-1916 C3 — Entraides realisees, fiches bento. --}}
            @if($items->isEmpty())
                <p class="mx-auto max-w-md py-16 text-center text-gray-500 dark:text-gray-400" data-entraides-vide>{{ __('explorer.completed_empty') }}</p>
            @else
                <p class="mb-5 max-w-prose text-[15px] leading-relaxed text-gray-600 dark:text-gray-300">{{ __('explorer.completed_intro') }}</p>
                <div class="flex flex-col gap-4 sm:gap-5" data-entraides-realisees>
                    @foreach($items as $fiche)
                        <x-explorer.entraide-realisee :fiche="$fiche" wire:key="entraide-{{ $fiche->cle }}" />
                    @endforeach
                </div>

                @if($hasMore)
                <div class="mt-6 sm:mt-8 text-center">
                    <button wire:click="loadMore" class="w-full sm:w-auto px-6 py-3 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm font-semibold text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition active:scale-[0.98]" data-entraides-plus>
                        <span wire:loading.remove wire:target="loadMore">{{ __('explorer.completed_load_more') }}</span>
                        <span wire:loading wire:target="loadMore">{{ __('ui.loading') }}</span>
                    </button>
                </div>
                @endif
            @endif
        @else
            @if($items->isEmpty())
                <p class="text-center text-gray-500 dark:text-gray-400 py-16">{{ __('explorer.no_requests') }}</p>
            @else
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
                    @foreach($items as $request)
                    <div class="{{ auth()->id() === $request->user_id ? 'bg-indigo-50 dark:bg-indigo-900/20 border-indigo-300 dark:border-indigo-700' : 'bg-white dark:bg-gray-800 border-gray-200 dark:border-gray-700' }} rounded-xl shadow-sm border overflow-hidden active:scale-[0.98] relative hover:shadow-md transition" data-explorer-card>
                        <div class="p-4 sm:p-5">
                            <div class="flex items-center justify-between mb-3">
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" style="background-color:{{ $request->category->color }}">
                                    {{ $request->category->displayName('transactions') }}
                                </span>
                                <span class="text-green-600 dark:text-green-400 font-bold text-sm">
                                    {{-- TASK-1754 §9.1 — fourchette formatee en temps. --}}
                                    <span data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::duree($request->budget_min, offertSiZero: false) }}{{ $request->budget_max ? ' – '.\App\Support\Entraide\TempsPartage::duree($request->budget_max, offertSiZero: false) : '+' }}</span>
                                </span>
                            </div>
                            {{-- TASK-1910 C6 — lien etire : toute la carte mene au detail,
                                 sauf le profil (au-dessus, `relative z-10`). --}}
                            @if($request->skill)
                            <span class="mb-2 inline-block px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded text-xs" data-explorer-request-skill>{{ $request->skill->name }}</span>
                            @endif
                            <a href="{{ $_orgSlug ? route('organization.requests.show', ['organization' => $_orgSlug, 'request' => $request->publicRouteKey()]) : route('requests.show', $request->publicRouteKey()) }}"
                               class="block after:absolute after:inset-0 after:content-['']" data-explorer-card-link>
                                <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-1 line-clamp-1 hover:text-indigo-600">{{ $request->title }}</h3>
                            </a>
                            <p class="text-gray-500 dark:text-gray-400 text-sm line-clamp-2 mb-3">{{ $request->description }}</p>
                            <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 mb-3">
                                <a href="{{ $_orgSlug ? route('organization.profile.show', ['organization' => $_orgSlug, 'user' => $request->user->profileRouteKey()]) : route('profile.show', $request->user->profileRouteKey()) }}"
                                   data-explorer-card-profile
                                   class="relative z-10 flex items-center gap-2 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                                    <img src="{{ $request->user->avatar_url }}" class="w-5 h-5 rounded-full" alt="">
                                    {{ $request->user->fullName }}
                                </a>
                                @if($request->deadline)
                                <span class="ml-auto">⏰ {{ $request->deadline->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>

                @if($hasMore)
                <div class="mt-6 sm:mt-8 text-center">
                    <button wire:click="loadMore" class="w-full sm:w-auto px-6 py-3 sm:py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition active:scale-[0.98]">
                        <span wire:loading.remove wire:target="loadMore">{{ __('explorer.load_more') }}</span>
                        <span wire:loading wire:target="loadMore">{{ __('ui.loading') }}</span>
                    </button>
                </div>
                @endif
            @endif
        @endif
    </div>

    <!-- Skeleton loader pendant les changements de filtre -->
    <div wire:loading.flex wire:target="updatedSearch,toggleCategory,updatedDeliveryMode,updatedSortBy,switchTab"
        class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 mt-0">
        @for($i = 0; $i < 6; $i++)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5 animate-pulse {{ $i >= 3 ? 'hidden sm:block' : '' }}">
            <div class="flex justify-between mb-3">
                <div class="h-5 bg-gray-200 dark:bg-gray-700 rounded-full w-24"></div>
                <div class="h-5 bg-gray-200 dark:bg-gray-700 rounded w-12"></div>
            </div>
            <div class="h-4 bg-gray-200 dark:bg-gray-700 rounded w-3/4 mb-2"></div>
            <div class="h-3 bg-gray-200 dark:bg-gray-700 rounded w-full mb-1"></div>
            <div class="h-3 bg-gray-200 dark:bg-gray-700 rounded w-5/6 mb-4"></div>
            <div class="flex gap-1">
                <div class="h-5 bg-gray-200 dark:bg-gray-700 rounded w-16"></div>
                <div class="h-5 bg-gray-200 dark:bg-gray-700 rounded w-20"></div>
            </div>
        </div>
        @endfor
    </div>
</div>
