<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\BulkEmailSendRecipient;
use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * TASK-1923 C2 — les nouveaux arrivants dans l'envoi de la newsletter :
 * nombre et periode enregistres sur l'envoi, periode comptee depuis la
 * derniere newsletter recue par l'organisation, seul arrivant ecarte.
 */
class TASK1923NewsletterArrivantsEnvoiTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'Org arrivants']);
        // Ni demande, ni proposition, ni billet, ni evenement : seuls des arrivants.
        $this->admin = $this->membre($this->org, 'Admin', 60, ['is_admin' => true]);

        // Le gabarit ne porte le bloc qu'a partir de C3 : on l'y pose ici.
        SystemEmailTemplate::query()->where('slug', BulkEmailSendService::NEWSLETTER_SLUG)->get()
            ->each(fn (SystemEmailTemplate $g) => $g->forceFill(['content_html' => $g->content_html.'{nouveaux_arrivants;6}'])->save());

        app()->forgetInstance('current_organization');
    }

    private function membre(Organization $org, string $prenom, int $ilYaJours, array $attributs = []): User
    {
        $membre = User::factory()->create($attributs + ['organization_id' => $org->id, 'first_name' => $prenom, 'name' => 'Durand']);
        $membre->forceFill(['created_at' => now()->subDays($ilYaJours)])->save();

        return $membre;
    }

    /** Une newsletter passee, creee il y a N jours, avec une ligne par destinataire. */
    private function newsletterPassee(int $ilYaJours, array $destinataires): BulkEmailSend
    {
        $send = BulkEmailSend::factory()->create([
            'content_source' => BulkEmailSend::CONTENT_SOURCE_NEWSLETTER,
            'content_format' => null,
            'content_raw' => null,
            'status' => BulkEmailSend::STATUS_COMPLETED,
            'created_by' => $this->admin->id,
        ]);
        $send->forceFill(['created_at' => now()->subDays($ilYaJours)])->save();

        foreach ($destinataires as [$user, $statut]) {
            BulkEmailSendRecipient::factory()->create(['bulk_email_send_id' => $send->id, 'user_id' => $user->id, 'status' => $statut]);
        }

        return $send;
    }

    public function test_des_arrivants_suffisent_et_le_seul_arrivant_ne_recoit_rien(): void
    {
        $ancien = $this->membre($this->org, 'Ancien', 40);
        $nouveau = $this->membre($this->org, 'Nouveau', 1, ['city' => 'Nantes']);

        $service = app(BulkEmailSendService::class);
        $send = $service->createNewsletterSend([
            'organization_ids' => [$this->org->id], 'subject' => null, 'demand_count' => 3, 'offer_count' => 3,
            'newcomer_count' => 6, 'newcomer_since' => '14',
        ], $this->admin);

        $this->assertSame(6, $send->newcomer_count);
        $this->assertSame('14', $send->newcomer_since);
        $this->assertSame(3, $send->total_recipients, 'Admin, ancien et nouveau : l organisation a un arrivant a accueillir.');

        $service->sendNextBatch($send, 50);

        $pourAncien = EmailLog::where('user_id', $ancien->id)->firstOrFail();
        $this->assertStringContainsString('Ils viennent de nous rejoindre', $pourAncien->body_html);
        $this->assertStringContainsString('Nouveau D.', $pourAncien->body_html);
        $this->assertStringContainsString('Nantes', $pourAncien->body_html);

        // Lui-meme est son seul contenu : rien n'est envoye, la ligne est ecartee.
        $this->assertSame(0, EmailLog::where('user_id', $nouveau->id)->count());
        $this->assertSame(BulkEmailSendRecipient::STATUS_SKIPPED, BulkEmailSendRecipient::where('user_id', $nouveau->id)->value('status'));
        $this->assertSame(2, $send->fresh()->sent_count);
    }

    public function test_sans_arrivants_demandes_l_envoi_ne_change_pas(): void
    {
        $this->membre($this->org, 'Nouveau', 1);

        $send = app(BulkEmailSendService::class)->createNewsletterSend([
            'organization_ids' => [$this->org->id], 'subject' => null, 'demand_count' => 3, 'offer_count' => 3,
        ], $this->admin);

        $this->assertSame(0, $send->newcomer_count);
        $this->assertSame(BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER, $send->newcomer_since);
        $this->assertSame(0, $send->total_recipients, 'Rien a montrer : personne n est vise, comme avant.');
    }

    public function test_la_periode_part_de_la_derniere_newsletter_recue_par_l_organisation(): void
    {
        $autre = Organization::factory()->create(['is_active' => true]);
        $sansHistoire = Organization::factory()->create(['is_active' => true]);
        $ici = $this->membre($this->org, 'Ici', 50);
        $ailleurs = $this->membre($autre, 'Ailleurs', 50);

        $recue = $this->newsletterPassee(10, [[$ici, BulkEmailSendRecipient::STATUS_SENT]]);
        $this->newsletterPassee(3, [[$ailleurs, BulkEmailSendRecipient::STATUS_SENT]]);
        $this->newsletterPassee(2, [[$ici, BulkEmailSendRecipient::STATUS_SKIPPED]]);

        $service = app(BulkEmailSendService::class);
        $send = $service->createNewsletterSend([
            'organization_ids' => [], 'subject' => null, 'demand_count' => 0, 'offer_count' => 0,
            'newcomer_count' => 6, 'newcomer_since' => BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER,
        ], $this->admin);

        $this->assertSame($recue->created_at->getTimestamp(), $service->arrivesDepuis($send, $this->org)->getTimestamp(),
            'Ni celle d une autre organisation, ni celle que personne d ici n a recue.');
        $this->assertSame($send->created_at->copy()->subDays(7)->getTimestamp(), $service->arrivesDepuis($send, $sansHistoire)->getTimestamp(),
            'Aucune newsletter recue : les 7 derniers jours.');

        // Un lot traite trois jours plus tard compte la MEME periode.
        $this->travel(3)->days();
        $quatorze = BulkEmailSend::factory()->create([
            'content_source' => BulkEmailSend::CONTENT_SOURCE_NEWSLETTER, 'newcomer_since' => '14', 'created_by' => $this->admin->id,
        ]);
        $this->travel(5)->days();
        $this->assertSame($quatorze->created_at->copy()->subDays(14)->getTimestamp(), app(BulkEmailSendService::class)->arrivesDepuis($quatorze->fresh(), $this->org)->getTimestamp());
        $this->assertSame($recue->created_at->getTimestamp(), app(BulkEmailSendService::class)->arrivesDepuis($send->fresh(), $this->org)->getTimestamp());
    }

    public function test_une_periode_inconnue_est_refusee(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BulkEmailSend::factory()->create(['newcomer_since' => '9', 'created_by' => $this->admin->id]);
    }

    public function test_l_ecran_enregistre_le_nombre_et_la_periode(): void
    {
        $this->membre($this->org, 'Nouveau', 1);
        $formulaire = ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3];

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $formulaire + ['newcomer_count' => 4, 'newcomer_since' => '30'])->assertRedirect();
        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();
        $this->assertSame(4, $send->newcomer_count);
        $this->assertSame('30', $send->newcomer_since);

        $this->actingAs($this->admin)->from(route('admin.newsletter'))
            ->post(route('admin.newsletter.store'), $formulaire + ['newcomer_count' => 4, 'newcomer_since' => '9', 'confirm_repeat' => '1'])
            ->assertSessionHasErrors('newcomer_since');

        $apercu = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $formulaire + ['newcomer_count' => 6, 'locale' => 'fr'])->assertOk()->json();
        $this->assertStringContainsString('Nouveau D.', $apercu['html']);
        $this->assertSame(2, $apercu['recipients'], 'Admin et nouveau.');
    }
}
