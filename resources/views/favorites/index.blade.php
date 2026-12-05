<x-app-layout>
    {{-- TASK-1812 correctif 02 — cette page n'affiche QUE des favoris de
         services : les deux liens « explorer » ci-dessous doivent donc
         toujours ouvrir l'onglet Propositions, jamais le defaut Demandes
         (TASK-1788). Sans `tab=services`, ils renvoyaient sur les demandes
         d'aide — un favori n'en est jamais une. --}}
    @php
        $_favoritesOrgSlug = request()->route('organization');
        $_servicesExploreHref = $_favoritesOrgSlug
            ? route('organization.explorer', ['organization' => $_favoritesOrgSlug, 'tab' => 'services'])
            : route('explorer', ['tab' => 'services']);
    @endphp
    <x-slot name="title">{{ __('favorites.title') }}</x-slot>

    {{-- TASK-1749 — la barre du haut standard (`x-page-topbar`).

         Le gros `<h1>` qui vivait DANS le conteneur est retire : la barre
         porte desormais le titre, et les garder tous les deux l'aurait affiche
         deux fois sur la meme page. Les paragraphes d'introduction restent —
         ce sont du CONTENU, pas un titre.

         `organizationScopedUrl()` et pas `route('dashboard')` : le retour doit
         rester dans le locataire. C'est le defaut que TASK-1697 a corrige neuf
         fois sur la seule fiche profil. --}}
    <x-page-topbar :back="organizationScopedUrl('dashboard', 'organization.dashboard')"
                   :title="__('favorites.title')"
                   :label="__('dashboard.back_to_dashboard')" />

    <x-page-container>
        <x-user-dashboard-nav class="mb-8" />

        @if($favorites->isEmpty())
        <div class="text-center py-16 text-gray-400">
            <svg class="w-12 h-12 mx-auto mb-3 opacity-30" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z" />
            </svg>
            <p>{{ __('favorites.empty') }}</p>
            <a href="{{ $_servicesExploreHref }}" class="mt-3 inline-block text-indigo-600 hover:underline text-sm">{{ __('favorites.explore', ['services' => $T['services']]) }}</a>
        </div>
        @else
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($favorites as $fav)
            @php $service = $fav->service; @endphp
            @if($service)
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden">
                <div class="p-5">
                    <div class="flex items-center justify-between mb-3">
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium text-white" style="background-color:{{ $service->category->color }}">
                            {{ $service->category->displayName('transactions') }}
                        </span>
                        <div class="flex items-center gap-2">
                            <span class="text-indigo-600 dark:text-indigo-400 font-bold text-sm" data-entraide-temps>{{ \App\Support\Entraide\TempsPartage::libelle($service->points_cost) }}</span>
                            <form method="POST" action="{{ $_favoritesOrgSlug ? route('organization.favorites.toggle', ['organization' => $_favoritesOrgSlug, 'service' => $service]) : route('favorites.toggle', $service) }}">
                                @csrf
                                <button class="text-red-400 hover:text-red-600" title="{{ __('favorites.remove') }}">
                                    <svg class="w-5 h-5 fill-current" viewBox="0 0 24 24"><path d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                </button>
                            </form>
                        </div>
                    </div>
                    <a href="{{ route('services.show', $service->publicRouteKey()) }}" class="block">
                        <h3 class="font-semibold text-gray-900 dark:text-gray-100 mb-1 hover:text-indigo-600 line-clamp-1">{{ $service->title }}</h3>
                        <p class="text-gray-500 dark:text-gray-400 text-sm line-clamp-2 mb-3">{{ $service->description }}</p>
                    </a>
                    <div class="flex flex-wrap gap-1 mb-3">
                        @foreach($service->skills->take(3) as $skill)
                        <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 rounded text-xs">{{ $skill->name }}</span>
                        @endforeach
                    </div>
                    <a href="{{ route('profile.show', $service->user->profileRouteKey()) }}"
                       class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <img src="{{ $service->user->avatar_url }}" class="w-5 h-5 rounded-full" alt="">
                        {{ $service->user->fullName }}
                    </a>
                </div>
            </div>
            @endif
            @endforeach
        </div>
        <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-4">
            <a href="{{ $_servicesExploreHref }}"
               class="inline-flex items-center gap-2 text-sm text-indigo-600 dark:text-indigo-400 hover:underline font-medium">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                {{ __('favorites.browse_services') }}
            </a>
            {{ $favorites->links() }}
        </div>
        @endif
    </x-page-container>
</x-app-layout>
