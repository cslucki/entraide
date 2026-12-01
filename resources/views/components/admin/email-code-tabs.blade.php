{{--
    TASK-1923 C10 (demande Cyril, 01/12) — un email vu de trois facons :
    « Aperçu » (le rendu), « Code simple » (le contenu, sans l'habillage) et
    « HTML complet » (le document tel qu'il part). Meme allure que les onglets
    de /admin/newsletter.

    `simple` / `full` : rendus cote serveur ; une page qui met l'apercu a jour
    pendant la saisie remplit `[data-email-frame]`, `[data-email-code-simple]`
    et `[data-email-code-full]`. `identiques` : l'email part sans habillage.
    Affichage par `x-show` (style en ligne) : la classe `block` d'un element
    l'emporterait sur l'attribut `hidden`.
--}}
@props(['simple' => '', 'full' => '', 'height' => '600px', 'title' => null, 'identiques' => false])

<div x-data="{ onglet: 'apercu' }" data-email-code-tabs {{ $attributes }}>
    <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm dark:border-gray-700" role="tablist">
        @foreach(['apercu' => __('admin.html_preview_tab_render'), 'simple' => __('admin.html_preview_tab_simple'), 'full' => __('admin.html_preview_tab_full')] as $onglet => $libelle)
            <button type="button" role="tab" x-on:click="onglet = '{{ $onglet }}'" :aria-selected="onglet === '{{ $onglet }}'"
                    :class="onglet === '{{ $onglet }}' ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300'"
                    class="rounded-md px-3 py-1" data-email-tab="{{ $onglet }}">{{ $libelle }}</button>
        @endforeach
    </div>
    @if($identiques)
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400" data-email-same-code>{{ __('admin.html_preview_same_code') }}</p>
    @endif
    <iframe x-show="onglet === 'apercu'" srcdoc="{{ $full }}" sandbox="" title="{{ $title ?? __('admin.html_preview_tab_render') }}"
            class="mt-2 w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700" style="height: {{ $height }}" data-email-frame></iframe>
    <pre x-show="onglet === 'simple'" style="height: {{ $height }}; display: none;"
         class="mt-2 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100" data-email-code-simple>{{ $simple }}</pre>
    <pre x-show="onglet === 'full'" style="height: {{ $height }}; display: none;"
         class="mt-2 overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100" data-email-code-full>{{ $full }}</pre>
</div>
