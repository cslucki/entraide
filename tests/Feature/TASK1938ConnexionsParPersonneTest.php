<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1938 C2 (demande Cyril, 07/12) — « Voir tout » de la carte « Qui se connecte le plus
 * (30 jours) » mene a un classement PAR PERSONNE de l'historique de connexion, pas a la liste
 * brute des connexions.
 */
class TASK1938ConnexionsParPersonneTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Organization $autre;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1938', 'is_active' => true, 'name' => 'Org 1938']);
        $this->autre = Organization::factory()->create(['slug' => 'autre-1938', 'is_active' => true, 'name' => 'Autre 1938']);
        $this->superadmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true, 'email_verified_at' => now()]);
    }

    private function connexions(User $membre, int $n, int $ilYaJours = 1): void
    {
        for ($i = 0; $i < $n; $i++) {
            $log = LoginLog::create(['organization_id' => $membre->organization_id, 'user_id' => $membre->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0']);
            $log->forceFill(['created_at' => now()->subDays($ilYaJours)->subMinutes($i)])->save();
        }
    }

    private function classement(array $parametres): array
    {
        $html = $this->actingAs($this->superadmin)->get(route('admin.stats.login-history', $parametres))->assertOk()->getContent();
        preg_match_all('#<tr[^>]*data-login-history-person>.*?</tr>#s', $html, $lignes);

        return array_map(fn (string $l) => trim(preg_replace('/\s+/', ' ', strip_tags($l))), $lignes[0]);
    }

    public function test_les_personnes_sont_classees_par_nombre_de_connexions_sur_30_jours(): void
    {
        $alice = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice', 'name' => 'Assidue']);
        $bruno = User::factory()->create(['organization_id' => $this->autre->id, 'first_name' => 'Bruno', 'name' => 'Rare']);
        $this->connexions($alice, 4);
        $this->connexions($bruno, 2);
        // Hors fenetre : ne compte pas.
        $this->connexions($bruno, 5, ilYaJours: 40);

        $lignes = $this->classement(['vue' => 'personnes', 'jours' => 30]);

        $this->assertCount(2, $lignes);
        $this->assertMatchesRegularExpression('/Alice.*Org 1938.* 4 /u', $lignes[0]);
        $this->assertMatchesRegularExpression('/Bruno.*Autre 1938.* 2 /u', $lignes[1]);
    }

    public function test_la_fenetre_et_le_filtre_d_organisation_s_appliquent(): void
    {
        $bruno = User::factory()->create(['organization_id' => $this->autre->id, 'first_name' => 'Bruno']);
        $this->connexions($bruno, 2);
        $this->connexions($bruno, 5, ilYaJours: 40);

        $this->assertMatchesRegularExpression('/Bruno.* 7 /u', $this->classement(['vue' => 'personnes', 'jours' => 90])[0]);
        $this->assertSame([], $this->classement(['vue' => 'personnes', 'jours' => 30, 'organization_id' => $this->org->id]));
    }

    public function test_un_compte_supprime_reste_une_ligne(): void
    {
        $partant = User::factory()->create(['organization_id' => $this->org->id]);
        $this->connexions($partant, 3);
        $partant->forceDelete();

        $this->assertMatchesRegularExpression('/ 3 /', $this->classement(['vue' => 'personnes'])[0]);
    }

    public function test_voir_tout_de_la_carte_mene_au_classement(): void
    {
        $this->actingAs($this->superadmin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(e(route('admin.stats.login-history', ['vue' => 'personnes', 'jours' => 30])), false);
    }

    public function test_la_liste_des_connexions_reste_la_vue_par_defaut(): void
    {
        $this->connexions($this->superadmin, 1);

        $this->actingAs($this->superadmin)->get(route('admin.stats.login-history'))->assertOk()
            ->assertDontSee('data-login-history-people', false)
            ->assertSee('data-login-history-tabs', false);
    }

    /** TASK-1938 C3 — meme classement sur le tableau de bord de l'admin d'organisation. */
    public function test_l_admin_d_organisation_voit_le_classement_de_sa_seule_organisation(): void
    {
        $admin = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $admin->id]);
        $alice = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice']);
        $bruno = User::factory()->create(['organization_id' => $this->autre->id, 'first_name' => 'Bruno']);
        $this->connexions($alice, 3);
        $this->connexions($bruno, 9);

        $html = $this->actingAs($admin)->get(route('organization.admin.stats.login-history', [$this->org, 'vue' => 'personnes', 'jours' => 30]))->assertOk()->getContent();
        preg_match_all('#<tr[^>]*data-login-history-person>.*?</tr>#s', $html, $lignes);

        $this->assertCount(1, $lignes[0]);
        $this->assertMatchesRegularExpression('/Alice.* 3 /u', trim(preg_replace('/\s+/', ' ', strip_tags($lignes[0][0]))));
        $this->assertStringNotContainsString('Bruno', $html);

        $this->actingAs($admin)->get(route('organization.admin.dashboard', $this->org))->assertOk()
            ->assertSee(e(route('organization.admin.stats.login-history', [$this->org, 'vue' => 'personnes', 'jours' => 30])), false);
    }
}
