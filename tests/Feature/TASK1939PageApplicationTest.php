<?php

namespace Tests\Feature;

use App\Models\BugReport;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1939 (demande Cyril, 08/12) — page de presentation de l'application Android
 * (`/org/{slug}/app`) et categorie de signalement « Application Google Play », pre-choisie
 * par le lien, avec la page de l'application pour page concernee.
 */
class TASK1939PageApplicationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'ofsh-1939', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => false]);
        app()->forgetInstance('current_organization');
    }

    public function test_la_page_de_l_application_est_publique_et_scopee(): void
    {
        $reponse = $this->get('/org/ofsh-1939/app')->assertOk();

        $reponse->assertSee('data-google-play-page', false)
            ->assertSee('href="'.e(config('android.play_store_url')).'"', false)
            ->assertSee('img/google-play/01.png', false)
            ->assertSee('img/google-play/06.png', false)
            ->assertSee('href="'.e(url('/org/ofsh-1939/forgot-password')).'"', false)
            ->assertSee('href="'.e(url('/org/ofsh-1939/report?category=google_play_app')).'"', false);
    }

    public function test_la_categorie_google_play_existe_et_s_enregistre(): void
    {
        $this->assertContains(BugReport::GOOGLE_PLAY_APP, BugReport::CATEGORIES);

        $this->actingAs($this->membre)
            ->post(route('organization.bug-reports.store', $this->org), ['category' => 'google_play_app', 'details' => 'L’application ne s’ouvre pas.'])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('bug_reports', ['organization_id' => $this->org->id, 'category' => 'google_play_app']);
    }

    public function test_le_lien_pre_choisit_la_categorie_et_la_page_de_l_application(): void
    {
        $reponse = $this->actingAs($this->membre)->get('/org/ofsh-1939/report?category=google_play_app')->assertOk();

        $reponse->assertSee('<option value="google_play_app" selected', false)
            ->assertSee('name="page_url" value="'.e(url('/org/ofsh-1939/app')).'"', false);
    }

    public function test_sans_parametre_aucune_categorie_n_est_pre_choisie(): void
    {
        $this->actingAs($this->membre)->get('/org/ofsh-1939/report?category=piratage')
            ->assertOk()
            ->assertDontSee('selected>', false);
    }

    public function test_sur_ordinateur_l_anneau_et_ses_quatre_cartes_remplacent_l_image(): void
    {
        $html = $this->get('/org/ofsh-1939/app')->assertOk()->getContent();

        $this->assertStringContainsString('data-google-play-hero', $html);
        $this->assertSame(4, substr_count($html, 'class="gp-card '));
        $this->assertStringContainsString('@keyframes gp-orbite', $html);
        // l'image reste, masquee au-dela de 768 px : c'est elle que voit le smartphone
        $this->assertStringContainsString('class="gp-hero-img', $html);
        $this->assertStringContainsString('img/google-play/01.png', $html);
    }

    public function test_en_anglais_les_visuels_traduits_sont_servis(): void
    {
        Organization::factory()->create(['slug' => 'lp-1939', 'is_active' => true, 'is_public' => true, 'locale' => 'en']);
        app()->forgetInstance('current_organization');

        $html = $this->get('/org/lp-1939/app')->assertOk()->getContent();

        foreach (['01', '02', '03', '04', '05', '06'] as $n) {
            $this->assertStringContainsString('img/google-play/'.$n.'_EN.png', $html);
            $this->assertFileExists(public_path('img/google-play/'.$n.'_EN.png'));
        }
        $this->assertStringContainsString('I need support', $html);
    }
}
