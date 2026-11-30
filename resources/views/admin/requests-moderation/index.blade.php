{{-- TASK-1916 C4 — SuperAdmin : envois de demandes d'aide dans les Boucles en attente, toutes Organizations. --}}
<x-admin-layout :title="__('requests.relay_moderation.title')">
    <x-admin.relais-demandes-aide :relais="$relais" />
</x-admin-layout>
