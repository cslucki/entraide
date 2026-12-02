<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Support\Email\CodeDeLEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-1923 C10 (demande Cyril, 01/12) — « Aperçu », « Code simple » (le
 * contenu, sans l'habillage) et « HTML complet » sur la newsletter, les
 * modèles système, les emails envoyés, l'envoi en masse et l'éditeur des
 * modèles d'email.
 */
class TASK1923OngletsCodeEmailTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true, 'first_name' => 'Camille', 'email_verified_at' => now()]);
    }

    private function emailHabille(string $contenu): string
    {
        return (string) app(Markdown::class)->render('emails.system-email', ['html' => $contenu]);
    }

    public function test_le_code_simple_d_un_email_habille_est_son_contenu(): void
    {
        $complet = $this->emailHabille('<p>Bonjour Camille,</p><p>Un <strong>mot</strong>.</p>');

        $simple = CodeDeLEmail::simple($complet);

        $this->assertStringContainsString('<html', $complet);
        $this->assertStringContainsString('Bonjour Camille,', $simple);
        $this->assertStringContainsString('<strong', $simple);
        foreach (['<html', '<head', '<body', 'inner-body', '<style'] as $habillage) {
            $this->assertStringNotContainsString($habillage, $simple, $habillage);
        }
        // Un email sans habillage reste tel quel.
        $this->assertSame('<p>Nu</p>', CodeDeLEmail::simple('<p>Nu</p>'));
        $this->assertSame('Texte brut', CodeDeLEmail::simple('Texte brut'));
    }

    public function test_newsletter_et_modele_systeme_rendent_le_code_simple_et_le_html_complet(): void
    {
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $this->org->id, 'user_id' => $this->admin->id, 'title' => 'Un coup de main', 'status' => 'open',
        ]));

        $this->actingAs($this->admin)->get(route('admin.newsletter'))->assertOk()
            ->assertSeeInOrder(['data-email-tab="apercu"', 'data-email-tab="simple"', 'data-email-tab="full"'], false)
            ->assertSee('x-text="rendu.simple"', false);

        $newsletter = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), [
            'scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3, 'locale' => 'fr',
        ])->assertOk()->json();
        $this->assertStringContainsString('Un coup de main', $newsletter['simple']);
        $this->assertStringNotContainsString('<html', $newsletter['simple']);
        $this->assertStringContainsString('<html', $newsletter['html']);

        $modele = SystemEmailTemplate::query()->whereNull('organization_id')->where('locale', 'fr')->orderBy('id')->firstOrFail();
        $systeme = $this->actingAs($this->admin)->postJson(route('admin.system-email-templates.preview', $modele), [
            'subject' => 'Objet', 'content_html' => '<p>Texte du modèle</p>',
        ])->assertOk()->json();
        $this->assertSame('<p>Texte du modèle</p>', $systeme['simple']);
        $this->assertStringContainsString('<html', $systeme['html']);
    }

    public function test_un_email_envoye_se_voit_en_trois_onglets(): void
    {
        $log = EmailLog::factory()->create(['body_html' => $this->emailHabille('<p>Contenu envoyé à Camille</p>')]);

        $page = $this->actingAs($this->admin)->get(route('admin.email-logs.show', $log))->assertOk();

        $page->assertSee('data-admin-email-log-body', false)
            ->assertSeeInOrder(['data-email-tab="apercu"', 'data-email-tab="simple"', 'data-email-tab="full"'], false)
            ->assertSee('srcdoc="'.e($log->body_html).'"', false);

        // Le contenu tel qu'il est parti : avec les styles que le theme a
        // incorpores a l'envoi, sans le document ni l'habillage autour.
        $this->assertSame(1, preg_match('/data-email-code-simple>(.*?)<\/pre>/s', $page->getContent(), $simple));
        $this->assertStringStartsWith('&lt;p style=', $simple[1]);
        $this->assertStringContainsString('Contenu envoyé à Camille&lt;/p&gt;', $simple[1]);
        $this->assertStringNotContainsString('&lt;html', $simple[1]);
    }

    public function test_l_envoi_en_masse_montre_les_trois_onglets_d_un_email_parti_sans_habillage(): void
    {
        $page = $this->actingAs($this->admin)->post(route('admin.email-bulksending.preview'), [
            'organization_id' => $this->org->id, 'member_filter' => 'all', 'content_source' => 'custom',
            'subject' => 'Sujet', 'content_format' => 'html', 'content_raw' => 'Bonjour **{{ first_name }}**',
        ])->assertOk();

        $page->assertSee('data-admin-bulk-email-preview', false)
            ->assertSee('data-email-tab="full"', false)
            ->assertSee('data-email-same-code', false)
            ->assertSee(e('<strong>Camille</strong>'), false);
    }

    public function test_l_editeur_des_modeles_d_email_a_son_apercu_interpole(): void
    {
        $modele = EmailTemplate::factory()->create(['content_html' => '<p>Bonjour {{ first_name }}</p>']);

        $this->actingAs($this->admin)->get(route('admin.email-templates.edit', $modele))->assertOk()
            ->assertSee('data-admin-email-template-preview', false)
            ->assertSee('data-email-tab="simple"', false);
        $this->actingAs($this->admin)->get(route('admin.email-templates.create'))->assertOk()
            ->assertSee('data-admin-email-template-preview', false);

        $apercu = $this->actingAs($this->admin)->postJson(route('admin.email-templates.preview'), [
            'content' => '<p>Bonjour {{ first_name }}</p>', 'subject' => 'Pour {{ first_name }}',
        ])->assertOk()->json();

        $this->assertSame('<p>Bonjour Camille</p>', $apercu['html']);
        $this->assertSame('Pour Camille', $apercu['subject']);
    }
}
