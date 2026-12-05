<x-app-layout :title="$request->title">
    @php
        $_reqOrgSlug = request()->route('organization');
        $_reqExplorerHref = ($_reqOrgSlug && Route::has('organization.explorer') ? route('organization.explorer', ['organization' => $_reqOrgSlug]) : route('explorer')).'?tab=requests';
        $_reqProfileHref = $_reqOrgSlug && Route::has('organization.profile.show') ? route('organization.profile.show', ['organization' => $_reqOrgSlug, 'user' => $request->user->profileRouteKey()]) : route('profile.show', $request->user->profileRouteKey());
        $_reqReportAction = $_reqOrgSlug && Route::has('organization.reports.request') ? route('organization.reports.request', ['organization' => $_reqOrgSlug, 'serviceRequest' => $request]) : route('reports.request', $request);
        $_reqTxStoreAction = $_reqOrgSlug && Route::has('organization.transactions.store') ? route('organization.transactions.store', ['organization' => $_reqOrgSlug]) : route('transactions.store');
        $_reqEditHref = $_reqOrgSlug && Route::has('organization.requests.edit') ? route('organization.requests.edit', ['organization' => $_reqOrgSlug, 'request' => $request]) : route('requests.edit', $request);
        // TASK-1935 P5 — « Cloturer » : le meme geste que sur le tableau de bord.
        $_reqCloseAction = $_reqOrgSlug && Route::has('organization.requests.destroy') ? route('organization.requests.destroy', ['organization' => $_reqOrgSlug, 'request' => $request]) : route('requests.destroy', $request);
        // TASK-1754 §4 — la conversation deja ouverte, dans la surface courante.
        $_reqConversationHref = ($echangeActif ?? null)
            ? ($_reqOrgSlug && Route::has('organization.messages.show')
                ? route('organization.messages.show', ['organization' => $_reqOrgSlug, 'transaction' => $echangeActif])
                : route('messages.show', $echangeActif))
            : null;
        // TASK-1749 — la relance passe par le formulaire de CREATION, avec la
        // demande d'origine en parametre. Pas de route dediee : c'est le meme
        // ecran, simplement rempli d'avance.
        $_reqRelaunchHref = ($_reqOrgSlug && Route::has('organization.requests.create')
            ? route('organization.requests.create', ['organization' => $_reqOrgSlug])
            : route('requests.create')).'?relancer='.$request->id;
    @endphp
    {{-- Desktop topbar --}}
    <div class="hidden md:flex items-center gap-3 px-4 sm:px-6 lg:px-8 py-3 border-b border-gray-200 dark:border-gray-700 bg-[var(--bp-surface)] sticky top-0 z-30">
        <a href="{{ $_reqExplorerHref }}" class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600 flex-shrink-0" aria-label="{{ __('requests.show.back') }}">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        </a>
        {{-- TASK-1935 P7 (demande Cyril, 05/12) — « Entraide » : le nom de la page vers laquelle la
             fleche ramene (l'entree du menu), plus « Demandes d'entraide ». --}}
        <span class="truncate text-sm font-medium text-gray-900 dark:text-gray-100" data-request-topbar-title>{{ __('navigation.exchanges') }}</span>
        {{-- TASK-1935 P11 avait mis ici les Boucles liees, a la place de la categorie en double ;
             P16 (demande Cyril, 05/12) les descend sous le titre de la demande. --}}
    </div>

    <x-page-container width="7xl">

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <div class="p-6">
                {{-- TASK-1935 P17 (demande Cyril, 05/12) — sur telephone, le bloc du temps a droite
                     comprimait le titre dans une colonne etroite (« sur deux colonnes ») : il passe SOUS
                     le titre, qui prend toute la largeur. A partir de `sm`, la disposition d'avant. --}}
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between" data-request-header>
                    <div class="min-w-0 flex-1">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" style="background-color:{{ $request->category->color }}">
                            {{ $request->category->displayName('transactions') }}
                        </span>
                        {{-- TASK-1910 C6 — la sous-categorie choisie. --}}
                        @if($request->skill)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300" data-request-skill>{{ $request->skill->name }}</span>
                        @endif
                        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-2">{{ $request->title }}</h1>
                        {{-- TASK-1935 P16 (demande Cyril, 05/12) — les Boucles ou la demande est diffusee, avec
                             l'icone « Boucle », SOUS le titre ; un seul endroit, telephone et ordinateur. --}}
                        @if(! empty($bouclesLiees))
                        <div class="mt-2 flex flex-wrap items-center gap-1.5" data-request-loops>
                            @foreach($bouclesLiees as $_boucle)
                                <x-entraide.boucle-badge :boucle="$_boucle" />
                            @endforeach
                        </div>
                        @endif
                    </div>
                    {{-- TASK-1754 §9.1 — le TEMPS en premier. La demande porte une
                         FOURCHETTE : on formate les deux bornes, sinon « 90–120 »
                         se lirait comme un prix negociable. --}}
                    <div class="sm:ml-4 sm:flex-shrink-0 sm:text-right" data-request-time>
                        <p class="text-2xl font-bold text-green-600 dark:text-green-400 sm:whitespace-nowrap" data-entraide-temps>
                            {{ \App\Support\Entraide\TempsPartage::duree($request->budget_min, offertSiZero: false) }}{{ $request->budget_max ? ' – '.\App\Support\Entraide\TempsPartage::duree($request->budget_max, offertSiZero: false) : '+' }}
                        </p>
                        <p class="text-xs text-gray-500">
                            {{ trans_choice('entraide.temps.sous_titre', (int) ($request->budget_max ?: $request->budget_min), ['points' => $request->budget_max ? $request->budget_min.'–'.$request->budget_max : (int) $request->budget_min]) }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3 mb-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                    <img src="{{ $request->user->avatar_url }}" class="w-10 h-10 rounded-full" alt="">
                    <div>
                        <a href="{{ $_reqProfileHref }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600">{{ $request->user->fullName }}</a>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ __('marketplace.delivery.' . $request->delivery_mode) }}</span>
                            @if($request->deadline)
                            <span>⏰ {{ __('requests.show.before', ['date' => $request->deadline->format('d/m/Y')]) }}</span>
                            @endif
                            {{-- TASK-1935 P10 (demande Cyril, 05/12) — QUAND la demande a ete diffusee, et quand
                                 elle a ete modifiee pour la derniere fois si elle l'a ete depuis : qui a commente
                                 ou propose son aide avant sait ainsi que le texte a pu changer. --}}
                            <time datetime="{{ $request->created_at->toIso8601String() }}" data-request-published>{{ __('requests.show.published_on', ['date' => \App\Support\Entraide\DateAffichee::courte($request->created_at)]) }}</time>
                            @if($request->edited_at)
                            <time datetime="{{ $request->edited_at->toIso8601String() }}" data-request-edited>{{ __('requests.show.edited_on', ['date' => \App\Support\Entraide\DateAffichee::courte($request->edited_at)]) }}</time>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="mb-6">
                    {{-- TASK-1773 — meme rendu que la fiche d'un service : la
                         saisie se fait desormais dans l'editeur, donc en
                         Markdown. Sans ce changement, un `**gras**` se serait
                         lu tel quel — l'ecran aurait refuse ce que le
                         formulaire venait de promettre. --}}
                    <div class="prose prose-sm dark:prose-invert max-w-none text-gray-700 dark:text-gray-300">
                        {!! markdown($request->description, ['renderer' => ['soft_break' => "<br />\n"]]) !!}
                    </div>
                </div>

                @if($request->attachments->isNotEmpty())
                <div class="mb-6 border-t border-gray-100 dark:border-gray-700 pt-5" x-data="{ imageOpen: false, imageUrl: null }" x-on:keydown.escape.window="imageOpen = false">
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300 mb-3">{{ __('requests.show.attachments') }}</h3>
                    <div class="flex flex-wrap gap-3">
                        @foreach($request->attachments as $att)
                            @if($att->isImage())
                            <button type="button" @click="imageUrl = @js($att->url); imageOpen = true"
                               class="group block w-24 h-24 rounded-lg overflow-hidden border border-gray-200 bg-gray-100 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:border-gray-600 dark:bg-gray-700 dark:focus:ring-offset-gray-800">
                                 <img src="{{ $att->url }}" alt="{{ $att->original_name }}" class="w-full h-full object-cover">
                            </button>
                            @else
                            <a href="{{ $att->url }}" target="_blank" rel="noopener noreferrer"
                               class="flex items-center gap-2 px-3 py-2 border border-gray-200 dark:border-gray-600 rounded-lg hover:border-indigo-400 transition text-sm text-gray-700 dark:text-gray-300">
                                @if($att->iconClass() === 'pdf')
                                    <span class="text-red-500 text-lg">📄</span>
                                @elseif($att->iconClass() === 'word')
                                    <span class="text-blue-500 text-lg">📝</span>
                                @elseif($att->iconClass() === 'excel')
                                    <span class="text-green-500 text-lg">📊</span>
                                @endif
                                <span class="max-w-[160px] truncate">{{ $att->original_name }}</span>
                            </a>
                            @endif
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

                @auth
                @if(auth()->id() !== $request->user_id)
                <!-- Signalement -->
                <div class="mb-4" x-data="{ open: false }">
                    <button @click="open = !open" class="text-xs text-gray-400 hover:text-red-500 transition">{{ __('requests.show.report_button') }}</button>
                    <div x-show="open" x-cloak class="mt-2 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg p-4">
                        <form method="POST" action="{{ $_reqReportAction }}">
                            @csrf
                            <select name="reason" required class="w-full mb-2 px-3 py-2 border border-red-200 dark:border-red-700 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                                <option value="">{{ __('requests.show.report_placeholder') }}</option>
                                <option value="Contenu inapproprié">{{ __('requests.show.report_inappropriate') }}</option>
                                <option value="Arnaque ou fraude">{{ __('requests.show.report_scam') }}</option>
                                <option value="Spam">{{ __('requests.show.report_spam') }}</option>
                                <option value="Autre">{{ __('requests.show.report_other') }}</option>
                            </select>
                            <textarea name="details" rows="2" placeholder="{{ __('requests.show.report_details') }}"
                                class="w-full px-3 py-2 border border-red-200 dark:border-red-700 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm mb-2 resize-none"></textarea>
                            <button type="submit" class="px-3 py-1.5 bg-red-600 text-white text-xs rounded-lg hover:bg-red-700">{{ __('requests.show.report_submit') }}</button>
                        </form>
                    </div>
                </div>

                @if($request->status === 'open')
                <div class="border-t border-gray-100 dark:border-gray-700 pt-6">
                    {{-- TASK-1707 M1 — sur 390px, `w-32` + un bouton `px-6` + le solde
                         depassaient la largeur : le solde sortait de
                         l'ecran. `flex-wrap` le fait passer a la ligne
                         au lieu de le pousser dehors ; a partir de `sm`
                         la rangee tient et rien ne change. --}}
                    @if($echangeActif ?? null)
                        {{-- TASK-1754 §4.2a — le MEME defaut existait ici. L'enonce
                             de Cyril ne citait que le cote propositions ; la recette
                             du 04/11 a montre que « Proposer mon aide » menait au
                             meme cul-de-sac. --}}
                        <div class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:border-blue-800/60 dark:bg-blue-900/20 dark:text-blue-200"
                             data-entraide-echange-actif>
                            {{ __('entraide.echange_en_cours', [
                                'date' => $echangeActif->created_at->translatedFormat('j F'),
                                'temps' => \App\Support\Entraide\TempsPartage::libelle($echangeActif->points_agreed ?? $echangeActif->points_proposed),
                            ]) }}
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ $_reqConversationHref }}"
                               class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium"
                               data-entraide-discuter>
                                {{ __('entraide.discuter_avec', ['prenom' => $request->user->first_name ?: $request->user->name]) }}
                            </a>
                        </div>
                    @else
                    {{-- TASK-1754 §9.2 — la conversation d'abord, le montant ensuite. --}}
                    <form method="POST" action="{{ $_reqTxStoreAction }}"
                          x-data="{ autreTemps: false }"
                          class="flex flex-wrap items-center gap-3 sm:gap-4">
                        @csrf
                        <input type="hidden" name="request_id" value="{{ $request->id }}">
                        <input type="number" name="points_proposed" value="{{ $request->budget_min }}" min="0"
                            x-show="autreTemps" x-cloak
                            data-entraide-autre-temps-champ
                            class="w-32 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <button type="submit" data-entraide-demander
                                class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium">
                            {{ __('requests.show.propose_help') }} · {{ \App\Support\Entraide\TempsPartage::duree($request->budget_min, offertSiZero: false) }}
                        </button>
                        <button type="button" x-show="! autreTemps" x-on:click="autreTemps = true"
                                class="text-xs text-indigo-600 underline hover:no-underline dark:text-indigo-400"
                                data-entraide-negocier>
                            {{ __('entraide.proposer_autre_temps') }}
                        </button>
                        <span class="text-xs text-gray-500">{{ __('services.show.your_balance', ['temps' => \App\Support\Entraide\TempsPartage::solde(auth()->user()->points_balance)]) }}</span>
                    </form>
                    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('entraide.conversation_d_abord') }}</p>
                    @if($errors->any())
                    <p class="text-red-500 text-sm mt-2">{{ $errors->first() }}</p>
                    @endif
                    @endif
                </div>
                @endif
                @else
                {{-- TASK-1749 (demande Cyril, 04/11) — « Modifier » menait a un
                     refus sur une demande POURVUE.

                     `ServiceRequestPolicy::update()` refuse des qu'une
                     transaction reference la demande, et c'est juste : editer
                     reecrirait les termes d'un echange deja conclu. Le bouton
                     etait pourtant rendu SANS CONDITION, et le refus
                     s'affichait en « Vous n'avez pas acces a cette page » —
                     ce qui se lit comme un defaut de permission sur sa PROPRE
                     demande.

                     Sur une demande pourvue, il devient donc « Relancer une
                     demande similaire » : une demande NEUVE, pre-remplie, qui
                     ne reecrit rien. L'ancienne reste le registre de ce qui
                     s'est passe. --}}
                {{-- TASK-1935 P5 (demande Cyril, 05/12) — les gestes de l'aide, SOUS les pieces jointes :
                     « Modifier », puis les DEUX « Cloturer », de couleurs differentes.

                     - « Cloturer » (vert) : la demande est pourvue.
                     - « Cloturer : les commentaires ont suffi » (indigo) : offert des qu'une autre
                       personne a commente. Il vivait dans le bloc des commentaires (T1934 C4.e).

                     Les deux font le MEME geste (`requests.destroy` → `markFulfilled()`), confirme
                     en deux temps sans boite de dialogue du navigateur. Des boutons, pas des liens. --}}
                <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 pt-6 dark:border-gray-700" data-request-owner-actions>
                    @if($request->status === 'closed')
                        <a href="{{ $_reqRelaunchHref }}" data-request-relaunch
                           class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold transition hover:bg-indigo-700">
                            {{ __('requests.show.relaunch') }}
                        </a>
                    @else
                        <x-bento.btn variant="ghost" size="md" :href="$_reqEditHref" data-request-edit>{{ __('requests.show.edit') }}</x-bento.btn>

                        <form method="POST" action="{{ $_reqCloseAction }}" class="flex flex-wrap items-center gap-2" x-data="{ asked: false }" data-request-close>
                            @csrf @method('DELETE')
                            <template x-if="!asked">
                                <x-bento.btn variant="ok-solid" size="md" x-on:click="asked = true">{{ __('requests.show.close') }}</x-bento.btn>
                            </template>
                            <template x-if="asked">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('requests.show.close_question') }}</span>
                                    <x-bento.btn variant="ok-solid" size="md" type="submit">{{ __('requests.show.close_yes') }}</x-bento.btn>
                                    <x-bento.btn variant="ghost" size="md" x-on:click="asked = false">{{ __('dashboard.no') }}</x-bento.btn>
                                </span>
                            </template>
                        </form>

                        @if($commentairesDAutrui ?? false)
                        <form method="POST" action="{{ $_reqCloseAction }}" class="flex flex-wrap items-center gap-2" x-data="{ asked: false }" data-request-close-comments>
                            @csrf @method('DELETE')
                            <template x-if="!asked">
                                <x-bento.btn variant="soft" size="md" x-on:click="asked = true">{{ __('requests.show.close_comments') }}</x-bento.btn>
                            </template>
                            <template x-if="asked">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ __('requests.show.close_comments_question') }}</span>
                                    <x-bento.btn variant="primary" size="md" type="submit">{{ __('requests.show.close_yes') }}</x-bento.btn>
                                    <x-bento.btn variant="ghost" size="md" x-on:click="asked = false">{{ __('dashboard.no') }}</x-bento.btn>
                                </span>
                            </template>
                        </form>
                        @endif
                    @endif
                </div>
                @endif
                @endauth

                {{-- TASK-1935 P3 (demande Cyril, 05/12) — les personnes aidantes, visibles de tous.

                     La meme ligne que sur le detail du tableau de bord (`x-dashboard.repondant`) :
                     la personne, le temps, ou en est l'echange. L'aide y retrouve ses gestes
                     (« Reprendre » une proposition declinee) ; la conversation n'est offerte qu'a
                     ses deux participants. Ce que chacun voit est decide par le controleur. --}}
                @if(($repondants ?? collect())->isNotEmpty())
                <div class="mt-6 border-t border-gray-100 pt-5 dark:border-gray-700" data-request-respondents>
                    <h3 class="mb-3 text-sm font-semibold text-gray-700 dark:text-gray-300">{{ trans_choice('dashboard.helpers', $repondants->count()) }}</h3>
                    <div class="space-y-3">
                        @foreach($repondants as $_echange)
                        @php
                            $_participe = auth()->check() && in_array(auth()->id(), [$request->user_id, $_echange->seller_id], true);
                            $_fil = $_participe
                                ? ($_reqOrgSlug && Route::has('organization.messages.show')
                                    ? route('organization.messages.show', ['organization' => $_reqOrgSlug, 'transaction' => $_echange])
                                    : route('messages.show', $_echange))
                                : null;
                        @endphp
                        <x-dashboard.repondant :echange="$_echange" :personne="$_echange->seller" :conversation="$_fil">
                            @can('resume', $_echange)
                            <form method="POST" action="{{ $_reqOrgSlug && Route::has('organization.transactions.resume') ? route('organization.transactions.resume', ['organization' => $_reqOrgSlug, 'transaction' => $_echange]) : route('transactions.resume', $_echange) }}" data-request-respondent-resume>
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

        {{-- TASK-1786 — « Commentaires et suggestions » sous la demande d'aide.

             Monte DANS la vue `show`, et c'est ce qui fait que la consultation
             des commentaires suit exactement la politique de visibilite de
             l'annonce : cette route porte deja `['auth', 'organization.member']`
             et le controleur a deja rendu 404 a qui n'y a pas droit. Aucune
             seconde politique n'est ecrite ici — il n'y en a pas besoin.

             Le composant refait neanmoins les memes gardes sur CHAQUE geste :
             une requete Livewire ne traverse pas ce controleur. --}}
        @livewire('entraide-comments', ['annonce' => $request])

    </x-page-container>
</x-app-layout>
