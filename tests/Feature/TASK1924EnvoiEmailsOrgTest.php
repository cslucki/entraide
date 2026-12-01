<?php

namespace Tests\Feature;

use App\Jobs\SendBulkEmailToRecipient;
use App\Models\BulkEmailSend;
use App\Models\EmailTemplate;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1924 L4 (demande Cyril, 01/12) — « Envoi emails » dans l'admin
 * d'organisation : vers les seuls membres de l'Organization, avec ses seuls
 * modeles, et un envoi qui ne se suit que dans l'Organization qu'il vise.
 */
class TASK1924EnvoiEmailsOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->orgA = Organization::factory()->create(['slug' => 'org-a-1924l4', 'name' => 'Org Alpha', 'is_active' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-b-1924l4', 'is_active' => true]);
        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id, 'first_name' => 'Alice', 'email_verified_at' => now()]);
        $this->orgA->update(['admin_id' => $this->adminA->id]);
        User::factory()->create(['organization_id' => $this->orgA->id, 'email_verified_at' => now()]);
        User::factory()->count(3)->create(['organization_id' => $this->orgB->id, 'email_verified_at' => now()]);
    }

    private function url(string $route, array $parametres = []): string
    {
        return route($route, ['organization' => $this->orgA->slug, ...$parametres]);
    }

    private function libre(array $plus = []): array
    {
        return ['member_filter' => 'all', 'content_source' => 'custom', 'subject' => 'Bonjour', 'content_format' => 'plain', 'content_raw' => 'Salut {{ first_name }}', ...$plus];
    }

    public function test_le_formulaire_a_une_cible_fixe_et_les_seuls_modeles_de_l_organisation(): void
    {
        EmailTemplate::factory()->create(['organization_id' => $this->orgA->id, 'name' => 'Modele Alpha']);
        EmailTemplate::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Modele Beta']);
        EmailTemplate::factory()->create(['organization_id' => null, 'name' => 'Modele Global']);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-bulksending'))->assertOk()
            ->assertSee('data-bulk-email-fixed-scope', false)
            ->assertSee('Les membres de Org Alpha.')
            ->assertDontSee('name="organization_id"', false)
            ->assertSee('Modele Alpha')->assertDontSee('Modele Beta')->assertDontSee('Modele Global')
            ->assertSee('action="'.$this->url('organization.admin.email-bulksending.preview').'"', false);
    }

    public function test_l_envoi_vise_les_seuls_membres_de_l_organisation_quoi_qu_on_poste(): void
    {
        // Une cible postee est ignoree : la cible vient de l'URL.
        $this->actingAs($this->adminA)->post($this->url('organization.admin.email-bulksending.preview'), $this->libre(['organization_id' => $this->orgB->id]))
            ->assertOk()
            ->assertSee(__('admin.bulk_email_recipient_count', ['count' => 2]))
            ->assertSee('Org Alpha')
            // Recette du 01/12 : le texte brut a sa couleur, lisible en mode sombre.
            ->assertSee('text-gray-800 dark:text-gray-200" data-bulk-email-plain-preview', false)
            ->assertSee('action="'.$this->url('organization.admin.email-bulksending.store').'"', false);

        $this->actingAs($this->adminA)->post($this->url('organization.admin.email-bulksending.store'), $this->libre(['organization_id' => 'all']))
            ->assertRedirect();

        $send = BulkEmailSend::query()->sole();
        $this->assertSame($this->orgA->id, $send->organization_id);
        $this->assertSame(2, $send->total_recipients);
        $this->assertSame([$this->orgA->id], $send->recipients()->with('user')->get()->pluck('user.organization_id')->unique()->values()->all());

        Queue::fake();
        $this->actingAs($this->adminA)->post($this->url('organization.admin.email-bulksending.batch', ['bulkEmailSend' => $send->id]))
            ->assertRedirect($this->url('organization.admin.email-bulksending.show', ['bulkEmailSend' => $send->id]));
        Queue::assertPushed(SendBulkEmailToRecipient::class, 2);

        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-bulksending.show', ['bulkEmailSend' => $send->id]))->assertOk()
            ->assertSee('action="'.$this->url('organization.admin.email-bulksending.batch', ['bulkEmailSend' => $send->id]).'"', false);
    }

    public function test_un_modele_d_ailleurs_est_refuse(): void
    {
        $beta = EmailTemplate::factory()->create(['organization_id' => $this->orgB->id]);
        $global = EmailTemplate::factory()->create(['organization_id' => null]);

        foreach ([$beta, $global] as $modele) {
            $this->actingAs($this->adminA)->from($this->url('organization.admin.email-bulksending'))
                ->post($this->url('organization.admin.email-bulksending.store'), ['member_filter' => 'all', 'content_source' => 'template', 'email_template_id' => $modele->id])
                ->assertSessionHasErrors('email_template_id');
        }
        $this->assertSame(0, BulkEmailSend::query()->count());
    }

    public function test_un_envoi_d_ailleurs_est_introuvable_et_un_membre_simple_refuse(): void
    {
        $service = app(BulkEmailSendService::class);
        $ailleurs = $service->createSend(['organization_id' => $this->orgB->id, ...$this->libre()], $this->adminA);
        $partout = $service->createSend(['organization_id' => null, ...$this->libre()], $this->adminA);
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);

        $page = $this->actingAs($this->adminA)->get($this->url('organization.admin.email-bulksending'))->assertOk();
        foreach ([$ailleurs, $partout] as $envoi) {
            $page->assertDontSee($envoi->id);
            $this->actingAs($this->adminA)->get($this->url('organization.admin.email-bulksending.show', ['bulkEmailSend' => $envoi->id]))->assertNotFound();
            $this->actingAs($this->adminA)->post($this->url('organization.admin.email-bulksending.batch', ['bulkEmailSend' => $envoi->id]))->assertNotFound();
        }
        $this->actingAs($this->adminA)->get($this->url('organization.admin.email-bulksending.show', ['bulkEmailSend' => 'x']))->assertNotFound();
        $this->actingAs($membre)->get($this->url('organization.admin.email-bulksending'))->assertForbidden();
        $this->actingAs($membre)->post($this->url('organization.admin.email-bulksending.store'), $this->libre())->assertForbidden();
        $this->assertSame('The members of :organization.', trans('org_email.bulk_scope_fixed', [], 'en'));
    }
}
