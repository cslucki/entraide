<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1921 correctif D — sur la page d'accueil d'une Organization, un bouton
 * « Connexion (local) » vers `/login`, a cote de « Rejoindre la boucle ».
 *
 * Seulement en local ou via un tunnel `*.trycloudflare.com`, jamais en
 * production, et seulement pour un visiteur non connecte.
 */
class TASK1921LocalLoginButtonTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'slug' => 't1921-login',
            'is_active' => true,
            'is_public' => true,
            'homepage_template' => 'bouclepro_hero_v2',
        ]);
    }

    public function test_en_local_le_bouton_mene_a_la_connexion_globale(): void
    {
        $this->app['env'] = 'local';

        $this->get('/org/'.$this->org->slug)
            ->assertOk()
            ->assertSee('data-hero-local-login', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('Connexion (local)');
    }

    public function test_via_un_tunnel_cloudflare_le_bouton_est_present(): void
    {
        $this->get('https://essai-recette-bouclepro.trycloudflare.com/org/'.$this->org->slug)
            ->assertOk()
            ->assertSee('data-hero-local-login', false);
    }

    public function test_hors_local_et_hors_tunnel_le_bouton_est_absent(): void
    {
        $this->get('/org/'.$this->org->slug)
            ->assertOk()
            ->assertSee('Rejoindre la boucle')
            ->assertDontSee('data-hero-local-login', false);
    }

    public function test_en_production_jamais_meme_avec_un_hote_cloudflare(): void
    {
        $this->app['env'] = 'production';

        $this->get('https://essai-recette-bouclepro.trycloudflare.com/org/'.$this->org->slug)
            ->assertOk()
            ->assertSee('Rejoindre la boucle')
            ->assertDontSee('data-hero-local-login', false);
    }

    public function test_un_visiteur_connecte_ne_le_voit_pas(): void
    {
        $this->app['env'] = 'local';
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($membre)
            ->get('/org/'.$this->org->slug)
            ->assertOk()
            ->assertDontSee('data-hero-local-login', false);
    }
}
