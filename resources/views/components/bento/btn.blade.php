{{--
    TASK-1935 C5 (demande Cyril, 05/12) — le bouton du tableau de bord « Vedette ».

    Cyril : « surtout ne pas me proposer des liens simples, je veux des boutons », et
    « attention au respect du light mode ». UN composant porte donc les deux : chaque
    variante a ses couleurs en clair ET en sombre (`dark:`), jamais l'une sans l'autre.

    - `href` donne un `<a>` (navigation), sinon un `<button>` (geste) : meme apparence.
    - L'ordre des attributs est ECRIT : `href`, puis les attributs passes (`data-*`,
      `x-on:*`), puis `class`. Les tests du tableau de bord lisent cet ordre
      (`href … data-dashboard-new … class`), et un sac d'attributs fusionne ne le garantit pas.
    - `primary` garde `bg-indigo-600` comme couleur de base sous le degrade : c'est le repli
      si le degrade ne s'applique pas, et le marqueur que lit TASK-1693 bug AL.

    Variantes : primary (geste principal), ghost (secondaire), soft (ouvrir/repondre),
    ok (cloturer), ok-solid / danger-solid (confirmer), danger (supprimer).
--}}
@props(['variant' => 'ghost', 'size' => 'sm', 'href' => null, 'type' => 'button'])
@php
    $base = 'inline-flex items-center justify-center gap-1.5 font-semibold whitespace-nowrap border transition active:translate-y-px focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-gray-800';

    $sizes = [
        'sm' => 'h-8 px-3 text-xs rounded-lg',
        'md' => 'h-9 px-3.5 text-sm rounded-lg',
        'lg' => 'h-11 px-4 text-sm rounded-xl',
    ];

    $variants = [
        'primary' => 'bg-indigo-600 bg-gradient-to-b from-indigo-500 to-indigo-600 border-indigo-600 text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.25),0_6px_14px_-8px_rgba(79,70,229,0.9)] hover:from-indigo-400 hover:to-indigo-500',
        'ghost' => 'bg-white border-gray-300 text-gray-700 shadow-sm hover:bg-gray-50 dark:bg-gray-700 dark:border-gray-600 dark:text-gray-100 dark:shadow-[inset_0_1px_0_rgba(255,255,255,0.06)] dark:hover:bg-gray-600',
        'soft' => 'bg-indigo-50 border-indigo-200 text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-900/30 dark:border-indigo-700 dark:text-indigo-300 dark:hover:bg-indigo-900/50',
        'ok' => 'bg-emerald-50 border-emerald-300 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-900/20 dark:border-emerald-700 dark:text-emerald-400 dark:hover:bg-emerald-900/40',
        'ok-solid' => 'bg-emerald-600 bg-gradient-to-b from-emerald-500 to-emerald-600 border-emerald-600 text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.3)] hover:from-emerald-400 hover:to-emerald-500',
        'danger' => 'bg-red-50 border-red-200 text-red-600 hover:bg-red-100 dark:bg-red-900/20 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-900/40',
        'danger-solid' => 'bg-red-600 bg-gradient-to-b from-red-500 to-red-600 border-red-600 text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.25)] hover:from-red-400 hover:to-red-500',
    ];

    $classes = trim($base.' '.($sizes[$size] ?? $sizes['sm']).' '.($variants[$variant] ?? $variants['ghost']).' '.$attributes->get('class'));
@endphp
@if($href)
<a href="{{ $href }}" {{ $attributes->except('class') }} class="{{ $classes }}" data-bento-btn="{{ $variant }}">{{ $slot }}</a>
@else
<button type="{{ $type }}" {{ $attributes->except('class') }} class="{{ $classes }}" data-bento-btn="{{ $variant }}">{{ $slot }}</button>
@endif
