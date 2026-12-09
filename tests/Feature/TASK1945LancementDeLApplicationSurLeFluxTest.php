<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1945 C1 — lancer l'application (PWA ou appli Google Play) mene le
 * membre connecte sur le Flux de son Organization. La racine ouverte depuis
 * le site garde son comportement.
 */
class TASK1945LancementDeLApplicationSurLeFluxTest extends TestCase
{
    use RefreshDatabase;

    private Organization $parDefaut;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parDefaut = Organization::factory()->create([
            'slug' => 'defaut-'.uniqid(),
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    private function organization(): Organization
    {
        return Organization::factory()->create([
            'slug' => 'collectif-'.uniqid(),
            'is_active' => true,
            'is_default' => false,
        ]);
    }

    private function membreDe(Organization $organization, array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $organization->id,
            'is_admin' => false,
        ], $attributs));
    }

    public function test_le_manifeste_lance_la_pwa_avec_le_parametre_et_garde_son_identite(): void
    {
        $manifeste = $this->get('/site.webmanifest')->json();

        $this->assertSame('/?app=1', $manifeste['start_url']);
        $this->assertSame('/', $manifeste['id']);
        $this->assertSame('/', $manifeste['scope']);
    }

    public function test_la_pwa_lancee_mene_le_membre_sur_le_flux_de_son_organization(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->membreDe($organization))
            ->get('/?app=1')
            ->assertRedirect('/org/'.$organization->slug.'/flux');
    }

    public function test_l_appli_google_play_lancee_mene_aussi_sur_le_flux(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->membreDe($organization))
            ->get('/', ['Referer' => 'android-app://com.bouclepro.app/'])
            ->assertRedirect('/org/'.$organization->slug.'/flux');
    }

    public function test_le_membre_de_l_organization_par_defaut_arrive_sur_son_flux(): void
    {
        $this->actingAs($this->membreDe($this->parDefaut))
            ->get('/?app=1')
            ->assertRedirect('/flux');
    }

    public function test_l_administrateur_d_organization_arrive_aussi_sur_le_flux(): void
    {
        $organization = $this->organization();
        $admin = $this->membreDe($organization);
        $organization->forceFill(['admin_id' => $admin->id])->save();

        $this->actingAs($admin)
            ->get('/?app=1')
            ->assertRedirect('/org/'.$organization->slug.'/flux');
    }

    public function test_la_racine_ouverte_depuis_le_site_ne_change_pas(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->membreDe($organization))
            ->get('/')
            ->assertRedirect('/org/'.$organization->slug);
    }

    public function test_un_visiteur_non_connecte_garde_la_racine_ordinaire(): void
    {
        $avec = $this->get('/?app=1');
        $sans = $this->get('/');

        $this->assertSame($sans->getStatusCode(), $avec->getStatusCode());
        $this->assertSame($sans->headers->get('Location'), $avec->headers->get('Location'));
    }

    public function test_un_compte_sans_organization_active_garde_la_racine_ordinaire(): void
    {
        $fermee = Organization::factory()->create([
            'slug' => 'fermee-'.uniqid(),
            'is_active' => false,
            'is_default' => false,
        ]);

        $reponse = $this->actingAs($this->membreDe($fermee))->get('/?app=1');

        $this->assertStringNotContainsString('/flux', (string) $reponse->headers->get('Location'));
    }
}
