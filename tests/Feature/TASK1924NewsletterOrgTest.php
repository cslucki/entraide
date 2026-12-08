<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-1924 L5 (demande Cyril, 01/12) — la newsletter dans l'admin
 * d'organisation, avec un modele dedie : envoyee aux seuls membres de
 * l'Organization, avec SON texte ; les newsletters du SuperAdmin gardent le
 * modele commun.
 */
class TASK1924NewsletterOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $membreA;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->orgA = Organization::factory()->create(['slug' => 'org-a-1924l5', 'name' => 'Org Alpha', 'is_active' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-b-1924l5', 'is_active' => true]);
        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id, 'email_verified_at' => now()]);
        $this->orgA->update(['admin_id' => $this->adminA->id]);
        $this->membreA = User::factory()->create(['organization_id' => $this->orgA->id, 'email_verified_at' => now(), 'preferred_locale' => 'fr']);
        foreach ([$this->orgA, $this->orgB] as $org) {
            $auteur = User::factory()->create(['organization_id' => $org->id, 'email_verified_at' => now()]);
            ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
                'organization_id' => $org->id, 'user_id' => $auteur->id, 'title' => 'Demande '.$org->slug, 'status' => 'open',
            ]));
        }
        app()->forgetInstance('current_organization');
    }

    private function url(string $route, array $parametres = []): string
    {
        return route($route, ['organization' => $this->orgA->slug, ...$parametres]);
    }

    private function nombres(array $plus = []): array
    {
        return ['subject' => '', 'demand_count' => 3, 'offer_count' => 0, 'blog_count' => 0, 'event_count' => 0, 'newcomer_count' => 0, ...$plus];
    }

    private function modeleMaison(): void
    {
        $this->actingAs($this->adminA)->post($this->url('organization.admin.newsletter.template.create'))->assertRedirect($this->url('organization.admin.newsletter'));
        SystemEmailTemplate::query()->where('organization_id', $this->orgA->id)->where('locale', 'fr')->firstOrFail()
            ->update(['content_html' => '<p>Texte maison</p>{demande_aide;3;Besoins}']);
    }

    public function test_sans_modele_propre_la_page_propose_de_le_creer_puis_le_cree_en_fr_et_en(): void
    {
        $page = $this->actingAs($this->adminA)->get($this->url('organization.admin.newsletter'))->assertOk();
        $page->assertSee('data-org-newsletter-template-create', false)
            ->assertSee('data-org-newsletter-key="demande_aide">Clé : <code>{demande_aide;3;Ils ont besoin d’aide}</code>', false)
            ->assertDontSee('organization_ids', false)
            ->assertSee('action="'.$this->url('organization.admin.newsletter.store').'"', false);

        // Recette du 01/12 : le message de succes ne s'affiche qu'une fois (la notification du layout).
        $cree = $this->actingAs($this->adminA)->followingRedirects()->post($this->url('organization.admin.newsletter.template.create'))->assertOk();
        $this->assertSame(1, substr_count($cree->getContent(), __('org_email.newsletter_template_created')));
        $this->actingAs($this->adminA)->post($this->url('organization.admin.newsletter.template.create'));

        $propres = SystemEmailTemplate::query()->where('organization_id', $this->orgA->id)->where('slug', 'weekly_help_digest')->get()->keyBy('locale');
        $this->assertEqualsCanonicalizing(['fr', 'en'], $propres->keys()->all(), 'Une ligne par langue, sans doublon.');
        foreach (['fr', 'en'] as $langue) {
            $commun = SystemEmailTemplate::query()->whereNull('organization_id')->where('slug', 'weekly_help_digest')->where('locale', $langue)->firstOrFail();
            $this->assertSame($commun->content_html, $propres[$langue]->content_html);
            $this->assertTrue((bool) $propres[$langue]->enabled);
        }

        $this->actingAs($this->adminA)->get($this->url('organization.admin.newsletter'))->assertOk()
            ->assertSee('data-org-newsletter-template-own', false)
            ->assertSee('data-org-newsletter-template-edit="en"', false);
    }

    public function test_le_modele_de_l_organisation_part_avec_sa_newsletter_et_jamais_avec_celle_du_superadmin(): void
    {
        $this->modeleMaison();

        $apercu = $this->actingAs($this->adminA)->postJson($this->url('organization.admin.newsletter.preview'), $this->nombres(['locale' => 'fr', 'organization_ids' => [$this->orgB->id]]))
            ->assertOk()->json();
        $this->assertStringContainsString('Texte maison', $apercu['simple']);
        $this->assertStringContainsString('Demande org-a-1924l5', $apercu['simple']);
        $this->assertStringNotContainsString('Demande org-b-1924l5', $apercu['simple']);
        $this->assertSame(3, $apercu['recipients'], 'Admin, membre et auteur de A ; jamais ceux de B.');

        $suivi = $this->actingAs($this->adminA)->post($this->url('organization.admin.newsletter.store'), $this->nombres(['scope' => 'all', 'organization_ids' => [$this->orgB->id]]))->assertRedirect();
        // TASK-1938 C1 — la page de suivi de l'admin d'organisation partage le suivi commun.
        $this->actingAs($this->adminA)->get($suivi->headers->get('Location'))
            ->assertOk()->assertSee('x-text="statut"', false)->assertSee('jetonPerime', false)->assertDontSee('Interrompu');
        $envoi = BulkEmailSend::query()->sole();
        $this->assertTrue($envoi->organization_template);
        $this->assertSame($this->orgA->id, $envoi->organization_id);
        $this->assertSame([$this->orgA->id], $envoi->organizations()->pluck('organizations.id')->all());
        $this->assertSame([$this->orgA->id], $envoi->recipients()->with('user')->get()->pluck('user.organization_id')->unique()->values()->all());

        $service = app(BulkEmailSendService::class);
        $membre = $this->membreA->fresh()->load('organization');
        $this->assertStringContainsString('Texte maison', $service->newsletterPour($membre, $envoi)['body']);

        // La newsletter du SuperAdmin vers la meme organisation : le modele commun.
        $global = $service->createNewsletterSend(['organization_ids' => [$this->orgA->id], ...$this->nombres(['subject' => null])], $this->adminA);
        $this->assertFalse($global->organization_template);
        $corps = $service->newsletterPour($membre, $global)['body'];
        $this->assertStringNotContainsString('Texte maison', $corps);
        $this->assertStringContainsString('Ils ont besoin', $corps);

        // Modele desactive : le commun part a sa place.
        $this->actingAs($this->adminA)->put($this->url('organization.admin.newsletter.template.update', ['locale' => 'fr']), ['subject' => 'Objet', 'content_html' => '<p>Texte maison</p>{demande_aide;3}', 'enabled' => '0'])
            ->assertRedirect($this->url('organization.admin.newsletter'));
        $this->assertStringNotContainsString('Texte maison', $service->newsletterPour($membre, $envoi)['body']);

        // Recette du 01/12 : un <textarea> envoie des `\r\n` ; un texte inchange
        // doit rester egal au modele commun.
        $commun = SystemEmailTemplate::query()->whereNull('organization_id')->where('slug', 'weekly_help_digest')->where('locale', 'fr')->firstOrFail();
        $this->actingAs($this->adminA)->put($this->url('organization.admin.newsletter.template.update', ['locale' => 'fr']), [
            'subject' => $commun->subject, 'content_html' => str_replace("\n", "\r\n", $commun->content_html), 'enabled' => '1',
        ]);
        $this->assertSame($commun->content_html, SystemEmailTemplate::query()->where('organization_id', $this->orgA->id)->where('locale', 'fr')->value('content_html'));
    }

    public function test_une_newsletter_recente_vers_l_organisation_demande_une_confirmation(): void
    {
        $service = app(BulkEmailSendService::class);
        $service->createNewsletterSend(['organization_ids' => [], ...$this->nombres(['subject' => null])], $this->adminA);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.newsletter'))->assertOk()->assertSee('data-org-newsletter-repeat', false);
        $this->actingAs($this->adminA)->from($this->url('organization.admin.newsletter'))
            ->post($this->url('organization.admin.newsletter.store'), $this->nombres())->assertSessionHas('error');
        $this->assertSame(1, BulkEmailSend::query()->count());

        $this->actingAs($this->adminA)->post($this->url('organization.admin.newsletter.store'), $this->nombres(['confirm_repeat' => '1']))->assertRedirect();
        $this->assertSame(2, BulkEmailSend::query()->count());
    }

    public function test_un_envoi_d_ailleurs_est_introuvable_et_un_membre_simple_refuse(): void
    {
        $service = app(BulkEmailSendService::class);
        $superAdmin = $service->createNewsletterSend(['organization_ids' => [$this->orgA->id], ...$this->nombres(['subject' => null])], $this->adminA);
        $autre = $service->createNewsletterSend(['organization_ids' => [$this->orgB->id], 'organization_template' => true, ...$this->nombres(['subject' => null])], $this->adminA);

        foreach ([$superAdmin, $autre] as $envoi) {
            $this->actingAs($this->adminA)->get($this->url('organization.admin.newsletter.show', ['send' => $envoi->id]))->assertNotFound();
            $this->actingAs($this->adminA)->postJson($this->url('organization.admin.newsletter.batch', ['send' => $envoi->id]))->assertNotFound();
            $this->actingAs($this->adminA)->getJson($this->url('organization.admin.newsletter.progress', ['send' => $envoi->id]))->assertNotFound();
        }
        // Pas encore de modele propre : rien a modifier.
        $this->actingAs($this->adminA)->get($this->url('organization.admin.newsletter.template.edit', ['locale' => 'fr']))->assertNotFound();

        $this->actingAs($this->membreA)->get($this->url('organization.admin.newsletter'))->assertForbidden();
        $this->actingAs($this->membreA)->post($this->url('organization.admin.newsletter.template.create'))->assertForbidden();
        $this->assertSame(0, SystemEmailTemplate::query()->where('organization_id', $this->orgA->id)->count());
        $this->assertSame(array_keys(trans('org_email', [], 'fr')), array_keys(trans('org_email', [], 'en')));
    }
}
