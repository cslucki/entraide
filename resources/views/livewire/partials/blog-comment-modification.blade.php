{{-- TASK-1950 C13 (correctif « 12 » de Cyril, 11/12) — modifier un commentaire d'article (ou une
     réponse), en place, comme l'entraide (`entraide-comment-ligne`) : le texte, les fichiers gardés
     avec leur « × » (retirés seulement à « Enregistrer »), les fichiers ajoutés. Aucun email renvoyé. --}}
@php $_fichiersGardes = $commentaire->files->reject(fn ($f) => in_array((string) $f->id, $fichiersARetirer, true)); @endphp
<div class="mt-1" data-comment-edit-form="{{ $commentaire->id }}"
     x-data="{ envoi: false }"
     x-on:livewire-upload-start="envoi = true" x-on:livewire-upload-finish="envoi = false"
     x-on:livewire-upload-error="envoi = false" x-on:livewire-upload-cancel="envoi = false">
    <x-markdown-wysiwyg-editor name="blog-edit-content" format="markdown" wire-model="modifierTexte" :value="$modifierTexte" :mentions="$menuMentionsModif"
        :placeholder="__('entraide.commentaires.modifier')" rows="3" :invalid="$errors->has('modifierTexte')" />
    @error('modifierTexte')
    <p class="mt-1 text-xs text-red-500" data-comment-edit-error>{{ $message }}</p>
    @enderror
    @if($commentaire->files->isNotEmpty())
    <div class="mt-2" data-comment-edit-files>
        @if($_fichiersGardes->isNotEmpty())
        <ul class="flex flex-wrap gap-2">
            @foreach($_fichiersGardes as $fichier)
            <li class="relative" wire:key="modifier-fichier-{{ $fichier->id }}" data-comment-edit-file="{{ $fichier->id }}">
                <x-entraide.piece-jointe statique :url="$fichier->estUneImage() ? $fichier->url() : null"
                    :nom="$fichier->original_name" :mime="$fichier->mime_type" />
                <button type="button" wire:click="retirerFichierExistant('{{ $fichier->id }}')" data-comment-edit-file-remove="{{ $fichier->id }}"
                        title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }} : {{ $fichier->original_name }}"
                        class="absolute -right-1.5 -top-1.5 inline-flex h-6 w-6 items-center justify-center rounded-full bg-gray-900 text-sm leading-none text-white shadow transition hover:bg-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
            </li>
            @endforeach
        </ul>
        @endif
        @if(count($fichiersARetirer) > 0)
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-comment-edit-files-removed>
            {{ trans_choice('entraide.commentaires.fichiers_a_retirer', count($fichiersARetirer), ['count' => count($fichiersARetirer)]) }}
        </p>
        @endif
    </div>
    @endif
    @include('livewire.partials.commentaire-pieces', ['propriete' => 'piecesModif', 'fichiers' => $piecesModif, 'max' => $placeModif])
    <div class="mt-2 flex items-center justify-end gap-2">
        <button type="button" wire:click="cancelEdit" data-comment-edit-cancel
                class="px-3 py-1.5 text-sm font-medium text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 rounded-full transition">
            {{ __('entraide.commentaires.annuler') }}
        </button>
        <button type="button" wire:click="saveEdit" wire:loading.attr="disabled" x-bind:disabled="envoi" data-comment-edit-save
                class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-full transition">
            {{ __('entraide.commentaires.enregistrer') }}
        </button>
    </div>
</div>
