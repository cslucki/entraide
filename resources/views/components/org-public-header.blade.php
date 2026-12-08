{{-- TASK-1939 (demande Cyril, 08/12) — en-tete ORDINATEUR des pages publiques scopees
     (`/org/{slug}/app` et les pages legales) pour un VISITEUR : logo et nom de
     l'Organization (vers son accueil), FR/EN (si l'Organization est multilingue, meme
     drapeau que la barre mobile), clair/sombre, « Connexion ». Sur smartphone, la barre
     mobile porte deja les memes boutons. `data-guest-brand` + `> div > div` : la meme
     structure que la porte de connexion, pour que `bp-door-backgrounds.css` (texte blanc
     sur le degrade de launchpals) s'applique aussi ici. --}}
@props(['sansSombre' => false])
@php
    $_org = currentOrganization();
    $_multilingue = (bool) ($_org?->multilingual_enabled ?? false);
    $_accueil = $_org ? route('organization.home', ['organization' => $_org->slug]) : route('home');
    $_connexion = $_org ? route('organization.login', ['organization' => $_org->slug]) : route('login');
@endphp
<header x-data class="hidden md:flex items-center justify-between gap-4 px-8 pt-6 pb-2" data-org-public-header>
    <a href="{{ $_accueil }}" data-guest-brand class="flex items-center gap-3">
        <img src="{{ $brandLogoUrl ?? asset('img/bouclepro-symbol.png') }}" alt="" class="h-9 w-9" aria-hidden="true">
        <div><div class="text-lg font-bold leading-tight text-gray-900 dark:text-white">{{ $brandOrganizationName ?? config('app.name') }}</div></div>
    </a>
    <div class="flex items-center gap-2.5">
        @if($_multilingue)
            <div class="flex items-center gap-0.5 rounded-full bg-white/80 dark:bg-gray-800 px-1 py-0.5 text-[11px] font-bold uppercase tracking-wide ring-1 ring-gray-200 dark:ring-gray-700" aria-label="{{ __('navigation.language_switcher') }}" data-org-public-locale>
                @foreach(['fr' => 'FR', 'en' => 'EN'] as $locale => $label)
                    <form method="POST" action="{{ route('locale.switch', ['locale' => $locale]) }}" onsubmit="this.redirect_to.value = window.location.href">
                        @csrf
                        <input type="hidden" name="redirect_to" value="">
                        <button type="submit"
                                class="rounded-full px-2 py-1 transition {{ app()->getLocale() === $locale ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100' }}"
                                aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        @endif
        @unless($sansSombre)
        <button type="button" @click="$store.darkMode.toggle()" data-org-public-mode
                class="w-10 h-10 rounded-full bg-white/80 dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 flex items-center justify-center text-gray-700 dark:text-gray-200 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                aria-label="{{ __('navigation.toggle_display_mode') }}">
            <svg class="block w-5 h-5 dark:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
            <svg class="hidden w-5 h-5 dark:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
        </button>
        @endunless
        <a href="{{ $_connexion }}" data-org-public-login
           class="inline-flex items-center rounded-full bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"
           style="background-color: #4f46e5; color: #ffffff;">{{ __('navigation.login') }}</a>
    </div>
</header>
