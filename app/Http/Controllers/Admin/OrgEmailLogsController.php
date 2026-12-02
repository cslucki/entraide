<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * TASK-1924 L3 (demande Cyril, 01/12) — « Emails envoyés » de l'admin
 * d'organisation, la version bornee de /admin/email-logs.
 *
 * Toute lecture passe par `email_logs.organization_id` = l'Organization de
 * l'URL : une ligne d'ailleurs est un 404, jamais un 403 qui dirait qu'elle
 * existe.
 *
 * Le CONTENU d'un email n'est montre que pour les envois rediges par un
 * administrateur (`SOURCES_LISIBLES`). Les autres — reinitialisation de mot
 * de passe, verification d'adresse, invitations… — portent un lien personnel
 * qui ouvrirait le compte du destinataire : les montrer a l'admin d'une
 * Organization lui donnerait les comptes de ses membres, celui du SuperAdmin
 * compris quand il en est membre. Liste blanche et non liste noire : une
 * source nouvelle reste masquee tant qu'on ne l'a pas examinee.
 */
class OrgEmailLogsController extends Controller
{
    // TASK-1925 R4 — `relance` : comme la newsletter, aucun lien personnel
    // hors celui, signe, de desinscription des relances.
    public const SOURCES_LISIBLES = ['newsletter', 'bulk-email', 'emailer', 'crm', 'relance'];

    public function index(Request $request, Organization $organization): View
    {
        $status = in_array($request->input('status'), ['sent', 'failed', 'ambiguous'], true) ? (string) $request->input('status') : null;
        $search = $request->filled('search') ? (string) $request->input('search') : null;
        $source = $request->filled('source') ? (string) $request->input('source') : null;

        $base = fn () => EmailLog::query()->where('organization_id', $organization->id);

        $logs = $base()
            ->with(['template:id,name', 'user:id,name,first_name'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($source, fn ($q) => $q->where('data->source', $source))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('to_email', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%")))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $stats = [
            'total' => $base()->count(),
            'sent' => $base()->where('status', 'sent')->count(),
            'failed' => $base()->where('status', 'failed')->count(),
        ];

        return view('admin.org.email-logs.index', compact('organization', 'logs', 'stats', 'status', 'search', 'source'));
    }

    public function show(Organization $organization, string $emailLog): View
    {
        abort_unless(Str::isUuid($emailLog), 404);

        $log = EmailLog::query()
            ->where('organization_id', $organization->id)
            ->whereKey($emailLog)
            ->with(['template:id,name', 'user:id,name,first_name'])
            ->firstOrFail();

        return view('admin.org.email-logs.show', [
            'organization' => $organization,
            'emailLog' => $log,
            'contenuLisible' => self::contenuLisible($log),
        ]);
    }

    public static function contenuLisible(EmailLog $log): bool
    {
        return in_array($log->data['source'] ?? null, self::SOURCES_LISIBLES, true);
    }
}
