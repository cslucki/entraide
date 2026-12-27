import Placeholder from '@tiptap/extension-placeholder';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Markdown } from '@tiptap/markdown';
import { relisible, versEditeur, versMarkdown } from './composer-chat/markdown.js';
import { chercherMembres, contientNom, elementAvatar, SEUIL_POPUP } from './mentions/annuaire.js';

const ACTIVE_EDITORS = new WeakMap();

function resolveI18n(container) {
    return {
        undo: container.dataset.i18nUndo || 'Undo',
        redo: container.dataset.i18nRedo || 'Redo',
        bold: container.dataset.i18nBold || 'Bold',
        link: container.dataset.i18nLink || 'Link',
        h2: container.dataset.i18nH2 || 'Heading 2',
        h3: container.dataset.i18nH3 || 'Heading 3',
        bulletList: container.dataset.i18nBulletList || 'Bullet list',
        orderedList: container.dataset.i18nOrderedList || 'Numbered list',
        youtube: container.dataset.i18nYoutube || 'YouTube video',
        toolbar: container.dataset.i18nToolbar || 'Formatting toolbar',
        urlPrompt: container.dataset.i18nUrlPrompt || 'URL',
        youtubePrompt: container.dataset.i18nYoutubePrompt || 'YouTube video URL',
    };
}

/**
 * TASK-1788 correctif 12 (demande Cyril) — un extracteur DEDIE, et non la
 * fonction `extractEmbedUrl` du Flux/Blog : ce bouton n'insere QUE des videos
 * YouTube, et une fonction qui accepte aussi Vimeo/Dailymotion laisserait
 * passer une URL que cette barre n'a jamais promis de savoir integrer.
 *
 * Rend l'identifiant seul (11 caracteres), jamais une URL reconstruite a la
 * main : c'est aussi ce que le cote serveur revalide avant de construire
 * l'iframe — voir `App\Support\Markdown\YoutubeEmbedExtension`.
 */
function extractYoutubeVideoId(url) {
    const trimmed = (url || '').trim();
    if (!trimmed) return null;

    let parsed;
    try {
        parsed = new URL(trimmed);
    } catch {
        return null;
    }

    const host = parsed.hostname.toLowerCase();
    let id = null;

    if (host === 'youtu.be') {
        id = parsed.pathname.split('/').filter(Boolean)[0] || null;
    } else if (host === 'youtube.com' || host === 'www.youtube.com'
        || host === 'youtube-nocookie.com' || host === 'www.youtube-nocookie.com') {
        if (parsed.pathname.startsWith('/embed/')) {
            id = parsed.pathname.slice('/embed/'.length);
        } else {
            id = parsed.searchParams.get('v');
        }
    } else {
        return null;
    }

    return id && /^[A-Za-z0-9_-]{11}$/.test(id) ? id : null;
}

function isValidUri(uri) {
    if (!uri) return false;
    const allowed = ['https:', 'http:', 'mailto:'];
    try {
        const parsed = new URL(uri);
        return allowed.includes(parsed.protocol);
    } catch {
        return false;
    }
}

/** `example.com` tapé au clavier devient une adresse complète ; `null` = refusée. */
function adresseDeLien(saisie) {
    const texte = (saisie || '').trim();
    if (texte === '') return null;
    const url = /^[a-z][a-z0-9+.-]*:/i.test(texte) ? texte : 'https://' + texte;
    return isValidUri(url) && !/\s/.test(url) ? url : null;
}

/** Une vidéo YouTube, sous sa forme `watch` ; `null` = refusée. */
function adresseDeVideo(saisie) {
    const texte = (saisie || '').trim();
    const id = extractYoutubeVideoId(/^https?:/i.test(texte) ? texte : 'https://' + texte);
    return id ? `https://www.youtube.com/watch?v=${id}` : null;
}

/**
 * `demander` : la fenêtre d'adresse du composer (TASK-1953), qui rend une
 * promesse. Sans elle, la question du navigateur, comme avant.
 */
