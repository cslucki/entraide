{{-- TASK-1939 (demande Cyril, 08/12) — presentation de l'application Android BouclePro
     (Google Play), servie dans l'Organization : `/org/{slug}/app`, publique. Textes :
     lang/{fr,en}/google_play.php (fiche Google Play, au tutoiement) ; images : public/img/google-play
     (design/googleplay). Liens d'aide scopes : mot de passe oublie, signalement « Application
     Google Play ». --}}
@php
    $playStore = (string) config('android.play_store_url');
    $slug = app()->bound('current_organization') ? app('current_organization')?->slug : null;
    $motDePasse = $slug ? route('organization.password.request', ['organization' => $slug]) : route('password.request');
    $signalement = ($slug ? route('organization.bug-reports.index', ['organization' => $slug]) : route('bug-reports.index'))
        .'?'.http_build_query(['category' => \App\Models\BugReport::GOOGLE_PLAY_APP]);
    // TASK-1939 (demande Cyril, 08/12) — visuels traduits : `0N_EN.png` hors francais.
    $suffixe = app()->getLocale() === 'fr' ? '' : '_EN';
    $cartes = [
        ['c' => 'c1', 'titre' => __('ofsh.card_help_title'), 'icone' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.8 2.8 0 0 1 5.2 1.4c0 2-2.7 2.3-2.7 4.2"/><path d="M12 17.7h.01"/>'],
        ['c' => 'c2', 'titre' => __('ofsh.card_offer_title'), 'icone' => '<path d="M20.8 8.6c0 4.2-8.8 9.7-8.8 9.7S3.2 12.8 3.2 8.6a4.6 4.6 0 0 1 8.8-1.7 4.6 4.6 0 0 1 8.8 1.7z"/>'],
        ['c' => 'c3', 'titre' => __('ofsh.card_together_title'), 'icone' => '<circle cx="9" cy="8" r="2.5"/><circle cx="17.5" cy="9" r="2"/><path d="M3.5 19v-1.4A5.5 5.5 0 0 1 9 12.2a5.5 5.5 0 0 1 5.5 5.4V19H3.5z"/><path d="M16 13.4a4.3 4.3 0 0 1 4.5 4.2V19h-4"/>'],
        ['c' => 'c4', 'titre' => __('ofsh.card_share_title'), 'icone' => '<path d="M12 6.2C9.4 4.8 6.4 4.8 3 5.4v12.2c3.4-.6 6.4-.6 9 1 2.6-1.6 5.6-1.6 9-1V5.4c-3.4-.6-6.4-.6-9 .8z"/><path d="M12 6.2v12.4"/>'],
    ];
@endphp
<x-app-layout :title="__('google_play.title')" :show-internal-navigation="auth()->check() && showsOrganizationInternalNavigation()" :public-shell="true">
    <x-page-container>
        <div class="mx-auto max-w-4xl rounded-[2rem] border border-[var(--bp-border)] bg-[var(--bp-surface)]/90 p-6 shadow-sm backdrop-blur md:p-10"
             data-google-play-page>
            {{-- TASK-1939 (demande Cyril, 08/12) — sur ORDINATEUR, l'image de presentation (une
                 conversation) cede la place a l'anneau et a ses quatre cartes qui tournent, comme
                 l'accueil OFSH (couleurs) et launchpals (rotation). Sur SMARTPHONE, l'image reste. --}}
            <style>
                .gp-hero{display:none}
                @media (min-width:768px){
                    .gp-hero{display:grid;grid-template-columns:minmax(0,1fr) 460px;align-items:center;gap:1rem;margin-bottom:2rem;padding:0 .75rem 0 2.25rem;border-radius:1.5rem;overflow:hidden;
                        background:radial-gradient(circle at 72% 45%,#e6f1fa 0,#f4f8fb 45%,#fbf8f3 100%);box-shadow:inset 0 0 0 1px var(--bp-border,rgba(15,23,42,.08))}
                    .dark .gp-hero{background:radial-gradient(circle at 72% 45%,#16264a 0,#101a33 50%,#0b1226 100%)}
                    .gp-hero-img{display:none}
                }
                .gp-hero-brand{display:flex;align-items:center;gap:.75rem;font-weight:800;font-size:1.35rem;color:#0f2742}
                .gp-hero-brand img{width:3rem;height:3rem;border-radius:.85rem;box-shadow:0 8px 20px rgba(15,39,66,.14)}
                .gp-hero-title{margin-top:1.25rem;font-size:2.9rem;line-height:1.02;font-weight:800;letter-spacing:-.035em;color:#0f2742;white-space:pre-line}
                .dark .gp-hero-brand,.dark .gp-hero-title{color:#fff}
                .gp-orbit{position:relative;width:460px;height:410px;--r:136px;--dur:48s}
                .gp-ring{position:absolute;top:50%;left:50%;width:310px;height:310px;transform:translate(-50%,-50%);border-radius:50%;opacity:.72;
                    background:conic-gradient(from -35deg,rgba(49,157,232,.42),rgba(30,143,225,.55) 17%,rgba(27,169,122,.45) 43%,rgba(254,190,68,.55) 70%,rgba(250,128,79,.42) 83%,rgba(49,157,232,.42));
                    -webkit-mask:radial-gradient(farthest-side,transparent calc(100% - 46px),#000 calc(100% - 45px));mask:radial-gradient(farthest-side,transparent calc(100% - 46px),#000 calc(100% - 45px))}
                .gp-card{position:absolute;top:50%;left:50%;width:180px;display:flex;align-items:center;gap:.6rem;padding:.75rem .85rem;border-radius:1.1rem;
                    border:1px solid rgba(255,255,255,.7);box-shadow:0 16px 32px rgba(10,58,91,.16),0 3px 8px rgba(10,58,91,.06);
                    animation:gp-orbite var(--dur) linear infinite}
                .gp-orbit:hover .gp-card{animation-play-state:paused}
                .gp-card .gp-symbole{flex:none;width:2.1rem;height:2.1rem;display:grid;place-items:center;border-radius:50%;background:rgba(255,255,255,.24);border:1px solid rgba(255,255,255,.3)}
                .gp-card svg{width:1.15rem;height:1.15rem}
                .gp-card span:last-child{font-size:.92rem;line-height:1.15;font-weight:800;letter-spacing:-.02em}
                .gp-card.c1{color:#fff;background:linear-gradient(135deg,#116FBF,#0A62A7);animation-delay:calc(var(--dur)*-0)}
                .gp-card.c2{color:#fff;background:linear-gradient(130deg,#147E5D,#0B6F55);animation-delay:calc(var(--dur)*-.25)}
                .gp-card.c3{color:#192E43;background:linear-gradient(130deg,#FF9966,#F47548);animation-delay:calc(var(--dur)*-.5)}
                .gp-card.c4{color:#152F48;background:linear-gradient(135deg,#FFCF71,#FFAB43);animation-delay:calc(var(--dur)*-.75)}
                @keyframes gp-orbite{
                    from{transform:translate(-50%,-50%) rotate(0deg) translateY(calc(-1*var(--r))) rotate(0deg)}
                    to{transform:translate(-50%,-50%) rotate(360deg) translateY(calc(-1*var(--r))) rotate(-360deg)}
                }
                @media (prefers-reduced-motion:reduce){.gp-card{animation-play-state:paused}}
            </style>
            <div class="gp-hero" data-google-play-hero>
                <div>
                    <div class="gp-hero-brand"><img src="{{ asset('img/bouclepro-symbol.png') }}" alt="">BouclePro</div>
                    <p class="gp-hero-title">{{ __('google_play.hero_title') }}</p>
                </div>
                <div class="gp-orbit" aria-hidden="true">
                    <div class="gp-ring"></div>
                    @foreach ($cartes as $carte)
                        <div class="gp-card {{ $carte['c'] }}">
                            <span class="gp-symbole"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $carte['icone'] !!}</svg></span>
                            <span>{{ $carte['titre'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            <img src="{{ asset('img/google-play/01'.$suffixe.'.png') }}" alt="{{ __('google_play.feature_alt') }}" width="512" height="250"
                 class="gp-hero-img mb-8 w-full rounded-3xl ring-1 ring-[var(--bp-border)]">

            <div class="flex flex-wrap items-start justify-between gap-6 text-[var(--bp-muted)]">
                <div class="max-w-2xl">
                    <p class="mb-2 inline-flex rounded-full bg-[color-mix(in_srgb,var(--bp-primary)_12%,transparent)] px-3 py-1 text-xs font-semibold uppercase tracking-[0.2em] text-[var(--bp-primary)]">{{ __('google_play.beta') }}</p>
                    <h1 class="text-2xl font-bold leading-tight text-[var(--bp-heading)] md:text-3xl">{{ __('google_play.title') }}</h1>
                    <p class="mt-2 text-lg font-semibold text-[var(--bp-heading)]">{{ __('google_play.tagline') }}</p>
                </div>
                <x-google-play-badge :href="$playStore" size="lg" data-google-play-install />
            </div>

            <div class="mt-6 max-w-3xl space-y-4 text-base leading-7 text-[var(--bp-muted)]">
                <p>{{ __('google_play.description') }}</p>
                <ul class="list-disc space-y-1 pl-6">
                    @foreach (__('google_play.features') as $fonction)
                        <li>{{ $fonction }}</li>
                    @endforeach
                </ul>
                <p class="text-sm">{{ __('google_play.publisher') }}</p>
            </div>

            <h2 class="mt-10 text-xl font-bold" style="color: var(--bp-heading, var(--bp-text));">{{ __('google_play.screenshots') }}</h2>
            <div class="mt-4 flex snap-x gap-4 overflow-x-auto pb-2" data-google-play-screenshots>
                @foreach (range(2, 6) as $n)
                    <img src="{{ asset('img/google-play/0'.$n.$suffixe.'.png') }}" alt="{{ __('google_play.screenshot_alt', ['num' => $n - 1]) }}"
                         width="288" height="512" loading="lazy" style="height: 24rem; width: auto; flex-shrink: 0;" class="snap-start rounded-2xl ring-1 ring-[var(--bp-border)]">
                @endforeach
            </div>

            <div class="mt-10 rounded-3xl bg-[var(--bp-panel)] p-5 text-sm text-[var(--bp-muted)] ring-1 ring-[var(--bp-border)]">
                <h2 class="mb-2 text-lg font-semibold text-[var(--bp-heading)]">{{ __('google_play.help_title') }}</h2>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ $motDePasse }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400" data-google-play-password>{{ __('google_play.forgot_password') }}</a>
                    <a href="{{ $signalement }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400" data-google-play-report>{{ __('google_play.report') }}</a>
                </div>
            </div>
        </div>
    </x-page-container>
</x-app-layout>
