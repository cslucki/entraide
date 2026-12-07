<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1936 (demande Cyril, 06/12) — Fiche membre de l'administration : « Voir la fiche »,
 * « Modifier profil » (Se connecter sous + arrivee sur l'edition), et la page d'arrivee
 * de « Se connecter sous » bornee aux chemins internes.
 */
class TASK1936FicheMembreLiensTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'ofsh-test']);
        $this->superadmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
    }

    public function test_la_fiche_donne_le_lien_du_profil_et_le_chemin_de_son_edition(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $liens = $this->actingAs($this->superadmin)
            ->getJson(route('admin.users.profile-summary', $membre))
            ->assertOk()
            ->json('liens');

        $this->assertSame(
            route('organization.profile.show', ['organization' => 'ofsh-test', 'user' => $membre->profileRouteKey()]),
            $liens['fiche'],
        );
        $this->assertSame('/org/ofsh-test/profile/edit', $liens['modifier_profil']);
    }

    public function test_se_connecter_sous_arrive_sur_le_chemin_interne_demande(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($this->superadmin)
            ->post(route('admin.users.login-as', $membre), ['vers' => '/org/ofsh-test/profile/edit'])
            ->assertRedirect('/org/ofsh-test/profile/edit');

        $this->assertAuthenticatedAs($membre);
    }

    public function test_une_adresse_exterieure_retombe_sur_l_accueil(): void
    {
        foreach (['https://exemple.com/x', '//exemple.com/x', '/\\exemple.com', 'javascript:alert(1)'] as $vers) {
            $membre = User::factory()->create(['organization_id' => $this->org->id]);

            $this->actingAs($this->superadmin)
                ->post(route('admin.users.login-as', $membre), ['vers' => $vers])
                ->assertRedirect('/');
        }
    }

    public function test_les_liens_sont_dans_la_fiche_de_l_administration(): void
    {
        $this->actingAs($this->superadmin)->get(route('admin.users'))->assertOk()
            ->assertSee('data-profile-edit-as', false)
            ->assertSee('data-profile-view', false);
    }
}
