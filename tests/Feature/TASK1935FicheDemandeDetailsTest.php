<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 (demande Cyril, 05/12) — les retouches de la page d'une demande d'entraide qui ne
 * tiennent qu'à un libellé ou à un affichage : un test par point (P7 et suivants).
 */
class TASK1935FicheDemandeDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private User $visiteur;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935fd', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->aide = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->visiteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->aide)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
            'status' => 'open', 'budget_min' => 30, 'budget_max' => 60,
        ]);
    }

    private function fiche(?User $qui = null): string
    {
        return $this->actingAs($qui ?? $this->visiteur)
            ->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $this->demande]))
            ->assertOk()->getContent();
    }

    /** P7 — la barre du haut porte le nom de la page vers laquelle elle ramène. */
    public function test_p7_la_barre_du_haut_dit_entraide(): void
    {
        $html = $this->fiche();

        $this->assertStringContainsString('data-request-topbar-title>Entraide</span>', $html);
        // Ordinateur ET téléphone (barre mobile du gabarit) : plus de « Demandes d'entraide ».
        $this->assertStringNotContainsString('Demandes d&#039;entraide', $html);
        $this->assertStringNotContainsString("Demandes d'entraide", $html);
    }
}
