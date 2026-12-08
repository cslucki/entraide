<x-admin-layout title="Newsletter">
    {{-- TASK-1883 (demande Cyril, 22/11) — newsletter des demandes et propositions
         d'aide. Le texte se modifie dans « Templates système » (weekly_help_digest) ;
         ici on choisit le titre, les nombres et les organisations, on regarde le
         resultat reel (code / apercu), puis on envoie. --}}
    @php
        $champ = 'w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100';
        $carte = 'rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800';
        $ancienneSelection = old('organization_ids', []);
        // TASK-1939 point 3 — google_play_info n'a pas de sections d'entraide (ni compteurs ni arrivants).
        $entraide = \App\Services\BulkEmailSendService::estNewsletterEntraide($modele);
        // TASK-1923 C9 (demande Cyril, 01/12) — une ligne sous chaque nombre :
        // la clé de la section, lue dans le modèle (titre modifié compris).
        $cle = fn (string $type) => new \Illuminate\Support\HtmlString(isset($cles[$type])
            ? '<span class="mt-1 block text-xs text-gray-500" data-admin-newsletter-key="'.e($type).'">Clé : <code>'.e($cles[$type]).'</code></span>'
            : '<span class="mt-1 block text-xs text-amber-700" data-admin-newsletter-key="'.e($type).'">Clé absente du modèle : la section n’apparaît pas.</span>');
    @endphp

    <div class="grid gap-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]" data-admin-newsletter
         x-data="{
            scope: @js(old('scope', 'all')),
            ids: @js(array_values($ancienneSelection)),
            subject: @js(old('subject', $gabarit?->subject ?? '')),
            signature: @js((string) old('signature', '')),
            signatureLigne2: @js((string) old('signature_tagline', '')),
            enTete: @js((bool) old('include_header', false)),
            demandes: @js($entraide ? (int) old('demand_count', 3) : 0),
            propositions: @js($entraide ? (int) old('offer_count', 3) : 0),
            billets: @js($entraide ? (int) old('blog_count', 3) : 0),
            evenements: @js($entraide ? (int) old('event_count', 3) : 0),
            arrivants: @js($entraide ? (int) old('newcomer_count', 6) : 0),
            periode: @js((string) old('newcomer_since', \App\Models\BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER)),
            nomsComplets: @js((bool) old('newcomer_full_names', false)),
            modele: @js($modele),
            urlTelechargement: @js((string) old('app_download_url', \App\Services\BulkEmailSendService::URL_TELECHARGEMENT_PAR_DEFAUT)),
            appareils: @js(array_values((array) old('devices', [\App\Models\BulkEmailSend::MEMBER_FILTER_ANDROID]))),
            locale: 'fr',
            onglet: 'apercu',
            rendu: null, chargement: false, erreur: null, minuteur: null,
            planifier() { clearTimeout(this.minuteur); this.minuteur = setTimeout(() => this.apercu(), 350); },
            async apercu() {
                if (this.scope === 'selection' && this.ids.length === 0) { this.rendu = null; this.erreur = 'Cochez au moins une organisation.'; return; }
                this.chargement = true; this.erreur = null;
                try {
                    const r = await fetch(@js(route('admin.newsletter.preview')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                        body: JSON.stringify({ scope: this.scope, organization_ids: this.ids, subject: this.subject, signature: this.signature, signature_tagline: this.signatureLigne2, include_header: this.enTete, demand_count: this.demandes, offer_count: this.propositions, blog_count: this.billets, event_count: this.evenements, newcomer_count: this.arrivants, newcomer_since: this.periode, newcomer_full_names: this.nomsComplets, system_template_slug: this.modele, devices: this.appareils, app_download_url: this.urlTelechargement, locale: this.locale }),
                    });
                    if (!r.ok) { this.erreur = 'Aperçu impossible (' + r.status + ').'; return; }
                    this.rendu = await r.json();
                } catch (e) { this.erreur = 'Aperçu impossible.'; } finally { this.chargement = false; }
            },
         }"
         x-init="apercu(); $watch('scope', () => planifier()); $watch('ids', () => planifier()); $watch('subject', () => planifier()); $watch('signature', () => planifier()); $watch('signatureLigne2', () => planifier()); $watch('enTete', () => planifier()); $watch('demandes', () => planifier()); $watch('propositions', () => planifier()); $watch('billets', () => planifier()); $watch('evenements', () => planifier()); $watch('arrivants', () => planifier()); $watch('periode', () => planifier()); $watch('nomsComplets', () => planifier()); $watch('appareils', () => planifier()); $watch('urlTelechargement', () => planifier()); $watch('locale', () => apercu())">

        <form method="POST" action="{{ route('admin.newsletter.store') }}" class="space-y-5" data-admin-newsletter-form>
            @csrf

            {{-- TASK-1939 point 2 (demande Cyril, 08/12) — le modele de newsletter, en haut a gauche ;
                 le choisir recharge la page sur ce modele (`?modele=`), defaut weekly_help_digest. --}}
            <label class="{{ $carte }} block text-sm">
                <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Modèle de newsletter</span>
                <select class="{{ $champ }}" aria-label="Modèle de newsletter" data-admin-newsletter-model
                        x-on:change="window.location = @js(route('admin.newsletter')) + '?modele=' + encodeURIComponent($event.target.value)">
                    @foreach($modeles as $_slug => $_libelle)
                        <option value="{{ $_slug }}" @selected($modele === $_slug)>{{ $_libelle }}</option>
                    @endforeach
                </select>
            </label>
            <input type="hidden" name="system_template_slug" value="{{ $modele }}">

            <div class="{{ $carte }} space-y-4">
                {{-- TASK-1939 point 3 — google_play_info n'a pas de sections d'entraide ; son public
                     (appareils) se choisit dans la carte « Destinataires ». --}}
                @unless($entraide)
                    <input type="hidden" name="demand_count" value="0">
                    <input type="hidden" name="offer_count" value="0">
                @endunless

                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Titre (objet de l'email)</span>
                    <input type="text" name="subject" x-model="subject" maxlength="255" class="{{ $champ }}" data-admin-newsletter-subject>
                    <span class="mt-1 block text-xs text-gray-500" data-admin-newsletter-key="subject">Clés : <code>@{{ organization_name }}</code>, <code>@{{ newsletter_date }}</code></span>
                </label>

                {{-- TASK-1939 (demande Cyril, 08/12) — le lien du bouton « Installer l'application bêta »,
                     propre a cet envoi ; vide : le lien Google Play par defaut. --}}
                @unless($entraide)
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">URL téléchargement</span>
                        <input type="url" name="app_download_url" x-model="urlTelechargement" maxlength="500" class="{{ $champ }}"
                               placeholder="{{ \App\Services\BulkEmailSendService::URL_TELECHARGEMENT_PAR_DEFAUT }}" data-admin-newsletter-download-url>
                        <span class="mt-1 block text-xs text-gray-500">Lien du bouton « Installer l’application bêta ». Vide : {{ \App\Services\BulkEmailSendService::URL_TELECHARGEMENT_PAR_DEFAUT }}. Clé : <code>@{{ app_download_url }}</code></span>
                        @error('app_download_url')<span class="mt-1 block text-xs text-red-600">{{ $message }}</span>@enderror
                    </label>
                @endunless

                {{-- TASK-1937 (demande Cyril, 07/12) — signature propre a CET envoi, sur deux lignes.
                     Vides : le responsable et la tagline de chaque organisation. --}}
                <div class="space-y-2 text-sm">
                    <span class="block font-medium text-gray-700 dark:text-gray-200">Signature</span>
                    <input type="text" name="signature" x-model="signature" maxlength="255" class="{{ $champ }}" aria-label="Signature, ligne 1"
                           placeholder="Ligne 1 — automatique : prénom et nom du responsable" data-admin-newsletter-signature>
                    <input type="text" name="signature_tagline" x-model="signatureLigne2" maxlength="255" class="{{ $champ }} italic" aria-label="Signature, ligne 2"
                           placeholder="Ligne 2, en italique — automatique : tagline de l'organisation" data-admin-newsletter-signature-tagline>
                    <span class="block text-xs text-gray-500">Sous « À bientôt, ». Vide : ceux de chaque organisation (responsable, tagline). Clé : <code>@{{ organization_name }}</code></span>
                </div>

                {{-- TASK-1937 etape 3 (demande Cyril, 07/12) — l'en-tete de chaque organisation
                     (Email&Messages > En-tete email) en haut de la newsletter. --}}
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="include_header" value="0">
                    <input type="checkbox" name="include_header" value="1" x-model="enTete" class="mt-0.5 rounded text-indigo-600" data-admin-newsletter-include-header>
                    <span>
                        <span class="font-medium text-gray-700 dark:text-gray-200">Inclure l'en-tête</span>
                        <span class="block text-xs text-gray-500">Celle de l'organisation de chaque membre (<a href="{{ route('admin.email-headers') }}" class="underline">En-tête email</a>) ; sans en-tête, le nom de l'organisation reste.</span>
                    </span>
                </label>

                @if($entraide)
                {{-- TASK-1891 (demande Cyril, 23/11) : les prochains evenements de
                     l'agenda, EN TETE de la newsletter. --}}
                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Événements de l'agenda</span>
                    <input type="number" name="event_count" x-model.number="evenements" min="0" max="10" class="{{ $champ }}" data-admin-newsletter-event-count>
                    {{ $cle('evenements') }}
                </label>

                {{-- TASK-1923 (cahier Newsletter-relances, §3) : la section de
                     bienvenue, juste apres l'agenda. --}}
                <div class="space-y-3" data-admin-newsletter-newcomers>
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Nouveaux arrivants</span>
                        <input type="number" name="newcomer_count" x-model.number="arrivants" min="0" max="10" class="{{ $champ }}" data-admin-newsletter-newcomer-count>
                        {{ $cle('nouveaux_arrivants') }}
                    </label>
                    <fieldset class="text-sm" :disabled="arrivants === 0" :class="arrivants === 0 && 'opacity-50'">
                        <legend class="mb-1 font-medium text-gray-700 dark:text-gray-200">Arrivés</legend>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach([\App\Models\BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER => 'Depuis la dernière newsletter', '7' => '7 derniers jours', '14' => '14 derniers jours', '30' => '30 derniers jours'] as $valeur => $libelle)
                                <label class="flex items-center gap-2 text-gray-700 dark:text-gray-200">
                                    <input type="radio" name="newcomer_since" value="{{ $valeur }}" x-model="periode" class="text-indigo-600" data-admin-newsletter-newcomer-since="{{ $valeur }}"> {{ $libelle }}
                                </label>
                            @endforeach
                        </div>
                        <span class="mt-1 block text-xs text-gray-500">« Depuis la dernière newsletter » : celle que chaque organisation a reçue en dernier ; si elle n'en a encore reçu aucune, les 7 derniers jours.</span>
                    </fieldset>
                    {{-- TASK-1934 C1 (demande Cyril, 04/12) : « Sidonie SANTOLAYA » au lieu de « Sidonie S. ». --}}
                    <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200" :class="arrivants === 0 && 'opacity-50'">
                        <input type="hidden" name="newcomer_full_names" value="0">
                        <input type="checkbox" name="newcomer_full_names" value="1" x-model="nomsComplets" :disabled="arrivants === 0" class="mt-0.5 rounded text-indigo-600" data-admin-newsletter-newcomer-full-names>
                        <span>Afficher les noms de famille<span class="block text-xs text-gray-500">Les arrivants sont nommés « Prénom NOM » au lieu de « Prénom I. ».</span></span>
                    </label>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Demandes d'aide</span>
                        <input type="number" name="demand_count" x-model.number="demandes" min="0" max="10" class="{{ $champ }}">
                        {{ $cle('demande_aide') }}
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Propositions d'aide</span>
                        <input type="number" name="offer_count" x-model.number="propositions" min="0" max="10" class="{{ $champ }}">
                        {{ $cle('proposition_aide') }}
                    </label>
                </div>

                {{-- Demande Cyril (22/11) : les derniers billets de blog, en option. --}}
                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">Billets de blog</span>
                    <input type="number" name="blog_count" x-model.number="billets" min="0" max="10" class="{{ $champ }}" data-admin-newsletter-blog-count>
                    {{ $cle('billets_blog') }}
                </label>
                @endif
            </div>

            <fieldset class="{{ $carte }} space-y-3">
                <legend class="sr-only">Destinataires</legend>
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-200">Destinataires</span>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="radio" name="scope" value="all" x-model="scope" class="text-indigo-600"> Toutes les organisations
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="radio" name="scope" value="selection" x-model="scope" class="text-indigo-600"> Les organisations cochées
                </label>
                <div x-show="scope === 'selection'" x-cloak class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-gray-100 p-3 dark:border-gray-700">
                    @foreach($organizations as $org)
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" name="organization_ids[]" value="{{ $org->id }}" x-model="ids" class="rounded text-indigo-600"
                                   :disabled="scope !== 'selection'">
                            {{ $org->name }}
                        </label>
                    @endforeach
                </div>
                @unless($entraide)
                    {{-- Demande Cyril (08/12) : plusieurs appareils cochables, pour elargir le public,
                         dans la carte « Destinataires ». --}}
                    <fieldset class="border-t border-gray-100 pt-3 text-sm dark:border-gray-700" data-admin-newsletter-devices>
                        <legend class="mb-1 font-medium text-gray-700 dark:text-gray-200">Utilisateurs qui se connectent via</legend>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach(\App\Models\BulkEmailSend::APPAREILS as $_appareil)
                                <label class="flex items-center gap-2 text-gray-700 dark:text-gray-200">
                                    <input type="checkbox" name="devices[]" value="{{ $_appareil }}" x-model="appareils" class="rounded text-indigo-600" data-admin-newsletter-device="{{ $_appareil }}">
                                    {{ __('admin.device_stat_'.$_appareil) }}
                                </label>
                            @endforeach
                        </div>
                        <span class="mt-1 block text-xs text-gray-500">Au moins une connexion depuis l'un des appareils cochés (<a href="{{ route('admin.stats.login-history') }}" class="underline">historique des connexions</a>). Rien de coché : tous les membres.</span>
                    </fieldset>
                @endunless
                <p class="text-sm text-gray-700 dark:text-gray-200" data-admin-newsletter-recipients>
                    <template x-if="rendu"><span><strong x-text="rendu.recipients"></strong> membre(s) abonné(s) recevront la newsletter.</span></template>
                </p>
                @unless($entraide)
                <p class="text-xs text-gray-500" data-admin-newsletter-recipients-rule>Les membres désinscrits de la newsletter, bloqués, ceux dont l'email n'est pas vérifié ou dont le compte attend une validation ne reçoivent rien.</p>
                @else
                <p class="text-xs text-gray-500">Les membres désinscrits, bloqués, ceux dont l'email n'est pas vérifié ou dont le compte attend une validation, et ceux d'une organisation sans rien à montrer (ni événement, ni nouvel arrivant, ni demande, ni proposition, ni billet demandé) ne reçoivent rien. Le seul nouvel arrivant d'une organisation sans autre nouvelle ne reçoit rien non plus : il ne se verrait pas dans sa liste.</p>
                @endunless

                {{-- TASK-1937 (demande Cyril, 07/12) — test a une ou quelques adresses : la newsletter de
                     l'apercu, objet « [TEST] … », envoyee tout de suite ; pas enregistree comme envoi. --}}
                <div class="space-y-2 border-t border-gray-100 pt-3 text-sm dark:border-gray-700" x-data="{ testEmails: @js((string) old('test_emails', '')) }">
                    <label for="test_emails" class="block font-medium text-gray-700 dark:text-gray-200">Test sur un email donné</label>
                    <div class="flex gap-2">
                        <input type="text" id="test_emails" name="test_emails" x-model="testEmails" class="{{ $champ }}"
                               placeholder="prenom@exemple.fr, autre@exemple.fr" data-admin-newsletter-test-emails>
                        <button type="submit" formaction="{{ route('admin.newsletter.test') }}" :disabled="testEmails.trim() === '' || !rendu"
                                class="shrink-0 rounded-lg border border-indigo-600 px-4 py-2 font-semibold text-indigo-600 hover:bg-indigo-50 disabled:opacity-50 dark:hover:bg-indigo-950/40"
                                data-admin-newsletter-test-submit>Envoyer le test</button>
                    </div>
                    @error('test_emails')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    @error('test_emails.*')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                    <span class="block text-xs text-gray-500">Une ou plusieurs adresses séparées par une virgule (10 au plus). Elles reçoivent tout de suite la newsletter de l'aperçu (<span x-text="rendu?.organization ?? '…'"></span>), objet précédé de « [TEST] ». Aucun membre ne la reçoit ; le test ne compte pas comme dernière newsletter.</span>
                </div>
            </fieldset>

            @if($dernier)
                <label class="flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-200" data-admin-newsletter-repeat>
                    <input type="checkbox" name="confirm_repeat" value="1" class="mt-0.5 rounded text-amber-600">
                    <span>
                        Une newsletter est déjà partie le {{ $dernier->created_at->timezone('Europe/Paris')->format('d/m/Y à H:i') }}
                        vers {{ $dernier->organizations->isEmpty() ? 'toutes les organisations' : $dernier->organizations->pluck('name')->join(', ') }}
                        @if($dernier->subject) — « {{ $dernier->objetLisible() }} » @endif
                        @if($entraide)
                        — {{ (int) $dernier->event_count }} événement(s), {{ $dernier->arrivantsLisibles() }}, {{ $dernier->demand_count }} demande(s), {{ $dernier->offer_count }} proposition(s), {{ (int) $dernier->blog_count }} billet(s) ;
                        @else
                        — {{ $dernier->publicLisible() }} ;
                        @endif
                        {{ $dernier->sent_count }} envoyé(s) sur {{ $dernier->total_recipients }}@if($dernier->failed_count), {{ $dernier->failed_count }} échec(s)@endif.
                        <a href="{{ route('admin.newsletter.show', $dernier) }}" class="font-semibold underline" data-admin-newsletter-repeat-link>Voir cet envoi</a>
                        <span class="mt-1 block">Je confirme vouloir en envoyer une autre.</span>
                    </span>
                </label>
            @endif

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                        :disabled="!rendu || rendu.recipients === 0" data-admin-newsletter-submit>
                    Envoyer la newsletter
                </button>
            </div>
        </form>

        <section class="{{ $carte }} min-w-0" data-admin-newsletter-preview>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm dark:border-gray-700" role="tablist">
                    {{-- TASK-1923 C10 (demande Cyril, 01/12) : Aperçu / Code simple / HTML complet,
                         comme sur toutes les pages d'email (composant `admin.email-code-tabs`). --}}
                    @foreach(['apercu' => __('admin.html_preview_tab_render'), 'simple' => __('admin.html_preview_tab_simple'), 'full' => __('admin.html_preview_tab_full')] as $cleOnglet => $libelleOnglet)
                        <button type="button" role="tab" x-on:click="onglet = '{{ $cleOnglet }}'" :aria-selected="onglet === '{{ $cleOnglet }}'"
                                :class="onglet === '{{ $cleOnglet }}' ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300'" class="rounded-md px-3 py-1" data-email-tab="{{ $cleOnglet }}">{{ $libelleOnglet }}</button>
                    @endforeach
                </div>
                <div class="flex items-center gap-3 text-sm">
                    {{-- TASK-1923 (demande Cyril, 01/12) : modifier les textes du modèle
                         depuis la newsletter, dans la langue de l'aperçu. --}}
                    @if($gabarit)
                        <a href="{{ route('admin.system-email-templates.edit', $gabarit) }}"
                           @if($gabaritEn) :href="locale === 'en' ? @js(route('admin.system-email-templates.edit', $gabaritEn)) : @js(route('admin.system-email-templates.edit', $gabarit))" @endif
                           class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                           data-admin-newsletter-edit-template>Modifier le texte</a>
                    @endif
                    <select x-model="locale" class="rounded-lg border-gray-300 py-1 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100" aria-label="Langue de l'aperçu">
                        <option value="fr">Français</option>
                        <option value="en">English</option>
                    </select>
                    <span x-show="chargement" class="text-xs text-gray-500">Mise à jour…</span>
                </div>
            </div>

            <p x-show="erreur" x-text="erreur" class="text-sm text-red-600"></p>

            <template x-if="rendu && rendu.html">
                <div>
                    <p class="mb-2 text-sm text-gray-700 dark:text-gray-200">
                        <span class="text-gray-500">Objet :</span> <strong x-text="rendu.subject"></strong>
                        <span class="text-xs text-gray-500" x-text="'— exemple pour ' + rendu.organization"></span>
                        <span x-show="rendu.newcomers_since" class="text-xs text-gray-500" data-admin-newsletter-newcomers-since x-text="'— arrivants depuis le ' + rendu.newcomers_since"></span>
                    </p>
                    {{-- TASK-1923 (demande Cyril, 01/12) : l'aperçu descend jusqu'au bas du
                         formulaire (1 219 px mesurés) au lieu de 70 % de la fenêtre. Style en
                         ligne : aucune classe à recompiler. --}}
                    <iframe x-show="onglet === 'apercu'" :srcdoc="rendu.html" title="Aperçu de la newsletter" sandbox=""
                            style="height: max(70vh, 1100px)" data-admin-newsletter-preview-frame
                            class="w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700"></iframe>
                    <pre x-show="onglet === 'simple'" x-text="rendu.simple" style="height: max(70vh, 1100px)" data-email-code-simple
                         class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
                    <pre x-show="onglet === 'full'" x-text="rendu.html" style="height: max(70vh, 1100px)" data-email-code-full
                         class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
                </div>
            </template>
        </section>
    </div>

    @if($historique->isNotEmpty())
        <section class="mt-8 {{ $carte }}" data-admin-newsletter-history>
            <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">Derniers envois</h2>
            <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700">
                @foreach($historique as $envoi)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('admin.newsletter.show', $envoi) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">
                            {{ $envoi->created_at->timezone('Europe/Paris')->format('d/m/Y H:i') }}
                            — {{ $envoi->organizations->isEmpty() ? 'Toutes les organisations' : $envoi->organizations->pluck('name')->join(', ') }}
                        </a>
                        {{-- TASK-1939 — le modele de chaque envoi. --}}
                        @if(\App\Services\BulkEmailSendService::estNewsletterEntraide($envoi->system_template_slug))
                        <span class="text-gray-500">{{ ucfirst($envoi->arrivantsLisibles()) }} — {{ $envoi->sent_count }} / {{ $envoi->total_recipients }} envoyés</span>
                        @else
                        <span class="text-gray-500" data-admin-newsletter-history-model="{{ $envoi->system_template_slug }}">{{ $modeles[$envoi->system_template_slug] ?? $envoi->system_template_slug }}{{ ' — '.$envoi->publicLisible() }} — {{ $envoi->sent_count }} / {{ $envoi->total_recipients }} envoyés</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-admin-layout>
