{{-- TASK-1935 P20 (demande Cyril, 05/12) — l'apercu d'une piece jointe, DANS la page : une image,
     ou un PDF affiche par le navigateur. Lit `apercu` (`{ genre, url, nom }` ou `null`) dans le
     `x-data` englobant, que pose `x-entraide.piece-jointe`. `x-if` : le PDF n'est charge qu'a
     l'ouverture. Certains navigateurs de telephone n'affichent pas un PDF dans la page : le bouton
     « Ouvrir dans un onglet » reste la.

     P22 (demande Cyril, 05/12) — plusieurs images dans le groupe : un diaporama. Fleches de part et
     d'autre, compteur « 2 / 3 », fleches du clavier, balayage du doigt ; on boucle (apres la
     derniere, la premiere). PAS de `x-data` sur cette fenetre : un `x-data` imbrique perdait son
     `x-show` au rafraichissement du fil (`wire:poll`) et l'apercu disparaissait. Le pas est ecrit
     en ligne (`$aller`), l'etat reste dans `apercu`. --}}
@php
    $plusieurs = '(apercu?.images?.length ?? 0) > 1';
    $aller = fn (int $pas) => "if ({$plusieurs}) { const n = apercu.images.length; const i = (apercu.index + ({$pas}) + n) % n; apercu = { ...apercu, ...apercu.images[i], index: i } }";
@endphp
<div x-show="apercu" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6"
     role="dialog" aria-modal="true" x-bind:aria-label="apercu?.nom"
     x-on:keydown.escape.window="apercu = null"
     x-on:keydown.arrow-left.window="if (apercu) { {{ $aller(-1) }} }"
     x-on:keydown.arrow-right.window="if (apercu) { {{ $aller(1) }} }"
     data-apercu-piece>
    <div x-show="apercu" x-transition.opacity class="absolute inset-0 bg-gray-950/80 backdrop-blur-sm" x-on:click="apercu = null"></div>

    <div x-show="apercu" x-transition class="relative flex max-h-full w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-gray-900 shadow-2xl ring-1 ring-white/10">
        <div class="flex items-center gap-2 border-b border-white/10 px-3 py-2 sm:px-4">
            <p class="min-w-0 flex-1 truncate text-sm font-medium text-white" x-text="apercu?.nom"></p>
            <span x-show="{{ $plusieurs }}" class="flex-shrink-0 rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold tabular-nums text-white/80" data-apercu-compteur
                  x-text="(apercu?.index ?? 0) + 1 + ' / ' + (apercu?.images?.length ?? 0)"></span>
            <a x-bind:href="apercu?.url" target="_blank" rel="noopener" data-apercu-onglet
               class="inline-flex h-9 items-center gap-1.5 rounded-full bg-white/10 px-3 text-xs font-semibold text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                <span class="hidden sm:inline">{{ __('entraide.pieces.onglet') }}</span>
            </a>
            <a x-bind:href="apercu?.url" x-bind:download="apercu?.nom" data-apercu-telecharger
               class="inline-flex h-9 items-center gap-1.5 rounded-full bg-indigo-600 px-3 text-xs font-semibold text-white transition hover:bg-indigo-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                <span class="hidden sm:inline">{{ __('entraide.pieces.telecharger') }}</span>
            </a>
            <button type="button" x-on:click="apercu = null" data-apercu-fermer aria-label="{{ __('ui.close') }}"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <template x-if="apercu?.genre === 'image'">
            <div class="relative bg-black"
                 x-on:touchstart.passive="$el.dataset.toucheX = $event.changedTouches[0].clientX"
                 x-on:touchend="const d = $event.changedTouches[0].clientX - Number($el.dataset.toucheX); if (d < -50) { {{ $aller(1) }} } else if (d > 50) { {{ $aller(-1) }} }">
                <img x-bind:src="apercu.url" x-bind:alt="apercu.nom" class="max-h-[80vh] w-full object-contain" data-apercu-image>
                <template x-if="{{ $plusieurs }}">
                    <div>
                        <button type="button" x-on:click="{{ $aller(-1) }}" data-apercu-precedente aria-label="{{ __('entraide.pieces.precedente') }}" title="{{ __('entraide.pieces.precedente') }}"
                                class="absolute left-2 top-1/2 inline-flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white shadow-lg ring-1 ring-white/15 backdrop-blur transition hover:scale-105 hover:bg-black/75 focus:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:hover:scale-100 sm:left-4">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <button type="button" x-on:click="{{ $aller(1) }}" data-apercu-suivante aria-label="{{ __('entraide.pieces.suivante') }}" title="{{ __('entraide.pieces.suivante') }}"
                                class="absolute right-2 top-1/2 inline-flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/55 text-white shadow-lg ring-1 ring-white/15 backdrop-blur transition hover:scale-105 hover:bg-black/75 focus:outline-none focus-visible:ring-2 focus-visible:ring-white motion-reduce:hover:scale-100 sm:right-4">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                </template>
            </div>
        </template>
        <template x-if="apercu?.genre === 'pdf'">
            <iframe x-bind:src="apercu.url" x-bind:title="apercu.nom" class="h-[80vh] w-full bg-white" data-apercu-pdf></iframe>
        </template>
    </div>
</div>
