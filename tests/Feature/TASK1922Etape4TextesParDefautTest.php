<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use App\Notifications\TransactionStatusChanged;
use App\Services\OrganizationInvitationMailer;
use App\Services\Transactions\TransactionProposalMailer;
use App\Support\Email\TexteParDefaut;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-1922 étape 4 — quand aucun gabarit ne répond, le repli dit ce que
 * dirait le gabarit : le texte par défaut du catalogue, dans la langue du
 * destinataire, rendu avec les mêmes variables.
 *
 * Tests réduits au minimum (consigne de Cyril, 30/11) : un cas par chemin
 * d'envoi (`GabaritEmail`, notification, statut d'entraide, invitation).
 */
class TASK1922Etape4TextesParDefautTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private User $aidant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922d', 'name' => 'Entraide du Quartier', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->aide = $this->membre('Camille', 'DURAND', 'en');
        $this->aidant = $this->membre('Cyril', 'SLUCKI', 'fr');
    }

    private function membre(string $prenom, string $nom, string $langue): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'preferred_locale' => $langue, 'points_balance' => 200,
        ]);
    }

    /** Aucun gabarit ne répond : ni global, ni propre à l'organisation. */
    private function sansGabarit(string ...$slugs): void
    {
        SystemEmailTemplate::query()->whereIn('slug', $slugs)->delete();
    }

    public function test_chaque_texte_par_defaut_est_la_copie_exacte_du_catalogue(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();

        foreach (['fr', 'en'] as $langue) {
            $textes = trans(TexteParDefaut::FICHIER, [], $langue);
            // TASK-1934 C4.c : +1 (`blog_comment_by_user`). TASK-1942 : +1 (`comment_mention_created`).
            // TASK-1950 C10 : +1 (`blog_post_mention_created`).
            $this->assertCount(34, $textes, $langue);

            foreach ($textes as $slug => $texte) {
                $this->assertArrayHasKey($slug, $catalogue);
                $this->assertSame($catalogue[$slug]['subject_'.$langue], $texte['subject'], $slug.' '.$langue);
                $this->assertSame($catalogue[$slug]['content_html_'.$langue], $texte['body'], $slug.' '.$langue);
            }
        }
    }

    public function test_gabarit_email_rend_le_texte_par_defaut_dans_la_langue_du_destinataire(): void
    {
        $demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'title' => 'Réparer un vélo', 'status' => 'open',
        ]);
        $entraide = Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create([
            'organization_id' => $this->org->id, 'request_id' => $demande->id, 'service_id' => null,
            'status' => 'pending', 'points_proposed' => 20,
        ]);
        $this->sansGabarit('transaction_help_offered', 'transaction_proposal_created');

        $rendu = app(TransactionProposalMailer::class)->compose($entraide, $this->aide, $this->aidant, 'https://exemple.test/x', 'en');

        $this->assertNotNull($rendu['fallback_reason'], 'le repli reste diagnostiqué');
        $this->assertSame('Cyril S. offers to help you', $rendu['subject']);
        $this->assertStringContainsString('Hello Camille,', $rendu['body']);
        $this->assertStringContainsString('Reply to Cyril</a>', $rendu['body']);
        $this->assertStringNotContainsString('Someone', $rendu['body']);
    }

    public function test_une_notification_rend_le_texte_par_defaut_et_plus_la_vue_blade(): void
    {
        $service = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->aide->id, 'title' => 'Réparer un vélo']);
        $entraide = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->aidant->id, 'seller_id' => $this->aide->id,
            'service_id' => $service->id, 'request_id' => null, 'points_proposed' => 20, 'status' => 'pending',
        ]);
        $message = Message::query()->create([
            'transaction_id' => $entraide->id, 'sender_id' => $this->aidant->id,
            'organization_id' => $this->org->id, 'body' => 'Je peux passer samedi.',
        ]);
        $this->sansGabarit('new_message');

        $mail = (new NewMessageReceived($entraide, $message))->toMail($this->aide);
        $html = html_entity_decode((string) $mail->render(), ENT_QUOTES | ENT_HTML5);

        $this->assertSame('Cyril S. wrote to you about “Réparer un vélo”', $mail->subject);
        $this->assertStringContainsString('Hello Camille,', $html);
        $this->assertStringContainsString('Reply to Cyril', $html);
        // L'ancienne vue Blade : titre et pied de page en français écrit en dur.
        $this->assertStringNotContainsString('Nouveau message reçu', $html);
        $this->assertStringNotContainsString('SLUCKI', $html);
    }

    public function test_le_statut_d_entraide_rend_le_texte_dedie_par_defaut(): void
    {
        $demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'title' => 'Réparer un vélo', 'status' => 'open',
        ]);
        $entraide = Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create([
            'organization_id' => $this->org->id, 'request_id' => $demande->id, 'service_id' => null,
            'status' => 'refused', 'points_proposed' => 20,
        ]);
        $this->sansGabarit('entraide_declined', 'transaction_status_changed');

        $mail = (new TransactionStatusChanged($entraide->fresh()))->toMail($this->aidant);

        $this->assertSame("Camille D. t’a répondu pour «\u{00A0}Réparer un vélo\u{00A0}»", $mail->subject);
        $this->assertStringContainsString('/org/org-1922d/explorer', (string) $mail->render());
    }

    public function test_l_invitation_rend_le_texte_par_defaut_dans_la_langue_de_l_invitation(): void
    {
        config(['mail.default' => 'array']);
        Mail::forgetMailers();
        $this->sansGabarit('organization_invitation');
        $invitation = OrganizationInvitation::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $this->aidant->id,
            'recipient_first_name' => 'Camille', 'recipient_name' => 'DURAND', 'locale' => 'en',
        ]);

        app(OrganizationInvitationMailer::class)->send($invitation);

        $envoi = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('Cyril SLUCKI invites you to join Entraide du Quartier', $envoi->getSubject());
        $this->assertStringContainsString('<p>Hello Camille,</p>', (string) $envoi->getHtmlBody());
    }
}
