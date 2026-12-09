{{-- TASK-1942 C5 — partagé par les commentaires d'entraide ET d'article (ex-`entraide-comment-pieces`).
     TASK-1935 P14 (demande Cyril, 05/12) — joindre PLUSIEURS fichiers a un commentaire ou a une
     reponse, images ou non. Trois boutons, avec les icones de la Messagerie privee :
       « Photo »          la galerie (images seules, plusieurs d'un coup) ;
       « Prendre photo »  l'appareil photo — telephone seulement (`md:hidden`) : `capture` n'a
                          pas de sens sur un ordinateur, et n'est honore que sur un `accept`
                          d'UN seul type (TASK-1772) ;
       « Fichiers »       le systeme de fichiers (images, PDF, Word, Excel).
     Les trois ecrivent dans la MEME liste (`$propriete`) : chaque selection s'ajoute.
     Parametres : `$propriete` ('pieces' | 'piecesReponse' | 'piecesModif'), `$fichiers` (la liste),
     `$max` (facultatif, P19 : en modification, le plafond moins les fichiers gardes). --}}
@php
    $classeBouton = 'inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 focus-within:ring-2 focus-within:ring-indigo-500 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700';
    $max = $max ?? \App\Support\Comments\CommentFiles::FICHIERS_MAX;
    $plein = count($fichiers) >= $max;
@endphp
<div class="mt-2" data-entraide-comment-pieces="{{ $propriete }}">
    @if($fichiers !== [])
    <ul class="mb-2 flex flex-wrap gap-2" data-entraide-comment-file-chips>
        @foreach($fichiers as $fichier)
        <li class="relative" wire:key="{{ $propriete }}-{{ $fichier->getFilename() }}" data-entraide-comment-file-chip>
            @if(str_starts_with((string) $fichier->getMimeType(), 'image/') && $fichier->isPreviewable())
            <img src="{{ $fichier->temporaryUrl() }}" alt="{{ $fichier->getClientOriginalName() }}" title="{{ $fichier->getClientOriginalName() }}"
                 class="h-14 w-14 rounded-lg border border-gray-200 object-cover dark:border-gray-600">
            <button type="button" wire:click="retirerPiece('{{ $propriete }}', '{{ $fichier->getFilename() }}')"
                    title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }} : {{ $fichier->getClientOriginalName() }}"
                    class="absolute -right-1.5 -top-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-gray-900 text-xs leading-none text-white shadow transition hover:bg-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
            @else
            <span class="inline-flex h-14 max-w-[14rem] items-center gap-1.5 rounded-lg bg-gray-100 px-3 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                <svg class="h-4 w-4 flex-shrink-0 text-gray-500 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                <span class="truncate">{{ $fichier->getClientOriginalName() }}</span>
                <button type="button" wire:click="retirerPiece('{{ $propriete }}', '{{ $fichier->getFilename() }}')"
                        title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }} : {{ $fichier->getClientOriginalName() }}"
                        class="-mr-1 inline-flex h-5 w-5 flex-shrink-0 items-center justify-center rounded-full text-sm leading-none text-gray-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-red-900/30">&times;</button>
            </span>
            @endif
        </li>
        @endforeach
    </ul>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        {{-- TASK-1935 P21 (bug signale par Cyril, 05/12) — liste pleine : les boutons sont MASQUES,
             jamais retires de la page. C'est le champ de fichier du bouton qui emet la fin de l'envoi
             (`livewire-upload-finish`) ; retire au 5e fichier, il disparaissait AVANT de l'emettre,
             `envoi` restait vrai et « Publier » / « Enregistrer » restait grise — meme apres avoir
             retire des fichiers. D'ou l'impression d'une limite a 4. --}}
        <span class="{{ $plein ? 'hidden' : 'contents' }}" data-entraide-comment-add-group>
        <label class="{{ $classeBouton }}" data-entraide-comment-add="photo">
            <svg class="h-4 w-4 text-gray-500 dark:text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            {{ __('entraide.commentaires.photo') }}
            <input type="file" wire:model="{{ $propriete }}" class="sr-only" accept="image/*" multiple>
        </label>
        <label class="{{ $classeBouton }} md:hidden" data-entraide-comment-add="camera">
            <svg class="h-4 w-4 text-gray-500 dark:text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z"/></svg>
            {{ __('entraide.commentaires.prendre_photo') }}
            <input type="file" wire:model="{{ $propriete }}" class="sr-only" accept="image/*" capture="environment">
        </label>
        <label class="{{ $classeBouton }}" data-entraide-comment-add="fichiers">
            <svg class="h-4 w-4 text-emerald-600 dark:text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/></svg>
            {{ __('entraide.commentaires.fichiers') }}
            <input type="file" wire:model="{{ $propriete }}" class="sr-only" accept="{{ \App\Support\Comments\CommentFiles::pourAttributAccept() }}" multiple>
        </label>
        </span>
        <span wire:loading wire:target="{{ $propriete }}" class="text-xs text-gray-500 dark:text-gray-400">{{ __('entraide.commentaires.envoi_fichier') }}</span>
        <span class="text-xs text-gray-400" data-entraide-comment-file-help>
            {{ $plein ? __('entraide.commentaires.fichiers_plein', ['max' => \App\Support\Comments\CommentFiles::FICHIERS_MAX]) : __('entraide.commentaires.fichier_aide', ['max' => \App\Support\Comments\CommentFiles::FICHIERS_MAX]) }}
        </span>
    </div>
    @error($propriete)
    <p class="mt-1 text-xs text-red-500" data-entraide-comment-file-error>{{ $message }}</p>
    @enderror
    @error($propriete.'.*')
    <p class="mt-1 text-xs text-red-500" data-entraide-comment-file-error>{{ $message }}</p>
    @enderror
</div>
