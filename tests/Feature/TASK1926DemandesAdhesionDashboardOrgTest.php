<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopJoinRequest;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1926 C4 (demande Cyril, 01/12) — sur le tableau de bord de l'admin
 * d'Organization (`/org/{slug}/admin`), « comme sur le dashboard superadmin,
 * la card qui permet de valider les invitations aux boucles ».
 */
class TASK1926DemandesAdhesionDashboardOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['mail.default' => 'array']);
        Mail::forgetMailers();

        $this->org = Organization::factory()->create(['slug' => 'org-1926-c4', 'is_active' => true, 'locale' => 'fr']);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $this->admin->id]);
        app()->instance('current_organization', $this->org);
    }

    private function demande(Organization $org, string $nom): LoopJoinRequest
    {
        $proprietaire = User::factory()->create(['organization_id' => $org->id]);
        $boucle = Loop::factory()->create(['organization_id' => $org->id, 'created_by' => $proprietaire->id, 'name' => $nom]);
        LoopMember::create([
            'loop_id' => $boucle->id, 'user_id' => $proprietaire->id,
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(), 'organization_id' => $org->id,
        ]);

        return LoopJoinRequest::create([
            'organization_id' => $org->id, 'loop_id' => $boucle->id,
            'user_id' => User::factory()->create(['organization_id' => $org->id])->id,
            'status' => LoopJoinRequest::STATUS_PENDING,
        ]);
    }

    private function tableauDeBord(): string
    {
        return $this->actingAs($this->admin)
            ->get(route('organization.admin.dashboard', ['organization' => $this->org->slug]))
            ->assertOk()->getContent();
    }

    public function test_la_carte_est_vide_sans_demande(): void
    {
        $html = $this->tableauDeBord();

        $this->assertStringContainsString('data-marqueur="demandes-adhesion"', $html);
        $this->assertStringContainsString('data-marqueur="demandes-adhesion-vide"', $html);
    }

    public function test_la_carte_montre_les_demandes_de_l_organisation_et_revient_au_tableau_de_bord(): void
    {
        $ici = $this->demande($this->org, 'Boucle Ici');
        $autre = Organization::factory()->create(['slug' => 'autre-1926-c4', 'is_active' => true]);
        $this->demande($autre, 'Boucle Ailleurs');

        $html = $this->tableauDeBord();

        $accepter = route('organization.admin.loops.join-requests.accept', ['organization' => $this->org->slug, 'loop' => $ici->loop_id, 'joinRequest' => $ici->id]);
        $this->assertStringContainsString('data-marqueur="demandes-adhesion-compteur"', $html);
        $this->assertStringContainsString('Boucle Ici', $html);
        $this->assertStringNotContainsString('Boucle Ailleurs', $html);
        $this->assertStringContainsString($accepter, $html);
        $this->assertStringNotContainsString(route('admin.loops.join-requests.accept-selection'), $html, 'Jamais les routes du SuperAdmin.');

        // Accepter depuis le tableau de bord y ramene.
        $tableau = route('organization.admin.dashboard', ['organization' => $this->org->slug]);
        $this->actingAs($this->admin)->from($tableau)->post($accepter)->assertRedirect($tableau);
        $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $ici->fresh()->status);
    }
}
