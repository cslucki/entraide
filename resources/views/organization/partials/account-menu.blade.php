{{--
    TASK-1720 — le menu de compte des gabarits de homepage AUTONOMES.

    ## Pourquoi un partiel, et pas trois copies

    `hero-v2`, `artscilab-hero` et `ofsh-hero` sont trois pages completes, avec
    chacune sa feuille de style et son propre balisage de navigation. Le menu,
    lui, doit dire la MEME chose aux trois : un visiteur connecte qui arrive sur
    l'une ou l'autre doit y trouver les memes portes.

    Recopier le bloc trois fois aurait garanti qu'ils divergent — a la premiere
    entree ajoutee, au premier libelle corrige. Le balisage, le comportement et
    l'apparence vivent donc ici, en un exemplaire.

    ## Le style et le script sont EMBARQUES, et c'est delibere

    Les trois gabarits chargent trois fichiers CSS distincts
    (`bouclepro-hero.css`, `artscilab-hero.css`, `ofsh-hero.css`). Y ecrire le
    meme bloc trois fois aurait pose le meme probleme a l'etage du dessous.

    `@once` garantit qu'ils ne sortent qu'UNE fois, meme quand le partiel est
    inclus deux fois dans la meme page — la barre de bureau et le menu mobile.
    Le script travaille donc sur `querySelectorAll`, pas sur `querySelector`.

    Les classes sont prefixees `bpam-` : elles ne croisent aucune des trois
    feuilles, qui scopent tout sous `.bp-hero-v2`, `.artscilab` ou `.ofsh`.

    ## Parametres

    - `$organization` : l'Organization de la page. Les trois liens sont
      ORG-SCOPES, avec repli sur la route globale quand elle n'existe pas sous
      sa forme org — meme idiome que le rail gauche.
    Il n'y a plus de `$triggerClass` : le declencheur est un avatar rond,
    identique sur les trois gabarits, et ne se fait plus habiller par aucun
    d'eux. C'est ce qui avait produit le « noir et plus petit » de LaunchPals,
    dont le bouton est declare sur la balise `a.btn-join--outline`.
--}}

