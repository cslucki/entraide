<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 P24 (demande Cyril, 05/12) — la page de SUIVI du tableau de bord (« Mes demandes »)
 * est la fiche de la demande, la même que la page publique : commentaires, pièces jointes en
 * carrés, personnes aidantes, boutons en bas, même largeur. Seule la barre du haut change : elle
 * ramène à « Mes demandes ».
 */
class TASK1935P24FicheDeSuiviTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p24', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
            'status' => 'open', 'budget_min' => 30, 'budget_max' => 60, 'skill_id' => null,
            'title' => 'Une demande suivie depuis le tableau de bord',
        ]);
        $this->demande->forceFill(['slug' => 'une-demande-suivie'])->saveQuietly();
        $this->demande->attachments()->create(['path' => 'request-attachments/photo.jpg', 'original_name' => 'photo.jpg', 'mime_type' => 'image/jpeg', 'size' => 10, 'order' => 0]);
    }

    public function test_la_page_de_suivi_d_une_demande_est_sa_fiche_avec_le_retour_vers_mes_demandes(): void
    {
        $suivi = $this->actingAs($this->auteur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->org->slug, 'serviceRequest' => 'une-demande-suivie']))
            ->assertOk()->assertViewIs('requests.show')->getContent();

        // La barre du haut : « Mes demandes », et la flèche y ramène.
        $this->assertStringContainsString('data-request-topbar-title>Mes demandes</span>', $suivi);
        $this->assertStringContainsString('href="'.route('organization.dashboard.requests', ['organization' => $this->org->slug]).'"', $suivi);

        // La fiche : l'état, la pièce jointe en carré, les boutons de l'auteur, les commentaires.
        $this->assertStringContainsString('data-request-state="open"', $suivi);
        $this->assertStringContainsString('data-pieces-groupe', $suivi);
        $this->assertStringContainsString('data-piece-genre="image"', $suivi);
        $this->assertStringContainsString('data-request-owner-actions', $suivi);
        $this->assertStringContainsString('data-request-close', $suivi);
        $this->assertStringContainsString('data-entraide-comments', $suivi);

        // Les liens de la fiche restent sous l'Organization (`consume.org` a retiré son slug de la route).
        $this->assertStringContainsString(route('organization.requests.edit', ['organization' => $this->org->slug, 'request' => $this->demande]), $suivi);

        // La page publique garde sa barre « Entraide » ; le contenu est le même.
        $public = $this->actingAs($this->auteur)
            ->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => 'une-demande-suivie']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-request-topbar-title>Entraide</span>', $public);
        $this->assertStringContainsString('data-request-state="open"', $public);
    }

    public function test_la_page_de_suivi_reste_reservee_a_l_auteur(): void
    {
        $autre = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->actingAs($autre)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->org->slug, 'serviceRequest' => 'une-demande-suivie']))
            ->assertForbidden();
    }

    /**
     * Les propositions : la page de suivi est la fiche publique (« Mes propositions » en haut), et
     * la fiche gagne ce qu'avait la demande — état, images en carrés, « Modifier » en bas, et les
     * personnes qui ont fait appel à la proposition.
     */
    public function test_la_page_de_suivi_d_une_proposition_est_sa_fiche_avec_les_personnes_aidees(): void
    {
        $proposition = Service::factory()->forUser($this->auteur)->forCategory(Category::factory()->create(['organization_id' => $this->org->id]))
            ->create(['organization_id' => $this->org->id, 'status' => 'active', 'title' => 'Une proposition suivie']);
        $proposition->forceFill(['slug' => 'une-proposition-suivie'])->saveQuietly();
        $proposition->images()->create(['path' => 'services/vitrine.jpg', 'order' => 0, 'organization_id' => $this->org->id]);

        $aide = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $refuse = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        foreach ([[$aide, 'pending'], [$refuse, 'refused']] as [$qui, $etat]) {
            Transaction::factory()->create([
                'organization_id' => $this->org->id, 'service_id' => $proposition->id,
                'buyer_id' => $qui->id, 'seller_id' => $this->auteur->id, 'status' => $etat,
            ]);
        }

        $suivi = $this->actingAs($this->auteur)
            ->get(route('organization.dashboard.services.detail', ['organization' => $this->org->slug, 'service' => 'une-proposition-suivie']))
            ->assertOk()->assertViewIs('services.show')->getContent();

        $this->assertStringContainsString('data-service-topbar-title>Mes propositions</span>', $suivi);
        $this->assertStringContainsString('href="'.route('organization.dashboard.services', ['organization' => $this->org->slug]).'"', $suivi);
        $this->assertStringContainsString('data-service-state="active"', $suivi);
        $this->assertStringContainsString('data-pieces-groupe', $suivi);
        $this->assertStringContainsString('data-service-owner-actions', $suivi);
        $this->assertStringContainsString('data-entraide-comments', $suivi);
        // L'auteur voit toutes les personnes qui ont fait appel à sa proposition, refusées comprises.
        $this->assertStringContainsString('data-service-respondents', $suivi);
        $this->assertStringContainsString(e($aide->full_name), $suivi);
        $this->assertStringContainsString(e($refuse->full_name), $suivi);

        // Un autre membre, sur la page publique : l'échange en cours, pas la demande refusée.
        $public = $this->actingAs(User::factory()->complete()->create(['organization_id' => $this->org->id]))
            ->get(route('organization.services.show', ['organization' => $this->org->slug, 'service' => 'une-proposition-suivie']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-service-topbar-title>Entraide</span>', $public);
        $this->assertStringContainsString(e($aide->full_name), $public);
        $this->assertStringNotContainsString(e($refuse->full_name), $public);
    }
}
