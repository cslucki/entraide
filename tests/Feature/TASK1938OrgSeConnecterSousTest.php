<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1938 C8 (demande Cyril, 07/12) — l'admin d'Organization peut « se connecter sous »
 * un membre, « simplement de son organisation », depuis la liste des membres.
 */
class TASK1938OrgSeConnecterSousTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $autre;

    private User $orgAdmin;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-c8']);
        $this->autre = Organization::factory()->create(['is_active' => true, 'slug' => 'autre-c8']);
        $this->orgAdmin = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $this->orgAdmin->id]);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
    }

    private function seConnecterSous(User $cible, Organization $org)
    {
        return $this->actingAs($this->orgAdmin)
            ->from(route('organization.admin.users', $org))
            ->post(route('organization.admin.users.login-as', [$org, $cible]));
    }

    public function test_l_admin_se_connecte_sous_un_membre_puis_revient_a_sa_liste(): void
    {
        $this->seConnecterSous($this->membre, $this->org)->assertRedirect('/');
        $this->assertAuthenticatedAs($this->membre);
        $this->assertSame($this->orgAdmin->id, session('admin_original_id'));

        $this->get(route('admin.back-to-admin'))->assertRedirect(route('organization.admin.users', $this->org, false));
        $this->assertAuthenticatedAs($this->orgAdmin);
        $this->assertNull(session('admin_original_return'));
    }

    public function test_un_membre_d_une_autre_organisation_est_introuvable(): void
    {
        $ailleurs = User::factory()->create(['organization_id' => $this->autre->id]);

        // Par SON Organization : 404. Par l'autre Organization : refuse (pas son admin).
        $this->seConnecterSous($ailleurs, $this->org)->assertNotFound();
        $this->assertContains($this->seConnecterSous($ailleurs, $this->autre)->status(), [403, 404]);
        $this->assertAuthenticatedAs($this->orgAdmin);
    }

    public function test_les_comptes_proteges_sont_refuses(): void
    {
        $banni = User::factory()->create(['organization_id' => $this->org->id, 'banned_at' => now()]);
        $superadmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true]);

        foreach ([$banni, $superadmin, $this->orgAdmin] as $cible) {
            $this->seConnecterSous($cible, $this->org)->assertRedirect(route('organization.admin.users', $this->org))->assertSessionHas('error');
            $this->assertAuthenticatedAs($this->orgAdmin);
            $this->assertNull(session('admin_original_id'));
        }
    }

    public function test_pas_de_connexion_sous_en_cascade(): void
    {
        $this->actingAs($this->orgAdmin)->withSession(['admin_original_id' => 'superadmin-id'])
            ->from(route('organization.admin.users', $this->org))
            ->post(route('organization.admin.users.login-as', [$this->org, $this->membre]))
            ->assertSessionHas('error');
        $this->assertAuthenticatedAs($this->orgAdmin);
        $this->assertSame('superadmin-id', session('admin_original_id'));
    }

    public function test_le_bouton_n_apparait_que_pour_les_membres_permis(): void
    {
        $banni = User::factory()->create(['organization_id' => $this->org->id, 'banned_at' => now()]);

        $this->actingAs($this->orgAdmin)->get(route('organization.admin.users', $this->org))->assertOk()
            ->assertSee('data-org-login-as="'.$this->membre->id.'"', false)
            ->assertDontSee('data-org-login-as="'.$banni->id.'"', false)
            ->assertDontSee('data-org-login-as="'.$this->orgAdmin->id.'"', false);
    }

    public function test_un_membre_ordinaire_ne_peut_pas_l_utiliser(): void
    {
        $autreMembre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->membre)->post(route('organization.admin.users.login-as', [$this->org, $autreMembre]))->assertForbidden();
        $this->assertAuthenticatedAs($this->membre);
    }
}
