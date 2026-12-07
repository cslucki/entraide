{{-- TASK-1936 etape 3 — une liste bornee a une personne doit se VOIR (meme regle que TASK-1667 sur
     /admin/requests) : sinon trois lignes se lisent comme « il n'y a que trois contenus ».

     @param \App\Models\User|null $personne
     @param string $role     ce qu'est la personne dans cette liste (« Acheteur », « Créateur »...)
     @param string $effacer  la meme liste, sans le filtre --}}
@if($personne)
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800 dark:border-indigo-800 dark:bg-indigo-900/20 dark:text-indigo-300"
         data-filtre-personne>
        <span>{{ __('admin.filtered_on_person', ['role' => $role, 'name' => $personne->full_name]) }}</span>
        <a href="{{ $effacer }}" class="font-medium underline">{{ __('admin.contents_filtered_clear') }}</a>
    </div>
@endif
