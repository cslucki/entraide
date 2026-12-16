/**
 * TASK-1950 correctif 11 — « cet appareil sert en appli ».
 *
 * Seulement quand la page tourne EN APPLI (plein écran : appli Google Play ou
 * site installé) et qu'un membre est connecté. Au plus une fois par jour, ou
 * plus tôt si l'abonnement Push de l'appareil a changé (il devient « Push
 * actif » sans attendre le lendemain).
 *
 * L'appareil est désigné par un identifiant tiré au hasard ICI et gardé dans
 * le stockage local : jamais d'identifiant matériel. Le modèle vient des
 * indications que Chrome accepte de donner (`userAgentData`), sinon rien.
 */
import { empreinteEndpoint } from './push-abonnement.js';

const CLE_APPAREIL = 'bp-appli-appareil';
const CLE_JOUR = 'bp-appli-signal-jour';
const CLE_EMPREINTE = 'bp-appli-signal-push';
const CLE_SOURCE = 'bp-appli-source';
const PAQUET_GOOGLE_PLAY = 'android-app://com.bouclepro.app';

const enAppli = () => {
    try {
        if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) return true;
    } catch (e) {}

    return window.navigator.standalone === true;
};

const lire = (cle) => { try { return localStorage.getItem(cle); } catch (e) { return null; } };
const ecrire = (cle, valeur) => { try { localStorage.setItem(cle, valeur); } catch (e) {} };

const identifiantAppareil = () => {
    let id = lire(CLE_APPAREIL);
    if (!id) {
        id = (crypto.randomUUID ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`).replace(/-/g, '');
        ecrire(CLE_APPAREIL, id);
    }

    return id;
};

/** L'appli Google Play se reconnaît à son lancement ; on s'en souvient ensuite. */
const indiceDeSource = () => {
    const parametre = new URLSearchParams(window.location.search).get('source');
    if (parametre === 'play' || (document.referrer || '').startsWith(PAQUET_GOOGLE_PLAY)) {
        ecrire(CLE_SOURCE, 'play');
    }

    return lire(CLE_SOURCE) || 'pwa';
};

const empreintePush = async () => {
    try {
        if (!('serviceWorker' in navigator)) return null;
        const inscription = await navigator.serviceWorker.getRegistration();
        const abonnement = inscription ? await inscription.pushManager.getSubscription() : null;

        return abonnement ? await empreinteEndpoint(abonnement.endpoint) : null;
    } catch (e) {
        return null;
    }
};

const modeleEtPlateforme = async () => {
    try {
        const valeurs = await navigator.userAgentData?.getHighEntropyValues(['model', 'platform']);

        return { model: valeurs?.model || null, platform: valeurs?.platform || navigator.userAgentData?.platform || null };
    } catch (e) {
        return { model: null, platform: null };
    }
};

export const signalerLAppli = async () => {
    if (!enAppli() || !document.querySelector('meta[name="user-id"]')) return;

    const source = indiceDeSource();
    const jour = new Date().toISOString().slice(0, 10);
    const empreinte = await empreintePush();

    if (lire(CLE_JOUR) === jour && (lire(CLE_EMPREINTE) || '') === (empreinte || '')) return;

    const { model, platform } = await modeleEtPlateforme();

    try {
        const reponse = await fetch('/appli/signal', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ device: identifiantAppareil(), source, model, platform, endpoint_hash: empreinte }),
        });

        if (reponse.ok) {
            ecrire(CLE_JOUR, jour);
            ecrire(CLE_EMPREINTE, empreinte || '');
        }
    } catch (e) {}
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => { signalerLAppli(); });
} else {
    signalerLAppli();
}
