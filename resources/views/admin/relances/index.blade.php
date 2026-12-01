<x-admin-layout :title="__('relances.title')">
    <p class="mb-5 max-w-3xl text-sm text-gray-600 dark:text-gray-300">{{ __('relances.intro') }}</p>

    @include('admin.relances._page', [
        'urls' => [
            'preview' => route('admin.relances.preview'),
            'store' => route('admin.relances.store'),
            'show' => fn ($envoi) => route('admin.relances.show', $envoi),
        ],
    ])
</x-admin-layout>
