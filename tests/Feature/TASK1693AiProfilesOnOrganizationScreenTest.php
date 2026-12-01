<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\Support\Ai\AllumeLeSocleIa;
use Tests\TestCase;

/**
 * TASK-1693, bug AS — « Agents profil IA » rapatrié sur l'écran de
 * l'Organization.
 *
 * ## Pourquoi déplacer
 *
 * Le réglage se posait depuis `/admin/ai-config`, dans une liste de TOUTES les
 * Organizations — loin de l'interrupteur IA, du credential et du budget, qui
 * vivent sur l'écran de l'Organization. Tout ce qui concerne l'IA d'une
 * Organization se règle désormais au même endroit.
 *
 * ## Ce qui ne change pas : l'autorité
 *
 * Le réglage était DÉJÀ réservé au SuperAdmin, puisqu'il vivait sur
 * l'administration plateforme. La garde est donc explicite côté serveur — même
 * idiome que `updateAiCredentialMode()` (TASK-1306). Un admin d'Organization
 * ne voit pas la section, et surtout ne peut pas écrire.
 *
 * ## TASK-1929 correctif 2 : la section passe sur « IA par Organization »
 *
 * Décision Q9 : un seul formulaire par réglage, sur la page SuperAdmin de
 * l'Organization. L'écran IA de l'Organization n'affiche plus que l'état, en
 * lecture. Les garanties de ce test restent : le SuperAdmin écrit, un admin
 * d'Organization ne peut pas, la page plateforme garde un renvoi.
 */
class TASK1693AiProfilesOnOrganizationScreenTest extends TestCase
{
    use AllumeLeSocleIa;
    use RefreshDatabase;

    private Organization $organization;

    private User $superAdmin;

    private User $adminOrg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1693as',
            'is_active' => true,
            'ai_profiles_enabled' => true,
        ]);

        $this->superAdmin = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_admin' => true,
        ]);

        $this->adminOrg = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_admin' => false,
        ]);

        $this->organization->update(['admin_id' => $this->adminOrg->id]);
        // TASK-1929 correctif 3 : les pages IA de l'admin d'Organization suivent le socle.
        $this->allumerLeSocleIa($this->organization);

        Http::preventStrayRequests();
        Http::fake();
    }

    private function urlEcran(): string
    {
        return route('admin.ai-config-organisation', $this->organization);
    }

    private function urlEcriture(): string
    {
        return route('admin.ai-config-organisation.profiles', $this->organization);
    }

    private function urlEcranOrganization(): string
    {
        return route('organization.admin.ai', ['organization' => $this->organization->slug]);
    }

    /** Le formulaire est là, sur la page « IA par Organization ». */
    public function test_the_section_lives_on_the_organization_ai_screen(): void
    {
        $html = $this->actingAs($this->superAdmin)->get($this->urlEcran())->assertOk()->getContent();

        $this->assertStringContainsString('data-ai-profiles-form', $html);
        $this->assertMatchesRegularExpression('/data-ai-profiles-toggle[^>]*checked|checked[^>]*data-ai-profiles-toggle/', $html);
        $this->assertStringContainsString(e(__('admin.ai_profile_toggle_label')), $html);

        // L'écran de l'Organization garde l'état, en lecture, sans formulaire.
        $ecranOrg = $this->actingAs($this->superAdmin)->get($this->urlEcranOrganization())->assertOk()->getContent();
        $this->assertStringContainsString('data-ai-profiles-enabled="1"', $ecranOrg);
        $this->assertStringNotContainsString('data-ai-profiles-form', $ecranOrg);
    }

    /** Et elle écrit vraiment. */
    public function test_the_superadmin_can_turn_it_off_and_on(): void
    {
        $this->actingAs($this->superAdmin)
            ->put($this->urlEcriture(), ['ai_profiles_enabled' => '0'])
            ->assertRedirect($this->urlEcran().'#feature-profile_agent')
            ->assertSessionHas('success');

        $this->assertFalse((bool) $this->organization->fresh()->ai_profiles_enabled);

        $this->actingAs($this->superAdmin)->put($this->urlEcriture(), ['ai_profiles_enabled' => '1']);

        $this->assertTrue((bool) $this->organization->fresh()->ai_profiles_enabled);
    }

    /**
     * L'AUTORITÉ : un admin d'Organization ne peut pas écrire.
     *
     * La garde est au SERVEUR. Masquer la section dans la vue serait un
     * confort, jamais une protection : l'adresse resterait atteignable.
     */
    public function test_an_organization_admin_cannot_write(): void
    {
        $this->actingAs($this->adminOrg)
            ->put($this->urlEcriture(), ['ai_profiles_enabled' => '0'])
            ->assertForbidden();

        $this->assertTrue((bool) $this->organization->fresh()->ai_profiles_enabled,
            'le reglage ne doit pas avoir bouge');
    }

    /** Et il ne voit pas de formulaire non plus : la page est SuperAdmin, son écran est en lecture. */
    public function test_an_organization_admin_does_not_see_the_section(): void
    {
        $this->actingAs($this->adminOrg)->get($this->urlEcran())->assertForbidden();

        $html = $this->actingAs($this->adminOrg)->get($this->urlEcranOrganization())->assertOk()->getContent();
        $this->assertStringNotContainsString('data-ai-profiles-form', $html);
        $this->assertStringNotContainsString('data-ai-org-config-link', $html);
    }

    /**
     * `/admin/ai-config` garde un RENVOI, plus un formulaire.
     *
     * Deux formulaires écrivant la même colonne finissent par diverger, et
     * l'un des deux devient le mauvais.
     */
    public function test_the_platform_page_keeps_a_pointer_not_a_form(): void
    {
        $html = $this->actingAs($this->superAdmin)->get(route('admin.ai-config'))->assertOk()->getContent();

        $this->assertStringContainsString('data-ai-config-organization-link="'.$this->organization->slug.'"', $html);
        $this->assertStringContainsString($this->urlEcran(), $html);
        $this->assertStringNotContainsString('data-ai-profiles-form', $html);
    }

    /** L'ancienne adresse d'écriture n'existe plus du tout. */
    public function test_the_old_writer_is_gone(): void
    {
        foreach (['admin.ai-config.profile', 'organization.admin.ai.profiles.update'] as $ancienne) {
            $this->assertFalse(
                Route::has($ancienne),
                'deux ecrivains pour une meme colonne finissent par diverger : '.$ancienne,
            );
        }
    }
}
