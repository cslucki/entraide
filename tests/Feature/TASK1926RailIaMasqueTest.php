<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Ai\AllumeLeSocleIa;
use Tests\TestCase;

/**
 * TASK-1926 C7 (demande Cyril, 01/12) — « si les fonctionnalites IA sont
 * desactivees par le superadmin, les fonctionnalites du rail gauche, section
 * IA, ne doivent pas apparaitre ».
 *
 * Le reglage du SuperAdmin est `organizations.ai_shell_enabled` : la case
 * « Activé » de « Assistant BouclePro IA » sur /admin/ai-config, « la
 * premiere case coupe tout ».
 *
 * TASK-1929 correctif 3 (decision de Cyril, 01/12) : « l'IA de
 * l'Organization » est son SOCLE (`organization_ai_settings.is_enabled`,
 * page « IA par Organization »), plus l'assistant seul. La section suit donc
 * le socle ; couper l'assistant la laisse (TASK1929VerrousServeurSocleTest).
 */
class TASK1926RailIaMasqueTest extends TestCase
{
    use AllumeLeSocleIa;
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->org = Organization::factory()->create(['slug' => 'org-1926-c7', 'is_active' => true, 'locale' => 'fr']);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $this->admin->id]);
        app()->instance('current_organization', $this->org);
    }

    private function tableauDeBord(): string
    {
        return $this->actingAs($this->admin)
            ->get(route('organization.admin.dashboard', ['organization' => $this->org->slug]))
            ->assertOk()->getContent();
    }

    public function test_la_section_ia_est_dans_le_rail_quand_l_ia_est_active(): void
    {
        $this->allumerLeSocleIa($this->org);

        $html = $this->tableauDeBord();

        $this->assertStringContainsString('data-org-admin-ia-section', $html);
        $this->assertStringContainsString(route('organization.admin.ai-context-inspector', ['organization' => $this->org->slug]), $html);
    }

    public function test_la_section_ia_disparait_quand_le_superadmin_a_coupe_l_ia(): void
    {
        OrganizationAiSetting::factory()->disabled()->create(['organization_id' => $this->org->id]);

        $html = $this->tableauDeBord();
        // Le rail seul : le contenu du tableau de bord a ses propres tuiles IA.
        $this->assertSame(1, preg_match('#<aside\b.*?</aside>#s', $html, $rail));
        $rail = $rail[0];

        $this->assertStringNotContainsString('data-org-admin-ia-section', $html);
        $this->assertStringNotContainsString('org_admin_sidebar_ia_open', $html);
        foreach (['ai-cockpit', 'ai', 'ai-behavior', 'constitution', 'ai-knowledge', 'ai-consumption', 'ai-quality', 'ai-context-inspector'] as $page) {
            $this->assertStringNotContainsString(
                'href="'.route('organization.admin.'.$page, ['organization' => $this->org->slug]).'"',
                $rail,
                "Le rail ne doit plus mener a « {$page} ».",
            );
        }
        // Le reste du rail est intact.
        $this->assertStringContainsString('data-org-admin-email-section', $rail);
    }
}
