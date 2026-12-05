<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Entraide\DateAffichee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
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

    /** P8 — un commentaire porte sa date et son heure (de Paris), pas « il y a 2 semaines ». */
    public function test_p8_un_commentaire_affiche_sa_date_et_son_heure(): void
    {
        $commentaire = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->visiteur->id, 'content' => 'Une suggestion.', 'is_approved' => true,
        ]);
        // 23 novembre 2026, 15:45 UTC = 16:45 à Paris (heure d'hiver).
        $commentaire->forceFill(['created_at' => Carbon::parse('2026-11-23 15:45:00', 'UTC')])->saveQuietly();

        Livewire::actingAs($this->aide)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSee('23/11/26 à 16:45')
            ->assertDontSee('il y a');

        // En été le décalage est de deux heures, et l'anglais a son format.
        $this->assertSame('14/07/26 à 10:05', DateAffichee::courte(Carbon::parse('2026-07-14 08:05:00', 'UTC')));
        app()->setLocale('en');
        $this->assertSame('11/23/26 at 4:45 PM', DateAffichee::courte(Carbon::parse('2026-11-23 15:45:00', 'UTC')));
    }

    /** P9 — sous la durée, les points seuls : plus de « de temps partagé ». */
    public function test_p9_la_fiche_ne_dit_plus_de_temps_partage(): void
    {
        $html = $this->fiche();

        $this->assertStringNotContainsString('de temps partagé', $html);
        $this->assertMatchesRegularExpression('#<p class="text-xs text-gray-500">\s*30–60 pts\s*</p>#', $html);
    }
}
