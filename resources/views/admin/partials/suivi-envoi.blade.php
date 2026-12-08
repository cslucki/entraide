{{-- TASK-1938 C1 (demande Cyril, 07/12) — suivi d'un envoi par lots (newsletter, newsletter
     d'organisation, relance) : contenu du `x-data`, commun aux trois pages.

     Avant : la premiere reponse non OK arretait la page (« Interrompu — recharge la page »), alors
     que l'envoi continue sans elle (Managed Queue). Constat PROD du 07/12 : un « Se connecter sous »
     dans un autre onglet change la session, `progression` repond 403, la page s'arrete pour de bon.

     Maintenant la page ne s'arrete plus avant « Termine » :
     - 401/403 : la session a change -> message, nouvel essai toutes les 5 s ; revenu sur un compte
       administrateur, le suivi reprend tout seul ;
     - 419 : le jeton de la page est perime (session regeneree) ; la relecture (GET) marche encore,
       la mise en file (POST) non -> s'il reste des destinataires a mettre en file, « recharge » ;
     - autre erreur ou reseau : nouvel essai toutes les 10 s.
     La mise en file reste sans doublon (reservation atomique `pending -> queued`, cote serveur).

     Parametres : $progression, $batchUrl, $progressUrl, $textes (['done', 'running']). --}}
etat: @js($progression),
incident: null,
jetonPerime: false,
get traites() { return this.etat.sent + this.etat.failed + this.etat.ambiguous + this.etat.skipped; },
get pourcent() { return this.etat.total > 0 ? Math.round(this.traites / this.etat.total * 100) : 100; },
get statut() {
    if (this.etat.done) return @js($textes['done']);
    if (this.incident === 'session') return @js(__('admin.send_progress_session'));
    if (this.incident === 'erreur') return @js(__('admin.send_progress_retry'));
    if (this.jetonPerime && this.etat.pending > 0) return @js(__('admin.send_progress_reload'));
    return @js($textes['running']);
},
async appel(url, methode) {
    let r;
    try {
        r = await fetch(url, { method: methode, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
    } catch (e) { this.incident = 'erreur'; return false; }
    if (r.status === 401 || r.status === 403) { this.incident = 'session'; return false; }
    if (r.status === 419) { this.jetonPerime = true; return false; }
    if (!r.ok) { this.incident = 'erreur'; return false; }
    this.etat = await r.json();
    this.incident = null;
    return true;
},
async avancer() {
    const pause = ms => new Promise(r => setTimeout(r, ms));
    while (!this.etat.done) {
        let ok;
        if (this.etat.pending > 0 && !this.jetonPerime) {
            ok = await this.appel(@js($batchUrl), 'POST');
        } else {
            await pause(2000);
            ok = await this.appel(@js($progressUrl), 'GET');
        }
        if (!ok) await pause(this.incident === 'session' ? 5000 : 10000);
    }
},
