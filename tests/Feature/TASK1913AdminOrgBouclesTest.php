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
 * TASK-1913 C5 — l'administrateur d'Organization : section « Boucles » du
 * rail, et page Boucles equivalente a `/admin/loops` bornee a SON
 * Organization (filtre par type, total, demandes d'adhesion avec
 * acceptation groupee, lien « Outils »).
 */
class TASK1913AdminOrgBouclesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $autre;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['mail.default' => 'array']);
        Mail::forgetMailers();

        $this->org = Organization::factory()->create(['slug' => 'org-1913-c5', 'is_active' => true, 'locale' => 'fr']);
        $this->autre = Organization::factory()->create(['slug' => 'autre-1913-c5', 'is_active' => true, 'locale' => 'fr']);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $this->admin->id]);
        app()->instance('current_organization', $this->org);
    }

    private function demande(Organization $org, User $qui, string $nom, string $type = 'general'): LoopJoinRequest
    {
        $proprietaire = User::factory()->create(['organization_id' => $org->id]);
        $boucle = Loop::factory()->create(['organization_id' => $org->id, 'created_by' => $proprietaire->id, 'name' => $nom, 'type' => $type]);
        LoopMember::create([
            'loop_id' => $boucle->id, 'user_id' => $proprietaire->id,
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(), 'organization_id' => $org->id,
        ]);

        return LoopJoinRequest::create([
            'organization_id' => $org->id, 'loop_id' => $boucle->id,
            'user_id' => $qui->id, 'status' => LoopJoinRequest::STATUS_PENDING,
        ]);
    }

    private function page(array $query = []): string
    {
        return $this->actingAs($this->admin)
            ->get(route('organization.admin.loops', ['organization' => $this->org->slug] + $query))
            ->assertOk()->getContent();
    }

    public function test_la_section_boucles_du_rail_porte_la_page(): void
    {
        $html = $this->page();

        $section = strpos($html, 'org_admin_sidebar_loops_open');
        // TASK-1938 C9 : la section « Communaute » n'existe plus ; la section suivante est « Echanges ».
        $suivante = strpos($html, 'org_admin_sidebar_exchanges_open');
        $this->assertNotFalse($section);
        $lien = strpos($html, 'href="'.route('organization.admin.loops', ['organization' => $this->org->slug]).'"', $section);
        $this->assertNotFalse($lien);
        $this->assertLessThan($suivante, $lien, 'La page Boucles vit dans la section « Boucles ».');
    }

    public function test_la_page_montre_les_demandes_de_l_organisation_seulement(): void
    {
        $ludo = User::factory()->create(['organization_id' => $this->org->id]);
        $un = $this->demande($this->org, $ludo, 'Boucle Un');
        $this->demande($this->org, $ludo, 'Boucle Deux', 'project');
        $ailleurs = $this->demande($this->autre, User::factory()->create(['organization_id' => $this->autre->id]), 'Boucle Ailleurs');

        $html = $this->page();

        $this->assertStringContainsString('data-marqueur="demandes-groupe"', $html);
        $this->assertStringNotContainsString('Boucle Ailleurs', $html);
        $this->assertStringContainsString(route('organization.admin.loops.join-requests.accept-selection', ['organization' => $this->org->slug]), $html);
        $this->assertStringContainsString(route('organization.admin.loops.join-requests.accept', ['organization' => $this->org->slug, 'loop' => $un->loop_id, 'joinRequest' => $un->id]), $html);
        $this->assertStringNotContainsString(route('admin.loops.join-requests.accept-selection'), $html, 'Jamais les routes du SuperAdmin.');
        $this->assertSame(2, substr_count($html, 'data-marqueur="demandes-par-boucle"'));
        $this->assertStringContainsString('data-marqueur="outils-boucle"', $html);
        $this->assertStringContainsString('2 Boucles dans l', $html);

        // Filtre par type.
        $filtre = $this->page(['type' => 'project']);
        $this->assertStringContainsString('data-marqueur="filtre-type"', $filtre);
        $this->assertSame(1, substr_count($filtre, 'data-marqueur="outils-boucle"'));
        $this->assertStringContainsString('Boucle Deux', $filtre);
    }

    public function test_l_admin_d_org_accepte_en_une_fois_et_jamais_ailleurs(): void
    {
        $ludo = User::factory()->create(['organization_id' => $this->org->id]);
        $un = $this->demande($this->org, $ludo, 'Boucle Un');
        $deux = $this->demande($this->org, $ludo, 'Boucle Deux');
        $ailleurs = $this->demande($this->autre, User::factory()->create(['organization_id' => $this->autre->id]), 'Boucle Ailleurs');

        $this->actingAs($this->admin)
            ->post(route('organization.admin.loops.join-requests.accept-selection', ['organization' => $this->org->slug]), [
                'demandes' => [$un->id, $deux->id, $ailleurs->id],
            ])->assertRedirect();

        $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $un->fresh()->status);
        $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $deux->fresh()->status);
        $this->assertSame(LoopJoinRequest::STATUS_PENDING, $ailleurs->fresh()->status, 'Une demande d une autre Organization est ignoree.');
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_accepter_et_refuser_une_demande_de_sa_boucle(): void
    {
        $un = $this->demande($this->org, User::factory()->create(['organization_id' => $this->org->id]), 'Boucle Un');
        $deux = $this->demande($this->org, User::factory()->create(['organization_id' => $this->org->id]), 'Boucle Deux');

        $this->actingAs($this->admin)->post(route('organization.admin.loops.join-requests.accept', ['organization' => $this->org->slug, 'loop' => $un->loop_id, 'joinRequest' => $un->id]))->assertRedirect();
        $this->actingAs($this->admin)->post(route('organization.admin.loops.join-requests.reject', ['organization' => $this->org->slug, 'loop' => $deux->loop_id, 'joinRequest' => $deux->id]))->assertRedirect();

        $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $un->fresh()->status);
        $this->assertSame(LoopJoinRequest::STATUS_REJECTED, $deux->fresh()->status);

        // La demande d'une AUTRE Boucle sous l'URL de celle-ci : 404.
        $trois = $this->demande($this->org, User::factory()->create(['organization_id' => $this->org->id]), 'Boucle Trois');
        $this->actingAs($this->admin)->post(route('organization.admin.loops.join-requests.accept', ['organization' => $this->org->slug, 'loop' => $un->loop_id, 'joinRequest' => $trois->id]))->assertNotFound();
    }

    public function test_un_membre_simple_n_y_a_pas_acces(): void
    {
        $un = $this->demande($this->org, User::factory()->create(['organization_id' => $this->org->id]), 'Boucle Un');
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($membre)->post(route('organization.admin.loops.join-requests.accept', ['organization' => $this->org->slug, 'loop' => $un->loop_id, 'joinRequest' => $un->id]))
            ->assertForbidden();
        $this->assertSame(LoopJoinRequest::STATUS_PENDING, $un->fresh()->status);
    }
}
