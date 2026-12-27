/**
 * TASK-1953 — la mise en forme dans le composer partagé (Boucles, messagerie).
 *
 * Le `<textarea>` reste la SEULE source : Livewire, le bouton d'envoi, les
 * mentions et les brouillons le lisent. L'éditeur TipTap du profil prend sa
 * place à l'écran quand on demande la mise en forme, et y réécrit son Markdown
 * à chaque frappe. Sans cette demande, le composer est exactement celui d'avant.
 *
 * Mélangé à l'état Alpine du `<form>` : `formulaire`, `uploading`,
 * `enterEnvoie`, `tenterEnvoi()` viennent de lui.
 */
let ecouteLivewire = false;

function ecouterLivewire() {
    if (ecouteLivewire || !window.Livewire?.hook) return;
    ecouteLivewire = true;
    window.Livewire.hook('commit', ({ succeed }) => {
        succeed(() => setTimeout(() => window.dispatchEvent(new CustomEvent('bp-chat:relire'))));
    });
}

/**
 * Le composer grandit sous le fil : sans ce rattrapage, le fil n'est plus « en
 * bas » et le message qu'on vient d'envoyer reste hors de l'écran.
 */
function ancrerLeFil(formulaire) {
    let racine = formulaire.parentElement;
    while (racine && !racine.querySelector('[data-message-list]')) racine = racine.parentElement;
    const fil = racine?.querySelector('[data-message-list]');
    if (!fil || typeof ResizeObserver === 'undefined') return;
    let hauteur = fil.clientHeight;
    new ResizeObserver(() => {
        const gagne = fil.clientHeight - hauteur;
        const enBas = fil.scrollTop + fil.clientHeight >= fil.scrollHeight - 2;
        // Le fil s'agrandit et touche déjà le bas : le navigateur l'a calé.
        if (gagne < 0 || !enBas) fil.scrollTop -= gagne;
        hauteur = fil.clientHeight;
    }).observe(fil);
    // Ce qu'on vient d'envoyer doit se voir.
    window.addEventListener('message-sent', () => setTimeout(() => {
        if (fil.isConnected) fil.scrollTop = fil.scrollHeight;
    }, 100));
}

/**
 * La place réellement visible au-dessus du clavier du téléphone : ni `100vh` ni
 * `100dvh` ne la donnent (le clavier couvre la page sans la redimensionner).
 */
function mesurerLEcran() {
    const vue = window.visualViewport;
    const racine = document.documentElement.style;
    racine.setProperty('--bp-ecran-haut', `${vue.offsetTop}px`);
    racine.setProperty('--bp-ecran-hauteur', `${vue.height}px`);
}

function suivreLeClavier(actif) {
    if (!window.visualViewport) return;
    const geste = actif ? 'addEventListener' : 'removeEventListener';
    window.visualViewport[geste]('resize', mesurerLEcran);
    window.visualViewport[geste]('scroll', mesurerLEcran);
    if (actif) mesurerLEcran();
}

/** Rien que du texte et des adresses nues : le champ simple l'affiche aussi bien. */
function sansMiseEnForme(editor) {
    let simple = true;
    editor.state.doc.descendants((noeud) => {
        if (!['paragraph', 'text', 'hardBreak'].includes(noeud.type.name)) simple = false;
        if (noeud.marks.some((m) => m.type.name !== 'link' || m.attrs.href !== noeud.text)) simple = false;
    });
    return simple;
}

