<x-app-layout :title="$service->title">
    @php
        $_serviceOrgSlug = request()->route('organization');
        $_serviceExplorerHref = ($_serviceOrgSlug && Route::has('organization.explorer') ? route('organization.explorer', ['organization' => $_serviceOrgSlug]) : route('explorer')).'?tab=services';
        $_serviceProfileHref = $_serviceOrgSlug && Route::has('organization.profile.show') ? route('organization.profile.show', ['organization' => $_serviceOrgSlug, 'user' => $service->user->profileRouteKey()]) : route('profile.show', $service->user->profileRouteKey());
        $_serviceReportAction = $_serviceOrgSlug && Route::has('organization.reports.service') ? route('organization.reports.service', ['organization' => $_serviceOrgSlug, 'service' => $service]) : route('reports.service', $service);
        $_serviceTxStoreAction = $_serviceOrgSlug && Route::has('organization.transactions.store') ? route('organization.transactions.store', ['organization' => $_serviceOrgSlug]) : route('transactions.store');
        $_serviceEditHref = $_serviceOrgSlug && Route::has('organization.services.edit') ? route('organization.services.edit', ['organization' => $_serviceOrgSlug, 'service' => $service]) : route('services.edit', $service);
        // TASK-1754 §4 — la conversation deja ouverte, dans la surface courante.
        $_serviceConversationHref = ($echangeActif ?? null)
            ? ($_serviceOrgSlug && Route::has('organization.messages.show')
                ? route('organization.messages.show', ['organization' => $_serviceOrgSlug, 'transaction' => $echangeActif])
                : route('messages.show', $echangeActif))
            : null;
    @endphp
    {{-- Desktop topbar --}}
    <div class="hidden md:flex items-center gap-3 px-4 sm:px-6 lg:px-8 py-3 border-b border-gray-200 dark:border-gray-700 bg-[var(--bp-surface)] sticky top-0 z-30">
        <a href="{{ $_serviceExplorerHref }}" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 flex-shrink-0" aria-label="{{ __('services.show.back') }}">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        {{-- TASK-1935 P7 (suite, decision Cyril 05/12) — « Entraide », comme la page d'une demande :
             le nom de la page vers laquelle la fleche ramene. --}}
        <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" data-service-topbar-title>{{ __('navigation.exchanges') }}</span>
        <span class="ml-auto px-2 py-0.5 rounded-full text-xs font-medium text-white shrink-0" style="background-color:{{ $service->category->color }}">{{ $service->category->displayName('transactions') }}</span>
    </div>

    <x-page-container width="7xl">
        @if($isPaused)
        <div class="mb-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 text-yellow-800 dark:text-yellow-300 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            {{ __('services.show.paused_banner') }}
            <a href="{{ $_serviceEditHref }}" class="ml-auto font-medium underline">{{ __('services.show.edit') }}</a>
        </div>
        @endif

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="p-6">
                <!-- Header -->
                <div class="flex items-start justify-between mb-4">
                    <div class="flex-1">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" style="background-color:{{ $service->category->color }}">
                            {{ $service->category->displayName('transactions') }}
                        </span>
                        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $service->title }}</h1>
                    </div>
                    <div class="flex items-start gap-3 ml-4">
                        @auth
                        @if(auth()->id() !== $service->user_id)
                        <form method="POST" action="{{ $_serviceOrgSlug ? route('organization.favorites.toggle', ['organization' => $_serviceOrgSlug, 'service' => $service]) : route('favorites.toggle', $service) }}" class="flex-shrink-0 mt-1">
                            @csrf
                            <button type="submit" title="{{ $isFavorited ? __('explorer.remove_favorite') : __('explorer.add_favorite') }}"
                                class="p-2 rounded-lg border {{ $isFavorited ? 'border-red-300 bg-red-50 dark:bg-red-900/20 text-red-500' : 'border-gray-200 dark:border-gray-600 text-gray-400 hover:text-red-400 hover:border-red-300' }} transition">
                                <svg class="w-5 h-5" fill="{{ $isFavorited ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
                                </svg>
                            </button>
                        </form>
                        @endif
                        @endauth
                        {{-- TASK-1754 §9.1 — le TEMPS en premier, les points en
                             sous-titre. « 1 point = 1 minute » est la regle du
                             produit depuis toujours ; l'ecran, lui, affichait un
                             prix. Arbitrage Q8 de Cyril : double affichage, les
                             membres gardent leurs reperes. --}}
                        <div class="text-right">
                            <p class="text-3xl font-bold text-indigo-600 dark:text-indigo-400" data-entraide-temps>
                                {{ \App\Support\Entraide\TempsPartage::duree($service->points_cost) }}
                            </p>
                            <p class="text-xs text-gray-500">
                                @if(\App\Support\Entraide\TempsPartage::estOffert($service->points_cost))
                                    {{ __('entraide.temps.sous_titre_offert') }}
                                @else
                                    {{ trans_choice('entraide.temps.sous_titre', (int) $service->points_cost, ['points' => (int) $service->points_cost]) }}
                                @endif
                            </p>
                            {{-- TASK-1756 §6.3 — sur un ATELIER, le temps annonce est
                                 celui de la SEANCE ENTIERE : il faut dire ce que chacun
                                 paiera, sinon le grand nombre se lit comme un prix
                                 individuel et effraie pour rien. --}}
                            @if(\App\Support\Entraide\Atelier::estGroupe($service))
                                <p class="mt-1 text-xs font-medium text-indigo-600 dark:text-indigo-400" data-entraide-atelier-prix>
                                    {{ __('entraide.atelier.prix_max', ['temps' => \App\Support\Entraide\TempsPartage::duree(\App\Support\Entraide\Atelier::partMaximale($service), offertSiZero: false)]) }}
                                </p>
                                <p class="mt-0.5 text-xs {{ \App\Support\Entraide\Atelier::estComplet($service) ? 'text-rose-600 dark:text-rose-400 font-medium' : 'text-gray-500' }}"
                                   data-entraide-atelier-places>
                                    {{ trans_choice('entraide.atelier.places_restantes', \App\Support\Entraide\Atelier::placesRestantes($service), ['count' => \App\Support\Entraide\Atelier::placesRestantes($service)]) }}
                                </p>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Author -->
                <div class="flex items-center gap-3 mb-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                    <img src="{{ $service->user->avatar_url }}" class="w-10 h-10 rounded-full" alt="">
                    <div>
                        <a href="{{ $_serviceProfileHref }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600">{{ $service->user->fullName }}</a>
                        <div class="flex items-center gap-2 text-xs text-gray-500">
                            <span>{{ __('marketplace.delivery.' . $service->delivery_mode) }}</span>
                            {{-- TASK-1694 bug AE — surface trouvee a l'inventaire, que la
                                 demande ne nommait pas (« et tous les autres endroits »). --}}
                            @if(availabilityIsShown() && $service->user->is_available)
                            <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 bg-green-500 rounded-full"></span>{{ __('profile.available') }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Description -->
                <div class="prose prose-sm dark:prose-invert max-w-none mb-6 text-gray-700 dark:text-gray-300">
                    {!! markdown($service->description, ['renderer' => ['soft_break' => "<br />\n"]]) !!}
                </div>

                @if($service->images->isNotEmpty())
                <div class="mb-6" x-data="{ imageOpen: false, imageUrl: null }" x-on:keydown.escape.window="imageOpen = false">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">{{ __('marketplace.images') }}</p>
                    <div class="flex flex-wrap gap-3">
                        @foreach($service->images as $img)
                        <button type="button" @click="imageUrl = @js($img->url); imageOpen = true" class="group block h-20 w-20 overflow-hidden rounded-lg border border-gray-200 bg-gray-100 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:border-gray-700 dark:bg-gray-700 dark:focus:ring-offset-gray-800">
                            <img src="{{ $img->thumbnail_url }}" alt="" loading="lazy" decoding="async" class="h-full w-full object-cover">
                        </button>
                        @endforeach
                    </div>

                    <div x-show="imageOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6" role="dialog" aria-modal="true">
                        <div x-show="imageOpen" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" @click="imageOpen = false"></div>

                        <div x-show="imageOpen" x-transition class="relative max-h-[88vh] w-full max-w-5xl overflow-hidden rounded-2xl bg-black shadow-2xl ring-1 ring-white/10">
                            <button type="button" @click="imageOpen = false" class="absolute right-3 top-3 z-10 inline-flex h-9 w-9 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur transition hover:bg-black/80 focus:outline-none focus:ring-2 focus:ring-white" aria-label="{{ __('ui.close') }}">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                            <img :src="imageUrl" alt="" class="max-h-[88vh] w-full object-contain">
                        </div>
                    </div>
                </div>
                @endif

                <!-- Skills & Tags -->
                @if($service->skills->isNotEmpty())
                <div class="mb-4">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">{{ __('services.show.skills') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($service->skills as $skill)
                        <span class="px-3 py-1 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 rounded-full text-sm">{{ $skill->name }}</span>
                        @endforeach
                    </div>
                </div>
                @endif

                @if($service->tags->isNotEmpty())
                <div class="mb-6">
                    <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">{{ __('services.show.tags') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($service->tags as $tag)
                        <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded text-xs">#{{ $tag->name }}</span>
                        @endforeach
                    </div>
                </div>
                @endif

                <!-- CTA -->
                @auth
                @if(auth()->id() !== $service->user_id)
                <!-- Signalement -->
                <div class="mb-4" x-data="{ open: false }">
                    <button @click="open = !open" class="text-xs text-gray-400 hover:text-red-500 transition">{{ __('services.show.report_button') }}</button>
                    <div x-show="open" x-cloak class="mt-2 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
                        <form method="POST" action="{{ $_serviceReportAction }}">
                            @csrf
                            <select name="reason" required class="w-full mb-2 px-3 py-2 border border-red-200 dark:border-red-700 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                                <option value="">{{ __('services.show.report_placeholder') }}</option>
                                <option value="Contenu inapproprié">{{ __('services.show.report_inappropriate') }}</option>
                                <option value="Arnaque ou fraude">{{ __('services.show.report_scam') }}</option>
                                <option value="Spam">{{ __('services.show.report_spam') }}</option>
                                <option value="Autre">{{ __('services.show.report_other') }}</option>
                            </select>
                            <textarea name="details" rows="2" placeholder="{{ __('services.show.report_details') }}"
                                class="w-full px-3 py-2 border border-red-200 dark:border-red-700 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm mb-2 resize-none"></textarea>
                            <button type="submit" class="px-3 py-1.5 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700">{{ __('services.show.report_submit') }}</button>
                        </form>
                    </div>
                </div>

                <div class="border-t border-gray-100 dark:border-gray-700 pt-6">
                    {{-- TASK-1707 M1 — sur 390px, `w-32` + un bouton `px-6` + le solde
                         depassaient la largeur : le solde sortait de
                         l'ecran. `flex-wrap` le fait passer a la ligne
                         au lieu de le pousser dehors ; a partir de `sm`
                         la rangee tient et rien ne change. --}}
                    @if(\App\Support\Entraide\Atelier::estComplet($service) && ! ($echangeActif ?? null))
                        {{-- Atelier COMPLET : le formulaire disparait. La garde
                             serveur reste (deux onglets, cache PWA), mais un
                             bouton qui ne peut que refuser est une promesse
                             qu'on ne tient pas. --}}
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-900/20 dark:text-rose-200"
                             data-entraide-atelier-complet>
                            {{ __('entraide.atelier.complet') }}
                        </div>
                    @elseif($echangeActif ?? null)
                        {{-- TASK-1754 §4.2a (maquette M1-B) — un echange est DEJA
                             en cours : le formulaire cede la place au chemin vers
                             la conversation.

                             Avant, la page rendait toujours le formulaire ; le
                             POST partait, et la garde serveur repondait par un
                             toast rouge SANS aucun lien vers la discussion
                             existante. Cul-de-sac reproduit en recette le
                             04/11. --}}
                        <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:border-blue-800/60 dark:bg-blue-900/20 dark:text-blue-200"
                             data-entraide-echange-actif>
                            {{ __('entraide.echange_en_cours', [
                                'date' => $echangeActif->created_at->translatedFormat('j F'),
                                'temps' => \App\Support\Entraide\TempsPartage::libelle($echangeActif->points_agreed ?? $echangeActif->points_proposed),
                            ]) }}
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ $_serviceConversationHref }}"
                               class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium"
                               data-entraide-discuter>
                                {{ __('entraide.discuter_avec', ['prenom' => $service->user->first_name ?: $service->user->name]) }}
                            </a>
                        </div>
                    @else
                    {{-- TASK-1707 M1 — sur 390px, `w-32` + un bouton `px-6` + le solde
                         depassaient la largeur. `flex-wrap` fait passer le solde a la
                         ligne au lieu de le pousser dehors. --}}
                    {{-- TASK-1754 §9.2 — la CONVERSATION d'abord, le montant ensuite.
                         Le champ de negociation etait la premiere chose qu'on voyait :
                         on marchandait le chiffre avant d'avoir dit bonjour. Il devient
                         un `hidden` au temps de l'annonce ; qui veut proposer autre
                         chose deplie le champ. L'ajustement complet reste disponible
                         dans la conversation. --}}
                    {{-- TASK-1756, defaut de recette du 05/11 — sur un atelier, le
                         bouton doit annoncer la PART, pas le prix de l'atelier
                         entier. Il affichait « Demander cette aide · 45 minutes »
                         juste sous « au maximum 15 min par personne », et
                         proposait reellement 45 : un membre a 40 min de solde se
                         faisait refuser une place a 15. Et le temps d'un atelier
                         ne se negocie pas, donc le lien d'ajustement disparait —
                         voir `Atelier::tempsNegociable()`. --}}
                    @php
                        $_tempsNegociable = \App\Support\Entraide\Atelier::tempsNegociable($service);
                        $_tempsPropose = $_tempsNegociable
                            ? (int) $service->points_cost
                            : \App\Support\Entraide\Atelier::partMaximale($service);
                    @endphp
                    <form method="POST" action="{{ $_serviceTxStoreAction }}"
                          x-data="{ autreTemps: false }"
                          class="flex flex-wrap items-center gap-3 sm:gap-4">
                        @csrf
                        <input type="hidden" name="service_id" value="{{ $service->id }}">
                        {{-- Un seul attribut `type` : en ecrire deux ferait garder
                             le PREMIER par le navigateur, et le champ resterait
                             visible sur un atelier. --}}
                        <input type="{{ $_tempsNegociable ? 'number' : 'hidden' }}"
                            name="points_proposed" value="{{ $_tempsPropose }}" min="0"
                            @if($_tempsNegociable) x-show="autreTemps" x-cloak @endif
                            data-entraide-autre-temps-champ
                            class="w-32 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                        <button type="submit" data-entraide-demander
                                class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium">
                            {{ __('services.show.request_this_help') }} · {{ \App\Support\Entraide\TempsPartage::duree($_tempsPropose) }}
                        </button>
                        @if($_tempsNegociable)
                            <button type="button" x-show="! autreTemps" x-on:click="autreTemps = true"
                                    class="text-xs text-indigo-600 underline hover:no-underline dark:text-indigo-400"
                                    data-entraide-negocier>
                                {{ __('entraide.proposer_autre_temps') }}
                            </button>
                        @endif
                        <span class="text-xs text-gray-500">{{ __('services.show.your_balance', ['temps' => \App\Support\Entraide\TempsPartage::solde(auth()->user()->points_balance)]) }}</span>
                    </form>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('entraide.conversation_d_abord') }}</p>
                    @if($errors->any())
                    <p class="text-red-500 text-sm mt-2">{{ $errors->first() }}</p>
                    @endif
                    @endif
                </div>
                @else
                <div class="border-t border-gray-100 dark:border-gray-700 pt-6 flex gap-3">
                    <a href="{{ $_serviceEditHref }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">{{ __('services.show.edit') }}</a>
                </div>
                @endif
                @endauth
            </div>
        </div>

        {{-- TASK-1786 — « Commentaires et suggestions » sous la proposition de service.

             Monte DANS la vue `show`, et c'est ce qui fait que la consultation
             des commentaires suit exactement la politique de visibilite de
             l'annonce : cette route porte deja `['auth', 'organization.member']`
             et le controleur a deja rendu 404 a qui n'y a pas droit. Aucune
             seconde politique n'est ecrite ici — il n'y en a pas besoin.

             Le composant refait neanmoins les memes gardes sur CHAQUE geste :
             une requete Livewire ne traverse pas ce controleur. --}}
        @livewire('entraide-comments', ['annonce' => $service])

    </x-page-container>
</x-app-layout>
