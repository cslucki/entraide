<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-1910 C5 — carte « Stats » du profil (minutes + sablier, liens) et
 * page detaillee des echanges d'un membre.
 */
class TASK1910ProfilEchangesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $charlotte;

    private User $cyril;

    private User $visiteur;

    private ServiceRequest $demandeDeCyril;

    private Service $propositionDeCharlotte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1910-c5', 'is_active' => true, 'is_public' => true]);
        app()->instance('current_organization', $this->org);

        $this->charlotte = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Charlotte', 'points_balance' => 130]);
        $this->cyril = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Cyril']);
        $this->visiteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        // Le cas reel du jumeau : Charlotte aide Cyril sur SA demande d'aide.
        $this->demandeDeCyril = ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->cyril->id, 'title' => 'Aide pour Opco 2i']);
        $this->propositionDeCharlotte = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->charlotte->id, 'title' => 'Politique handicap', 'status' => 'active']);

        $echange = $this->echange(['request_id' => $this->demandeDeCyril->id, 'points_agreed' => 30]);
        Review::factory()->forTransaction($echange)->create(['reviewer_id' => $this->cyril->id, 'reviewed_id' => $this->charlotte->id, 'rating' => 5, 'comment' => 'Super aide']);
    }

    private function echange(array $attributs): Transaction
    {
        return Transaction::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'seller_id' => $this->charlotte->id,
            'buyer_id' => $this->cyril->id,
            'status' => 'completed',
            'completed_at' => now(),
            'points_proposed' => $attributs['points_agreed'] ?? 30,
        ], $attributs));
    }

    private function profil(): string
    {
        return $this->actingAs($this->visiteur)
            ->get(route('organization.profile.show', ['organization' => $this->org, 'user' => $this->charlotte->profileRouteKey()]))
            ->assertOk()->getContent();
    }

    private function page(array $query = []): TestResponse
    {
        return $this->actingAs($this->visiteur)
            ->get(route('organization.profile.exchanges', ['organization' => $this->org, 'user' => $this->charlotte->profileRouteKey()] + $query));
    }

    public function test_la_pastille_dit_des_minutes_avec_un_sablier(): void
    {
        $html = $this->profil();
        $debut = strpos($html, 'data-profile-temps');
        $pastille = substr($html, $debut, 900);

        $this->assertStringContainsString('130 min', $pastille);
        $this->assertStringNotContainsString('pts', $pastille);
        $this->assertStringNotContainsString('2 h 10', $pastille);
        $this->assertStringContainsString('M6 2h12M6 22h12', $pastille, 'Le sablier remplace le dollar.');
    }

    public function test_le_bilan_et_les_echanges_ouvrent_la_page_et_zero_fois_aide_disparait(): void
    {
        $html = $this->profil();
        $url = route('organization.profile.exchanges', ['organization' => $this->org, 'user' => $this->charlotte->profileRouteKey()]);

        $this->assertStringContainsString('href="'.$url.'"', $html);
        $this->assertStringContainsString('data-profile-exchanges-link', $html);
        $this->assertStringContainsString('data-entraide-bilan-personnes', $html);
        $this->assertStringNotContainsString('data-entraide-bilan-fois', $html, '« 0 fois aidé » ne s\'affiche pas.');
    }

    public function test_l_avis_dit_sur_quelle_annonce_portait_l_aide(): void
    {
        $html = $this->profil();
        $debut = strpos($html, 'data-review-listing');

        $this->assertNotFalse($debut);
        $segment = substr($html, $debut, 1200);
        $this->assertStringContainsString('Aide pour Opco 2i', $segment);
        $this->assertStringContainsString(route('organization.requests.show', ['organization' => $this->org, 'request' => $this->demandeDeCyril->id]), $segment);
    }

    public function test_la_page_liste_qui_a_ete_aide_et_sur_quelle_annonce(): void
    {
        $this->echange(['service_id' => $this->propositionDeCharlotte->id, 'points_agreed' => 45]);

        $html = $this->page()->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-exchange="'), 'Toutes les transactions de l\'aidante.');
        $this->assertStringContainsString('data-exchanges-section="given"', $html);
        $this->assertStringNotContainsString('data-exchanges-section="received"', $html, 'Aucune aide recue : la section est absente.');
        $this->assertStringContainsString('Aide pour Opco 2i', $html);
        $this->assertStringContainsString('Politique handicap', $html);
        $this->assertStringContainsString(route('organization.services.show', ['organization' => $this->org, 'service' => $this->propositionDeCharlotte->id]), $html);
        $this->assertStringContainsString(e($this->cyril->publicDisplayName()), $html);
    }

    public function test_le_bouton_d_une_proposition_filtre_ses_echanges(): void
    {
        $this->echange(['service_id' => $this->propositionDeCharlotte->id, 'points_agreed' => 45]);

        $this->assertStringContainsString('data-service-exchanges="'.$this->propositionDeCharlotte->id.'"', $this->profil());

        $html = $this->page(['proposition' => $this->propositionDeCharlotte->id])->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-exchange="'));
        $this->assertStringContainsString('data-exchanges-filter', $html);
        $this->assertStringNotContainsString('Aide pour Opco 2i', $html);
    }

    public function test_une_proposition_sans_echange_n_a_pas_de_bouton(): void
    {
        $this->assertStringNotContainsString('data-service-exchanges=', $this->profil());
    }

    public function test_l_aide_recue_apparait_quand_elle_existe(): void
    {
        $this->echange(['seller_id' => $this->cyril->id, 'buyer_id' => $this->charlotte->id, 'points_agreed' => 15]);

        $html = $this->page()->assertOk()->getContent();
        $this->assertStringContainsString('data-exchanges-section="received"', $html);
    }

    public function test_la_page_reste_dans_l_organisation(): void
    {
        $autreOrg = Organization::factory()->create(['slug' => 'autre-1910-c5', 'is_active' => true]);
        $etranger = User::factory()->complete()->create(['organization_id' => $autreOrg->id]);

        $this->actingAs($this->visiteur)
            ->get(route('organization.profile.exchanges', ['organization' => $this->org, 'user' => $etranger->id]))
            ->assertNotFound();

        // Une proposition qui n'est pas la sienne ne filtre rien : 404.
        $autre = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->cyril->id]);
        $this->page(['proposition' => $autre->id])->assertNotFound();
    }

    public function test_un_visiteur_non_connecte_est_refuse(): void
    {
        $this->get(route('organization.profile.exchanges', ['organization' => $this->org, 'user' => $this->charlotte->profileRouteKey()]))
            ->assertRedirect();
    }
}