function createToolbarItem(editor, type, i18n, attrs = {}, chat = false, demander = null) {
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.dataset.markdownTool = type;
    btn.title = i18n[type];
    btn.setAttribute('aria-label', i18n[type]);

    // TASK-1788 correctif 12 (demande Cyril) — `dark:text-gray-300`, pas
    // `dark:text-gray-400` : les boutons etaient juges « trop gris fonce ».
    // TASK-1953 — dans un chat, H2 / H3 s'allument aussi (le noeud s'appelle `heading`).
    const actif = () => (chat && (type === 'h2' || type === 'h3')
        ? editor.isActive('heading', { level: type === 'h2' ? 2 : 3 })
        : editor.isActive(type, attrs));
    const stateClass = () =>
        actif()
            ? 'bg-gray-200 dark:bg-gray-700 text-indigo-600 dark:text-indigo-400'
            : 'text-gray-600 dark:text-gray-300';

    const baseClass = 'flex items-center justify-center w-7 h-7 rounded hover:bg-gray-200 dark:hover:bg-gray-700 transition-colors';

    let inner;
    if (type === 'undo') {
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a5 5 0 015 5v2M3 10l4-4M3 10l4 4"/></svg>`;
    } else if (type === 'redo') {
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 10H11a5 5 0 00-5 5v2m15-7l-4-4m4 4l-4 4"/></svg>`;
    } else if (type === 'bold') {
        inner = '<strong class="text-xs">B</strong>';
    } else if (type === 'link') {
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>`;
    } else if (type === 'h2') {
        inner = '<span class="text-xs font-semibold">H2</span>';
    } else if (type === 'h3') {
        inner = '<span class="text-xs font-semibold">H3</span>';
    } else if (type === 'orderedList' || (chat && type === 'bulletList')) {
        // TASK-1953 — deux listes cote a cote : des points et des chiffres, pas deux fois des traits.
        const marques = type === 'orderedList'
            ? '<g fill="currentColor" stroke="none" font-size="8" font-weight="700" text-anchor="middle"><text x="4" y="8.5">1</text><text x="4" y="15">2</text><text x="4" y="21.5">3</text></g>'
            : '<g fill="currentColor" stroke="none"><circle cx="4" cy="6" r="1.6"/><circle cx="4" cy="12" r="1.6"/><circle cx="4" cy="18" r="1.6"/></g>';
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">${marques}<path stroke-linecap="round" stroke-width="2" d="M10 6h11M10 12h11M10 18h11"/></svg>`;
    } else if (type === 'bulletList') {
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>`;
    } else if (type === 'youtube') {
        inner = `<svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.75 10.5l4.72-2.364A1 1 0 0122 9v6a1 1 0 01-1.53.864L15.75 13.5m-11.5 3.5h9A2.25 2.25 0 0015.5 14.75v-5.5A2.25 2.25 0 0013.25 7h-9A2.25 2.25 0 002 9.25v5.5A2.25 2.25 0 004.25 17z"/></svg>`;
    } else {
        inner = type;
    }

    // TASK-1788 correctif 12 (demande Cyril) — le premier rendu applique
    // DEJA `stateClass()`, pas seulement `baseClass`. `baseClass` seul ne
    // porte AUCUNE couleur : avant le premier `selectionUpdate`/
    // `transaction`, l'icone heritait de `currentColor` de l'ancetre — dans
    // l'overlay plein ecran (fond force en sombre, couleur jamais posee),
    // l'icone en heritait une sombre et devenait invisible. « comme s'il
    // etait devenu noire. »
    btn.innerHTML = `<span class="${baseClass} ${stateClass()}">${inner}</span>`;

    btn.addEventListener('mousedown', (e) => e.preventDefault());

    btn.addEventListener('click', async () => {
        if (type === 'undo') editor.chain().focus().undo().run();
        else if (type === 'redo') editor.chain().focus().redo().run();
        else if (type === 'bold') editor.chain().focus().toggleBold().run();
        else if (type === 'h2') editor.chain().focus().toggleHeading({ level: 2 }).run();
        else if (type === 'h3') editor.chain().focus().toggleHeading({ level: 3 }).run();
        else if (type === 'bulletList') editor.chain().focus().toggleBulletList().run();
        else if (type === 'orderedList') editor.chain().focus().toggleOrderedList().run();
        else if (type === 'link') {
            const prev = editor.getAttributes('link').href;
            const url = demander
                ? await demander({ type, valeur: prev || '', valider: adresseDeLien })
                : window.prompt(i18n.urlPrompt, prev || 'https://');
            if (url === null) return;
            if (url === '') {
                editor.chain().focus().extendMarkRange('link').unsetLink().run();
                return;
            }
            if (!isValidUri(url)) return;
            // TASK-1953 — sans selection, un chat ecrit l'adresse elle-meme.
            if (chat && editor.state.selection.empty && !prev) {
                editor.chain().focus().insertContent([
                    { type: 'text', text: url, marks: [{ type: 'link', attrs: { href: url } }] },
                    { type: 'text', text: ' ' },
                ]).run();
                return;
            }
            editor.chain().focus().extendMarkRange('link').setLink({ href: url }).run();
        } else if (type === 'youtube') {
            const url = demander
                ? await demander({ type, valeur: '', valider: adresseDeVideo })
                : window.prompt(i18n.youtubePrompt, 'https://www.youtube.com/watch?v=');
            if (url === null || url === '') return;

            const videoId = extractYoutubeVideoId(url);
            if (!videoId) return;

            // TASK-1788 correctif 12 — un lien NU (texte = href), pas un noeud
            // dedie : cet editeur serialise en Markdown
            // (`contentType: 'markdown'`), et la marque `link` deja configuree
            // sait deja aller et venir sans aucun serialiseur Markdown
            // supplementaire. Le cote serveur (`YoutubeEmbedExtension`)
            // reconnait ce MEME motif — un paragraphe dont le seul contenu est
            // un lien « nu » vers YouTube — et le transforme en lecteur
            // integre au rendu. Normalisee en URL `watch` : portable si copiee
            // ailleurs, contrairement a une URL `/embed/`.
            const watchUrl = `https://www.youtube.com/watch?v=${videoId}`;
            const video = {
                type: 'paragraph',
                content: [{
                    type: 'text',
                    text: watchUrl,
                    marks: [{ type: 'link', attrs: { href: watchUrl } }],
                }],
            };
            // TASK-1953 — dans un chat, la suite s'ecrit SOUS la video : une
            // adresse suivie de texte ne serait plus un lecteur.
            const { empty, $to } = editor.state.selection;
            if (chat && !empty) {
                // Du texte est selectionne : la video va dessous, elle ne le remplace pas.
                editor.chain().focus().insertContentAt($to.after(1), [video, { type: 'paragraph' }]).run();
                return;
            }
            editor.chain().focus().insertContent(chat ? [video, { type: 'paragraph' }] : video).run();
        }
    });

    const updateActiveState = () => {
        const span = btn.querySelector('span');
        if (!span) return;
        span.className = `${baseClass} ${stateClass()}`;
    };

    editor.on('selectionUpdate', updateActiveState);
    editor.on('transaction', updateActiveState);

    return btn;
}

