@props([
    'pinnedMessage' => null,
    'canUnpin' => false,
])

@if($pinnedMessage)
@php
    $senderName = $pinnedMessage->sender?->publicDisplayName() ?? 'BouclePro';
    // TASK-1886 — un vocal epingle se lit « 🎤 Message vocal (0:27) ». Le
    // bandeau est partage avec `LoopMessage`, qui ne porte pas de vocal.
    $body = $pinnedMessage->isDeleted()
        ? __('messages.deleted_message_placeholder')
        : (($pinnedMessage instanceof \App\Models\Message ? $pinnedMessage->voiceSummary() : null) ?? \App\Support\Markdown\TexteBrut::apercu($pinnedMessage->body, 120));
@endphp
<div class="sticky top-0 z-20 bg-amber-50/95 dark:bg-amber-900/90 backdrop-blur border border-amber-200 dark:border-amber-700/50 rounded-lg px-3 py-2 mx-3 mt-2 flex items-center justify-between gap-3 shadow-sm">
    <div class="flex items-center gap-2 min-w-0">
        <svg class="w-4 h-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 6.5V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v7l2 3H6l2-3V6.5M12 18v3" />
        </svg>
        <div class="min-w-0">
            <p class="text-xs font-semibold text-amber-700 dark:text-amber-300">{{ __('messages.pinned_message') }}</p>
            <p class="text-xs text-gray-600 dark:text-gray-400 truncate">
                &laquo;&nbsp;{{ $body }}&nbsp;&raquo;&nbsp;&mdash;&nbsp;{{ $senderName }}
            </p>
        </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <button
            wire:click="showMessageInThread('{{ $pinnedMessage->id }}')"
            class="text-xs text-indigo-600 dark:text-indigo-400 hover:underline"
        >
            {{ __('messages.view') }}
        </button>
        @if($canUnpin)
        <button
            wire:click="unpinMessage"
            class="text-xs text-gray-500 hover:text-red-600 dark:text-gray-400 dark:hover:text-red-400 transition"
        >
            {{ __('messages.unpin') }}
        </button>
        @endif
    </div>
</div>
@endif
