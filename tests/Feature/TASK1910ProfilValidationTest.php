<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\UserSlugService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1910 C3 — validation du formulaire de profil AVANT l'envoi.
 *
 * Les regles vivent dans `UpdateProfileInformationRequest` ; le navigateur
 * les fait juger par Precognition (sans rien enregistrer), puis l'envoi reel
 * les reapplique.
 */
class TASK1910ProfilValidationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'org-1910-c3', 'is_active' => true, 'is_public' => true]);
        $this->membre = User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
            'website' => 'https://avant.test',
            'linkedin_url' => 'https://www.linkedin.com/in/avant',
        ]);
    }

    private function donnees(array $extra = []): array
    {
        return array_merge([
            'first_name' => 'Camille',
            'name' => $this->membre->name,
            'email' => $this->membre->email,
            'phone' => '+33600000000',
            'city' => 'Lyon',
            'country_code' => 'FR',
            'slogan' => 'Je resous des problemes, pas des tickets.',
            'bio' => str_repeat('Une presentation claire et assez longue. ', 4),
            'website' => 'https://monsite.fr',
            'linkedin_url' => 'https://www.linkedin.com/in/camille',
        ], $extra);
    }

    private function enregistrer(array $extra = []): TestResponse
    {
        return $this->actingAs($this->membre)->put(route('profile.update'), $this->donnees($extra));
    }

    /** Une verification Precognition, comme l'envoie le navigateur. */
    private function verifier(array $extra = [], ?string $seulement = null): TestResponse
    {
        $entetes = ['Precognition' => 'true', 'Accept' => 'application/json'];
        if ($seulement !== null) {
            $entetes['Precognition-Validate-Only'] = $seulement;
        }

        return $this->actingAs($this->membre)->withHeaders($entetes)
            ->put(route('profile.update'), $this->donnees($extra));
    }

    public function test_la_verification_avant_envoi_n_enregistre_rien(): void
    {
        $this->verifier(['city' => 'Grenoble', 'website' => 'https://nouveau.test'])
            ->assertNoContent();

        $this->membre->refresh();
        $this->assertNotSame('Grenoble', $this->membre->city);
        $this->assertSame('https://avant.test', $this->membre->website);
    }

    public function test_la_verification_rend_les_erreurs_par_champ_en_clair(): void
    {
        $reponse = $this->verifier(['website' => 'htps://monsite.fr', 'linkedin_url' => 'https://monsite.fr/moi'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['website', 'linkedin_url']);

        $this->assertStringContainsString('https://monsite.fr', $reponse->json('errors.website.0'));
        $this->assertStringContainsString('LinkedIn', $reponse->json('errors.linkedin_url.0'));
    }

    public function test_la_verification_d_un_seul_champ_ignore_les_autres(): void
    {
        // La presentation est trop courte, mais seul le site web est demande.
        $this->verifier(['bio' => 'Court.', 'website' => 'https://monsite.fr'], 'website')
            ->assertNoContent();

        $this->verifier(['bio' => 'Court.'], 'bio')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['bio']);
    }

    /** @return array<string, array{0: string}> */
    public static function adressesRefusees(): array
    {
        return [
            'schema mal ecrit' => ['htps://monsite.fr'],
            'schema tronque' => ['https:/monsite.fr'],
            'javascript' => ['javascript:alert(1)'],
            'mailto' => ['mailto:moi@monsite.fr'],
            'ftp' => ['ftp://monsite.fr'],
            'espace dans l hote' => ['https://mon site.fr'],
            'double point' => ['https://monsite..fr'],
            'trop longue' => ['https://monsite.fr/'.str_repeat('a', 250)],
        ];
    }

    #[DataProvider('adressesRefusees')]
    public function test_un_site_web_invalide_est_refuse(string $adresse): void
    {
        $this->enregistrer(['website' => $adresse])->assertSessionHasErrors('website');
        $this->assertSame('https://avant.test', $this->membre->fresh()->website);
    }

    public function test_une_adresse_sans_schema_recoit_https(): void
    {
        $this->enregistrer([
            'website' => 'monsite.fr',
            'linkedin_url' => 'linkedin.com/in/camille',
            'profile_links' => [['type' => 'blog', 'url' => 'blog.monsite.fr']],
        ])->assertSessionHasNoErrors();

        $moi = $this->membre->fresh();
        $this->assertSame('https://monsite.fr', $moi->website);
        $this->assertSame('https://linkedin.com/in/camille', $moi->linkedin_url);
        $this->assertSame([['type' => 'blog', 'url' => 'https://blog.monsite.fr']], $moi->liensDeProfil());
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function adressesLinkedIn(): array
    {
        return [
            'www' => ['https://www.linkedin.com/in/camille', true],
            'sous-domaine pays' => ['https://fr.linkedin.com/in/camille', true],
            'sans www' => ['https://linkedin.com/company/bouclepro', true],
            'autre site' => ['https://monsite.fr/linkedin', false],
            'faux domaine' => ['https://linkedin.com.pirate.test/in/x', false],
            'suffixe trompeur' => ['https://notlinkedin.com/in/x', false],
        ];
    }

    #[DataProvider('adressesLinkedIn')]
    public function test_le_champ_linkedin_n_accepte_que_linkedin(string $adresse, bool $acceptee): void
    {
        $reponse = $this->enregistrer(['linkedin_url' => $adresse]);

        $acceptee
            ? $reponse->assertSessionHasNoErrors()
            : $reponse->assertSessionHasErrors('linkedin_url');
    }

    public function test_l_email_est_mis_en_minuscules_au_lieu_d_etre_refuse(): void
    {
        $this->enregistrer(['email' => '  Camille.Martin@Exemple.TEST '])->assertSessionHasNoErrors();

        $this->assertSame('camille.martin@exemple.test', $this->membre->fresh()->email);
    }

    public function test_la_presentation_est_bornee_a_100_et_3500_caracteres(): void
    {
        $this->enregistrer(['bio' => str_repeat('a', 99)])->assertSessionHasErrors('bio');
        $this->enregistrer(['bio' => str_repeat('a', 3501)])->assertSessionHasErrors('bio');
        $this->enregistrer(['bio' => str_repeat('a', 100)])->assertSessionHasNoErrors();
    }

    public function test_la_photo_refuse_un_format_ou_un_poids_hors_bornes(): void
    {
        Storage::fake('public');

        $this->enregistrer(['avatar' => UploadedFile::fake()->create('photo.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('avatar');
        $this->enregistrer(['avatar' => UploadedFile::fake()->image('photo.jpg')->size(2049)])
            ->assertSessionHasErrors('avatar');
        $this->enregistrer(['avatar' => UploadedFile::fake()->image('photo.webp', 400, 400)])
            ->assertSessionHasNoErrors();
    }

    public function test_l_adresse_du_profil_deja_prise_est_signalee_avant_l_envoi(): void
    {
        $autre = User::factory()->complete()->create(['organization_id' => $this->organization->id]);
        app(UserSlugService::class)->attribuer($autre, 'deja-prise');

        $this->verifier(['slug' => 'deja-prise'], 'slug')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug' => __('profile.slug_taken')]);

        $this->verifier(['slug' => 'Pas Valide!'], 'slug')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug' => __('profile.slug_invalid')]);
    }

    public function test_les_messages_nomment_les_champs_comme_l_ecran(): void
    {
        $reponse = $this->verifier(['name' => '', 'email' => 'pas-un-email'])->assertStatus(422);

        $this->assertStringContainsString('nom', $reponse->json('errors.name.0'));
        $this->assertStringContainsString('adresse e-mail', $reponse->json('errors.email.0'));
        $this->assertStringNotContainsString('email ', strtolower($reponse->json('errors.email.0')));
    }
}
