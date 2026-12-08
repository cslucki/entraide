<?php
$settings = $organization->homepage_settings ?? [];
$showInternalHomepageContent = (bool) ($showInternalHomepageContent ?? false);
$demoUrl = 'https://bouclepro.com/demo';

// TASK-1692 / MICRO-11.8 — « A propos » retrouve la cible de la baseline.
//
// Ce gabarit pointait vers `route('about')`, la page GLOBALE, publique et
// servie 200 a un anonyme. TASK-1692 l'a remplacee par
// `route('organization.about')`, devenue membre-only, puis l'a masquee aux
// anonymes : la landing a perdu une entree marketing qui n'avait aucune
// raison de disparaitre.
//
// On ne rouvre AUCUNE route — on rend au lien la cible publique qu'il avait,
// et la MEME pour tout le monde, comme avant. Un lien dont la cible change
// selon le lecteur est une complication que rien ici ne justifie : la page
// globale dit la meme chose aux deux.
//
// `artscilab-hero`, lui, visait deja `organization.about` AVANT cette branche
// (verifie sur la baseline) : il n'est pas touche ici, son lien devenu mort
// pour un anonyme releve d'un autre arbitrage.
$aboutUrl = route('about');
$heroAvatars = collect($heroAvatars ?? []);
$cardLabel = fn (string $key, string $fallback) => filled($settings[$key] ?? null) ? e($settings[$key]) : org_trans($fallback);
$avatar = fn (int $index) => $heroAvatars->get($index) ?? asset('img/bouclepro-symbol.png');
$settingText = fn (string $key, string $fallback, array $legacyPlaceholders = []) => filled($settings[$key] ?? null) && ! in_array($settings[$key], $legacyPlaceholders, true)
    ? $settings[$key]
    : org_trans($fallback);
$safeUrl = function (?string $url, string $fallback): string {
    if (! filled($url)) {
        return $fallback;
    }

    if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
        return $url;
    }

    return filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https'
        ? $url
        : $fallback;
};
$primaryCtaUrl = $showInternalHomepageContent
    ? $safeUrl($settings['primary_cta_url'] ?? null, route('organization.loops.index', $organization))
    : (auth()->check() ? route('dashboard') : route('organization.register', $organization));
$secondaryCtaUrl = $showInternalHomepageContent
    ? $safeUrl($settings['secondary_cta_url'] ?? null, route('organization.loops.index', $organization))
    : route('organization.login', $organization);

// TASK-1921 correctif D (demande de Cyril, 30/11) — une porte vers `/login`,
// la connexion GLOBALE, pour la recette : sur le jumeau local, la connexion
// par `/org/main/login` ne permet pas a Cyril d'entrer.
//
// Seulement en LOCAL, ou servi par un tunnel Cloudflare (`*.trycloudflare.com`,
// qui pointe sur le poste local). JAMAIS en production, meme avec un en-tete
// `Host` fabrique : l'environnement est verifie d'abord.
$connexionDeRecette = ! app()->isProduction()
    && (app()->environment('local') || str_ends_with(mb_strtolower(request()->getHost()), '.trycloudflare.com'));
