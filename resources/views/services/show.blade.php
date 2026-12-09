<x-app-layout :title="$service->title">
    @php
        // TASK-1935 P24 — la page de suivi du tableau de bord rend cette meme fiche : elle donne le
        // slug de l'Organization (`consume.org` l'a retire de la route) et son propre retour.
        $_serviceOrgSlug = $ficheOrgSlug ?? request()->route('organization');
        $_serviceExplorerHref = $ficheRetour['href'] ?? ($_serviceOrgSlug && Route::has('organization.explorer') ? route('organization.explorer', ['organization' => $_serviceOrgSlug]) : route('explorer')).'?tab=services';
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
        <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" data-service-topbar-title>{{ $ficheRetour['libelle'] ?? __('navigation.exchanges') }}</span>
        {{-- TASK-1935 P24 — la categorie n'est plus repetee ici : elle est sous le titre (comme une demande, P11). --}}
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
                {{-- TASK-1935 P24 (demande Cyril, 05/12) — l'en-tete d'une demande (P16, P17) : categorie,
                     competences et etat, le titre, les Boucles ou la proposition est diffusee ; sur telephone
                     le titre prend toute la largeur, le temps passe dessous. --}}
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between" data-service-header>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" data-service-category style="background-color:{{ $service->category->color }}">{{ $service->category->displayName('transactions') }}</span>
                            @foreach($service->skills as $_competence)
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300" data-service-skill>{{ $_competence->name }}</span>
                            @endforeach
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $service->status === 'active' ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' : 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/40 dark:text-yellow-300' }}"
                                  data-service-state="{{ $service->status }}">{{ __('dashboard.service_status.'.$service->status) }}</span>
                        </div>
                        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $service->title }}</h1>
                        @if(! empty($bouclesLiees))
                        <div class="mt-2 flex flex-wrap items-center gap-1.5" data-service-loops>
                            @foreach($bouclesLiees as $_boucle)
                                <x-entraide.boucle-badge :boucle="$_boucle" />
                            @endforeach
                        </div>
                        @endif
                    </div>
                    <div class="flex items-start gap-3 sm:ml-4 sm:flex-shrink-0">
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
                        <div class="sm:text-right" data-service-time>
                            <p class="text-3xl font-bold text-indigo-600 dark:text-indigo-400 sm:whitespace-nowrap" data-entraide-temps>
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
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ __('marketplace.delivery.' . $service->delivery_mode) }}</span>
                            {{-- TASK-1935 P24 — quand la proposition a ete diffusee (P10 pour une demande). --}}
                            <time datetime="{{ $service->created_at->toIso8601String() }}" data-service-published>{{ __('requests.show.published_on', ['date' => \App\Support\Entraide\DateAffichee::courte($service->created_at)]) }}</time>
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
                {{-- TASK-1935 P24 — les carres et le diaporama des pieces jointes d'une demande (P20, P22). --}}
                <div class="mb-6 border-t border-gray-100 dark:border-gray-700 pt-5" x-data="{ apercu: null }" data-service-images>
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{{ __('requests.show.attachments') }}</h3>
                    <div class="flex flex-wrap gap-3" data-pieces-groupe>
                        @foreach($service->images as $img)
                            <x-entraide.piece-jointe :url="$img->url" :nom="basename($img->path)" mime="image/jpeg" data-service-image="{{ $img->id }}" />
                        @endforeach
                    </div>
                    <x-entraide.apercu-piece />
                </div>
                @endif

                {{-- TASK-1935 P24 — les competences sont dans l'en-tete ; restent les mots-cles. --}}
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
                        <span class="text-xs text-gray-500">{{ __('services.show.your_balance', ['temps' => \App\Support\Entraide\TempsPartage::minutesEtPoints(auth()->user()->points_balance, offertSiZero: false)]) }}</span>
                    </form>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('entraide.conversation_d_abord') }}</p>
                    @if($errors->any())
                    <p class="text-red-500 text-sm mt-2">{{ $errors->first() }}</p>
                    @endif
                    @endif
                </div>
                @else
                {{-- TASK-1935 P24 — les gestes de l'auteur, en bas de la proposition (comme une demande, P5). --}}
                <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-6 dark:border-gray-700" data-service-owner-actions>
                    <x-bento.btn variant="ghost" size="md" :href="$_serviceEditHref" data-service-edit>{{ __('services.show.edit') }}</x-bento.btn>
                </div>
                @endif
                @endauth

                {{-- TASK-1935 P24 (demande Cyril, 05/12) — les personnes qui ont fait appel a cette proposition,
                     comme les personnes aidantes d'une demande (P3) ; la regle de visibilite est dans
                     `FicheAnnonce::proposition()`. --}}
                @if(($repondants ?? collect())->isNotEmpty())
                <div class="mt-6 border-t border-gray-100 pt-5 dark:border-gray-700" data-service-respondents>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">{{ trans_choice('dashboard.helped', $repondants->count()) }}</h3>
                        {{-- TASK-1935 P26 — l'auteur ouvre la Messagerie restreinte aux aides de CETTE proposition. --}}
                        @if(auth()->id() === $service->user_id)
                        {{-- On ouvre d'abord un echange en cours, sinon le premier. --}}
                        @php
                            $_premiereConversation = $repondants->first(fn ($e) => in_array($e->status, ['pending', 'accepted', 'buyer_done'], true)) ?? $repondants->first();
                        @endphp
                        <x-bento.btn variant="soft" :href="($_serviceOrgSlug && Route::has('organization.messages.show') ? route('organization.messages.show', ['organization' => $_serviceOrgSlug, 'transaction' => $_premiereConversation, 'annonce' => $service->id]) : route('messages.show', ['transaction' => $_premiereConversation, 'annonce' => $service->id]))" data-service-conversations>{{ __('messages.voir_conversations') }}</x-bento.btn>
                        @endif
                    </div>
                    <div class="space-y-3">
                        @foreach($repondants as $_echange)
                        @php
                            $_participe = auth()->check() && in_array(auth()->id(), [$service->user_id, $_echange->buyer_id], true);
                            $_fil = $_participe
                                ? ($_serviceOrgSlug && Route::has('organization.messages.show')
                                    ? route('organization.messages.show', ['organization' => $_serviceOrgSlug, 'transaction' => $_echange])
                                    : route('messages.show', $_echange))
                                : null;
                        @endphp
                        <x-dashboard.repondant :echange="$_echange" :personne="$_echange->buyer" :conversation="$_fil">
                            @can('resume', $_echange)
                            <form method="POST" action="{{ $_serviceOrgSlug && Route::has('organization.transactions.resume') ? route('organization.transactions.resume', ['organization' => $_serviceOrgSlug, 'transaction' => $_echange]) : route('transactions.resume', $_echange) }}" data-service-respondent-resume>
                                @csrf @method('PATCH')
                                <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-emerald-700">{{ __('messages.actions.resume') }}</button>
                            </form>
                            @endcan
                        </x-dashboard.repondant>
                        @endforeach
                    </div>
                </div>
                @endif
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
