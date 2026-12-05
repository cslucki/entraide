@props(['boucle'])
{{-- TASK-1935 P11 — la pastille d'une Boucle liee a une annonce d'entraide : l'icone « Boucle »
     (les deux cercles du menu) puis son nom. Sortie de la carte « Entraide realisee » de
     l'explorateur pour servir aussi a la page d'une demande : UNE seule ecriture, les deux pages
     restent identiques.

     `$boucle` = `['nom' => ?string, 'prive' => bool]` (`EntraidesRealisees::boucles()`) : le nom
     d'une Boucle privee n'est donne qu'a ses membres ; les autres lisent « Boucle privée ». --}}
<span {{ $attributes->class('inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-900/50 dark:text-indigo-200') }} data-entraide-boucle>
    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/></svg>
    {{ $boucle['prive'] ? __('explorer.completed_loop_private') : $boucle['nom'] }}
</span>
