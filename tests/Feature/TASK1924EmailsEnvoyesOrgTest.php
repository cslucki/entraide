<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TASK-1924 L3 (demande Cyril, 01/12) — « Emails envoyés » dans l'admin
 * d'organisation : seulement les emails de l'Organization, et le contenu des
 * seuls envois rediges par un administrateur (un lien de mot de passe ou de
 * verification ouvrirait le compte du destinataire).
 */
class TASK1924EmailsEnvoyesOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['slug' => 'org-a-1924l3', 'is_active' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-b-1924l3', 'is_active' => true]);
        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->orgA->update(['admin_id' => $this->adminA->id]);
    }

    private function log(Organization $org, string $sujet, string $source, string $statut = 'sent'): EmailLog
    {
        return EmailLog::factory()->create([
            'organization_id' => $org->id, 'subject' => $sujet, 'to_email' => Str::slug($sujet).'@exemple.test',
            'status' => $statut, 'data' => ['source' => $source], 'body_html' => '<p>Corps de '.$sujet.'</p>',
        ]);
    }

    private function url(string $route, array $parametres = []): string
    {
        return route($route, ['organization' => $this->orgA->slug, ...$parametres]);
    }

    public function test_la_liste_ne_montre_que_les_emails_de_l_organisation(): void
    {
        $this->log($this->orgA, 'Newsletter A', 'newsletter');
        $this->log($this->orgA, 'Echec A', 'bulk-email', 'failed');
        $this->log($this->orgB, 'Newsletter B', 'newsletter');

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs'))->assertOk()
            ->assertSee('Newsletter A')->assertSee('Echec A')->assertDontSee('Newsletter B')
            ->assertSeeInOrder(['data-org-email-logs-stats', '>2<', '>1<', '>1<'], false)
            ->assertSee('Envoi en masse');

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs', ['status' => 'failed']))->assertOk()
            ->assertSee('Echec A')->assertDontSee('Newsletter A');
        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs', ['search' => 'Newsletter']))->assertOk()
            ->assertSee('Newsletter A')->assertDontSee('Echec A')->assertDontSee('Newsletter B');
    }

    public function test_le_detail_montre_le_contenu_d_un_envoi_d_admin_et_masque_un_lien_personnel(): void
    {
        $newsletter = $this->log($this->orgA, 'Newsletter A', 'newsletter');
        $motDePasse = $this->log($this->orgA, 'Mot de passe A', 'public-password-reset');
        $sansSource = $this->log($this->orgA, 'Ancien A', 'x');
        $sansSource->forceFill(['data' => null])->save();

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs.show', ['emailLog' => $newsletter->id]))->assertOk()
            ->assertSee('data-org-email-log-body', false)
            ->assertSeeInOrder(['data-email-tab="apercu"', 'data-email-tab="simple"', 'data-email-tab="full"'], false)
            ->assertSee(e('<p>Corps de Newsletter A</p>'), false);

        foreach ([$motDePasse, $sansSource] as $masque) {
            $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs.show', ['emailLog' => $masque->id]))->assertOk()
                ->assertSee('data-org-email-log-body-hidden', false)
                ->assertDontSee('Corps de')
                ->assertDontSee('data-email-tab', false);
        }
    }

    public function test_un_email_d_ailleurs_est_introuvable_et_un_membre_simple_refuse(): void
    {
        $ailleurs = $this->log($this->orgB, 'Newsletter B', 'newsletter');
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs.show', ['emailLog' => $ailleurs->id]))->assertNotFound();
        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs.show', ['emailLog' => 'pas-un-uuid']))->assertNotFound();
        $this->actingAs($membre)->get($this->url('organization.admin.email-logs'))->assertForbidden();

        $this->assertSame('Sent emails', trans('org_email.logs_title', [], 'en'));
        $this->assertSame(array_keys(trans('org_email', [], 'fr')), array_keys(trans('org_email', [], 'en')));
    }
}
