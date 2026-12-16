<?php

namespace Tests\Feature;

use App\Models\MemberAiProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ai\AllumeLeSocleIa;
use Tests\TestCase;

/**
 * TASK-1950 correctif 7 — la carte et le chat de l'agent IA suivent le socle.
 *
 * Constat (correctif 6) : la carte « Agent de profil IA » du profil public et
 * la page de chat ne lisaient que `ai_profiles_enabled`. Interrupteur du socle
 * coupe, case restee cochee : les visiteurs gardaient la carte, et leur
 * question etait refusee par le repondeur (`OrganizationAiSocle::assertOn`),
 * pendant que le membre ne voyait plus « Mon profil IA ».
 *
 * La regle est celle que l'ecran d'administration enonce pour une fonction sur
 * cle de la plateforme : « l'appel reste permis tant que l'interrupteur est
 * allume : seul le bouton est masque aux membres ».
 *  - La CARTE est un bouton montre aux membres : meme autorite que « Mon
 *    profil IA » et que le statut « Active » de l'ecran
 *    (`AiSurfaceGate::memberAgentAvailableFor` : case cochee + socle complet).
 *  - La PAGE DE CHAT porte l'appel : elle suit les deux refus du repondeur
 *    (case decochee, interrupteur coupe).
 */
class TASK1950AgentIaSuitLeSocleTest extends TestCase
{
    use AllumeLeSocleIa;
    use RefreshDatabase;

    private Organization $org;

    private User $visiteur;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['is_active' => true, 'is_default' => true]);
        $this->org = Organization::factory()->create([
            'is_active' => true, 'is_public' => true, 'slug' => 'org-1950c7',
            'ai_profiles_enabled' => true,
        ]);

        app()->instance('current_organization', $this->org);

        $this->visiteur = User::factory()->complete()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(),
        ]);
        $this->membre = User::factory()->complete()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(),
            'first_name' => 'Gaia', 'name' => 'Rossi',
        ]);

        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->membre->id,
        ]);
    }

    private function fiche(User $lecteur): string
    {
        return $this->actingAs($lecteur)
            ->get(route('organization.profile.show', [
                'organization' => $this->org->slug,
                'user' => $this->membre->fresh()->slug ?? $this->membre->id,
            ]))
            ->assertOk()
            ->getContent();
    }

    private function chat(): TestResponse
    {
        return $this->actingAs($this->visiteur)
            ->get(route('organization.agent-ia.profile.chat', [
                'organization' => $this->org->slug,
                'user' => $this->membre,
            ]));
    }

    private function assertCarte(bool $attendue, string $html): void
    {
        $attendue
            ? $this->assertStringContainsString(e(__('profile.agent_cta_title')), $html)
            : $this->assertStringNotContainsString(e(__('profile.agent_cta_title')), $html);
    }

    public function test_socle_complet_la_carte_et_le_chat_sont_ouverts(): void
    {
        $this->reglerLeSocleIa($this->org);

        $this->assertCarte(true, $this->fiche($this->visiteur));
        $this->chat()->assertOk();
    }

    public function test_interrupteur_coupe_ni_carte_ni_chat_ni_bloc_du_proprietaire(): void
    {
        $this->reglerLeSocleIa($this->org, ['is_enabled' => false]);

        $this->assertCarte(false, $this->fiche($this->visiteur));
        $this->assertStringNotContainsString(e(__('profile.ai_agent_available')), $this->fiche($this->membre),
            'Le membre ne voit plus « Mon profil IA » : sa fiche ne doit pas annoncer un agent disponible.');
        $this->chat()->assertNotFound();
    }

    public function test_sans_reglage_ia_le_socle_est_coupe(): void
    {
        $this->assertCarte(false, $this->fiche($this->visiteur));
        $this->chat()->assertNotFound();
    }

    public function test_socle_incomplet_la_carte_est_masquee_mais_l_appel_reste_permis(): void
    {
        $this->allumerLeSocleIa($this->org);

        $this->assertCarte(false, $this->fiche($this->visiteur));
        $this->chat()->assertOk();
    }

    /**
     * TASK-1950 C16 (correctif « 15 » de Cyril, 12/12) — UN « ← Retour au profil »
     * en haut de la page, vers le profil SOUS la même Organization (la route
     * passe par `consume.org`, qui retirait le paramètre lu par la vue).
     */
    public function test_le_retour_au_profil_reste_dans_l_organization(): void
    {
        $this->reglerLeSocleIa($this->org);

        $html = $this->chat()->assertOk()->getContent();

        $attendu = route('organization.profile.show', ['organization' => $this->org->slug, 'user' => $this->membre->fresh()->profileRouteKey()]);
        preg_match_all('/<a[^>]*data-agent-ia-back[^>]*>/', $html, $liens);
        $this->assertCount(1, $liens[0]);
        $this->assertStringContainsString('href="'.e($attendu).'"', $liens[0][0]);
        $this->assertStringNotContainsString('href="'.e(route('profile.show', $this->membre->fresh()->profileRouteKey())).'"', $html);
    }
}
