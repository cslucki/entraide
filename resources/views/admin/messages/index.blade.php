<x-admin-layout title="Messages">
    <p class="text-sm text-gray-500 dark:text-gray-400 mb-5">
        {{-- TASK-1795 correctif 3 — la phrase disait « Par défaut : organisation
             principale », ce qui est devenu FAUX le jour ou le defaut est passe
             a « Toutes les organisations ». Un ecran qui decrit un comportement
             qu'il n'a plus est pire qu'un ecran muet : il fait douter de ce
             qu'on voit. --}}
        Messages de toutes les organisations et de tous les types par défaut. Utilisez les filtres pour restreindre.
    </p>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="hidden" name="filter" value="{{ $filter }}">
        {{-- TASK-1666 — sans ce report, changer d'organisation ELARGIT la liste
             en silence : on croit regarder une conversation et on regarde tout. --}}
        @if($transactionId)
        <input type="hidden" name="transaction_id" value="{{ $transactionId }}">
        @endif
        <select name="organization_id" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="all" {{ $selectedOrganizationId === 'all' ? 'selected' : '' }}>Toutes les organisations</option>
            @foreach($organizations as $org)
            <option value="{{ $org->id }}" {{ $selectedOrganizationId === $org->id ? 'selected' : '' }}>{{ $org->name }} {{ $org->is_default ? '(par défaut)' : '' }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">Filtrer</button>
        @if(request()->has('organization_id'))
        <a href="{{ route('admin.messages', ['filter' => $filter]) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">Effacer</a>
        @endif
    </form>

    {{-- TASK-1936 etape 3 — liste bornee a une personne (lien de la Fiche membre). --}}
    @include('admin.partials.filtre-personne', ['personne' => $expediteur ?? null, 'role' => __('admin.filtered_role_sender'), 'effacer' => request()->fullUrlWithoutQuery(['sender_id', 'page'])])

    {{-- TASK-1666 — une liste bornee a une seule conversation doit se VOIR :
         sinon deux messages se lisent comme « il n'y a que deux messages ». --}}
    @if($transactionId)
    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800 dark:border-indigo-800 dark:bg-indigo-900/20 dark:text-indigo-300">
        <span>{{ __('admin.messages_filtered_on_transaction', ['short' => strtoupper(substr($transactionId, 0, 8))]) }}</span>
        <a href="{{ route('admin.transactions', array_filter(['organization_id' => $selectedOrganizationId === 'all' ? null : $selectedOrganizationId, 'transaction_id' => $transactionId])) }}"
           class="font-medium underline">{{ __('admin.messages_filtered_back_to_exchange') }}</a>
        <a href="{{ route('admin.messages', ['filter' => 'exchanges', 'organization_id' => $selectedOrganizationId]) }}"
           class="font-medium underline">{{ __('admin.messages_filtered_clear') }}</a>
    </div>
    @endif

    <div class="mb-5 flex gap-1 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit">
        <a href="{{ route('admin.messages', ['filter' => 'chatloop', 'organization_id' => $selectedOrganizationId]) }}"
           class="px-4 py-2 text-sm rounded-md transition
                  {{ $filter === 'chatloop' ? 'bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}">
            ChatLoop
        </a>
        <a href="{{ route('admin.messages', ['filter' => 'exchanges', 'organization_id' => $selectedOrganizationId]) }}"
           class="px-4 py-2 text-sm rounded-md transition
                  {{ $filter === 'exchanges' ? 'bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}">
            Échanges
        </a>
        {{-- TASK-1795 correctif 4 — les discussions privees ont leur onglet.
             Elles vivent dans la meme table que l'entraide, adossees a une
             ligne `transactions` sans service, sans demande et a zero point :
             sous « Echanges » elles n'affichaient ni service, ni points, ni
             statut. « Echanges » est desormais leur COMPLEMENT exact. --}}
        <a href="{{ route('admin.messages', ['filter' => 'private', 'organization_id' => $selectedOrganizationId]) }}"
           class="px-4 py-2 text-sm rounded-md transition
                  {{ $filter === 'private' ? 'bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}">
            Messages privés
        </a>
        <a href="{{ route('admin.messages', ['filter' => 'all', 'organization_id' => $selectedOrganizationId]) }}"
           class="px-4 py-2 text-sm rounded-md transition
                  {{ $filter === 'all' ? 'bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}">
            Tous
        </a>
    </div>

    {{-- TASK-1668 — selection multiple et suppression groupee.

         Le mode `all` melange deux modeles (LoopMessage et Message) : un
         identifiant ne dirait pas auquel il appartient. La selection n'y est
         donc pas proposee, plutot que d'etre proposee et refusee.

         « Tout cocher » est borne a la PAGE AFFICHEE : cocher « tout le filtre »
         supprimerait des lignes que personne n'a vues.

         Pas de `confirm()` natif : non gere par Playwright, il annule la
         soumission SANS erreur ni log (T1655). La confirmation est une etape
         visible, qui nomme le nombre exact. --}}
    {{-- Le formulaire groupe est pose A COTE du tableau, jamais autour : chaque
         ligne porte deja son propre formulaire de suppression unitaire, et des
         formulaires IMBRIQUES sont invalides en HTML — le navigateur supprime
         les internes, ce qui casserait la suppression ligne a ligne.
         Les cases s'y rattachent par l'attribut `form`. --}}
    <div x-data="{ choisis: [], confirme: false }">
    <form id="bulk-messages" method="POST" action="{{ route('admin.messages.bulk-destroy') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="filter" value="{{ $filter }}">
        <input type="hidden" name="organization_id" value="{{ $selectedOrganizationId }}">
        @if($transactionId)
        <input type="hidden" name="transaction_id" value="{{ $transactionId }}">
        @endif
    </form>

        @if($filter !== 'all')
        <div class="mb-3 flex flex-wrap items-center gap-3" x-show="choisis.length > 0" x-cloak>
            <span class="text-sm text-gray-600 dark:text-gray-400"
                  x-text="'{{ __('admin.messages_bulk_selected') }}'.replace(':count', choisis.length)"></span>

            <template x-if="! confirme">
                <button type="button" @click="confirme = true"
                        class="px-3 py-1.5 bg-red-600 text-white rounded-lg text-sm hover:bg-red-700">
                    {{ __('admin.messages_bulk_delete') }}
                </button>
            </template>

            <template x-if="confirme">
                <span class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-medium text-red-600 dark:text-red-400"
                          x-text="'{{ __('admin.messages_bulk_confirm') }}'.replace(':count', choisis.length)"></span>
                    <button type="submit" form="bulk-messages" class="px-3 py-1.5 bg-red-600 text-white rounded-lg text-sm hover:bg-red-700">
                        {{ __('admin.messages_bulk_confirm_yes') }}
                    </button>
                    <button type="button" @click="confirme = false"
                            class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-700 dark:text-gray-300">
                        {{ __('admin.messages_bulk_confirm_no') }}
                    </button>
                </span>
            </template>
        </div>
        @endif

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    @if($filter !== 'all')
                    <th class="px-4 py-3 w-10">
                        {{-- Borne a la PAGE affichee, jamais a tout le filtre. --}}
                        <input type="checkbox" aria-label="{{ __('admin.messages_bulk_select_page') }}"
                               @change="choisis = $event.target.checked
                                   ? Array.from($root.querySelectorAll('input[name=\'ids[]\']')).map(c => { c.checked = true; return c.value; })
                                   : (Array.from($root.querySelectorAll('input[name=\'ids[]\']')).forEach(c => c.checked = false), [])"
                               class="rounded border-gray-300 dark:border-gray-600">
                    </th>
                    @endif
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Date</th>
                    @if($filter === 'all')
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Type</th>
                    @endif
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Expéditeur</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Destinataire</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide hidden sm:table-cell">Contexte</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Contenu</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($messages as $message)
                @php
                    $isLoop = $filter === 'chatloop' || (($message->message_type ?? null) === 'chatloop');

                    /* TASK-1795 correctif 4 — la nature vient de la TRANSACTION,
                       jamais d'une regle reecrite ici : `isDirectConversation()`
                       est le meme predicat que celui des onglets. Dans l'onglet
                       « Tous », `message_type` l'a deja tranchee cote serveur. */
                    $isPrive = ! $isLoop && (
                        $filter === 'private'
                        || ($message->message_type ?? null) === 'private'
                        || (isset($message->transaction) && $message->transaction->isDirectConversation())
                    );

                    /* Le DESTINATAIRE d'un message d'echange ou de discussion :
                       l'autre partie de la conversation. Un message de ChatLoop
                       s'adresse a la Boucle entiere — la colonne « Contexte » la
                       nomme deja, celle-ci reste donc vide plutot que d'inventer
                       un destinataire unique. */
                    $destinataire = null;
                    if (! $isLoop && isset($message->transaction)) {
                        $destinataire = $message->sender_id === $message->transaction->buyer_id
                            ? $message->transaction->seller
                            : $message->transaction->buyer;
                    }
                @endphp
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-750">
                    @if($filter !== 'all')
                    <td class="px-4 py-3">
                        <input type="checkbox" name="ids[]" form="bulk-messages" value="{{ $message->id }}" x-model="choisis"
                               class="rounded border-gray-300 dark:border-gray-600">
                    </td>
                    @endif
                    {{-- TASK-1693 bug R — la DATE mene au message dans son fil.
                         Le lien n'est pose que lorsqu'il ABOUTIT : le detail
                         rend 404 hors de l'Organisation de l'administrateur
                         (garantie ecrite, AdminMessagesTest), et avec le
                         selecteur sur « Toutes les organisations » la liste
                         peut contenir de telles lignes. Offrir un lien que le
                         serveur refuse serait le defaut du bug K. --}}
                    <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">
                        @if($message->organization_id && $message->organization_id === $adminOrganizationId)
                        <a href="{{ $isLoop ? route('admin.loop-messages.show', $message) : route('admin.messages.show', $message) }}"
                           data-message-show-link="{{ $message->id }}"
                           title="{{ __('admin.message_show_title') }}"
                           class="text-indigo-600 hover:underline">{{ $message->created_at->format('d/m/Y H:i') }}</a>
                        @else
                        <span data-message-show-unavailable="{{ $message->id }}"
                              title="{{ __('admin.message_show_other_org') }}">{{ $message->created_at->format('d/m/Y H:i') }}</span>
                        @endif
                    </td>
                    @if($filter === 'all')
                    <td class="px-4 py-3">
                        @if($isLoop)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-200">ChatLoop</span>
                        @elseif($isPrive)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-200">Message privé</span>
                        @else
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200">Échange</span>
                        @endif
                    </td>
                    @endif
                    <td class="px-4 py-3">
                        @if($message->sender)
                        <p class="font-medium text-gray-900 dark:text-gray-100 text-xs">{{ $message->sender->full_name }}</p>
                        <p class="text-xs text-gray-500 truncate max-w-[120px]">{{ $message->sender->email }}</p>
                        @include('admin.messages.partials.se-connecter-sous', ['utilisateur' => $message->sender])
                        @else
                        <span class="text-xs text-gray-400 italic">Système</span>
                        @endif
                    </td>
                    {{-- TASK-1795 correctif 4 — Cyril : « ajouter le destinataire ».
                         Pour un ChatLoop il n'y en a pas UN : le message va a la
                         Boucle, que la colonne « Contexte » nomme deja. --}}
                    <td class="px-4 py-3">
                        @if($destinataire)
                        <p class="font-medium text-gray-900 dark:text-gray-100 text-xs">{{ $destinataire->full_name }}</p>
                        <p class="text-xs text-gray-500 truncate max-w-[120px]">{{ $destinataire->email }}</p>
                        @include('admin.messages.partials.se-connecter-sous', ['utilisateur' => $destinataire])
                        @elseif($isLoop)
                        <span class="text-xs text-gray-400" title="Un message de ChatLoop s'adresse à toute la Boucle.">La Boucle</span>
                        @else
                        <span class="text-xs text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-400 hidden sm:table-cell">
                        @if($isLoop && isset($message->loop))
                            <span class="font-medium">{{ $message->loop->name }}</span>
                        @elseif(isset($message->transaction))
                            <span>{{ $message->transaction->buyer->fullName ?? '?' }}</span>
                            <span class="text-gray-400"> ↔ </span>
                            <span>{{ $message->transaction->seller->fullName ?? '?' }}</span>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-gray-700 dark:text-gray-300 max-w-xs">
                        <p class="truncate">{{ Str::limit($message->body, 100) }}</p>
                    </td>
                    <td class="px-4 py-3">
                        {{-- TASK-1693 bug Q — l'ecran ne savait que supprimer.
                             « Modifier » est pose AVANT, parce que c'est le
                             geste reparable : pour une faute de frappe ou une
                             donnee personnelle lachee dans un fil, detruire le
                             message emportait aussi les reponses qui s'y
                             rattachaient. --}}
                        <div class="flex items-center gap-2">
                            <a href="{{ $isLoop ? route('admin.loop-messages.edit', $message) : route('admin.messages.edit', $message) }}"
                               data-message-edit-link="{{ $message->id }}"
                               class="text-xs text-indigo-600 hover:underline">{{ __('admin.message_edit_action') }}</a>
                            @if($isLoop)
                            <form method="POST" action="{{ route('admin.loop-messages.destroy', $message) }}"
                                  onsubmit="return confirm('{{ __('admin.loop_message_delete_confirm') }}')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Supprimer</button>
                            </form>
                            @else
                            <form method="POST" action="{{ route('admin.messages.destroy', $message) }}"
                                  onsubmit="return confirm('{{ __('admin.message_delete_confirm') }}')">
                                @csrf @method('DELETE')
                                <button class="text-xs text-red-600 hover:underline">Supprimer</button>
                            </form>
                            @endif
                        </div>
                        @if($message->edited_at)
                        <span class="mt-0.5 block text-[10px] text-gray-400" data-message-edited="{{ $message->id }}">
                            {{ __('messages.edited') }}
                        </span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    {{-- TASK-1795 correctif 4 — le colspan suit les colonnes reellement
                         rendues. Six sont toujours la (Date, Expediteur,
                         Destinataire, Contexte, Contenu, Actions) ; la septieme
                         est la case a cocher hors de « Tous », et la colonne Type
                         dans « Tous » — jamais les deux, jamais aucune. --}}
                    <td colspan="{{ 6 + 1 }}" class="px-4 py-12 text-center">
                        @if($filter === 'chatloop')
                        <p class="text-sm text-gray-500 dark:text-gray-400">Aucun message ChatLoop</p>
                        @elseif($filter === 'private')
                        <p class="text-sm text-gray-500 dark:text-gray-400">Aucun message privé</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Les messages de vos boucles apparaîtront ici.</p>
                        @elseif($filter === 'exchanges')
                        <p class="text-sm text-gray-500 dark:text-gray-400">Aucun échange</p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">Les messages de vos transactions apparaîtront ici.</p>
                        @else
                        <p class="text-sm text-gray-500 dark:text-gray-400">Aucun message dans votre Organisation.</p>
                        @endif
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>

    @if($messages->hasPages())
    <div class="mt-4">{{ $messages->links() }}</div>
    @endif
</x-admin-layout>
