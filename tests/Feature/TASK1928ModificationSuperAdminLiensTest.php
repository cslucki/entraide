<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProfileLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\TestCase;

/**
 * TASK-1928 lot 3 (decision D8 de Cyril, 01/12) — les « Autres liens » dans
 * la fiche SuperAdmin de MODIFICATION d'un utilisateur, comme a la creation.
 */
class TASK1928ModificationSuperAdminLiensTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    private User $compte;

    private const LIENS = [
        ['type' => 'instagram', 'url' => 'https://www.instagram.com/moi/'],
        ['type' => 'website', 'url' => 'https://monsite.fr'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1928-l3', 'is_active' => true, 'is_default' => true]);
        app()->instance('current_organization', $this->org);
        $this->superAdmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true, 'email_verified_at' => now()]);
        $this->compte = User::factory()->create(['organization_id' => $this->org->id, 'profile_links' => self::LIENS]);
    }

    private function modifier(array $champs)
    {
        return $this->actingAs($this->superAdmin)
            ->from(route('admin.users.edit', $this->compte))
            ->put(route('admin.users.update', $this->compte), $champs + [
                'name' => $this->compte->name,
                'email' => $this->compte->email,
            ]);
    }

    public function test_la_fiche_affiche_les_liens_existants(): void
    {
        $html = $this->actingAs($this->superAdmin)->get(route('admin.users.edit', $this->compte))->assertOk()->getContent();

        $this->assertStringContainsString('data-profile-links', $html);
        $this->assertStringContainsString(Js::from(ProfileLinks::lignesDeFormulaire(self::LIENS))->toHtml(), $html);
        $this->assertStringContainsString('@input="deviner(lien)"', $html);
        $this->assertStringContainsString(__('profile.links_heading'), $html);
    }

    public function test_la_modification_enregistre_les_liens_assainis_dans_l_ordre(): void
    {
        $this->modifier(['profile_links' => [
            ['type' => 'tiktok', 'url' => 'https://www.tiktok.com/@moi'],
            ['type' => 'calendly', 'url' => ''],
            ['type' => 'linktree', 'url' => 'https://linktr.ee/moi'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame([
            ['type' => 'tiktok', 'url' => 'https://www.tiktok.com/@moi'],
            ['type' => 'linktree', 'url' => 'https://linktr.ee/moi'],
        ], $this->compte->fresh()->liensDeProfil());
    }

    public function test_un_envoi_sans_le_champ_ne_touche_pas_aux_liens(): void
    {
        $this->modifier(['city' => 'Nantes'])->assertSessionHasNoErrors();

        $this->assertSame('Nantes', $this->compte->fresh()->city);
        $this->assertSame(self::LIENS, $this->compte->fresh()->liensDeProfil());
    }

    public function test_une_liste_videe_dans_le_formulaire_efface_les_liens(): void
    {
        // Le composant envoie `profile_links` VIDE quand toutes les lignes
        // ont ete retirees.
        $this->modifier(['profile_links' => ''])->assertSessionHasNoErrors();

        $this->assertSame([], $this->compte->fresh()->liensDeProfil());
    }

    public function test_un_type_inconnu_ou_une_adresse_hors_http_est_refuse(): void
    {
        $this->modifier(['profile_links' => [['type' => 'myspace', 'url' => 'https://myspace.com/moi']]])
            ->assertSessionHasErrors('profile_links.0.type');
        $this->modifier(['profile_links' => [['type' => 'tiktok', 'url' => 'javascript:alert(1)']]])
            ->assertSessionHasErrors('profile_links.0.url');

        $this->assertSame(self::LIENS, $this->compte->fresh()->liensDeProfil());
    }

    public function test_le_membre_peut_aussi_retirer_tous_ses_liens(): void
    {
        $membre = User::factory()->complete()->create([
            'organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'profile_links' => self::LIENS,
        ]);

        $this->actingAs($membre)->put(route('profile.update'), [
            'first_name' => $membre->first_name,
            'name' => $membre->name,
            'email' => $membre->email,
            'phone' => '+33600000000',
            'city' => 'Lyon',
            'country_code' => 'FR',
            'slogan' => 'Je partage mes liens.',
            'bio' => str_repeat('Une presentation claire et assez longue. ', 4),
            'profile_links' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame([], $membre->fresh()->liensDeProfil());
    }
}
