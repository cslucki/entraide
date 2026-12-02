<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1923 C5 (cahier Newsletter-relances, §5.3) — la newsletter ne part
 * plus aux emails non verifies ni aux comptes en attente de validation :
 * la meme regle que les nouveaux arrivants (`eligibleForLoop()`).
 */
class TASK1923NewsletterDestinatairesEligiblesTest extends TestCase
{
    use RefreshDatabase;

    public function test_ni_email_non_verifie_ni_compte_en_attente(): void
    {
        $avecValidation = Organization::factory()->create(['is_active' => true, 'requires_account_approval' => true]);
        $sansValidation = Organization::factory()->create(['is_active' => true, 'requires_account_approval' => false]);

        foreach ([$avecValidation, $sansValidation] as $org) {
            $auteur = User::factory()->create(['organization_id' => $org->id, 'newsletter_unsubscribed_at' => now()]);
            ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
                'organization_id' => $org->id, 'user_id' => $auteur->id, 'title' => 'Un coup de main',
            ]));
        }
        app()->forgetInstance('current_organization');

        $valide = User::factory()->create(['organization_id' => $avecValidation->id]);
        $nonVerifie = User::factory()->unverified()->create(['organization_id' => $avecValidation->id]);
        $enAttente = User::factory()->pendingApproval()->create(['organization_id' => $avecValidation->id]);
        // Une organisation qui n'exige pas de validation n'attend personne.
        $sansApprobation = User::factory()->pendingApproval()->create(['organization_id' => $sansValidation->id]);
        $nonVerifieAilleurs = User::factory()->unverified()->create(['organization_id' => $sansValidation->id]);

        $ids = app(BulkEmailSendService::class)->newsletterRecipients([], 3, 3)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->assertContains((string) $valide->id, $ids);
        $this->assertContains((string) $sansApprobation->id, $ids);
        $this->assertNotContains((string) $nonVerifie->id, $ids);
        $this->assertNotContains((string) $enAttente->id, $ids);
        $this->assertNotContains((string) $nonVerifieAilleurs->id, $ids);
        $this->assertCount(2, $ids);
    }
}
