<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use App\Services\Dossiers\DossierSemanticSearchGate;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * TASK-1929 correctif 5 (decision Q5) — la recherche semantique des Dossiers
 * (RAG) passe en base : `organization_ai_settings.semantic_search_enabled`,
 * reglee sur la page « IA par Organization ».
 *
 * - `DOSSIER_SEMANTIC_SEARCH_ENABLED` reste le plafond de la plateforme :
 *   coupe, rien ne s'ouvre, et la case de la page est desactivee.
 * - Transition : la liste de l'environnement (`_ORGANIZATION_IDS` /
 *   `_SLUGS`) reste lue. Ouverte = liste env OU base.
 * - Toutes les surfaces passent par `DossierSemanticSearchGate` : la mesurer
 *   suffit, plus un temoin de bout en bout sur la page d'un Dossier.
 */
#[Group('ai')]
#[Group('sensitive')]
class TASK1929RechercheSemantiqueEnBaseTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.dossiers.semantic_search.enabled' => true,
            'ai.dossiers.semantic_search.organization_ids' => [],
            'ai.dossiers.semantic_search.organization_slugs' => [],
        ]);

        $this->org = Organization::factory()->create(['slug' => 'org-1929-c5', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');

        Http::preventStrayRequests();
    }

    private function reglage(bool $ouverte): OrganizationAiSetting
    {
        return OrganizationAiSetting::factory()->create([
            'organization_id' => $this->org->id,
            'semantic_search_enabled' => $ouverte,
        ]);
    }

    private function ouverte(?Organization $organization = null): bool
    {
        return app(DossierSemanticSearchGate::class)->isEnabledFor((string) ($organization ?? $this->org)->id);
    }

    private function page(): string
    {
        return $this->actingAs($this->superAdmin)
            ->get(route('admin.ai-config-organisation', $this->org))
            ->assertOk()
            ->getContent();
    }

    /** Le bloc RAG de la page, de son `<li>` au suivant. */
    private function blocRag(string $html): string
    {
        $this->assertSame(1, preg_match('#<li id="feature-rag".*?(?=<li id="feature-|</ul>\s*</section>)#s', $html, $m), 'bloc RAG absent');

        return $m[0];
    }

    private function url(): string
    {
        return route('admin.ai-config-organisation.semantic-search', $this->org);
    }

    // ------------------------------------------------------------------
    // La porte : plafond plateforme, puis liste env OU base
    // ------------------------------------------------------------------

    public function test_la_base_ouvre_une_organization_absente_de_la_liste(): void
    {
        $this->reglage(true);

        $this->assertTrue($this->ouverte());
        $this->assertFalse($this->ouverte(Organization::factory()->create()), 'une autre Organization reste fermee');
    }

    public function test_sans_liste_ni_base_la_recherche_reste_fermee(): void
    {
        $this->assertFalse($this->ouverte(), 'sans ligne de reglage');

        $this->reglage(false);
        $this->assertFalse($this->ouverte(), 'case decochee');
    }

    public function test_la_liste_de_l_environnement_reste_lue_pendant_la_transition(): void
    {
        $this->reglage(false);

        config(['ai.dossiers.semantic_search.organization_ids' => [(string) $this->org->id]]);
        $this->assertTrue($this->ouverte(), 'par identifiant');

        config(['ai.dossiers.semantic_search.organization_ids' => [], 'ai.dossiers.semantic_search.organization_slugs' => [$this->org->slug]]);
        $this->assertTrue($this->ouverte(), 'par slug');
    }

    public function test_le_plafond_de_la_plateforme_ferme_tout(): void
    {
        $this->reglage(true);
        config([
            'ai.dossiers.semantic_search.enabled' => false,
            'ai.dossiers.semantic_search.organization_ids' => [(string) $this->org->id],
        ]);

        $this->assertFalse($this->ouverte());
    }

    // ------------------------------------------------------------------
    // La page
    // ------------------------------------------------------------------

    public function test_le_superadmin_ouvre_et_ferme_la_recherche_depuis_la_page(): void
    {
        $this->reglage(false);

        $bloc = $this->blocRag($this->page());
        $this->assertStringContainsString(__('admin.ai_org_config.reason.rag_off_here'), $bloc);
        $this->assertMatchesRegularExpression('#<input type="checkbox" name="semantic_search_enabled" value="1"\s+data-ai-semantic-search-toggle#', $bloc, 'case decochee et active');

        $this->actingAs($this->superAdmin)->put($this->url(), ['semantic_search_enabled' => '1'])
            ->assertRedirect(route('admin.ai-config-organisation', $this->org).'#feature-rag')
            ->assertSessionHas('success', __('admin.ai_org_config.semantic_search_saved'));
        $this->assertTrue($this->ouverte());

        $bloc = $this->blocRag($this->page());
        $this->assertStringNotContainsString(__('admin.ai_org_config.reason.rag_off_here'), $bloc);
        $this->assertMatchesRegularExpression('#<input type="checkbox" name="semantic_search_enabled" value="1"\s+checked\s+data-ai-semantic-search-toggle#', $bloc, 'case cochee');

        $this->actingAs($this->superAdmin)->put($this->url(), ['semantic_search_enabled' => '0'])->assertRedirect();
        $this->assertFalse($this->ouverte());
    }

    public function test_plafond_coupe_la_case_est_desactivee_et_rien_n_est_ecrit(): void
    {
        $this->reglage(false);
        config(['ai.dossiers.semantic_search.enabled' => false]);

        $bloc = $this->blocRag($this->page());
        $this->assertStringContainsString('data-ai-semantic-search-platform-off', $bloc);
        $this->assertMatchesRegularExpression('#<input[^>]*disabled[^>]*data-ai-semantic-search-toggle#', $bloc, 'case desactivee');

        $this->actingAs($this->superAdmin)->put($this->url(), ['semantic_search_enabled' => '1'])
            ->assertRedirect(route('admin.ai-config-organisation', $this->org).'#feature-rag')
            ->assertSessionHas('error', __('admin.ai_org_config.semantic_search_platform_off'));

        $this->assertFalse((bool) OrganizationAiSetting::query()->where('organization_id', $this->org->id)->value('semantic_search_enabled'), 'rien n\'est ecrit');
    }

    public function test_sans_reglage_ia_rien_n_est_cree(): void
    {
        $this->assertStringContainsString('data-ai-semantic-search-requires-socle', $this->blocRag($this->page()));

        $this->actingAs($this->superAdmin)->put($this->url(), ['semantic_search_enabled' => '1'])
            ->assertRedirect()
            ->assertSessionHas('error', __('admin.ai_org_config.feature_requires_socle'));

        $this->assertSame(0, OrganizationAiSetting::query()->where('organization_id', $this->org->id)->count());
    }

    public function test_la_page_signale_l_ouverture_par_la_liste_de_l_environnement(): void
    {
        $this->reglage(false);
        config(['ai.dossiers.semantic_search.organization_slugs' => [$this->org->slug]]);

        $bloc = $this->blocRag($this->page());
        $this->assertStringContainsString('data-ai-semantic-search-listed-by-env', $bloc);
        $this->assertStringNotContainsString(__('admin.ai_org_config.reason.rag_off_here'), $bloc, 'ouverte par la liste : pas « non ouverte »');
    }

    public function test_reserve_au_superadmin(): void
    {
        $this->reglage(false);
        $orgAdmin = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $orgAdmin->id]);

        $this->actingAs($orgAdmin)->put($this->url(), ['semantic_search_enabled' => '1'])->assertForbidden();

        $this->assertFalse($this->ouverte());
    }

    // ------------------------------------------------------------------
    // Temoin de bout en bout : la page d'un Dossier
    // ------------------------------------------------------------------

    public function test_interroger_ce_dossier_suit_la_case_de_la_page(): void
    {
        $membre = User::factory()->complete()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $loop = (new LoopService)->createLoop($membre, 'Boucle T1929 C5');
        $dossier = Dossier::query()->where('loop_id', $loop->id)->firstOrFail();
        $url = route('organization.dossiers.show', ['organization' => $this->org->slug, 'dossier' => $dossier]);
        $reglage = $this->reglage(false);

        $fermee = $this->actingAs($membre)->get($url)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-dossier-answer', $fermee);

        $reglage->update(['semantic_search_enabled' => true]);

        $ouverte = $this->actingAs($membre)->get($url)->assertOk()->getContent();
        $this->assertStringContainsString('data-dossier-answer', $ouverte);
    }
}
