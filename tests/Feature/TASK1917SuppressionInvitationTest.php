<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1917 C1 — « Création de comptes en masse » : le SuperAdmin supprime
 * definitivement une invitation, quel que soit son etat. Le lien d'une
 * invitation en attente cesse de fonctionner ; le compte cree par une
 * invitation activee reste.
 */
class TASK1917SuppressionInvitationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create();
        $this->superAdmin = User::factory()->create(['is_admin' => true]);
    }

    public function test_le_bouton_supprimer_est_propose_pour_chaque_etat(): void
    {
        OrganizationInvitation::factory()->create(['organization_id' => $this->org->id]);
        OrganizationInvitation::factory()->expired()->create(['organization_id' => $this->org->id]);
        OrganizationInvitation::factory()->revoked()->create(['organization_id' => $this->org->id]);
        $activee = OrganizationInvitation::factory()->accepted()->create(['organization_id' => $this->org->id]);

        $html = $this->actingAs($this->superAdmin)->get(route('admin.users.bulk-create'))->assertOk()->getContent();
        $this->assertSame(4, substr_count($html, 'data-invitation-supprimer'));

        $this->actingAs($this->superAdmin)->get(route('admin.users.bulk-create.invitations.show', $activee))
            ->assertOk()->assertSee('data-invitation-supprimer', false);
    }

    public function test_supprimer_une_invitation_en_attente_rend_son_lien_inutilisable(): void
    {
        $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->org->id]);
        $jeton = $invitation->token;

        $this->actingAs($this->superAdmin)
            ->from(route('admin.users.bulk-create'))
            ->delete(route('admin.users.bulk-create.invitations.destroy', $invitation))
            ->assertRedirect(route('admin.users.bulk-create'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('organization_invitations', ['id' => $invitation->id]);

        auth()->logout();
        $this->get(route('organization-invitations.show', $jeton))->assertNotFound();
    }

    public function test_supprimer_une_invitation_activee_garde_le_compte_et_revient_a_la_liste_depuis_la_fiche(): void
    {
        $compte = User::factory()->create(['organization_id' => $this->org->id]);
        $invitation = OrganizationInvitation::factory()->accepted($compte)->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->superAdmin)
            ->from(route('admin.users.bulk-create.invitations.show', $invitation))
            ->delete(route('admin.users.bulk-create.invitations.destroy', $invitation), ['depuis' => 'fiche'])
            ->assertRedirect(route('admin.users.bulk-create'));

        $this->assertDatabaseMissing('organization_invitations', ['id' => $invitation->id]);
        $this->assertDatabaseHas('users', ['id' => $compte->id]);
    }

    public function test_seul_le_superadmin_peut_supprimer(): void
    {
        $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->org->id]);
        $adminOrg = User::factory()->create(['organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $adminOrg->id]);

        $reponse = $this->actingAs($adminOrg)->delete(route('admin.users.bulk-create.invitations.destroy', $invitation));

        $this->assertContains($reponse->getStatusCode(), [302, 403]);
        $this->assertDatabaseHas('organization_invitations', ['id' => $invitation->id]);
    }
}
