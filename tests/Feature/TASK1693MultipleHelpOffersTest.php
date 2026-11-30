<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Message;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1693, bug W — une demande d'aide peut recevoir PLUSIEURS propositions.
 *
 * ## Le defaut
 *
 * « Tant que la demande n'est pas acceptee, elle doit rester dans
 * l'explorateur. Ainsi la personne peut avoir plusieurs propositions »
 * (arbitrage Cyril, 21/10). Elle en quittait l'explorateur des la PREMIERE
 * proposition, et ne pouvait donc en recevoir qu'une, de qui que ce soit.
 *
 * ## Le code avait ete pense pour plusieurs
 *
 * Trois indices concordants, mesures avant correction :
 *
 *   - aucune contrainte d'unicite sur `transactions.request_id` ;
 *   - la garde anti-doublon est conçue PAR PERSONNE (« VOUS avez deja une
 *     transaction en cours »), ce qui n'a de sens qu'avec plusieurs personnes ;
 *   - refuser ou annuler ROUVRAIT deja la demande.
 *
 * Une seule ligne imposait le contraire. Elle est deplacee de la PROPOSITION
 * vers l'ACCEPTATION.
 *
 * ## Les deux verrous tombent d'eux-memes
 *
 * L'explorateur (`scopeOpen`) et le formulaire « Proposer mon aide »
 * (`requests/show.blade.php:111`) s'appuient tous deux sur `status === 'open'`.
 * La demande restant ouverte jusqu'a l'acceptation, aucun des deux n'a eu
 * besoin d'etre touche — ce que ces tests verifient plutot que de le supposer.
 */
