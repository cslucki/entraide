import { chercherMembres, RECHERCHE_MIN } from './annuaire.js';

/**
 * TASK-1942 C6 (demande Cyril, 09/12) — le pop-up Alpine « Mentionner
 * membres », COMMUN à tous les éditeurs à mentions (TipTap : articles,
 * demandes et propositions d'aide, annonces du Flux ; Chatloop ensuite).
 *
 * - tous les membres du contexte, triés par prénom, avatar à gauche ;
 * - recherche (prénom, nom, structure, ville) dès 2 caractères, avec un léger
 *   délai ; pagination « Voir plus » ;
 * - plusieurs choix, dans la limite des mentions RESTANTES (plafond moins les
 *   personnes déjà nommées dans le texte, que le serveur retire de la liste) ;
 * - « Insérer » renvoie les personnes choisies à l'éditeur qui a ouvert le
 *   pop-up, à l'emplacement du curseur.
 *
 * Un pop-up par éditeur, désigné par `cible` :
 *   ouvrir  : `bp-mentions:ouvrir`  { cible, source, texte, boucles, max, speciaux }
 *   retour  : `bp-mentions:inserer` { cible, personnes: [{ id, nom, special? }] }
 *   fermé   : `bp-mentions:ferme`   { cible }
 */
export function selecteurDeMentions(cible) {
    return {
        cible,
        ouvert: false,
        source: null,
        texte: '',
        boucles: null,
        max: 10,
        q: '',
        page: 1,
        personnes: [],
        speciaux: [],
        choisis: [],
        deja: 0,
        plus: false,
        chargement: false,
        erreur: false,
        minuteur: null,
        demande: 0,

        init() {
            window.addEventListener('bp-mentions:ouvrir', (e) => {
                if (e.detail?.cible === this.cible) this.ouvrir(e.detail);
            });
        },

        get restant() {
            return Math.max(0, this.max - this.deja);
        },

        ouvrir(detail) {
            this.source = detail.source;
            this.texte = detail.texte || '';
            this.boucles = detail.boucles ?? null;
            this.max = detail.max || 10;
            this.speciaux = detail.speciaux || [];
            this.q = '';
            this.choisis = [];
            this.personnes = [];
            this.ouvert = true;
            this.charger(true);
            this.$nextTick(() => this.$refs.recherche?.focus());
        },

        rechercher() {
            clearTimeout(this.minuteur);
            const longueur = this.q.trim().length;
            if (longueur > 0 && longueur < RECHERCHE_MIN) return;
            this.minuteur = setTimeout(() => this.charger(true), 250);
        },

        async charger(depuisLeDebut) {
            if (!this.source) return;
            const numero = ++this.demande;
            this.chargement = true;
            this.erreur = false;
            const page = depuisLeDebut ? 1 : this.page + 1;
            const q = this.q.trim().length >= RECHERCHE_MIN ? this.q.trim() : '';

            try {
                const r = await chercherMembres(this.source, { q, page, texte: this.texte, boucles: this.boucles });
                if (numero !== this.demande) return;
                this.personnes = depuisLeDebut ? r.personnes : [...this.personnes, ...r.personnes];
                this.page = page;
                this.plus = r.plus;
                this.deja = (r.deja || []).length;
                this.max = r.max || this.max;
            } catch {
                if (numero === this.demande) this.erreur = true;
            } finally {
                if (numero === this.demande) this.chargement = false;
            }
        },

        estChoisi(p) {
            return this.choisis.some((c) => c.id === p.id);
        },

        basculer(p) {
            if (this.estChoisi(p)) {
                this.choisis = this.choisis.filter((c) => c.id !== p.id);
            } else if (this.choisis.length < this.restant) {
                this.choisis = [...this.choisis, { id: p.id, nom: p.nom }];
            }
        },

        choisirSpecial(s) {
            this.envoyer([{ id: s.nom, nom: s.nom, special: true }]);
        },

        valider() {
            if (this.choisis.length === 0) return;
            this.envoyer(this.choisis);
        },

        envoyer(personnes) {
            window.dispatchEvent(new CustomEvent('bp-mentions:inserer', { detail: { cible: this.cible, personnes } }));
            this.ouvert = false;
        },

        fermer() {
            if (!this.ouvert) return;
            this.ouvert = false;
            window.dispatchEvent(new CustomEvent('bp-mentions:ferme', { detail: { cible: this.cible } }));
        },
    };
}