?>
<!DOCTYPE html>
{{-- TASK-1471 : la cle de theme est posee cote SERVEUR. Un visiteur anonyme
     doit voir les couleurs de l'Organization qu'il consulte, jamais une
     preference de theme laissee dans son navigateur par une autre page. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bp-theme="{{ bp_organization_theme_key($organization) }}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $organization->name }} — {{ $organization->platform_tagline ?? __('hero.meta_title') }}</title>
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800,900|caveat:500,600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.31.0/dist/tabler-icons.min.css">
<link rel="stylesheet" href="{{ asset('css/bouclepro-hero.css') }}?v={{ filemtime(public_path('css/bouclepro-hero.css')) }}">
{{-- TASK-1471 : le MEME producteur de tokens que les layouts applicatifs. --}}
<x-theme-tokens />
{{-- TASK-1737 — le contrat d'installabilite PWA, declare une seule fois. --}}
<x-pwa-head />
<x-pwa-boot />
</head>
<body class="bp-hero-v2">
<div class="page">

  {{-- NAV --}}
  <header class="nav">
    <div class="brand"><span class="flower"></span><b>{{ $organization->name }}</b></div>
    <nav class="nav-right">
      <nav class="nav-menu" aria-label="Menu">
        {{-- TASK-1745 (demande Cyril, 03/11) — « A propos » a QUITTE la barre.

             La consigne d'abord recue disait « sur telephone uniquement », et
             la premiere version la masquait par media query. Cyril a corrige
             le lendemain : elle part des DEUX tailles d'ecran.

             Et c'est la meme raison que pour le bouton « Connexion » retire
             du bloc CTA : « A propos » y est desormais un bouton rose, bien
             visible. Le garder aussi dans la barre, a quelques centimetres,
             ne double pas les chances d'y aller — cela fait hesiter.

             La regle CSS qui le masquait sur telephone a ete retiree avec
             lui : une regle qui ne vise plus rien se transforme vite en
             fausse piste pour qui lira cette feuille. --}}
        {{-- TASK-1692, correctif post-CI — l'offre d'abonnement est une surface
           COMMERCIALE publique. Son seul discriminant est le reglage de
           l'Organization ; la garde de route protege la page. --}}
        @if($organization->subscriptions_enabled)
          <a href="{{ route('organization.subscriptions', $organization) }}">{{ __('navigation.subscriptions') }}</a>
        @endif
    {{-- TASK-1725 (demande Cyril, 29/10) — le selecteur FR/EN suit le drapeau
        « site multilingue » de l'Organization. Decoche, l'interface reste dans la
        langue d'affichage choisie, et le selecteur ne promet plus un choix que
        le site ne propose pas. --}}
    @if($organization->multilingual_enabled)
        @php
            // TASK-1745 (recette Cyril, 03/11) — sur telephone, deux pastilles
            // FR / EN mangeaient un tiers de la barre pour un choix binaire.
            //
            // Avec DEUX langues, un selecteur n'a pas lieu d'etre : il n'y a
            // qu'une destination possible. Le telephone recoit donc une
            // BASCULE — une seule pastille, qui porte la langue COURANTE et
            // mene a l'autre.
            //
            // Montrer la langue courante plutot que la cible est un choix :
            // l'etat se lit sans reflechir, et l'icone de langue dit que
            // c'est un bouton. Un simple « EN » aurait oblige a deviner s'il
            // decrit ou s'il agit.
            $autreLocale = app()->getLocale() === 'fr' ? 'en' : 'fr';
        @endphp

        {{-- Le couple FR / EN : le BUREAU, ou la place ne manque pas et ou
             voir les deux options a de la valeur. --}}
        <div class="lang" aria-label="Langue / Language">
          @foreach (['fr' => 'FR', 'en' => 'EN'] as $code => $label)
            <form method="POST" action="{{ route('locale.switch', ['locale' => $code]) }}" class="inline">
              @csrf
              <button type="submit" @if(app()->getLocale() === $code) aria-current="true" @endif>{{ $label }}</button>
            </form>
          @endforeach
        </div>

        {{-- La bascule : le TELEPHONE. Les deux sont rendues, et la feuille
             de style choisit — deviner la taille de l'ecran depuis le
             User-Agent est une erreur que T1737 a deja payee. --}}
        <form method="POST" action="{{ route('locale.switch', ['locale' => $autreLocale]) }}"
              class="lang-toggle" data-lang-toggle>
          @csrf
          <button type="submit" aria-label="{{ __('navigation.locale_switch_to_'.$autreLocale) }}">
            <i class="ti ti-language" aria-hidden="true"></i>
            <span>{{ mb_strtoupper(app()->getLocale()) }}</span>
          </button>
        </form>
    @endif
        @guest
          <a href="{{ route('organization.login', $organization) }}" class="btn-join">{{ org_trans('hero.nav_login') }}</a>
        @else
          {{-- TASK-1720 — le bouton « Tableau de bord » s'ouvre.

               MASTER : « il faut que depuis ce bouton on puisse se
               deconnecter. Sinon on est oblige d'ouvrir une page, et de passer
               par le rail gauche » — trois ecrans pour quitter sa session.

               Le menu est un PARTIEL partage par les trois gabarits de
               homepage autonomes : voir son en-tete pour le pourquoi. --}}
          @include('organization.partials.account-menu', ['organization' => $organization])
        @endguest
      </nav>
      {{-- TASK-1743 — le menu BURGER est retire ; sur telephone la barre est
           celle du bureau. C'est la solution deja retenue pour OFSH en T1725,
           reprise telle quelle plutot que reinventee.

           Il cachait l'avatar derriere deux clics alors que tout le reste de
           l'application le montre d'emblee — et le second clic ne faisait
           rien : le partiel etant inclus DEUX fois, son script sous `@once`
           etait emis a la premiere inclusion et s'executait en ligne, donc
           avant que le menu du burger existe. Son declencheur ne recevait
           aucun ecouteur.

           N'en avoir plus qu'un seul montage ne corrige pas ce defaut : il le
           rend impossible. --}}
    </nav>
  </header>
  @include('organization.partials.guest-shell-overlay', ['guestShell' => $guestShell ?? null, 'organization' => $organization, 'position' => 'top'])

    {{-- TASK-1743 — le panneau mobile est retire avec son burger.

         Rien n'est perdu, et c'est verifiable : il ne portait que « A propos »,
         le lien d'abonnement, le selecteur FR/EN et le menu de compte. Les
         quatre vivent deja dans `.nav-menu`, qui cesse simplement d'etre
         masquee sur telephone. --}}

  {{-- HERO --}}
  @php
    $heroSessions = collect($heroSessions ?? []);
  @endphp
  {{-- TASK-1611 : `hero--next` dit au CSS que la colonne droite est occupee
       par le prochain atelier. Sur mobile, cette classe SEULE autorise le
       reordonnancement slogan → evenement → CTA ; sans atelier a venir, la
       page retrouve exactement la mise en page d'avant. --}}
  <main class="hero @if($heroSessions->isNotEmpty()) hero--next @endif">

    {{-- LEFT --}}
    <section class="lead">
      <h1 data-anim>
        <span class="word1">{{ $settings['word_1'] ?? org_trans('hero.word_1') }}</span><br>
        <span class="word2">{{ $settings['word_2'] ?? org_trans('hero.word_2') }}</span><br>
        <span class="word3">{{ $settings['word_3'] ?? org_trans('hero.word_3') }}</span><span class="dot">.</span>
      </h1>
      <p data-anim>{{ $settingText('subheadline', 'hero.intro', ['Subheadline (sous-titre)']) }}</p>
      <div class="tript" data-anim>
        <span class="t1">{{ org_trans('hero.tript_1') }}</span>
        <span class="dot"></span>
        <span class="t2">{{ org_trans('hero.tript_2') }}</span>
        <span class="dot"></span>
        <span class="t3">{{ org_trans('hero.tript_3') }}</span>
      </div>
      <div class="cta-row" data-anim>
        <a href="{{ $primaryCtaUrl }}" class="cta-primary">{{ $settingText('primary_cta_label', 'hero.cta_primary', ['CTA primaire — label']) }} <i class="ti ti-arrow-right"></i></a>
        {{-- TASK-1921 correctif D — la connexion de recette, voir `$connexionDeRecette`.
             Elle ne contredit pas T1745 (un seul « Connexion » visible) : un
             visiteur de la production ne la voit jamais. --}}
        @if($connexionDeRecette)
          @guest
            <a href="{{ route('login') }}" class="cta-secondary" data-hero-local-login><i class="ti ti-login"></i>{{ __('hero.local_login') }}</a>
          @endguest
        @endif
        {{-- TASK-1745 (demande Cyril, 03/11) — plus de « Connexion » ICI.

             La barre du haut en porte deja un, visible sur bureau comme sur
             telephone depuis T1743. Deux boutons pour la meme porte, a
             quelques centimetres l'un de l'autre, ne doublent pas les
             chances d'entrer : ils font hesiter.

             Le CTA secondaire REGLABLE, lui, reste — c'est une autre chose.
             Il appartient aux Organizations qui ont configure leur page, et
             la condition `auth()->guest()` seule ne le concernait pas : elle
             ne servait qu'a fabriquer ce second bouton de connexion. --}}
        @if($showInternalHomepageContent)
          <a href="{{ $secondaryCtaUrl }}" class="cta-secondary"><i class="ti ti-circle-plus"></i>{{ $settingText('secondary_cta_label', 'hero.cta_secondary', ['CTA secondaire — label']) }}</a>
        @endif
        {{-- TASK-1692 / MICRO-11.8 — « Kit demo » sort de la garde tenant.
             `bouclepro.com/demo` est une adresse EXTERNE, sans prefixe
             d'Organization et sans la moindre donnee interne : la masquer
             n'ajoutait aucune confidentialite, elle retirait une porte
             d'entree aux visiteurs anonymes, qui sont precisement ceux a qui
             un kit de demonstration s'adresse. Meme arbitrage qu'au pied de
             page partage (MICRO-11.2D). --}}
        <a href="{{ $demoUrl }}" class="btn-join" data-hero-kit-demo>{{ __('hero.cta_demo') }} <i class="ti ti-external-link"></i></a>

        {{-- TASK-1745 (demande Cyril, 03/11) — « A propos » descend ICI.

             Meme gabarit que « Voir une demo » (`btn-join`, donc meme taille
             exactement), en ROSE pour le distinguer du blanc voisin.

             Il remplace l'entree de la barre du haut, retiree sur TELEPHONE
             seulement : sur un petit ecran, la barre portait trop de choses
             et « A propos » y passait inapercu. Sur bureau, les deux
             coexistent — la barre reste le chemin attendu. --}}
        <a href="{{ $aboutUrl }}" class="btn-join btn-join--about" data-hero-about>{{ __('navigation.about') }}</a>
      </div>
    </section>

    {{-- TASK-1608 — LES QUATRE CARTES : destination ET portee.

       DEUX defauts corriges ensemble, parce qu'ils vivent sur les memes
       quatre lignes.

       1. Le MAPPING mentait. Mesure avant correctif :

          | carte | libelle | destination |
          |---|---|---|
          | `card-create` | « J'explore une piste » | `/membres` (Annuaire) |
          | `card-meet`   | « Je cree du lien »     | `/boucles` |

          Le libelle et la destination ne racontaient pas la meme action.
          Arbitrage MASTER : explorer mene aux CONTENUS (Blog), creer du lien
          mene aux PERSONNES (Annuaire). Consequence acceptee : plus aucune
          carte ne mene aux Boucles — elles restent atteintes par le CTA
          principal, la navigation et le logigramme.

       2. La PORTEE. Les quatre `href` visaient les routes GLOBALES
          (`explorer`, `boucles.index`, `members.index`) sur une page servie
          sous `/org/{slug}`. Seule `main` utilise ce gabarit aujourd'hui, et
          `main` etant l'Organization par defaut, la fuite etait invisible :
          toute autre Organization l'adoptant aurait envoye ses visiteurs sur
          les surfaces globales. C'est la doctrine TASK-1602 / 1604 — le
          declencheur est ce que l'URL EXPRIME.

       Les identifiants fonctionnels ne bougent pas : un admin personnalise le
       LIBELLE, jamais la destination. --}}
  {{-- RIGHT : le prochain atelier s'il y en a un, l'orbite sinon.

       TASK-1611 — arbitrage assume : quand un atelier est a venir, il PREND la
       place de l'orbite au lieu de s'ajouter a elle. Consequence a connaitre :
       les quatre cartes d'orbite (Explorer / Demandes / Annuaire / Blog,
       destinations corrigees par TASK-1608) disparaissent alors de l'accueil ;
       ces surfaces restent atteintes par les CTA, la navigation, le
       logigramme et le pied de page. --}}
    @include('organization.partials.hero-next-events', ['heroSessions' => $heroSessions, 'organization' => $organization])

    @if($heroSessions->isEmpty())
    <section class="orbit" aria-hidden="true">
      <img class="rings-img" src="{{ asset('img/boucle-rings.svg') }}" alt="" width="600" height="600">

      <div class="slot slot-help" style="--d:0s;--a:0deg">
        <div class="hand">
          @if($showInternalHomepageContent)
          <a href="{{ route('organization.explorer', $organization) }}" class="ocard card-help" data-anim>
          @else
          <div class="ocard card-help" data-anim>
          @endif
            <div class="top">
              <span class="ic"><i class="ti ti-heart"></i></span>
              <h3>{!! $cardLabel('card_help_label', 'hero.card_help') !!}</h3>
            </div>
            @if($showInternalHomepageContent)
            <div class="avatars">
              <img src="{{ $avatar(0) }}" alt="">
              <img src="{{ $avatar(1) }}" alt="">
              <img src="{{ $avatar(2) }}" alt="">
              <span class="more">+12</span>
            </div>
            @endif
          @if($showInternalHomepageContent)</a>@else</div>@endif
        </div>
      </div>

      <div class="slot slot-offer" style="--d:-17s;--a:90deg">
        <div class="hand">
          @if($showInternalHomepageContent)
          <a href="{{ route('organization.explorer', $organization).'?tab=requests' }}" class="ocard card-offer" data-anim>
          @else
          <div class="ocard card-offer" data-anim>
          @endif
            <div class="top">
              <span class="ic"><i class="ti ti-hand-stop"></i></span>
              <h3>{!! $cardLabel('card_offer_label', 'hero.card_offer') !!}</h3>
            </div>
            @if($showInternalHomepageContent)
            <div class="avatars">
              <img src="{{ $avatar(3) }}" alt="">
              <img src="{{ $avatar(4) }}" alt="">
              <img src="{{ $avatar(5) }}" alt="">
              <span class="more">+8</span>
            </div>
            @endif
          @if($showInternalHomepageContent)</a>@else</div>@endif
        </div>
      </div>

      <div class="slot slot-meet" style="--d:-34s;--a:180deg">
        <div class="hand">
          @if($showInternalHomepageContent)
          <a href="{{ route('organization.members.index', $organization) }}" class="ocard card-meet" data-anim>
          @else
          <div class="ocard card-meet" data-anim>
          @endif
            <div class="top">
              <span class="ic"><i class="ti ti-link"></i></span>
              <h3>{!! $cardLabel('card_meet_label', 'hero.card_meet') !!}</h3>
            </div>
            @if($showInternalHomepageContent)
            <div class="avatars">
              <img src="{{ $avatar(6) }}" alt="">
              <img src="{{ $avatar(7) }}" alt="">
              <img src="{{ $avatar(8) }}" alt="">
              <span class="more">+9</span>
            </div>
            @endif
          @if($showInternalHomepageContent)</a>@else</div>@endif
        </div>
      </div>

      <div class="slot slot-create" style="--d:-51s;--a:270deg">
        <div class="hand">
          @if($showInternalHomepageContent)
          <a href="{{ route('organization.blog.index', $organization) }}" class="ocard card-create" data-anim>
          @else
          <div class="ocard card-create" data-anim>
          @endif
            <div class="top">
              <span class="ic"><i class="ti ti-bulb"></i></span>
              <h3>{!! $cardLabel('card_create_label', 'hero.card_create') !!}</h3>
            </div>
            @if($showInternalHomepageContent)
            <div class="avatars">
              <img src="{{ $avatar(9) }}" alt="">
              <img src="{{ $avatar(10) }}" alt="">
              <img src="{{ $avatar(11) }}" alt="">
              <span class="more">+5</span>
            </div>
            @endif
          @if($showInternalHomepageContent)</a>@else</div>@endif
        </div>
      </div>

      {{-- TASK-1725 (demande Cyril, 29/10) — sans IA, la mention disparait.

           Cette phrase est une PROMESSE sur le fonctionnement du produit. Sur une
           Organization dont l'IA est eteinte, elle decrit quelque chose qui
           n'arrive pas : la page annoncait un role que rien ne joue.

           Le bloc ENTIER part, pas seulement le texte — la fleche decorative
           pointerait sinon vers un vide.

           `availableFor()` et non `memberAgentAvailableFor()` : la phrase parle du
           role de l'IA dans les echanges, pas des agents de profil. Couper le
           reglage « profils IA » ne doit pas effacer un propos qui reste vrai.
           C'est l'autorite que `/org/{org}/admin/ai` gouverne, celle que Cyril a
           designee. --}}
      @if(app(\App\Support\Ai\AiSurfaceGate::class)->availableFor((string) $organization->id))
      <div class="ai-note" data-anim>
        <svg width="34" height="40" viewBox="0 0 34 40" fill="none">
          <path d="M7 36 C 6 18, 14 8, 30 6" stroke="#B7BAC8" stroke-width="2" stroke-linecap="round"/>
          <path d="M21 4 L31 6 L27 15" stroke="#B7BAC8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <p>{{ $settings['ai_note'] ?? org_trans('hero.ai_note') }}</p>
      </div>
      @endif
    </section>
    @endif

  {{-- TASK-1611 — le bloc « Ateliers ouverts » (TASK-1463) ne s'affiche plus
       ICI. Il disait exactement ce que le HERO dit desormais — titre,
       promesse, prochaine date, lien d'attribution borne — quelques centaines
       de pixels plus bas, et la meme selection publique alimente les deux.
       SEUL l'affichage de CE gabarit est retire : le partial, la selection,
       les routes publiques, les pages atelier et l'administration ne bougent
       pas, et les deux autres gabarits d'accueil (`artscilab-hero`,
       `organization.home`) continuent de porter le bloc. --}}
  </main>

  {{-- FOOTER --}}
  <footer class="foot">
    {{-- TASK-1349 : le credit de portage cede sa place au lien de gouvernance.
         Meme emplacement, meme rang visuel que les autres liens du pied : le
         footer ne s'allonge pas, une entree en remplace une. --}}
    <div class="foot-credit">
      {{-- TASK-1698 — le pied est servi EN ENTIER, connecte ou non.
           Plus de double version : `flowchart`, `mycelium` et `open-source`
           etaient fermes par ACCIDENT (opt-out manquant, voir `routes/web.php`).
           Les routes bornees sont publiques, donc l'URL reste coherente avec la
           page d'ou l'on vient, pour tout le monde.

           Seul « Un bug ? » exige encore d'etre membre : c'est voulu, et c'est
           le seul mur de connexion du pied. --}}
      <a href="{{ route('organization.mycelium', ['organization' => $organization->slug]) }}" data-footer-mycelium>{{ __('mycelium.footer_link') }}</a>
      <span class="foot-sep" aria-hidden="true">·</span>
      <a href="{{ route('organization.flowchart', ['organization' => $organization->slug]) }}" data-footer-flowchart>{{ __('footer.flowchart') }}</a>
    </div>
    {{-- TASK-1725 (demande Cyril, 29/10) — sur telephone, le pied se lit en
         TROIS lignes au lieu d'un paquet qui retombe n'importe ou :

             Mycelium · Logigramme
             OpenSource · Mentions legales
             Un bug ? · (github)  1.725

         Les liens sont GROUPES par paire, et c'est le groupe qui porte le
         retour a la ligne — pas un `flex-wrap` laisse libre, qui coupait la
         liste la ou la largeur tombait et produisait les lignes bancales de la
         capture. Le separateur « · » appartient donc au groupe : il ne peut
         plus se retrouver en tete de ligne.

         Sur BUREAU rien ne change : les groupes restent en ligne, le `gap` de
         `.foot-links` les separe comme il separait les liens.

         L'ordre « OpenSource · Mentions legales » est celui de la demande, et il
         inverse l'ordre precedent. --}}
    <nav class="foot-links">
      <span class="foot-pair">
        {{-- TASK-1613 — deux cibles DIFFERENTES, et c'est delibere : le libelle
             « OpenSource » mene a la page BouclePro qui donne a voir la racine du
             depot ; l'icone GitHub mene au DEPOT, via une redirection serveur qui
             n'en pose jamais l'URL dans le HTML. --}}
        <a href="{{ route('organization.open-source', ['organization' => $organization->slug]) }}" data-footer-opensource>{{ __('footer.opensource') }}</a>
        <span class="foot-sep" aria-hidden="true">·</span>
        {{-- TASK-1903 — un seul lien vers le centre institutionnel. --}}
        <a href="{{ organizationScopedUrl('mentions-legales', 'organization.mentions-legales') }}" data-footer-legal-center>{{ __('legal.center_title') }}</a>
      </span>
      <span class="foot-pair">
        {{-- TASK-1939 (demande Cyril, 08/12) — badge Google Play a la place de « Signalement » (mis en avant dans le Sommaire des pages d'information). --}}
        <x-google-play-badge :href="route('organization.app', ['organization' => $organization->slug])" size="sm" data-footer-google-play />
        <span class="foot-sep" aria-hidden="true">·</span>
        {{-- TASK-1698 — l'icone GitHub n'exige RIEN (`open-source.github` n'a ni
             `auth` ni `EnsureOrganizationMember`). Elle etait pourtant enfermee
             dans la garde interne : masquee pour un visiteur anonyme sans que
             cela protege quoi que ce soit. --}}
        <a href="{{ route('open-source.github') }}" target="_blank" rel="noopener"
           data-footer-github
           aria-label="{{ __('open_source.github_aria') }}">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .5C5.7.5.5 5.7.5 12c0 5.1 3.3 9.4 7.8 10.9.6.1.8-.2.8-.6v-2c-3.2.7-3.9-1.5-3.9-1.5-.5-1.3-1.3-1.7-1.3-1.7-1-.7.1-.7.1-.7 1.2.1 1.8 1.2 1.8 1.2 1 1.8 2.8 1.3 3.5 1 .1-.8.4-1.3.7-1.6-2.6-.3-5.3-1.3-5.3-5.8 0-1.3.5-2.3 1.2-3.2-.1-.3-.5-1.5.1-3.2 0 0 1-.3 3.3 1.2a11 11 0 0 1 6 0c2.3-1.5 3.3-1.2 3.3-1.2.6 1.7.2 2.9.1 3.2.8.9 1.2 1.9 1.2 3.2 0 4.5-2.7 5.5-5.3 5.8.4.4.8 1.1.8 2.2v3.3c0 .4.2.7.8.6 4.5-1.5 7.8-5.8 7.8-10.9C23.5 5.7 18.3.5 12 .5z"/></svg>
        </a>
        <span class="foot-version">{{ config('app.version') }}</span>
      </span>
    </nav>
  </footer>
</div>

<script>
(function () {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const els = [...document.querySelectorAll('[data-anim]')];
  const isCard = el => el.classList.contains('ocard');
  els.forEach((el, i) => {
    const frames = isCard(el)
      ? [{ opacity: 0 }, { opacity: 1 }]
      : [{ opacity: 0, transform: 'translateY(20px)' }, { opacity: 1, transform: 'translateY(0)' }];
    el.animate(frames, { duration: 640, delay: 120 + i * 95, easing: 'cubic-bezier(.22,.72,.24,1)', fill: 'backwards' });
  });
  setTimeout(() => els.forEach(el => el.getAnimations().forEach(a => {
    try { if (a.effect.getComputedTiming().iterations !== Infinity) a.finish(); } catch (e) {}
  })), 2200);
})();

  // TASK-1743 — le script du burger est supprime avec lui. Son garde
  // `if (!burger || !menu) return;` aurait rendu la page silencieuse, mais du
  // code mort qu'on lit comme vivant coute plus cher qu'il ne rapporte.

</script>
@include('organization.partials.guest-shell-overlay', ['guestShell' => $guestShell ?? null, 'organization' => $organization, 'position' => 'bottom'])
    {{-- TASK-1737 — l'invitation a installer ; `PwaInstallContext` decide de sa forme, ou de son absence. --}}
    <x-pwa-install />
</body>
</html>
