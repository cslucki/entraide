<x-app-layout>
    @php
        $_dashOrgSlug = $currentOrganization?->slug;
        $_dashRoute = function (string $name, array $params = []) use ($_dashOrgSlug): string {
            $orgRoute = 'organization.' . $name;
            return $_dashOrgSlug && Route::has($orgRoute)
                ? route($orgRoute, ['organization' => $_dashOrgSlug] + $params)
                : route($name, $params);
        };
        $_dashServicesCreateHref = $_dashRoute('services.create');
        $_dashRequestsCreateHref = $_dashRoute('requests.create');
    @endphp
    {{-- TASK-1749 — la barre du haut standard.

         Le retour va vers la HOMEPAGE et non vers le tableau de bord
         (demande explicite de Cyril) : cette page EST le tableau de bord, une
         fleche qui y ramene ne menerait nulle part.

         Le gros `<h1>` est retire — la barre porte le titre, et les garder
         tous les deux l'aurait affiche deux fois. Le sous-titre
         « dashboard.summary » reste : c'est du contenu.

         `organizationScopedUrl()` : le retour reste dans le locataire. --}}
    {{-- TASK-1749 (demande Cyril, 04/11) — le titre nomme LA PERSONNE, plus
         l'Organization.

         Il disait « Tableau de bord - BouclePro » : le nom du locataire, que le
         rail gauche, le menu Avatar et la barre de marque annoncent deja trois
         fois sur la meme page. Il dit desormais a qui ce tableau appartient.

         REPLI SUR L'ADRESSE : `fullName` rend une chaine VIDE quand ni le
         prenom ni le nom ne sont renseignes (`User::getFullNameAttribute()`,
         qui retombe sur `$this->name ?? ''`). Sans ce repli, le titre aurait
         ete « Tableau de bord de  » — une phrase tronquee, pire qu'un nom
         technique. `filled()` et non `isset()` : la chaine vide doit compter
         comme absente.

         Le sous-titre « Voici un resume de votre activite » est RETIRE
         (demande Cyril) : il decrivait la page a qui la regarde deja. --}}
    @php $_dashNom = filled($user->fullName) ? $user->fullName : $user->email; @endphp
    <x-page-topbar :back="organizationScopedUrl('home', 'organization.home')"
                   :title="__('dashboard.title_of', ['name' => $_dashNom])"
                   :label="__('dashboard.back_to_home')"
                   data-dashboard-topbar="dashboard" />

    <div class="max-w-7xl mx-auto px-4 py-8">

        <x-user-dashboard-nav class="mb-8" />

        <!-- Onboarding accordion -->
        @php $stepsDoneCount = collect($onboardingSteps)->filter(fn($s) => $s['status'] === 'done')->count(); @endphp
        {{-- TASK-1693 bug AJ — le panneau d'accueil DISPARAIT quand il n'a plus
             rien a demander.
             Il guide une installation ; une fois celle-ci faite il n'enseigne
             plus rien et occupe le haut du tableau de bord a perpetuite. La
             condition porte sur CE QUI RESTE et non sur un compte fige : une
             etape « verrouillee mais vendable » (profil IA avec abonnements)
             n'est pas faite, donc le panneau reste — il y a encore un geste
             possible. --}}
        {{-- TASK-1725 (demande Cyril, 29/10) — l'accueil arrive DEPLOYE.

             La card etait pliee : la premiere chose qu'un nouvel arrivant voyait
             de son parcours etait un titre et un chevron, et il fallait deviner
             qu'il y avait quelque chose dessous. Les etapes sont la raison d'etre
             de cette card — les cacher derriere un clic en annulait l'effet.

             Aucune condition a ajouter : cette card n'existe DEJA que tant que
             l'accueil n'est pas termine (le `@if` juste au-dessus). « Deploye si
             l'onboarding n'est pas fini » et « deploye » sont donc la meme chose
             ici, et la seconde forme ne peut pas se desynchroniser de la
             premiere. Le repli reste possible a la main. --}}
        @if($stepsDoneCount < count($onboardingSteps))
        <div x-data="{ open: true }" class="mb-8 bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            <button type="button" @click="open = !open"
                class="w-full flex items-center justify-between gap-4 px-5 sm:px-6 py-4 text-left hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                <div class="flex items-center gap-3 min-w-0">
                    <div data-onboarding-total="{{ count($onboardingSteps) }}" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-400 text-xs font-bold">
                        {{-- TASK-1693 bug AG — le total se COMPTE : une etape
                             retiree (profil IA sans IA ni abonnement) ne doit
                             plus figurer au denominateur, sinon la progression
                             annonce une cible inatteignable. --}}
                        {{ $stepsDoneCount }}/{{ count($onboardingSteps) }}
                    </div>
                    <div class="min-w-0">
                        {{-- TASK-1788 correctif 03 — une seule ligne desormais.
                             « Votre progression dans la boucle » est RETIREE sur
                             demande de Cyril ; la cle `onboarding_title` reste
                             definie dans les deux langues, ce correctif etant un
                             changement de texte et non un menage de lexique. --}}
                        <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">{{ __('dashboard.onboarding_badge') }}</p>
                    </div>
                </div>
                <svg x-show="!open" class="h-5 w-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" x-cloak><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                <svg x-show="open" class="h-5 w-5 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75l7.5-7.5 7.5 7.5" /></svg>
            </button>
            {{-- `x-cloak` RETIRE : il masque l'element jusqu'au demarrage d'Alpine, ce
                 qui etait juste quand l'etat initial etait « plie ». Maintenant que
                 l'etat initial est « deploye », le garder ferait disparaitre les
                 etapes le temps du chargement, puis les ferait surgir. Le meme
                 echange a ete fait sur les deux chevrons juste au-dessus. --}}
            <div x-show="open" class="divide-y divide-gray-100 dark:divide-gray-700 border-t border-gray-100 dark:border-gray-700">
                @foreach($onboardingSteps as $step)
                <div class="px-5 sm:px-6 py-4 flex items-start gap-3 @if($step['status'] === 'done') bg-green-50/30 dark:bg-green-950/10 @endif">
                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full
                        @if($step['status'] === 'done')
                            bg-green-600 text-white
                        @elseif($step['status'] === 'disabled')
                            bg-gray-200 text-gray-400 dark:bg-gray-700 dark:text-gray-500
                        @else
                            bg-white text-gray-400 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700
                        @endif">
                        @if($step['status'] === 'done')
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                        @elseif($step['status'] === 'disabled')
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                        @else
                        <span class="h-2 w-2 rounded-full bg-current"></span>
                        @endif
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $step['title'] }}</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $step['description'] }}</p>
                            </div>
                            <span class="inline-flex w-fit shrink-0 rounded-full px-2 py-0.5 text-xs font-medium
                                @if($step['status'] === 'done')
                                    bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300
                                @elseif($step['status'] === 'disabled')
                                    bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400
                                @else
                                    bg-white text-gray-600 ring-1 ring-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700
                                @endif">
                                {{ $step['status_label'] }}
                            </span>
                        </div>
                        @if($step['cta_url'])
                        <a href="{{ $step['cta_url'] }}" class="mt-2 inline-flex items-center text-xs font-medium
                            @if($step['status'] === 'disabled') text-gray-500 cursor-not-allowed @else text-indigo-600 hover:text-indigo-700 hover:underline dark:text-indigo-400 dark:hover:text-indigo-300 @endif">
                            {{ $step['cta_label'] }}
                        </a>
                        @else
                        <span class="mt-2 inline-flex items-center text-xs font-medium text-gray-400">
                            {{ $step['cta_label'] }}
                        </span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @endif

        @if(session('success'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3000)"
            class="mb-6 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-300 px-4 py-3 rounded-lg text-sm">
            {{ session('success') }}
        </div>
        @endif
        @if(session('error'))
        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
            class="mb-6 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 px-4 py-3 rounded-lg text-sm">
            {{ session('error') }}
        </div>
        @endif

        @if(! $aiProfileDisabled && (! $aiProfile || $aiProfile->status !== 'published'))
        <div class="mb-6 bg-gradient-to-br from-indigo-50 to-white dark:from-indigo-950/30 dark:to-gray-800 rounded-2xl border border-indigo-200 dark:border-indigo-800 p-6">
            <div class="flex items-start gap-4 sm:items-center flex-col sm:flex-row">
                <div class="w-12 h-12 bg-indigo-100 dark:bg-indigo-900/50 rounded-xl flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/></svg>
                </div>
                <div class="flex-1">
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">
                        @if($aiProfile && $aiProfile->status === 'draft')
                            {{ __('dashboard.resume_ai_profile') }}
                        @else
                            {{ __('dashboard.create_ai_profile') }}
                        @endif
                    </h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                        @if($aiProfile && $aiProfile->status === 'draft')
                            {{ __('dashboard.resume_ai_profile_body') }}
                        @else
                            {{ __('dashboard.create_ai_profile_body') }}
                        @endif
                    </p>
                </div>
                <a href="{{ $_dashRoute('agent-ia.wizard') }}"
                   class="inline-flex items-center px-5 py-2.5 bg-indigo-600 text-white text-sm font-semibold rounded-xl hover:bg-indigo-700 transition active:scale-95 shadow-sm whitespace-nowrap">
                    {{ $aiProfile && $aiProfile->status === 'draft' ? __('dashboard.continue') : __('dashboard.configure') }}
                </a>
            </div>
        </div>
        @endif

        <div class="grid md:grid-cols-2 gap-6">
            {{-- TASK-1725 (demande Cyril, 29/10) — une card VIDE ne s'affiche pas.

                 ## Ce que cela renverse, et pourquoi ce n'est pas un retour en arriere

                 TASK-1693 bug T avait pose l'inverse — « la card est desormais la,
                 pleine ou vide » — et son test le dit encore. Le defaut d'alors
                 etait que la forme du tableau dependait du ROLE pour une MEME
                 donnee : deux cards chez l'acheteur, une seule chez le vendeur.
                 La regle posee ici est d'une autre nature — la forme suit « ai-je
                 quelque chose a voir » — et elle s'applique aux QUATRE cards de la
                 meme facon. L'asymetrie corrigee en T1693 ne revient donc pas.

                 ## Ce que cela achete

                 Un nouvel arrivant ne voit plus que son On-boarding : quatre cards
                 vides lui annoncaient surtout qu'il n'avait rien fait. Cyril,
                 29/10 : « le nouvel utilisateur n'aura qu'On-boarding dans le
                 tableau de bord, c'est mieux ».

                 Le test de condition est le MEME que celui du `@forelse` a
                 l'interieur : la card parait si et seulement si sa liste a de quoi
                 remplir une ligne. Deux conditions differentes auraient produit une
                 card visible et vide, ou une liste masquee dans une card ouverte.

                 ## TASK-1749 — cette regle ne vaut PLUS pour les deux premieres

                 « Mes propositions d'aide » et « Mes demandes d'aide » sont
                 desormais rendues quoi qu'il arrive (demande Cyril, 04/11). La
                 regle ci-dessus ne gouverne donc plus que les cards ECHANGES et
                 MESSAGES — celles qui ne portent aucun geste a declencher. --}}
            {{-- TASK-1749 (demande Cyril, 04/11) — ces deux cards sont la QUOI
                 QU'IL ARRIVE.

                 TASK-1725 les conditionnait a `count(...) > 0` : une card vide
                 disparaissait, pour qu'un nouvel arrivant ne voie que son
                 On-boarding. L'effet constate etait l'inverse de l'intention —
                 quelqu'un dont les propositions sont inactives et les demandes
                 fermees perdait les deux portes qui lui servent le plus.

                 Le `@empty` du `@forelse` reprend son role : la card parait,
                 vide, et son appel a l'action y est. Les deux autres cards
                 (echanges, messages) gardent la regle de T1725 : elles ne
                 portent aucun geste a declencher, seulement de l'historique. --}}
            <!-- Services -->
            <div x-data="{ open: true }" data-dashboard-card="services" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <button type="button" @click="open = !open" class="flex min-w-0 items-center gap-2 text-left font-semibold text-gray-900 dark:text-gray-100">
                        <span class="truncate">{{ __('dashboard.my_services') }}</span>
                        <svg :class="open ? 'rotate-180' : ''" class="h-4 w-4 shrink-0 text-gray-400 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ $_dashRoute('dashboard.services') }}" class="text-xs text-indigo-600 hover:underline">{{ __('dashboard.view_all') }}</a>
                        {{-- TASK-1693 bug AL — « Nouveau » est le geste le plus
                             utile de la card : il portait le meme poids visuel que
                             « Voir tout », en lien souligne de 12 px. --}}
                        <a href="{{ $_dashServicesCreateHref }}" data-dashboard-new="services"
                           class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700 active:scale-95 whitespace-nowrap">+ {{ __('dashboard.new') }}</a>
                    </div>
                </div>
                {{-- TASK-1693 bugs AK puis AO — un ascenseur au-dela de 4
                         elements : la card s'ouvre desormais seule, et une liste
                         longue repousserait tout le reste du tableau de bord sous
                         la ligne de flottaison.
                         La hauteur laisse voir un 5e element coupe — c'est ce qui
                         DIT qu'il y a de la suite. --}}
                    <div x-show="open" x-cloak data-dashboard-list
                         @class(['divide-y divide-gray-100 dark:divide-gray-700',
                                  'max-h-64 overflow-y-auto' => count($myServices) > 4])>
                    @forelse($myServices as $service)
                    <div class="px-5 py-3 flex items-start gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ $service->title }}</p>
                            <p class="text-xs text-gray-500">{{ $service->points_cost }} pts · {{ $service->category->displayName('transactions') }}</p>
                        </div>
                        <div class="flex gap-3 flex-shrink-0 items-center">
                            <a href="{{ $_dashRoute('services.edit', ['service' => $service]) }}" class="text-xs text-gray-500 hover:text-indigo-600 whitespace-nowrap">{{ __('dashboard.edit') }}</a>
                            <form method="POST" action="{{ $_dashRoute('services.destroy', ['service' => $service]) }}" x-data="{ asked: false }">
                                @csrf @method('DELETE')
                                <template x-if="!asked">
                                    <button type="button" @click="asked = true" class="text-xs text-red-500 hover:text-red-700 whitespace-nowrap">{{ __('dashboard.delete') }}</button>
                                </template>
                                <template x-if="asked">
                                    <span class="flex flex-wrap gap-x-1 items-center text-xs">
                                        <span class="text-gray-500 whitespace-nowrap">{{ __('dashboard.sure') }}</span>
                                        <button type="submit" class="text-red-600 font-semibold hover:underline whitespace-nowrap">{{ __('dashboard.yes') }}</button>
                                        <button type="button" @click="asked = false" class="text-gray-400 hover:underline whitespace-nowrap">{{ __('dashboard.no') }}</button>
                                    </span>
                                </template>
                            </form>
                        </div>
                    </div>
                    @empty
                    <p class="px-5 py-8 text-sm text-gray-400 text-center">{!! __('dashboard.no_active_service') !!}<br><a href="{{ $_dashServicesCreateHref }}" class="text-indigo-600 hover:underline">{{ __('dashboard.create_service') }}</a></p>
                    @endforelse
                </div>
            </div>

            <!-- Requests -->

            <div x-data="{ open: true }" data-dashboard-card="requests" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <button type="button" @click="open = !open" class="flex min-w-0 items-center gap-2 text-left font-semibold text-gray-900 dark:text-gray-100">
                        <span class="truncate">{{ __('dashboard.my_requests') }}</span>
                        <svg :class="open ? 'rotate-180' : ''" class="h-4 w-4 shrink-0 text-gray-400 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ $_dashRoute('dashboard.requests') }}" class="text-xs text-indigo-600 hover:underline">{{ __('dashboard.view_all') }}</a>
                        <a href="{{ $requestCreateUrl }}" data-dashboard-new="requests"
                           class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700 active:scale-95 whitespace-nowrap">+ {{ __('dashboard.new') }}</a>
                    </div>
                </div>
                {{-- TASK-1693 bugs AK puis AO — un ascenseur au-dela de 4
                         elements : la card s'ouvre desormais seule, et une liste
                         longue repousserait tout le reste du tableau de bord sous
                         la ligne de flottaison.
                         La hauteur laisse voir un 5e element coupe — c'est ce qui
                         DIT qu'il y a de la suite. --}}
                    <div x-show="open" x-cloak data-dashboard-list
                         @class(['divide-y divide-gray-100 dark:divide-gray-700',
                                  'max-h-64 overflow-y-auto' => count($myRequests) > 4])>
                    @forelse($myRequests as $req)
                    {{-- TASK-1749 — TROIS etats, et plus deux.
                         `$reqPourvue` doit etre lu AVANT `$reqPriseEnCharge`
                         partout : une demande close n'est ni « ouverte » ni
                         « prise en charge ». --}}
                    @php
                        $reqPourvue = $req->status === 'closed';
                        $reqPriseEnCharge = $req->status === 'in_progress';
                    @endphp
                    <div class="px-5 py-3 flex items-center gap-3" data-dashboard-request="{{ $req->id }}">
                        <div class="min-w-0 flex-1">
                            <a href="{{ $_dashRoute('requests.show', ['request' => $req]) }}" class="block text-sm font-medium text-gray-900 dark:text-gray-100 truncate hover:text-indigo-600">{{ $req->title }}</a>
                            {{-- TASK-1935 C4 (demande Cyril, 05/12) — l'etat n'est PLUS une pastille
                                 `rounded-full` a droite, collee au bouton : elle se lisait comme un
                                 bouton. C'est un point de couleur suivi du mot, sur la ligne de
                                 meta, sous le titre : de l'information, pas un geste.
                                 TASK-1749 : `$reqPourvue` se lit AVANT `$reqPriseEnCharge` (une demande
                                 close n'est ni « ouverte » ni « prise en charge ») ; gris pour
                                 « pourvue » : elle n'appelle plus aucun geste. --}}
                            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-gray-500">
                                <span class="inline-flex items-center gap-1.5 font-medium
                                    @if($reqPourvue) text-gray-500 dark:text-gray-400
                                    @elseif($reqPriseEnCharge) text-orange-700 dark:text-orange-300
                                    @else text-emerald-700 dark:text-emerald-400 @endif"
                                      data-dashboard-request-state="{{ $req->status }}">
                                    <span class="h-1.5 w-1.5 rounded-full
                                        @if($reqPourvue) bg-gray-400
                                        @elseif($reqPriseEnCharge) bg-orange-500
                                        @else bg-emerald-500 @endif" aria-hidden="true"></span>
                                    @if($reqPourvue)
                                        {{ __('dashboard.request_fulfilled') }}
                                    @elseif($reqPriseEnCharge)
                                        {{ __('dashboard.request_in_progress') }}
                                    @else
                                        {{ __('dashboard.request_open') }}
                                    @endif
                                </span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $req->budget_min }}{{ $req->budget_max ? '–'.$req->budget_max : '+' }} pts</span>
                            </p>
                        </div>
                        {{-- TASK-1916 C2 — offert tant que la demande n'est pas pourvue, aidant accepte
                             ou non : les propositions en attente sont declinees AVEC un message
                             (`ServiceRequestLifecycle::markFulfilled()`). TASK-1749 : jamais sur une
                             demande deja close. TASK-1935 C4 : « Clôturer », un VRAI bouton (bordure,
                             fond au survol), avec confirmation. --}}
                        @if(! $reqPourvue)
                        <form method="POST" action="{{ $_dashRoute('requests.destroy', ['request' => $req]) }}" class="flex-shrink-0" x-data="{ asked: false }"
                              data-dashboard-request-close="{{ $req->id }}">
                            @csrf @method('DELETE')
                            <template x-if="!asked">
                                <button type="button" @click="asked = true"
                                        class="inline-flex items-center rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-semibold text-emerald-700 whitespace-nowrap transition hover:bg-emerald-50 dark:border-emerald-700 dark:text-emerald-400 dark:hover:bg-emerald-900/20">{{ __('dashboard.mark_fulfilled') }}</button>
                            </template>
                            <template x-if="asked">
                                <span class="flex flex-wrap gap-x-1 items-center text-xs">
                                    <span class="text-gray-500 whitespace-nowrap">{{ __('dashboard.sure') }}</span>
                                    <button type="submit" class="text-emerald-700 font-semibold hover:underline whitespace-nowrap dark:text-emerald-400">{{ __('dashboard.yes') }}</button>
                                    <button type="button" @click="asked = false" class="text-gray-400 hover:underline whitespace-nowrap">{{ __('dashboard.no') }}</button>
                                </span>
                            </template>
                        </form>
                        @endif
                    </div>
                    @empty
                    <p class="px-5 py-8 text-sm text-gray-400 text-center">{!! __('dashboard.no_open_request') !!}<br><a href="{{ $requestCreateUrl }}" class="text-indigo-600 hover:underline">{{ __('dashboard.ask_help') }}</a></p>
                    @endforelse
                </div>
            </div>

            @if(count($exchanges) > 0)
            {{-- TASK-1693 bug T — UNE seule card « Échanges ».

                 Deux cards se chevauchaient : un echange dont j'etais
                 acheteur et qui etait accepte figurait dans les deux, meme
                 titre, meme lien. Et la premiere se masquant quand elle etait
                 vide, le tableau de bord changeait de FORME selon la personne.

                 L'etat est desormais porte par la PASTILLE de chaque ligne au
                 lieu du titre de deux cards qu'il fallait savoir distinguer. --}}
            <div x-data="{ open: true }" data-dashboard-card="exchanges" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden" data-dashboard-exchanges>
                {{-- TASK-1693 bug AM — l'en-tete reprend la forme des autres
                     cards : le bouton de repli cesse d'occuper toute la largeur
                     pour laisser place a « Nouveau ».
                     Un lien ne peut pas vivre DANS un bouton — c'est invalide en
                     HTML et le navigateur le deplace hors de son parent (lecon
                     du bug AA). Les deux sont donc POSES COTE A COTE. --}}
                <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <button type="button" @click="open = !open" class="flex min-w-0 items-center gap-2 text-left font-semibold text-gray-900 dark:text-gray-100">
                        <span class="truncate">{{ __('dashboard.exchanges') }}</span>
                        <svg :class="open ? 'rotate-180' : ''" class="h-4 w-4 shrink-0 text-gray-400 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <div class="flex shrink-0 items-center gap-3">
                        {{-- Un echange NAIT d'une rencontre : le geste « nouveau »
                             est donc d'aller EXPLORER ce que la boucle propose, il
                             n'existe pas de formulaire de creation directe. --}}
                        <a href="{{ $_dashRoute('explorer') }}" data-dashboard-new="exchanges"
                           class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700 active:scale-95 whitespace-nowrap">+ {{ __('dashboard.new') }}</a>
                    </div>
                </div>
                {{-- TASK-1693 bugs AK puis AO — un ascenseur au-dela de 4
                         elements : la card s'ouvre desormais seule, et une liste
                         longue repousserait tout le reste du tableau de bord sous
                         la ligne de flottaison.
                         La hauteur laisse voir un 5e element coupe — c'est ce qui
                         DIT qu'il y a de la suite. --}}
                    <div x-show="open" x-cloak data-dashboard-list
                         @class(['divide-y divide-gray-100 dark:divide-gray-700',
                                  'max-h-64 overflow-y-auto' => count($exchanges) > 4])>
                    @forelse($exchanges as $tx)
                    @php
                        $other = auth()->id() === $tx->buyer_id ? $tx->seller : $tx->buyer;
                        // Tant que rien n'est accepte, le montant CONVENU n'existe
                        // pas encore : la card d'origine allait le chercher au
                        // mauvais endroit et affichait « 0 pts » sur toute
                        // proposition en attente.
                        $points = $tx->points_agreed ?? $tx->points_proposed;
                    @endphp
                    <a href="{{ $_dashRoute('messages.show', ['transaction' => $tx]) }}"
                       data-dashboard-exchange="{{ $tx->id }}"
                       class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        <img src="{{ $other->avatar_url }}" class="w-8 h-8 rounded-full flex-shrink-0 self-start sm:self-center" alt="">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ $tx->subject }}</p>
                            <p class="text-xs text-gray-500">{{ __('dashboard.with_member', ['name' => $other->full_name]) }} · {{ $points }} pts</p>
                        </div>
                        <span class="text-xs px-2 py-0.5 rounded-full flex-shrink-0 self-start sm:self-center
                            {{ match($tx->status) {
                                'pending'    => 'bg-orange-100 dark:bg-orange-900 text-orange-700 dark:text-orange-300',
                                'accepted'   => 'bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300',
                                'buyer_done' => 'bg-purple-100 dark:bg-purple-900 text-purple-700 dark:text-purple-300',
                                default      => 'bg-gray-100 text-gray-600',
                            } }}">{{ $tx->status_label }}</span>
                    </a>
                    @empty
                    {{-- La card reste VISIBLE quand elle est vide : un tableau
                         de bord dont la forme change selon le contenu se relit
                         mal d'une fois sur l'autre. --}}
                    <p class="px-5 py-8 text-sm text-gray-400 text-center">{{ __('dashboard.no_exchange') }}</p>
                    @endforelse
                </div>
            </div>
            @endif

            <!-- Messagerie -->
            @if(count($recentMessages) > 0)
            <div x-data="{ open: true }" data-dashboard-card="messages" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                    <button type="button" @click="open = !open" class="flex min-w-0 items-center gap-2 text-left font-semibold text-gray-900 dark:text-gray-100">
                        <span class="truncate">{{ __('dashboard.recent_messages') }}</span>
                        <svg :class="open ? 'rotate-180' : ''" class="h-4 w-4 shrink-0 text-gray-400 transition-transform" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                    </button>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ $_dashRoute('messages.index') }}" class="text-xs text-indigo-600 hover:underline">{{ __('dashboard.view_all') }}</a>
                        <a href="{{ $_dashRoute('messages.index') }}" data-dashboard-new="messages"
                           class="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700 active:scale-95 whitespace-nowrap">+ {{ __('dashboard.new') }}</a>
                    </div>
                </div>
                {{-- TASK-1693 bugs AK puis AO — un ascenseur au-dela de 4
                         elements : la card s'ouvre desormais seule, et une liste
                         longue repousserait tout le reste du tableau de bord sous
                         la ligne de flottaison.
                         La hauteur laisse voir un 5e element coupe — c'est ce qui
                         DIT qu'il y a de la suite. --}}
                    <div x-show="open" x-cloak data-dashboard-list
                         @class(['divide-y divide-gray-100 dark:divide-gray-700',
                                  'max-h-64 overflow-y-auto' => count($recentMessages) > 4])>
                    @forelse($recentMessages as $tx)
                    @php $other = auth()->id() === $tx->buyer_id ? $tx->seller : $tx->buyer; $lastMsg = $tx->messages->first(); @endphp
                    <a href="{{ $_dashRoute('messages.show', ['transaction' => $tx]) }}" class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        <img src="{{ $other->avatar_url }}" class="w-8 h-8 rounded-full flex-shrink-0 self-start sm:self-center" alt="">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $other->publicDisplayName() }}</p>
                            @if($lastMsg)
                            <p class="text-xs text-gray-400 truncate">{{ Str::limit($lastMsg->body, 45) }}</p>
                            @endif
                        </div>
                    </a>
                    @empty
                    <p class="px-5 py-8 text-sm text-gray-400 text-center">{{ __('dashboard.no_recent_message') }}</p>
                    @endforelse
                </div>
            </div>
            @endif
        </div>
        {{-- TASK-1749 — le bloc « rien pour l'instant » de T1725 est RETIRE.

             Il existait pour une seule raison, ecrite alors : les quatre cards
             masquees, le tableau de bord aurait ete entierement BLANC. Il
             reprenait donc les deux appels a l'action que les etats vides des
             cards allaient emporter.

             Depuis que « Mes propositions d'aide » et « Mes demandes d'aide »
             sont rendues quoi qu'il arrive, le tableau de bord ne peut plus
             etre blanc, et ces deux appels a l'action vivent de nouveau dans le
             `@empty` de chaque card. Garder ce bloc revenait a afficher les
             MEMES deux boutons une seconde fois, juste en dessous.

             Mesure : la garde `test_les_appels_a_l_action_ne_sont_pas_rendus_deux_fois`
             etait ROUGE avant ce retrait — le doublon etait reel, pas suppose.

             `$aucuneDonnee` et `$onboardingTermine` restent calcules par
             `DashboardController` : d'autres vues peuvent en avoir besoin, et
             les retirer depasserait ce correctif. --}}

        <!-- Admin shortcuts -->
        @if($user->is_admin || ($user->organization && $user->organization->admin_id === $user->id))
        <div class="mt-6 flex flex-wrap gap-3">
            @if($user->is_admin)
            <a href="{{ route('admin.dashboard') }}" class="px-4 py-2 text-sm border border-purple-300 dark:border-purple-700 rounded-lg text-purple-600 dark:text-purple-400 hover:bg-purple-50 dark:hover:bg-purple-900/20 transition font-medium">
                {{ __('dashboard.admin_dashboard') }}
            </a>
            @elseif($user->organization && $user->organization->admin_id === $user->id)
            <a href="{{ route('organization.admin.dashboard', ['organization' => $user->organization->slug]) }}" class="px-4 py-2 text-sm border border-purple-300 dark:border-purple-700 rounded-lg text-purple-600 dark:text-purple-400 hover:bg-purple-50 dark:hover:bg-purple-900/20 transition font-medium">
                {{ __('dashboard.org_admin_shortcut') }}
            </a>
            @endif
        </div>
        @endif
    </div>
</x-app-layout>
