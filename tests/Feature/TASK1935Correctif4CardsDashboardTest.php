<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1935 correctif 4 (demande Cyril, 05/12) — cards du tableau de bord :
 * « Clôturer », badge d'état hors de la zone des actions, « Modifier » seulement s'il est permis,
 * « Entraide en cours » sans les simples messages privés, titres raccourcis.
 */
class TASK1935Correctif4CardsDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private User $autre;

    private Category $categorie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935c4', 'is_active' => true, 'is_public' => true]);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now(), 'approved_at' => now()]);
        $this->autre = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now(), 'approved_at' => now(), 'first_name' => 'Alice', 'name' => 'Martin']);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
    }

    private function demande(string $statut = 'open', string $titre = 'Témoignages'): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'user_id' => $this->membre->id, 'organization_id' => $this->org->id,
            'category_id' => $this->categorie->id, 'status' => $statut, 'title' => $titre,
        ]);
    }

    private function dashboard(): string
    {
        return $this->actingAs($this->membre)->get(route('dashboard'))->assertOk()->getContent();
    }

    public function test_les_cards_portent_les_titres_courts_et_le_bouton_cloturer(): void
    {
        $this->demande();
        $html = $this->dashboard();

        $this->assertStringContainsString('Mes demandes', $html);
        $this->assertStringContainsString('Mes propositions', $html);
        $this->assertStringNotContainsString('Mes demandes d&#039;aide', $html);
        $this->assertStringNotContainsString('Mes propositions d&#039;aide', $html);

        $this->assertStringContainsString('>Clôturer</button>', $html);
        $this->assertStringNotContainsString('Ma demande est pourvue', $html);
    }

    public function test_l_etat_n_est_plus_une_pastille_collee_au_bouton(): void
    {
        $this->demande('open', 'Ouverte une');
        $this->demande('closed', 'Pourvue une');
        $html = $this->dashboard();

        // L'état se lit « ● Ouverte » : un point + le mot, jamais une pastille arrondie à fond coloré.
        $this->assertMatchesRegularExpression('#<span class="inline-flex items-center gap-1\.5 font-medium[^"]*"\s+data-dashboard-request-state="open"#s', $html);
        $this->assertDoesNotMatchRegularExpression('#rounded-full px-2 py-0\.5[^>]*data-dashboard-request-state#s', $html);

        // Et il est AVANT le bouton, dans le bloc de gauche (titre + méta), pas à côté des actions.
        $posEtat = strpos($html, 'data-dashboard-request-state="open"');
        $posBouton = strpos($html, 'data-dashboard-request-close=');
        $this->assertNotFalse($posEtat);
        $this->assertLessThan($posBouton, $posEtat);

        // Une demande pourvue n'offre plus de bouton.
        $this->assertSame(1, substr_count($html, 'data-dashboard-request-close='));
    }

    public function test_entraide_en_cours_ne_montre_pas_les_messages_prives(): void
    {
        $demande = $this->demande();
        $vraie = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->membre->id, 'seller_id' => $this->autre->id,
            'request_id' => $demande->id, 'service_id' => null, 'status' => 'accepted', 'points_proposed' => 20,
        ]);
        $directe = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->membre->id, 'seller_id' => $this->autre->id,
            'request_id' => null, 'service_id' => null, 'status' => 'pending', 'points_proposed' => 0,
        ]);

        $reponse = $this->actingAs($this->membre)->get(route('dashboard'))->assertOk();

        $this->assertSame([$vraie->id], $reponse->viewData('exchanges')->pluck('id')->all(), 'seule la vraie entraide');
        $this->assertContains($directe->id, $reponse->viewData('recentMessages')->pluck('id')->all(), 'la conversation directe reste dans la Messagerie');
        $html = $reponse->getContent();
        $this->assertStringContainsString('data-dashboard-exchange="'.$vraie->id.'"', $html);
        $this->assertStringNotContainsString('data-dashboard-exchange="'.$directe->id.'"', $html);
    }

    public function test_modifier_n_est_offert_que_s_il_est_permis_et_sinon_la_raison_est_dite(): void
    {
        $libre = $this->demande('open', 'Libre');
        $verrouillee = $this->demande('open', 'Verrouillee');
        Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->membre->id, 'seller_id' => $this->autre->id,
            'request_id' => $verrouillee->id, 'service_id' => null, 'status' => 'refused', 'points_proposed' => 20,
        ]);

        $htmlLibre = $this->actingAs($this->membre)->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $libre]))->assertOk()->getContent();
        $this->assertStringContainsString(route('organization.requests.edit', ['organization' => $this->org->slug, 'request' => $libre]), $htmlLibre);
        $this->assertStringNotContainsString('data-request-edit-locked', $htmlLibre);

        $htmlLock = $this->actingAs($this->membre)->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $verrouillee]))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('organization.requests.edit', ['organization' => $this->org->slug, 'request' => $verrouillee]), $htmlLock);
        $this->assertStringContainsString('data-request-edit-locked', $htmlLock);
        $this->assertStringContainsString('ne peut plus être modifiée', $htmlLock);

        // Et la route elle-même reste fermée : la règle n'a pas bougé.
        $this->actingAs($this->membre)->get(route('organization.requests.edit', ['organization' => $this->org->slug, 'request' => $verrouillee]))->assertForbidden();
    }
}
