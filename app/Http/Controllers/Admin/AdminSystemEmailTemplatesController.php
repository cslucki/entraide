<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Services\EmailerService;
use App\Support\Email\HabillageOrganisation;
use App\Support\Email\HelpDigestBlocks;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Markdown;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminSystemEmailTemplatesController extends Controller
{
    /**
     * TASK-1694 bug O — la valeur qui designe « sans Organization ».
     *
     * Hors de l'espace des UUID : aucune Organization ne peut la porter, et une
     * chaine forgee ne peut donc pas se faire passer pour elle.
     */
    public const FILTRE_GLOBAL = 'global';

    /** TASK-1795 correctif 10 — la langue ouverte par defaut sur cet ecran. */
    public const LOCALE_PAR_DEFAUT = 'fr';

    public function index(Request $request): View
    {
        $query = SystemEmailTemplate::with('organization')->orderBy('name');

        // TASK-1694 bug O — « Global » est une VALEUR du filtre, pas son absence.
        //
        // Le filtre vide veut dire « toutes », ce qui ne permettait pas de
        // demander « seulement les Global » — l'ecran ne savait donc pas montrer
        // la cible visee par la decision de Cyril (n'avoir que du Global). Le
        // mot-clef `global` est hors de l'espace des UUID : aucune Organization
        // ne peut le porter.
        if ($request->input('organization_id') === self::FILTRE_GLOBAL) {
            $query->whereNull('organization_id');
        } elseif ($request->filled('organization_id')) {
            $query->where('organization_id', $request->organization_id);
        }

        // TASK-1795 correctif 10 — la LANGUE par defaut est le francais.
        //
        // Cyril : « pour "Locale" sur "FR" par défaut ». Sans defaut, l'ecran
        // ouvrait les 40 lignes — 20 slugs vus DEUX fois, une par langue — et
        // la liste se lisait comme si chaque gabarit etait en double.
        //
        // `has()` et non `filled()` : c'est la distinction qui garde « Toutes
        // les langues » ATTEIGNABLE. Cette option poste `locale=` (present, mais
        // vide) ; avec `filled()` la valeur vide serait retombee sur le defaut
        // `fr`, et l'option n'aurait jamais rien pu faire — un choix offert et
        // refuse. Absent de la requete = premiere visite = `fr` ; present et
        // vide = demande explicite de tout voir.
        //
        // Le filtre Organization, lui, n'a PAS de defaut a poser : vide vaut
        // deja « Toutes les organisations », ce que l'ecran fait depuis
        // toujours.
        $localeSelectionnee = $request->has('locale')
            ? (string) $request->input('locale')
            : self::LOCALE_PAR_DEFAUT;

        if ($localeSelectionnee !== '') {
            $query->where('locale', $localeSelectionnee);
        }

        // TASK-1659 : permet d'arriver directement sur les gabarits d'UNE
        // fonctionnalite (ex. « Gérer le modèle d'email » depuis
        // /admin/users/bulk-create), plutot que sur la liste entiere.
        if ($request->filled('slug')) {
            $query->where('slug', $request->slug);
        }

        $templates = $query->get();
        $organizations = Organization::orderBy('name')->get();

        // TASK-1694 bug AD — combien de gabarits, et combien le filtre en cache.
        //
        // Demande de Cyril : « ajouter un compteur pour indiquer le nombre de
        // messages types ». Deux nombres, pas un : le compte AFFICHE seul
        // laisserait croire que la base n'en contient pas davantage des qu'un
        // filtre est pose — exactement le genre de chiffre qu'on lit de travers.
        //
        // Le total porte sur la TABLE entiere, jamais sur le filtre courant.
        $compteurs = [
            'affiches' => $templates->count(),
            'total' => SystemEmailTemplate::query()->count(),
            'globaux' => SystemEmailTemplate::query()->whereNull('organization_id')->count(),
            'tenants' => SystemEmailTemplate::query()->whereNotNull('organization_id')->count(),
        ];

        // TASK-1681 — arrive filtre par slug, l'ecran doit montrer que le
        // MODELE SYSTEME PAR DEFAUT existe (le repli Blade du mailer), meme
        // quand aucune surcharge DB n'a jamais ete creee : une liste vide
        // laissait croire que le modele n'existait pas. Le catalogue
        // canonique est celui du seeder, LU seulement — rien n'est seme.
        $defaultTemplate = null;

        if ($request->filled('slug') && array_key_exists($request->slug, SystemEmailTemplateSeeder::definitions())) {
            $def = SystemEmailTemplateSeeder::definitions()[$request->slug];

            $defaultTemplate = [
                'slug' => $request->slug,
                'name' => app()->getLocale() === 'en'
                    ? ($def['name_en'] ?? $def['name'])
                    : ($def['name_fr'] ?? $def['name']),
                // « Utilise actuellement » n'est vrai sans nuance que si
                // AUCUNE surcharge active n'existe pour ce slug.
                'has_enabled_override' => SystemEmailTemplate::where('slug', $request->slug)
                    ->where('enabled', true)
                    ->exists(),
            ];
        }

        return view('admin.system-email-templates.index', compact('templates', 'organizations', 'defaultTemplate', 'compteurs', 'localeSelectionnee'));
    }

    /**
     * TASK-1681 — creer UNE personnalisation, de maniere SURE.
     *
     * Pre-remplie depuis le catalogue canonique (styles inline compris) et
     * creee DESACTIVEE : la regression historique du 01/10 venait d'un
     * gabarit seme en HTML nu qui prenait immediatement le pas sur le repli
     * Blade style. Ici l'admin relit, modifie, puis ACTIVE explicitement —
     * tant que la surcharge est desactivee, le mailer reste sur le Blade.
     * firstOrCreate : jamais de doublon (slug, Organization, locale).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', Rule::in(array_keys(SystemEmailTemplateSeeder::definitions()))],
            // TASK-1694 bug O — FACULTATIVE : vide veut dire « Global ».
            //
            // C'etait `required`, et c'est la cause mecanique du desordre
            // constate le 23/10 : l'ecran SuperAdmin ne SAVAIT PAS creer une
            // ligne globale. Toute creation naissait donc rattachee a une
            // Organization, meme quand le texte n'avait rien de propre a elle.
            'organization_id' => ['nullable', 'uuid', Rule::exists('organizations', 'id')],
            'locale' => ['required', Rule::in(['fr', 'en'])],
        ]);

        $template = SystemEmailTemplate::firstOrCreate(
            [
                'organization_id' => $validated['organization_id'] ?? null,
                'locale' => $validated['locale'],
                'slug' => $validated['slug'],
            ],
            SystemEmailTemplateSeeder::rowFor($validated['slug'], $validated['locale']) + ['enabled' => false],
        );

        return redirect()
            ->route('admin.system-email-templates.edit', [
                'systemEmailTemplate' => $template,
                'redirect' => route('admin.system-email-templates', ['slug' => $validated['slug']]),
            ])
            ->with(
                $template->wasRecentlyCreated ? 'success' : 'info',
                $template->wasRecentlyCreated
                    ? __('admin.system_email_customization_created')
                    : __('admin.system_email_customization_exists'),
            );
    }

    public function edit(SystemEmailTemplate $systemEmailTemplate): View
    {
        return view('admin.system-email-templates.edit', compact('systemEmailTemplate'));
    }

    public function update(Request $request, SystemEmailTemplate $systemEmailTemplate): RedirectResponse
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'content_html' => 'required|string',
            'enabled' => 'boolean',
        ]);

        $validated['enabled'] = $request->boolean('enabled');

        $systemEmailTemplate->update($validated);

        $redirect = $request->input('redirect', route('admin.system-email-templates'));

        return redirect($redirect)
            ->with('success', __('admin.emailer_updated'));
    }

    /**
     * TASK-1809 (micro-sequence C) — l'apercu REEL d'un gabarit, variables
     * de demonstration interpolees, habille par le MEME theme que l'envoi
     * reel.
     *
     * Avant ce correctif, l'iframe de `edit.blade.php` affichait le HTML
     * BRUT du textarea — ni habillage, ni interpolation (les `{{ token }}`
     * restaient litteraux) — un apercu qui ne ressemblait a rien de ce
     * qu'un destinataire recoit vraiment.
     *
     * Prend `subject`/`content_html` dans la REQUETE, jamais ceux deja
     * enregistres : l'administrateur doit pouvoir visualiser une
     * modification AVANT de l'enregistrer.
     *
     * N'envoie RIEN — aucun appel a `Mail`, uniquement le rendu de
     * `Illuminate\Mail\Markdown`, la meme bibliotheque que les envois
     * reels des notifications natives utilisent deja.
     */
    public function preview(Request $request, SystemEmailTemplate $systemEmailTemplate): JsonResponse
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:255',
            'content_html' => 'required|string',
        ]);

        return response()->json($this->rendre($systemEmailTemplate, $validated['subject'], $validated['content_html']));
    }

    /**
     * TASK-1894 — TOUS les gabarits globaux d'une langue sur UNE page, chacun
     * rendu comme dans l'apercu (meme `rendre()`), pour comparer leur mise en
     * forme d'un coup d'oeil. Lecture seule : aucun envoi, aucune ecriture.
     */
    public function viewAll(Request $request): View
    {
        $locale = in_array($request->query('locale'), ['fr', 'en'], true)
            ? (string) $request->query('locale')
            : self::LOCALE_PAR_DEFAUT;

        $langueAvant = app()->getLocale();

        // TASK-1894 — l'organisation au nom de laquelle les emails sont
        // habilles dans cet apercu (par defaut : l'organisation par defaut).
        $organisations = Organization::query()->orderBy('name')->get(['id', 'name', 'slug', 'is_default', 'admin_id']);
        $organisation = $organisations->firstWhere('slug', (string) $request->query('organisation'))
            ?? $organisations->firstWhere('is_default', true)
            ?? $organisations->first();

        $gabarits = SystemEmailTemplate::query()
            ->whereNull('organization_id')
            ->where('locale', $locale)
            ->orderBy('name')
            ->get()
            ->map(fn (SystemEmailTemplate $gabarit) => ['gabarit' => $gabarit] + $this->rendre($gabarit, (string) $gabarit->subject, (string) $gabarit->content_html, $organisation));

        // `rendre()` bascule la langue de l'application : l'ecran d'admin
        // autour reste dans celle de l'administrateur.
        app()->setLocale($langueAvant);

        return view('admin.system-email-templates.view-all', compact('gabarits', 'locale', 'organisations', 'organisation'));
    }

    /**
     * Rendu REEL d'un gabarit (theme + variables de demonstration), partage par
     * l'apercu de l'editeur et la page « Tout voir ». N'envoie rien.
     *
     * TASK-1923 C10 — `simple` : le contenu avant l'habillage (« Code simple »).
     *
     * @return array{subject: string, html: string, simple: string}
     */
    private function rendre(SystemEmailTemplate $systemEmailTemplate, string $sujet, string $contenu, ?Organization $pour = null): array
    {
        $locale = $systemEmailTemplate->locale ?: self::LOCALE_PAR_DEFAUT;
        app()->setLocale($locale);

        // TASK-1894 — l'organisation au nom de laquelle l'apercu est habille
        // (en-tete, signature, reglages) : ce que verra un membre.
        $organisation = $systemEmailTemplate->organization
            ?? $pour
            ?? Organization::query()->where('is_default', true)->first()
            ?? Organization::query()->where('is_active', true)->orderBy('name')->first();

        $cles = $systemEmailTemplate->variables ?? [];

        // TASK-1894 — le nom de l'organisation est TOUJOURS fourni a l'envoi
        // (`EmailerService::availableVariables()`), meme quand le gabarit ne
        // le declare pas : sans lui, l'apercu affichait « {{ organisation }} »
        // brut la ou le membre lit le vrai nom.
        $clesOrganisation = array_values(array_filter(
            ['organization', 'organisation', 'organization_name'],
            fn (string $cle) => str_contains($sujet.$contenu, '{{ '.$cle.' }}'),
        ));
        $cles = array_values(array_unique(array_merge($cles, $clesOrganisation)));

        $demo = $this->variablesDeDemonstration($cles, $locale, (string) $systemEmailTemplate->slug);
        foreach (['organization', 'organisation', 'organization_name'] as $cle) {
            if ($organisation !== null && array_key_exists($cle, $demo)) {
                $demo[$cle] = (string) $organisation->name;
            }
        }

        $emailer = app(EmailerService::class);
        $subject = $emailer->interpolateSubject($sujet, $demo, $cles);
        // TASK-1883 — les blocs de la newsletter, avec les vraies demandes et
        // propositions de l'organisation de l'apercu (lecture seule, aucun envoi).
        if (HelpDigestBlocks::contient($contenu) && $organisation !== null) {
            $contenu = app(HelpDigestBlocks::class)->developper($contenu, $organisation, $locale);
        }

        $html = $emailer->interpolate($contenu, $demo, $cles);

        $rendu = (string) app(Markdown::class)->render('emails.system-email', ['html' => $html]
            + HabillageOrganisation::pour($organisation, (string) $systemEmailTemplate->slug, $locale));

        return ['subject' => $subject, 'html' => $rendu, 'simple' => $html];
    }

    /**
     * Une valeur plausible par variable DECLAREE par le gabarit — jamais une
     * donnee reelle, jamais un envoi : c'est uniquement ce que `preview()`
     * interpole pour donner a voir un rendu credible.
     *
     * TASK-1922 — des valeurs FIDELES a l'envoi reel (audit Cyril, 30/11,
     * § 1.3) : l'apercu montrait « Alex Martin » la ou le membre recevait
     * « SLUCKI », et « Exemple » pour toute variable inconnue. La personne qui
     * recoit s'appelle Camille Durand ; l'autre personne (auteur, expediteur,
     * demandeur, aidant…) Alex Martin.
     *
     * @param  list<string>  $cles
     * @return array<string, string>
     */
    private function variablesDeDemonstration(array $cles, string $locale, string $slug = ''): array
    {
        $fr = $locale !== 'en';

        $destinataire = $fr ? 'Camille Durand' : 'Jordan Smith';
        $prenomDestinataire = $fr ? 'Camille' : 'Jordan';
        $autre = 'Alex Martin';
        $prenomAutre = 'Alex';
        $nomCourtAutre = 'Alex M.';
        $titreEntraide = $fr ? 'Aide pour un déménagement' : 'Help moving house';
        $titreArticle = $fr ? 'Nos semis d’hiver' : 'Our winter seedlings';
        $organisationVoisine = $fr ? 'Jardin solidaire' : 'Community Garden';

        $connues = [
            'app_name' => (string) config('app.name'),
            'organization_name' => $fr ? 'Entraide du Quartier' : 'Neighbourhood Mutual Aid',
            'organization' => $fr ? 'Entraide du Quartier' : 'Neighbourhood Mutual Aid',
            'organisation' => $fr ? 'Entraide du Quartier' : 'Neighbourhood Mutual Aid',
            'organization_slug' => 'entraide-du-quartier',
            'organisation_slug' => 'entraide-du-quartier',
            'recipient_name' => $destinataire,
            'recipient_first_name' => $prenomDestinataire,
            'recipient_email' => $fr ? 'camille.durand@example.com' : 'jordan.smith@example.com',
            'sender_name' => $autre,
            'sender_first_name' => $prenomAutre,
            'sender_short_name' => $nomCourtAutre,
            'author_name' => $autre,
            'author_first_name' => $prenomAutre,
            'author_short_name' => $nomCourtAutre,
            'requester_name' => $autre,
            'requester_first_name' => $prenomAutre,
            'requester_short_name' => $nomCourtAutre,
            'aidant_name' => $autre,
            'aidant_first_name' => $prenomAutre,
            'aidant_short_name' => $nomCourtAutre,
            'aide_name' => $autre,
            'aide_first_name' => $prenomAutre,
            'aide_short_name' => $nomCourtAutre,
            'name' => $destinataire,
            'full_name' => $destinataire,
            'first_name' => $prenomDestinataire,
            'email' => $fr ? 'camille.durand@example.com' : 'jordan.smith@example.com',
            'city' => $fr ? 'Lyon' : 'London',
            'loop_name' => $fr ? 'Jardin partagé' : 'Shared Garden',
            'loop_names' => $fr ? 'Jardin partagé, Bricolage et Covoiturage' : 'Shared Garden, DIY and Car sharing',
            'loops_count' => '3',
            'loop_tagline' => $fr ? 'Ensemble, on va plus loin' : 'Together we go further',
            'personal_message' => $fr ? 'Au plaisir de vous accueillir parmi nous !' : 'Looking forward to welcoming you!',
            'sender_message' => $fr ? 'Je pense que cela va vous plaire.' : 'I think you will enjoy it.',
            'expires_at' => now()->addDays(7)->isoFormat('LL'),
            // TASK-1894 — l'objet par defaut de la newsletter (T1891) porte la date.
            'newsletter_date' => now('Europe/Paris')->format($fr ? 'd/m/y' : 'm/d/y'),
            'report_date' => now('Europe/Paris')->format($fr ? 'd/m/Y H:i' : 'm/d/Y H:i'),
            'title' => $titreEntraide,
            'transaction_title' => $titreEntraide,
            'subject_title' => $titreEntraide,
            'listing_title' => $titreEntraide,
            'listing_type' => $fr ? 'demande d’aide' : 'help request',
            'status_label' => $fr ? 'Aide acceptée' : 'Help accepted',
            'points' => '20',
            'points_proposed' => '20',
            'welcome_points' => '100',
            'points_sentence' => $fr ? '20 points lui ont été transférés.' : '20 points have been sent to them.',
            'request_title' => $fr ? 'Arroser les tomates pendant mes vacances' : 'Water the tomatoes while I’m away',
            'recipient_greeting' => $fr ? 'Bonjour Camille,' : 'Hello Jordan,',
            'welcome_points_sentence' => trans_choice('notifications.welcome_points_sentence', 100, [], $locale),
            'points_label' => trans_choice('notifications.entraide_points_label', 20, [], $locale),
            'points_received_sentence' => trans_choice('notifications.entraide_points_received_sentence', 20, [], $locale),
            'rating_stars' => '★★★★★',
            'rating_fraction' => '5/5',
            'message_preview' => $fr ? 'Bonjour, je suis disponible demain après-midi.' : 'Hello, I am free tomorrow afternoon.',
            'message_excerpt' => $fr ? 'Qui peut prêter une échelle samedi ?' : 'Who can lend a ladder on Saturday?',
            'comment_excerpt' => $fr ? 'Je peux passer samedi matin si cela vous convient.' : 'I can drop by on Saturday morning if that suits you.',
            'comment_text' => $fr ? 'Super, merci beaucoup !' : 'Great, thank you so much!',
            'feed_context' => $fr ? 'Fête de quartier dimanche' : 'Street party on Sunday',
            'post_message' => $fr ? 'Merci à toutes et à tous pour la fête de quartier !' : 'Thank you all for the street party!',
            'post_title' => $titreArticle,
            'post_title_short' => $titreArticle,
            'article_title' => $titreArticle,
            'todo_title' => $fr ? 'Relire l’introduction' : 'Proofread the introduction',
            'todo_date' => now()->addDays(5)->locale($locale)->isoFormat('LL'),
            'event_title' => $fr ? 'Pique-nique' : 'Picnic',
            'event_date' => now()->addDays(6)->locale($locale)->isoFormat('dddd LL'),
            'event_description' => $fr ? 'Un pique-nique au parc pour faire connaissance.' : 'A picnic in the park to get to know each other.',
            'event_practical_info' => $fr ? 'Sur place : parc de la Tête d’Or' : 'In person: Hyde Park',
            'source_organization' => $fr ? 'Entraide du Quartier' : 'Neighbourhood Mutual Aid',
            'target_organization' => $organisationVoisine,
            'other_organization' => $organisationVoisine,
            'current_cost' => '52.30',
            'budget_limit' => '50.00',
            'scenario_id' => 'demo',
            'referral_link' => '#apercu',
        ];

        // L'envoi charge les variables de base (`first_name`, `name`…) de
        // l'AUTEUR dans ces gabarits : l'apercu fait de meme.
        if (in_array($slug, EmailerService::GABARITS_OU_FIRST_NAME_DESIGNE_L_AUTEUR, true)) {
            $connues['first_name'] = $prenomAutre;
            $connues['name'] = $autre;
            $connues['full_name'] = $autre;
            $connues['email'] = 'alex.martin@example.com';
        }

        // Les messages d'entraide et prives passent le NOM DE FAMILLE seul en
        // `sender_name` (`NewMessageReceived::nomDeLExpediteur()`), d'ou
        // « Nouveau message de SLUCKI » : l'apercu le montre tel quel.
        if (in_array($slug, ['new_message', 'private_message_received'], true)) {
            $connues['sender_name'] = 'MARTIN';
        }

        $demo = [];

        foreach ($cles as $cle) {
            if (isset($connues[$cle])) {
                $demo[$cle] = $connues[$cle];

                continue;
            }

            $demo[$cle] = match (true) {
                str_ends_with($cle, '_url'), $cle === 'url' => '#apercu',
                default => $fr ? 'Exemple' : 'Example',
            };
        }

        return $demo;
    }
}
