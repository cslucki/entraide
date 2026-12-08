<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\CrmContact;
use App\Models\EmailLog;
use App\Models\LoginLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\Admin\OrganizationDashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1938 (demande Cyril, 07/12) — tableau de bord de l'admin d'Organization :
 * ce qui appelle un geste apparait dans « A traiter ».
 */
class TASK1938TableauDeBordOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $autre;

    private User $orgAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 14:00:00'));
        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-t1938']);
        $this->autre = Organization::factory()->create(['is_active' => true, 'slug' => 'autre-t1938']);
        $this->orgAdmin = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $this->orgAdmin->id]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function dashboard(): string
    {
        return $this->actingAs($this->orgAdmin)->get(route('organization.admin.dashboard', $this->org))->assertOk()->getContent();
    }

    private function emailLog(Organization $org, string $status, string $quand): void
    {
        EmailLog::factory()->create(['organization_id' => $org->id, 'status' => $status])
            ->forceFill(['created_at' => CarbonImmutable::parse($quand)])->save();
    }

    private function envoi(Organization $org, string $status, string $source, string $quand): BulkEmailSend
    {
        $envoi = BulkEmailSend::factory()->create(['organization_id' => $org->id, 'status' => $status, 'content_source' => $source]
            + ($source === BulkEmailSend::CONTENT_SOURCE_RELANCE ? ['member_filter' => 'no_presentation'] : []));
        $envoi->forceFill(['created_at' => CarbonImmutable::parse($quand)])->save();

        return $envoi;
    }

    /** C5 — echecs d'envoi des 7 derniers jours, de CETTE Organization seulement. */
    public function test_c5_les_emails_en_echec_des_7_derniers_jours(): void
    {
        $this->emailLog($this->org, 'failed', '2026-12-06 10:00');
        $this->emailLog($this->org, 'failed', '2026-12-01 10:00');
        $this->emailLog($this->org, 'failed', '2026-11-29 10:00'); // 8 jours : deja ancien
        $this->emailLog($this->org, 'sent', '2026-12-06 10:00');
        $this->emailLog($this->org, 'ambiguous', '2026-12-06 10:00');
        $this->emailLog($this->autre, 'failed', '2026-12-06 10:00');

        $m = app(OrganizationDashboardMetrics::class)->for($this->org);
        $this->assertSame(2, $m['attention']['failed_emails']);

        $html = $this->dashboard();
        $this->assertMatchesRegularExpression('/data-dashboard-attention-item="failed_emails" data-count="2"/', $html);
        $this->assertStringContainsString(e(route('organization.admin.email-logs', [$this->org, 'status' => 'failed'])), $html);
    }

    /** C5 — un envoi groupe encore « en cours » 15 minutes apres son lancement ; le lien mene a sa page. */
    public function test_c5_les_envois_non_termines_menent_a_leur_page(): void
    {
        $this->envoi($this->org, BulkEmailSend::STATUS_SENDING, BulkEmailSend::CONTENT_SOURCE_NEWSLETTER, '2026-12-07 12:00');
        $this->envoi($this->org, BulkEmailSend::STATUS_SENDING, BulkEmailSend::CONTENT_SOURCE_RELANCE, '2026-12-07 13:00');
        $this->envoi($this->org, BulkEmailSend::STATUS_SENDING, BulkEmailSend::CONTENT_SOURCE_CUSTOM, '2026-12-07 13:55'); // vient de partir
        $this->envoi($this->org, BulkEmailSend::STATUS_COMPLETED, BulkEmailSend::CONTENT_SOURCE_CUSTOM, '2026-12-07 10:00');
        $this->envoi($this->autre, BulkEmailSend::STATUS_SENDING, BulkEmailSend::CONTENT_SOURCE_CUSTOM, '2026-12-07 10:00');
        $plusAncien = BulkEmailSend::where('organization_id', $this->org->id)->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->first();

        $this->assertSame(2, app(OrganizationDashboardMetrics::class)->for($this->org)['attention']['unfinished_sends']);

        $html = $this->dashboard();
        $this->assertMatchesRegularExpression('/data-dashboard-attention-item="unfinished_sends" data-count="2"/', $html);
        $this->assertStringContainsString(e(route('organization.admin.newsletter.show', [$this->org, 'send' => $plusAncien->id])), $html);
    }

    public function test_c5_rien_en_echec_rien_affiche(): void
    {
        $this->emailLog($this->org, 'sent', '2026-12-06 10:00');

        $html = $this->dashboard();
        $this->assertStringNotContainsString('data-dashboard-attention-item="failed_emails"', $html);
        $this->assertStringNotContainsString('data-dashboard-attention-item="unfinished_sends"', $html);
    }

    /** C6 — contacts CRM dont l'action prevue tombe aujourd'hui ou est en retard. */
    public function test_c6_les_contacts_crm_a_relancer(): void
    {
        foreach (['2026-12-07', '2026-12-01', '2026-12-08', null] as $quand) {
            CrmContact::factory()->create(['organization_id' => $this->org->id, 'next_action_date' => $quand]);
        }
        CrmContact::factory()->create(['organization_id' => $this->autre->id, 'next_action_date' => '2026-12-07']);

        $this->assertSame(2, app(OrganizationDashboardMetrics::class)->for($this->org)['attention']['crm_due']);

        $html = $this->dashboard();
        $this->assertMatchesRegularExpression('/data-dashboard-attention-item="crm_due" data-count="2"/', $html);
        $this->assertStringContainsString(e(route('organization.admin.crm.today', $this->org)), $html);
    }

    /** C7 — membres sans connexion depuis 30 jours (jamais connectes compris, bloques exclus), et le filtre de la liste. */
    public function test_c7_les_membres_a_reactiver(): void
    {
        $connecte = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Recent']);
        $ancien = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Ancien']);
        $jamais = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Jamais']);
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Bloque', 'banned_at' => now()]);
        User::factory()->create(['organization_id' => $this->autre->id, 'first_name' => 'Ailleurs']);
        foreach ([[$this->orgAdmin, 1], [$connecte, 29], [$ancien, 31]] as [$membre, $jours]) {
            LoginLog::create(['organization_id' => $this->org->id, 'user_id' => $membre->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'test'])
                ->forceFill(['created_at' => now()->subDays($jours)])->save();
        }

        $this->assertSame(2, app(OrganizationDashboardMetrics::class)->for($this->org)['counts']['inactive_members']);

        $html = $this->dashboard();
        $this->assertStringContainsString('data-dashboard-tile="inactive_members"', $html);
        $this->assertStringNotContainsString('data-dashboard-attention-item="inactive_members"', $html);
        $lien = route('organization.admin.users', [$this->org, 'status' => 'inactive']);
        $this->assertStringContainsString(e($lien), $html);

        $liste = $this->actingAs($this->orgAdmin)->get($lien)->assertOk();
        $liste->assertSee($ancien->email)->assertSee($jamais->email)->assertDontSee($connecte->email)->assertDontSee('Bloque')->assertDontSee('Ailleurs');
    }

    /** C9 — « Utilisateurs » en haut du rail, juste apres le tableau de bord ; plus de section « Communaute ». */
    public function test_c9_utilisateurs_en_haut_du_rail_sans_section_communaute(): void
    {
        $html = $this->dashboard();

        $utilisateurs = strpos($html, 'data-org-admin-users-link');
        $this->assertNotFalse($utilisateurs);
        $this->assertLessThan(strpos($html, 'org_admin_sidebar_loops_open'), $utilisateurs);
        $this->assertStringContainsString(route('organization.admin.users', ['organization' => $this->org->slug]), $html);
        $this->assertStringNotContainsString('org_admin_sidebar_community_open', $html);
    }
}
