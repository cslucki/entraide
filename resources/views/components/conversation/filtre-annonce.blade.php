@props(['annonce' => null, 'toutes'])
{{-- TASK-1935 P26 (demande Cyril, 05/12) — la Messagerie ouverte depuis la fiche d'une demande ou d'une
     proposition : seules les conversations de cette annonce. Le bandeau le dit et rend toutes les
     conversations d'un clic. --}}
@if($annonce)
<div class="mx-3 mb-3 flex items-center gap-2 rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-2 text-xs text-indigo-900 dark:border-indigo-800/60 dark:bg-indigo-950/40 dark:text-indigo-100" data-messages-annonce="{{ $annonce['id'] }}">
    <span class="min-w-0 flex-1 truncate">{{ __('messages.annonce_filtre') }} <strong class="font-semibold">{{ $annonce['titre'] }}</strong></span>
    <a href="{{ $toutes }}" class="flex-shrink-0 font-semibold text-indigo-700 underline hover:no-underline dark:text-indigo-300" data-messages-annonce-retirer>{{ __('messages.toutes_conversations') }}</a>
</div>
@endif
