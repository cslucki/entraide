<x-admin-layout :title="__('relances.progress_title')">
    @include('admin.relances._progression', [
        'urls' => [
            'batch' => route('admin.relances.batch', $send),
            'progress' => route('admin.relances.progress', $send),
            'back' => route('admin.relances'),
            'logs' => route('admin.email-logs', ['source' => 'relance']),
        ],
    ])
</x-admin-layout>
