{{-- TASK-1939 (demande Cyril, 08/12) — badge OFFICIEL Google Play (images de Google,
     `public/img/google-play/badge-{fr,en}.png`, marges transparentes rognees). Fond noir dans les
     deux modes : Google ne publie pas de version claire. Hauteur en ligne (aucune classe a
     recompiler). `size` : `sm` (pied de page, tout petit) ou `lg` (page de l'application). --}}
@props(['href', 'size' => 'sm'])
@php
    $langue = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $hauteur = $size === 'lg' ? '3.25rem' : '1.4rem';
@endphp
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center transition hover:opacity-80']) }}
   style="line-height: 0; vertical-align: middle;" data-google-play-badge="{{ $size }}">
    <img src="{{ asset('img/google-play/badge-'.$langue.'.png') }}"
         alt="{{ __('google_play.badge_kicker') }} Google Play"
         style="height: {{ $hauteur }}; width: auto;" loading="lazy" decoding="async">
</a>
