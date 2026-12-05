<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 P25 (demande Cyril, 05/12) — tableau de bord, carte « Mes propositions » : le titre
 * mène à la fiche ; « Désactiver » remplace « Supprimer » ; dans « Voir tout », « Désactiver » /
 * « Réactiver » et le badge « Désactivée ». Un échange en cours ne bloque pas la désactivation.
 */
class TASK1935P25DesactiverUnePropositionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private Service $proposition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p25', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->proposition = Service::factory()->forUser($this->auteur)->forCategory(Category::factory()->create(['organization_id' => $this->org->id]))
            ->create(['organization_id' => $this->org->id, 'status' => 'active', 'title' => 'Une proposition à désactiver']);
        $this->proposition->forceFill(['slug' => 'une-proposition-a-desactiver'])->saveQuietly();
    }

    private function statut(string $statut, ?User $qui = null)
    {
        return $this->actingAs($qui ?? $this->auteur)
            ->from(route('organization.dashboard.services', ['organization' => $this->org->slug]))
            ->patch(route('organization.services.status', ['organization' => $this->org->slug, 'service' => $this->proposition]), ['status' => $statut]);
    }

    public function test_l_auteur_desactive_puis_reactive_sa_proposition(): void
    {
        // Un échange en cours ne bloque pas (décision Cyril) : la désactivation masque, sans y toucher.
        Transaction::factory()->create([
            'organization_id' => $this->org->id, 'service_id' => $this->proposition->id,
            'buyer_id' => User::factory()->complete()->create(['organization_id' => $this->org->id])->id,
            'seller_id' => $this->auteur->id, 'status' => 'accepted',
        ]);

        $this->statut('paused')->assertRedirect(route('organization.dashboard.services', ['organization' => $this->org->slug]))
            ->assertSessionHas('success', __('services.notification.deactivated'));
        $this->assertSame('paused', $this->proposition->fresh()->status);
        $this->assertNull($this->proposition->fresh()->deleted_at);

        // « Voir tout » : badge « Désactivée » et bouton « Réactiver ».
        $this->actingAs($this->auteur)->get(route('organization.dashboard.services', ['organization' => $this->org->slug]))
            ->assertOk()
            ->assertSee('data-service-state="paused">Désactivée</span>', false)
            ->assertSee('data-service-toggle="active"', false)
            ->assertSee('Réactiver');

        $this->statut('active')->assertSessionHas('success', __('services.notification.reactivated'));
        $this->assertSame('active', $this->proposition->fresh()->status);
    }

    public function test_un_autre_membre_ne_peut_pas_changer_le_statut(): void
    {
        $this->statut('paused', User::factory()->complete()->create(['organization_id' => $this->org->id]))->assertForbidden();
        $this->assertSame('active', $this->proposition->fresh()->status);

        // Un statut hors liste est refusé.
        $this->statut('deleted')->assertSessionHasErrors('status');
        $this->assertSame('active', $this->proposition->fresh()->status);
    }

    public function test_la_carte_du_tableau_de_bord_mene_a_la_fiche_et_offre_desactiver(): void
    {
        $html = $this->actingAs($this->auteur)->get(route('organization.dashboard', ['organization' => $this->org->slug]))->assertOk()->getContent();

        preg_match('#data-dashboard-service="'.$this->proposition->id.'">(.*?)</article>#s', $html, $carte);
        $this->assertNotEmpty($carte, 'la carte de la proposition est servie');
        $this->assertStringContainsString('href="'.route('organization.dashboard.services.detail', ['organization' => $this->org->slug, 'service' => 'une-proposition-a-desactiver']).'"', $carte[1]);
        $this->assertStringContainsString('data-dashboard-service-deactivate', $carte[1]);
        $this->assertStringContainsString(route('organization.services.status', ['organization' => $this->org->slug, 'service' => $this->proposition]), $carte[1]);
        $this->assertStringContainsString('name="status" value="paused"', $carte[1]);
        // Plus de « Supprimer » côté membre.
        $this->assertStringNotContainsString('value="DELETE"', $carte[1]);
        $this->assertStringNotContainsString(__('dashboard.delete'), $carte[1]);
    }
}
