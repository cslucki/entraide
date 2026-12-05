{{-- TASK-1910 C5 — le detail du bilan d'entraide d'un membre.

     Cyril, 28/11 : depuis la carte « Stats » du profil, voir sur une page
     distincte QUI a ete aide, sur QUELLE annonce (proposition ou demande
     d'aide), et toutes les transactions de l'aidant. « Aide recue » n'apparait
     que si elle existe (« 0 fois aide » ne s'affiche pas). --}}
@php
    $_org = currentOrganization();
    $_scope = request()->segment(1) === 'org' && $_org && $_org->slug === request()->segment(2);
    $urlOrg = function (string $route, array $params = []) use ($_scope, $_org): string {
        return $_scope && Route::has('organization.'.$route)
            ? route('organization.'.$route, ['organization' => $_org->slug] + $params)
            : route($route, $params);
    };
    $urlProfil = fn (\App\Models\User $u) => $urlOrg('profile.show', ['user' => $u->profileRouteKey()]);
    $nom = $user->publicDisplayName();
@endphp
<x-app-layout>
    <x-slot name="title">{{ __('profile.echanges.title', ['name' => $nom]) }}</x-slot>

    <x-page-topbar :back="$urlProfil($user)"
                   :title="__('profile.echanges.title', ['name' => $nom])"
                   :label="__('profile.echanges.back')" />

    <x-page-container>
        <div class="mx-auto max-w-3xl space-y-8" data-profile-exchanges>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('profile.echanges.intro') }}</p>

            @if($proposition)
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800 dark:border-indigo-800 dark:bg-indigo-900/20 dark:text-indigo-200"
                 data-exchanges-filter>
                <span>{{ __('profile.echanges.filtered', ['title' => $proposition->title]) }}</span>
                <a href="{{ $urlOrg('profile.exchanges', ['user' => $user->profileRouteKey()]) }}" class="font-medium underline-offset-2 hover:underline">{{ __('profile.echanges.show_all') }}</a>
            </div>
            @endif

            @foreach([
                ['cle' => 'given', 'liste' => $aidesApportees, 'role' => 'seller', 'toujours' => true],
                ['cle' => 'received', 'liste' => $aidesRecues, 'role' => 'buyer', 'toujours' => false],
            ] as $_bloc)
                @continue(! $_bloc['toujours'] && $_bloc['liste']->isEmpty())
                <section data-exchanges-section="{{ $_bloc['cle'] }}">
                    <h2 class="mb-3 text-sm font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                        {{ __('profile.echanges.'.$_bloc['cle']) }}
                        <span class="font-normal normal-case">({{ $_bloc['liste']->count() }})</span>
                    </h2>

                    @if($_bloc['liste']->isEmpty())
                        <p class="text-sm italic text-gray-400">{{ __('profile.echanges.empty') }}</p>
                    @else
                    <ul class="space-y-3">
                        @foreach($_bloc['liste'] as $_t)
                            @php
                                // L'AUTRE personne de l'echange.
                                $_autre = $_bloc['role'] === 'seller' ? $_t->buyer : $_t->seller;
                                $_annonce = $_t->service ?? $_t->serviceRequest;
                                $_estProposition = $_t->service !== null;
                                $_lienAnnonce = $_annonce && ! ($_estProposition && $_annonce->trashed())
                                    ? ($_estProposition
                                        ? $urlOrg('services.show', ['service' => $_annonce->publicRouteKey()])
                                        : $urlOrg('requests.show', ['request' => $_annonce->publicRouteKey()]))
                                    : null;
                            @endphp
                            <li class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800" data-exchange="{{ $_t->id }}">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        @if($_autre)
                                        <img src="{{ $_autre->avatar_url }}" alt="" class="h-9 w-9 flex-shrink-0 rounded-full object-cover">
                                        @endif
                                        <div class="min-w-0">
                                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100">
                                                @if($_autre && $_autre->banned_at === null)
                                                    {{ __('profile.echanges.'.($_bloc['role'] === 'seller' ? 'helped' : 'helped_by'), ['name' => '']) }}<a href="{{ $urlProfil($_autre) }}" class="text-indigo-600 hover:underline dark:text-indigo-400" data-exchange-person>{{ $_autre->publicDisplayName() }}</a>
                                                @else
                                                    {{ __('profile.echanges.'.($_bloc['role'] === 'seller' ? 'helped' : 'helped_by'), ['name' => __('profile.deactivated_user')]) }}
                                                @endif
                                            </p>
                                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                                {{ $_t->completed_at?->translatedFormat('j F Y') }}
                                            </p>
                                        </div>
                                    </div>
                                    <span class="inline-flex flex-shrink-0 items-center gap-1 rounded-lg bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-600 dark:bg-indigo-900/20 dark:text-indigo-300" data-entraide-temps>
                                        <x-icone-sablier class="h-3.5 w-3.5" />
                                        {{ \App\Support\Entraide\TempsPartage::duree($_t->points_agreed, offertSiZero: true) }}
                                    </span>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3 text-sm dark:border-gray-700/60">
                                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $_estProposition ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-900/20 dark:text-amber-300' }}">
                                        {{ __('profile.echanges.'.($_estProposition ? 'on_offer' : 'on_request')) }}
                                    </span>
                                    @if($_lienAnnonce)
                                        <a href="{{ $_lienAnnonce }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400" data-exchange-listing>{{ $_annonce->title }}</a>
                                    @elseif($_annonce)
                                        <span class="text-gray-600 dark:text-gray-300">{{ $_annonce->title }}</span>
                                        <span class="text-xs text-gray-400">· {{ __('profile.echanges.deleted') }}</span>
                                    @else
                                        <span class="text-xs text-gray-400">{{ __('profile.echanges.deleted') }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @endif
                </section>
            @endforeach
        </div>
    </x-page-container>
</x-app-layout>
