<x-app-layout>
    @php
        $_dashOrgSlug = $organization?->slug;
        $_dashRoute = function (string $name, array $params = []) use ($_dashOrgSlug): string {
            $orgRoute = 'organization.' . $name;
            return $_dashOrgSlug && Route::has($orgRoute)
                ? route($orgRoute, ['organization' => $_dashOrgSlug] + $params)
                : route($name, $params);
        };
    @endphp
    <div class="max-w-4xl mx-auto px-4 py-8">
        <a href="{{ $_dashRoute('dashboard.requests') }}" class="hidden text-sm text-indigo-600 hover:underline dark:text-indigo-400 md:inline">&larr; {{ __('dashboard.back_to_requests') }}</a>

        <div class="mt-0 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden md:mt-4">
            <div class="px-6 py-5 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">{{ $serviceRequest->title }}</h1>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        @if($serviceRequest->category)
                        <span data-request-category class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" style="background-color: {{ $serviceRequest->category->color ?? '#e5e7eb' }}20; color: {{ $serviceRequest->category->color ?? '#6b7280' }}">{{ $serviceRequest->category->displayName('transactions') }}</span>
                        @endif
                        {{-- TASK-1916 C2 — la sous-categorie de competences (T1910 C6). --}}
                        @if($serviceRequest->skill)
                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300" data-request-skill>{{ $serviceRequest->skill->name }}</span>
                        @endif
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    {{-- TASK-1935 P1 — « Modifier » reste offert quand des echanges sont en cours (les aidants sont
                         prevenus dans leur fil) ; une demande pourvue ne se modifie pas, elle se relance. --}}
                    @if($serviceRequest->status !== 'closed')
                    <a href="{{ $_dashRoute('requests.edit', ['request' => $serviceRequest]) }}" class="inline-flex items-center px-3 py-1.5 bg-indigo-600 text-white text-xs font-medium rounded-lg hover:bg-indigo-700 transition">{{ __('dashboard.edit_request') }}</a>
                    @endif
                    {{-- TASK-1916 C2 — « Ma demande est pourvue » : offert tant que la
                         demande ne l'est pas, avec ou sans aidant accepte. --}}
                    @if($serviceRequest->status !== 'closed')
                    <form method="POST" action="{{ $_dashRoute('requests.destroy', ['request' => $serviceRequest]) }}" x-data="{ asked: false }" data-request-mark-fulfilled>
                        @csrf @method('DELETE')
                        <template x-if="!asked">
                            <button type="button" @click="asked = true" class="inline-flex items-center px-3 py-1.5 bg-emerald-600 text-white text-xs font-medium rounded-lg hover:bg-emerald-700 transition">{{ __('dashboard.mark_fulfilled') }}</button>
                        </template>
                        <template x-if="asked">
                            <span class="flex flex-wrap items-center gap-x-2 text-xs">
                                <span class="text-gray-500">{{ __('dashboard.sure') }}</span>
                                <button type="submit" class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400">{{ __('dashboard.yes') }}</button>
                                <button type="button" @click="asked = false" class="text-gray-400 hover:underline">{{ __('dashboard.no') }}</button>
                            </span>
                        </template>
                    </form>
                    @endif
                    {{-- TASK-1916 C2 — le statut BRUT (« in_progress ») s'affichait. --}}
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium
                        {{ $serviceRequest->status === 'closed' ? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400' : 'bg-green-100 dark:bg-green-900 text-green-700 dark:text-green-300' }}"
                          data-request-state="{{ $serviceRequest->status }}">
                        {{ $serviceRequest->status === 'closed' ? __('dashboard.request_fulfilled') : __('dashboard.request_open') }}
                    </span>
                </div>
            </div>

            <div class="px-6 py-5 space-y-4">
                <div class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <span class="text-gray-500 dark:text-gray-400">{{ __('dashboard.table_date') }} :</span>
                        <span class="ml-2 text-gray-900 dark:text-gray-100">{{ $serviceRequest->created_at->isoFormat('D MMM YYYY') }}</span>
                    </div>
                    <div>
                        {{-- TASK-1916 C2 — le temps d'abord, puis son equivalent en points. --}}
                        <span class="text-gray-500 dark:text-gray-400">{{ __('dashboard.table_time') }} :</span>
                        <span class="ml-2 text-gray-900 dark:text-gray-100" data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::fourchette($serviceRequest->budget_min, $serviceRequest->budget_max, avecPoints: true) }}</span>
                    </div>
                    <div>
                        <span class="text-gray-500 dark:text-gray-400">{{ __('dashboard.table_delivery_mode') }} :</span>
                        <span class="ml-2 text-gray-900 dark:text-gray-100">{{ __("dashboard.delivery_{$serviceRequest->delivery_mode}") }}</span>
                    </div>
                    @if($serviceRequest->deadline)
                    <div>
                        <span class="text-gray-500 dark:text-gray-400">Délai :</span>
                        <span class="ml-2 text-gray-900 dark:text-gray-100">{{ $serviceRequest->deadline->isoFormat('D MMM YYYY') }}</span>
                    </div>
                    @endif
                </div>

                @if($serviceRequest->description)
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-2">Description</h3>
                    <div class="text-sm text-gray-600 dark:text-gray-400 whitespace-pre-wrap">{{ $serviceRequest->description }}</div>
                </div>
                @endif

                @if($serviceRequest->attachments->isNotEmpty())
                <div x-data="{ imageOpen: false, imageUrl: null }" x-on:keydown.escape.window="imageOpen = false">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-2">{{ __('dashboard.table_attachments') }}</h3>
                    {{-- TASK-1916 C2 — vignettes de 80 px ; sur smartphone, UNE rangee qui
                         defile horizontalement quand il y a plusieurs pieces jointes. --}}
                    <div class="-mx-1 flex snap-x flex-nowrap gap-3 overflow-x-auto px-1 pb-1 sm:flex-wrap sm:overflow-visible" data-attachments-row>
                        @foreach($serviceRequest->attachments as $attachment)
                            @if($attachment->isImage())
                            <button type="button" @click="imageUrl = @js($attachment->url); imageOpen = true" class="block h-20 w-20 shrink-0 snap-start overflow-hidden rounded-lg border border-gray-200 bg-gray-100 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 focus:ring-offset-white dark:border-gray-600 dark:bg-gray-700 dark:focus:ring-offset-gray-800">
                                <img src="{{ $attachment->url }}" alt="{{ $attachment->original_name }}" class="h-full w-full object-cover">
                            </button>
                            @else
                            <a href="{{ $attachment->url }}" target="_blank" class="inline-flex shrink-0 snap-start items-center gap-2 px-3 py-2 bg-gray-50 dark:bg-gray-700 rounded-lg text-xs text-gray-600 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-300 border border-gray-200 dark:border-gray-600">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                {{ $attachment->original_name }}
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

                @if($respondents->isNotEmpty())
                <div class="border-t border-gray-100 dark:border-gray-700 pt-4">
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">{{ trans_choice('dashboard.helpers', $respondents->count()) }}</h3>
                    <div class="space-y-3">
                        {{-- TASK-1916 C2 — un repondant a une DEMANDE est l'aidant :
                             `seller`. La liste affichait `buyer`, c'est-a-dire
                             l'auteur de la demande lui-meme, autant de fois qu'il
                             y avait de propositions. Chaque ligne dit aussi ou en
                             est l'echange, et une proposition declinee peut etre
                             reprise tant que la demande n'est pas pourvue. --}}
                        @foreach($respondents as $tx)
                        <x-dashboard.repondant :echange="$tx" :personne="$tx->seller" :conversation="$_dashRoute('messages.show', ['transaction' => $tx])">
                            @can('resume', $tx)
                            <form method="POST" action="{{ $_dashRoute('transactions.resume', ['transaction' => $tx]) }}" data-request-respondent-resume>
                                @csrf @method('PATCH')
                                <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-emerald-700">{{ __('messages.actions.resume') }}</button>
                            </form>
                            @endcan
                        </x-dashboard.repondant>
                        @endforeach
                    </div>
                </div>
                @endif
                {{-- TASK-1916 C2 — sans personne aidante, rien : plus de « Aucun répondant ». --}}
            </div>
        </div>
    </div>
</x-app-layout>
