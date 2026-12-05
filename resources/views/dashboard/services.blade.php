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
                   :title="__('dashboard.my_services_page_title')"
                   :label="__('dashboard.back_to_dashboard')"
                   data-dashboard-topbar="services">
        <x-slot:action>
            <a href="{{ $_dashRoute('services.create') }}" class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-700">+ {{ __('dashboard.new') }}</a>
        </x-slot:action>
    </x-page-topbar>

    <x-page-container width="7xl">

        @if($services->isEmpty())
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-12 text-center">
                <p class="text-gray-500 dark:text-gray-400">{{ __('dashboard.no_services') }}</p>
                <a href="{{ $_dashRoute('services.create') }}" class="mt-3 inline-block text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-300">{{ __('dashboard.create_service_link') }}</a>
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
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ trans_choice('dashboard.helped', 2) }}</th>
                                <th class="px-5 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('dashboard.table_action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($services as $service)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400">{{ $service->created_at->isoFormat('D MMM YYYY') }}</td>
                                <td class="px-5 py-4">
                                    <a href="{{ $_dashRoute('dashboard.services.detail', ['service' => $service->publicRouteKey()]) }}" class="font-medium text-gray-900 hover:text-indigo-600 dark:text-gray-100 dark:hover:text-indigo-300">{{ $service->title }}</a>
                                </td>
                                {{-- TASK-1916 C2 — la categorie, puis la ou les sous-categories de
                                     competences, qui passent a la ligne. --}}
                                <td class="px-5 py-4">
                                    <div class="flex max-w-xs flex-wrap items-center gap-1">
                                        @if($service->category)
                                        <span data-service-category class="inline-flex whitespace-nowrap items-center px-2.5 py-0.5 rounded-full text-xs font-medium" style="background-color: {{ $service->category->color ?? '#e5e7eb' }}20; color: {{ $service->category->color ?? '#6b7280' }}">{{ $service->category->displayName('transactions') }}</span>
                                        @endif
                                        @foreach($service->skills as $_competence)
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300" data-service-skill>{{ $_competence->name }}</span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400" data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::estOffert($service->points_cost) ? __('entraide.temps.offert') : \App\Support\Entraide\TempsPartage::enMinutes($service->points_cost) }}</td>
                                <td class="px-5 py-4 whitespace-nowrap text-gray-600 dark:text-gray-400">{{ trans_choice('dashboard.helped_count', $service->transactions->count()) }}</td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    {{-- TASK-1916 C2 (demande Cyril) — un BOUTON, comme la liste
                                         des demandes ; « Voir tout » retire : le titre mene deja
                                         au detail. --}}
                                    <div class="flex items-center gap-2" data-service-actions="{{ $service->id }}">
                                        @can('update', $service)
                                        <a href="{{ $_dashRoute('services.edit', ['service' => $service]) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 shadow-sm transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">{{ __('dashboard.edit_service') }}</a>
                                        @endcan
                                        {{-- TASK-1935 P25 — « Desactiver » / « Reactiver », et le badge « Desactivee ». --}}
                                        @can('update', $service)
                                        @if(in_array($service->status, ['active', 'paused'], true))
                                        <form method="POST" action="{{ $_dashRoute('services.status', ['service' => $service]) }}" data-service-toggle="{{ $service->status === 'active' ? 'paused' : 'active' }}">
                                            @csrf @method('PATCH')
                                            <input type="hidden" name="status" value="{{ $service->status === 'active' ? 'paused' : 'active' }}">
                                            <button type="submit" class="inline-flex items-center rounded-lg px-3 py-1.5 text-xs font-medium shadow-sm transition {{ $service->status === 'active' ? 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700' : 'bg-emerald-600 text-white hover:bg-emerald-700' }}">{{ $service->status === 'active' ? __('dashboard.deactivate') : __('dashboard.reactivate') }}</button>
                                        </form>
                                        @endif
                                        @endcan
                                        @if($service->status !== 'active')
                                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200" data-service-state="{{ $service->status }}">{{ __('dashboard.service_status.'.$service->status) }}</span>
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
                {{ $services->links() }}
            </div>
        @endif
    </x-page-container>
</x-app-layout>
