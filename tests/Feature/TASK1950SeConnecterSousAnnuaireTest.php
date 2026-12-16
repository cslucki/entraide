<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\UserSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1950 correctif 4 (demande Cyril, 11/12) — « Se connecter sous » sur les cartes de
 * l'annuaire, pour l'admin de l'Organization et le SuperAdmin seulement. Meme route et memes
 * regles que la liste des membres de l'admin d'Organization (TASK-1938 C8) ; le retour au
 * compte admin ramene a l'annuaire, pas a la liste de l'admin.
 */
class TASK1950SeConnecterSousAnnuaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $orgAdmin;

    private User $superadmin;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1950c4',
            'is_active' => true,
            'is_public' => true,
        ]);

        app()->instance('current_organization', $this->organization);

        $this->orgAdmin = $this->membre('Ada', 'Admin');
        $this->organization->update(['admin_id' => $this->orgAdmin->id]);
        $this->superadmin = $this->membre('Sam', 'Super', ['is_admin' => true]);
        $this->membre = $this->membre('Mona', 'Membre');

        Http::preventStrayRequests();
        Http::fake();
    }

    public static function vues(): array
    {
        return [
            'grille' => [[]],
            'nouveaux arrivés' => [['view' => 'latest']],
        ];
    }

    #[DataProvider('vues')]
    public function test_l_admin_de_l_organisation_a_le_bouton_sur_un_membre_et_jamais_sur_un_administrateur(array $vue): void
    {
        $html = $this->annuaire($this->orgAdmin, $vue);

        $this->assertStringContainsString($this->bouton($this->membre), $html);
        $this->assertStringContainsString('action="'.route('organization.admin.users.login-as', [$this->organization, $this->membre]).'"', $html);
        $this->assertStringContainsString('name="retour" value="'.e($this->page($vue)).'"', $html);

        // Ni sur sa propre carte, ni sur le SuperAdmin.
        $this->assertStringNotContainsString($this->bouton($this->orgAdmin), $html);
        $this->assertStringNotContainsString($this->bouton($this->superadmin), $html);
    }

    #[DataProvider('vues')]
    public function test_le_superadmin_a_le_bouton_avec_les_memes_regles(array $vue): void
    {
        $html = $this->annuaire($this->superadmin, $vue);

        $this->assertStringContainsString($this->bouton($this->membre), $html);
        $this->assertStringNotContainsString($this->bouton($this->superadmin), $html);
        $this->assertStringNotContainsString($this->bouton($this->orgAdmin), $html);
    }

    #[DataProvider('vues')]
    public function test_un_membre_ordinaire_n_a_aucun_bouton(array $vue): void
    {
        $html = $this->annuaire($this->membre, $vue);

        $this->assertStringNotContainsString('data-member-login-as=', $html);
        $this->assertStringNotContainsString('/login-as"', $html);
    }

    public function test_le_retour_au_compte_admin_ramene_a_l_annuaire(): void
    {
        foreach ([$this->orgAdmin, $this->superadmin] as $admin) {
            $annuaire = $this->page(['q' => 'mona']);

            $this->actingAs($admin)
                ->post(route('organization.admin.users.login-as', [$this->organization, $this->membre]), ['retour' => $annuaire])
                ->assertRedirect('/');
            $this->assertAuthenticatedAs($this->membre);

            $this->get(route('admin.back-to-admin'))->assertRedirect($annuaire);
            $this->assertAuthenticatedAs($admin);
        }
    }

    public static function retoursHorsDuSite(): array
    {
        return [
            'adresse complete' => ['https://exemple.test/membres'],
            'hote sans schema' => ['//exemple.test/membres'],
            'barre oblique inverse' => ['/\\exemple.test/membres'],
        ];
    }

    #[DataProvider('retoursHorsDuSite')]
    public function test_un_retour_hors_du_site_est_ignore(string $retour): void
    {
        $this->actingAs($this->orgAdmin)
            ->post(route('organization.admin.users.login-as', [$this->organization, $this->membre]), ['retour' => $retour])
            ->assertRedirect('/');

        $this->get(route('admin.back-to-admin'))
            ->assertRedirect(route('organization.admin.users', $this->organization, false));
        $this->assertAuthenticatedAs($this->orgAdmin);
    }

    private function annuaire(User $lecteur, array $vue): string
    {
        return $this->actingAs($lecteur)
            ->get(route('organization.members.index', ['organization' => $this->organization->slug] + $vue))
            ->assertOk()
            ->getContent();
    }

    private function page(array $vue): string
    {
        return route('organization.members.index', ['organization' => $this->organization->slug] + $vue, false);
    }

    private function bouton(User $cible): string
    {
        return 'data-member-login-as="'.$cible->id.'"';
    }

    private function membre(string $prenom, string $nom, array $profil = []): User
    {
        $user = User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'first_name' => $prenom,
            'name' => $nom,
            'email_verified_at' => now(),
            'slug' => null,
        ] + $profil);

        app(UserSlugService::class)->attribuerDepuisLeNom($user);

        return $user->refresh();
    }
}
