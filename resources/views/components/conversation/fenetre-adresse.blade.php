@props(['cible'])
{{-- La fenetre « Ajouter un lien / une video ». `x-teleport` : hors du
     `<form>`, donc Entree y valide l'adresse sans envoyer le message. --}}
<template x-teleport="body">
    {{-- Une classe et non `x-show`, qui affiche avec un temps de retard : le
         champ doit etre visible pour prendre le focus dans le geste
         meme (clavier des telephones). --}}
    <div x-bind:class="adresse ? 'flex' : 'hidden'" x-cloak data-adresse-fenetre
         x-on:keydown.escape.window="adresse && fermerAdresse()"
         x-on:click.self="fermerAdresse()"
         class="fixed inset-0 z-[80] items-end justify-center bg-black/40 sm:items-center sm:p-4">
        <div role="dialog" aria-modal="true"
             x-bind:aria-label="adresse?.type === 'youtube' ? @js(__('messages.address_video_title')) : @js(__('messages.address_link_title'))"
             class="w-full rounded-t-2xl bg-white p-4 shadow-2xl dark:bg-gray-900 sm:max-w-md sm:rounded-2xl"
             style="padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px))">
            <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100"
                x-text="adresse?.type === 'youtube' ? @js(__('messages.address_video_title')) : @js(__('messages.address_link_title'))"></h2>
            <input type="text" inputmode="url" autocomplete="off" autocapitalize="none" spellcheck="false"
                   data-adresse-champ="{{ $cible }}"
                   x-bind:value="adresse?.valeur ?? ''"
                   x-on:input="adresse.valeur = $event.target.value; adresse.refusee = false"
                   x-on:keydown.enter.prevent="insererAdresse()"
                   x-bind:placeholder="adresse?.type === 'youtube' ? 'https://youtu.be/…' : 'https://…'"
                   x-bind:aria-invalid="adresse?.refusee ? 'true' : 'false'"
                   class="mt-3 w-full rounded-xl border border-gray-300 bg-white px-3 py-2 text-base text-gray-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 sm:text-sm">
            <p x-show="adresse?.refusee" role="alert" data-adresse-refus class="mt-2 text-xs text-red-600 dark:text-red-400"
               x-text="adresse?.type === 'youtube' ? @js(__('messages.address_video_invalid')) : @js(__('messages.address_link_invalid'))"></p>
            <div class="mt-4 flex items-center justify-end gap-2">
                <button type="button" x-show="adresse?.type === 'link' && adresse?.modifie" x-on:click="fermerAdresse('')"
                        class="mr-auto rounded-full px-3 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30">{{ __('messages.address_link_remove') }}</button>
                <button type="button" x-on:click="fermerAdresse()"
                        class="rounded-full px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700">{{ __('mentions.annuler') }}</button>
                <button type="button" x-on:click="insererAdresse()" data-adresse-valider
                        class="rounded-full px-4 py-2 text-sm font-medium text-white transition hover:opacity-90"
                        style="background-color: var(--bp-primary)">{{ __('mentions.valider') }}</button>
            </div>
        </div>
    </div>
</template>
