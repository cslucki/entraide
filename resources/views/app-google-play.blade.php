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
@endphp
<x-app-layout :title="__('google_play.title')" :show-internal-navigation="auth()->check() && showsOrganizationInternalNavigation()">
    <x-page-container>
        <div class="mx-auto max-w-4xl rounded-[2rem] border border-[var(--bp-border)] bg-[var(--bp-surface)]/90 p-6 shadow-sm backdrop-blur md:p-10"
             data-google-play-page>
            <img src="{{ asset('img/google-play/01.png') }}" alt="{{ __('google_play.feature_alt') }}" width="512" height="250"
                 class="mb-8 w-full rounded-3xl ring-1 ring-[var(--bp-border)]">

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
                    <img src="{{ asset('img/google-play/0'.$n.'.png') }}" alt="{{ __('google_play.screenshot_alt', ['num' => $n - 1]) }}"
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
