<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\BulkEmailSendService;
use App\Support\Email\HelpDigestBlocks;
use App\Support\Email\SystemEmailTemplateResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1924 L5 (demande Cyril, 01/12) — la newsletter d'une organisation,
 * depuis son admin, avec SON modele.
 *
 * - Destinataires : les membres de l'Organization de l'URL, jamais d'autres
 *   (`organization_ids` n'est jamais lu dans la requete).
 * - Modele : la surcharge `weekly_help_digest` de l'Organization (FR et EN),
 *   creee a la demande comme copie du modele commun, puis modifiable ici.
 *   Tant qu'elle n'existe pas, ou si elle est desactivee, le modele commun.
 * - Un envoi ne se suit que dans l'Organization qui l'a fait (404 ailleurs).
 *
 * Meme service et memes blocs que /admin/newsletter (TASK-1883, TASK-1923).
 */
class OrgNewsletterController extends Controller
{
    public const LANGUES = ['fr', 'en'];

    public function __construct(
        private readonly BulkEmailSendService $envois,
        private readonly SystemEmailTemplateResolver $modeles,
    ) {}

    public function index(Organization $organization): View
    {
        $gabarit = $this->gabarit($organization, 'fr');

        return view('admin.org.newsletter.index', [
            'organization' => $organization,
            'gabarit' => $gabarit,
            'cles' => HelpDigestBlocks::cles((string) $gabarit?->content_html),
            'propres' => $this->propres($organization)->get()->keyBy('locale'),
            'historique' => $this->sesEnvois($organization)->with('creator:id,first_name,name')->latest()->limit(10)->get(),
            'dernier' => $this->dernierEnvoiRecent($organization),
        ]);
    }

    /** Apercu reel : donnees de l'organisation, nombres saisis, langue choisie, SON modele. */
    public function preview(Request $request, Organization $organization): JsonResponse
    {
        $data = $this->valider($request, $organization, apercu: true);

        $exemple = new User;
        $exemple->forceFill([
            'id' => (string) Str::uuid(),
            'first_name' => $data['locale'] === 'en' ? 'Jordan' : 'Camille',
            'name' => $data['locale'] === 'en' ? 'Smith' : 'Durand',
            'email' => 'apercu@example.test',
            'organization_id' => $organization->id,
            'preferred_locale' => $data['locale'],
        ])->setRelation('organization', $organization);

        $envoi = new BulkEmailSend([
            'organization_id' => $organization->id,
            'organization_template' => true,
            'system_template_slug' => BulkEmailSendService::NEWSLETTER_SLUG,
            ...array_intersect_key($data, array_flip(['subject', 'demand_count', 'offer_count', 'blog_count', 'event_count', 'newcomer_count', 'newcomer_since'])),
        ]);

        $rendu = $this->envois->newsletterPour($exemple, $envoi, apercu: true);

        return response()->json([
            'organization' => $organization->name,
            'newcomers_since' => $data['newcomer_count'] > 0
                ? $this->envois->arrivesDepuis($envoi, $organization)->timezone('Europe/Paris')->format('d/m/Y')
                : null,
            'subject' => $rendu['subject'] ?? null,
            'html' => $rendu['body'] ?? null,
            'simple' => $rendu['simple'] ?? null,
            'recipients' => $this->envois->newsletterRecipients([$organization->id], $data['demand_count'], $data['offer_count'], $data['blog_count'], $data['event_count'], $data['newcomer_count'], $envoi)->count(),
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $data = $this->valider($request, $organization);

        if ($this->dernierEnvoiRecent($organization) !== null && ! $request->boolean('confirm_repeat')) {
            return back()->withInput()->with('error', __('org_email.newsletter_repeat_error', ['days' => AdminNewsletterController::DELAI_DOUBLON_JOURS]));
        }

        $send = $this->envois->createNewsletterSend([
            ...array_intersect_key($data, array_flip(['subject', 'demand_count', 'offer_count', 'blog_count', 'event_count', 'newcomer_count', 'newcomer_since'])),
            'organization_ids' => [$organization->id],
            'organization_template' => true,
        ], $request->user());

        return redirect()->route('organization.admin.newsletter.show', ['organization' => $organization->slug, 'send' => $send->id]);
    }

    public function show(Organization $organization, string $send): View
    {
        $envoi = $this->sonEnvoi($organization, $send);

        return view('admin.org.newsletter.show', [
            'organization' => $organization,
            'send' => $envoi,
            'progression' => $this->envois->progressionNewsletter($envoi),
        ]);
    }

    /** Met le lot suivant (50) en file ; appele en boucle par l'ecran de progression. */
    public function batch(Organization $organization, string $send): JsonResponse
    {
        $envoi = $this->sonEnvoi($organization, $send);

        $this->envois->sendNextBatch($envoi, 50);

        return response()->json($this->envois->progressionNewsletter($envoi->fresh()));
    }

    public function progress(Organization $organization, string $send): JsonResponse
    {
        return response()->json($this->envois->progressionNewsletter($this->sonEnvoi($organization, $send)));
    }

    /**
     * Cree le modele de l'organisation : une copie, FR et EN, du modele
     * commun, ACTIVE d'emblee — elle est identique au texte deja envoye, et
     * rien ne part sans que l'administrateur ait vu l'apercu. Rejoue : rien
     * n'est ecrase.
     */
    public function createTemplate(Organization $organization): RedirectResponse
    {
        foreach (self::LANGUES as $langue) {
            $commun = SystemEmailTemplate::query()->whereNull('organization_id')
                ->where('slug', BulkEmailSendService::NEWSLETTER_SLUG)->where('locale', $langue)->first();

            if ($commun === null) {
                continue;
            }

            SystemEmailTemplate::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'slug' => $commun->slug, 'locale' => $langue],
                [
                    'name' => $commun->name,
                    'subject' => $commun->subject,
                    'content_html' => $commun->content_html,
                    'variables' => $commun->variables,
                    'enabled' => true,
                ],
            );
        }

        return redirect()->route('organization.admin.newsletter', ['organization' => $organization->slug])
            ->with('success', __('org_email.newsletter_template_created'));
    }

    public function editTemplate(Organization $organization, string $locale): View
    {
        return view('admin.org.newsletter.template', [
            'organization' => $organization,
            'modele' => $this->propres($organization)->where('locale', $locale)->firstOrFail(),
            'locale' => $locale,
        ]);
    }

    public function updateTemplate(Request $request, Organization $organization, string $locale): RedirectResponse
    {
        $modele = $this->propres($organization)->where('locale', $locale)->firstOrFail();

        $valide = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'content_html' => ['required', 'string'],
        ]);

        // Un <textarea> envoie des fins de ligne `\r\n` : sans les ramener a
        // `\n`, un texte inchange differerait du modele commun, et les reprises
        // « a egalite stricte » des migrations ne le reconnaitraient plus
        // (mesure en recette, 01/12 : 659 octets contre 651).
        $modele->update([
            'subject' => str_replace("\r\n", "\n", $valide['subject']),
            'content_html' => str_replace("\r\n", "\n", $valide['content_html']),
            'enabled' => $request->boolean('enabled'),
        ]);

        return redirect()->route('organization.admin.newsletter', ['organization' => $organization->slug])
            ->with('success', __('org_email.newsletter_template_saved'));
    }

    /** Le modele qui partira : celui de l'organisation s'il est actif, le commun sinon. */
    private function gabarit(Organization $organization, string $langue): ?SystemEmailTemplate
    {
        return $this->modeles->resolve(BulkEmailSendService::NEWSLETTER_SLUG, $organization->id, $langue);
    }

    private function propres(Organization $organization)
    {
        return SystemEmailTemplate::query()
            ->where('organization_id', $organization->id)
            ->where('slug', BulkEmailSendService::NEWSLETTER_SLUG)
            ->whereIn('locale', self::LANGUES)
            ->orderBy('locale', 'desc');
    }

    private function sesEnvois(Organization $organization)
    {
        return BulkEmailSend::query()
            ->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)
            ->where('organization_template', true)
            ->where('organization_id', $organization->id);
    }

    private function sonEnvoi(Organization $organization, string $id): BulkEmailSend
    {
        abort_unless(Str::isUuid($id), 404);

        return $this->sesEnvois($organization)->whereKey($id)->firstOrFail();
    }

    /**
     * Une newsletter partie vers des membres de l'organisation il y a moins
     * de six jours — la sienne ou celle du SuperAdmin : un membre ne doit
     * pas en recevoir deux dans la semaine sans que ce soit voulu.
     */
    private function dernierEnvoiRecent(Organization $organization): ?BulkEmailSend
    {
        return BulkEmailSend::query()
            ->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)
            ->where('total_recipients', '>', 0)
            ->where('created_at', '>=', now()->subDays(AdminNewsletterController::DELAI_DOUBLON_JOURS))
            ->whereHas('recipients', fn ($q) => $q->whereIn('user_id', User::query()->select('id')->where('organization_id', $organization->id)))
            ->latest()
            ->first();
    }

    /** @return array{subject: ?string, demand_count: int, offer_count: int, blog_count: int, event_count: int, newcomer_count: int, newcomer_since: string, locale?: string} */
    private function valider(Request $request, Organization $organization, bool $apercu = false): array
    {
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:255'],
            'demand_count' => ['required', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'offer_count' => ['required', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'blog_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'event_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'newcomer_count' => ['nullable', 'integer', 'min:0', 'max:'.HelpDigestBlocks::MAX],
            'newcomer_since' => ['nullable', Rule::in(BulkEmailSend::NEWCOMER_SINCES)],
            'locale' => [$apercu ? 'required' : 'nullable', 'in:fr,en'],
        ]);

        // Inchange, l'objet FR du modele ne s'impose pas aux membres anglophones.
        $objetFr = $this->gabarit($organization, 'fr')?->subject;
        if (blank($data['subject'] ?? null) || trim((string) $data['subject']) === trim((string) $objetFr)) {
            $data['subject'] = null;
        }

        foreach (['demand_count', 'offer_count', 'blog_count', 'event_count', 'newcomer_count'] as $nombre) {
            $data[$nombre] = (int) ($data[$nombre] ?? 0);
        }
        $data['newcomer_since'] = (string) ($data['newcomer_since'] ?? BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER);

        return $data;
    }
}
