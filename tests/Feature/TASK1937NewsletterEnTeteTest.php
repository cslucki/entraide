<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\EmailHeader;
use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1937 etape 3 (demande Cyril, 07/12) — case « Inclure l'en-tete » de la newsletter : l'en-tete
 * de l'organisation du membre remplace la ligne de titre ; sans en-tete, ou sans la case, rien ne change.
 */
class TASK1937NewsletterEnTeteTest extends TestCase
{
    use RefreshDatabase;

    private const EN_TETE = '<div style="color:#0c2c52">EN-TETE-OFSH-TEST</div>';

    private Organization $org;

    private User $admin;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'OFSH test']);
        $this->admin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id]);
        $this->membre->forceFill(['created_at' => now()->subDays(40)])->save();
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Sidonie']);
        EmailHeader::create(['organization_id' => $this->org->id, 'html' => self::EN_TETE]);
        app()->forgetInstance('current_organization');
    }

    private function formulaire(array $en_plus = []): array
    {
        return $en_plus + ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3, 'newcomer_count' => 6, 'newcomer_since' => '14'];
    }

    private function apercu(array $en_plus): string
    {
        return $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaire($en_plus + ['locale' => 'fr']))->assertOk()->json('html');
    }

    public function test_la_case_pose_l_en_tete_a_la_place_du_titre(): void
    {
        $html = $this->apercu(['include_header' => true]);

        $this->assertStringContainsString('EN-TETE-OFSH-TEST', $html);
        $this->assertStringNotContainsString('class="header"', $html);
    }

    public function test_sans_la_case_l_habillage_standard_reste(): void
    {
        $html = $this->apercu([]);

        $this->assertStringNotContainsString('EN-TETE-OFSH-TEST', $html);
        $this->assertStringContainsString('class="header"', $html);
    }

    public function test_une_organisation_sans_en_tete_garde_le_titre_meme_avec_la_case(): void
    {
        EmailHeader::query()->delete();

        $html = $this->apercu(['include_header' => true]);

        $this->assertStringContainsString('class="header"', $html);
    }

    public function test_l_envoi_enregistre_la_case_et_l_email_porte_l_en_tete(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaire(['include_header' => '1']))->assertRedirect();

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();
        $this->assertTrue($send->include_header);

        app(BulkEmailSendService::class)->sendNextBatch($send, 50);

        $this->assertStringContainsString('EN-TETE-OFSH-TEST', EmailLog::where('user_id', $this->membre->id)->firstOrFail()->body_html);
    }

    public function test_la_page_de_l_envoi_dit_la_signature_et_l_en_tete(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaire(['include_header' => '1', 'signature' => 'Cyril pour {{ organization_name }}']));
        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();

        $this->actingAs($this->admin)->get(route('admin.newsletter.show', $send))->assertOk()
            ->assertSee('data-admin-newsletter-show-header', false)
            ->assertSee('signature « Cyril pour {{ organization_name }} »', false);
    }
}
