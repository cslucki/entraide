<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailHeader;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TASK-1937 etape 2 (demande Cyril, 07/12) — Email&Messages > « En-tete email » : l'en-tete HTML
 * de chaque Organization, que la newsletter pose en haut quand l'envoi le demande.
 *
 * Reserve au SuperAdmin (groupe `admin`). Le HTML est celui d'un email : il n'est jamais rendu dans
 * l'ecran d'administration hors d'un `iframe` en `sandbox` (aucun script).
 */
class AdminEmailHeadersController extends Controller
{
    public function index(): View
    {
        $organisations = Organization::query()->orderBy('name')->get(['id', 'name', 'slug']);
        $enTetes = EmailHeader::query()->get()->keyBy('organization_id');

        return view('admin.email-headers.index', compact('organisations', 'enTetes'));
    }

    /**
     * `{organisation}` et non `{organization}` : `ResolveOrganization` lit ce dernier et ferait de
     * l'Organization editee l'Organization COURANTE de l'ecran d'administration (theme, titre...).
     */
    public function edit(Organization $organisation): View
    {
        $organization = $organisation;
        $enTete = EmailHeader::query()->where('organization_id', $organization->id)->first();

        return view('admin.email-headers.edit', compact('organization', 'enTete'));
    }

    /** Vide : l'en-tete est retiree (la newsletter garde alors l'habillage standard). */
    public function update(Request $request, Organization $organisation): RedirectResponse
    {
        $organization = $organisation;
        $html = trim((string) $request->validate(['html' => ['nullable', 'string', 'max:20000']])['html']);

        if ($html === '') {
            EmailHeader::query()->where('organization_id', $organization->id)->delete();

            return redirect()->route('admin.email-headers')->with('success', __('admin.email_header_removed', ['name' => $organization->name]));
        }

        EmailHeader::query()->updateOrCreate(['organization_id' => $organization->id], ['html' => $html]);

        return redirect()->route('admin.email-headers')->with('success', __('admin.email_header_saved', ['name' => $organization->name]));
    }
}
