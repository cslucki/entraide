{{-- TASK-1697 — le fil de commentaires d'un article.

     Forme retenue : Twitter (reference donnee par Cyril). Donc des
     SEPARATEURS plutot que des bulles, l'avatar a gauche, le nom et l'instant
     sur une ligne, les actions en dessous en petit et gris, et UNE seule
     profondeur de reponses. Pleine largeur sur mobile, retrait modeste.

     `wire:poll.visible.15s` : Y voit le commentaire de X sans rafraichir.
     `visible` pour ne pas interroger un onglet d'arriere-plan. 15 s et non 3 s
     comme `loop-chat` : un article n'est pas une conversation. --}}
{{-- TASK-1942 C4 — éditeur TipTap (Markdown) et menu « @ » comme les
     commentaires d'entraide ; actions en boutons-icônes ; on répond aussi à une
     réponse (elle se range sous le commentaire racine). --}}
@php
    $classeIcone = 'inline-flex h-8 w-8 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:hover:bg-gray-700 dark:hover:text-gray-200';
    $classeSuppression = $classeIcone.' hover:!bg-red-50 hover:!text-red-600 dark:hover:!bg-red-900/30 dark:hover:!text-red-400';
    $classeCorps = 'mt-0.5 text-sm text-gray-700 dark:text-gray-300 break-words [&_a]:text-indigo-600 [&_a]:underline dark:[&_a]:text-indigo-400 [&_p]:mb-2 [&_p:last-child]:mb-0 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_blockquote]:border-l-2 [&_blockquote]:border-gray-300 [&_blockquote]:pl-3 [&_h2]:text-base [&_h2]:font-semibold [&_h3]:font-semibold';
    $iconeRepondre = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/></svg>';
    $iconeModifier = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>';
    $iconeSupprimer = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>';
@endphp
{{-- TASK-1942 C5 — `apercu` : l'aperçu d'une pièce jointe (`x-entraide.apercu-piece`, en bas). --}}
<div id="fil-commentaires" class="scroll-mt-24" wire:poll.visible.15s x-data="{ apercu: null }">

    <div class="flex items-baseline justify-between border-t border-gray-200 dark:border-gray-700 pt-6 mb-4">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
            {{ __('blog.comments_heading') }}
        </h2>
        <span class="text-xs text-gray-400" data-comments-total>
            {{ trans_choice('blog.comments_total', $total, ['count' => $total]) }}
        </span>
    </div>

    @auth
    {{-- La zone de saisie, TOUJOURS visible : c'est la l'essentiel du
         correctif. Elle vivait derriere le picto. --}}
    {{-- TASK-1942 C5 — `envoi` : « Commenter » attend la fin de l'envoi des fichiers
         (sinon le commentaire partirait SANS eux), comme l'entraide. --}}
    <div class="flex gap-3 mb-6" data-comment-compose
         x-data="{ envoi: false }"
         x-on:livewire-upload-start="envoi = true" x-on:livewire-upload-finish="envoi = false"
         x-on:livewire-upload-error="envoi = false" x-on:livewire-upload-cancel="envoi = false">
        <img src="{{ auth()->user()->avatar_url }}" alt="" class="hidden sm:block w-9 h-9 rounded-full flex-shrink-0">
        <div class="flex-1 min-w-0">
            <div data-comment-input>
                <x-markdown-wysiwyg-editor name="blog-comment-content" format="markdown" wire-model="content" :value="$content" :mentions="$menuMentions"
                    :placeholder="__('blog.placeholder_comment')" rows="3" :invalid="$errors->has('content')" />
            </div>
            @include('livewire.partials.commentaire-pieces', ['propriete' => 'pieces', 'fichiers' => $pieces])
            @error('content')
            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
            @enderror
            <div class="mt-2 flex justify-end">
                <button type="button" wire:click="addComment" wire:loading.attr="disabled" x-bind:disabled="envoi" data-comment-submit
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-full transition">
                    {{ __('blog.btn_add_comment') }}
                </button>
            </div>
        </div>
    </div>
    {{-- Pas d'invite de connexion ici : `blog/show.blade.php` en porte deja
         une juste sous le fil (`blog.guest_prompt` — « se connecter pour
         commenter et reagir »). Deux invites a trois lignes d'intervalle
         seraient du bruit. --}}
    @endauth

    @if($commentaires->isEmpty())
    <p class="py-8 text-center text-sm text-gray-400" data-comments-empty>{{ __('blog.comments_empty') }}</p>
    @else
    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach($commentaires as $commentaire)
        <li class="py-4 scroll-mt-24" id="commentaire-{{ $commentaire->id }}" wire:key="commentaire-{{ $commentaire->id }}" data-comment="{{ $commentaire->id }}">

            <div class="flex gap-3">
                @if($commentaire->user?->isDisplayableIn(currentOrganization()))
                {{-- TASK-1885 C3 — avatar et nom menent au profil public. --}}
                <x-user-profile-link :user="$commentaire->user" class="flex-shrink-0 rounded-full" tabindex="-1" aria-hidden="true">
                    <img src="{{ $commentaire->user->avatar_url }}" alt="" class="w-9 h-9 rounded-full flex-shrink-0">
                </x-user-profile-link>
                @endif
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <x-user-profile-link :user="$commentaire->user" class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                            {{ $commentaire->user?->publicDisplayName() ?? __('profile.deactivated_user') }}
                        </x-user-profile-link>
                        <span class="text-xs text-gray-400">· {{ $commentaire->created_at->diffForHumans() }}</span>
                        @if($commentaire->edited_at)
                        {{-- TASK-1950 C13 — comme l'entraide : la trace d'une modification. --}}
                        <span class="text-xs italic text-gray-400" data-comment-edited>· {{ __('entraide.commentaires.modifie') }}</span>
                        @endif
                    </div>
                    {{-- TASK-1942 C4 — Markdown (TipTap). `markdown()` ÉCHAPPE le HTML saisi et refuse
                         les liens dangereux : c'est la protection XSS. Un ancien commentaire en texte
                         brut s'affiche à l'identique (retours à la ligne conservés). --}}
                    @if($modifierId === (string) $commentaire->id)
                    @include('livewire.partials.blog-comment-modification', ['commentaire' => $commentaire])
                    @else
                    <div class="{{ $classeCorps }}" data-comment-body>{!! markdown((string) $commentaire->content) !!}</div>
                    {{-- TASK-1942 C5 — les fichiers joints : les tuiles de l'entraide (image et PDF dans l'aperçu). --}}
                    @if($commentaire->files->isNotEmpty())
                    <div class="mt-2 flex flex-wrap gap-2" data-comment-files data-pieces-groupe>
                        @foreach($commentaire->files as $fichier)
                            <x-entraide.piece-jointe :url="$fichier->url()" :nom="$fichier->original_name" :mime="$fichier->mime_type"
                                data-comment-file="{{ $fichier->id }}" />
                        @endforeach
                    </div>
                    @endif
                    @endif

                    <div class="mt-1 flex items-center gap-1 -ml-2">
                        @auth
                        <button type="button" wire:click="startReply('{{ $commentaire->id }}')"
                                title="{{ __('blog.btn_reply') }}" aria-label="{{ __('blog.btn_reply') }}"
                                data-comment-reply="{{ $commentaire->id }}" class="{{ $classeIcone }}">{!! $iconeRepondre !!}</button>
                        @if(auth()->id() === $commentaire->user_id && $modifierId !== (string) $commentaire->id)
                        <button type="button" wire:click="startEdit('{{ $commentaire->id }}')"
                                title="{{ __('entraide.commentaires.modifier') }}" aria-label="{{ __('entraide.commentaires.modifier') }}"
                                data-comment-edit-start="{{ $commentaire->id }}" class="{{ $classeIcone }}">{!! $iconeModifier !!}</button>
                        @endif
                        @if(auth()->id() === $commentaire->user_id || auth()->user()->is_admin)
                        <button type="button" wire:click="deleteComment('{{ $commentaire->id }}')"
                                wire:confirm="{{ __('blog.confirm_delete_comment') }}"
                                title="{{ __('blog.delete_post') }}" aria-label="{{ __('blog.delete_post') }}"
                                data-comment-delete="{{ $commentaire->id }}" class="{{ $classeSuppression }}">{!! $iconeSupprimer !!}</button>
                        @endif
                        @endauth
                    </div>

                    {{-- Le champ de reponse, EN LIGNE sous le commentaire
                         vise — et un seul a la fois, `$replyTo` ne portant
                         qu'un identifiant. --}}
                    @auth
                    @if($replyTo === (string) $commentaire->id)
                    <div class="mt-3" data-reply-compose="{{ $commentaire->id }}"
                         x-data="{ envoi: false }"
                         x-on:livewire-upload-start="envoi = true" x-on:livewire-upload-finish="envoi = false"
                         x-on:livewire-upload-error="envoi = false" x-on:livewire-upload-cancel="envoi = false">
                        <x-markdown-wysiwyg-editor name="blog-reply-content" format="markdown" wire-model="replyContent" :value="$replyContent" :mentions="$menuMentionsReponse"
                            :placeholder="__('blog.placeholder_reply')" rows="3" :invalid="$errors->has('replyContent')" />
                        @include('livewire.partials.commentaire-pieces', ['propriete' => 'piecesReponse', 'fichiers' => $piecesReponse])
                        @error('replyContent')
                        <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                        <div class="mt-2 flex items-center justify-end gap-3">
                            <button type="button" wire:click="cancelReply" class="text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                                {{ __('blog.btn_cancel_reply') }}
                            </button>
                            <button type="button" wire:click="addReply" wire:loading.attr="disabled" x-bind:disabled="envoi" data-reply-submit
                                    class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-semibold rounded-full transition">
                                {{ __('blog.btn_reply') }}
                            </button>
                        </div>
                    </div>
                    @endif
                    @endauth

                    {{-- Les reponses, TOUJOURS visibles. Un trait a gauche
                         rattache le fil sans creuser le retrait : sur mobile
                         un retrait profond ne laisse plus de place au texte. --}}
                    @if($commentaire->replies->isNotEmpty())
                    <ul class="mt-3 space-y-3 border-l-2 border-gray-100 dark:border-gray-700 pl-3 sm:pl-4">
                        @foreach($commentaire->replies as $reponse)
                        <li class="flex gap-2 scroll-mt-24" id="commentaire-{{ $reponse->id }}" wire:key="reponse-{{ $reponse->id }}" data-comment-reply-item="{{ $reponse->id }}">
                            @if($reponse->user?->isDisplayableIn(currentOrganization()))
                            <x-user-profile-link :user="$reponse->user" class="flex-shrink-0 rounded-full" tabindex="-1" aria-hidden="true">
                                <img src="{{ $reponse->user->avatar_url }}" alt="" class="w-7 h-7 rounded-full flex-shrink-0">
                            </x-user-profile-link>
                            @endif
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-baseline gap-x-2">
                                    <x-user-profile-link :user="$reponse->user" class="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        {{ $reponse->user?->publicDisplayName() ?? __('profile.deactivated_user') }}
                                    </x-user-profile-link>
                                    <span class="text-xs text-gray-400">· {{ $reponse->created_at->diffForHumans() }}</span>
                        @if($reponse->edited_at)
                        {{-- TASK-1950 C13 — comme l'entraide : la trace d'une modification. --}}
                        <span class="text-xs italic text-gray-400" data-comment-edited>· {{ __('entraide.commentaires.modifie') }}</span>
                        @endif
                                </div>
                                @if($modifierId === (string) $reponse->id)
                                @include('livewire.partials.blog-comment-modification', ['commentaire' => $reponse])
                                @else
                                <div class="{{ $classeCorps }}" data-comment-body>{!! markdown((string) $reponse->content) !!}</div>
                                {{-- TASK-1942 C5 — les fichiers joints : les tuiles de l'entraide (image et PDF dans l'aperçu). --}}
                                @if($reponse->files->isNotEmpty())
                                <div class="mt-2 flex flex-wrap gap-2" data-comment-files data-pieces-groupe>
                                    @foreach($reponse->files as $fichier)
                                        <x-entraide.piece-jointe :url="$fichier->url()" :nom="$fichier->original_name" :mime="$fichier->mime_type"
                                            data-comment-file="{{ $fichier->id }}" />
                                    @endforeach
                                </div>
                                @endif
                                @endif
                                @auth
                                <div class="mt-1 flex items-center gap-1 -ml-2">
                                    {{-- TASK-1942 C4 — répondre à une réponse : elle se range sous la racine. --}}
                                    <button type="button" wire:click="startReply('{{ $reponse->id }}')"
                                            title="{{ __('blog.btn_reply') }}" aria-label="{{ __('blog.btn_reply') }}"
                                            data-comment-reply="{{ $reponse->id }}" class="{{ $classeIcone }}">{!! $iconeRepondre !!}</button>
                                    @if(auth()->id() === $reponse->user_id && $modifierId !== (string) $reponse->id)
                                    <button type="button" wire:click="startEdit('{{ $reponse->id }}')"
                                            title="{{ __('entraide.commentaires.modifier') }}" aria-label="{{ __('entraide.commentaires.modifier') }}"
                                            data-comment-edit-start="{{ $reponse->id }}" class="{{ $classeIcone }}">{!! $iconeModifier !!}</button>
                                    @endif
                                    @if(auth()->id() === $reponse->user_id || auth()->user()->is_admin)
                                    <button type="button" wire:click="deleteComment('{{ $reponse->id }}')"
                                            wire:confirm="{{ __('blog.confirm_delete_comment') }}"
                                            title="{{ __('blog.delete_post') }}" aria-label="{{ __('blog.delete_post') }}"
                                            data-comment-delete="{{ $reponse->id }}" class="{{ $classeSuppression }}">{!! $iconeSupprimer !!}</button>
                                    @endif
                                </div>
                                @endauth
                            </div>
                        </li>
                        @endforeach
                    </ul>
                    @endif
                </div>
            </div>
        </li>
        @endforeach
    </ul>
    @endif

    <x-entraide.apercu-piece />
</div>
