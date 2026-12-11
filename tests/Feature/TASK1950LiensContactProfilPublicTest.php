<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\PhoneLink;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1950 correctif 2 — sur le profil public, l'e-mail et le téléphone que
 * le membre a choisi de montrer s'ouvrent d'un appui : `mailto:` pour écrire,
 * `tel:` pour appeler depuis un smartphone.
 *
 * Le numéro reste affiché tel que le membre l'a saisi ; seul le lien est au
 * format international E.164, lu avec le pays du membre, sinon le pays par
 * défaut de son Organization, sinon la France.
 */
class TASK1950LiensContactProfilPublicTest extends TestCase
{
    public static function numeros(): array
    {
        return [
            'français avec espaces' => ['06 12 34 56 78', 'FR', null, 'tel:+33612345678'],
            'français avec points' => ['06.12.34.56.78', 'FR', null, 'tel:+33612345678'],
            'écrit « 33… » sans le +' => ['33612345678', 'FR', null, 'tel:+33612345678'],
            'déjà international : son indicatif prime' => ['+39 06 1234 5678', 'FR', null, 'tel:+390612345678'],
            'italien : le 0 reste' => ['06 1234 5678', 'IT', null, 'tel:+390612345678'],
            'américain' => ['(972) 555-0100', 'US', null, 'tel:+19725550100'],
            'sans pays du membre : celui de l’Organization' => ['02 123 45 67', null, 'BE', 'tel:+3221234567'],
            'aucun pays : la France' => ['06 12 34 56 78', null, null, 'tel:+33612345678'],
            'une adresse e-mail' => ['adresse@exemple.org', 'FR', null, null],
            'trop court' => ['12', 'FR', null, null],
            'vide' => ['', 'FR', null, null],
        ];
    }

    #[DataProvider('numeros')]
    public function test_le_lien_tel_est_au_format_international(string $numero, ?string $paysDuMembre, ?string $paysDeLOrganisation, ?string $attendu): void
    {
        $this->assertSame($attendu, PhoneLink::href($numero, $paysDuMembre, $paysDeLOrganisation));
    }

    public function test_l_email_et_le_telephone_montres_sont_cliquables(): void
    {
        [$membre, $lecteur] = $this->membreEtLecteur([
            'show_email' => true,
            'show_phone' => true,
            'phone' => '06 12 34 56 78',
            'country_code' => 'FR',
        ]);

        $this->actingAs($lecteur)->get(route('profile.show', $membre))
            ->assertOk()
            ->assertSee('href="mailto:'.$membre->email.'"', false)
            ->assertSee('href="tel:+33612345678"', false)
            ->assertSee('06 12 34 56 78');
    }

    public function test_rien_n_apparait_quand_le_membre_les_masque(): void
    {
        [$membre, $lecteur] = $this->membreEtLecteur([
            'show_email' => false,
            'show_phone' => false,
            'phone' => '06 12 34 56 78',
        ]);

        $this->actingAs($lecteur)->get(route('profile.show', $membre))
            ->assertOk()
            ->assertDontSee('data-profile-contact', false)
            ->assertDontSee($membre->email)
            ->assertDontSee('06 12 34 56 78');
    }

    public function test_un_numero_illisible_reste_affiche_sans_lien(): void
    {
        [$membre, $lecteur] = $this->membreEtLecteur([
            'show_email' => false,
            'show_phone' => true,
            'phone' => 'contact@exemple.org',
        ]);

        $this->actingAs($lecteur)->get(route('profile.show', $membre))
            ->assertOk()
            ->assertSee('contact@exemple.org')
            ->assertDontSee('data-profile-contact="phone"', false)
            ->assertDontSee('href="tel:', false);
    }

    public function test_sans_pays_du_membre_le_pays_de_l_organization_sert(): void
    {
        [$membre, $lecteur] = $this->membreEtLecteur([
            'show_phone' => true,
            'phone' => '02 123 45 67',
            'country_code' => null,
        ], ['default_country_code' => 'BE']);

        $this->actingAs($lecteur)->get(route('profile.show', $membre))
            ->assertOk()
            ->assertSee('href="tel:+3221234567"', false)
            ->assertSee('02 123 45 67');
    }

    /**
     * Un membre dont on lit le profil, et un autre membre de la même
     * Organization qui le lit : le profil public n'est servi qu'aux membres.
     *
     * @return array{0: User, 1: User}
     */
    private function membreEtLecteur(array $profil, array $organisation = []): array
    {
        $org = Organization::factory()->create($organisation);
        app()->instance('current_organization', $org);

        $membre = User::factory()->create(['organization_id' => $org->id] + $profil);
        $lecteur = User::factory()->create(['organization_id' => $org->id]);

        return [$membre, $lecteur];
    }
}
