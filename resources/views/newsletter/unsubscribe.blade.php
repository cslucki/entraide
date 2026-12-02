{{--
    TASK-1883 — desinscription de la newsletter, sans connexion (lien signe).
    TASK-1925 R3 — sert aussi les relances ciblees (`$textes = 'relances.unsubscribe'`).

    Ecran aux couleurs de l'Organization DU MEMBRE (jetons de son theme) : c'est
    sa newsletter qu'il quitte, pas « BouclePro ». En tete, son logo (celui de
    BouclePro s'il n'en a pas). Correctif TASK-1925 (Cyril, 01/12) : l'anneau
    de 7 jours et son animation sont retires, le logo seul.
    Etats : question | desinscrit | reinscrit.
--}}
@php
    // TASK-1925 R3 — le meme ecran sert la desinscription des relances, avec ses
    // propres textes (`relances.unsubscribe`) ; la newsletter garde les siens.
    $textes ??= 'newsletter';
    $nomOrg = $organisation?->name ?? config('app.name', 'BouclePro');
    // Correctif TASK-1925 (Cyril, 01/12) — sans logo propre (BouclePro, ou une
    // organisation qui n'en a pas), le logo de BouclePro, jamais une initiale.
    $logo = $organisation?->logo_url ?: asset('brand/icon-192.png');
    $couleur = fn (string $cle, string $repli) => preg_match('/^#[0-9A-Fa-f]{3,8}$/', (string) ($tokens[$cle] ?? '')) ? $tokens[$cle] : $repli;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ __($textes.'.title') }} — {{ $nomOrg }}</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    {{-- TASK-1737 — contrat PWA obligatoire sur tout document HTML complet. --}}
    <x-pwa-head />
    <x-pwa-boot />
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            --page: {{ $couleur('page', '#F3F6FA') }};
            --panel: {{ $couleur('panel', '#FFFFFF') }};
            --primary: {{ $couleur('primary', '#4F46E5') }};
            --primary-deep: {{ $couleur('primary-deep', '#3730A3') }};
            --text: {{ $couleur('text', '#1F2937') }};
            --muted: {{ $couleur('muted', '#667085') }};
            --border: {{ $couleur('border', '#E3E7EF') }};
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body {
            min-height: 100vh; min-height: 100dvh;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            padding: 48px 16px calc(32px + env(safe-area-inset-bottom, 0px));
            background: var(--page); color: var(--text);
            font: 400 16px/1.55 Figtree, ui-sans-serif, system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .nl { width: 100%; max-width: 27rem; text-align: center; }

        .nl-centre { width: 112px; height: 112px; margin: 0 auto 28px; border-radius: 50%; background: var(--panel);
                     display: grid; place-items: center; overflow: hidden;
                     box-shadow: 0 0 0 1px var(--border), 0 18px 40px -24px var(--primary-deep); }
        .nl-centre img { width: 68%; height: 68%; object-fit: contain; }

        .nl-org { margin: 0 0 6px; font-size: 15px; font-weight: 600; color: var(--primary-deep); }
        h1 { margin: 0 0 14px; font-size: clamp(26px, 6.4vw, 32px); line-height: 1.15; font-weight: 700; letter-spacing: -0.022em; text-wrap: balance; }
        .nl-texte { margin: 0 auto 28px; max-width: 24rem; color: var(--muted); text-wrap: pretty; }
        .nl-texte strong { color: var(--text); font-weight: 600; overflow-wrap: anywhere; }

        .nl-actions { display: flex; flex-direction: column; align-items: center; gap: 14px; }
        .nl-actions form { margin: 0; width: 100%; display: flex; justify-content: center; }
        .nl-bouton { min-height: 48px; min-width: 14rem; padding: 0 28px; border: 0; border-radius: 999px; cursor: pointer;
                     background: var(--primary); color: #fff; font-family: inherit; font-size: 16px; font-weight: 600; line-height: 1; }
        .nl-bouton:hover { background: var(--primary-deep); }
        .nl-bouton--doux { background: transparent; color: var(--primary-deep); box-shadow: inset 0 0 0 1.5px var(--primary); }
        .nl-bouton--doux:hover { background: var(--panel); }
        .nl-lien { color: var(--primary-deep); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; text-decoration-thickness: 1px; }
        .nl-note { margin: 28px 0 0; font-size: 14px; color: var(--muted); }
        :is(.nl-bouton, .nl-lien):focus-visible { outline: 3px solid var(--primary); outline-offset: 3px; }

        .nl-pied { margin-top: 56px; font-size: 13px; color: var(--muted); }
    </style>
</head>
<body>
    <main class="nl" data-newsletter-unsubscribe data-etat="{{ $etat }}">

        <div class="nl-centre" aria-hidden="true">
            <img src="{{ $logo }}" alt="" data-unsubscribe-logo>
        </div>

        <p class="nl-org">{{ $nomOrg }}</p>

        @if($etat === 'question')
            <h1>{{ __($textes.'.question_title', ['org' => $nomOrg]) }}</h1>
            <p class="nl-texte">{!! __($textes.'.question_text', ['org' => e($nomOrg), 'email' => '<strong>'.e($compte->email).'</strong>']) !!}</p>
            <div class="nl-actions">
                <form method="POST" action="{{ $urlConfirmer }}">
                    @csrf
                    <button type="submit" class="nl-bouton" data-newsletter-unsubscribe-confirm>{{ __($textes.'.confirm_button') }}</button>
                </form>
                <a href="{{ $accueil }}" class="nl-lien">{{ __($textes.'.keep_link') }}</a>
            </div>
            <p class="nl-note">{{ __($textes.'.scope_note') }}</p>
        @elseif($etat === 'desinscrit')
            <h1 data-newsletter-unsubscribed>{{ __($textes.'.done_title') }}</h1>
            <p class="nl-texte">{!! __($textes.'.done', ['org' => e($nomOrg), 'email' => '<strong>'.e($compte->email).'</strong>']) !!}</p>
            <div class="nl-actions">
                <form method="POST" action="{{ $urlAnnuler }}">
                    @csrf
                    <button type="submit" class="nl-bouton nl-bouton--doux" data-newsletter-resubscribe>{{ __($textes.'.undo_button') }}</button>
                </form>
                <a href="{{ $accueil }}" class="nl-lien">{{ __($textes.'.back_link', ['org' => $nomOrg]) }}</a>
            </div>
            <p class="nl-note">{{ __($textes.'.done_hint') }}</p>
        @else
            <h1 data-newsletter-resubscribed>{{ __($textes.'.resubscribed_title') }}</h1>
            <p class="nl-texte">{!! __($textes.'.resubscribed', ['org' => e($nomOrg), 'email' => '<strong>'.e($compte->email).'</strong>']) !!}</p>
            <div class="nl-actions">
                <a href="{{ $accueil }}" class="nl-lien">{{ __($textes.'.back_link', ['org' => $nomOrg]) }}</a>
            </div>
        @endif

        <p class="nl-pied">{{ config('app.name', 'BouclePro') }}</p>
    </main>
</body>
</html>
