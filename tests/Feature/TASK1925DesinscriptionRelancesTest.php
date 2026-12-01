<?php

namespace Tests\Feature;

use App\Http\Controllers\RelanceSubscriptionController;
use App\Models\BulkEmailSend;
use App\Models\BulkEmailSendRecipient;
use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Email\RelancesCiblees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * TASK-1925 R3 (decision Cyril, 01/12 : « deux desinscriptions ») — ne plus
 * recevoir les relances, sans toucher a la newsletter : lien signe dans chaque
 * relance, case dans les preferences, desinscrits ecartes et comptes.
 */
class TASK1925DesinscriptionRelancesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'Org Alpha']);
        $this->superadmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true, 'bio' => 'Admin', 'preferred_locale' => 'fr']);
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $this->org->id, 'user_id' => $this->superadmin->id,
        ]));
    }

    public function test_le_lien_signe_de_la_relance_desinscrit_sans_toucher_a_la_newsletter(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Camille', 'preferred_locale' => 'fr']);

        // Le lien part dans l'email, scope a l'organisation et signe.
        $rendu = app(RelancesCiblees::class)->pour($membre, RelancesCiblees::SANS_DEMANDE);
        $lien = RelanceSubscriptionController::urlDesinscription($membre);
        $this->assertSame($lien, $rendu['unsubscribe_url']);
        $this->assertStringContainsString('/org/'.$this->org->slug.'/relances/desinscription/'.$membre->id, $lien);
        $this->assertStringContainsString('signature=', $lien);
        $this->assertStringContainsString(e($lien), $rendu['body']);

        // Ouvrir le lien n'enregistre rien : la page demande confirmation, au tutoiement.
        $this->get($lien)->assertOk()
            ->assertSee('Ne plus recevoir les relances de Org Alpha ?')
            ->assertSee('La newsletter et tes autres notifications ne changent pas.')
            // Correctif (Cyril, 01/12) : sans logo propre, celui de BouclePro, jamais une initiale.
            ->assertSee('src="'.asset('brand/icon-192.png').'"', false)
            ->assertSee('data-newsletter-unsubscribe-confirm', false);
        $this->assertNull($membre->fresh()->reminders_unsubscribed_at);

        // La confirmation part sur SON url signee, portee par la page.
        $page = $this->get($lien)->getContent();
        preg_match('/action="([^"]+relances\/desinscription\/[^"]+)"/', $page, $m);
        $this->assertNotEmpty($m, 'La page porte le formulaire de confirmation.');
        $this->post(html_entity_decode($m[1]))->assertOk()->assertSee('C’est fait');
        $this->assertNotNull($membre->fresh()->reminders_unsubscribed_at);
        $this->assertNull($membre->fresh()->newsletter_unsubscribed_at, 'La newsletter ne change pas.');

        // Un clic de trop s'annule depuis la meme page.
        preg_match('/action="([^"]+relances\/desinscription\/[^"]+\/annuler[^"]*)"/', $this->get($lien)->getContent(), $annuler);
        $this->post(html_entity_decode($annuler[1]))->assertOk();
        $this->assertNull($membre->fresh()->reminders_unsubscribed_at);

        // Sans signature : refuse. Sous une autre organisation : introuvable.
        $this->get(route('organization.relances.unsubscribe', ['organization' => $this->org->slug, 'compte' => $membre->id]))->assertForbidden();
        $autre = Organization::factory()->create(['is_active' => true]);
        $this->get(URL::signedRoute('organization.relances.unsubscribe', ['organization' => $autre->slug, 'compte' => $membre->id]))->assertNotFound();
    }

    public function test_un_desinscrit_est_ecarte_compte_et_ignore_s_il_se_desinscrit_apres_la_creation(): void
    {
        $desinscrit = User::factory()->create(['organization_id' => $this->org->id, 'reminders_unsubscribed_at' => now()]);
        $tardif = User::factory()->create(['organization_id' => $this->org->id]);
        $actif = User::factory()->create(['organization_id' => $this->org->id]);
        $relances = app(RelancesCiblees::class);

        $ids = $relances->destinataires([$this->org->id], RelancesCiblees::SANS_DEMANDE)->pluck('users.id')->all();
        $this->assertNotContains($desinscrit->id, $ids);
        $this->assertContains($tardif->id, $ids);
        $this->assertSame(1, $relances->exclusions([$this->org->id], RelancesCiblees::SANS_DEMANDE)['desinscrits']);

        $this->actingAs($this->superadmin)->post(route('admin.relances.store'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'selection', 'organization_ids' => [$this->org->id],
        ])->assertRedirect();
        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();
        $this->assertSame(2, $send->total_recipients);

        $tardif->forceFill(['reminders_unsubscribed_at' => now()])->save();
        $etat = $this->actingAs($this->superadmin)->postJson(route('admin.relances.batch', $send))->assertOk()->json();

        $this->assertSame(1, $etat['sent']);
        $this->assertSame(1, $etat['skipped']);
        $this->assertSame(BulkEmailSendRecipient::STATUS_SKIPPED, $send->recipients()->where('user_id', $tardif->id)->value('status'));
        $this->assertSame([$actif->id], EmailLog::query()->where('data->source', 'relance')->pluck('user_id')->all());
    }

    public function test_la_case_des_preferences_et_le_libelle_des_ecartes(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id, 'preferred_locale' => 'fr']);

        $this->actingAs($membre)->post(route('notifications.preferences.reminders.update'), ['reminders' => '0'])
            ->assertRedirect()->assertSessionHas('success', 'Tu ne recevras plus les relances.');
        $this->assertNotNull($membre->fresh()->reminders_unsubscribed_at);
        $this->assertNull($membre->fresh()->newsletter_unsubscribed_at);

        $this->actingAs($membre)->post(route('notifications.preferences.reminders.update'), ['reminders' => '1'])
            ->assertSessionHas('success', 'Tu recevras les relances.');
        $this->assertNull($membre->fresh()->reminders_unsubscribed_at);

        $this->actingAs($membre)->get(route('organization.notifications.preferences.edit', ['organization' => $this->org->slug]))->assertOk()
            ->assertSee('data-reminders-preference', false)
            ->assertSee('Recevoir les relances')
            ->assertSee(route('organization.notifications.preferences.reminders.update', ['organization' => $this->org->slug]), false);

        $this->assertSame('désinscrit(s) des relances', __('relances.excluded.desinscrits'));
    }
}
