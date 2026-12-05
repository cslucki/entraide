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
 * TASK-1935 P26 (demande Cyril, 05/12, point 12) — depuis la fiche d'une demande (plusieurs
 * aidants) ou d'une proposition (plusieurs aidés), « Voir les conversations » ouvre la Messagerie
 * restreinte aux conversations de CETTE annonce.
 */
class TASK1935P26ConversationsDUneAnnonceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p26', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
    }

    private function membre(): User
    {
        return User::factory()->complete()->create(['organization_id' => $this->org->id]);
    }

    public function test_une_proposition_et_ses_aides_seulement(): void
    {
        $proposition = Service::factory()->forUser($this->auteur)->forCategory(Category::factory()->create(['organization_id' => $this->org->id]))
            ->create(['organization_id' => $this->org->id, 'status' => 'active', 'title' => 'Une proposition très demandée']);
        $proposition->forceFill(['slug' => 'une-proposition-tres-demandee'])->saveQuietly();

        $echanges = [];
        foreach (['completed', 'accepted', 'pending'] as $etat) {
            $echanges[$etat] = Transaction::factory()->create([
                'organization_id' => $this->org->id, 'service_id' => $proposition->id,
                'buyer_id' => $this->membre()->id, 'seller_id' => $this->auteur->id, 'status' => $etat,
            ]);
        }
        // Une autre conversation de l'auteur, hors de cette proposition.
        $ailleurs = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'service_id' => null, 'request_id' => null,
            'buyer_id' => $this->membre()->id, 'seller_id' => $this->auteur->id, 'status' => 'accepted',
        ]);

        // La fiche : le bouton ouvre d'abord un échange en cours (pas celui qui est terminé).
        $fiche = $this->actingAs($this->auteur)
            ->get(route('organization.dashboard.services.detail', ['organization' => $this->org->slug, 'service' => 'une-proposition-tres-demandee']))
            ->assertOk()->getContent();
        $lien = route('organization.messages.show', ['organization' => $this->org->slug, 'transaction' => $echanges['accepted'], 'annonce' => $proposition->id]);
        $this->assertStringContainsString('href="'.e($lien).'"', $fiche);
        $this->assertStringContainsString('data-service-conversations', $fiche);

        // La Messagerie : les trois conversations de la proposition, pas l'autre.
        $page = $this->actingAs($this->auteur)->get($lien)->assertOk()->getContent();
        $this->assertStringContainsString('data-messages-annonce="'.$proposition->id.'"', $page);
        $this->assertStringContainsString('Une proposition très demandée', $page);
        foreach ($echanges as $echange) {
            $this->assertStringContainsString(e(route('organization.messages.show', ['organization' => $this->org->slug, 'transaction' => $echange, 'annonce' => $proposition->id])), $page);
        }
        $this->assertStringNotContainsString('/messages/'.$ailleurs->id, $page);

        // Sans le filtre, tout revient.
        $this->actingAs($this->auteur)->get(route('organization.messages.index', ['organization' => $this->org->slug]))
            ->assertOk()->assertSee('/messages/'.$ailleurs->id, false);

        // Un autre membre ne voit pas le bouton.
        $this->actingAs($this->membre())
            ->get(route('organization.services.show', ['organization' => $this->org->slug, 'service' => 'une-proposition-tres-demandee']))
            ->assertOk()->assertDontSee('data-service-conversations', false);
    }

    public function test_une_demande_et_ses_aidants_seulement(): void
    {
        $demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
            'status' => 'open', 'title' => 'Une demande à plusieurs aidants',
        ]);
        $demande->forceFill(['slug' => 'une-demande-a-plusieurs-aidants'])->saveQuietly();
        foreach (['refused', 'accepted'] as $etat) {
            Transaction::factory()->create([
                'organization_id' => $this->org->id, 'request_id' => $demande->id, 'service_id' => null,
                'buyer_id' => $this->auteur->id, 'seller_id' => $this->membre()->id, 'status' => $etat,
            ]);
        }

        $fiche = $this->actingAs($this->auteur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->org->slug, 'serviceRequest' => 'une-demande-a-plusieurs-aidants']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-request-conversations', $fiche);
        $this->assertStringContainsString('annonce='.$demande->id, $fiche);

        $page = $this->actingAs($this->auteur)
            ->get(route('organization.messages.index', ['organization' => $this->org->slug, 'annonce' => $demande->id]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-messages-annonce="'.$demande->id.'"', $page);
        // Les deux aidants, chacun une fois (la liste est rendue pour le téléphone et pour l'ordinateur).
        preg_match_all('#/messages/([0-9a-f-]{36})\?annonce=#', $page, $m);
        $this->assertCount(2, array_unique($m[1]));
    }

    public function test_une_annonce_ou_je_n_ai_aucun_echange_ne_filtre_rien(): void
    {
        $autre = Service::factory()->forUser($this->membre())->forCategory(Category::factory()->create(['organization_id' => $this->org->id]))
            ->create(['organization_id' => $this->org->id, 'status' => 'active', 'title' => 'Titre à ne pas dévoiler']);

        $this->actingAs($this->auteur)
            ->get(route('organization.messages.index', ['organization' => $this->org->slug, 'annonce' => $autre->id]))
            ->assertOk()
            ->assertDontSee('data-messages-annonce=', false)
            ->assertDontSee('Titre à ne pas dévoiler');
    }
}
