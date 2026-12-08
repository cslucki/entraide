<?php

namespace Tests\Feature;

use App\Models\LoginLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1939 point 1 (demande Cyril, 08/12) — les compteurs « Repartition par
 * appareil » de `/admin/stats/login-history` sont des liens qui filtrent la
 * liste sur leur appareil, en gardant l'Organisation choisie.
 */
class TASK1939CompteursAppareilsCliquablesTest extends TestCase
{
    use RefreshDatabase;

    private const ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Mobile Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';

    private Organization $organization;

    private User $superAdmin;

    private User $androidien;

    private User $iphoniste;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'org-1939-1', 'is_active' => true]);
        $this->superAdmin = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_admin' => true,
            'email_verified_at' => now(),
        ]);
        $this->androidien = User::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Alice Androidienne']);
        $this->iphoniste = User::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Ivan Iphoniste']);

        LoginLog::query()->delete();
        $this->journaliser($this->androidien, self::ANDROID);
        $this->journaliser($this->iphoniste, self::IPHONE);
    }

    private function journaliser(User $user, string $agent): void
    {
        LoginLog::query()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => $agent,
        ]);
    }

    public function test_chaque_compteur_est_un_lien_qui_garde_l_organisation(): void
    {
        $reponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.stats.login-history', ['organization_id' => $this->organization->id]))
            ->assertOk();

        $attendu = e(route('admin.stats.login-history', ['organization_id' => $this->organization->id, 'device' => 'phone_android']));
        $reponse->assertSee('href="'.$attendu.'"', false);
    }

    public function test_la_cle_android_filtre_la_liste_sans_iphone(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.stats.login-history', ['organization_id' => $this->organization->id, 'device' => 'phone_android']))
            ->assertOk()
            ->assertSee('Alice Androidienne')
            ->assertDontSee('Ivan Iphoniste')
            ->assertSee('aria-current="true"', false)
            ->assertSee('<option value="phone_android" selected', false);
    }

    public function test_la_cle_android_filtre_aussi_la_vue_par_personne(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.stats.login-history', ['vue' => 'personnes', 'device' => 'phone_ios']))
            ->assertOk()
            ->assertSee('Ivan Iphoniste')
            ->assertDontSee('Alice Androidienne');
    }

    public function test_une_valeur_inconnue_reste_ignoree(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.stats.login-history', ['device' => 'grille-pain']))
            ->assertOk()
            ->assertSee('Alice Androidienne')
            ->assertSee('Ivan Iphoniste');
    }
}
