<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1918 C1 — « Créer un compte » dans le suivi de la création de comptes
 * en masse : le formulaire `/admin/users/create` s'ouvre pré-rempli avec le
 * prénom, le nom, l'email et l'Organization de l'invitation. Seul
 * l'identifiant de l'invitation passe dans l'URL.
 */
class TASK1918CreerCompteDepuisInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['name' => 'Org cible 1918', 'is_active' => true]);
        Organization::factory()->create(['name' => 'Autre org 1918', 'is_active' => true]);
        $this->superAdmin = User::factory()->create(['is_admin' => true]);
    }

    public function test_le_lien_est_propose_sauf_pour_une_invitation_activee(): void
    {
        $attente = OrganizationInvitation::factory()->create(['organization_id' => $this->org->id]);
        $revoquee = OrganizationInvitation::factory()->revoked()->create(['organization_id' => $this->org->id]);
        $activee = OrganizationInvitation::factory()->accepted()->create(['organization_id' => $this->org->id]);

        $html = $this->actingAs($this->superAdmin)->get(route('admin.users.bulk-create'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-invitation-creer-compte'));
        $this->assertStringContainsString(e(route('admin.users.create', ['invitation' => $attente->id])), $html);
        $this->assertStringContainsString(e(route('admin.users.create', ['invitation' => $revoquee->id])), $html);
        $this->assertStringNotContainsString(e(route('admin.users.create', ['invitation' => $activee->id])), $html);
        $this->assertStringNotContainsString('email=', $html, 'L email ne voyage pas dans l URL.');
    }

    public function test_le_formulaire_est_pre_rempli_par_l_invitation(): void
    {
        $invitation = OrganizationInvitation::factory()->create([
            'organization_id' => $this->org->id,
            'recipient_first_name' => 'Nadia',
            'recipient_name' => 'Recette',
            'recipient_email' => 'nadia.recette@example.test',
        ]);

        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.users.create', ['invitation' => $invitation->id]))
            ->assertOk()
            ->assertSee('data-marqueur="prerempli-invitation"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/name="first_name" value="Nadia"/', $html);
        $this->assertMatchesRegularExpression('/name="name" value="Recette"/', $html);
        $this->assertMatchesRegularExpression('/name="email" value="nadia\.recette@example\.test"/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.preg_quote($this->org->id, '/').'"\s+selected/', $html);
    }

    public function test_sans_invitation_valide_le_formulaire_reste_vide(): void
    {
        foreach (['pas-un-uuid', '01a1c5c0-0122-7054-9eef-1460276cad99'] as $parametre) {
            $html = $this->actingAs($this->superAdmin)
                ->get(route('admin.users.create', ['invitation' => $parametre]))
                ->assertOk()
                ->assertDontSee('data-marqueur="prerempli-invitation"', false)
                ->getContent();

            $this->assertMatchesRegularExpression('/name="email" value=""/', $html);
        }
    }
}
