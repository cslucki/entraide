@props(['cible'])
{{-- TASK-1942 C6 (demande Cyril, 09/12) — le pop-up « Mentionner membres », COMMUN à tous les
     éditeurs à mentions. Logique : `resources/js/mentions/selecteur.js` (`selecteurDeMentions`).

     Tous les membres du contexte, triés par prénom, avatar à gauche ; recherche (prénom, nom,
     structure, ville) dès 2 caractères ; plusieurs choix dans la limite des mentions restantes ;
     « Insérer » place les mentions dans l'éditeur, au curseur. Feuille du bas sur téléphone,
     fenêtre centrée sur ordinateur. `x-teleport` : au-dessus de tout, hors des conteneurs
     `overflow` du fil. --}}
<div x-data="selecteurDeMentions(@js($cible))" data-mentions-selecteur="{{ $cible }}">
    <template x-teleport="body">
        <div x-show="ouvert" x-cloak
             x-on:keydown.escape.window="fermer()"
             class="fixed inset-0 z-[80] flex items-end justify-center bg-black/40 sm:items-center sm:p-4"
             x-on:click.self="fermer()"
             data-mentions-popup="{{ $cible }}">
            <div role="dialog" aria-modal="true" aria-label="{{ __('mentions.titre') }}"
                 class="flex max-h-[85vh] w-full flex-col rounded-t-2xl bg-white shadow-2xl dark:bg-gray-900 sm:max-w-md sm:rounded-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('mentions.titre') }}</h2>
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400" data-mentions-compteur
                          x-text="@js(__('mentions.compteur')).replace(':n', deja + choisis.length).replace(':max', max)"></span>
                </div>

                <div class="px-4 pt-3">
                    <input type="search" x-ref="recherche" x-model="q" x-on:input="rechercher()"
                           placeholder="{{ __('mentions.recherche') }}" autocomplete="off" data-mentions-recherche
                           class="w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100">
                    <p x-show="q.trim().length === 1" class="mt-1 text-xs text-gray-400">{{ __('mentions.aide_recherche') }}</p>
                    <p x-show="restant === 0" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-mentions-limite
                       x-text="@js(__('mentions.limite')).replace(':max', max)"></p>
                </div>

                <ul class="mt-2 flex-1 overflow-y-auto overscroll-contain px-2 pb-2" role="listbox" aria-multiselectable="true">
                    {{-- `@tous` / `@membres` (annonces du Flux) : en tête, insérés seuls. --}}
                    <template x-for="s in (q.trim() === '' ? speciaux : [])" :key="s.nom">
                        <li>
                            <button type="button" x-on:click="choisirSpecial(s)" x-bind:data-mentions-special="s.nom"
                                    class="flex min-h-11 w-full items-center gap-3 rounded-xl px-2 text-left text-sm hover:bg-gray-50 dark:hover:bg-gray-800">
                                <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-amber-100 text-sm font-semibold text-amber-700 dark:bg-amber-900/50 dark:text-amber-200">@</span>
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-900 dark:text-gray-100" x-text="s.nom"></span>
                                    <span class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="s.libelle"></span>
                                </span>
                            </button>
                        </li>
                    </template>
                    <template x-for="p in personnes" :key="p.id">
                        <li>
                            <button type="button" role="option" x-on:click="basculer(p)"
                                    x-bind:aria-selected="estChoisi(p) ? 'true' : 'false'"
                                    x-bind:disabled="! estChoisi(p) && choisis.length >= restant"
                                    x-bind:data-mentions-option="p.id"
                                    x-bind:class="estChoisi(p) ? 'bg-indigo-50 dark:bg-indigo-900/30' : 'hover:bg-gray-50 dark:hover:bg-gray-800'"
                                    class="flex min-h-11 w-full items-center gap-3 rounded-xl px-2 py-1.5 text-left text-sm transition disabled:cursor-not-allowed disabled:opacity-40">
                                <img x-bind:src="p.avatar" alt="" loading="lazy" class="h-8 w-8 shrink-0 rounded-full bg-gray-100 object-cover dark:bg-gray-700">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-medium text-gray-900 dark:text-gray-100" x-text="p.nom"></span>
                                    <span x-show="p.detail" class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="p.detail"></span>
                                </span>
                                <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-md border"
                                      x-bind:class="estChoisi(p) ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-300 dark:border-gray-600'">
                                    <svg x-show="estChoisi(p)" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                                </span>
                            </button>
                        </li>
                    </template>
                    <li x-show="! chargement && ! erreur && personnes.length === 0" class="px-3 py-6 text-center text-sm text-gray-400" data-mentions-vide>{{ __('mentions.vide') }}</li>
                    <li x-show="chargement" class="px-3 py-3 text-center text-xs text-gray-400">…</li>
                    <li x-show="plus && ! chargement" class="px-2 pt-1">
                        <button type="button" x-on:click="charger(false)" data-mentions-plus
                                class="w-full rounded-xl py-2 text-sm font-medium text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-900/30">
                            {{ __('mentions.plus') }}
                        </button>
                    </li>
                </ul>

                <div class="flex items-center justify-end gap-2 border-t border-gray-100 px-4 py-3 dark:border-gray-800">
                    <button type="button" x-on:click="fermer()" data-mentions-annuler
                            class="rounded-full px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-white">
                        {{ __('mentions.annuler') }}
                    </button>
                    <button type="button" x-on:click="valider()" x-bind:disabled="choisis.length === 0" data-mentions-valider
                            class="rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:opacity-50">
                        {{ __('mentions.valider') }}<span x-show="choisis.length > 0" x-text="' (' + choisis.length + ')'"></span>
                    </button>
                </div>
            </div>
        </div>
    </template>
</div>
