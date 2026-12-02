{{-- TASK-1924 L3 — le detail d'un email envoye par l'Organization. --}}
@php
    $source = $emailLog->data['source'] ?? null;
@endphp
<x-org-admin-layout :title="__('org_email.logs_title')" :organization="$organization">
    <div class="mb-4">
        <a href="{{ route('organization.admin.email-logs', ['organization' => $organization->slug]) }}" class="text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">{{ __('org_email.logs_back') }}</a>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 mb-5">
        <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-4">{{ $emailLog->subject }}</h1>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.col_date') }}</dt>
                <dd class="mt-1 text-gray-900 dark:text-gray-100">{{ $emailLog->created_at->format('d/m/Y H:i:s') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.col_status') }}</dt>
                <dd class="mt-1">@include('admin.org.email-logs._statut', ['statut' => $emailLog->status])</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.col_recipient') }}</dt>
                <dd class="mt-1 text-gray-900 dark:text-gray-100">{{ $emailLog->to_email }}@if($emailLog->user) <span class="text-gray-500">({{ $emailLog->user->full_name }})</span>@endif</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('org_email.col_kind') }}</dt>
                <dd class="mt-1 text-gray-900 dark:text-gray-100">{{ $source === null ? '—' : (\Illuminate\Support\Facades\Lang::has('org_email.source.'.$source) ? __('org_email.source.'.$source) : $source) }}@if($emailLog->template) — {{ $emailLog->template->name }}@endif</dd>
            </div>
            @if($emailLog->error_message)
            <div class="sm:col-span-2">
                <dt class="text-xs text-red-600 dark:text-red-400">{{ __('org_email.logs_error') }}</dt>
                <dd class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $emailLog->error_message }}</dd>
            </div>
            @endif
        </dl>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6">
        <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100 mb-4">{{ __('org_email.logs_content') }}</h2>
        @if($contenuLisible && filled($emailLog->body_html))
        <div data-org-email-log-body>
            <x-admin.email-code-tabs :simple="\App\Support\Email\CodeDeLEmail::simple((string) $emailLog->body_html)" :full="(string) $emailLog->body_html" height="640px" />
        </div>
        @elseif($contenuLisible)
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('org_email.logs_content_missing') }}</p>
        @else
        <p class="text-sm text-gray-500 dark:text-gray-400" data-org-email-log-body-hidden>{{ __('org_email.logs_content_hidden') }}</p>
        @endif
    </div>
</x-org-admin-layout>