function buildToolbar(editor, container, chat = false) {
    const toolbar = document.createElement('div');
    toolbar.className = 'flex flex-wrap items-center gap-0.5 p-1 border border-gray-300 dark:border-gray-600 rounded-t-lg bg-gray-50 dark:bg-gray-800/50';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', resolveI18n(container).toolbar);

    const types = [...(chat ? [] : ['undo', 'redo']), 'bold', 'link', 'h2', 'h3', 'bulletList', ...(chat ? ['orderedList'] : []), 'youtube'];
    const i18n = resolveI18n(container);
    types.forEach((type) => toolbar.appendChild(createToolbarItem(editor, type, i18n, {}, chat, container._demanderAdresse || null)));

    container.insertBefore(toolbar, container.firstChild);
    return toolbar;
}

/**
 * TASK-1880 (demande Cyril, 22/11) — le menu `@` des annonces du Flux, repris
 * par les commentaires d'article et d'entraide (TASK-1942).
 *
 * TASK-1942 C6 (demande Cyril, 09/12) — une SEULE source et un SEUL pop-up :
 *
 * - les personnes viennent de l'annuaire commun (`POST /mentions-membres`,
 *   `resources/js/mentions/annuaire.js`), triées par prénom, avec avatar ; la
 *   page n'embarque plus la liste ;
 * - le bouton « Mentionner membres » (« Mentions » sur téléphone) ouvre le
 *   pop-up Alpine commun (`x-mentions.selecteur`), recherche et choix
 *   multiple ; il est désactivé une fois le plafond atteint ;
 * - `@` ouvre la petite liste (avatars, tri par prénom) jusqu'à 10 personnes
 *   mentionnables, le pop-up au-delà ;
 * - une personne déjà nommée dans le texte n'est plus proposée.
 *
 * Opt-in : seul un conteneur qui porte `data-mentions` l'active. Rien n'y est
 * cru sur parole : le serveur re-analyse le texte à l'enregistrement.
 */
