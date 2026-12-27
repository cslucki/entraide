/**
 * TASK-1953 — le texte d'un message de conversation, entre le champ simple
 * (Markdown brut, celui que le serveur enregistre) et l'éditeur TipTap.
 *
 * Deux règles, tirées des écarts mesurés sur l'éditeur du profil :
 *
 * - une LIGNE du champ = un paragraphe de l'éditeur, une ligne vide = un
 *   paragraphe vide. Sinon « Titre » sur une ligne changeait tout le bloc ;
 * - rien ne se perd et rien ne s'échappe : `@Jean_Paul` reste `@Jean_Paul`
 *   (le serveur cherche ce nom à la lettre), une adresse nue reste nue.
 *
 * `manager` est le `MarkdownManager` de `@tiptap/markdown` (`editor.markdown`).
 */
const paragraphe = (contenu = []) => (contenu.length ? { type: 'paragraph', content: contenu } : { type: 'paragraph' });

/** Les lettres et chiffres seuls : sert à prouver qu'aucun texte n'a disparu. */
const lettres = (texte) => texte
    .replace(/^\s*\d+[.)]\s/gm, '')
    .replace(/[^\p{L}\p{N}]/gu, '');

/** Un paragraphe découpé à chaque retour à la ligne. */
function lignesDuParagraphe(noeud) {
    const lignes = [[]];
    for (const enfant of noeud.content || []) {
        if (enfant.type === 'hardBreak') {
            lignes.push([]);
        } else if (enfant.type === 'text') {
            enfant.text.split('\n').forEach((morceau, i) => {
                if (i > 0) lignes.push([]);
                if (morceau !== '') lignes.at(-1).push({ ...enfant, text: morceau });
            });
        } else {
            lignes.at(-1).push(enfant);
        }
    }
    return lignes.map((l) => paragraphe(l));
}

/** Le même texte écrit de deux façons (`_x_` / `*x*`, `1)` / `1.`, lignes vides). */
const essence = (texte) => texte
    .replace(/\\\\/g, '\\')
    .replace(/^(\s*)[*+-]\s+/gm, '$1- ')
    .replace(/^(\s*)\d+[.)]\s+/gm, '$11. ')
    .replace(/_/g, '*')
    .replace(/\s*\n\s*/g, '\n')
    .trim();

/**
 * L'éditeur rend-il ce message À L'IDENTIQUE ? À demander avant d'ouvrir un
 * message déjà envoyé : image, tableau, HTML… restent au champ simple.
 */
export function relisible(manager, texte) {
    const source = (texte || '').replace(/\r\n?/g, '\n');
    try {
        return essence(versMarkdown(manager, versEditeur(manager, source))) === essence(source);
    } catch {
        return false;
    }
}

const lignesBrutes = (texte) => ({
    type: 'doc',
    content: texte.split('\n').map((l) => paragraphe(l === '' ? [] : [{ type: 'text', text: l }])),
});

export function versEditeur(manager, texte) {
    const source = (texte || '').replace(/\r\n?/g, '\n');
    if (source.trim() === '') return { type: 'doc', content: [paragraphe()] };

    let doc;
    try {
        const blocs = manager.parse(source).content || [];
        const contenu = [];
        blocs.forEach((bloc, i) => {
            const vide = bloc.type === 'paragraph' && ! bloc.content?.length;
            const precedent = blocs[i - 1];
            if (precedent?.type === 'paragraph' && precedent.content?.length && bloc.type === 'paragraph' && ! vide) {
                contenu.push(paragraphe());
            }
            contenu.push(...(bloc.type === 'paragraph' ? lignesDuParagraphe(bloc) : [bloc]));
        });
        doc = { type: 'doc', content: contenu };
    } catch {
        return lignesBrutes(source);
    }

    // Tableau, HTML tapé… : ce que l'éditeur ne sait pas lire reste du texte.
    return lettres(versMarkdown(manager, doc)) === lettres(source) ? doc : lignesBrutes(source);
}

const adresseSeule = (texte) => /^https?:\/\/\S+$/.test(texte);

function nettoyer(md) {
    return md
        // Une adresse nue revient nue : `[url](url)` → `url`.
        .replace(/\[(https?:\/\/[^\]\s]+)\]\((https?:\/\/[^)\s]+)\)/g, (tout, libelle, href) => {
            const nu = decoder(libelle);
            return nu === decoder(href) ? nu : tout;
        })
        .split(/(https?:\/\/\S+)/)
        .map((bout, i) => (i % 2 ? bout : decoder(bout)))
        .join('');
}

const decoder = (texte) => texte
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&')
    // `_` au milieu d'un mot et `*` entre deux espaces ne sont jamais des marques.
    .replace(/([\p{L}\p{N}])((?:\\_)+)(?=[\p{L}\p{N}])/gu, (_, avant, tirets) => avant + tirets.replaceAll('\\', ''))
    .replace(/(\s)\\\*(?=\s)/g, '$1*');

export function versMarkdown(manager, doc) {
    let sortie = '';
    let precedent = null;

    for (const noeud of doc.content || []) {
        const vide = noeud.type === 'paragraph' && ! noeud.content?.length;
        const md = vide ? '' : nettoyer(manager.serialize({ type: 'doc', content: [noeud] })).trim();
        const courant = { ligne: noeud.type === 'paragraph', vide, seule: adresseSeule(md) };

        if (precedent) {
            const collees = precedent.ligne && courant.ligne;
            // Une vidéo ne se lit que si son adresse est seule dans son paragraphe.
            const separer = ! collees || ((precedent.seule || courant.seule) && ! precedent.vide && ! vide);
            sortie += separer ? '\n\n' : '\n';
        }
        sortie += md;
        precedent = courant;
    }

    return sortie.replace(/\n{3,}/g, '\n\n').trim();
}
