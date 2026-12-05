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
    {{-- TASK-1749 — la barre du haut standard, servie par `x-page-topbar`.

         Ces deux pages portaient un en-tete a elles : lien texte
         « ← Retour au tableau de bord » surmontant un titre de 24px, A
         L'INTERIEUR du conteneur. Le reste du produit porte une barre
         collante en pleine largeur.

         Le bouton « + Nouveau » monte DANS la barre : c'est le geste principal
         de la page, et le laisser plus bas l'aurait decroche du titre auquel
         il se rapporte. --}}
    <x-page-topbar :back="$_dashRoute('dashboard')"
                   :title="__('dashboard.my_requests_page_title')"
                   :label="__('dashboard.back_to_dashboard')"
                   data-dashboard-topbar="requests">
        <x-slot:action>
            <a href="{{ $_dashRoute('requests.create') }}" class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-700">+ {{ __('dashboard.new') }}</a>
        </x-slot:action>
    </x-page-topbar>

    <x-page-container width="7xl">

        @if($serviceRequests->isEmpty())
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <p class="text-gray-500 dark:text-gray-400">{{ __('dashboard.no_requests') }}</p>
                <a href="{{ $_dashRoute('requests.create') }}" class="mt-3 inline-block text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-300">{{ __('dashboard.create_request') }}</a>
            </div>
        @else
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/50">
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_date') }}</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_title') }}</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_category') }}</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_time') }}</th>
                                {{-- TASK-1916 C2 (demande Cyril) — colonnes « Mode » et
                                     « Pieces jointes » retirees : elles restent sur la page
                                     detail. --}}
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ trans_choice('dashboard.helpers', 2) }}</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($serviceRequests as $req)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400">{{ $req->created_at->isoFormat('D MMM YYYY') }}</td>
                                <td class="px-5 py-4">
                                    <a href="{{ $_dashRoute('dashboard.requests.detail', ['serviceRequest' => $req->publicRouteKey()]) }}" class="font-medium text-gray-900 hover:text-indigo-600 dark:text-gray-100 dark:hover:text-indigo-300">{{ $req->title }}</a>
                                    {{-- TASK-1885 C6 — posee dans une Boucle (badge + lien) ou pour tout le monde. --}}
                                    @php($_boucles = ($bouclesParDemande ?? [])[(string) $req->id] ?? collect())
                                    <div class="mt-1 flex flex-wrap items-center gap-1" data-request-audience="{{ $_boucles->isEmpty() ? 'everyone' : 'loop' }}">
                                        @forelse($_boucles->take(2) as $_boucle)
                                            <a href="{{ $_dashRoute('loops.show', ['loop' => $_boucle->slug ?: $_boucle->id]) }}"
                                               data-request-loop="{{ $_boucle->id }}"
                                               title="{{ __('dashboard.request_audience_loop_title', ['name' => $_boucle->name]) }}"
                                               class="inline-flex max-w-[14rem] items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700 transition hover:bg-indigo-100 dark:bg-indigo-900/40 dark:text-indigo-300 dark:hover:bg-indigo-900/60">
                                                <svg class="h-3 w-3 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/></svg>
                                                <span class="truncate">{{ __('dashboard.request_audience_loop', ['name' => $_boucle->name]) }}</span>
                                            </a>
                                        @empty
                                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('dashboard.request_audience_everyone') }}</span>
                                        @endforelse
                                        @if($_boucles->count() > 2)
                                            <span class="text-xs text-gray-500 dark:text-gray-400">+{{ $_boucles->count() - 2 }}</span>
                                        @endif
                                    </div>
                                </td>
                                {{-- TASK-1916 C2 — la categorie, puis la ou les sous-categories de
                                     competences, qui passent a la ligne. --}}
                                <td class="px-5 py-4">
                                    <div class="flex max-w-xs flex-wrap items-center gap-1">
                                        @if($req->category)
                                        <span data-request-category class="inline-flex whitespace-nowrap items-center px-2.5 py-0.5 rounded-full text-xs font-medium" style="background-color: {{ $req->category->color ?? '#e5e7eb' }}20; color: {{ $req->category->color ?? '#6b7280' }}">{{ $req->category->displayName('transactions') }}</span>
                                        @endif
                                        @if($req->skill)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300" data-request-skill>{{ $req->skill->name }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400" data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::fourchette($req->budget_min, $req->budget_max) }}</td>
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400">{{ trans_choice('dashboard.helpers_count', $req->transactions->count()) }}</td>
                                {{-- TASK-1916 C2 (demande Cyril) — des BOUTONS, et « Ma demande
                                     est pourvue » ici aussi. « Voir tout » est retire : le titre
                                     mene deja au detail. Une demande pourvue le dit par une
                                     pastille, sans geste. --}}
                                <td class="px-5 py-4 whitespace-nowrap" data-request-actions="{{ $req->id }}">
                                    <div class="flex items-center gap-2">
                                        @can('update', $req)
                                        <a href="{{ $_dashRoute('requests.edit', ['request' => $req]) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">{{ __('dashboard.edit_request') }}</a>
                                        @endcan
                                        @if($req->status === 'closed')
                                        <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300" data-request-state="closed">{{ __('dashboard.request_fulfilled') }}</span>
                                        @else
                                        <form method="POST" action="{{ $_dashRoute('requests.destroy', ['request' => $req]) }}" x-data="{ asked: false }" data-request-mark-fulfilled="{{ $req->id }}">
                                            @csrf @method('DELETE')
                                            <template x-if="!asked">
                                                <button type="button" @click="asked = true" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white shadow-sm transition hover:bg-emerald-700">{{ __('dashboard.mark_fulfilled') }}</button>
                                            </template>
                                            <template x-if="asked">
                                                <span class="flex items-center gap-x-2 text-xs">
                                                    <span class="text-gray-500 dark:text-gray-400">{{ __('dashboard.sure') }}</span>
                                                    <button type="submit" class="font-semibold text-emerald-700 hover:underline dark:text-emerald-400">{{ __('dashboard.yes') }}</button>
                                                    <button type="button" @click="asked = false" class="text-gray-500 hover:underline dark:text-gray-400">{{ __('dashboard.no') }}</button>
                                                </span>
                                            </template>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-6">
                {{ $serviceRequests->links() }}
            </div>
        @endif
    </x-page-container>
</x-app-layout>