const normaliserMention = (s) => (s || '').normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();

function installMentions(editor, container, editorDiv, barreExterne = null) {
    let cfg;
    try {
        cfg = JSON.parse(container.dataset.mentions || 'null');
    } catch {
        return;
    }
    if (!cfg || !cfg.source) return;

    const cible = container.dataset.mentionsCible || '';
    const max = cfg.max || 10;
    const libelles = cfg.libelles || {};

    const menu = document.createElement('ul');
    menu.setAttribute('role', 'listbox');
    menu.setAttribute('aria-label', libelles.liste || '');
    menu.dataset.feedMentionMenu = '';
    menu.hidden = true;
    menu.className = 'mt-1 max-h-72 overflow-y-auto rounded-xl border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900';
    editorDiv.after(menu);

    const etat = { ouvert: false, debut: 0, fin: 0, resultats: [], index: 0, plage: null, popupDebut: null };
    // Les noms déjà vus (id → nom) : compter les mentions du texte sans rappeler le serveur.
    const noms = new Map();
    const donnees = { cle: null, total: 0, liste: [], enCours: null };

    const bouclesChoisies = () => {
        if (Array.isArray(cfg.bouclesFixes)) return cfg.bouclesFixes;
        const form = container.closest('form');
        if (!form) return [];
        const cases = [...form.querySelectorAll('input[type="checkbox"][wire\\:model\\.live="selectedLoops"]')];
        const toutes = form.querySelector('input[type="checkbox"][wire\\:model\\.live="allLoops"]');
        return (toutes && toutes.checked ? cases : cases.filter((c) => c.checked)).map((c) => c.value);
    };
    const bouclesPourLaSource = () => (cfg.audience === 'organisation' ? null : bouclesChoisies());
    const cleCourante = () => JSON.stringify(bouclesPourLaSource());
    const texte = () => editor.getText();

    const retenir = (personnes) => (personnes || []).forEach((p) => { if (!p.special) noms.set(p.id, p.nom); });
    // TASK-1953 — le chat transmet au serveur les IDENTIFIANTS choisis.
    const annoncer = (personnes) => container.dispatchEvent(new CustomEvent('bp-mentions:choisies', {
        bubbles: true,
        detail: { ids: personnes.filter((p) => !p.special).map((p) => p.id) },
    }));
    const nombreDeMentions = () => {
        const t = texte();
        return [...noms.values()].filter((n) => contientNom(t, n)).length;
    };

    /* `@tous` / `@membres` : mêmes règles qu'avant (TASK-1880), jamais pour un commentaire. */
    const speciaux = () => {
        const liste = [];
        const choisies = bouclesChoisies();
        if (cfg.admin && cfg.jetons?.membres) liste.push({ special: true, nom: cfg.jetons.membres, libelle: libelles.membres });
        if ((cfg.animees || []).some((b) => choisies.includes(b)) && cfg.jetons?.tous) {
            liste.push({ special: true, nom: cfg.jetons.tous, libelle: libelles.tous });
        }
        return liste;
    };

    const charger = () => {
        const cle = cleCourante();
        if (donnees.cle === cle) return Promise.resolve();
        if (donnees.enCours) return donnees.enCours;
        donnees.enCours = chercherMembres(cfg.source, { texte: texte(), boucles: bouclesPourLaSource() })
            .then((r) => {
                retenir(r.personnes);
                retenir(r.deja);
                donnees.cle = cle;
                donnees.total = r.total;
                donnees.liste = r.personnes;
                majBouton();
            })
            .catch(() => {})
            .finally(() => { donnees.enCours = null; });
        return donnees.enCours;
    };

    /* Le bouton « Mentionner membres » / « Mentions », au bout de la barre d'outils. */
    const barre = barreExterne || container.querySelector('[role="toolbar"]');
    const bouton = document.createElement('button');
    bouton.type = 'button';
    bouton.dataset.mentionsBouton = '';
    bouton.className = 'ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-50 disabled:cursor-not-allowed disabled:opacity-40 dark:text-indigo-300 dark:hover:bg-indigo-900/30';
    const arobase = document.createElement('span');
    arobase.textContent = '@';
    arobase.setAttribute('aria-hidden', 'true');
    const long = document.createElement('span');
    long.className = 'hidden sm:inline';
    long.textContent = libelles.bouton || 'Mentionner membres';
    const court = document.createElement('span');
    court.className = 'sm:hidden';
    court.textContent = libelles.bouton_court || 'Mentions';
    bouton.append(arobase, long, court);
    bouton.addEventListener('mousedown', (e) => e.preventDefault());
    bouton.addEventListener('click', () => {
        const { from, to } = editor.state.selection;
        ouvrirPopup({ from, to });
    });
    if (barre) barre.appendChild(bouton);
    else editorDiv.before(bouton);

    function majBouton() {
        const plein = nombreDeMentions() >= max;
        bouton.disabled = plein;
        bouton.title = plein ? (libelles.limite || '').replace(':max', max) : (libelles.bouton || '');
    }

    function ouvrirPopup(plage) {
        etat.plage = plage;
        fermer();
        window.dispatchEvent(new CustomEvent('bp-mentions:ouvrir', {
            detail: { cible, source: cfg.source, texte: texte(), boucles: bouclesPourLaSource(), max, speciaux: speciaux() },
        }));
    }

    window.addEventListener('bp-mentions:inserer', (e) => {
        if (!container.isConnected || e.detail?.cible !== cible || !etat.plage) return;
        const personnes = e.detail.personnes || [];
        retenir(personnes);
        annoncer(personnes);
        // TASK-1953 — dans un chat, jamais « mot@Nom » : la mention ne serait pas reconnue.
        const $debut = editor.state.doc.resolve(etat.plage.from);
        const colle = barreExterne && /\S$/.test($debut.parent.textBetween(0, $debut.parentOffset, undefined, '￼'));
        const insertion = (colle ? ' ' : '') + personnes.map((p) => (p.special ? p.nom : '@' + p.nom)).join(' ') + ' ';
        editor.chain().focus().insertContentAt(etat.plage, insertion).run();
        etat.plage = null;
        majBouton();
    });
    window.addEventListener('bp-mentions:ferme', (e) => {
        if (!container.isConnected || e.detail?.cible !== cible) return;
        etat.plage = null;
        editor.commands.focus();
    });

    const fermer = () => {
        etat.ouvert = false;
        menu.hidden = true;
        menu.replaceChildren();
    };

    const rendre = () => {
        menu.replaceChildren();
        etat.resultats.forEach((r, i) => {
            const li = document.createElement('li');
            li.setAttribute('role', 'option');
            li.setAttribute('aria-selected', i === etat.index ? 'true' : 'false');
            li.dataset.feedMentionOption = r.special ? r.nom : r.id;
            li.className = 'flex cursor-pointer items-center gap-2 px-3 py-1.5 text-sm '
                + (i === etat.index ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200' : 'text-gray-800 dark:text-gray-100');
            if (r.special) {
                const pastille = document.createElement('span');
                pastille.className = 'inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-amber-100 font-semibold text-amber-700 dark:bg-amber-900/50 dark:text-amber-200';
                pastille.textContent = '@';
                li.appendChild(pastille);
            } else {
                li.appendChild(elementAvatar(r.avatar));
            }
            const bloc = document.createElement('span');
            bloc.className = 'min-w-0 flex flex-col';
            const nom = document.createElement('span');
            nom.className = 'truncate font-semibold';
            nom.textContent = r.special ? r.nom : r.nom;
            bloc.appendChild(nom);
            const sous = r.special ? r.libelle : r.detail;
            if (sous) {
                const s = document.createElement('span');
                s.className = 'truncate text-xs text-gray-500 dark:text-gray-400';
                s.textContent = sous;
                bloc.appendChild(s);
            }
            li.appendChild(bloc);
            li.addEventListener('mousedown', (e) => {
                e.preventDefault();
                choisir(r);
            });
            menu.appendChild(li);
        });
        menu.hidden = etat.resultats.length === 0;
    };

    const detecter = () => {
        const { $from, empty } = editor.state.selection;
        if (!empty) { fermer(); return; }

        const avant = $from.parent.textBetween(0, $from.parentOffset, undefined, '￼');
        const m = avant.match(/(^|\s)@([^\s@]{0,30})$/);
        if (!m) { fermer(); etat.popupDebut = null; return; }

        const debut = $from.pos - m[2].length - 1;
        if (etat.popupDebut === debut) return;

        if (donnees.cle !== cleCourante()) {
            charger().then(() => { if (donnees.cle === cleCourante()) detecter(); });
            return;
        }

        // Point D — au-delà de 10 personnes mentionnables, `@` ouvre le pop-up.
        if (donnees.total > SEUIL_POPUP) {
            etat.popupDebut = debut;
            ouvrirPopup({ from: debut, to: $from.pos });
            return;
        }

        const q = normaliserMention(m[2]);
        const t = texte();
        const personnes = donnees.liste
            .filter((c) => !contientNom(t, c.nom))
            .filter((c) => q === '' || normaliserMention(c.nom + ' ' + (c.detail || '')).includes(q));
        const plein = nombreDeMentions() >= max;

        etat.ouvert = true;
        etat.fin = $from.pos;
        etat.debut = debut;
        etat.resultats = [
            ...speciaux().filter((s) => s.nom.slice(1).startsWith(m[2].toLowerCase())),
            ...(plein ? [] : personnes),
        ];
        etat.index = 0;
        rendre();
    };

    const choisir = (r) => {
        const insertion = (r.special ? r.nom : '@' + r.nom) + ' ';
        retenir([r]);
        annoncer([r]);
        editor.chain().focus().insertContentAt({ from: etat.debut, to: etat.fin }, insertion).run();
        fermer();
        majBouton();
    };

    // Capture : le menu passe AVANT ProseMirror (Entree ne doit pas couper le paragraphe).
    editorDiv.addEventListener('keydown', (e) => {
        if (!etat.ouvert || etat.resultats.length === 0) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            const n = etat.resultats.length;
            etat.index = (etat.index + (e.key === 'ArrowDown' ? 1 : n - 1)) % n;
            rendre();
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            choisir(etat.resultats[etat.index]);
        } else if (e.key === 'Escape') {
            fermer();
        } else {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
    }, true);

    editor.on('selectionUpdate', detecter);
    editor.on('update', () => { detecter(); majBouton(); });
    editor.on('focus', () => { charger(); });
    editor.on('blur', () => setTimeout(fermer, 150));

    // Un texte qui porte DÉJÀ des mentions (modification) : les compter dès l'ouverture.
    if (texte().includes('@')) charger();
}

function setupEditor(container) {
    if (ACTIVE_EDITORS.has(container)) {
        return ACTIVE_EDITORS.get(container);
    }

    const textarea = container.querySelector('textarea[data-tiptap-target]');
    if (!textarea) return null;

    const initialContent = textarea.value || '';
    const estHtml = container.dataset.format === 'html';
    const composeur = container.dataset.variante === 'composeur';
    // TASK-1953 — le composer des Boucles et de la messagerie. Il garde son
    // `<textarea>` (seule source lue par Livewire) et fournit deux emplacements
    // `wire:ignore` : la zone d'ecriture et la barre d'outils.
    const chat = container.dataset.variante === 'chat';
    const zone = (chat && container.querySelector('[data-editeur-zone]')) || container;

    const editorDiv = document.createElement('div');
    editorDiv.className = chat ? 'bp-chat-editeur' : 'ProseMirror-wrapper';
    zone.appendChild(editorDiv);

    const editor = new Editor({
        element: editorDiv,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                bulletList: true,
                orderedList: chat ? {} : false,
                codeBlock: chat ? {} : false,
                blockquote: chat ? {} : false,
                horizontalRule: chat ? {} : false,
                strike: chat ? {} : false,
                italic: chat ? {} : false,
                code: chat ? {} : false,
                ...(chat ? { trailingNode: false } : {}),
                link: {
                    openOnClick: false,
                    protocols: ['mailto'],
                    isAllowedUri: (url, ctx) => ctx.defaultValidate(url) && isValidUri(url),
                    HTMLAttributes: { rel: 'noopener noreferrer', target: '_blank' },
                },
            }),
            Markdown.configure({
                indentation: { style: 'space', size: 2 },
            }),
            // TASK-1879 — composeur d'annonce : invite dans la zone vide.
            ...(composeur || chat ? [Placeholder.configure({ placeholder: container.dataset.placeholder || '' })] : []),
        ],
        content: chat ? '' : initialContent,
        // TASK-1879 — `data-format="html"` (annonces du Flux) : HTML en entree
        // et en sortie. Un editeur vide rend une chaine VIDE, pas `<p></p>` :
        // sinon `required` le croirait rempli.
        contentType: estHtml ? 'html' : 'markdown',
        onUpdate: () => {
            const valeur = chat ? versMarkdown(editor.markdown, editor.getJSON()) : estHtml ? (editor.isEmpty ? '' : editor.getHTML()) : editor.getMarkdown();
            textarea.value = valeur;
            container._dernier = valeur;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        },
    });

    const toolbar = buildToolbar(editor, container, chat);

    // TASK-1879 — composeur d'annonce : barre discrete, SOUS la zone d'ecriture.
    if (composeur) {
        toolbar.className = 'mt-2 flex flex-wrap items-center gap-0.5 border-t border-gray-100 pt-2 dark:border-gray-800';
        container.appendChild(toolbar);
    }

    if (chat) {
        toolbar.className = 'bp-chat-outils';
        container.closest('form')?.querySelector('[data-editeur-barre]')?.appendChild(toolbar);
    }

    // TASK-1880 — le menu `@` des annonces du Flux (opt-in).
    if (container.dataset.mentions) {
        installMentions(editor, container, editorDiv, chat ? toolbar : null);
    }

    // Le chat montre l'un OU l'autre (Alpine) : jamais de masquage definitif.
    if (!chat) textarea.classList.add('hidden');
    textarea.setAttribute('data-tiptap-initialized', 'true');

    // TASK-1953 — reprendre le texte du champ, sans relancer `onUpdate`.
    if (chat) {
        container._relire = () => {
            container._dernier = textarea.value;
            editor.commands.setContent(versEditeur(editor.markdown, textarea.value), { emitUpdate: false });
        };
        container._relisible = () => relisible(editor.markdown, textarea.value);
        container._relire();
    }

    ACTIVE_EDITORS.set(container, editor);
    container._tiptapEditor = editor;

    return editor;
}

