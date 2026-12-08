{{-- TASK-1939 (demande Cyril, 08/12) — badge « Disponible sur Google Play », dessine en HTML/SVG
     (pas l'image officielle, qui se telecharge chez Google). Blanc en mode clair, noir en mode
     sombre (classe `dark` de <html>) : regle CSS posee une fois, styles de taille EN LIGNE (aucune
     classe a recompiler). `size` : `sm` (pied de page, tout petit) ou `lg` (page de l'application). --}}
@props(['href', 'size' => 'sm'])
@php
    $grand = $size === 'lg';
@endphp
@once
<style>
[data-google-play-badge]{background:#ffffff;color:#111827;border-color:#111827}
.dark [data-google-play-badge]{background:#000000;color:#ffffff;border-color:#6b7280}
</style>
@endonce
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center rounded-md border transition hover:opacity-80']) }}
   style="gap: {{ $grand ? '0.6rem' : '0.3rem' }}; padding: {{ $grand ? '0.5rem 1rem' : '0.15rem 0.4rem' }};"
   aria-label="{{ __('google_play.badge_kicker') }} Google Play" data-google-play-badge="{{ $size }}">
    <svg viewBox="0 0 24 26" aria-hidden="true" style="width: {{ $grand ? '1.75rem' : '0.75rem' }}; height: {{ $grand ? '1.75rem' : '0.75rem' }}; flex-shrink: 0;">
        <path d="M1.2.6 13.4 12.8 1.2 25a1.6 1.6 0 0 1-.6-1.3V1.9c0-.5.2-1 .6-1.3Z" fill="#00d7fe"/>
        <path d="m17.5 8.7-4.1 4.1 4.1 4.1 4.7-2.7c1.3-.8 1.3-2 0-2.8l-4.7-2.7Z" fill="#ffce00"/>
        <path d="M17.5 16.9 13.4 12.8 1.2 25c.5.5 1.2.5 2 .1l14.3-8.2Z" fill="#ff3a44"/>
        <path d="M17.5 8.7 3.2.5C2.4 0 1.7.1 1.2.6l12.2 12.2 4.1-4.1Z" fill="#00f076"/>
    </svg>
    <span style="display: flex; flex-direction: column; line-height: 1;">
        <span style="font-size: {{ $grand ? '0.65rem' : '0.45rem' }}; text-transform: uppercase; letter-spacing: 0.04em;">{{ __('google_play.badge_kicker') }}</span>
        <span style="font-size: {{ $grand ? '1.15rem' : '0.7rem' }}; font-weight: 600;">Google Play</span>
    </span>
</a>
