<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1915 — l'Organization PAR DEFAUT (`is_default`, en PROD « BouclePro »,
 * slug `main`) ne figure plus dans le menu « Organisation » des portes
 * `/org/{slug}/login`.
 *
 * Le bouton « Se connecter » de la marque mene a la porte de l'Organization par
 * defaut ; son menu y listait « BouclePro » en tete, et les membres la
 * choisissaient au lieu de la leur. Cette porte n'est plus qu'un aiguillage :
 * identifiants verrouilles tant qu'une autre Organization n'est pas choisie.
 * `/login` garde son selecteur complet.
 */
class TASK1915LoginMenuSansOrganisationParDefautTest extends TestCase
{
    use RefreshDatabase;

    private Organization $defaut;

    private Organization $alpha;

    private Organization $beta;

    protected function setUp(): void
    {
        parent::setUp();

        $this->defaut = Organization::factory()->create([
            'slug' => 'defaut-1915', 'name' => 'BouclePro',
            'is_active' => true, 'is_public' => true, 'is_default' => true,
        ]);
        $this->alpha = Organization::factory()->create([
            'slug' => 'alpha-1915', 'name' => 'Alpha',
            'is_active' => true, 'is_public' => true, 'is_default' => false,
        ]);
        $this->beta = Organization::factory()->create([
            'slug' => 'beta-1915', 'name' => 'Beta',
            'is_active' => true, 'is_public' => true, 'is_default' => false,
        ]);
    }

    private function entre(string $html, string $debut, string $fin): string
    {
        $a = strpos($html, $debut);
        $this->assertNotFalse($a, "Repere absent : {$debut}");
        $b = strpos($html, $fin, $a);
        $this->assertNotFalse($b, "Fin absente : {$fin}");

        return substr($html, $a, $b - $a);
    }

    private function menu(string $html): string
    {
        return $this->entre($html, 'id="organization-nav"', '</select>');
    }

    private function sansJavascript(string $html): string
    {
        return $this->entre($html, '<noscript>', '</noscript>');
    }

    private function item(Organization $organisation): string
    {
        return 'data-login-organization-switch-item="'.$organisation->slug.'"';
    }

    public function test_la_porte_par_defaut_n_est_qu_un_aiguillage_vers_les_autres(): void
    {
        $html = $this->get(route('organization.login', $this->defaut))->assertOk()->getContent();

        $menu = $this->menu($html);
        $this->assertStringNotContainsString($this->item($this->defaut), $menu);
        $this->assertStringContainsString($this->item($this->alpha), $menu);
        $this->assertStringContainsString($this->item($this->beta), $menu);

        $liens = $this->sansJavascript($html);
        $this->assertStringNotContainsString(route('organization.login', $this->defaut), $liens);
        $this->assertStringContainsString(route('organization.login', $this->alpha), $liens);
        $this->assertStringContainsString(route('organization.login', $this->beta), $liens);

        // Le verrou T1749 tient : email et mot de passe grises.
        $this->assertSame(2, substr_count($html, 'data-login-locked'));
    }

    public function test_une_autre_porte_ne_propose_plus_l_organisation_par_defaut(): void
    {
        $html = $this->get(route('organization.login', $this->alpha))->assertOk()->getContent();

        $menu = $this->menu($html);
        $this->assertStringNotContainsString($this->item($this->defaut), $menu);
        // La porte courante reste nommee, pour qui veut se confirmer.
        $this->assertStringContainsString($this->item($this->alpha), $menu);
        $this->assertStringContainsString($this->item($this->beta), $menu);

        $liens = $this->sansJavascript($html);
        $this->assertStringNotContainsString(route('organization.login', $this->defaut), $liens);
        $this->assertStringContainsString(route('organization.login', $this->beta), $liens);
    }

    public function test_login_global_garde_l_organisation_par_defaut_dans_son_selecteur(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('data-login-organization-selector', $html);
        $this->assertStringContainsString('value="'.$this->defaut->slug.'"', $html);
        $this->assertStringContainsString('value="'.$this->alpha->slug.'"', $html);
        $this->assertStringNotContainsString('data-login-organization-switch', $html);
    }

    public function test_sans_autre_porte_que_la_par_defaut_la_page_reste_un_formulaire_simple(): void
    {
        // Cas limite : la seule autre Organization publique est celle par
        // defaut. Plus de menu, donc plus de verrou (regle T1749 : une seule
        // porte) — jamais un formulaire grise sans moyen d'en sortir.
        $this->beta->forceFill(['is_public' => false])->save();

        $html = $this->get(route('organization.login', $this->alpha))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-login-organization-switch', $html);
        $this->assertStringNotContainsString('data-login-locked', $html);
    }

    public function test_sans_organisation_marquee_par_defaut_rien_n_est_masque(): void
    {
        // Pas de repli sur « la plus ancienne Organization active » : il
        // masquerait une vraie Organization.
        $this->defaut->forceFill(['is_default' => false])->save();

        $menu = $this->menu($this->get(route('organization.login', $this->alpha))->assertOk()->getContent());

        $this->assertStringContainsString($this->item($this->defaut), $menu);
    }
}
