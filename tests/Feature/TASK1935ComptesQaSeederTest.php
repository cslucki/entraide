<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1935 (demande Cyril, 05/12) — les cinq comptes QA : prénom, nom, profil
 * fictif (slogan, présentation, site, LinkedIn, téléphone, ville, pays, langue,
 * URL de profil) et avatar aux initiales (`database/seeders/avatars/*.gif`). Le seeder
 * remet ces données même sur un compte déjà présent (jumeau de la PROD).
 */
class TASK1935ComptesQaSeederTest extends TestCase
{
    use RefreshDatabase;

    private const ATTENDUS = [
        'admin@bouclepro.test' => ['Demo1', 'Admin', 'main', 'FR', 'fr', 'AD'],
        'main.member1@bouclepro.test' => ['Demo Main', 'Member 1', 'main', 'FR', 'fr', 'D1'],
        'main.member2@bouclepro.test' => ['Demo Main', 'Member 2', 'main', 'FR', 'fr', 'D2'],
        'launchpals.member1@bouclepro.test' => ['Demo LaunchPals', 'Member 1', 'launchpals', 'US', 'en', 'L1'],
        'launchpals.member2@bouclepro.test' => ['Demo LaunchPals', 'Member 2', 'launchpals', 'US', 'en', 'L2'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Organization::factory()->create(['slug' => 'main', 'is_default' => true, 'is_active' => true]);
        Organization::factory()->create(['slug' => 'launchpals', 'is_active' => true]);
    }

    public function test_les_cinq_comptes_ont_leur_identite_leur_profil_et_leur_avatar(): void
    {
        $this->seed(UserSeeder::class);

        foreach (self::ATTENDUS as $email => [$prenom, $nom, $slug, $pays, $langue, $initiales]) {
            $u = User::where('email', $email)->firstOrFail();

            $this->assertSame($prenom, $u->first_name, $email);
            $this->assertSame($nom, $u->name, $email);
            $this->assertSame($slug, $u->organization->slug, $email);
            $this->assertSame($pays, $u->country_code, $email);
            $this->assertSame($langue, $u->preferred_locale, $email);
            $this->assertTrue(Hash::check('password', $u->password), $email);

            foreach (['slug', 'slogan', 'bio', 'website', 'linkedin_url', 'phone', 'city'] as $champ) {
                $this->assertNotEmpty($u->{$champ}, "{$email} : {$champ}");
            }
            $this->assertStringContainsString('linkedin.com', $u->linkedin_url);
            // L'URL de profil est au registre des adresses publiques (sinon 404).
            $this->assertTrue($u->slugs()->where('slug', $u->slug)->where('is_current', true)->exists(), $email);

            $this->assertSame('demo/'.$initiales.'.gif', $u->avatar, $email);
            Storage::disk('public')->assertExists('demo/'.$initiales.'.gif');
        }
    }

    public function test_les_gif_d_avatar_sont_versionnes_et_de_vrais_gif(): void
    {
        foreach (['AD', 'D1', 'D2', 'L1', 'L2'] as $initiales) {
            $chemin = database_path('seeders/avatars/'.$initiales.'.gif');
            $this->assertFileExists($chemin);
            $this->assertStringStartsWith('GIF8', (string) file_get_contents($chemin, false, null, 0, 4), $initiales);
        }
    }

    public function test_le_seeder_remet_l_identite_sur_un_compte_deja_present_et_ne_cree_pas_de_doublon(): void
    {
        $main = Organization::where('slug', 'main')->first();
        User::factory()->create([
            'email' => 'main.member1@bouclepro.test', 'organization_id' => $main->id,
            'first_name' => 'Demo', 'name' => 'Main Member 1', 'country_code' => null,
        ]);

        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);

        $this->assertSame(1, User::where('email', 'main.member1@bouclepro.test')->count());
        $u = User::where('email', 'main.member1@bouclepro.test')->first();
        $this->assertSame('Demo Main', $u->first_name);
        $this->assertSame('Member 1', $u->name);
        $this->assertSame('FR', $u->country_code);
        $this->assertSame(5, User::where('email', 'like', '%@bouclepro.test')->count());
    }
}
