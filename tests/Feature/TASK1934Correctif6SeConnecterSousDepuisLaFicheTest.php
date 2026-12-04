<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1934 correctif 6 (demande Cyril, 04/12) — « Se connecter sous » en haut
 * de la Fiche membre (pop-up Alpine des ecrans d'administration), comme sur
 * `/admin/users` : memes gardes que `loginAsUser()`, le lien n'est offert que
 * la ou il aboutira.
 */
class TASK1934Correctif6SeConnecterSousDepuisLaFicheTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->superadmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
    }

    private function resume(User $cible): array
    {
        return $this->actingAs($this->superadmin)->getJson(route('admin.users.profile-summary', $cible))->assertOk()->json('identite.connexion_sous');
    }

    public function test_un_membre_ordinaire_peut_etre_pris_sous_la_fiche(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->assertSame(['possible' => true, 'raison' => null], $this->resume($membre));
    }

    public function test_un_compte_banni_un_administrateur_et_soi_meme_sont_refuses_avec_leur_raison(): void
    {
        $banni = User::factory()->create(['organization_id' => $this->org->id]);
        $banni->forceFill(['banned_at' => now()])->save();
        $autreAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);

        // La raison est dite dans la langue de la requete : on verifie qu'elle existe et qu'elle differe d'un cas a l'autre.
        $raisons = [];
        foreach ([$banni, $autreAdmin, $this->superadmin] as $cible) {
            $resume = $this->resume($cible);
            $this->assertFalse($resume['possible']);
            $this->assertNotEmpty($resume['raison']);
            $raisons[] = $resume['raison'];
        }
        $this->assertCount(3, array_unique($raisons));
    }

    public function test_le_lien_se_connecter_sous_est_dans_la_fiche_des_ecrans_qui_l_utilisent(): void
    {
        $cible = User::factory()->create(['organization_id' => $this->org->id]);

        foreach ([route('admin.organizations'), route('admin.users'), route('admin.transactions')] as $url) {
            $this->actingAs($this->superadmin)->get($url)->assertOk()
                ->assertSee('data-profile-login-as', false)
                ->assertSee('profileId', false);
        }

        // Et le geste lui-meme reste celui de /admin/users : on devient la cible.
        $this->actingAs($this->superadmin)->post(route('admin.users.login-as', $cible))->assertRedirect('/');
        $this->assertAuthenticatedAs($cible);
    }
}
