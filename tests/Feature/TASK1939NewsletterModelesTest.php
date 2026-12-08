<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\LoginLog;
use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1939 points 2 et 3 (demande Cyril, 08/12) — `/admin/newsletter` : un menu
 * de choix du modele de newsletter (defaut `weekly_help_digest`).
 */
class TASK1939NewsletterModelesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'OFSH test']);
        $this->admin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        app()->forgetInstance('current_organization');
    }

    private const ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';

    /** Un membre et sa connexion depuis cet appareil. */
    private function membre(string $prenom, string $agent): User
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'email_verified_at' => now()]);
        LoginLog::query()->create(['organization_id' => $this->org->id, 'user_id' => $membre->id, 'ip_address' => '127.0.0.1', 'user_agent' => $agent]);

        return $membre;
    }

    private function formulaireGooglePlay(array $en_plus = []): array
    {
        return $en_plus + ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'system_template_slug' => 'google_play_info', 'devices' => ['phone_android'], 'demand_count' => 0, 'offer_count' => 0];
    }

    public function test_le_modele_google_play_info_existe_en_francais_et_en_anglais(): void
    {
        foreach (['fr', 'en'] as $langue) {
            $modele = \App\Models\SystemEmailTemplate::query()->where('slug', 'google_play_info')->where('locale', $langue)->whereNull('organization_id')->first();
            $this->assertNotNull($modele, $langue);
            $this->assertStringContainsString('href="{{ app_download_url }}"', $modele->content_html);
        }
    }

    public function test_l_ecran_google_play_info_propose_le_public_android_sans_les_sections_d_entraide(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter', ['modele' => 'google_play_info']))
            ->assertOk()
            ->assertSee('<option value="google_play_info" selected', false)
            ->assertSee('data-admin-newsletter-device="phone_android"', false)
            ->assertSee('data-admin-newsletter-device="phone_ios"', false)
            ->assertSee('data-admin-newsletter-device="desktop"', false)
            ->assertSee('data-admin-newsletter-device="tablet"', false)
            ->assertSee('data-admin-newsletter-signature', false)
            ->assertSee('data-admin-newsletter-include-header', false)
            ->assertSee('data-admin-newsletter-test-emails', false)
            ->assertDontSee('data-admin-newsletter-event-count', false)
            ->assertDontSee('data-admin-newsletter-newcomer-count', false);
    }

    public function test_l_apercu_compte_seulement_les_utilisateurs_android(): void
    {
        $this->membre('Alice', self::ANDROID);
        $this->membre('Ivan', self::IPHONE);

        $android = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr']))->assertOk();
        $this->assertSame(1, $android->json('recipients'));
        $this->assertStringContainsString('play.google.com/store/apps/details?id=com.bouclepro.app', (string) $android->json('html'));
        $this->assertStringContainsString('Google Play', (string) $android->json('subject'));

        $tous = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr', 'devices' => []]))->assertOk();
        // Alice, Ivan et l'admin : aucune section d'entraide n'est exigee.
        $this->assertSame(3, $tous->json('recipients'));
    }

    public function test_cocher_plusieurs_appareils_elargit_les_destinataires(): void
    {
        $this->membre('Alice', self::ANDROID);
        $this->membre('Ivan', self::IPHONE);
        $this->membre('Paul', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/149.0.0.0 Safari/537.36');

        $compte = fn (array $appareils) => $this->actingAs($this->admin)
            ->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr', 'devices' => $appareils]))
            ->assertOk()->json('recipients');

        $this->assertSame(1, $compte(['phone_android']));
        $this->assertSame(2, $compte(['phone_android', 'phone_ios']));
        $this->assertSame(3, $compte(['phone_android', 'phone_ios', 'desktop']));
        $this->assertSame(0, $compte(['tablet']));

        $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr', 'devices' => ['grille-pain']]))
            ->assertUnprocessable();

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaireGooglePlay(['devices' => ['desktop', 'phone_android']]))->assertRedirect();
        $envoi = BulkEmailSend::query()->sole();
        $this->assertSame('phone_android,desktop', $envoi->member_filter);
        $this->assertSame(2, $envoi->total_recipients);
        app()->setLocale('fr');
        $this->assertSame('connectés via Smartphone Android, Ordinateur', $envoi->publicLisible());
    }

    public function test_l_envoi_fige_les_utilisateurs_android_et_part_sans_contenu_d_entraide(): void
    {
        $alice = $this->membre('Alice', self::ANDROID);
        $this->membre('Ivan', self::IPHONE);

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaireGooglePlay())->assertRedirect();

        $envoi = BulkEmailSend::query()->sole();
        $this->assertSame('google_play_info', $envoi->system_template_slug);
        $this->assertSame(BulkEmailSend::MEMBER_FILTER_ANDROID, $envoi->member_filter);
        $this->assertSame([$alice->id], $envoi->recipients()->pluck('user_id')->all());

        // Rendu reel (pas un apercu) : rien a montrer en entraide, et pourtant l'email part.
        $rendu = app(BulkEmailSendService::class)->newsletterPour($alice->fresh(), $envoi);
        $this->assertNotNull($rendu);
        $this->assertStringContainsString('Alice', $rendu['body']);
    }

    public function test_l_url_telechargement_devient_le_lien_du_bouton(): void
    {
        $alice = $this->membre('Alice', self::ANDROID);
        $url = 'https://exemple.test/telecharger?app=bouclepro';

        $this->actingAs($this->admin)->get(route('admin.newsletter', ['modele' => 'google_play_info']))
            ->assertSee('data-admin-newsletter-download-url', false);

        $apercu = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr', 'app_download_url' => $url]))->assertOk();
        $this->assertStringContainsString('href="'.e($url).'"', (string) $apercu->json('html'));
        $this->assertStringNotContainsString('com.bouclepro.app', (string) $apercu->json('html'));

        // Vide : le lien Google Play par defaut.
        $defaut = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'en', 'app_download_url' => '']))->assertOk();
        $this->assertStringContainsString(e(BulkEmailSendService::URL_TELECHARGEMENT_PAR_DEFAUT), (string) $defaut->json('html'));

        $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $this->formulaireGooglePlay(['locale' => 'fr', 'app_download_url' => 'pas une url']))
            ->assertUnprocessable();

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaireGooglePlay(['app_download_url' => $url]))->assertRedirect();
        $envoi = BulkEmailSend::query()->sole();
        $this->assertSame($url, $envoi->app_download_url);
        $this->assertStringContainsString('href="'.e($url).'"', app(BulkEmailSendService::class)->newsletterPour($alice->fresh(), $envoi)['body']);
    }

    public function test_les_liens_mot_de_passe_et_bug_sont_scopes_a_l_organisation_du_membre(): void
    {
        $this->org->update(['slug' => 'ofsh-1939']);
        $alice = $this->membre('Alice', self::ANDROID);

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaireGooglePlay())->assertRedirect();
        $corps = app(BulkEmailSendService::class)->newsletterPour($alice->fresh(), BulkEmailSend::query()->sole())['body'];

        $this->assertStringContainsString('href="'.e(url('/org/ofsh-1939/forgot-password')).'"', $corps);
        $this->assertStringContainsString('href="'.e(url('/org/ofsh-1939/report?category=google_play_app')).'"', $corps);
        $this->assertStringNotContainsString('{{', $corps);
    }

    public function test_un_envoi_google_play_ne_bloque_pas_la_newsletter_d_entraide(): void
    {
        $this->membre('Alice', self::ANDROID);
        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $this->formulaireGooglePlay())->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.newsletter'))
            ->assertOk()
            ->assertDontSee('data-admin-newsletter-repeat', false)
            ->assertSee('data-admin-newsletter-history-model="google_play_info"', false);

        $this->actingAs($this->admin)->get(route('admin.newsletter', ['modele' => 'google_play_info']))
            ->assertSee('data-admin-newsletter-repeat', false);
    }

    public function test_le_menu_des_modeles_choisit_weekly_help_digest_par_defaut(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter'))
            ->assertOk()
            ->assertSee('data-admin-newsletter-model', false)
            ->assertSee('<option value="'.BulkEmailSendService::NEWSLETTER_SLUG.'" selected', false);
    }

    public function test_un_modele_inconnu_retombe_sur_le_defaut(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter', ['modele' => 'grille-pain']))
            ->assertOk()
            ->assertSee('<option value="'.BulkEmailSendService::NEWSLETTER_SLUG.'" selected', false);
    }
}
