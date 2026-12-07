<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1937 etape 1 (demande Cyril, 07/12) — la newsletter peut porter une signature propre a
 * l'envoi, saisie sur `/admin/newsletter` ; vide, la signature automatique reste.
 */
class TASK1937NewsletterSignatureTest extends TestCase
{
    use RefreshDatabase;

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
        // Un arrivant recent : la newsletter a du contenu a montrer.
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Sidonie']);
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

    public function test_la_signature_saisie_remplace_la_signature_automatique_dans_l_apercu(): void
    {
        $html = $this->actingAs($this->admin)
            ->postJson(route('admin.newsletter.preview'), $this->formulaire(['signature' => 'Cyril, pour {{ organization_name }}', 'locale' => 'fr']))
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('Cyril, pour OFSH test', $html);
        $this->assertStringNotContainsString('L’équipe OFSH test', $html);
    }

    public function test_sans_signature_la_signature_automatique_reste(): void
    {
        // Ni responsable ni tagline : la signature automatique, sans deuxieme ligne.
        $this->org->forceFill(['admin_id' => null, 'platform_tagline' => ''])->save();

        $html = $this->apercu([]);

        $this->assertStringContainsString('L’équipe OFSH test', $html);
        $this->assertStringNotContainsString('<em>', $html);
    }

    public function test_par_defaut_le_responsable_puis_la_tagline_en_italique(): void
    {
        $responsable = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Claire', 'name' => 'Lumière']);
        $this->org->forceFill(['admin_id' => $responsable->id, 'platform_tagline' => 'Former autrement'])->save();

        $html = $this->apercu([]);

        $this->assertMatchesRegularExpression('#<strong[^>]*>Claire Lumi[^<]*</strong>\s*<br[^>]*>\s*<em[^>]*>Former autrement</em>#u', $html);
    }

    public function test_les_deux_lignes_saisies_remplacent_responsable_et_tagline(): void
    {
        $responsable = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Claire', 'name' => 'Lumière']);
        $this->org->forceFill(['admin_id' => $responsable->id, 'platform_tagline' => 'Former autrement'])->save();

        $html = $this->apercu(['signature' => 'Cyril Lucki', 'signature_tagline' => 'Pour {{ organization_name }}']);

        $this->assertStringContainsString('Cyril Lucki</strong>', $html);
        $this->assertMatchesRegularExpression('#<em[^>]*>Pour OFSH test</em>#', $html);
        $this->assertStringNotContainsString('Former autrement', $html);
    }

    public function test_une_signature_n_injecte_pas_de_html(): void
    {
        $html = $this->actingAs($this->admin)
            ->postJson(route('admin.newsletter.preview'), $this->formulaire(['signature' => '<script>x</script>Cyril', 'locale' => 'fr']))
            ->assertOk()
            ->json('html');

        $this->assertStringNotContainsString('<script>x</script>', $html);
    }

    public function test_l_envoi_enregistre_la_signature_et_l_email_la_porte(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaire(['signature' => 'Cyril pour {{ organization_name }}']))->assertRedirect();

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();
        $this->assertSame('Cyril pour {{ organization_name }}', $send->signature);
        $this->assertNull($send->signature_tagline);

        app(BulkEmailSendService::class)->sendNextBatch($send, 50);

        $this->assertStringContainsString('Cyril pour OFSH test', EmailLog::where('user_id', $this->membre->id)->firstOrFail()->body_html);
    }
}
