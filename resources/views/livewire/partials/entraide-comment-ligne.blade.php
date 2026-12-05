{{-- TASK-1934 C4 — UNE ligne de commentaire (racine ou reponse) du fil d'entraide.
     Actions en boutons-icones « premium » : repondre (racine et reponses, la
     reponse se range sous la racine), supprimer (l'auteur ou un SuperAdmin).
     `id="commentaire-…"` reste la cible des liens de notification. --}}
@php
    $estReponse = $estReponse ?? false;
    $peutSupprimer = auth()->id() === $commentaire->user_id || auth()->user()->is_admin;
    $classeIcone = 'inline-flex h-8 w-8 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-gray-700 dark:hover:text-gray-200';
@endphp
<li class="{{ $estReponse ? 'py-3' : 'py-4' }} scroll-mt-24 rounded-xl transition-colors duration-700"
    id="commentaire-{{ $commentaire->id }}"
    wire:key="entraide-commentaire-{{ $commentaire->id }}"
    data-entraide-comment="{{ $commentaire->id }}"
    @if($estReponse) data-entraide-comment-reply @endif>

    <div class="flex gap-3">
        @if($commentaire->user?->isDisplayableIn(currentOrganization()))
        {{-- TASK-1885 C3 — avatar et nom menent au profil public. --}}
        <x-user-profile-link :user="$commentaire->user" class="flex-shrink-0 rounded-full" tabindex="-1" aria-hidden="true">
            <img src="{{ $commentaire->user->avatar_url }}" alt="" class="{{ $estReponse ? 'w-7 h-7' : 'w-9 h-9' }} rounded-full flex-shrink-0">
        </x-user-profile-link>
        @endif
        <div class="flex-1 min-w-0">
            <div class="flex flex-wrap items-baseline gap-x-2">
                <x-user-profile-link :user="$commentaire->user" class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                    {{ $commentaire->user?->publicDisplayName() ?? __('profile.deactivated_user') }}
                </x-user-profile-link>
                <time datetime="{{ $commentaire->created_at->toIso8601String() }}" class="text-xs text-gray-400">
                    {{-- TASK-1935 P8 — « 23/11/26 à 16:45 », plus « il y a 2 semaines ». --}}
                    · {{ \App\Support\Entraide\DateAffichee::courte($commentaire->created_at) }}
                </time>
                @if($commentaire->edited_at)
                <span class="text-xs italic text-gray-400" data-entraide-comment-edited>· {{ __('entraide.commentaires.modifie') }}</span>
                @endif
            </div>

            {{-- `{{ }}` : le texte d'un membre est ECHAPPE par Blade (protection XSS). --}}
            @if(($modifierId ?? null) === (string) $commentaire->id)
            {{-- TASK-1934 C4.b — modification en place (TASK-1935 P18 : a tout moment, sans renvoyer d'email). --}}
            <div class="mt-1" data-entraide-comment-edit-form="{{ $commentaire->id }}"
                 x-data="{ envoi: false }"
                 x-on:livewire-upload-start="envoi = true" x-on:livewire-upload-finish="envoi = false"
                 x-on:livewire-upload-error="envoi = false" x-on:livewire-upload-cancel="envoi = false">
                <div data-entraide-comment-edit-input>
                    <x-markdown-wysiwyg-editor name="entraide-edit-content" format="markdown" wire-model="modifierTexte" :value="$modifierTexte"
                        :placeholder="__('entraide.commentaires.modifier')" rows="3" :invalid="$errors->has('modifierTexte')" />
                </div>
                @error('modifierTexte')
                <p class="mt-1 text-xs text-red-500" data-entraide-comment-edit-error>{{ $message }}</p>
                @enderror
                {{-- TASK-1935 P15 (demande Cyril, 05/12) — les fichiers du commentaire, chacun avec son
                     « × ». Retires seulement a « Enregistrer » ; « Annuler » les rend tous. --}}
                @php $_fichiersGardes = $commentaire->files->reject(fn ($f) => in_array((string) $f->id, $fichiersARetirer ?? [], true)); @endphp
                @if($commentaire->files->isNotEmpty())
                <div class="mt-2" data-entraide-comment-edit-files>
                    @if($_fichiersGardes->isNotEmpty())
                    <ul class="flex flex-wrap gap-2">
                        @foreach($_fichiersGardes as $fichier)
                        <li class="relative" wire:key="modifier-fichier-{{ $fichier->id }}" data-entraide-comment-edit-file="{{ $fichier->id }}">
                            @if($fichier->estUneImage())
                            <img src="{{ $fichier->url() }}" alt="{{ $fichier->original_name }}" title="{{ $fichier->original_name }}"
                                 class="h-14 w-14 rounded-lg border border-gray-200 object-cover dark:border-gray-600">
                            <button type="button" wire:click="retirerFichierExistant('{{ $fichier->id }}')" data-entraide-comment-edit-file-remove="{{ $fichier->id }}"
                                    title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }} : {{ $fichier->original_name }}"
                                    class="absolute -right-1.5 -top-1.5 inline-flex h-5 w-5 items-center justify-center rounded-full bg-gray-900 text-xs leading-none text-white shadow transition hover:bg-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500">&times;</button>
                            @else
                            <span class="inline-flex h-14 max-w-[14rem] items-center gap-1.5 rounded-lg bg-gray-100 px-3 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                                <svg class="h-4 w-4 flex-shrink-0 text-gray-500 dark:text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                                <span class="truncate">{{ $fichier->original_name }}</span>
                                <button type="button" wire:click="retirerFichierExistant('{{ $fichier->id }}')" data-entraide-comment-edit-file-remove="{{ $fichier->id }}"
                                        title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }} : {{ $fichier->original_name }}"
                                        class="-mr-1 inline-flex h-5 w-5 flex-shrink-0 items-center justify-center rounded-full text-sm leading-none text-gray-400 transition hover:bg-red-50 hover:text-red-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-red-900/30">&times;</button>
                            </span>
                            @endif
                        </li>
                        @endforeach
                    </ul>
                    @endif
                    @if(count($fichiersARetirer ?? []) > 0)
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-entraide-comment-edit-files-removed>
                        {{ trans_choice('entraide.commentaires.fichiers_a_retirer', count($fichiersARetirer), ['count' => count($fichiersARetirer)]) }}
                    </p>
                    @endif
                </div>
                @endif
                {{-- TASK-1935 P19 (demande Cyril, 05/12) — en modification, on AJOUTE aussi des fichiers :
                     memes trois boutons qu'a la publication ; le plafond compte les fichiers gardes. --}}
                @include('livewire.partials.entraide-comment-pieces', ['propriete' => 'piecesModif', 'fichiers' => $piecesModif ?? [], 'max' => $placeModif ?? 0])
                <div class="mt-2 flex items-center justify-end gap-2">
                    <button type="button" wire:click="cancelEdit" data-entraide-comment-edit-cancel
                            class="px-3 py-1.5 text-sm font-medium text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 rounded-full transition">
                        {{ __('entraide.commentaires.annuler') }}
                    </button>
                    <button type="button" wire:click="saveEdit" wire:loading.attr="disabled" x-bind:disabled="envoi" data-entraide-comment-edit-save
                            class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-full transition">
                        {{ __('entraide.commentaires.enregistrer') }}
                    </button>
                </div>
            </div>
            @else
            {{-- Le commentaire est du Markdown (TipTap). Le HTML saisi est ECHAPPE et les liens
                 dangereux refuses par `markdown()` : c'est la protection XSS. --}}
            <div class="mt-0.5 text-sm text-gray-700 dark:text-gray-300 break-words [&_a]:text-indigo-600 [&_a]:underline dark:[&_a]:text-indigo-400 [&_p]:mb-2 [&_p:last-child]:mb-0 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_blockquote]:border-l-2 [&_blockquote]:border-gray-300 [&_blockquote]:pl-3 [&_h2]:text-base [&_h2]:font-semibold [&_h3]:font-semibold"
                 data-entraide-comment-body>{!! markdown((string) $commentaire->content) !!}</div>
            @endif

            {{-- TASK-1934 C4.d — les fichiers joints : image en vignette, autre fichier en pastille.
                 TASK-1935 P15 — pendant sa modification, le formulaire les montre (avec « × ») : pas deux fois. --}}
            @if($commentaire->files->isNotEmpty() && ($modifierId ?? null) !== (string) $commentaire->id)
            {{-- TASK-1935 P14 (suite) — `items-start` : a cote d'une image, la pastille d'un PDF
                 s'etirait a sa hauteur et devenait un ovale. --}}
            <div class="mt-2 flex flex-wrap items-start gap-2" data-entraide-comment-files>
                @foreach($commentaire->files as $fichier)
                    @if($fichier->estUneImage())
                    {{-- TASK-1935 (demande Cyril, 05/12) — l'image s'agrandit DANS la page (pop-up du fil),
                         plus dans un autre onglet : meme geste que les pieces jointes de la demande. --}}
                    <button type="button" data-entraide-comment-file="{{ $fichier->id }}" data-entraide-comment-image
                            x-on:click="imageUrl = @js($fichier->url()); imageAlt = @js($fichier->original_name); imageOpen = true"
                            title="{{ __('entraide.commentaires.agrandir_image') }}" aria-label="{{ __('entraide.commentaires.agrandir_image') }}"
                            class="block overflow-hidden rounded-lg border border-gray-200 transition hover:-translate-y-0.5 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:border-gray-700">
                        <img src="{{ $fichier->url() }}" alt="{{ $fichier->original_name }}" loading="lazy" class="max-h-40 object-cover">
                    </button>
                    @else
                    <a href="{{ $fichier->url() }}" target="_blank" rel="noopener" data-entraide-comment-file="{{ $fichier->id }}"
                       class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-gray-200 px-3 py-1.5 text-xs font-medium text-indigo-600 hover:bg-gray-50 dark:border-gray-700 dark:text-indigo-300 dark:hover:bg-gray-700">
                        <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                        <span class="truncate">{{ $fichier->original_name }}</span>
                    </a>
                    @endif
                @endforeach
            </div>
            @endif

            <div class="mt-1 flex items-center gap-1 -ml-2">
                @if($ouverte)
                <button type="button" wire:click="startReply('{{ $commentaire->id }}')"
                        title="{{ __('entraide.commentaires.repondre') }}" aria-label="{{ __('entraide.commentaires.repondre') }}"
                        data-entraide-comment-reply-start="{{ $commentaire->id }}"
                        class="{{ $classeIcone }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/></svg>
                </button>
                @endif
                @if(isset($modifiables[(string) $commentaire->id]) && ($modifierId ?? null) !== (string) $commentaire->id)
                <button type="button" wire:click="startEdit('{{ $commentaire->id }}')"
                        title="{{ __('entraide.commentaires.modifier') }}" aria-label="{{ __('entraide.commentaires.modifier') }}"
                        data-entraide-comment-edit-start="{{ $commentaire->id }}"
                        class="{{ $classeIcone }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>
                </button>
                @endif
                @if($peutSupprimer)
                <button type="button" wire:click="deleteComment('{{ $commentaire->id }}')"
                        wire:confirm="{{ __('entraide.commentaires.confirmer_suppression') }}"
                        title="{{ __('entraide.commentaires.supprimer') }}" aria-label="{{ __('entraide.commentaires.supprimer') }}"
                        data-entraide-comment-delete="{{ $commentaire->id }}"
                        class="{{ $classeIcone }} hover:!bg-red-50 hover:!text-red-600 dark:hover:!bg-red-900/30 dark:hover:!text-red-400">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                </button>
                @endif
            </div>
        </div>
    </div>
</li>