export function miseEnFormeDuChat() {
    return {
        /** L'éditeur remplace le champ simple. */
        riche: false,
        /** La barre d'outils est visible. */
        aa: false,

        /** Le composer occupe l'écran (téléphone) ou un grand cadre (bureau). */
        plein: false,

        /** On modifie un message envoyé ; `aaAvantEdition` : la barre à rendre ensuite. */
        edition: false,
        aaAvantEdition: false,

        /** La fenêtre « Ajouter un lien / une vidéo » ; `null` = fermée. */
        adresse: null,

        /** Rend l'adresse validée, `''` pour retirer le lien, `null` si on renonce. */
        demanderAdresse({ type, valeur, valider }) {
            return new Promise((resolve) => {
                this.adresse = { type, valeur, modifie: valeur !== '', refusee: false };
                this.valideurDAdresse = valider;
                this.suiteDeLAdresse = resolve;
                this.$nextTick(() => {
                    const champ = document.querySelector(`[data-adresse-champ="${this.mentionCible}"]`);
                    champ?.focus();
                    champ?.select();
                });
            });
        },
        insererAdresse() {
            const url = this.valideurDAdresse(this.adresse.valeur);
            if (url === null) { this.adresse.refusee = true; return; }
            this.fermerAdresse(url);
        },
        fermerAdresse(reponse = null) {
            this.adresse = null;
            this.suiteDeLAdresse?.(reponse);
            this.suiteDeLAdresse = null;
            if (reponse === null) this.conteneurChat()?._tiptapEditor?.commands.focus();
        },

        conteneurChat() {
            return this.formulaire?.querySelector('[data-variante="chat"]') ?? null;
        },

        demarrerLEditeur() {
            const conteneur = this.conteneurChat();
            if (!conteneur) return null;
            if (conteneur._tiptapEditor) {
                if (!this.riche) conteneur._relire();
                return conteneur._tiptapEditor;
            }

            conteneur._demanderAdresse = (demande) => this.demanderAdresse(demande);
            document.dispatchEvent(new CustomEvent('bp:markdown-editor:init', { detail: { conteneur } }));
            const editor = conteneur._tiptapEditor;
            if (!editor) return null; // échec : le champ simple reste en place
            const champ = conteneur.querySelector('textarea');

            // Entrée : après la petite liste `@`, posée avant nous sur le même élément.
            editor.view.dom.parentElement.addEventListener('keydown', (e) => {
                if (e.isComposing || e.defaultPrevented) return;
                // Avant ProseMirror, qui consomme Échap pour sa propre sélection.
                if (e.key === 'Escape' && this.echapper()) {
                    e.preventDefault();
                    e.stopPropagation();
                    return;
                }
                if (e.key !== 'Enter') return;
                const dansUneListe = editor.isActive('listItem');
                const envoyer = e.ctrlKey || e.metaKey || (this.enterEnvoie && !this.plein && !e.shiftKey && !dansUneListe);
                if (envoyer) {
                    if (!this.uploading) this.tenterEnvoi(champ);
                } else if (e.shiftKey && !dansUneListe) {
                    editor.commands.splitBlock();
                } else {
                    return;
                }
                e.preventDefault();
                e.stopPropagation();
            }, true);

            // Le serveur a écrit dans le champ : réponse « @Nom », suggestion, vidage après l'envoi.
            const relire = () => setTimeout(() => {
                if (!conteneur.isConnected || !this.riche || champ.value === conteneur._dernier) return;
                conteneur._relire();
                if (champ.value === '' && !this.aa) this.riche = false;
                else editor.commands.focus('end');
            });
            ['message-sent', 'composer-filled', 'bp-chat:relire'].forEach((nom) => window.addEventListener(nom, relire));
            // « Répondre » donne le focus au champ : quand il est masqué, l'éditeur le
            // prend, dans le même geste (sinon Android n'ouvre pas le clavier).
            champ.focus = (options) => {
                if (this.riche) editor.view.focus();
                else HTMLTextAreaElement.prototype.focus.call(champ, options);
            };
            // Envoyé : le composer reprend sa taille. Un clic à côté du cadre aussi.
            window.addEventListener('message-sent', () => { this.plein = false; });
            this.formulaire.parentElement.addEventListener('click', (e) => {
                if (e.target === e.currentTarget && this.plein) this.basculerPlein();
            });
            ecouterLivewire();
            ancrerLeFil(this.formulaire);

            return editor;
        },

        /**
         * Le serveur vient de mettre dans le champ le message à modifier
         * (`ouverte`), ou d'y rendre le brouillon mis de côté. Un message que
         * l'éditeur ne rendrait pas à l'identique garde le champ simple.
         */
        editionDansLeComposer(ouverte) {
            const editor = this.demarrerLEditeur();
            setTimeout(() => {
                const conteneur = this.conteneurChat();
                const champ = this.champ();
                if (ouverte && !this.edition) this.aaAvantEdition = this.aa;
                this.edition = ouverte;
                if (!ouverte) this.plein = false;

                if (!editor) {
                    this.aa = this.riche = false;
                } else if (ouverte) {
                    conteneur._relire();
                    this.aa = this.riche = conteneur._relisible();
                } else {
                    conteneur._relire();
                    this.aa = this.aaAvantEdition ?? false;
                    this.riche = this.aa || !sansMiseEnForme(editor);
                }

                // `x-show` affiche au tour suivant : ni curseur ni hauteur avant.
                setTimeout(() => {
                    champ.focus();
                    if (this.riche) editor.commands.focus('end');
                    else champ.dispatchEvent(new Event('input', { bubbles: true }));
                }, 50);
            });
        },

        /** Échap : sortir du plein écran, sinon renoncer à la modification. */
        echapper() {
            if (this.plein) this.basculerPlein();
            else if (this.edition) this.$wire.cancelEdit();
            else return false;
            return true;
        },

        basculerPlein() {
            this.plein = !this.plein;
            suivreLeClavier(this.plein);
            this.$nextTick(() => this.conteneurChat()._tiptapEditor.commands.focus());
        },

        basculerAa() {
            const conteneur = this.conteneurChat();
            if (this.aa) {
                this.aa = false;
                this.plein = false;
                const editor = conteneur?._tiptapEditor;
                // Un texte sans mise en forme retourne dans le champ simple.
                if (!editor || sansMiseEnForme(editor)) this.riche = false;
                this.$nextTick(() => {
                    if (this.riche) { editor.commands.focus(); return; }
                    const champ = this.champ();
                    champ?.dispatchEvent(new Event('input', { bubbles: true }));
                    champ?.focus();
                });
                return;
            }

            const editor = this.demarrerLEditeur();
            if (!editor) return;
            const dejaRiche = this.riche;
            this.aa = true;
            this.riche = true;
            this.$nextTick(() => editor.commands.focus(dejaRiche ? null : 'end'));
        },
    };
}
