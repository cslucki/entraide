<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\UserSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1950 correctif 3 — dans l'annuaire, l'e-mail et le téléphone qu'un
 * membre a choisi de montrer deviennent deux boutons-icônes `mailto:` et
 * `tel:`, sur la carte de la grille comme dans la vue « Nouveaux arrivés ».
 * Rien de coché : aucune icône, pas même grisée.
 *
 * La règle vit dans `<x-member-contact>`, partagé avec le profil public : le
 * lien `tel:` suit la même lecture (pays du membre, sinon de l'Organization,
 * sinon la France).
 */
class TASK1950ContactAnnuaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1950c3',
            'is_active' => true,
            'is_public' => true,
        ]);

        app()->instance('current_organization', $this->organization);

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
    public function test_les_coordonnees_montrees_deviennent_des_icones_cliquables(array $vue): void
    {
        $montre = $this->membre('Gemma', 'Montre', [
            'show_email' => true,
            'show_phone' => true,
            'phone' => '06 12 34 56 78',
            'country_code' => 'FR',
        ]);

        $html = $this->annuaire($vue)->getContent();

        $this->assertStringContainsString('href="mailto:'.$montre->email.'"', $html);
        $this->assertStringContainsString('href="tel:+33612345678"', $html);
        $this->assertStringContainsString('aria-label="'.e(__('directory.contact_phone', ['phone' => '06 12 34 56 78'])).'"', $html);

        // Des icônes, et non plus des lignes de texte : l'adresse et le numéro
        // ne sont portés que par l'infobulle et le lien.
        $texte = strip_tags($html);
        $this->assertStringNotContainsString($montre->email, $texte);
        $this->assertStringNotContainsString('06 12 34 56 78', $texte);
    }

    #[DataProvider('vues')]
    public function test_rien_de_coche_aucune_icone(array $vue): void
    {
        $this->membre('Gemma', 'Discrete', [
            'show_email' => false,
            'show_phone' => false,
            'phone' => '06 12 34 56 78',
        ]);

        $this->annuaire($vue)
            ->assertDontSee('data-member-contact', false)
            ->assertDontSee('href="mailto:', false)
            ->assertDontSee('href="tel:', false);
    }

    public function test_un_numero_illisible_ne_donne_aucune_icone_telephone(): void
    {
        $this->membre('Gemma', 'Illisible', [
            'show_email' => true,
            'show_phone' => true,
            'phone' => 'voir mon site',
        ]);

        $this->annuaire([])
            ->assertSee('data-member-contact="email"', false)
            ->assertDontSee('data-member-contact="phone"', false)
            ->assertDontSee('href="tel:', false);
    }

    public function test_sur_la_carte_les_icones_ouvrent_la_rangee_site_web_et_linkedin(): void
    {
        $montre = $this->membre('Gemma', 'Liens', [
            'show_email' => true,
            'show_phone' => true,
            'phone' => '06 12 34 56 78',
            'website' => 'https://exemple.org',
            'linkedin_url' => 'https://www.linkedin.com/in/exemple',
        ]);

        $this->annuaire([])->assertSeeInOrder([
            'data-member-contact="email"',
            'data-member-contact="phone"',
            'data-member-website="'.$montre->id.'"',
            'data-member-linkedin="'.$montre->id.'"',
        ], false);
    }

    public function test_sans_coordonnees_montrees_le_site_web_reste_affiche(): void
    {
        $discret = $this->membre('Gemma', 'Site', [
            'show_email' => false,
            'show_phone' => false,
            'website' => 'https://exemple.org',
        ]);

        $this->annuaire([])
            ->assertSee('data-member-website="'.$discret->id.'"', false)
            ->assertDontSee('data-member-contact', false);
    }

    private function annuaire(array $vue): TestResponse
    {
        $lecteur = $this->membre('Lea', 'Lectrice');

        return $this->actingAs($lecteur)
            ->get(route('organization.members.index', ['organization' => $this->organization->slug] + $vue))
            ->assertOk();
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
