{{-- TASK-1925 R4 — les relances de l'Organization, avec SES textes : meme page
     que /admin/relances (`admin.relances._page`), sans choix d'organisation. --}}
<x-org-admin-layout :title="__('relances.title')" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('relances.title') }}</h1>
        <p class="mt-1 max-w-3xl text-sm text-gray-500 dark:text-gray-400">{{ __('relances.org_intro', ['organization' => $organization->name]) }}</p>
    </div>

    @include('admin.relances._page', [
        'organisation' => $organization,
        'urls' => [
            'preview' => route('organization.admin.relances.preview', ['organization' => $organization->slug]),
            'store' => route('organization.admin.relances.store', ['organization' => $organization->slug]),
            'show' => fn ($envoi) => route('organization.admin.relances.show', ['organization' => $organization->slug, 'send' => $envoi->id]),
        ],
    ])
</x-org-admin-layout>
