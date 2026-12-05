@props(['echange', 'personne', 'conversation' => null])
{{-- TASK-1916 C2 — un repondant (aidant d'une demande, aide d'une proposition),
     le meme sur les deux pages detail du tableau de bord : la personne, le
     montant, OU EN EST l'echange, et ses gestes (`$slot`) a cote du lien vers
     la conversation — lisible en mode sombre. --}}
<div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-gray-50 px-4 py-3 dark:bg-gray-700/50"
     data-respondent="{{ $echange->id }}" data-respondent-status="{{ $echange->status }}">
    <div class="flex items-center gap-3">
        <img src="{{ $personne?->avatar_url }}" class="h-8 w-8 rounded-full" alt="">
        <div>
            <p class="text-sm font-medium text-gray-900 dark:text-gray-100">{{ $personne?->full_name ?? __('profile.deactivated_user') }}</p>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ \App\Support\Entraide\TempsPartage::minutesEtPoints($echange->points_agreed ?? $echange->points_proposed) }} ·
                <span class="font-medium {{ match ($echange->status) {
                    'pending' => 'text-orange-600 dark:text-orange-400',
                    'accepted', 'buyer_done' => 'text-blue-600 dark:text-blue-400',
                    'completed' => 'text-green-600 dark:text-green-400',
                    default => 'text-red-600 dark:text-red-400',
                } }}">{{ __('messages.status.'.$echange->status) }}</span>
            </p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        {{ $slot }}
        {{-- TASK-1935 P3 — le lien vers la conversation n'est offert qu'a qui y participe : la page
             publique de la demande montre cette ligne a des membres qui n'y ont pas acces. --}}
        @if($conversation)
        {{-- TASK-1935 P6 (demande Cyril, 05/12) — un BOUTON « Messagerie privée », plus le lien
             « Voir la conversation ». --}}
        <x-bento.btn variant="soft" :href="$conversation" data-respondent-conversation>{{ __('dashboard.messages_link') }}</x-bento.btn>
        @endif
    </div>
</div>
