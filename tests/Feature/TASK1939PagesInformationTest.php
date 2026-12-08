<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1939 (demande Cyril, 08/12) — les quatre pages d'information scopees
 * (`/org/{slug}/mentions-legales`, `confidentialite`, `suppression-de-compte`,
 * `securite-enfants`) mettent la page Signalement en avant dans leur « Sommaire ».
 */
class TASK1939PagesInformationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['slug' => 'ofsh-1939', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->forgetInstance('current_organization');
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return [
            'mentions' => ['mentions-legales'],
            'confidentialite' => ['confidentialite'],
            'suppression' => ['suppression-de-compte'],
            'enfants' => ['securite-enfants'],
        ];
    }

    #[DataProvider('pages')]
    public function test_le_sommaire_porte_un_bouton_signalement_scope(string $page): void
    {
        $html = $this->get('/org/ofsh-1939/'.$page)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(url('/org/ofsh-1939/report'), '#').'"[^>]*data-legal-toc-report>#',
            $html,
        );
    }

    #[DataProvider('pages')]
    public function test_aucune_adresse_email_n_est_en_clair(string $page): void
    {
        $html = $this->get('/org/ofsh-1939/'.$page)->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('#[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}#', $html);
        $this->assertStringNotContainsString('mailto:', str_replace("'mailto:'", '', $html));
    }

    public function test_le_directeur_de_la_publication_a_un_lien_offusque(): void
    {
        $html = $this->get('/org/ofsh-1939/mentions-legales')->assertOk()->getContent();

        $this->assertStringContainsString('data-legal-director-email', $html);
        $this->assertStringContainsString('Écrire au directeur de la publication', $html);
        $this->assertStringContainsString('data-courriel="'.strrev('cslucki'.'@'.'gmail.com').'"', $html);
        $this->assertStringNotContainsString('teletravailleurs', $html);
    }

    public function test_la_securite_des_enfants_propose_d_ecrire_au_responsable(): void
    {
        $html = $this->get('/org/ofsh-1939/securite-enfants')->assertOk()->getContent();

        $this->assertStringContainsString('Email administrateur', $html);
        $this->assertStringContainsString('Écrire au responsable', $html);
        $this->assertStringContainsString('data-child-safety-email', $html);
    }

    public function test_l_accueil_artscilab_porte_le_badge_google_play(): void
    {
        Organization::factory()->create(['slug' => 'lp-1939', 'is_active' => true, 'is_public' => true, 'locale' => 'fr', 'homepage_template' => 'artscilab_hero']);
        app()->forgetInstance('current_organization');

        $html = $this->get('/org/lp-1939')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(url('/org/lp-1939/app'), '#').'"[^>]*data-footer-google-play#', $html);
    }

    /** @return array<string, array{string}> */
    public static function pagesVitrine(): array
    {
        return self::pages() + ['app' => ['app']];
    }

    #[DataProvider('pagesVitrine')]
    public function test_un_visiteur_voit_la_vitrine_de_l_organization(string $page): void
    {
        $html = $this->get('/org/ofsh-1939/'.$page)->assertOk()->getContent();

        $this->assertStringContainsString('data-bp-door="bouclepro_hero_v2"', $html);
        $this->assertStringContainsString('css/bp-door-backgrounds.css', $html);
        $this->assertStringContainsString('data-org-public-header', $html);
        $this->assertStringContainsString('data-org-public-mode', $html);
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(url('/org/ofsh-1939/login'), '#').'"[^>]*data-org-public-login#', $html);
        $this->assertStringContainsString('data-footer-google-play', $html);
    }

    public function test_la_vitrine_suit_le_gabarit_d_accueil_de_l_organization(): void
    {
        Organization::factory()->create(['slug' => 'lp-vitrine', 'is_active' => true, 'is_public' => true, 'locale' => 'en', 'homepage_template' => 'artscilab_hero', 'multilingual_enabled' => true]);
        app()->forgetInstance('current_organization');

        $html = $this->get('/org/lp-vitrine/securite-enfants')->assertOk()->getContent();

        $this->assertStringContainsString('data-bp-door="artscilab_hero"', $html);
        $this->assertStringContainsString('data-org-public-locale', $html);
        // demande Cyril (08/12) : le degrade reste, pas de bouton clair/sombre
        $this->assertStringNotContainsString('data-org-public-mode', $html);
    }

    public function test_un_membre_garde_la_navigation_de_l_application(): void
    {
        $membre = \App\Models\User::factory()->complete()->create([
            'organization_id' => \App\Models\Organization::where('slug', 'ofsh-1939')->value('id'),
            'email_verified_at' => now(),
        ]);

        $html = $this->actingAs($membre)->get('/org/ofsh-1939/mentions-legales')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-org-public-header', $html);
        $this->assertStringNotContainsString('data-bp-door=', $html);
    }
}
