<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 P3 (demande Cyril, 05/12) — sur la page de la demande, « tout le monde doit voir la
 * liste des répondants » comme sur le détail du tableau de bord, « et l'aidé aura les mêmes
 * boutons ».
 */
class TASK1935P03RepondantsVisiblesDeTousTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private User $visiteur;

    private ServiceRequest $demande;

    /** @var array<string, Transaction> */
    private array $echanges = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p3', 'is_active' => true, 'is_public' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();

        $this->aide = $this->membre('Cyril', 'AIDE');
        $this->visiteur = $this->membre('Vera', 'VISITEUSE');
        $this->demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'status' => 'open',
            'title' => 'Témoignages pour la newsletter',
        ]);

        foreach (['accepted' => 'ACCEPTE', 'pending' => 'ENATTENTE', 'completed' => 'TERMINE', 'refused' => 'DECLINE', 'cancelled' => 'ANNULE'] as $statut => $nom) {
            $this->echanges[$statut] = Transaction::factory()->create([
                'organization_id' => $this->org->id, 'buyer_id' => $this->aide->id, 'seller_id' => $this->membre('Aidant', $nom)->id,
                'request_id' => $this->demande->id, 'service_id' => null, 'status' => $statut, 'points_proposed' => 30,
            ]);
        }
    }

    private function membre(string $prenom, string $nom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'approved_at' => now(),
        ]);
    }

    private function page(User $qui): string
    {
        return $this->actingAs($qui)
            ->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $this->demande]))
            ->assertOk()->getContent();
    }

    private function fil(Transaction $echange): string
    {
        return route('organization.messages.show', ['organization' => $this->org->slug, 'transaction' => $echange]);
    }

    public function test_un_membre_quelconque_voit_les_personnes_aidantes_sans_acces_aux_conversations(): void
    {
        $html = $this->page($this->visiteur);

        $this->assertStringContainsString('data-request-respondents', $html);
        foreach (['accepted', 'pending', 'completed'] as $statut) {
            $this->assertStringContainsString('data-respondent="'.$this->echanges[$statut]->id.'"', $html, $statut);
            $this->assertStringNotContainsString($this->fil($this->echanges[$statut]), $html, 'pas de lien vers une conversation qui n\'est pas la sienne');
        }
        $this->assertStringContainsString('Aidant ACCEPTE', $html);
        // Une proposition déclinée ou annulée n'est pas affichée à toute l'organisation.
        foreach (['refused', 'cancelled'] as $statut) {
            $this->assertStringNotContainsString('data-respondent="'.$this->echanges[$statut]->id.'"', $html, $statut);
        }
        $this->assertStringNotContainsString('data-request-respondent-resume', $html);
    }

    public function test_l_aide_voit_toutes_les_propositions_avec_les_boutons_du_tableau_de_bord(): void
    {
        $html = $this->page($this->aide);

        foreach ($this->echanges as $statut => $echange) {
            $this->assertStringContainsString('data-respondent="'.$echange->id.'"', $html, $statut);
            $this->assertStringContainsString($this->fil($echange), $html, 'conversation offerte à l\'aidé : '.$statut);
        }
        // TASK-1935 P6 — la conversation s'ouvre par un BOUTON « Messagerie privée », plus par le
        // lien « Voir la conversation ».
        $this->assertSame(count($this->echanges), substr_count($html, 'data-respondent-conversation="'));
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote($this->fil($this->echanges['accepted']), '#').'"\s+data-respondent-conversation[^>]*data-bento-btn="soft"[^>]*>Messagerie privée</a>#', $html);
        $this->assertStringNotContainsString('Voir la conversation', $html);

        // « Reprendre » : offert sur la proposition déclinée, et elle seule.
        $this->assertSame(1, substr_count($html, 'data-request-respondent-resume'));
        $this->assertStringContainsString(
            route('organization.transactions.resume', ['organization' => $this->org->slug, 'transaction' => $this->echanges['refused']]),
            $html,
        );
    }

    public function test_un_aidant_decline_voit_sa_propre_ligne_et_sa_conversation_mais_pas_celle_des_autres(): void
    {
        $decline = $this->echanges['refused']->seller;

        $html = $this->page($decline);

        $this->assertStringContainsString('data-respondent="'.$this->echanges['refused']->id.'"', $html);
        $this->assertStringContainsString($this->fil($this->echanges['refused']), $html);
        $this->assertStringNotContainsString('data-respondent="'.$this->echanges['cancelled']->id.'"', $html);
        $this->assertStringNotContainsString($this->fil($this->echanges['accepted']), $html);
        $this->assertStringNotContainsString('data-request-respondent-resume', $html);
    }

    public function test_sans_personne_aidante_le_bloc_n_apparait_pas(): void
    {
        Transaction::query()->where('request_id', $this->demande->id)->delete();

        $this->assertStringNotContainsString('data-request-respondents', $this->page($this->visiteur));
    }
}
