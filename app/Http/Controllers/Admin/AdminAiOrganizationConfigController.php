<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Ai\SaveOrganizationAiSocle;
use App\Ai\ProviderResolver;
use App\Http\Controllers\Controller;
use App\Models\BlogAiConfig;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Services\Ai\AiRerankSettings;
use App\Services\Dossiers\DossierSemanticSearchGate;
use App\Services\GuestShell\GuestShellPolicyService;
use App\Support\Ai\OrganizationAiFeatureMap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TASK-1929 — page SuperAdmin « IA par Organization »
 * (`/admin/ai-config-organisation/{organization:slug}`, decision Q1).
 *
 * Correctif 1 : sans slug, un selecteur d'Organization ; avec un slug, l'etat
 * de chaque fonction IA calcule par `OrganizationAiFeatureMap`, qui interroge
 * les autorites existantes. Aucune cle rendue.
 *
 * Correctif 2 : les reglages SuperAdmin s'ecrivent ici (un seul formulaire par
 * reglage, decision Q9). Chaque ecriture passe par la logique existante :
 * `SaveOrganizationAiSocle` (extraite d'OrgAdminController), la colonne
 * `ai_profiles_enabled` (TASK-1693), `AiRerankSettings::updateOrganization`
 * (TASK-1563, trace). Blog, assistant et Shell Welcome postent vers leurs
 * routes `admin.ai-config.*`, qui reviennent ici.
 *
 * Acces : groupe `admin` (SuperAdmin seulement, decision Q2).
 */
class AdminAiOrganizationConfigController extends Controller
{
    public function show(OrganizationAiFeatureMap $map, AiRerankSettings $rerank, GuestShellPolicyService $guestShell, DossierSemanticSearchGate $semanticSearch, ?Organization $organization = null): View
    {
        $organizations = Organization::query()->orderBy('name')->get(['id', 'name', 'slug']);

        if ($organization === null) {
            return view('admin.ai-config-organisation.index', ['organizations' => $organizations]);
        }

        return view('admin.ai-config-organisation.show', [
            'organization' => $organization,
            'organizations' => $organizations,
            'map' => $map->forOrganization($organization),
            // Les valeurs courantes des formulaires, lues sans rien creer
            // (`readForOrganization`, `state()` rend une politique non
            // sauvegardee). Jamais la cle : le formulaire du socle ne la
            // relit pas.
            'forms' => [
                'setting' => OrganizationAiSetting::query()->where('organization_id', $organization->id)->first(),
                'providers' => ProviderResolver::ALLOWED_PROVIDERS,
                'defaultModel' => SaveOrganizationAiSocle::defaultModel(),
                'blog' => BlogAiConfig::readForOrganization((string) $organization->id),
                'guestShellState' => $guestShell->state($organization),
                'rerankEnabled' => $rerank->organizationEnabled((string) $organization->id),
                'rerankCanBeEnabled' => $rerank->canBeEnabledFor($organization),
                'rerankPlatformEnabled' => $rerank->platformEnabled(),
                'rerankLastChange' => $rerank->lastChange($organization),
                // TASK-1929 correctif 5 : la case RAG, son plafond et la liste
                // env encore lue pendant la transition.
                'semanticSearchPlatformEnabled' => $semanticSearch->platformEnabled(),
                'semanticSearchListedByEnv' => $semanticSearch->listedByEnvironment((string) $organization->id),
            ],
        ]);
    }

    public function updateSocle(Request $request, Organization $organization, SaveOrganizationAiSocle $socle): RedirectResponse
    {
        $socle->saveSocle($organization, $request->validate(SaveOrganizationAiSocle::socleRules()));

        return $this->back($organization, 'socle', __('admin.organization_ai_saved'));
    }

    public function updateCredentialMode(Request $request, Organization $organization, SaveOrganizationAiSocle $socle): RedirectResponse
    {
        $data = $request->validate(SaveOrganizationAiSocle::credentialModeRules());
        $socle->saveCredentialMode($organization, $data['credential_management_mode']);

        return $this->back($organization, 'socle', __('admin.organization_ai_credential_mode_saved'));
    }

    public function updateProfiles(Request $request, Organization $organization): RedirectResponse
    {
        $data = $request->validate(['ai_profiles_enabled' => ['required', 'boolean']]);
        $organization->update(['ai_profiles_enabled' => $data['ai_profiles_enabled']]);

        return $this->back($organization, 'feature-profile_agent', __('admin.ai_profile_toggle_saved'));
    }

    public function updateRerank(Request $request, Organization $organization, AiRerankSettings $rerank): RedirectResponse
    {
        $data = $request->validate(['rerank_enabled' => ['required', 'boolean']]);

        // Sans reglage IA, rien a autoriser : le service refuse sans rien
        // ecrire (TASK-1563), et l'ecran le dit. Le service rend aussi `null`
        // quand rien ne change : ce n'est pas une erreur, d'ou la question
        // posee AVANT, a la meme autorite.
        if (! $rerank->canBeEnabledFor($organization)) {
            return redirect()->to(route('admin.ai-config-organisation', $organization).'#feature-rerank')
                ->with('error', __('admin.organization_rerank_requires_ai_config'));
        }

        $rerank->updateOrganization($organization, (bool) $data['rerank_enabled'], $request->user());

        return $this->back($organization, 'feature-rerank', __('admin.ai_org_config.rerank_saved'));
    }

    /**
     * TASK-1929 correctif 4 — couper ou rallumer UNE fonction de `AiFeature`
     * pour cette Organization (liste de refus `disabled_ai_features`). La
     * route ne laisse passer que les cles connues.
     */
    public function updateFeature(Request $request, Organization $organization, string $feature): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $setting = OrganizationAiSetting::query()->where('organization_id', $organization->id)->first();

        // Sans reglage IA, rien a couper : tout est deja refuse par le socle.
        // L'ecran le dit, comme pour le rerank, plutot que de creer une ligne.
        if ($setting === null) {
            return redirect()->to(route('admin.ai-config-organisation', $organization).'#feature-'.$feature)
                ->with('error', __('admin.ai_org_config.feature_requires_socle'));
        }

        $refused = array_values(array_diff((array) ($setting->disabled_ai_features ?? []), [$feature]));

        if (! (bool) $data['enabled']) {
            $refused[] = $feature;
        }

        $setting->disabled_ai_features = $refused === [] ? null : $refused;
        $setting->save();

        return $this->back($organization, 'feature-'.$feature, __('admin.ai_org_config.feature_saved'));
    }

    /**
     * TASK-1929 correctif 5 (decision Q5) — ouvrir ou fermer la recherche
     * semantique des Dossiers (RAG) pour cette Organization. Plafond de la
     * plateforme coupe ou aucune ligne de reglage : rien n'est ecrit, l'ecran
     * le dit.
     */
    public function updateSemanticSearch(Request $request, Organization $organization, DossierSemanticSearchGate $semanticSearch): RedirectResponse
    {
        $data = $request->validate(['semantic_search_enabled' => ['required', 'boolean']]);
        $refus = fn (string $message): RedirectResponse => redirect()
            ->to(route('admin.ai-config-organisation', $organization).'#feature-rag')
            ->with('error', $message);

        if (! $semanticSearch->platformEnabled()) {
            return $refus(__('admin.ai_org_config.semantic_search_platform_off'));
        }

        $setting = OrganizationAiSetting::query()->where('organization_id', $organization->id)->first();

        if ($setting === null) {
            return $refus(__('admin.ai_org_config.feature_requires_socle'));
        }

        $setting->semantic_search_enabled = (bool) $data['semantic_search_enabled'];
        $setting->save();

        return $this->back($organization, 'feature-rag', __('admin.ai_org_config.semantic_search_saved'));
    }

    private function back(Organization $organization, string $anchor, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.ai-config-organisation', $organization).'#'.$anchor)
            ->with('success', $message);
    }
}
