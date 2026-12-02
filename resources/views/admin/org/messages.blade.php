{{-- TASK-1924 L2 — « Historique de tous les messages » de l'Organization :
     les memes onglets que /admin/messages, bornes a cette Organization. --}}
@php
    $onglets = [
        'all' => __('navigation.org_admin_messages_tab_all'),
        'chatloop' => __('navigation.org_admin_messages_tab_chatloop'),
        'exchanges' => __('navigation.org_admin_messages_tab_exchanges'),
        'private' => __('navigation.org_admin_messages_tab_private'),
    ];
    $natures = [
        'chatloop' => __('navigation.org_admin_messages_tab_chatloop'),
        'exchange' => __('navigation.org_admin_messages_kind_exchange'),
        'private' => __('navigation.org_admin_messages_kind_private'),
    ];
@endphp
<x-org-admin-layout :title="__('navigation.org_admin_messages_history')" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('navigation.org_admin_messages_history') }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('navigation.org_admin_manage_messages_all') }}</p>
    </div>

    <div class="mb-5 flex flex-wrap gap-1 bg-gray-100 dark:bg-gray-800 rounded-lg p-1 w-fit" data-org-admin-messages-tabs>
        @foreach($onglets as $cle => $libelle)
        <a href="{{ route('organization.admin.messages', array_filter(['organization' => $organization->slug, 'filter' => $cle, 'search' => request('search')])) }}"
           data-org-admin-messages-tab="{{ $cle }}"
           class="px-4 py-2 text-sm rounded-md transition
                  {{ $filter === $cle ? 'bg-white dark:bg-gray-700 shadow-sm font-medium text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}">
            {{ $libelle }}
        </a>
        @endforeach
    </div>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('navigation.org_admin_search_user') }}"
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">{{ __('navigation.org_admin_filter') }}</button>
        @if(request()->filled('search'))
        <a href="{{ route('organization.admin.messages', ['organization' => $organization->slug, 'filter' => $filter]) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">{{ __('navigation.org_admin_clear') }}</a>
        @endif
    </form>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_sender') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_body') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_type') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_context') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_date') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($messages as $message)
                @php
                    $nature = match ($filter) {
                        'chatloop' => 'chatloop',
                        'exchanges' => 'exchange',
                        'private' => 'private',
                        default => $message->message_type ?? 'exchange',
                    };
                @endphp
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50" data-org-admin-message-row="{{ $nature }}">
                    <td class="px-4 py-3">
                        @if($message->sender)
                        <a href="{{ route('profile.show', $message->sender->profileRouteKey()) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline text-xs">{{ $message->sender->full_name }}</a>
                        @else
                        <span class="text-xs text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-400 max-w-xs truncate">{{ Str::limit($message->body, 80) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded text-xs bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">{{ $natures[$nature] }}</span>
                        @if($nature !== 'chatloop' && $message->isSystem())
                        <span class="ml-1 text-xs text-gray-400">system</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">
                        @if($nature === 'chatloop')
                        {{ $message->loop?->name ?? '—' }}
                        @elseif($message->transaction)
                        <a href="{{ route('organization.admin.transactions', [$organization, 'search' => $message->transaction_id]) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                            #{{ substr($message->transaction_id, 0, 8) }}
                        </a>
                        @else
                        <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $message->created_at->format('d/m/Y H:i') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('navigation.org_admin_no_messages') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($messages->hasPages())
    <div class="mt-4">{{ $messages->withQueryString()->links() }}</div>
    @endif
</x-org-admin-layout>
