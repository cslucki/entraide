<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\Users\AccountSwitch;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * TASK-1945 C2 — rester connecte sur le telephone (PWA, appli Google Play).
 *
 * Se deconnecter, ou changer de compte, sur UN appareil ne coupe plus la
 * connexion persistante des autres : le `remember_token` ne tourne plus.
 */
class TASK1945ConnexionPersistanteMultiAppareilsTest extends TestCase
{
    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'is_active' => true,
            'is_default' => true,
            'is_public' => true,
        ]);

        app()->instance('current_organization', $this->organization);
    }

    private function membre(array $attributs = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'approved_at' => now(),
            'email_verified_at' => now(),
            'remember_token' => 'jeton-du-telephone-0123456789',
        ], $attributs));
    }

    /** Le cookie de reconnexion que le telephone a recu a sa connexion. */
    private function cookieDuTelephone(User $membre): string
    {
        return $membre->getAuthIdentifier().'|'.$membre->getRememberToken().'|'.$membre->getAuthPassword();
    }

    public function test_se_deconnecter_sur_l_ordinateur_laisse_le_telephone_connecte(): void
    {
        $membre = $this->membre();
        $cookie = $this->cookieDuTelephone($membre);

        // L'ordinateur se deconnecte.
        $this->actingAs($membre)->post(route('logout'));
        $this->assertGuest();

        // Le telephone revient apres la fin de sa session : seul son cookie de
        // reconnexion l'identifie.
        Auth::forgetGuards();
        $this->flushSession();

        $this->withCookie(Auth::guard('web')->getRecallerName(), $cookie)
            ->get(route('dashboard'));

        $this->assertAuthenticatedAs($membre);
    }

    public function test_changer_de_compte_sur_l_ordinateur_laisse_le_telephone_connecte(): void
    {
        $autre = Organization::factory()->create(['is_active' => true]);
        $depart = $this->membre(['email' => 'personne@bouclepro.test']);
        $arrivee = User::factory()->create([
            'organization_id' => $autre->id,
            'email' => 'personne@bouclepro.test',
            'approved_at' => now(),
            'email_verified_at' => now(),
        ]);

        $this->actingAs($depart);
        app(AccountSwitch::class)->versLeCompte($arrivee);

        $this->assertSame('jeton-du-telephone-0123456789', $depart->fresh()->getRememberToken(),
            'le compte quitte sur l\'ordinateur garde le jeton de ses autres appareils');
    }

    public function test_changer_de_mot_de_passe_reste_le_moyen_de_tout_deconnecter(): void
    {
        $source = (string) file_get_contents(app_path('Http/Controllers/Auth/NewPasswordController.php'));

        $this->assertStringContainsString("'remember_token' => Str::random(60)", $source);
    }
}
