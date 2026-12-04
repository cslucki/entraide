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
                    · {{ $commentaire->created_at->diffForHumans() }}
                </time>
            </div>

            {{-- `{{ }}` : le texte d'un membre est ECHAPPE par Blade (protection XSS). --}}
            <p class="mt-0.5 text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line break-words"
               data-entraide-comment-body>{{ $commentaire->content }}</p>

            <div class="mt-1 flex items-center gap-1 -ml-2">
                @if($ouverte)
                <button type="button" wire:click="startReply('{{ $commentaire->id }}')"
                        title="{{ __('entraide.commentaires.repondre') }}" aria-label="{{ __('entraide.commentaires.repondre') }}"
                        data-entraide-comment-reply-start="{{ $commentaire->id }}"
                        class="{{ $classeIcone }}">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/></svg>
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
