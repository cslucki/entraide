@php
    $couleurs = [
        'sent' => 'bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-300',
        'failed' => 'bg-red-100 dark:bg-red-900/30 text-red-800 dark:text-red-300',
    ];
@endphp
<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium {{ $couleurs[$statut] ?? 'bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300' }}">
    {{ \Illuminate\Support\Facades\Lang::has('org_email.status.'.$statut) ? __('org_email.status.'.$statut) : $statut }}
</span>
