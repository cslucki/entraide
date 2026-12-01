<?php

namespace Tests\Feature;

use App\Ai\ProviderResolver;
use App\Models\BlogAiConfig;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-1929 correctif 1 — page SuperAdmin « IA par Organization », en lecture
 * seule. L'etat de chaque fonction est DEMANDE aux autorites existantes ; le
 * test pose une situation et lit le verdict affiche (`data-ai-org-config-*`),
 * il ne recalcule pas la regle.
 */
class TASK1929PageIaParOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'asso-test', 'name' => 'Asso test', 'is_active' => true]);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);

        // Environnement explicite : l'etat des fonctions ne doit pas dependre du .env local.
        config([
            'ai.clarify.enabled' => true,
            'ai.chatloop.enabled' => true,
            'ai.fab.enabled' => true,
            'ai.shell.enabled' => true,
            'ai.dossiers.semantic_search.enabled' => true,
            'ai.dossiers.semantic_search.organization_ids' => [],
            'ai.dossiers.semantic_search.organization_slugs' => [],
        ]);
    }

    private function page(): string
    {
        return $this->actingAs($this->superAdmin)
            ->get(route('admin.ai-config-organisation', $this->org))
            ->assertOk()
            ->getContent();
    }

    private function statut(string $html, string $fonction): ?string
    {
        return preg_match('/data-ai-org-config-feature="'.preg_quote($fonction, '/').'" data-ai-org-config-status="([a-z_]+)"/', $html, $m) ? $m[1] : null;
    }

    public function test_reservee_au_superadmin(): void
    {
        $membre = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);

        $this->get(route('admin.ai-config-organisation', $this->org))->assertRedirectToRoute('login');
        $this->actingAs($membre)->get(route('admin.ai-config-organisation', $this->org))->assertForbidden();
        $this->actingAs($membre)->get(route('admin.ai-config-organisation'))->assertForbidden();

        $this->actingAs($this->superAdmin)->get(route('admin.ai-config-organisation'))
            ->assertOk()
            ->assertSee('data-ai-org-config-choice="asso-test"', false);
    }

    public function test_socle_coupe_nomme_la_raison_et_coupe_les_fonctions(): void
    {
        OrganizationAiSetting::factory()->disabled()->create(['organization_id' => $this->org->id]);

        $html = $this->page();

        $this->assertStringContainsString('data-ai-org-config-socle-available="0"', $html);
        $this->assertStringContainsString('data-ai-org-config-socle-reason="'.ProviderResolver::UNAVAILABLE_DISABLED.'"', $html);
        // Sur cle de l'Organization comme sur cle plateforme : le socle coupe.
        $this->assertSame('socle_off', $this->statut($html, 'loop_ai'));
        $this->assertSame('socle_off', $this->statut($html, 'profile_agent'));
        $this->assertSame('socle_off', $this->statut($html, 'blog_generate'));
    }

    public function test_socle_sans_cle_et_socle_jamais_configure_sont_distincts(): void
    {
        $resolver = app(ProviderResolver::class);

        $this->assertSame(ProviderResolver::UNAVAILABLE_NOT_CONFIGURED, $resolver->unavailabilityReason((string) $this->org->id));

        OrganizationAiSetting::factory()->withoutCredential()->create(['organization_id' => $this->org->id]);
        $this->assertSame(ProviderResolver::UNAVAILABLE_NO_CREDENTIAL, $resolver->unavailabilityReason((string) $this->org->id));
        $this->assertFalse($resolver->isAvailableFor((string) $this->org->id));
    }

    public function test_blog_coupe_ici_et_socle_actif(): void
    {
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);
        BlogAiConfig::forOrganization((string) $this->org->id)->update(['generate_enabled' => false, 'generate_limit' => 2]);

        $html = $this->page();

        $this->assertStringContainsString('data-ai-org-config-socle-available="1"', $html);
        $this->assertSame('off_here', $this->statut($html, 'blog_generate'));
        $this->assertSame('active', $this->statut($html, 'blog_correct'));
        $this->assertSame('active', $this->statut($html, 'loop_ai'));
    }

    public function test_organization_hors_liste_rag_est_pilotee_par_l_environnement(): void
    {
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);

        $html = $this->page();

        $this->assertSame('env', $this->statut($html, 'rag'));
        $this->assertStringContainsString('DOSSIER_SEMANTIC_SEARCH_ORGANIZATION_IDS', $html);
    }

    public function test_aucune_cle_dans_le_html(): void
    {
        $secret = 'sk-or-SECRET-'.str_repeat('7', 24);
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id, 'api_key' => $secret]);

        $html = $this->page();

        $this->assertStringNotContainsString($secret, $html);
        $this->assertStringNotContainsString('SECRET', $html);
        $this->assertStringContainsString('data-ai-org-config-socle-key="present"', $html);
    }

    public function test_la_page_n_ecrit_rien(): void
    {
        $this->page();

        // `BlogAiConfig::forOrganization()` creerait une ligne : la page lit sans ecrire.
        $this->assertSame(0, BlogAiConfig::query()->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, DB::table('organization_guest_shell_policies')->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, OrganizationAiSetting::query()->where('organization_id', $this->org->id)->count());
    }

    public function test_rail_cockpit_et_fiche_menent_a_la_page(): void
    {
        $url = route('admin.ai-config-organisation', $this->org);

        $this->actingAs($this->superAdmin)->get(route('admin.ai-organizations'))->assertOk()->assertSee($url, false);
        $this->actingAs($this->superAdmin)->get(route('admin.organizations.edit', $this->org))->assertOk()->assertSee($url, false);
        $this->assertStringContainsString(route('admin.ai-config-organisation'), $this->page());
    }
}
