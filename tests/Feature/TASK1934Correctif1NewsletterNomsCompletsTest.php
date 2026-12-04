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
 * TASK-1934 correctif 1 (demande Cyril, 04/12) — la newsletter nomme les
 * nouveaux arrivants « Sidonie SANTOLAYA » quand l'administrateur coche
 * « Afficher les noms de famille » ; sans la case, « Sidonie S. » comme avant.
 */
class TASK1934Correctif1NewsletterNomsCompletsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $ancien;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'OFSH test']);
        $this->admin = $this->membre('Admin', 'ADMIN', 60, ['is_admin' => true]);
        $this->ancien = $this->membre('Ancien', 'DUPONT', 40);
        $this->membre('Sidonie', 'SANTOLAYA', 1);
        app()->forgetInstance('current_organization');
    }

    private function membre(string $prenom, string $nom, int $ilYaJours, array $attributs = []): User
    {
        $membre = User::factory()->create($attributs + ['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom]);
        $membre->forceFill(['created_at' => now()->subDays($ilYaJours)])->save();

        return $membre;
    }

    private function formulaire(): array
    {
        return ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3, 'newcomer_count' => 6, 'newcomer_since' => '14'];
    }

    public function test_sans_la_case_les_arrivants_gardent_l_initiale(): void
    {
        $apercu = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaire() + ['locale' => 'fr'])->assertOk()->json();

        $this->assertStringContainsString('Sidonie S.', $apercu['html']);
        $this->assertStringNotContainsString('SANTOLAYA', $apercu['html']);
    }

    public function test_la_case_donne_le_nom_complet_dans_l_apercu(): void
    {
        $apercu = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaire() + ['newcomer_full_names' => true, 'locale' => 'fr'])->assertOk()->json();

        $this->assertStringContainsString('Sidonie SANTOLAYA', $apercu['html']);
        $this->assertStringNotContainsString('Sidonie S.', $apercu['html']);
    }

    public function test_l_envoi_enregistre_la_case_et_l_email_porte_le_nom_complet(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaire() + ['newcomer_full_names' => '1'])->assertRedirect();

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();
        $this->assertTrue($send->newcomer_full_names);

        app(BulkEmailSendService::class)->sendNextBatch($send, 50);

        $courrier = EmailLog::where('user_id', $this->ancien->id)->firstOrFail();
        $this->assertStringContainsString('Sidonie SANTOLAYA', $courrier->body_html);
    }

    public function test_l_envoi_sans_la_case_garde_l_initiale_et_la_valeur_par_defaut_est_fausse(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaire() + ['newcomer_full_names' => '0'])->assertRedirect();

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->latest()->firstOrFail();
        $this->assertFalse($send->newcomer_full_names);

        app(BulkEmailSendService::class)->sendNextBatch($send, 50);

        $courrier = EmailLog::where('user_id', $this->ancien->id)->firstOrFail();
        $this->assertStringContainsString('Sidonie S.', $courrier->body_html);
        $this->assertStringNotContainsString('SANTOLAYA', $courrier->body_html);
    }

    public function test_l_ecran_porte_la_case(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter'))
            ->assertOk()
            ->assertSee('data-admin-newsletter-newcomer-full-names', false)
            ->assertSee('Afficher les noms de famille');
    }
}
