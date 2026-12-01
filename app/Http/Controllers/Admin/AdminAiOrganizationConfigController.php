<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Support\Ai\OrganizationAiFeatureMap;
use Illuminate\View\View;

/**
 * TASK-1929 — page SuperAdmin « IA par Organization »
 * (`/admin/ai-config-organisation/{organization:slug}`, decision Q1).
 *
 * Correctif 1 : LECTURE SEULE. Sans slug, un selecteur d'Organization ; avec
 * un slug, l'etat de chaque fonction IA calcule par `OrganizationAiFeatureMap`,
 * qui interroge les autorites existantes. Aucune ecriture, aucune cle rendue.
 * Acces : groupe `admin` (SuperAdmin seulement, decision Q2).
 */
class AdminAiOrganizationConfigController extends Controller
{
    public function show(OrganizationAiFeatureMap $map, ?Organization $organization = null): View
    {
        $organizations = Organization::query()->orderBy('name')->get(['id', 'name', 'slug']);

        if ($organization === null) {
            return view('admin.ai-config-organisation.index', ['organizations' => $organizations]);
        }

        return view('admin.ai-config-organisation.show', [
            'organization' => $organization,
            'organizations' => $organizations,
            'map' => $map->forOrganization($organization),
        ]);
    }
}
