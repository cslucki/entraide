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

        <!-- Parcours d'accueil -->
        @php
            $stepsTotal = count($onboardingSteps);
            $stepsDoneCount = collect($onboardingSteps)->filter(fn ($s) => $s['status'] === 'done')->count();
            // La prochaine etape : la premiere « a faire » ; a defaut la premiere qui n'est pas
            // faite (une etape verrouillee mais vendable garde son lien vers l'offre).
            $nextStep = collect($onboardingSteps)->first(fn ($s) => $s['status'] === 'todo')
                ?? collect($onboardingSteps)->first(fn ($s) => $s['status'] !== 'done');
            $_anneau = 2 * M_PI * 20;
        @endphp
        {{-- TASK-1935 C5 (demande Cyril, 05/12) — le parcours d'accueil en UNE LIGNE (bento « Vedette »).

             Ce qui change : le panneau deploye sur toute la hauteur devient un bandeau qui montre
             l'avancement (anneau « 1/3 »), LA prochaine etape et SON bouton. La liste complete
             reste a un clic (« Voir les 3 etapes »), sur place, sans changer d'ecran.

             Ce qui ne change pas :
             - TASK-1693 bug AJ — le panneau DISPARAIT quand il n'a plus rien a demander. La
               condition porte sur ce qui RESTE : une etape « verrouillee mais vendable » (agent
               IA avec abonnements) n'est pas faite, donc le panneau reste.
             - TASK-1693 bug AG — le total se COMPTE (`data-onboarding-total`) : une etape retiree
               ne figure plus au denominateur.
             - TASK-1725 (Cyril, 29/10) — rien d'essentiel n'est cache derriere un chevron : la
               prochaine etape et son bouton sont visibles d'emblee. C'est le detail des AUTRES
               etapes qui se deplie.
             - TASK-1788 correctif 03 — le libelle est « Parcours d'accueil », sans phrase de
               progression en dessous. --}}
        @if($stepsDoneCount < $stepsTotal && $nextStep)
        <section x-data="{ open: false }" data-onboarding-total="{{ $stepsTotal }}" data-onboarding-banner
                 class="mb-6 overflow-hidden rounded-2xl border border-indigo-200 bg-gradient-to-r from-indigo-50 via-white to-white shadow-sm dark:border-indigo-800/70 dark:from-indigo-950/40 dark:via-gray-800 dark:to-gray-800 dark:shadow-none">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-4 px-5 py-4 sm:px-6">
                <svg class="h-14 w-14 shrink-0" viewBox="0 0 48 48" role="img"
                     aria-label="{{ __('dashboard.onboarding_progress', ['done' => $stepsDoneCount, 'total' => $stepsTotal]) }}">
                    <circle cx="24" cy="24" r="20" fill="none" stroke-width="5" class="stroke-indigo-100 dark:stroke-gray-700" />
                    <circle cx="24" cy="24" r="20" fill="none" stroke-width="5" stroke-linecap="round" class="stroke-emerald-500"
                            stroke-dasharray="{{ number_format($_anneau * $stepsDoneCount / max($stepsTotal, 1), 1, '.', '') }} {{ number_format($_anneau, 1, '.', '') }}"
                            transform="rotate(-90 24 24)" />
                    <text x="24" y="28.5" text-anchor="middle" class="fill-gray-900 text-[13px] font-extrabold dark:fill-gray-100">{{ $stepsDoneCount }}/{{ $stepsTotal }}</text>
                </svg>
                <div class="min-w-0 flex-1 basis-64">
                    <h2 class="text-base font-bold text-gray-900 dark:text-gray-100">{{ __('dashboard.onboarding_badge') }}</h2>
                    <p class="mt-0.5 text-sm text-gray-600 dark:text-gray-300">
                        {{ __('dashboard.onboarding_next') }}
                        <strong class="font-semibold text-gray-900 dark:text-gray-100">{{ $nextStep['title'] }}</strong>.
                        {{ $nextStep['description'] }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    @if($nextStep['cta_url'])
                    <x-bento.btn :variant="$nextStep['status'] === 'todo' ? 'primary' : 'soft'" size="lg" :href="$nextStep['cta_url']" data-onboarding-next="{{ $nextStep['key'] }}">{{ $nextStep['cta_label'] }}</x-bento.btn>
                    @endif
                    <x-bento.btn variant="ghost" size="lg" x-on:click="open = !open" x-bind:aria-expanded="open.toString()" data-onboarding-toggle>
                        <span x-show="!open">{{ __('dashboard.onboarding_show_steps', ['count' => $stepsTotal]) }}</span>
                        <span x-show="open" x-cloak>{{ __('dashboard.onboarding_hide_steps') }}</span>
                    </x-bento.btn>
                </div>
            </div>
            {{-- Le detail des etapes : des traits de 1 px entre les cellules (grille a `gap-px`
                 sur un fond de la couleur du trait), en clair comme en sombre. --}}
            <div x-show="open" x-cloak data-onboarding-steps
                 @class(['grid gap-px border-t border-indigo-100 bg-indigo-100 dark:border-gray-700 dark:bg-gray-700 sm:grid-cols-2',
                         'lg:grid-cols-3' => $stepsTotal === 3,
                         'lg:grid-cols-4' => $stepsTotal >= 4])>
                @foreach($onboardingSteps as $step)
                @php
                    $_fait = $step['status'] === 'done';
                    $_verrou = $step['status'] === 'disabled';
                @endphp
                <div class="flex flex-col items-start gap-2 bg-white p-4 dark:bg-gray-800" data-onboarding-step="{{ $step['key'] }}">
                    <div class="flex items-center gap-2.5">
                        <span @class(['flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                                      'bg-emerald-500 text-white' => $_fait,
                                      'bg-gray-200 text-gray-400 dark:bg-gray-700 dark:text-gray-500' => $_verrou,
                                      'text-gray-600 ring-1 ring-inset ring-gray-300 dark:text-gray-300 dark:ring-gray-600' => ! $_fait && ! $_verrou])>
                            @if($_fait)
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" /></svg>
                            @elseif($_verrou)
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" /></svg>
                            @else
                            {{ $loop->iteration }}
                            @endif
                        </span>
                        <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $step['title'] }}</h3>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $step['description'] }}</p>
                    <p @class(['inline-flex items-center gap-1.5 text-xs font-medium',
                               'text-emerald-700 dark:text-emerald-400' => $_fait,
                               'text-gray-500 dark:text-gray-400' => ! $_fait])>
                        <span @class(['h-1.5 w-1.5 rounded-full', 'bg-emerald-500' => $_fait, 'bg-gray-400' => ! $_fait]) aria-hidden="true"></span>
                        {{ $step['status_label'] }}
                    </p>
                    @if($step['cta_url'])
                    <x-bento.btn class="mt-auto" :variant="$_fait || $_verrou ? 'ghost' : ($step['key'] === $nextStep['key'] ? 'primary' : 'soft')" :href="$step['cta_url']">{{ $step['cta_label'] }}</x-bento.btn>
                    @else
                    <span class="mt-auto text-xs font-medium text-gray-400">{{ $step['cta_label'] }}</span>
                    @endif
                </div>
                @endforeach
            </div>
        </section>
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

        {{-- ═══════════════════════════════════════════════════════════════════════════
             TASK-1935 C5 (demande Cyril, 05/12) — le tableau de bord en bento « Vedette ».

             Choisi par Cyril parmi cinq maquettes : « Mes demandes » prend la grande tuile
             (c'est la que ca bouge), « Entraide en cours » et « Messagerie » s'empilent a
             droite, « Mes propositions » passe en bande dessous. Sur telephone tout s'empile :
             demandes, propositions, entraide, messagerie (`order-*`).

             Deux consignes de Cyril gouvernent tout le bloc :
             - « pas de liens simples, je veux des boutons » : chaque geste est un
               `<x-bento.btn>` (un `<a>` pour naviguer, un `<button>` pour agir) ;
             - « attention au respect du light mode » : chaque couleur a sa valeur claire ET
               sa valeur sombre.

             Regles heritees, toujours en vigueur :
             - TASK-1749 — « Mes demandes » et « Mes propositions » sont la QUOI QU'IL ARRIVE
               (vides, elles portent leur appel a l'action) ; TASK-1725 — « Entraide » et
               « Messagerie » ne paraissent que si elles ont de quoi remplir une ligne.
             - TASK-1693 bug T — UNE seule tuile d'echanges, l'etat porte par chaque ligne.
             - TASK-1693 bugs AK/AO — un ascenseur au-dela d'un seuil, pour qu'une longue liste
               ne repousse pas le reste. Le seuil suit la forme de chaque tuile (voir chacune).
             - TASK-1935 C4 — l'etat est un point + un mot, jamais une pastille ; « Clôturer »
               avec confirmation ; « Entraide » = vraies entraides seulement.
             Les cards ne se replient plus : dans une grille ou les hauteurs se repondent, une
             tuile repliee laisserait un trou. Elles sont donc toujours ouvertes.
             ═══════════════════════════════════════════════════════════════════════════ --}}
        @php
            $_tuile = 'rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:shadow-none';
            $_compteur = 'text-sm font-medium tabular-nums text-gray-500 dark:text-gray-400';
            $_colonneDroite = count($exchanges) > 0 || count($recentMessages) > 0;
            $_nbOuvertes = $myRequests->where('status', '!=', 'closed')->count();
            $_moi = auth()->id();
            // Non lu = le dernier message vient de l'autre (ou du systeme) et n'a pas ete lu :
            // la meme regle que le compteur de la messagerie (`MessageController`).
            $_estNonLu = fn ($tx) => ($m = $tx->messages->first()) !== null && $m->read_at === null && $m->sender_id !== $_moi;
            $_nbNonLus = $recentMessages->filter($_estNonLu)->count();
        @endphp
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-12 lg:gap-5" data-dashboard-bento="vedette">

            {{-- ── Mes demandes : la tuile vedette ─────────────────────────────────── --}}
            <section data-dashboard-card="requests" @class([$_tuile, 'order-1 flex flex-col', 'lg:col-span-7' => $_colonneDroite, 'lg:col-span-12' => ! $_colonneDroite])>
                <header class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-5 pb-2 pt-5">
                    <h2 class="text-xl font-bold tracking-tight text-gray-900 dark:text-gray-100">{{ __('dashboard.my_requests') }}</h2>
                    <span class="{{ $_compteur }}">{{ trans_choice('dashboard.requests_open_count', $_nbOuvertes, ['count' => $_nbOuvertes]) }}</span>
                </header>
                {{-- Ascenseur au-dela de 6 demandes : la tuile est haute (elle longe deux tuiles),
                     elle en montre donc davantage que les autres avant de defiler. --}}
                <div data-dashboard-list @class(['flex-1 space-y-0.5 px-2 pb-2', 'max-h-[26rem] overflow-y-auto' => count($myRequests) > 6])>
                    @forelse($myRequests as $req)
                    {{-- TASK-1749 — TROIS etats. `$reqPourvue` se lit AVANT `$reqPriseEnCharge` :
                         une demande close n'est ni « ouverte » ni « prise en charge ». --}}
                    @php
                        $reqPourvue = $req->status === 'closed';
                        $reqPriseEnCharge = $req->status === 'in_progress';
                        $_aidant = $entraideParDemande[$req->id] ?? null;
                    @endphp
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl px-3 py-3 transition hover:bg-gray-50 dark:hover:bg-gray-700/40 sm:flex-nowrap" data-dashboard-request="{{ $req->id }}">
                        <div class="min-w-0 flex-1 basis-full sm:basis-0">
                            <p @class(['line-clamp-2 text-[15px] leading-snug',
                                       'font-semibold text-gray-900 dark:text-gray-100' => ! $reqPourvue,
                                       'font-medium text-gray-500 dark:text-gray-400' => $reqPourvue])>{{ $req->title }}</p>
                            <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-500 dark:text-gray-400">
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
                                <span class="tabular-nums">{{ $req->budget_min }}{{ $req->budget_max ? '–'.$req->budget_max : '+' }} pts</span>
                                {{-- L'entraide ACCEPTEE se dit sur la demande qui l'a fait naitre : plus
                                     besoin d'aller la chercher dans une autre tuile. --}}
                                @if(! $reqPourvue && $_aidant)
                                <span class="inline-flex items-center gap-1.5 font-medium text-amber-700 dark:text-amber-400" data-dashboard-request-entraide="{{ $req->id }}">
                                    <span class="h-1.5 w-1.5 rounded-full bg-amber-500" aria-hidden="true"></span>
                                    {{ __('dashboard.exchange_with', ['name' => $_aidant->publicDisplayName()]) }}
                                </span>
                                @endif
                            </p>
                        </div>
                        <div class="ml-auto flex shrink-0 items-center gap-2">
                            {{-- TASK-1916 C2 — « Clôturer » est offert tant que la demande n'est pas pourvue :
                                 les propositions en attente sont declinees AVEC un message
                                 (`ServiceRequestLifecycle::markFulfilled()`). --}}
                            @if(! $reqPourvue)
                            <form method="POST" action="{{ $_dashRoute('requests.destroy', ['request' => $req]) }}" class="flex items-center gap-2" x-data="{ asked: false }"
                                  data-dashboard-request-close="{{ $req->id }}">
                                @csrf @method('DELETE')
                                <template x-if="!asked">
                                    <x-bento.btn variant="ok" x-on:click="asked = true">{{ __('dashboard.mark_fulfilled') }}</x-bento.btn>
                                </template>
                                <template x-if="asked">
                                    <span class="flex items-center gap-2">
                                        <span class="whitespace-nowrap text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('dashboard.close_question') }}</span>
                                        <x-bento.btn variant="ok-solid" type="submit">{{ __('dashboard.yes') }}</x-bento.btn>
                                        <x-bento.btn variant="ghost" x-on:click="asked = false">{{ __('dashboard.no') }}</x-bento.btn>
                                    </span>
                                </template>
                            </form>
                            @else
                            {{-- TASK-1749 — une demande pourvue ne se modifie pas : on en relance une similaire. --}}
                            <x-bento.btn variant="ghost" :href="$requestCreateUrl.'?relancer='.$req->id" data-dashboard-request-relaunch="{{ $req->id }}">{{ __('dashboard.relaunch') }}</x-bento.btn>
                            @endif
                            <x-bento.btn variant="ghost" :href="$_dashRoute('requests.show', ['request' => $req->publicRouteKey()])" data-dashboard-request-open="{{ $req->id }}">{{ __('dashboard.open') }}</x-bento.btn>
                        </div>
                    </div>
                    @empty
                    <p class="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('dashboard.no_open_request') }}</p>
                    @endforelse
                </div>
                <footer class="mt-auto flex flex-wrap gap-3 border-t border-gray-100 px-5 py-4 dark:border-gray-700">
                    <x-bento.btn variant="primary" size="lg" :href="$requestCreateUrl" data-dashboard-new="requests">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        {{ __('dashboard.new_request') }}
                    </x-bento.btn>
                    @if(count($myRequests) > 0)
                    <x-bento.btn variant="ghost" size="lg" :href="$_dashRoute('dashboard.requests')" data-dashboard-all="requests">{{ trans_choice('dashboard.all_my_requests', count($myRequests), ['count' => count($myRequests)]) }}</x-bento.btn>
                    @endif
                </footer>
            </section>

            {{-- ── Colonne de droite : Entraide en cours, puis Messagerie ──────────── --}}
            @if($_colonneDroite)
            <div class="order-3 flex flex-col gap-4 lg:order-2 lg:col-span-5 lg:gap-5">

                @if(count($exchanges) > 0)
                {{-- TASK-1693 bug T — UNE seule tuile d'echanges ; TASK-1935 C4 — de vraies
                     entraides seulement (les conversations directes sont dans « Messagerie »). --}}
                <section data-dashboard-card="exchanges" data-dashboard-exchanges class="{{ $_tuile }} flex flex-col">
                    <header class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-5 pb-2 pt-5">
                        <h2 class="text-base font-bold text-gray-900 dark:text-gray-100">{{ __('dashboard.exchanges') }}</h2>
                        <span class="{{ $_compteur }}">{{ trans_choice('dashboard.exchanges_count', count($exchanges), ['count' => count($exchanges)]) }}</span>
                    </header>
                    <div data-dashboard-list @class(['space-y-2 px-3 pb-3', 'max-h-64 overflow-y-auto' => count($exchanges) > 4])>
                        @foreach($exchanges as $tx)
                        @php
                            $other = $_moi === $tx->buyer_id ? $tx->seller : $tx->buyer;
                            // Tant que rien n'est accepte, le montant CONVENU n'existe pas encore :
                            // on montre le montant propose, jamais « 0 pts ».
                            $points = $tx->points_agreed ?? $tx->points_proposed;
                        @endphp
                        <div data-dashboard-exchange="{{ $tx->id }}" class="rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-700/40">
                            <div class="flex items-center gap-3">
                                <img src="{{ $other->avatar_url }}" class="h-9 w-9 shrink-0 rounded-full" alt="">
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-sm font-semibold leading-snug text-gray-900 dark:text-gray-100">{{ $tx->subject }}</p>
                                    <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-gray-500 dark:text-gray-400">
                                        <span>{{ __('dashboard.with_member', ['name' => $other->full_name]) }}</span>
                                        <span class="tabular-nums">{{ $points }} pts</span>
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 text-xs font-medium
                                    {{ match($tx->status) {
                                        'pending' => 'text-orange-700 dark:text-orange-300',
                                        'accepted' => 'text-blue-700 dark:text-blue-300',
                                        'buyer_done' => 'text-purple-700 dark:text-purple-300',
                                        default => 'text-gray-600 dark:text-gray-300',
                                    } }}" data-dashboard-exchange-state="{{ $tx->status }}">
                                    <span class="h-1.5 w-1.5 rounded-full
                                        {{ match($tx->status) {
                                            'pending' => 'bg-orange-500',
                                            'accepted' => 'bg-blue-500',
                                            'buyer_done' => 'bg-purple-500',
                                            default => 'bg-gray-400',
                                        } }}" aria-hidden="true"></span>
                                    {{ $tx->status_label }}
                                </span>
                                <x-bento.btn variant="soft" :href="$_dashRoute('messages.show', ['transaction' => $tx])">{{ __('dashboard.open_exchange') }}</x-bento.btn>
                            </div>
                        </div>
                        @endforeach
                    </div>
                    {{-- Un echange NAIT d'une rencontre : le geste « nouveau » est d'aller EXPLORER. --}}
                    <footer class="mt-auto flex flex-wrap gap-3 border-t border-gray-100 px-5 py-3.5 dark:border-gray-700">
                        <x-bento.btn variant="ghost" size="md" :href="$_dashRoute('explorer')" data-dashboard-new="exchanges">{{ __('dashboard.explore_ads') }}</x-bento.btn>
                    </footer>
                </section>
                @endif

                @if(count($recentMessages) > 0)
                <section data-dashboard-card="messages" class="{{ $_tuile }} flex flex-col">
                    <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 pb-2 pt-5">
                        <div class="flex min-w-fit flex-1 items-baseline gap-x-3">
                            <h2 class="text-base font-bold text-gray-900 dark:text-gray-100">{{ __('dashboard.recent_messages') }}</h2>
                            @if($_nbNonLus > 0)
                            <span class="{{ $_compteur }}" data-dashboard-unread="{{ $_nbNonLus }}">{{ trans_choice('dashboard.messages_unread_count', $_nbNonLus, ['count' => $_nbNonLus]) }}</span>
                            @endif
                        </div>
                        <x-bento.btn variant="primary" size="md" :href="$_dashRoute('messages.index')" data-dashboard-new="messages">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            {{ __('dashboard.write_message') }}
                        </x-bento.btn>
                    </header>
                    {{-- Quatre conversations, sans ascenseur : dans une tuile de la colonne de droite, une
                         5e ligne coupee dans une zone qui defile se lisait comme un defaut. Le reste est
                         a un bouton (« Toute la messagerie »). Le compteur de non-lus, lui, porte sur
                         toutes les conversations recentes. --}}
                    <div data-dashboard-list class="space-y-0.5 px-2 pb-2">
                        @foreach($recentMessages->take(4) as $tx)
                        @php
                            $other = $_moi === $tx->buyer_id ? $tx->seller : $tx->buyer;
                            $lastMsg = $tx->messages->first();
                            $_nonLu = $_estNonLu($tx);
                        @endphp
                        <div class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition hover:bg-gray-50 dark:hover:bg-gray-700/40" data-dashboard-conversation="{{ $tx->id }}">
                            <img src="{{ $other->avatar_url }}" class="h-9 w-9 shrink-0 rounded-full" alt="">
                            <div class="min-w-0 flex-1">
                                <p @class(['flex items-center gap-2 text-sm text-gray-900 dark:text-gray-100', 'font-bold' => $_nonLu, 'font-medium' => ! $_nonLu])>
                                    <span class="truncate">{{ $other->publicDisplayName() }}</span>
                                    @if($_nonLu)
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-amber-500" role="img" aria-label="{{ __('dashboard.unread') }}"></span>
                                    @endif
                                </p>
                                @if($lastMsg)
                                <p @class(['truncate text-xs', 'text-gray-600 dark:text-gray-300' => $_nonLu, 'text-gray-400' => ! $_nonLu])>{{ \App\Support\Markdown\TexteBrut::apercu($lastMsg->body, 45, '...') }}</p>
                                @endif
                            </div>
                            @if($_nonLu)
                            <x-bento.btn variant="soft" :href="$_dashRoute('messages.show', ['transaction' => $tx])">{{ __('dashboard.reply') }}</x-bento.btn>
                            @else
                            <x-bento.btn variant="ghost" :href="$_dashRoute('messages.show', ['transaction' => $tx])">{{ __('dashboard.open') }}</x-bento.btn>
                            @endif
                        </div>
                        @endforeach
                    </div>
                    <footer class="mt-auto flex flex-wrap gap-3 border-t border-gray-100 px-5 py-3.5 dark:border-gray-700">
                        <x-bento.btn variant="ghost" size="md" :href="$_dashRoute('messages.index')" data-dashboard-all="messages">{{ __('dashboard.all_messages') }}</x-bento.btn>
                    </footer>
                </section>
                @endif
            </div>
            @endif

            {{-- ── Mes propositions : une bande de tuiles ──────────────────────────── --}}
            <section data-dashboard-card="services" class="{{ $_tuile }} order-2 lg:order-3 lg:col-span-12">
                {{-- Le bloc du titre ne retrecit jamais sous son contenu (`min-w-fit`) : sur telephone ce
                     sont les BOUTONS qui passent a la ligne, pas le titre qui se casse en deux. --}}
                <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 pb-3 pt-5">
                    <div class="flex min-w-fit flex-1 items-baseline gap-x-3">
                        <h2 class="text-base font-bold text-gray-900 dark:text-gray-100">{{ __('dashboard.my_services') }}</h2>
                        <span class="{{ $_compteur }}">{{ trans_choice('dashboard.services_active_count', count($myServices), ['count' => count($myServices)]) }}</span>
                    </div>
                    @if(count($myServices) > 0)
                    <x-bento.btn variant="ghost" size="md" :href="$_dashRoute('dashboard.services')" data-dashboard-all="services">{{ __('dashboard.view_all') }}</x-bento.btn>
                    @endif
                    <x-bento.btn variant="primary" size="md" :href="$_dashServicesCreateHref" data-dashboard-new="services">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                        {{ __('dashboard.new_service') }}
                    </x-bento.btn>
                </header>
                {{-- Ascenseur au-dela de 6 propositions : deux rangees de trois restent entieres,
                     la troisieme depasse — c'est ce qui DIT qu'il y a de la suite. --}}
                <div class="px-5 pb-5">
                    <div data-dashboard-list @class(['grid gap-3 sm:grid-cols-2 lg:grid-cols-3', 'max-h-[21rem] overflow-y-auto pr-1' => count($myServices) > 6])>
                        @forelse($myServices as $service)
                        <article class="flex min-w-0 flex-col gap-2 rounded-xl border border-gray-200 bg-gray-50 p-3.5 dark:border-gray-700 dark:bg-gray-700/40" data-dashboard-service="{{ $service->id }}">
                            {{-- TASK-1935 P25 — le titre mene a la fiche (la page de suivi, comme « Voir tout »). --}}
                            <a href="{{ $_dashRoute('dashboard.services.detail', ['service' => $service->publicRouteKey()]) }}" class="line-clamp-2 text-sm font-semibold leading-snug text-gray-900 hover:text-indigo-600 dark:text-gray-100 dark:hover:text-indigo-300" data-dashboard-service-open>{{ $service->title }}</a>
                            <p class="flex flex-wrap gap-x-3 text-xs text-gray-500 dark:text-gray-400">
                                <span class="tabular-nums">{{ $service->points_cost }} pts</span>
                                <span>{{ $service->category->displayName('transactions') }}</span>
                            </p>
                            <div class="mt-auto flex flex-wrap items-center gap-2 pt-1">
                                <x-bento.btn variant="ghost" :href="$_dashRoute('services.edit', ['service' => $service])">{{ __('dashboard.edit') }}</x-bento.btn>
                                {{-- TASK-1935 P25 — « Desactiver » (et non plus « Supprimer ») : la proposition se
                                     reactive depuis « Voir tout ». --}}
                                <form method="POST" action="{{ $_dashRoute('services.status', ['service' => $service]) }}" class="flex items-center gap-2" x-data="{ asked: false }" data-dashboard-service-deactivate>
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="paused">
                                    <template x-if="!asked">
                                        <x-bento.btn variant="ghost" x-on:click="asked = true">{{ __('dashboard.deactivate') }}</x-bento.btn>
                                    </template>
                                    <template x-if="asked">
                                        <span class="flex items-center gap-2">
                                            <span class="whitespace-nowrap text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('dashboard.deactivate_question') }}</span>
                                            <x-bento.btn variant="primary" type="submit">{{ __('dashboard.yes') }}</x-bento.btn>
                                            <x-bento.btn variant="ghost" x-on:click="asked = false">{{ __('dashboard.no') }}</x-bento.btn>
                                        </span>
                                    </template>
                                </form>
                            </div>
                        </article>
                        @empty
                        <p class="col-span-full py-6 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('dashboard.no_active_service') }}</p>
                        @endforelse
                    </div>
                </div>
            </section>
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
