{{-- TASK-1924 L4 — « Envoi emails » de l'Organization : le corps de l'ecran
     SuperAdmin, avec les URL et la cible fixe de `$ecran`. --}}
<x-org-admin-layout :title="__('admin.bulk_email_title')" :organization="$organization">
    <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('admin.bulk_email_title') }}</h1>
    @include('admin.email-bulksending._confirmation')
</x-org-admin-layout>
