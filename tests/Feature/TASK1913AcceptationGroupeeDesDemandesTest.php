<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\LoopJoinRequest;
use App\Models\LoopMember;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1913 C2 — le SuperAdmin accepte en une fois plusieurs demandes
 * d'adhesion d'une meme personne : une notification in-app par Boucle, ni
 * email ni Push par Boucle, UN seul email groupe (gabarit global FR/EN),
 * envoye quelle que soit la preference email.
 */
class TASK1913AcceptationGroupeeDesDemandesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    private User $demandeur;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['mail.default' => 'array']);
        Mail::forgetMailers();

        $this->org = Organization::factory()->create(['slug' => 'org-1913-c2', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->demandeur = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Ludo', 'preferred_locale' => 'fr']);
    }

    private function demande(User $qui, string $nomDeBoucle): LoopJoinRequest
    {
        $proprietaire = User::factory()->create(['organization_id' => $this->org->id]);
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $proprietaire->id, 'name' => $nomDeBoucle]);
        LoopMember::create([
            'loop_id' => $boucle->id, 'user_id' => $proprietaire->id,
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(), 'organization_id' => $this->org->id,
        ]);

        return LoopJoinRequest::create([
            'organization_id' => $this->org->id,
            'loop_id' => $boucle->id,
            'user_id' => $qui->id,
            'status' => LoopJoinRequest::STATUS_PENDING,
        ]);
    }

    public function test_la_carte_reunit_les_demandes_d_une_meme_personne(): void
    {
        $this->demande($this->demandeur, 'Boucle Un');
        $this->demande($this->demandeur, 'Boucle Deux');
        $this->demande(User::factory()->create(['organization_id' => $this->org->id]), 'Boucle Seule');

        $html = $this->actingAs($this->superAdmin)->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-marqueur="demandes-groupe"'));
        $this->assertSame(2, substr_count($html, 'data-marqueur="demande-selection"'), 'Seules les 2 demandes groupees ont une case.');
        $this->assertSame(1, substr_count($html, 'data-marqueur="demandes-accepter-selection"'));
        $this->assertSame(3, substr_count($html, 'data-marqueur="demande-accepter"'), 'Chaque ligne garde son bouton Accepter.');
    }

    public function test_accepter_la_selection_envoie_un_seul_email(): void
    {
        $un = $this->demande($this->demandeur, 'Boucle Un');
        $deux = $this->demande($this->demandeur, 'Boucle Deux');
        $nonCochee = $this->demande($this->demandeur, 'Boucle Trois');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.loops.join-requests.accept-selection'), ['demandes' => [$un->id, $deux->id]])
            ->assertRedirect()
            ->assertSessionHas('success');

        foreach ([$un, $deux] as $demande) {
            $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $demande->fresh()->status);
            $this->assertTrue(LoopMember::where('loop_id', $demande->loop_id)->where('user_id', $this->demandeur->id)->where('status', 'active')->exists());
        }
        $this->assertSame(LoopJoinRequest::STATUS_PENDING, $nonCochee->fresh()->status, 'Une demande non cochee reste en attente.');

        // Une notification in-app par Boucle, sans livraison email ni Push.
        $notifications = MemberNotification::where('recipient_id', $this->demandeur->id)
            ->where('notification_key', NotificationCatalogue::LOOP_JOIN_REQUEST_ACCEPTED)->pluck('id');
        $this->assertCount(2, $notifications);
        $this->assertDatabaseMissing('member_notification_deliveries', ['channel' => NotificationCatalogue::CHANNEL_EMAIL]);
        $this->assertDatabaseMissing('member_notification_deliveries', ['channel' => NotificationCatalogue::CHANNEL_WEB_PUSH]);

        // UN email groupe, qui nomme les deux Boucles.
        $messages = array_values(Mail::mailer()->getSymfonyTransport()->messages()->all());
        $this->assertCount(1, $messages);
        $this->assertSame($this->demandeur->email, $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());
        $corps = $messages[0]->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Boucle Un et Boucle Deux', $corps);
        $this->assertStringContainsString('/org/org-1913-c2/loops', $corps);
        $this->assertStringNotContainsString('Boucle Trois', $corps);
        $this->assertStringContainsString('2 Boucles', $messages[0]->getOriginalMessage()->getSubject());

        $log = EmailLog::where('to_email', $this->demandeur->email)->sole();
        $this->assertSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertSame('system_email_template', $log->data['template_used']);
    }

    public function test_une_seule_demande_cochee_suit_le_chemin_habituel(): void
    {
        $un = $this->demande($this->demandeur, 'Boucle Un');

        $this->actingAs($this->superAdmin)
            ->post(route('admin.loops.join-requests.accept-selection'), ['demandes' => [$un->id]])
            ->assertRedirect();

        $this->assertSame(LoopJoinRequest::STATUS_ACCEPTED, $un->fresh()->status);
        $this->assertDatabaseHas('member_notification_deliveries', ['channel' => NotificationCatalogue::CHANNEL_EMAIL]);
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
    }

    public function test_un_non_superadmin_ne_peut_pas_accepter(): void
    {
        $un = $this->demande($this->demandeur, 'Boucle Un');
        $deux = $this->demande($this->demandeur, 'Boucle Deux');
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($membre)
            ->post(route('admin.loops.join-requests.accept-selection'), ['demandes' => [$un->id, $deux->id]])
            ->assertForbidden();

        $this->assertSame(LoopJoinRequest::STATUS_PENDING, $un->fresh()->status);
    }
}
