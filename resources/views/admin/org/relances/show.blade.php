{{-- TASK-1925 R4 — progression d'une relance de l'Organization : meme ecran
     que /admin/relances (`admin.relances._progression`), ses adresses. --}}
<x-org-admin-layout :title="__('relances.progress_title')" :organization="$organization">
    @include('admin.relances._progression', [
        'urls' => [
            'batch' => route('organization.admin.relances.batch', ['organization' => $organization->slug, 'send' => $send->id]),
            'progress' => route('organization.admin.relances.progress', ['organization' => $organization->slug, 'send' => $send->id]),
            'back' => route('organization.admin.relances', ['organization' => $organization->slug]),
            'logs' => route('organization.admin.email-logs', ['organization' => $organization->slug, 'source' => 'relance']),
        ],
    ])
</x-org-admin-layout>
