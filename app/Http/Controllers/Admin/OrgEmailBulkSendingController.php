<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BulkEmailSend;
use App\Models\EmailTemplate;
use App\Models\Organization;
use App\Services\BulkEmailSendService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1924 L4 (demande Cyril, 01/12) — « Envoi emails » de l'admin
 * d'organisation, la version bornee de /admin/email-bulksending.
 *
 * - La cible est TOUJOURS l'Organization de l'URL : `organization_id` n'est
 *   jamais lu dans la requete, il est pose ici.
 * - Les modeles sont les SIENS (`email_templates.organization_id`), ceux de
 *   « Modeles email » ; jamais un modele global ni celui d'une autre.
 * - Un envoi se suit et se poursuit seulement s'il vise cette Organization
 *   et lui seule (404 sinon). Les newsletters ont leur propre ecran.
 *
 * Service, vues et contrat de formulaire sont ceux de l'ecran SuperAdmin.
 */
class OrgEmailBulkSendingController extends Controller
{
    public function __construct(private readonly BulkEmailSendService $service) {}

    public function index(Organization $organization): View
    {
        return view('admin.org.email-bulksending.create', [
            'organization' => $organization,
            'ecran' => $this->ecran($organization),
            'templates' => $this->modeles($organization)->orderBy('name')->get(['id', 'name', 'slug', 'subject', 'content_html']),
            'inProgress' => $this->envois($organization)
                ->whereIn('status', [BulkEmailSend::STATUS_DRAFT, BulkEmailSend::STATUS_SENDING])
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }

    public function preview(Request $request, Organization $organization): View
    {
        $validated = $this->validatePayload($request, $organization);
        $count = $this->service->countRecipients($organization->id, $validated['member_filter']);

        $template = $validated['content_source'] === BulkEmailSend::CONTENT_SOURCE_TEMPLATE
            ? $this->modeles($organization)->whereKey($validated['email_template_id'])->first()
            : null;

        // Meme navigation d'apercu que l'ecran SuperAdmin : un vrai membre sert d'exemple.
        $previewIndex = $count > 0 ? max(0, min($request->integer('preview_index'), $count - 1)) : 0;
        $previewUser = $this->service->resolveRecipients($organization->id, $validated['member_filter'])
            ->with('organization')
            ->skip($previewIndex)
            ->first();

        return view('admin.org.email-bulksending.confirm', [
            'organization' => $organization,
            'ecran' => $this->ecran($organization),
            'count' => $count,
            'validated' => $validated,
            'template' => $template,
            'previewUser' => $previewUser,
            'preview' => $previewUser ? $this->service->previewFor($validated, $template, $previewUser) : null,
            'previewIndex' => $previewIndex,
        ]);
    }

    public function store(Request $request, Organization $organization): RedirectResponse
    {
        $validated = $this->validatePayload($request, $organization);

        $send = $this->service->createSend($validated, $request->user());

        if ($send->total_recipients === 0) {
            return redirect()->route('organization.admin.email-bulksending', ['organization' => $organization->slug])
                ->withErrors(['member_filter' => __('admin.bulk_email_no_recipients')]);
        }

        return redirect()->route('organization.admin.email-bulksending.show', ['organization' => $organization->slug, 'bulkEmailSend' => $send->id]);
    }

    public function show(Organization $organization, string $bulkEmailSend): View
    {
        $send = $this->envoi($organization, $bulkEmailSend);
        $send->loadCount([
            'recipients as pending_count' => fn ($q) => $q->where('status', 'pending'),
            'recipients as ambiguous_count' => fn ($q) => $q->where('status', 'ambiguous'),
        ]);

        return view('admin.org.email-bulksending.show', [
            'organization' => $organization,
            'ecran' => $this->ecran($organization),
            'send' => $send,
        ]);
    }

    public function sendBatch(Organization $organization, string $bulkEmailSend): RedirectResponse
    {
        $send = $this->envoi($organization, $bulkEmailSend);

        $tally = $this->service->sendNextBatch($send, 50);

        return redirect()->route('organization.admin.email-bulksending.show', ['organization' => $organization->slug, 'bulkEmailSend' => $send->id])
            ->with('success', __('admin.bulk_email_batch_result', [
                'queued' => $tally['queued'],
                'remaining' => $tally['remaining'],
            ]));
    }

    private function modeles(Organization $organization)
    {
        return EmailTemplate::query()->where('organization_id', $organization->id);
    }

    private function envois(Organization $organization)
    {
        return BulkEmailSend::query()
            ->where('organization_id', $organization->id)
            ->whereIn('content_source', [BulkEmailSend::CONTENT_SOURCE_CUSTOM, BulkEmailSend::CONTENT_SOURCE_TEMPLATE]);
    }

    private function envoi(Organization $organization, string $id): BulkEmailSend
    {
        abort_unless(Str::isUuid($id), 404);

        return $this->envois($organization)->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function ecran(Organization $organization): array
    {
        $slug = $organization->slug;

        return [
            'index' => route('organization.admin.email-bulksending', ['organization' => $slug]),
            'preview' => route('organization.admin.email-bulksending.preview', ['organization' => $slug]),
            'store' => route('organization.admin.email-bulksending.store', ['organization' => $slug]),
            'show' => fn (BulkEmailSend $send) => route('organization.admin.email-bulksending.show', ['organization' => $slug, 'bulkEmailSend' => $send->id]),
            'batch' => fn (BulkEmailSend $send) => route('organization.admin.email-bulksending.batch', ['organization' => $slug, 'bulkEmailSend' => $send->id]),
            'logs' => route('organization.admin.email-logs', ['organization' => $slug, 'source' => 'bulk-email']),
            'organization' => $organization,
        ];
    }

    /**
     * Le contrat de l'ecran SuperAdmin, sans `organization_id` : la cible est
     * posee ici, depuis l'URL.
     *
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, Organization $organization): array
    {
        $validated = $request->validate([
            'member_filter' => ['required', Rule::in(BulkEmailSend::MEMBER_FILTERS)],
            'content_source' => ['required', Rule::in([BulkEmailSend::CONTENT_SOURCE_CUSTOM, BulkEmailSend::CONTENT_SOURCE_TEMPLATE])],
            'email_template_id' => [
                'required_if:content_source,'.BulkEmailSend::CONTENT_SOURCE_TEMPLATE, 'nullable', 'uuid',
                Rule::exists('email_templates', 'id')->where('organization_id', $organization->id),
            ],
            'subject' => ['required_if:content_source,'.BulkEmailSend::CONTENT_SOURCE_CUSTOM, 'nullable', 'string', 'max:255'],
            'content_format' => ['required_if:content_source,'.BulkEmailSend::CONTENT_SOURCE_CUSTOM, 'nullable', Rule::in(BulkEmailSend::CONTENT_FORMATS)],
            'content_raw' => ['required_if:content_source,'.BulkEmailSend::CONTENT_SOURCE_CUSTOM, 'nullable', 'string'],
        ]);

        return ['organization_id' => $organization->id, ...$validated];
    }
}
