{{-- TASK-1786 — « Commentaires et suggestions » sous une annonce d'entraide.

     Forme alignee sur le fil de commentaires du blog (`livewire/blog-comments`),
     comme le CDC §2 le demande : des SEPARATEURS plutot que des bulles, l'avatar
     a gauche, le nom et l'instant sur une ligne, les actions en dessous en petit
     et gris.

     V1 volontairement plus simple que le blog : AUCUNE reponse imbriquee, aucune
     piece jointe, aucun editeur riche. Le CDC le dit explicitement.

     `wire:poll.visible.15s` : B voit le commentaire que A vient d'ecrire sans
     rafraichir. `visible` pour ne pas interroger un onglet d'arriere-plan, et
     15 s comme le blog — une annonce n'est pas une conversation. --}}
<div id="commentaires" class="scroll-mt-24 mt-8" wire:poll.visible.15s data-entraide-comments
     {{-- TASK-1934 C4 — apres « Publier » ou « Publier ma reponse », la page defile
          d'elle-meme jusqu'au commentaire ecrit et le met brievement en evidence ;
          plus de lien « Voir mon commentaire ». --}}
     {{-- TASK-1935 — `imageOpen` / `imageUrl` : le pop-up d'image du fil (en bas de ce bloc). --}}
     x-data="{ imageOpen: false, imageUrl: null, imageAlt: '' }"
     x-on:keydown.escape.window="imageOpen = false"
     x-on:entraide-comment-added.window="
        const id = $event.detail.id ?? $event.detail[0]?.id;
        setTimeout(() => {
            const cible = document.getElementById('commentaire-' + id);
            if (!cible) { return; }
            cible.scrollIntoView({ behavior: 'smooth', block: 'center' });
            cible.classList.add('bg-indigo-50', 'dark:bg-indigo-900/20');
            setTimeout(() => cible.classList.remove('bg-indigo-50', 'dark:bg-indigo-900/20'), 2500);
        }, 150);
     ">

    <div class="flex items-baseline justify-between border-t border-gray-200 dark:border-gray-700 pt-6 mb-2">
        <h2 class="text-sm font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
            {{ __('entraide.commentaires.titre') }}
        </h2>
        <span class="text-xs text-gray-400" data-entraide-comments-total>
            {{ trans_choice('entraide.commentaires.total', $total, ['count' => $total]) }}
        </span>
    </div>

    {{-- Le message d'accompagnement du CDC §2, adapte au type d'annonce. --}}
    <p class="mb-4 text-sm text-gray-500 dark:text-gray-400" data-entraide-comments-invite>
        {{ $estDemande ? __('entraide.commentaires.invite_demande') : __('entraide.commentaires.invite_proposition') }}
    </p>

    @if($confirmation !== '')
    {{-- Le message de confirmation du CDC §2. Une propriete, pas un flash : avec
         `wire:poll`, un flash serait consomme par le premier rafraichissement.
         TASK-1934 C4 : plus de lien « Voir mon commentaire » — la page defile
         d'elle-meme jusqu'au commentaire publie. --}}
    <p class="mb-4 rounded-xl border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/30 dark:text-green-200"
       data-entraide-comment-confirmation>
        {{ $confirmation }}
    </p>
    @endif

    {{-- TASK-1935 P5 — « Cloturer : les commentaires ont suffi » est remonte sous les pieces jointes
         de la demande (`requests/show`), a cote de « Cloturer ». --}}
    @if($ouverte)
    <div class="flex gap-3 mb-6" data-entraide-comment-compose>
        <img src="{{ auth()->user()->avatar_url }}" alt="" class="hidden sm:block w-9 h-9 rounded-full flex-shrink-0">
        <div class="flex-1 min-w-0">
            {{-- TASK-1934 C4.d (demande Cyril, 04/12) — la barre d'edition TipTap, comme sur
                 la creation d'une demande : le commentaire s'ecrit en Markdown. --}}
            <div data-entraide-comment-input>
                <x-markdown-wysiwyg-editor name="entraide-comment-content" format="markdown" wire-model="content" :value="$content"
                    :placeholder="__('entraide.commentaires.placeholder')" rows="3" :invalid="$errors->has('content')" />
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-2" data-entraide-comment-file>
                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-gray-50 focus-within:ring-2 focus-within:ring-indigo-500 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"/></svg>
                    {{ __('entraide.commentaires.joindre') }}
                    <input type="file" wire:model="piece" class="sr-only" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx" data-entraide-comment-file-input="piece">
                </label>
                @if($piece)
                <span class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200" data-entraide-comment-file-chip>
                    <span class="truncate">{{ $piece->getClientOriginalName() }}</span>
                    <button type="button" wire:click="retirerPiece('piece')" title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }}"
                            class="text-gray-400 hover:text-red-600">&times;</button>
                </span>
                @endif
                <span wire:loading wire:target="piece" class="text-xs text-gray-500">{{ __('entraide.commentaires.envoi_fichier') }}</span>
                <span class="text-xs text-gray-400">{{ __('entraide.commentaires.fichier_aide') }}</span>
            </div>
            @error('piece')
            <p class="mt-1 text-xs text-red-500" data-entraide-comment-file-error>{{ $message }}</p>
            @enderror
            @error('content')
            <p class="mt-1 text-xs text-red-500" data-entraide-comment-error>{{ $message }}</p>
            @enderror
            <div class="mt-2 flex justify-end">
                <button type="button" wire:click="addComment" wire:loading.attr="disabled" data-entraide-comment-submit
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-full transition">
                    {{ __('entraide.commentaires.publier') }}
                </button>
            </div>
        </div>
    </div>
    @else
    {{-- L'annonce ne prend plus de commentaires. Les anciens restent LISIBLES —
         decision explicite du CDC §4 — et on dit POURQUOI le formulaire a
         disparu, plutot que de le faire disparaitre en silence. --}}
    <p class="mb-6 rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400"
       data-entraide-comments-closed>
        {{ $estDemande ? __('entraide.commentaires.fermee_demande') : __('entraide.commentaires.fermee_proposition') }}
    </p>
    @endif

    @if($commentaires->isEmpty())
    <p class="py-8 text-center text-sm text-gray-400" data-entraide-comments-empty>{{ __('entraide.commentaires.vide') }}</p>
    @else
    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
        @foreach($commentaires as $commentaire)
        @include('livewire.partials.entraide-comment-ligne', ['commentaire' => $commentaire, 'estReponse' => false])

        {{-- TASK-1934 C4 — le mini-fil : les reponses, en retrait, puis le champ de reponse. --}}
        @if($commentaire->replies->isNotEmpty() || $repondreA === (string) $commentaire->id)
        <li class="pb-3 pl-6 sm:pl-12" wire:key="entraide-fil-{{ $commentaire->id }}" data-entraide-thread="{{ $commentaire->id }}">
            <ul class="divide-y divide-gray-100 border-l-2 border-gray-100 pl-4 dark:divide-gray-700 dark:border-gray-700">
                @foreach($commentaire->replies as $reponseCommentaire)
                @include('livewire.partials.entraide-comment-ligne', ['commentaire' => $reponseCommentaire, 'estReponse' => true])
                @endforeach
            </ul>

            @if($ouverte && $repondreA === (string) $commentaire->id)
            <div class="mt-3 flex gap-3" data-entraide-reply-compose="{{ $commentaire->id }}">
                <img src="{{ auth()->user()->avatar_url }}" alt="" class="hidden sm:block w-7 h-7 rounded-full flex-shrink-0">
                <div class="flex-1 min-w-0">
                    <div data-entraide-reply-input>
                        <x-markdown-wysiwyg-editor name="entraide-reply-content" format="markdown" wire-model="reponse" :value="$reponse"
                            :placeholder="__('entraide.commentaires.reponse_placeholder')" rows="3" :invalid="$errors->has('reponse')" />
                    </div>
                    <div class="mt-2 flex flex-wrap items-center gap-2" data-entraide-comment-file>
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-600 transition hover:bg-gray-50 focus-within:ring-2 focus-within:ring-indigo-500 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"/></svg>
                            {{ __('entraide.commentaires.joindre') }}
                            <input type="file" wire:model="pieceReponse" class="sr-only" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx" data-entraide-comment-file-input="pieceReponse">
                        </label>
                        @if($pieceReponse)
                        <span class="inline-flex max-w-full items-center gap-1.5 rounded-full bg-gray-100 px-3 py-1.5 text-xs text-gray-700 dark:bg-gray-700 dark:text-gray-200" data-entraide-comment-file-chip>
                            <span class="truncate">{{ $pieceReponse->getClientOriginalName() }}</span>
                            <button type="button" wire:click="retirerPiece('pieceReponse')" title="{{ __('entraide.commentaires.retirer_piece') }}" aria-label="{{ __('entraide.commentaires.retirer_piece') }}"
                                    class="text-gray-400 hover:text-red-600">&times;</button>
                        </span>
                        @endif
                        <span wire:loading wire:target="pieceReponse" class="text-xs text-gray-500">{{ __('entraide.commentaires.envoi_fichier') }}</span>
                        <span class="text-xs text-gray-400">{{ __('entraide.commentaires.fichier_aide') }}</span>
                    </div>
                    @error('pieceReponse')
                    <p class="mt-1 text-xs text-red-500" data-entraide-comment-file-error>{{ $message }}</p>
                    @enderror
                    @error('reponse')
                    <p class="mt-1 text-xs text-red-500" data-entraide-reply-error>{{ $message }}</p>
                    @enderror
                    <div class="mt-2 flex items-center justify-end gap-2">
                        <button type="button" wire:click="cancelReply" data-entraide-reply-cancel
                                class="px-3 py-1.5 text-sm font-medium text-gray-500 hover:text-gray-800 dark:hover:text-gray-200 rounded-full transition">
                            {{ __('entraide.commentaires.annuler') }}
                        </button>
                        <button type="button" wire:click="addReply" wire:loading.attr="disabled" data-entraide-reply-submit
                                class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-sm font-semibold rounded-full transition">
                            {{ __('entraide.commentaires.publier_reponse') }}
                        </button>
                    </div>
                </div>
            </div>
            @endif
        </li>
        @endif
        @endforeach
    </ul>
    @endif

    {{-- TASK-1935 (demande Cyril, 05/12) — le pop-up d'une image jointe a un commentaire : elle
         s'ouvre dans la page, au lieu d'un autre onglet. Meme fenetre que les pieces jointes de la
         demande (`requests/show`). L'etat vit sur la racine : le `wire:poll` ne le referme pas. --}}
    <div x-show="imageOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6" role="dialog" aria-modal="true"
         aria-label="{{ __('entraide.commentaires.agrandir_image') }}" data-entraide-comment-lightbox>
        <div x-show="imageOpen" x-transition.opacity class="absolute inset-0 bg-black/80 backdrop-blur-sm" x-on:click="imageOpen = false"></div>

        <div x-show="imageOpen" x-transition class="relative max-h-[88vh] w-full max-w-5xl overflow-hidden rounded-2xl bg-black shadow-2xl ring-1 ring-white/10">
            <button type="button" x-on:click="imageOpen = false" data-entraide-comment-lightbox-close
                    class="absolute right-3 top-3 z-10 inline-flex h-9 w-9 items-center justify-center rounded-full bg-black/60 text-white backdrop-blur transition hover:bg-black/80 focus:outline-none focus:ring-2 focus:ring-white"
                    aria-label="{{ __('ui.close') }}">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
            <img x-bind:src="imageUrl" x-bind:alt="imageAlt" class="max-h-[88vh] w-full object-contain">
        </div>
    </div>
</div>