function handleSetContent(event) {
    const { name, markdown } = event.detail || {};
    if (!name || markdown === undefined) return;

    const textarea = document.querySelector(`textarea[name="${name}"][data-tiptap-target]`);
    const container = textarea?.closest('[data-tiptap-container]');

    if (container && container._tiptapEditor) {
        container._tiptapEditor.commands.setContent(markdown, { contentType: 'markdown' });
    } else if (textarea) {
        textarea.value = markdown;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

function initAll() {
    // TASK-1942 G — `data-tiptap-differe` : démarré seulement à la demande
    // (commentaires du Flux, un éditeur par carte, ouvert avec le fil).
    document.querySelectorAll('[data-tiptap-container]:not([data-tiptap-differe])').forEach((container) => {
        try {
            setupEditor(container);
        } catch (e) {
            console.warn('Tiptap Markdown editor initialization failed, falling back to textarea', e);
        }
    });
}

document.addEventListener('bp:markdown-editor:set-content', handleSetContent);

// On-demand init for editors injected after load (e.g. inside a Livewire modal).
// setupEditor() guards already-initialized containers via data-tiptap-initialized.
// TASK-1942 G — `detail.conteneur` : démarrer CE seul éditeur (même différé).
document.addEventListener('bp:markdown-editor:init', (e) => {
    const conteneur = e.detail?.conteneur;
    if (!conteneur) return initAll();
    try {
        setupEditor(conteneur);
    } catch (err) {
        console.warn('Tiptap Markdown editor initialization failed, falling back to textarea', err);
    }
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
} else {
    initAll();
}

// TASK-1950 correctif 10 — le même menu `@` sert aussi l'éditeur d'article.
export { setupEditor, ACTIVE_EDITORS, installMentions };
