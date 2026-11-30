<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1921 correctif E — sur la page de connexion, un oeil pour afficher le
 * mot de passe, en local comme en production.
 */
class TASK1921LoginPasswordToggleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $defaut;

    private Organization $alpha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaut = Organization::factory()->create([
            'slug' => 'defaut-1921', 'name' => 'BouclePro',
            'is_active' => true, 'is_public' => true, 'is_default' => true,
        ]);
        $this->alpha = Organization::factory()->create([
            'slug' => 'alpha-1921', 'name' => 'Alpha',
            'is_active' => true, 'is_public' => true, 'is_default' => false,
        ]);
    }

    private function bouton(string $html): string
    {
        $this->assertSame(1, preg_match('/<button type="button"\s+data-password-toggle[^>]*>/', $html, $m), 'bouton oeil absent');

        return $m[0];
    }

    /** L'ATTRIBUT `disabled`, pas les variantes `disabled:` de ses classes. */
    private function estDesactive(string $bouton): bool
    {
        return preg_match('/\sdisabled(?=[\s>=])/', $bouton) === 1;
    }

    public function test_la_connexion_globale_porte_l_oeil_relie_au_champ_mot_de_passe(): void
    {
        $html = $this->withSession(['locale' => 'fr'])->get(route('login'))->assertOk()->getContent();
        $bouton = $this->bouton($html);

        // `type=button` : un clic n'envoie pas le formulaire.
        $this->assertStringContainsString('aria-controls="password"', $bouton);
        $this->assertStringContainsString('aria-pressed="false"', $bouton);
        $this->assertStringContainsString('aria-label="Afficher le mot de passe"', $bouton);
        $this->assertStringContainsString('data-label-hide="Masquer le mot de passe"', $bouton);
        $this->assertFalse($this->estDesactive($bouton));

        // Le champ reste masque au chargement, et le script de bascule est servi.
        $this->assertMatchesRegularExpression('/<input id="password" type="password"[^>]*data-password-toggle-field/', $html);
        $this->assertStringContainsString("champ.type = afficher ? 'text' : 'password';", $html);
    }

    public function test_la_porte_d_une_organization_porte_aussi_l_oeil(): void
    {
        $html = $this->get(route('organization.login', ['organization' => $this->alpha, 'org' => $this->alpha->slug]))->assertOk()->getContent();

        $this->assertFalse($this->estDesactive($this->bouton($html)));
    }

    public function test_l_oeil_est_desactive_quand_les_identifiants_sont_verrouilles(): void
    {
        // La porte par defaut n'est qu'un aiguillage (T1915) : identifiants
        // verrouilles, l'oeil aussi.
        $html = $this->get(route('organization.login', $this->defaut))->assertOk()->getContent();

        $this->assertTrue($this->estDesactive($this->bouton($html)));
        $this->assertSame(2, substr_count($html, 'data-login-locked'));
    }

    public function test_en_anglais_l_oeil_parle_anglais(): void
    {
        $bouton = $this->bouton($this->withSession(['locale' => 'en'])->get(route('login'))->assertOk()->getContent());

        $this->assertStringContainsString('aria-label="Show password"', $bouton);
        $this->assertStringContainsString('data-label-hide="Hide password"', $bouton);
    }
}
