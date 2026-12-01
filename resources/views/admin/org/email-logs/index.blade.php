{{-- TASK-1924 L3 — les emails envoyes aux membres de l'Organization. --}}
@php
    $libelleSource = fn (?string $s) => $s === null ? '—' : (\Illuminate\Support\Facades\Lang::has('org_email.source.'.$s) ? __('org_email.source.'.$s) : $s);
@endphp
<x-org-admin-layout :title="__('org_email.logs_title')" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('org_email.logs_title') }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('org_email.logs_intro') }}</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5" data-org-email-logs-stats>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.logs_stat_total') }}</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $stats['total'] }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.logs_stat_sent') }}</div>
            <div class="mt-1 text-2xl font-semibold text-green-600 dark:text-green-400">{{ $stats['sent'] }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.logs_stat_failed') }}</div>
            <div class="mt-1 text-2xl font-semibold text-red-600 dark:text-red-400">{{ $stats['failed'] }}</div>
        </div>
    </div>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        @if($source)
        <input type="hidden" name="source" value="{{ $source }}">
        @endif
        <input type="text" name="search" value="{{ $search }}" placeholder="{{ __('org_email.logs_search') }}"
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        <select name="status" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">{{ __('org_email.logs_status_all') }}</option>
            <option value="sent" @selected($status === 'sent')>{{ __('org_email.status.sent') }}</option>
            <option value="failed" @selected($status === 'failed')>{{ __('org_email.status.failed') }}</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">{{ __('navigation.org_admin_filter') }}</button>
        @if($search || $status || $source)
        <a href="{{ route('organization.admin.email-logs', ['organization' => $organization->slug]) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">{{ __('navigation.org_admin_clear') }}</a>
        @endif
    </form>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('org_email.col_date') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('org_email.col_recipient') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('org_email.col_subject') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('org_email.col_kind') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('org_email.col_status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($logs as $log)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50" data-org-email-log-row>
                    <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap">{{ $log->created_at->format('d/m/Y H:i') }}</td>
                    <td class="px-4 py-3 text-xs text-gray-700 dark:text-gray-300">
                        {{ $log->to_email }}
                        @if($log->user)
                        <span class="block text-gray-500">{{ $log->user->full_name }}</span>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-xs max-w-xs truncate">
                        <a href="{{ route('organization.admin.email-logs.show', ['organization' => $organization->slug, 'emailLog' => $log->id]) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $log->subject }}</a>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500">{{ $libelleSource($log->data['source'] ?? null) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">
                        @include('admin.org.email-logs._statut', ['statut' => $log->status])
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('org_email.logs_empty') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($logs->hasPages())
    <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-org-admin-layout>
