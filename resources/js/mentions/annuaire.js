/**
 * TASK-1942 C6 (demande Cyril, 09/12) — l'accès UNIQUE à l'annuaire des
 * mentions (`POST /mentions-membres`, `MentionController`), partagé par la
 * petite liste sous `@` et le pop-up « Mentionner membres ».
 *
 * `source` = `{ url, contexte }`, rendue par le serveur dans la configuration
 * du menu (`data-mentions`) ; `contexte` est chiffré : le navigateur ne choisit
 * ni l'Organization, ni les Boucles autorisées, ni les exclus.
 */
export async function chercherMembres(source, { q = '', page = 1, texte = '', boucles = null } = {}) {
    const corps = { contexte: source.contexte, q, page, texte };
    if (Array.isArray(boucles)) corps.boucles = boucles;

    const reponse = await fetch(source.url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify(corps),
    });

    if (!reponse.ok) throw new Error('mentions ' + reponse.status);

    return reponse.json();
}

/** Plus de 10 personnes mentionnables : `@` ouvre le pop-up plutôt que la petite liste (point D). */
export const SEUIL_POPUP = 10;

/** La recherche part dès 2 caractères (point C). */
export const RECHERCHE_MIN = 2;

/** « @Prénom Nom » en mot entier dans le texte (même règle que `FeedMentions::contientNom`). */
export function contientNom(texte, nom) {
    const echappe = nom.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp('(^|\\s)@' + echappe + '(?![\\p{L}\\p{N}_-])', 'u').test(texte);
}

/** Une pastille d'avatar (image), commune à la petite liste et au pop-up. */
export function elementAvatar(url, classe = 'h-7 w-7') {
    const img = document.createElement('img');
    img.src = url || '';
    img.alt = '';
    img.loading = 'lazy';
    img.className = classe + ' shrink-0 rounded-full object-cover bg-gray-100 dark:bg-gray-700';
    return img;
}
