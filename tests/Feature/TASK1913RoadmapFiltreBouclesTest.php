<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C8 — `/admin/roadmap` : choisir une Organization recharge la page
 * aussitot, et le menu des Boucles ne propose plus que les siennes.
 */
class TASK1913RoadmapFiltreBouclesTest extends TestCase
{
    use RefreshDatabase;

    public function test_choisir_une_organisation_remplit_le_menu_des_boucles(): void
    {
        $orgA = Organization::factory()->create(['name' => 'Org A', 'is_default' => true]);
        $orgB = Organization::factory()->create(['name' => 'Org B']);
        app()->instance('current_organization', $orgA);
        $superadmin = User::factory()->create(['organization_id' => $orgA->id, 'is_admin' => true]);
        $boucleA = (new LoopService)->createLoop(User::factory()->create(['organization_id' => $orgA->id]), 'Boucle A C8');
        $boucleB = (new LoopService)->createLoopForOrg(User::factory()->create(['organization_id' => $orgB->id]), $orgB->id, 'Boucle B C8');

        $html = $this->actingAs($superadmin)->get(route('admin.roadmap'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/data-marqueur="filtre-organisation"\s+onchange="this\.form\.loop_id\.value = \'\'; this\.form\.submit\(\)"/',
            $html,
            'Le choix de l Organization soumet le formulaire et oublie la Boucle.',
        );

        // Ce que la soumission produit : les Boucles de l'Organization choisie seules,
        // meme si une Boucle d'une autre Organization etait encore selectionnee.
        $html = $this->actingAs($superadmin)
            ->get(route('admin.roadmap', ['organization_id' => $orgB->id, 'loop_id' => '']))->assertOk()->getContent();
        $this->assertStringContainsString('<option value="'.$boucleB->id.'"', $html);
        $this->assertStringNotContainsString('<option value="'.$boucleA->id.'"', $html);
    }
}
