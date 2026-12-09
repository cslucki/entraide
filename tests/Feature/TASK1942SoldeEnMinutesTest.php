<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1942 T (demande Cyril, 09/12) — sous le bouton d'une proposition ou
 * d'une demande d'aide, le temps disponible se lit en minutes :
 * « Ton temps disponible : 100 min · 100 pts », plus « 1 h 40 · 100 pts ».
 */
class TASK1942SoldeEnMinutesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $visiteur;

    private User $auteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1942-t', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->visiteur = User::factory()->complete()->create(['organization_id' => $this->org->id, 'preferred_locale' => 'fr']);
        $this->visiteur->forceFill(['points_balance' => 100])->save();
    }

    public function test_une_demande_d_aide_dit_le_solde_en_minutes(): void
    {
        $demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open', 'budget_min' => 30,
        ]);

        $this->actingAs($this->visiteur)
            ->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $demande->id]))
            ->assertOk()
            ->assertSee('Ton temps disponible : 100 min · 100 pts', false)
            ->assertDontSee('1 h 40', false);
    }

    public function test_une_proposition_d_entraide_dit_le_solde_en_minutes(): void
    {
        $proposition = Service::factory()->forUser($this->auteur)->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->visiteur)
            ->get(route('organization.services.show', ['organization' => $this->org->slug, 'service' => $proposition->id]))
            ->assertOk()
            ->assertSee('Ton temps disponible : 100 min · 100 pts', false)
            ->assertDontSee('1 h 40', false);
    }
}