class TASK1693MultipleHelpOffersTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $demandeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1693w',
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->demandeur = $this->membre(500);

        Http::preventStrayRequests();
        Http::fake();
    }

    private function membre(int $points = 500): User
    {
        return User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
            'points_balance' => $points,
        ]);
    }

    private function demande(): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'user_id' => $this->demandeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => 'open',
            'title' => 'Demande ouverte aux propositions',
        ]);
    }

    private function proposer(ServiceRequest $demande, User $aidant, int $points = 20): Transaction
    {
        $this->actingAs($aidant)
            ->post(route('organization.transactions.store', ['organization' => $this->organization->slug]), [
                'request_id' => $demande->id,
                'points_proposed' => $points,
            ])
            ->assertRedirect()
            ->assertSessionMissing('error');

        return Transaction::where('request_id', $demande->id)->where('seller_id', $aidant->id)->sole();
    }

    private function accepter(Transaction $transaction): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->demandeur)
            ->patch(route('organization.transactions.approve', [
                'organization' => $this->organization->slug,
                'transaction' => $transaction,
            ]));
    }

    /** LA demande : la demande reste OUVERTE apres une premiere proposition. */
    public function test_a_request_stays_open_after_the_first_offer(): void
    {
        $demande = $this->demande();

        $this->proposer($demande, $this->membre());

        $this->assertSame('open', $demande->fresh()->status,
            'elle doit pouvoir recevoir d\'autres propositions');
    }

    /** Et elle reste dans l'explorateur, qui n'a pas eu besoin d'etre touche. */
    public function test_it_stays_in_the_explorer_after_the_first_offer(): void
    {
        $demande = $this->demande();
        $this->proposer($demande, $this->membre());

        $this->assertTrue(
            ServiceRequest::open()->where('id', $demande->id)->exists(),
            'le filtre de l\'explorateur s\'appuie sur `open` : il suffit que la demande le reste',
        );
    }

    /** Et son formulaire « Proposer mon aide » reste offert. */
    public function test_the_offer_form_stays_available_after_the_first_offer(): void
    {
        $demande = $this->demande();
        $this->proposer($demande, $this->membre());

        $html = $this->actingAs($this->membre())
            ->get(route('organization.requests.show', [
                'organization' => $this->organization->slug,
                'request' => $demande,
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(e(__('requests.show.propose_help')), $html);
    }

    /** Trois personnes proposent : les trois propositions existent. */
    public function test_three_people_can_offer_their_help(): void
    {
        $demande = $this->demande();

        foreach ([20, 25, 30] as $points) {
            $this->proposer($demande, $this->membre(), $points);
        }

        $this->assertSame(3, Transaction::where('request_id', $demande->id)->count());
        $this->assertSame('open', $demande->fresh()->status);
    }

    /**
     * TASK-1916 C2 — PLUSIEURS aidants (decision Cyril, 29/11) : accepter ne
     * pourvoit plus la demande. Elle reste ouverte, dans l'explorateur, et peut
     * recevoir d'autres propositions. Auparavant (T1693 bug W) l'acceptation la
     * passait `in_progress` et la sortait de l'explorateur.
     */
    public function test_accepting_keeps_the_request_open_in_the_explorer(): void
    {
        $demande = $this->demande();
        $retenue = $this->proposer($demande, $this->membre());

        $this->accepter($retenue)->assertRedirect();

        $this->assertSame('accepted', $retenue->fresh()->status);
        $this->assertSame('open', $demande->fresh()->status);
        $this->assertTrue(ServiceRequest::open()->where('id', $demande->id)->exists());
    }

    /**
     * TASK-1916 C2 — les autres propositions ne sont plus declinees d'office :
     * le demandeur peut accepter un deuxieme aidant.
     */
    public function test_competing_offers_stay_pending_and_can_be_accepted_too(): void
    {
        $demande = $this->demande();
        $premiere = $this->proposer($demande, $this->membre(), 20);
        $seconde = $this->proposer($demande, $this->membre(), 30);

        $this->accepter($premiere)->assertRedirect();
        $this->assertSame('pending', $seconde->fresh()->status);

        $this->accepter($seconde)->assertRedirect()->assertSessionMissing('error');

        $this->assertSame('accepted', $premiere->fresh()->status);
        $this->assertSame('accepted', $seconde->fresh()->status);
        $this->assertSame('open', $demande->fresh()->status);
    }

    /**
     * TASK-1916 C2 — « Ma demande est pourvue » ferme la demande et decline les
     * propositions encore EN ATTENTE, en le DISANT dans chaque fil : leur
     * laisser « Accepter / Decliner » sur une demande close serait le mensonge
     * d'interface corrige au bug L. L'echange deja accepte continue, sans
     * message.
     */
    public function test_marking_the_request_fulfilled_declines_pending_offers_and_tells_them(): void
    {
        $demande = $this->demande();
        $retenue = $this->proposer($demande, $this->membre(), 20);
        $enAttente = $this->proposer($demande, $this->membre(), 30);
        $this->accepter($retenue)->assertRedirect();

        $this->actingAs($this->demandeur)
            ->delete(route('organization.requests.destroy', [
                'organization' => $this->organization->slug,
                'request' => $demande,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('closed', $demande->fresh()->status);
        $this->assertSame('accepted', $retenue->fresh()->status);
        $this->assertSame('refused', $enAttente->fresh()->status);

        $this->assertDatabaseHas('messages', [
            'transaction_id' => $enAttente->id,
            'type' => 'system',
            'body' => __('messages.systeme.demande_pourvue'),
        ]);
        $this->assertSame(
            0,
            Message::where('transaction_id', $retenue->id)
                ->where('body', __('messages.systeme.demande_pourvue'))
                ->count(),
        );
    }

    /** Seul l'AUTEUR de la demande peut la declarer pourvue. */
    public function test_only_the_requester_can_mark_the_request_fulfilled(): void
    {
        $demande = $this->demande();
        $aidant = $this->membre();
        $proposition = $this->proposer($demande, $aidant);

        $this->actingAs($aidant)
            ->delete(route('organization.requests.destroy', [
                'organization' => $this->organization->slug,
                'request' => $demande,
            ]))
            ->assertForbidden();

        $this->assertSame('open', $demande->fresh()->status);
        $this->assertSame('pending', $proposition->fresh()->status);
    }

    /** TASK-1916 C2 — terminer un echange ne ferme plus la demande. */
    public function test_completing_an_exchange_does_not_close_the_request(): void
    {
        $demande = $this->demande();
        $retenue = $this->proposer($demande, $this->membre(), 20);
        $this->accepter($retenue)->assertRedirect();

        $this->actingAs($this->demandeur)
            ->patch(route('organization.transactions.complete', [
                'organization' => $this->organization->slug,
                'transaction' => $retenue,
            ]))
            ->assertRedirect();

        $this->assertSame('completed', $retenue->fresh()->status);
        $this->assertSame('open', $demande->fresh()->status);
        $this->assertSame(480, $this->demandeur->fresh()->points_balance, 'chaque aidant debite le demandeur');
    }

    /** Une demande pourvue ne recoit plus de proposition. */
    public function test_a_fulfilled_request_refuses_new_offers(): void
    {
        $demande = $this->demande();
        $demande->forceFill(['status' => 'closed'])->save();

        $this->actingAs($this->membre())
            ->post(route('organization.transactions.store', ['organization' => $this->organization->slug]), [
                'request_id' => $demande->id,
                'points_proposed' => 20,
            ])
            ->assertRedirect()
            ->assertSessionHas('error', __('requests.lifecycle.request_fulfilled'));

        $this->assertSame(0, Transaction::where('request_id', $demande->id)->count());
    }

    /**
     * LE risque cree par le multi-proposition, et ferme ici.
     *
     * Le solde n'etait verifie qu'a la PROPOSITION, et rien n'est reserve
     * entre les deux — les points ne bougent qu'a la fin de la prestation.
     * Trois offres de 20 points a quelqu'un qui en a 25 passent donc toutes,
     * et accepter la deuxieme mettrait son compte a decouvert. L'acceptation
     * est le moment ou l'engagement devient reel.
     */
    public function test_accepting_is_refused_when_the_balance_no_longer_covers_it(): void
    {
        $demande = $this->demande();
        $premiere = $this->proposer($demande, $this->membre(), 20);
        $seconde = $this->proposer($demande, $this->membre(), 20);

        // Le solde fond entre la proposition et la decision.
        $this->demandeur->forceFill(['points_balance' => 10])->save();

        $this->accepter($premiere)
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('pending', $premiere->fresh()->status);
        $this->assertSame('pending', $seconde->fresh()->status,
            'un refus d\'acceptation ne doit emporter aucune concurrente');
        $this->assertSame('open', $demande->fresh()->status);
    }

    /** Une offre de service n'est pas concernee : rien n'y change. */
    public function test_a_service_exchange_is_untouched_by_the_lifecycle(): void
    {
        $vendeur = $this->membre();
        $acheteur = $this->membre();

        $service = \App\Models\Service::factory()->create([
            'user_id' => $vendeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => 'active',
        ]);

        $this->actingAs($acheteur)
            ->post(route('organization.transactions.store', ['organization' => $this->organization->slug]), [
                'service_id' => $service->id,
                'points_proposed' => 20,
            ])
            ->assertRedirect();

        $transaction = Transaction::where('service_id', $service->id)->sole();

        // TASK-1693 bug S : sur une offre de service, c'est le vendeur qui decide.
        $this->actingAs($vendeur)
            ->patch(route('organization.transactions.approve', [
                'organization' => $this->organization->slug,
                'transaction' => $transaction,
            ]))
            ->assertRedirect();

        $this->assertSame('accepted', $transaction->fresh()->status);
        $this->assertNull($transaction->fresh()->request_id);
    }
}
