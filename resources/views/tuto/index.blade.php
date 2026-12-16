{{-- TASK-1951 (demande Cyril, 16/12) — `/tuto` : installer l'application Android, pour les
     beta-testeurs. Un ecran, un geste, avec Precedent / Suivant ; sans JavaScript, tous les ecrans se
     suivent. Le numero d'ecran est dans l'adresse : on le retrouve en revenant de Google Play.
     Document autonome : les layouts applicatifs habillent la page aux couleurs d'une Organization, or
     ce tutoriel n'en a aucune. Aucune donnee personnelle ; non indexe. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Installer BouclePro sur Android</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet">
    <style>
        :root{--encre:#14264a;--texte:#44516b;--bleu:#0b4fe0;--bleu-fonce:#083cae;--violet:#7a33e6;--orange:#f57c00;--vert:#3f9b0b;--teal:#12888f}
        *,*::before,*::after{box-sizing:border-box}
        html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
        body{margin:0;font-family:Figtree,ui-sans-serif,system-ui,sans-serif;font-size:1.125rem;line-height:1.6;color:var(--texte);background:#fff}
        h1,h2,h3{margin:0;color:var(--encre);line-height:1.1;letter-spacing:-.025em;text-wrap:balance}
        p,ol,ul,figure,dl,dd{margin:0}
        strong{color:var(--encre);font-weight:700}
        img{display:block;max-width:100%;height:auto}
        a{color:var(--bleu)}
        :focus-visible{outline:3px solid var(--bleu);outline-offset:4px;border-radius:6px}
        .bouton{display:inline-flex;align-items:center;justify-content:center;min-height:3.5rem;padding:.85rem 1.6rem;border-radius:999px;background:var(--bleu);color:#fff;font-weight:700;line-height:1.25;text-align:center;text-wrap:balance;text-decoration:none;transition:background .15s}
        .bouton:hover{background:var(--bleu-fonce)}
        .marque{display:inline-flex;align-items:center;gap:.6rem;font-weight:800;font-size:1.2rem;color:var(--encre)}
        .marque img{width:2.25rem;height:2.25rem}
        /* Capture : `.ecran` garde le rapport d'origine, `.repere` entoure l'endroit a toucher. */
        .ecran{position:relative;display:block;width:100%;cursor:zoom-in}
        .ecran img{width:100%}
        .repere{position:absolute;border:4px solid #ff8a00;border-radius:999px;box-shadow:0 0 0 3px rgba(255,255,255,.95);pointer-events:none}
        .telephone{padding:9px;background:#14264a;border-radius:2.4rem;box-shadow:0 24px 48px -20px rgba(20,38,74,.45)}
        .telephone .ecran{border-radius:1.9rem;overflow:hidden}
        .zoom{margin:auto;padding:0;border:0;background:none;max-width:100vw;max-height:100dvh}
        .zoom::backdrop{background:rgba(12,22,46,.88)}
        .zoom img{max-height:calc(100dvh - 6rem);width:auto;max-width:94vw;border-radius:1rem}
        .zoom button{display:block;margin:0 auto .75rem;min-height:3rem;padding:0 1.5rem;border:0;border-radius:999px;background:#fff;color:var(--encre);font:700 1rem Figtree,sans-serif;cursor:pointer}
        /* Deux comptes */
        .comptes{display:grid;gap:1.5rem}
        .compte{display:grid;gap:.3rem;align-content:start}
        .compte h3{font-size:1.25rem;font-weight:800}
        .compte .adresse{justify-self:start;margin:.35rem 0;padding:.4rem .85rem;border-radius:.6rem;background:var(--teinte,#e4edff);color:var(--encre);font-weight:700;overflow-wrap:anywhere}
        .compte-bp{--teinte:#efe6ff}
        /* Questions : <details> natif */
        .questions details{border-top:1px solid #cfd9ec}
        .questions details:last-of-type{border-bottom:1px solid #cfd9ec}
        .questions summary{display:flex;justify-content:space-between;gap:1rem;align-items:center;min-height:3.75rem;padding:.75rem 0;color:var(--encre);font-weight:700;line-height:1.35;cursor:pointer;list-style:none}
        .questions summary::-webkit-details-marker{display:none}
        .questions summary::after{content:"+";flex:none;font-size:1.6rem;font-weight:500;color:var(--bleu)}
        .questions details[open] summary::after{content:"\2212"}
        .questions .reponse{display:grid;gap:.6rem;max-width:40rem;padding-bottom:1.25rem}
        .questions>p{margin-top:1.5rem}
        @media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{transition:none!important}}

        .guide{width:min(100% - 2.5rem,62rem);margin-inline:auto}
        .haut{padding:1.5rem 0 1rem}
        .haut h1{margin-top:1.75rem;font-size:clamp(1.9rem,6vw,2.9rem);font-weight:800}
        .avance{display:none}
        .ecran-guide{padding:2rem 0 3rem;display:grid;gap:2rem;scroll-margin-top:1rem}
        .ecran-guide .dit{display:grid;gap:1.1rem;align-content:center;max-width:32rem}
        .ecran-guide h2{font-size:clamp(1.7rem,5.5vw,2.5rem);font-weight:800}
        .ecran-guide h2:focus{outline:none}
        .ecran-guide .telephone{width:min(17.5rem,100%);margin-inline:auto}
        .astuce{padding-left:1rem;border-left:4px solid #ff8a00}
        .large{max-width:none!important}
        .commandes{display:none}
        .aide-f{background:#f1f5fd;padding:3rem 1.25rem 4rem}
        .aide-f>div{width:min(100%,62rem);margin-inline:auto}
        .aide-f h2{font-size:1.9rem;font-weight:800;margin-bottom:1.25rem}
        .pas .ecran-guide:not(.vu){display:none}
        .pas .avance{display:grid;grid-template-columns:repeat(7,1fr);gap:.35rem;margin-top:1.5rem}
        .pas .avance i{height:.5rem;border-radius:999px;background:#d5deef;transition:background .2s}
        .pas .avance i.ok{background:var(--bleu)}
        .pas .commandes{position:sticky;bottom:0;z-index:5;display:flex;justify-content:space-between;gap:.75rem;padding:.85rem 0 calc(.85rem + env(safe-area-inset-bottom));background:#fff;border-top:1px solid #dbe3f1}
        .pas .commandes button{min-height:3.25rem;padding:0 1.5rem;border:2px solid var(--encre);border-radius:999px;background:#fff;color:var(--encre);font:700 1.05rem Figtree,sans-serif;cursor:pointer}
        .pas .commandes button:last-child{background:var(--encre);color:#fff;flex:0 1 14rem}
        .pas .commandes button[hidden]{display:block;visibility:hidden}
        @media (max-width:767px){.ecran-guide .bouton{width:100%}.pas.lance .haut h1{display:none}.pas.lance .avance{margin-top:1rem}.pas.lance .ecran-guide{padding-top:1rem;gap:1.5rem}}
        @media (min-width:768px){
         .ecran-guide{grid-template-columns:minmax(0,1fr) 22rem;gap:4rem;align-items:center}
         .ecran-guide.seul{grid-template-columns:1fr}
         .pas .ecran-guide{min-height:42rem}.pas .ecran-guide.seul{min-height:30rem}
         .ecran-guide .telephone{width:19rem}
         .comptes{grid-template-columns:1fr 1fr;gap:3rem;margin:.75rem 0}
        }
    </style>
</head>
<body>
<main class="guide" data-guide>
    <header class="haut">
        <span class="marque"><img src="{{ asset('img/bouclepro-symbol.png') }}" alt="">BouclePro</span>
        <h1>Installer BouclePro sur Android</h1>
        <div class="avance" data-avance aria-hidden="true">@for ($i = 0; $i < 7; $i++)<i></i>@endfor</div>
    </header>
    <section class="ecran-guide seul"><div class="dit large">
        <p><strong>Vous faites partie des premiers utilisateurs de BouclePro !</strong> Merci de participer à cette phase de test. L’installation ne prend que quelques minutes.</p>
        <h2>Avant de commencer : deux comptes, deux usages</h2>@include('tuto.comptes')
        <p>Ces deux adresses peuvent être différentes. <strong>Ne créez pas de nouveau compte BouclePro.</strong></p></div></section>
    <section class="ecran-guide"><div class="dit"><h2>1. Rejoindre le programme de test</h2>
        <p>Pour vous inscrire comme testeur, Cyril a besoin de votre adresse Gmail. Sur votre smartphone, utilisez <strong>ce même compte Google</strong>.</p>
        <p>Ouvrez ensuite la page du programme de test et acceptez de devenir testeur.</p>
        <p><a class="bouton" href="{{ config('android.beta_optin_url') }}" data-tuto-rejoindre>Rejoindre le programme de test</a></p>
        <p class="astuce">Lorsque Google affiche « You are a tester » ou « Vous êtes testeur », votre inscription est confirmée. Revenez alors sur cette page.</p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'testeur'])</div></section>
    <section class="ecran-guide"><div class="dit"><h2>2. Télécharger l’application</h2>
        <p>Une fois votre accès confirmé, vous pouvez télécharger BouclePro depuis Google Play. Sur la page qui s’ouvre, appuyez sur <strong>Installer</strong>.</p>
        <p><a class="bouton" href="{{ config('android.play_store_url') }}" data-tuto-telecharger>Télécharger BouclePro sur Google Play</a></p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'installer'])</div></section>
    <section class="ecran-guide"><div class="dit"><h2>L’installation est terminée</h2>
        <p>Le bouton « Installer » est remplacé par <strong>Ouvrir</strong>. Vous pouvez ouvrir l’application.</p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'ouvrir'])</div></section>
    <section class="ecran-guide"><div class="dit"><h2>3. Ouvrir BouclePro</h2>
        <p>L’icône BouclePro apparaît sur votre écran d’accueil. Appuyez dessus pour lancer l’application. Vous la trouverez aussi dans la liste de vos applications installées.</p>
        <p>Connectez-vous avec votre <strong>compte BouclePro habituel</strong>.</p>
        <p class="astuce">C’est ici que vous utilisez l’adresse de votre organisation, pas forcément votre adresse Gmail.</p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'accueil'])</div></section>
    <section class="ecran-guide"><div class="dit"><h2>4. Partager un contenu</h2>
        <p>Vous consultez un article, une page Internet ou un contenu que vous souhaitez partager dans BouclePro ?</p>
        <p>Depuis votre navigateur ou une autre application, appuyez sur le bouton <strong>Partager</strong>.</p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'partager'])</div></section>
    <section class="ecran-guide"><div class="dit"><h2>Choisir BouclePro dans la liste</h2>
        <p>Sélectionnez <strong>BouclePro</strong> dans les applications proposées. Pour le trouver, faites glisser la rangée d’applications ou appuyez sur <strong>Plus</strong>.</p>
        <p>Suivez ensuite les indications dans BouclePro pour partager le contenu.</p></div>
        <div class="telephone">@include('tuto.ecran', ['nom' => 'choisir'])</div></section>
    <div class="commandes"><button type="button" data-pas="-1">Précédent</button><button type="button" data-pas="1">Suivant</button></div>
</main>
<section class="aide-f" id="aide"><div><h2>Vous rencontrez un problème ?</h2>@include('tuto.questions')</div></section>

    <dialog class="zoom" data-zoom aria-label="Capture agrandie"><button type="button">Fermer</button><img alt=""></dialog>
    <script>
        // Sans JavaScript, la capture s'ouvre simplement dans le navigateur.
        (() => {
            const zoom = document.querySelector('[data-zoom]');
            if (!zoom.showModal) return;
            const image = zoom.querySelector('img');
            document.addEventListener('click', (e) => {
                const lien = e.target.closest('a.ecran');
                if (!lien || e.ctrlKey || e.metaKey) return;
                e.preventDefault();
                image.src = lien.href;
                image.alt = lien.querySelector('img').alt;
                zoom.showModal();
            });
            zoom.addEventListener('click', () => zoom.close());
        })();
    </script>
<script>
    (() => {
        const guide = document.querySelector('[data-guide]');
        const ecrans = [...guide.querySelectorAll('.ecran-guide')];
        const traits = guide.querySelectorAll('[data-avance] i');
        const [avant, apres] = guide.querySelectorAll('[data-pas]');
        guide.classList.add('pas');
        let ici = 0;
        const montrer = (n, bouge) => {
            ici = Math.min(Math.max(n, 0), ecrans.length - 1);
            ecrans.forEach((e, i) => e.classList.toggle('vu', i === ici));
            traits.forEach((t, i) => t.classList.toggle('ok', i <= ici));
            guide.classList.toggle('lance', ici > 0);
            avant.hidden = ici === 0;
            apres.hidden = ici === ecrans.length - 1;
            if (!bouge) return;
            history.replaceState(null, '', '#' + (ici + 1));
            const titre = ecrans[ici].querySelector('h2');
            titre.tabIndex = -1;
            titre.focus({ preventScroll: true });
            guide.scrollIntoView({ block: 'start', behavior: 'instant' });
        };
        guide.querySelectorAll('[data-pas]').forEach((b) => b.addEventListener('click', () => montrer(ici + Number(b.dataset.pas), true)));
        montrer((parseInt(location.hash.slice(1), 10) || 1) - 1, false);
    })();
</script>
</body>
</html>
