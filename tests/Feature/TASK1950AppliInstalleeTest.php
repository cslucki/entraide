<?php

namespace Tests\Feature;

use App\Jobs\SendNewMessageReceivedEmail;
use App\Models\AppDevice;
use App\Models\Loop;
use App\Models\MemberNotificationDelivery;
use App\Models\Message;
use App\Models\Organization;
use App\Models\PushSubscription;
use App\Models\Transaction;
use App\Models\User;
use App\Services\LoopInvitationService;
use App\Support\Appli\AppliDuMembre;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmailDeliverer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1950 correctif 11 — qui utilise BouclePro en appli, et l'appli active
 * avec le Push remplace les emails de notification (sauf choix contraire du
 * membre ; jamais la newsletter).
 */
class TASK1950AppliInstalleeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['webpush.enabled' => true, 'webpush.vapid.public_key' => 'cle-publique-de-test']);

        $this->org = Organization::factory()->create(['slug' => 'org-1950c11', 'is_active' => true]);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'preferred_locale' => 'fr', 'email_verified_at' => now()]);
    }

    private function abonnement(User $u): PushSubscription
    {
        $abonnement = new PushSubscription([
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/t1950-'.bin2hex(random_bytes(6)),
            'p256dh' => str_repeat('a', 87),
            'auth' => str_repeat('b', 22),
        ]);
        $abonnement->user_id = (string) $u->id;
        $abonnement->save();

        return $abonnement->fresh();
    }

    private function signal(array $donnees = [])
    {
        return $this->actingAs($this->membre)->postJson('/appli/signal', $donnees + [
            'device' => str_repeat('d', 32),
            'model' => 'Pixel 7',
            'platform' => 'Android',
        ]);
    }

    public function test_le_lancement_par_l_appli_google_play_est_reconnu(): void
    {
        $this->actingAs($this->membre)
            ->withHeader('referer', 'android-app://com.bouclepro.app/')
            ->get('/?app=1')
            ->assertSessionHas(AppliDuMembre::SESSION_SOURCE, AppDevice::SOURCE_PLAY);

        $this->signal()->assertOk()->assertJson(['source' => 'play']);

        $appareil = AppDevice::query()->sole();
        $this->assertSame((string) $this->membre->id, $appareil->user_id);
        $this->assertSame('Pixel 7', $appareil->model);
        $this->assertNotSame(str_repeat('d', 32), $appareil->device_key, 'jamais l’identifiant brut');
    }

    public function test_la_version_1_0_3_se_reconnait_a_son_adresse_de_lancement(): void
    {
        $this->actingAs($this->membre)->get('/?app=1&source=play')
            ->assertSessionHas(AppliDuMembre::SESSION_SOURCE, AppDevice::SOURCE_PLAY);
    }

    public function test_le_site_installe_est_compte_a_part(): void
    {
        $this->actingAs($this->membre)->get('/?app=1')
            ->assertSessionHas(AppliDuMembre::SESSION_SOURCE, AppDevice::SOURCE_PWA);

        $this->signal()->assertOk()->assertJson(['source' => 'pwa']);
    }

    public function test_un_meme_appareil_reste_une_seule_ligne_et_garde_sa_source_google_play(): void
    {
        $this->signal(['source' => 'play'])->assertOk();
        $this->travel(2)->days();
        $this->signal(['source' => 'pwa'])->assertOk();

        $appareil = AppDevice::query()->sole();
        $this->assertSame('play', $appareil->source);
        $this->assertTrue($appareil->last_seen_at->greaterThan($appareil->first_seen_at));
    }

    public function test_l_abonnement_push_de_l_appareil_est_relie(): void
    {
        $abonnement = $this->abonnement($this->membre);

        $this->signal(['endpoint_hash' => $abonnement->endpoint_hash])->assertOk();

        $this->assertSame((string) $abonnement->id, AppDevice::query()->sole()->push_subscription_id);
    }

    public function test_un_visiteur_non_connecte_ne_signale_rien(): void
    {
        $this->postJson('/appli/signal', ['device' => str_repeat('d', 32)])->assertUnauthorized();
        $this->assertSame(0, AppDevice::query()->count());
    }

    public function test_l_appli_active_avec_le_push_remplace_l_email_pendant_30_jours(): void
    {
        $appli = app(AppliDuMembre::class);
        $cle = NotificationCatalogue::LOOP_INVITATION;

        $this->assertFalse($appli->remplaceLEmail($this->membre, $cle), 'sans appli');

        $this->signal()->assertOk();
        $this->assertFalse($appli->remplaceLEmail($this->membre, $cle), 'appli sans Push');

        $this->signal(['endpoint_hash' => $this->abonnement($this->membre)->endpoint_hash, 'device' => str_repeat('e', 32)])->assertOk();
        $this->assertTrue($appli->remplaceLEmail($this->membre, $cle));

        $this->membre->forceFill(['emails_avec_appli' => true])->save();
        $this->assertFalse($appli->remplaceLEmail($this->membre->fresh(), $cle), 'le membre a redemandé ses emails');
        $this->membre->forceFill(['emails_avec_appli' => false])->save();

        $this->travel(AppDevice::JOURS_D_INACTIVITE + 1)->days();
        $this->assertFalse($appli->remplaceLEmail($this->membre->fresh(), $cle), 'appli inutilisée depuis plus de 30 jours');
    }

    public function test_le_push_eteint_cote_serveur_ne_coupe_aucun_email(): void
    {
        $this->signal(['endpoint_hash' => $this->abonnement($this->membre)->endpoint_hash])->assertOk();
        config(['webpush.enabled' => false]);

        $this->assertFalse(app(AppliDuMembre::class)->remplaceLEmail($this->membre, NotificationCatalogue::LOOP_INVITATION));
    }

    public function test_le_livreur_ne_part_pas_quand_l_appli_le_remplace(): void
    {
        config(['mail.default' => 'array']);
        Mail::forgetMailers();
        $this->signal(['endpoint_hash' => $this->abonnement($this->membre)->endpoint_hash])->assertOk();

        $expediteur = User::factory()->create(['organization_id' => $this->org->id]);
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $expediteur->id, 'status' => 'active']);
        $invitation = app(LoopInvitationService::class)->invite($boucle, $expediteur, $this->membre->email);

        $livraison = MemberNotificationDelivery::query()
            ->forChannel(NotificationCatalogue::CHANNEL_EMAIL)
            ->where('notification_id', fn ($q) => $q->select('id')->from('member_notifications')
                ->where('object_id', $invitation->id)->where('recipient_id', $this->membre->id))
            ->firstOrFail();

        app(NotificationEmailDeliverer::class)->deliver((string) $livraison->notification_id);

        $livraison->refresh();
        $this->assertSame('skipped_preference', $livraison->status);
        $this->assertSame('email_replaced_by_app_push', $livraison->diagnostic);
    }

    public function test_le_reglage_n_apparait_qu_apres_un_usage_de_l_appli_et_s_enregistre(): void
    {
        $page = fn () => $this->actingAs($this->membre)->get(route('notifications.preferences.edit'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-appli-emails-preference', $page());

        $this->signal()->assertOk();
        $this->assertStringContainsString('data-appli-emails-preference', $page());

        $this->actingAs($this->membre)->post(route('notifications.preferences.appli.update'), ['emails_avec_appli' => '1'])->assertRedirect();
        $this->assertTrue($this->membre->fresh()->emails_avec_appli);
    }

    public function test_la_page_d_administration_liste_les_appareils_et_filtre_par_organisation(): void
    {
        $this->signal(['source' => 'play'])->assertOk();
        $autreOrg = Organization::factory()->create(['is_active' => true]);
        $autre = User::factory()->create(['organization_id' => $autreOrg->id, 'first_name' => 'Zoé', 'name' => 'Autre']);
        app(AppliDuMembre::class)->signaler($autre, str_repeat('f', 32), 'pwa', null, 'Android', null);

        $superadmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true]);

        $toutes = $this->actingAs($superadmin)->get(route('admin.stats.app'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($toutes, 'data-app-device='));
        $this->assertStringContainsString('Appli Google Play', $toutes);
        $this->assertStringContainsString('Pixel 7', $toutes);

        $filtree = $this->actingAs($superadmin)->get(route('admin.stats.app', ['organization_id' => $autreOrg->id]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($filtree, 'data-app-device='));
        $this->assertStringContainsString('Zoé Autre', $filtree);

        $this->actingAs($this->membre)->get(route('admin.stats.app'))->assertForbidden();
    }

    public function test_l_email_d_un_message_prive_ne_part_pas_quand_l_appli_le_remplace(): void
    {
        $expediteur = User::factory()->create(['organization_id' => $this->org->id]);
        $echange = Transaction::factory()->create([
            'organization_id' => $this->org->id,
            'buyer_id' => $expediteur->id,
            'seller_id' => $this->membre->id,
            'status' => 'accepted',
            'points_proposed' => 50,
        ]);
        app()->instance('current_organization', $this->org);
        $message = Message::create([
            'transaction_id' => $echange->id, 'sender_id' => $expediteur->id,
            'body' => 'Bonjour', 'type' => 'user', 'organization_id' => $this->org->id,
        ]);
        $envoyer = fn () => (new SendNewMessageReceivedEmail((string) $echange->id, (string) $message->id, (string) $this->membre->id))->handle();

        $this->signal(['endpoint_hash' => $this->abonnement($this->membre)->endpoint_hash])->assertOk();
        $envoyer();
        $this->assertDatabaseMissing('email_logs', ['to_email' => $this->membre->email]);

        $this->membre->forceFill(['emails_avec_appli' => true])->save();
        $envoyer();
        $this->assertDatabaseHas('email_logs', ['to_email' => $this->membre->email]);
    }
}
