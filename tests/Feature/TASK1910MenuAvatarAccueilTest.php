<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1910 C9 — le menu avatar des homepages personnalisees est LE menu du
 * rail gauche (composant `menu-utilisateur`), plus la cloche et les Boucles
 * que le rail porte ailleurs.
 */
class TASK1910MenuAvatarAccueilTest extends TestCase
{
    use RefreshDatabase;

    private const GABARITS = [
        'bouclepro_hero_v2' => 't1910-main',
        'artscilab_hero' => 't1910-launchpals',
        'ofsh_hero' => 't1910-ofsh',
    ];

    /** Les entrees du rail, que les deux surfaces doivent porter. */
    private function entreesDuRail(): array
    {
        return [
            __('navigation.dashboard'),
            __('navigation.profile'),
            __('navigation.settings'),
            __('navigation.points_history'),
            __('navigation.invitations'),
            __('navigation.favorites'),
            __('navigation.about'),
            __('navigation.report_bug'),
            __('navigation.logout'),
        ];
    }

    /** TASK-1913 C13 — propres au rail : absents du menu des homepages. */
    private function entreesDuRailSeul(): array
    {
        return [__('navigation.legal_notices'), __('navigation.version').' '.config('app.version')];
    }

    private function membre(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'email_verified_at' => now(),
            'approved_at' => now(),
        ]);
    }

    /** Le panneau du menu de compte de la homepage, seul. */
    private function panneau(string $html): string
    {
        $debut = strpos($html, 'class="bpam-panel"');
        $this->assertNotFalse($debut, 'Panneau du menu absent.');

        return substr($html, $debut, strpos($html, '</div>', strpos($html, 'data-user-menu-deconnexion', $debut)) - $debut);
    }

    public function test_les_trois_homepages_portent_le_menu_complet_du_rail(): void
    {
        foreach (self::GABARITS as $gabarit => $slug) {
            $organization = Organization::factory()->create(['slug' => $slug, 'is_active' => true, 'is_public' => true, 'homepage_template' => $gabarit]);
            $membre = $this->membre($organization);

            $panneau = $this->panneau($this->actingAs($membre)->get('/org/'.$slug)->assertOk()->getContent());

            foreach ($this->entreesDuRail() as $entree) {
                $this->assertStringContainsString(e($entree), $panneau, "{$gabarit} : entree absente : {$entree}");
            }
            // Propres aux homepages (pas de rail) : la cloche et les Boucles.
            $this->assertStringContainsString('data-user-menu-notifications', $panneau, $gabarit);
            $this->assertStringContainsString('data-user-menu-loops', $panneau, $gabarit);
            $this->assertStringContainsString(route('organization.notifications.index', ['organization' => $slug]), $panneau, $gabarit);
            foreach ($this->entreesDuRailSeul() as $entree) {
                $this->assertStringNotContainsString(e($entree), $panneau, "{$gabarit} : entree retiree par T1913 C13 : {$entree}");
            }
            $this->assertStringNotContainsString('mentions-legales', $panneau, $gabarit);
            // Les icones du rail sont la (11 : celle des informations legales est
            // partie avec son entree, T1913 C13).
            $this->assertGreaterThanOrEqual(11, substr_count($panneau, 'class="bpam-icon'), $gabarit);
        }
    }

    public function test_le_rail_rend_le_meme_composant_sans_les_entrees_d_accueil(): void
    {
        $organization = Organization::factory()->create(['slug' => 't1910-rail', 'is_active' => true]);
        $membre = $this->membre($organization);

        $html = $this->actingAs($membre)->get(route('organization.members.index', $organization))->assertOk()->getContent();

        foreach ([...$this->entreesDuRail(), ...$this->entreesDuRailSeul()] as $entree) {
            $this->assertStringContainsString(e($entree), $html, "rail : entree absente : {$entree}");
        }
        $this->assertStringContainsString('data-user-menu-dashboard', $html);
        $this->assertStringNotContainsString('data-user-menu-notifications', $html, 'Le rail a deja sa cloche.');
    }
}
