<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use App\Support\Email\HelpDigestBlocks;
use App\Support\Email\SystemEmailTemplateResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1883 (demande Cyril, 22/11) — « Newsletter » (Email&Messages) : la
 * newsletter des demandes et propositions d'aide, envoyee a la main quand on
 * veut (arbitrage n°3), par le circuit BulkEmailSend (Managed Queue).
 */
class AdminNewsletterController extends Controller
{
    /** Un second envoi dans ce delai demande une confirmation explicite. */
    public const DELAI_DOUBLON_JOURS = 6;

    public function __construct(private readonly BulkEmailSendService $envois) {}

    public function index(Request $request): View
    {
        // TASK-1939 point 2 — le modele choisi dans le menu (`?modele=`) ; inconnu : le defaut.
        $modele = array_key_exists((string) $request->query('modele'), BulkEmailSendService::NEWSLETTER_MODELES)
            ? (string) $request->query('modele')
            : BulkEmailSendService::NEWSLETTER_SLUG;
        $gabarit = app(SystemEmailTemplateResolver::class)->resolve($modele, null, 'fr');

        return view('admin.newsletter.index', [
            'modele' => $modele,
            'modeles' => BulkEmailSendService::NEWSLETTER_MODELES,
            'organizations' => Organization::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_default']),
            'gabarit' => $gabarit,
            // TASK-1923 C9 (demande Cyril, 01/12) — sous chaque nombre, la clé
            // de la section telle qu'elle est écrite dans le modèle.
            'cles' => HelpDigestBlocks::cles((string) $gabarit?->content_html),
            // TASK-1923 (demande Cyril, 01/12) — le bouton « Modifier le texte »
            // mene au modele de la langue de l'apercu.
            'gabaritEn' => app(SystemEmailTemplateResolver::class)->resolve($modele, null, 'en'),
            'historique' => BulkEmailSend::query()
                ->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)
                ->with(['organizations:id,name', 'creator:id,first_name,name'])
                ->latest()
                ->limit(10)
                ->get(),
            'dernier' => $this->dernierEnvoiRecent($modele)?->load('organizations:id,name'),
        ]);
    }

    /** Apercu reel : donnees de l'organisation choisie, nombres saisis, langue choisie. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->valider($request, apercu: true);
        $ids = $data['organization_ids'] ?? [];
        $org = $this->organisationDeLApercu($data);
        $exemple = $this->membreExemple($org, $data['locale']);
        $envoi = $this->envoiNonEnregistre($data);

        $rendu = $this->envois->newsletterPour($exemple, $envoi, apercu: true);

        return response()->json([
            'organization' => $org->name,
            // TASK-1923 — le debut reel de la periode pour l'organisation de l'apercu.
            'newcomers_since' => $data['newcomer_count'] > 0
                ? $this->envois->arrivesDepuis($envoi, $org)->timezone('Europe/Paris')->format('d/m/Y')
                : null,
            'subject' => $rendu['subject'] ?? null,
            'html' => $rendu['body'] ?? null,
            // TASK-1923 C10 — « Code simple » : le contenu, sans l'habillage.
            'simple' => $rendu['simple'] ?? null,
            'recipients' => $this->envois->newsletterRecipients($ids, $data['demand_count'], $data['offer_count'], $data['blog_count'], $data['event_count'], $data['newcomer_count'], $envoi)->count(),
        ]);
    }

    /**
     * TASK-1937 (demande Cyril, 07/12) — « Test sur un email donné » : la newsletter de l'aperçu
     * (meme organisation, memes reglages), objet prefixe « [TEST] », envoyee tout de suite aux
     * adresses saisies. Rien n'est enregistre comme envoi : le test ne devient pas la « derniere
     * newsletter » qui fixe la periode des nouveaux arrivants.
     */
    public function test(Request $request): RedirectResponse
    {
        $data = $this->valider($request);
        $adresses = $this->adressesDeTest((string) $request->input('test_emails', ''));
        $data['locale'] ??= 'fr';
        $org = $this->organisationDeLApercu($data);
        $envoi = $this->envoiNonEnregistre($data);

        foreach ($adresses as $adresse) {
            $membre = User::query()->where('email', $adresse)->first();
            $exemple = $this->membreExemple($org, $data['locale'], $adresse, $membre);
            $rendu = $this->envois->newsletterPour($exemple, $envoi, apercu: true);

            if ($rendu === null) {
                return back()->withInput()->with('error', 'Rien à montrer pour '.$org->name.' avec ces réglages : aucun test envoyé.');
            }

            Mail::html($rendu['body'], fn ($message) => $message->to($adresse)->subject('[TEST] '.$rendu['subject']));
        }

        Log::info('Newsletter : envoi de test.', ['admin_id' => $request->user()->id, 'organization_id' => $org->id, 'destinataires' => count($adresses)]);

        return back()->withInput()->with('success', 'Test envoyé à '.implode(', ', $adresses).' (exemple pour '.$org->name.').');
    }

    /** @return list<string> adresses separees par des virgules, valides, sans doublon, 10 au plus */
    private function adressesDeTest(string $saisie): array
    {
        $adresses = array_values(array_unique(array_filter(array_map(
            fn (string $a) => mb_strtolower(trim($a)),
            preg_split('/[,;\s]+/', $saisie) ?: [],
        ))));

        Validator::make(['test_emails' => $adresses], [
            'test_emails' => ['required', 'array', 'max:10'],
            'test_emails.*' => ['email:rfc'],
        ], [
            'test_emails.required' => 'Saisis au moins une adresse pour le test.',
            'test_emails.max' => 'Dix adresses au plus pour un test.',
            'test_emails.*.email' => 'Adresse invalide : :input.',
        ])->validate();

        return $adresses;
    }

    /** L'organisation montree par l'apercu : la premiere cochee, sinon celle par defaut. */
    private function organisationDeLApercu(array $data): Organization
    {
        $ids = $data['organization_ids'] ?? [];

        return Organization::query()->whereKey($data['preview_organization_id'] ?? ($ids[0] ?? null))->first()
            ?? Organization::query()->where('is_default', true)->first()
            ?? Organization::query()->where('is_active', true)->orderBy('name')->firstOrFail();
    }

    /** Un membre fictif de l'organisation ; pour un test, le prenom du membre qui a cette adresse. */
    private function membreExemple(Organization $org, string $locale, string $email = 'apercu@example.test', ?User $membre = null): User
    {
        $exemple = new User;

        return $exemple->forceFill([
            'id' => (string) Str::uuid(),
            'first_name' => $membre?->first_name ?: ($locale === 'en' ? 'Jordan' : 'Camille'),
            'name' => $membre?->name ?: ($locale === 'en' ? 'Smith' : 'Durand'),
            'email' => $email,
            'organization_id' => $org->id,
            'preferred_locale' => $locale,
        ])->setRelation('organization', $org);
    }

    /** L'envoi tel que regle dans le formulaire, sans l'enregistrer (apercu, test). */
    private function envoiNonEnregistre(array $data): BulkEmailSend
    {
        return new BulkEmailSend([
            'system_template_slug' => $data['system_template_slug'],
            'member_filter' => $data['member_filter'],
            'subject' => $data['subject'] ?? null,
            'signature' => $data['signature'] ?? null,
            'signature_tagline' => $data['signature_tagline'] ?? null,
            'include_header' => $data['include_header'],
            'app_download_url' => $data['app_download_url'] ?? null,
            'demand_count' => $data['demand_count'],
            'offer_count' => $data['offer_count'],
            'blog_count' => $data['blog_count'],
            'event_count' => $data['event_count'],
            'newcomer_count' => $data['newcomer_count'],
            'newcomer_since' => $data['newcomer_since'],
            'newcomer_full_names' => $data['newcomer_full_names'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->valider($request);

        if ($this->dernierEnvoiRecent($data['system_template_slug']) !== null && ! $request->boolean('confirm_repeat')) {
            return back()->withInput()->with('error', 'Une newsletter est déjà partie il y a moins de '.self::DELAI_DOUBLON_JOURS.' jours : cochez la confirmation pour envoyer quand même.');
        }

        $send = $this->envois->createNewsletterSend([
            'organization_ids' => $data['organization_ids'] ?? [],
            'system_template_slug' => $data['system_template_slug'],
            'member_filter' => $data['member_filter'],
            'subject' => $data['subject'] ?? null,
            'signature' => $data['signature'] ?? null,
            'signature_tagline' => $data['signature_tagline'] ?? null,
            'include_header' => $data['include_header'],
            'app_download_url' => $data['app_download_url'] ?? null,
            'demand_count' => $data['demand_count'],
            'offer_count' => $data['offer_count'],
            'blog_count' => $data['blog_count'],
            'event_count' => $data['event_count'],
            'newcomer_count' => $data['newcomer_count'],
            'newcomer_since' => $data['newcomer_since'],
            'newcomer_full_names' => $data['newcomer_full_names'],
        ], $request->user());

        return redirect()->route('admin.newsletter.show', $send);
    }

    public function show(BulkEmailSend $send): View
    {
        abort_unless($send->estNewsletter(), 404);

        return view('admin.newsletter.show', ['send' => $send->load('organizations:id,name'), 'progression' => $this->etat($send)]);
    }

    /** Met le lot suivant (50) en file ; appele en boucle par l'ecran de progression. */
    public function batch(BulkEmailSend $send): JsonResponse
    {
        abort_unless($send->estNewsletter(), 404);

        $this->envois->sendNextBatch($send, 50);

        return response()->json($this->etat($send->fresh()));
    }

    public function progress(BulkEmailSend $send): JsonResponse
    {
        abort_unless($send->estNewsletter(), 404);

        return response()->json($this->etat($send->fresh()));
    }

    /** @return array<string, int|bool> */
    private function etat(BulkEmailSend $send): array
    {
        // TASK-1924 L5 — le calcul vit dans le service : l'admin d'organisation le partage.
        return $this->envois->progressionNewsletter($send);
    }

    /** TASK-1939 — la derniere newsletter recente DE CE MODELE (google_play_info ne bloque pas l'entraide). */
    private function dernierEnvoiRecent(string $modele = BulkEmailSendService::NEWSLETTER_SLUG): ?BulkEmailSend
    {
        return BulkEmailSend::query()
            ->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)
            ->when(
                BulkEmailSendService::estNewsletterEntraide($modele),
                fn ($q) => $q->where(fn ($qq) => $qq->whereNull('system_template_slug')->orWhere('system_template_slug', BulkEmailSendService::NEWSLETTER_SLUG)),
                fn ($q) => $q->where('system_template_slug', $modele),
            )
            ->where('total_recipients', '>', 0)
            ->where('created_at', '>=', now()->subDays(self::DELAI_DOUBLON_JOURS))
            ->latest()
            ->first();
    }

    /** @return array{organization_ids?: list<string>, subject?: ?string, demand_count: int, offer_count: int, blog_count: int, event_count: int, newcomer_count: int, newcomer_since: string, newcomer_full_names: bool, locale?: string} */
    private function valider(Request $request, bool $apercu = false): array
    {
        $data = $request->validate([
            'scope' => ['required', 'in:all,selection'],
            'organization_ids' => ['array', 'required_if:scope,selection'],
            'organization_ids.*' => ['uuid', 'exists:organizations,id'],
            'subject' => ['nullable', 'string', 'max:255'],
            // TASK-1937 — signature propre a l'envoi ; vide = signature automatique.
            'signature' => ['nullable', 'string', 'max:255'],
            'signature_tagline' => ['nullable', 'string', 'max:255'],
            // TASK-1937 — case « Inclure l'en-tete » (en-tete de chaque organisation).
            'include_header' => ['nullable', 'boolean'],
            'demand_count' => ['required', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'offer_count' => ['required', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            // Demande Cyril (22/11) : derniers billets de blog, 0 = aucun.
            'blog_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            // TASK-1891 (demande Cyril, 23/11) : prochains evenements de l'agenda, 0 = aucun.
            'event_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            // TASK-1923 (cahier Newsletter-relances, §3) : nouveaux arrivants, 0 = aucun.
            'newcomer_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'newcomer_since' => ['nullable', Rule::in(BulkEmailSend::NEWCOMER_SINCES)],
            // TASK-1934 C1 : nom complet des arrivants (case a cocher).
            'newcomer_full_names' => ['nullable', 'boolean'],
            'locale' => [$apercu ? 'required' : 'nullable', 'in:fr,en'],
            'preview_organization_id' => ['nullable', 'uuid'],
            // TASK-1939 — le modele de newsletter, et pour google_play_info le public « Android ».
            'system_template_slug' => ['nullable', Rule::in(array_keys(BulkEmailSendService::NEWSLETTER_MODELES))],
            // TASK-1939 — lien du bouton « Installer l'application bêta » (vide : lien par defaut).
            'app_download_url' => ['nullable', 'url:https', 'max:500'],
            'devices' => ['nullable', 'array'],
            'devices.*' => ['string', Rule::in(BulkEmailSend::APPAREILS)],
        ]);

        $data['system_template_slug'] = (string) ($data['system_template_slug'] ?? BulkEmailSendService::NEWSLETTER_SLUG);
        // Aucun appareil coche : tous les membres.
        $data['member_filter'] = $data['system_template_slug'] === BulkEmailSendService::GOOGLE_PLAY_SLUG
            ? BulkEmailSend::filtreDesAppareils($data['devices'] ?? [])
            : BulkEmailSend::MEMBER_FILTER_ALL;

        // Le champ arrive pre-rempli avec l'objet FR du modele : inchange, il ne
        // s'impose pas aux membres anglophones, qui gardent l'objet EN.
        $objetFr = app(SystemEmailTemplateResolver::class)->resolve($data['system_template_slug'], null, 'fr')?->subject;
        if (blank($data['subject'] ?? null) || trim((string) $data['subject']) === trim((string) $objetFr)) {
            $data['subject'] = null;
        }

        if ($data['scope'] === 'all') {
            $data['organization_ids'] = [];
        }

        $data['demand_count'] = (int) $data['demand_count'];
        $data['offer_count'] = (int) $data['offer_count'];
        $data['blog_count'] = (int) ($data['blog_count'] ?? 0);
        $data['event_count'] = (int) ($data['event_count'] ?? 0);
        $data['newcomer_count'] = (int) ($data['newcomer_count'] ?? 0);
        $data['newcomer_since'] = (string) ($data['newcomer_since'] ?? BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER);
        $data['newcomer_full_names'] = (bool) ($data['newcomer_full_names'] ?? false);
        $data['include_header'] = (bool) ($data['include_header'] ?? false);

        return $data;
    }
}
