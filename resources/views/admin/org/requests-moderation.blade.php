{{-- TASK-1916 C4 — administrateur d'Organization : envois de demandes d'aide dans ses Boucles, en attente. --}}
<x-org-admin-layout :title="__('requests.relay_moderation.title')" :organization="$organization">
    <x-admin.relais-demandes-aide :relais="$relais" :organisation="$organization" />
</x-org-admin-layout>
