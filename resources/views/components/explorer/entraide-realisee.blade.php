@props(['fiche'])
{{-- TASK-1916 C3 — une fiche « Entraide realisee », proposition « Fiches
     bento » retenue par Cyril : le recit (type, titre, Boucle, categorie,
     sous-categories, description depliable), les personnes, la note, et
     l'extrait du commentaire le plus recent. Une colonne sur smartphone,
     trois cellules a partir de `lg`. --}}
@php
    $estDemande = $fiche->type === 'request';
    $affichable = fn ($personne) => \App\Support\Entraide\EntraidesRealisees::affichable($personne);
    $nomDe = fn ($personne) => $affichable($personne) ? $personne->full_name : __('profile.deactivated_user');
@endphp
<article {{ $attributes }} class="grid gap-2 rounded-3xl border border-gray-200 bg-gray-100 p-2 dark:border-gray-700 dark:bg-gray-900 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)_minmax(0,0.9fr)]"
         data-entraide-realisee="{{ $fiche->cle }}" data-entraide-type="{{ $fiche->type }}">

    <section class="flex min-w-0 flex-col gap-3 rounded-2xl bg-white p-5 dark:bg-gray-800 lg:col-start-1 lg:row-span-2 lg:row-start-1">
        <div class="flex items-center justify-between gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $estDemande ? 'bg-pink-100 text-pink-800 dark:bg-pink-900/40 dark:text-pink-300' : 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-300' }}">
                @if($estDemande)
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="M15 15l3.5 3.5M9 15l-3.5 3.5M15 9l3.5-3.5M9 9L5.5 5.5"/></svg>
                    {{ __('explorer.completed_type_request') }}
                @else
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>
                    {{ __('explorer.completed_type_service') }}
                @endif
            </span>
            <time class="whitespace-nowrap text-xs text-gray-500 dark:text-gray-400" datetime="{{ $fiche->date->toDateString() }}">{{ $fiche->date->locale(app()->getLocale())->isoFormat('MMM YYYY') }}</time>
        </div>

        <h3 class="text-lg font-bold leading-snug tracking-tight text-gray-900 dark:text-gray-100 sm:text-xl">{{ $fiche->titre }}</h3>

        <div class="flex flex-wrap gap-1.5">
            @forelse($fiche->boucles as $boucle)
                <span class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-200" data-entraide-boucle>
                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/></svg>
                    {{ $boucle['prive'] ? __('explorer.completed_loop_private') : $boucle['nom'] }}
                </span>
            @empty
                <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300" data-entraide-boucle-aucune>{{ __('dashboard.request_audience_everyone') }}</span>
            @endforelse
            @if($fiche->categorie)
                <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold text-white" style="background-color: {{ $fiche->categorie->color }}">{{ $fiche->categorie->displayName('transactions') }}</span>
            @endif
            @foreach($fiche->competences as $competence)
                <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200" data-entraide-competence>{{ $competence->name }}</span>
            @endforeach
        </div>

        @if($fiche->description !== '')
            @php $lire = $estDemande ? __('explorer.completed_read_request') : __('explorer.completed_read_service'); @endphp
            <div class="mt-auto" x-data="{ ouvert: false }">
                <button type="button" @click="ouvert = ! ouvert" aria-expanded="false" :aria-expanded="ouvert ? 'true' : 'false'" aria-controls="entraide-{{ $fiche->cle }}"
                        class="inline-flex min-h-[44px] items-center gap-1.5 text-sm font-semibold text-indigo-600 hover:text-indigo-800 dark:text-indigo-300 dark:hover:text-indigo-200" data-entraide-deplier>
                    <span x-text="ouvert ? @js(__('explorer.completed_hide')) : @js($lire)">{{ $lire }}</span>
                    <svg class="h-4 w-4 transition-transform" :class="ouvert && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </button>
                <p id="entraide-{{ $fiche->cle }}" x-show="ouvert" x-cloak class="max-w-prose whitespace-pre-line text-[15px] leading-relaxed text-gray-700 dark:text-gray-300" data-entraide-description>{{ $fiche->description }}</p>
            </div>
        @endif
    </section>

    <section class="flex min-w-0 flex-col gap-3.5 rounded-2xl bg-white p-5 dark:bg-gray-800 lg:col-start-2 lg:row-span-2 lg:row-start-1" data-entraide-personnes>
        <div class="flex items-center gap-3">
            @if($affichable($fiche->auteur))
                <img src="{{ $fiche->auteur->avatar_url }}" class="h-10 w-10 shrink-0 rounded-full object-cover" alt="">
            @else
                <span class="h-10 w-10 shrink-0 rounded-full bg-gray-200 dark:bg-gray-600" aria-hidden="true"></span>
            @endif
            <div class="min-w-0">
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $estDemande ? __('explorer.completed_helped_one') : __('explorer.completed_helper_one') }}</p>
                <p class="truncate text-[15px] font-semibold text-gray-900 dark:text-gray-100" data-entraide-auteur>{{ $nomDe($fiche->auteur) }}</p>
            </div>
        </div>
        <div class="h-px bg-gray-200 dark:bg-gray-700"></div>
        <div class="flex flex-col gap-2.5">
            <p class="text-xs text-gray-500 dark:text-gray-400" data-entraide-autres-libelle>{{ trans_choice($estDemande ? 'explorer.completed_helpers' : 'explorer.completed_helped', $fiche->nbAutres, ['count' => $fiche->nbAutres]) }}</p>
            @foreach($fiche->autres as $personne)
                <div class="flex min-w-0 items-center gap-2.5" data-entraide-autre>
                    @if($affichable($personne))
                        <img src="{{ $personne->avatar_url }}" class="h-7 w-7 shrink-0 rounded-full object-cover" alt="">
                    @else
                        <span class="h-7 w-7 shrink-0 rounded-full bg-gray-200 dark:bg-gray-600" aria-hidden="true"></span>
                    @endif
                    <span class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $nomDe($personne) }}</span>
                </div>
            @endforeach
            @if($fiche->autresEnPlus > 0)
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ trans_choice('explorer.completed_others_more', $fiche->autresEnPlus, ['count' => $fiche->autresEnPlus]) }}</p>
            @endif
        </div>
    </section>

    <section class="flex min-w-0 flex-col justify-center gap-1.5 rounded-2xl p-5 lg:col-start-3 lg:row-start-1 {{ $fiche->citation ? '' : 'lg:row-span-2' }} {{ $fiche->note !== null ? 'bg-amber-50 dark:bg-amber-900/30' : 'bg-white dark:bg-gray-800' }}" data-entraide-note="{{ $fiche->note ?? '' }}">
        @if($fiche->note !== null)
            <div class="flex items-baseline gap-2">
                <span class="text-2xl font-extrabold tracking-tight text-gray-900 dark:text-gray-100">{{ $fiche->note }}</span>
                <span class="inline-flex gap-0.5" role="img" aria-label="{{ __('explorer.completed_rating_aria', ['note' => $fiche->note]) }}">
                    @for($etoile = 1; $etoile <= 5; $etoile++)
                        <svg class="h-4 w-4 {{ $etoile <= round($fiche->moyenne) ? 'text-amber-600 dark:text-amber-400' : 'text-gray-300 dark:text-gray-600' }}" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.5L12 17.3l-5.9 3.2 1.3-6.5L2.5 9.4l6.6-.8z"/></svg>
                    @endfor
                </span>
            </div>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ trans_choice('explorer.completed_reviews', $fiche->nbAvis, ['count' => $fiche->nbAvis]) }}</p>
        @else
            <p class="text-sm font-semibold text-gray-600 dark:text-gray-300">{{ __('explorer.completed_not_rated') }}</p>
        @endif
    </section>

    @if($fiche->citation)
        <section class="flex min-w-0 flex-col gap-2 rounded-2xl bg-white p-5 dark:bg-gray-800 lg:col-start-3 lg:row-start-2" data-entraide-citation>
            <blockquote class="line-clamp-5 text-[15px] leading-normal text-gray-700 dark:text-gray-300">« {{ $fiche->citation }} »</blockquote>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $nomDe($fiche->citationPar) }}</p>
        </section>
    @endif
</article>
