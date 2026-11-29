<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Organization;
use App\Models\PointLedger;
use App\Models\User;
use App\Models\UserSlug;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1913 C11 — `/admin/users/create` : Organization cible d'abord, puis un
 * condense de l'inscription et du Profil ; le compte nait approuve ET verifie,
 * sans aucun email ; 100 points par defaut ; cases de confidentialite
 * decochees.
 */
class TASK1913CreationUtilisateurAdminTest extends TestCase
{
    use RefreshDatabase;

    private Organization $defaut;

    private Organization $cible;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');

        $this->defaut = Organization::factory()->create(['slug' => 'defaut-c11', 'is_default' => true, 'is_active' => true]);
        $this->cible = Organization::factory()->create(['slug' => 'launchpals-c11', 'name' => 'Launchpals C11', 'is_active' => true]);
        app()->instance('current_organization', $this->defaut);
        $this->superAdmin = User::factory()->create(['organization_id' => $this->defaut->id, 'is_admin' => true]);
        Country::query()->firstOrCreate(['code' => 'FR'], ['name_fr' => 'France', 'name_en' => 'France', 'active' => true]);
    }

    private function envoyer(array $champs = [])
    {
        return $this->actingAs($this->superAdmin)->post(route('admin.users.store'), $champs + [
            'organization_id' => $this->cible->id,
            'first_name' => 'Camille',
            'name' => 'Martin',
            'email' => 'camille-c11@exemple.test',
            'password' => 'motdepasse1913',
            'password_confirmation' => 'motdepasse1913',
            'points' => 100,
        ]);
    }

    public function test_le_formulaire_propose_l_organisation_d_abord_100_points_et_cases_decochees(): void
    {
        $html = $this->actingAs($this->superAdmin)->get(route('admin.users.create'))->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'name="first_name"'), strpos($html, 'name="organization_id"'));
        $this->assertStringContainsString('<option value="'.$this->cible->id.'"', $html);
        $this->assertMatchesRegularExpression('/name="points" value="100"/', $html);
        $this->assertStringContainsString('data-profile-links', $html, 'Section « Autres liens ».');
        $this->assertDoesNotMatchRegularExpression('/data-marqueur="afficher-email"[^>]*checked|checked[^>]*data-marqueur="afficher-email"/', $html);
        $this->assertDoesNotMatchRegularExpression('/data-marqueur="afficher-telephone"[^>]*checked|checked[^>]*data-marqueur="afficher-telephone"/', $html);
        foreach (['phone', 'avatar', 'city', 'country_code', 'slogan', 'bio', 'website', 'linkedin_url', 'slug'] as $champ) {
            $this->assertMatchesRegularExpression('/name="'.$champ.'"(?![^>]*\brequired\b)[^>]*>/', $html, "$champ est facultatif.");
        }
    }

    public function test_un_compte_complet_dans_l_organisation_cible_sans_aucun_email(): void
    {
        Notification::fake();
        Mail::fake();

        $this->envoyer([
            'phone' => '0601020304',
            'avatar' => UploadedFile::fake()->image('camille.jpg', 400, 400),
            'city' => 'Lyon',
            'country_code' => 'FR',
            'slogan' => 'Je relie les gens.',
            'bio' => str_repeat('Accompagnement des associations. ', 5),
            'website' => 'https://camille.example',
            'linkedin_url' => 'https://www.linkedin.com/in/camille-martin',
            'slug' => 'camille-m',
            'profile_links' => [
                ['type' => 'instagram', 'url' => 'https://instagram.com/camille'],
                ['type' => 'instagram', 'url' => ''],
            ],
        ])->assertRedirect(route('admin.users'))->assertSessionHasNoErrors();

        $user = User::where('email', 'camille-c11@exemple.test')->sole();
        $this->assertSame($this->cible->id, $user->organization_id);
        $this->assertSame('Camille', $user->first_name);
        $this->assertSame('Martin', $user->name);
        $this->assertSame('0601020304', $user->phone);
        $this->assertSame('Lyon', $user->city);
        $this->assertSame('FR', $user->country_code);
        $this->assertSame('Je relie les gens.', $user->slogan);
        $this->assertSame('https://camille.example', $user->website);
        $this->assertSame('https://www.linkedin.com/in/camille-martin', $user->linkedin_url);
        $this->assertNotNull($user->avatar);
        Storage::disk('public')->assertExists($user->avatar);
        $this->assertFalse($user->show_email);
        $this->assertFalse($user->show_phone);
        $this->assertSame(100, $user->points_balance);
        $this->assertSame(100, (int) PointLedger::where('user_id', $user->id)->where('reason', 'welcome_bonus')->sum('delta'));
        $this->assertSame('camille-m', UserSlug::where('user_id', $user->id)->where('is_current', true)->value('slug'));
        // « Autres liens » : la ligne vide est ecartee, comme sur la page Profil.
        $this->assertSame([['type' => 'instagram', 'url' => 'https://instagram.com/camille']], $user->liensDeProfil());

        // Approuve ET verifie : rien a confirmer, rien a valider, aucun email.
        $this->assertNotNull($user->approved_at);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertNothingSent();
        Notification::assertNotSentTo($user, VerifyEmail::class);
        Mail::assertNothingOutgoing();
    }

    public function test_les_champs_facultatifs_peuvent_rester_vides(): void
    {
        $this->envoyer()->assertRedirect(route('admin.users'))->assertSessionHasNoErrors();

        $user = User::where('email', 'camille-c11@exemple.test')->sole();
        $this->assertNull($user->phone);
        $this->assertNull($user->avatar);
        $this->assertNull($user->country_code);
        $this->assertNotNull(UserSlug::where('user_id', $user->id)->where('is_current', true)->value('slug'), 'Adresse derivee du nom.');
    }

    public function test_l_unicite_de_l_email_et_de_l_adresse_se_juge_dans_l_organisation_cible(): void
    {
        // La meme adresse existe dans l'Organization PAR DEFAUT : permise dans la cible.
        User::factory()->create(['organization_id' => $this->defaut->id, 'email' => 'camille-c11@exemple.test']);
        $this->envoyer()->assertSessionHasNoErrors();

        // Deja prise dans la cible : refusee.
        $this->envoyer(['first_name' => 'Autre'])->assertSessionHasErrors('email');

        // Adresse de profil deja prise dans la cible, forme invalide, LinkedIn etranger, presentation trop courte.
        $this->envoyer([
            'email' => 'autre-c11@exemple.test',
            'slug' => UserSlug::where('organization_id', $this->cible->id)->value('slug'),
            'linkedin_url' => 'https://exemple.test/moi',
            'bio' => 'Trop court.',
        ])->assertSessionHasErrors(['slug', 'linkedin_url', 'bio']);
        $this->envoyer(['email' => 'autre2-c11@exemple.test', 'slug' => 'Pas Valide!'])->assertSessionHasErrors('slug');
        $this->envoyer(['email' => 'autre3-c11@exemple.test', 'profile_links' => [['type' => 'inconnu', 'url' => 'pas-une-url']]])
            ->assertSessionHasErrors(['profile_links.0.type', 'profile_links.0.url']);
    }

    public function test_un_admin_d_organisation_ne_cree_pas_de_compte_ici(): void
    {
        $adminDOrg = User::factory()->create(['organization_id' => $this->cible->id]);
        $this->cible->update(['admin_id' => $adminDOrg->id]);

        $this->actingAs($adminDOrg)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($adminDOrg)->post(route('admin.users.store'), ['organization_id' => $this->cible->id])->assertForbidden();
    }
}
