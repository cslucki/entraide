@php
    $ecran = [
        'index' => route('admin.email-bulksending'),
        'preview' => route('admin.email-bulksending.preview'),
        'store' => route('admin.email-bulksending.store'),
        'show' => fn ($send) => route('admin.email-bulksending.show', $send),
        'batch' => fn ($send) => route('admin.email-bulksending.batch', $send),
        'logs' => route('admin.email-logs', ['source' => 'bulk-email']),
        'organization' => null,
    ];
@endphp
<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('admin.bulk_email_title') }}
        </h2>
    </x-slot>

    @include('admin.email-bulksending._confirmation')
</x-admin-layout>
