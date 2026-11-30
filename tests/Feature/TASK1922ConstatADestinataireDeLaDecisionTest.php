<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionStatusChangedEmail;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1922 constat A — l'email « Aide acceptée » / « Déclinée » part à la
 * personne qui a PROPOSÉ, jamais à celle qui vient de décider.
 *
 * Sur une demande d'aide, c'est l'aidé (`buyer_id`) qui décide
 * (`Transaction::decisionMakerId()`). Envoyer à `buyer_id` lui envoyait
 * l'email de sa propre décision, et l'aidant n'était pas prévenu.
 */
class TASK1922ConstatADestinataireDeLaDecisionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $aide;

    private User $aidant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'org-1922a', 'is_active' => true]);
        $this->aide = $this->membre();
        $this->aidant = $this->membre();
        app()->instance('current_organization', $this->organization);
        Http::preventStrayRequests();
        Http::fake();
        Queue::fake();
    }

    private function membre(): User
    {
        return User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
            'points_balance' => 500,
        ]);
    }

    /** L'aidant répond à la demande de l'aidé : l'aidé décide. */
    private function reponseAUneDemande(): Transaction
    {
        $demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => 'open',
        ]);

        return Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create([
            'organization_id' => $this->organization->id,
            'request_id' => $demande->id,
            'service_id' => null,
            'status' => 'pending',
            'points_proposed' => 20,
        ]);
    }

    /** L'aidé demande l'aide proposée par l'aidant : l'aidant décide. */
    private function demandeSurUneProposition(): Transaction
    {
        $service = Service::factory()->forUser($this->aidant)->create(['organization_id' => $this->organization->id]);

        return Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create([
            'organization_id' => $this->organization->id,
            'service_id' => $service->id,
            'request_id' => null,
            'status' => 'pending',
            'points_proposed' => 20,
        ]);
    }

    private function decider(User $qui, Transaction $transaction, string $action): void
    {
        $this->actingAs($qui)
            ->patch(route('organization.transactions.'.$action, [
                'organization' => $this->organization->slug,
                'transaction' => $transaction,
            ]))
            ->assertRedirect();

        $this->assertSame($action === 'approve' ? 'accepted' : 'refused', $transaction->fresh()->status,
            'précondition : la décision est bien enregistrée');
    }

    private function assertEmailUniquementPour(User $destinataire, Transaction $transaction, string $statut): void
    {
        Queue::assertPushed(SendTransactionStatusChangedEmail::class, 1);
        Queue::assertPushed(fn (SendTransactionStatusChangedEmail $job): bool => $job->transactionId === (string) $transaction->id
            && $job->recipientId === (string) $destinataire->id
            && $job->expectedStatus === $statut);
    }

    public function test_sur_une_demande_l_aidant_est_prevenu_que_son_aide_est_acceptee(): void
    {
        $transaction = $this->reponseAUneDemande();
        $this->assertSame($this->aide->id, $transaction->decisionMakerId(), 'précondition : l\'aidé décide');

        $this->decider($this->aide, $transaction, 'approve');

        $this->assertEmailUniquementPour($this->aidant, $transaction, 'accepted');
    }

    public function test_sur_une_demande_l_aidant_est_prevenu_que_son_aide_est_declinee(): void
    {
        $transaction = $this->reponseAUneDemande();

        $this->decider($this->aide, $transaction, 'refuse');

        $this->assertEmailUniquementPour($this->aidant, $transaction, 'refused');
    }

    public function test_sur_une_proposition_l_aide_reste_le_destinataire(): void
    {
        $transaction = $this->demandeSurUneProposition();
        $this->assertSame($this->aidant->id, $transaction->decisionMakerId(), 'précondition : l\'aidant décide');

        $this->decider($this->aidant, $transaction, 'approve');

        $this->assertEmailUniquementPour($this->aide, $transaction, 'accepted');
    }
}
