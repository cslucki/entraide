<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C6 — `/admin/loops/{id}/edit` montre l'email du proprietaire,
 * et lui seul : ni celui des membres, ni sur l'ecran de l'admin d'org.
 */
class TASK1913EmailProprietaireBoucleTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_email_du_proprietaire_seul_est_affiche_au_superadmin(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1913-c6', 'is_active' => true]);
        app()->instance('current_organization', $org);
        $superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $org->id]);
        $proprietaire = User::factory()->create(['organization_id' => $org->id, 'email' => 'proprio-c6@example.test']);
        $membre = User::factory()->create(['organization_id' => $org->id, 'email' => 'membre-c6@example.test']);
        $boucle = Loop::factory()->create(['organization_id' => $org->id, 'created_by' => $proprietaire->id]);
        foreach ([[$proprietaire, 'owner'], [$membre, 'member']] as [$qui, $role]) {
            LoopMember::create([
                'loop_id' => $boucle->id, 'user_id' => $qui->id, 'role' => $role,
                'status' => 'active', 'joined_at' => now(), 'organization_id' => $org->id,
            ]);
        }

        $html = $this->actingAs($superAdmin)->get(route('admin.loops.edit', $boucle))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-marqueur="email-proprietaire"'));
        $this->assertStringContainsString('mailto:proprio-c6@example.test', $html);
        $this->assertStringNotContainsString('mailto:membre-c6@example.test', $html);

        $org->update(['admin_id' => $superAdmin->id]);
        $html = $this->actingAs($superAdmin)
            ->get(route('organization.admin.loops.edit', ['organization' => $org->slug, 'loop' => $boucle->id]))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString('data-marqueur="email-proprietaire"', $html);
    }
}