<div class="bpam" data-marqueur="menu-compte-accueil">
    {{-- Le declencheur est l'AVATAR, comme au rail gauche. Un libelle
         « Tableau de bord » nommait une seule des cinq destinations du menu et
         pesait la largeur d'un bouton dans une barre deja chargee. --}}
    <button type="button"
            class="bpam-trigger"
            aria-expanded="false"
            aria-haspopup="true"
            aria-label="{{ __('navigation.user_menu') }}">
        <img src="{{ auth()->user()->avatar_url }}" alt="{{ auth()->user()->full_name }}" class="bpam-avatar">
        {{-- La pastille suit `is_available` et la meme garde que le rail
             (TASK-1694 bug AF) : une Organization qui a decoche la
             disponibilite ne doit pas voir d'indicateur ici non plus. --}}
        @if(availabilityIsShown())
            <span class="bpam-dot {{ auth()->user()->is_available ? 'bpam-dot--on' : '' }}"
                  data-availability-dot="{{ auth()->user()->is_available ? 'available' : 'unavailable' }}"></span>
        @endif
    </button>

    <div class="bpam-panel" hidden>
        {{-- TASK-1910 C9 — le MEME menu que le rail gauche (entrees, ordre,
             conditions, icones), rendu par le composant partage avec
             l'habillage `bpam-` : modifier une entree la modifie ici aussi. --}}
        <x-menu-utilisateur variant="accueil" />
    </div>
</div>

@once
<style>
/*
   Le panneau est un WIDGET depose dans trois feuilles etrangeres. Ses
   couleurs sont donc declarees `!important`, et ce n'est pas une surenchere
   de confort : la regle hote la plus forte mesuree est
   `.bp-artscilab .nav-links a:not(.btn-join):hover` — specificite 0,4,1.

   Sur LaunchPals, le resultat etait du blanc sur blanc : le menu vit dans
   `.nav-links`, dont les liens sont `rgba(255,255,255,.9)` pour se poser sur
   le degrade. Seuls « Boucles » (survole) et « Deconnexion » (un `button`,
   que la regle ne visait pas) se lisaient.

   Gagner par specificite aurait demande d'empiler des classes jusqu'a 0,5,1,
   a refaire au premier gabarit ajoute. `!important` sur la seule frontiere du
   widget dit la bonne chose : ce panneau ne s'habille pas chez l'hote.
*/
.bpam{position:relative;display:inline-block}
/* Le declencheur est un AVATAR, pas un bouton de l'hote. Il ne depend donc
   plus d'aucune classe du gabarit : plus de `$triggerClass`, et plus de
   regression possible du genre « noir et plus petit » — le `<button>` est
   entierement remis a plat ici. */
.bpam-trigger{position:relative;display:inline-flex;align-items:center;justify-content:center;
  width:40px;height:40px;padding:0;border:0;border-radius:50%;cursor:pointer;
  background:rgba(255,255,255,.92);box-shadow:0 2px 10px rgba(20,24,60,.18);
  transition:transform .14s, box-shadow .2s}
.bpam-trigger:hover{transform:scale(1.06);box-shadow:0 6px 18px rgba(20,24,60,.26)}
.bpam-avatar{width:36px;height:36px;border-radius:50%;object-fit:cover;display:block}
.bpam-dot{position:absolute;right:0;bottom:0;width:11px;height:11px;border-radius:50%;
  background:#9AA0AE;border:2px solid #fff}
.bpam-dot--on{background:#10B981}
.bpam-head{display:flex;align-items:center;gap:10px;padding:8px 10px 11px;margin-bottom:5px;
  border-bottom:1px solid rgba(20,24,60,.09)}
.bpam-head-avatar{width:36px;height:36px;border-radius:50%;object-fit:cover;flex:0 0 auto}
.bpam-head-text{min-width:0;display:block;flex:1 1 auto}
/* TASK-1934 C3 — le basculeur clair / sombre : la lune en mode clair, le soleil en sombre. */
.bpam-mode{flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;
  border-radius:10px;border:1px solid rgba(20,24,60,.12);background:none;color:#7A8098;cursor:pointer;padding:0}
.bpam-mode:hover{background:rgba(20,24,60,.055);color:#14183C}
.bpam-mode svg{width:16px;height:16px}
.bpam-mode-soleil{display:none}
html.dark .bpam-mode{border-color:rgba(255,255,255,.18);color:#9DA3B8}
html.dark .bpam-mode:hover{background:rgba(255,255,255,.07);color:#fff}
html.dark .bpam-mode-lune{display:none}
html.dark .bpam-mode-soleil{display:block}
.bpam-head-text strong{display:block;font-size:13.5px;line-height:1.25;color:#14183C !important;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
/* TASK-1749 — la ligne porte desormais un nom d'Organization, bien plus long
   que « 100 pts ». Sans troncature elle elargissait le panneau de 232px. */
.bpam-head-text span{display:block;font-size:11.5px;line-height:1.3;margin-top:2px;color:#7A8098 !important;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.bpam-panel{
  position:absolute;right:0;top:calc(100% + 10px);z-index:200;width:232px;
  background:#fff;border:1px solid rgba(20,24,60,.10);border-radius:18px;padding:7px;
  box-shadow:0 24px 56px -16px rgba(20,24,60,.32);
  text-align:left;
}
.bpam-panel[hidden]{display:none}
/* TASK-1910 C9 — le menu complet du rail : plus long, donc borne en hauteur
   et defilant, un peu plus large (256px = le `w-64` du rail), avec icones. */
.bpam-panel{width:256px;max-height:min(78vh,640px);overflow-y:auto;overscroll-behavior:contain}
.bpam-section{padding:4px 0}
.bpam-section--sep{border-top:1px solid rgba(20,24,60,.09);margin-top:4px;padding-top:8px}
.bpam-titre{padding:4px 12px 6px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#9AA0AE !important}
.bpam-panel form{margin:0}
.bpam-item{display:flex !important;align-items:center;gap:11px}
.bpam-icon{width:20px;height:20px;flex:0 0 auto;color:#7A8098}
.bpam-item--sky{color:#0369A1 !important}.bpam-item--sky .bpam-icon{color:#0284C7}
.bpam-item--emerald{color:#047857 !important}.bpam-item--emerald .bpam-icon{color:#059669}
.bpam-item--admin{color:#7E22CE !important}.bpam-item--admin .bpam-icon{color:#7E22CE}
.bpam-item--courante{justify-content:space-between;color:#4338CA !important;background:rgba(79,70,229,.08) !important;cursor:default}
.bpam-item--inactif{justify-content:space-between;color:#9AA0AE !important;cursor:default}
.bpam-panel form button.bpam-item[data-my-org-switch]{justify-content:space-between}
.bpam-badge{flex:0 0 auto;margin-left:8px;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:700;background:rgba(16,185,129,.12);color:#047857}
.bpam-pastille{width:10px;height:10px;border-radius:50%;background:#9AA0AE;flex:0 0 auto;margin:0 5px}
.bpam-pastille--on{background:#10B981}
html.dark .bpam-section--sep{border-top-color:rgba(255,255,255,.12)}
html.dark .bpam-icon{color:#9DA3B8}
html.dark .bpam-item--sky{color:#7DD3FC !important}html.dark .bpam-item--sky .bpam-icon{color:#7DD3FC}
html.dark .bpam-item--emerald{color:#6EE7B7 !important}html.dark .bpam-item--emerald .bpam-icon{color:#6EE7B7}
html.dark .bpam-item--admin{color:#D8B4FE !important}html.dark .bpam-item--admin .bpam-icon{color:#D8B4FE}
html.dark .bpam-item--courante{color:#A5B4FC !important;background:rgba(99,102,241,.18) !important}
.bpam-item{
  display:block;width:100%;box-sizing:border-box;padding:9px 12px;border-radius:11px;
  text-align:left;font-size:14px;font-weight:600;line-height:1.3;
  color:#4A4F63 !important;background:none !important;border:0;cursor:pointer;text-decoration:none;
}
.bpam-item:hover{background:rgba(20,24,60,.055) !important;color:#14183C !important}
/* La sortie de session se detache du reste : ce n'est pas une navigation. */
.bpam-logout{margin-top:5px;border-top:1px solid rgba(20,24,60,.09);border-radius:0 0 11px 11px;padding-top:11px}
html.dark .bpam-panel{background:#24263D;border-color:rgba(255,255,255,.10)}
html.dark .bpam-item{color:#C9CCDC !important}
html.dark .bpam-item:hover{background:rgba(255,255,255,.07) !important;color:#fff !important}
html.dark .bpam-logout{border-top-color:rgba(255,255,255,.12)}
html.dark .bpam-head{border-bottom-color:rgba(255,255,255,.12)}
html.dark .bpam-head-text strong{color:#F2F4FA !important}
html.dark .bpam-head-text span{color:#9DA3B8 !important}
html.dark .bpam-dot{border-color:#24263D}
</style>

<script>
(function () {
  // `querySelectorAll` : une page peut porter DEUX menus — la barre de bureau
  // et le menu mobile. Un `querySelector` n'en aurait anime qu'un.
  const menus = [...document.querySelectorAll('.bpam')];
  if (!menus.length) return;

  const fermerTous = (sauf) => menus.forEach(m => {
    if (m === sauf) return;
    m.querySelector('.bpam-panel').hidden = true;
    m.querySelector('.bpam-trigger').setAttribute('aria-expanded', 'false');
  });

  menus.forEach(menu => {
    const trigger = menu.querySelector('.bpam-trigger');
    const panel = menu.querySelector('.bpam-panel');
    if (!trigger || !panel) return;

    trigger.addEventListener('click', e => {
      e.stopPropagation();
      const ouvrir = panel.hidden;
      fermerTous(menu);
      panel.hidden = !ouvrir;
      trigger.setAttribute('aria-expanded', ouvrir ? 'true' : 'false');
    });
  });

  // TASK-1934 C3 — clair / sombre, comme le rail : meme classe `dark`, meme
  // reglage `localStorage.theme` (l'application le relit a l'ouverture).
  const majBasculeurs = () => {
    const sombre = document.documentElement.classList.contains('dark');
    document.querySelectorAll('[data-bpam-mode]').forEach(b => b.setAttribute('aria-pressed', sombre ? 'true' : 'false'));
  };
  document.querySelectorAll('[data-bpam-mode]').forEach(b => b.addEventListener('click', e => {
    e.stopPropagation();
    const sombre = !document.documentElement.classList.contains('dark');
    document.documentElement.classList.toggle('dark', sombre);
    try { localStorage.setItem('theme', sombre ? 'dark' : 'light'); } catch (err) { /* stockage indisponible : le mode vaut pour cette page */ }
    majBasculeurs();
  }));
  majBasculeurs();

  document.addEventListener('click', e => {
    if (!menus.some(m => m.contains(e.target))) fermerTous(null);
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') fermerTous(null); });
})();
</script>
@endonce
