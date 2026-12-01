<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Support\Email\RelancesCiblees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1925 R4 — les relances dans l'admin d'organisation : ses seuls
 * membres, ses Boucles, SES textes (copie FR/EN du texte commun, a la
 * demande) ; les relances du SuperAdmin gardent le texte commun.
 */
class TASK1925RelancesOrganisationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $membreA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['slug' => 'org-a-1925r4', 'name' => 'Org Alpha', 'is_active' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-b-1925r4', 'name' => 'Org Beta', 'is_active' => true]);
        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id, 'bio' => 'Admin']);
        $this->orgA->update(['admin_id' => $this->adminA->id]);
        // L'admin a deja sa demande : il n'est pas relance.
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $this->orgA->id, 'user_id' => $this->adminA->id, 'title' => 'Demande admin',
        ]));
        $this->membreA = User::factory()->create(['organization_id' => $this->orgA->id, 'first_name' => 'Camille', 'preferred_locale' => 'fr']);
        User::factory()->create(['organization_id' => $this->orgB->id]);
        app()->forgetInstance('current_organization');
    }

    private function url(string $route, array $parametres = []): string
    {
        return route($route, ['organization' => $this->orgA->slug, ...$parametres]);
    }

    public function test_la_page_ne_vise_que_les_membres_et_les_boucles_de_l_organisation(): void
    {
        $auteur = ['created_by' => $this->adminA->id];
        $jardin = Loop::factory()->create($auteur + ['organization_id' => $this->orgA->id, 'name' => 'Jardin Alpha']);
        $ailleurs = Loop::factory()->create($auteur + ['organization_id' => $this->orgB->id, 'name' => 'Boucle Beta']);

        $page = $this->actingAs($this->adminA)->get($this->url('organization.admin.relances'))->assertOk();
        $page->assertSee('data-admin-relances', false)
            ->assertSee('data-org-relances-scope', false)
            ->assertSee('data-org-relances-templates', false)
            ->assertSee('Jardin Alpha')
            ->assertDontSee('Boucle Beta')
            ->assertDontSee('name="organization_ids[]"', false)
            ->assertSee('action="'.$this->url('organization.admin.relances.store').'"', false)
            ->assertSee($this->url('organization.admin.relances'), false);

        // Une organisation d'ailleurs glissee dans la requete est ignoree.
        $apercu = $this->actingAs($this->adminA)->postJson($this->url('organization.admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'fr', 'scope' => 'all', 'organization_ids' => [$this->orgB->id],
        ])->assertOk()->json();
        $this->assertSame(1, $apercu['recipients'], 'Camille seule : ni l admin (sa demande), ni le membre de Beta.');
        $this->assertSame('Org Alpha', $apercu['organization']);
        $this->assertStringContainsString('/org/'.$this->orgA->slug.'/relances/desinscription/', $apercu['html']);

        // Seules ses Boucles s'excluent : celle de Beta est ignoree a l'envoi.
        $this->actingAs($this->adminA)->post($this->url('organization.admin.relances.store'), [
            'public' => RelancesCiblees::SANS_BOUCLE, 'excluded_loop_ids' => [$jardin->id, $ailleurs->id],
        ])->assertRedirect();
        $envoi = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();
        $this->assertSame([$jardin->id], $envoi->optionRelance('excluded_loop_ids'));
    }

    public function test_l_organisation_envoie_avec_son_texte_et_le_superadmin_avec_le_texte_commun(): void
    {
        // « Personnaliser le texte » : copie FR et EN, ouverte dans la langue demandee.
        $this->actingAs($this->adminA)->post($this->url('organization.admin.relances.template.create', ['public' => RelancesCiblees::SANS_DEMANDE]), ['locale' => 'en'])
            ->assertRedirect($this->url('organization.admin.relances.template.edit', ['public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'en']));
        $siens = SystemEmailTemplate::query()->where('organization_id', $this->orgA->id)->where('slug', 'relance_demande_aide')->get();
        $this->assertEqualsCanonicalizing(['fr', 'en'], $siens->pluck('locale')->all());
        $commun = SystemEmailTemplate::query()->whereNull('organization_id')->where('slug', 'relance_demande_aide')->where('locale', 'fr')->firstOrFail();
        $this->assertSame($commun->content_html, $siens->firstWhere('locale', 'fr')->content_html);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.relances.template.edit', ['public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'fr']))->assertOk()
            ->assertSee('data-org-relances-template-form', false);
        $this->actingAs($this->adminA)->put($this->url('organization.admin.relances.template.update', ['public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'fr']), [
            'subject' => '{{ first_name }}, un mot d’Alpha',
            'content_html' => "<p>Texte maison d’Alpha</p>\r\n{demande_aide;3;Besoins}",
            'enabled' => '1',
        ])->assertRedirect($this->url('organization.admin.relances'));
        $this->assertSame("<p>Texte maison d’Alpha</p>\n{demande_aide;3;Besoins}", $siens->firstWhere('locale', 'fr')->fresh()->content_html);

        // La page le signale, et propose l'option des demandes du texte maison.
        $this->actingAs($this->adminA)->get($this->url('organization.admin.relances'))->assertOk()
            ->assertSee('data-org-relances-template-edit="no_request-fr"', false)
            ->assertSee('Texte de l’organisation');

        $this->actingAs($this->adminA)->post($this->url('organization.admin.relances.store'), ['public' => RelancesCiblees::SANS_DEMANDE, 'show_requests' => '1'])->assertRedirect();
        $envoi = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();
        $this->assertTrue($envoi->organization_template);
        $this->assertSame($this->orgA->id, $envoi->organization_id);
        $this->assertSame(1, $envoi->total_recipients);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.relances.show', ['send' => $envoi->id]))->assertOk()
            ->assertSee('data-admin-relances-progress', false);
        $this->actingAs($this->adminA)->postJson($this->url('organization.admin.relances.batch', ['send' => $envoi->id]))->assertOk()->assertJson(['sent' => 1]);
        $log = EmailLog::query()->where('data->bulk_email_send_id', $envoi->id)->firstOrFail();
        $this->assertSame('Camille, un mot d’Alpha', $log->subject);
        $this->assertStringContainsString('Texte maison d’Alpha', $log->body_html);

        // Visible dans les emails envoyes de l'organisation.
        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-logs', ['source' => 'relance']))->assertOk()->assertSee('Camille, un mot d’Alpha');

        // Le SuperAdmin, vers la meme organisation : le texte commun.
        $superadmin = User::factory()->create(['organization_id' => $this->orgB->id, 'is_admin' => true]);
        $this->actingAs($superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->assertJsonMissing(['subject' => 'Camille, un mot d’Alpha'])->assertJsonPath('subject', 'Camille, que souhaites-tu recevoir du collectif ?');

        // Desactive : le texte commun repart.
        $siens->firstWhere('locale', 'fr')->update(['enabled' => false]);
        $this->actingAs($this->adminA)->postJson($this->url('organization.admin.relances.preview'), ['public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'fr'])
            ->assertOk()->assertJsonPath('subject', 'Camille, que souhaites-tu recevoir du collectif ?');
    }

    public function test_un_envoi_d_ailleurs_est_introuvable_et_un_membre_simple_refuse(): void
    {
        $superadmin = User::factory()->create(['organization_id' => $this->orgB->id, 'is_admin' => true]);
        // Une relance du SuperAdmin vers Alpha seule ne se suit pas depuis l'admin d'Alpha.
        $this->actingAs($superadmin)->post(route('admin.relances.store'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id],
        ])->assertRedirect();
        $envoi = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();

        $this->actingAs($this->adminA)->get($this->url('organization.admin.relances.show', ['send' => $envoi->id]))->assertNotFound();
        $this->actingAs($this->adminA)->postJson($this->url('organization.admin.relances.batch', ['send' => $envoi->id]))->assertNotFound();
        $this->actingAs($this->adminA)->getJson($this->url('organization.admin.relances.progress', ['send' => $envoi->id]))->assertNotFound();
        $this->assertSame(0, $envoi->fresh()->sent_count);

        // Pas de texte propre : rien a modifier.
        $this->actingAs($this->adminA)->get($this->url('organization.admin.relances.template.edit', ['public' => RelancesCiblees::SANS_DEMANDE, 'locale' => 'fr']))->assertNotFound();

        $this->actingAs($this->membreA)->get($this->url('organization.admin.relances'))->assertForbidden();
        $this->actingAs($this->membreA)->post($this->url('organization.admin.relances.template.create', ['public' => RelancesCiblees::SANS_DEMANDE]))->assertForbidden();
        $this->actingAs($this->membreA)->post($this->url('organization.admin.relances.store'), ['public' => RelancesCiblees::SANS_DEMANDE])->assertForbidden();
        $this->assertSame(1, BulkEmailSend::query()->count());
    }
}
