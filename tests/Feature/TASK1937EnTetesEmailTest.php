<?php

namespace Tests\Feature;

use App\Models\EmailHeader;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1937 etape 2 (demande Cyril, 07/12) — Email&Messages > « En-tete email » : une en-tete HTML
 * par Organization, et les trois en-tetes de depart posees par la migration.
 */
class TASK1937EnTetesEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'Rebondir', 'slug' => 'rebondir-test']);
        $this->superadmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
    }

    public function test_la_liste_et_l_edition_s_ouvrent_pour_le_superadmin(): void
    {
        $this->actingAs($this->superadmin)->get(route('admin.email-headers'))->assertOk()
            ->assertSee('data-admin-email-header-row="rebondir-test"', false);
        $this->actingAs($this->superadmin)->get(route('admin.email-headers.edit', $this->org))->assertOk()
            ->assertSee('data-admin-email-header-preview', false);
    }

    public function test_un_membre_ordinaire_n_y_a_pas_acces(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($membre)->get(route('admin.email-headers'))->assertForbidden();
        $this->actingAs($membre)->put(route('admin.email-headers.update', $this->org), ['html' => '<div>x</div>'])->assertForbidden();
        $this->assertSame(0, EmailHeader::count());
    }

    public function test_enregistrer_cree_puis_modifie_puis_vider_retire(): void
    {
        $this->actingAs($this->superadmin)->put(route('admin.email-headers.update', $this->org), ['html' => '<div>Un</div>'])
            ->assertRedirect(route('admin.email-headers'));
        $this->actingAs($this->superadmin)->put(route('admin.email-headers.update', $this->org), ['html' => '<div>Deux</div>']);

        $this->assertSame(1, EmailHeader::where('organization_id', $this->org->id)->count());
        $this->assertSame('<div>Deux</div>', EmailHeader::where('organization_id', $this->org->id)->value('html'));

        $this->actingAs($this->superadmin)->put(route('admin.email-headers.update', $this->org), ['html' => '']);
        $this->assertSame(0, EmailHeader::count());
    }

    public function test_la_migration_pose_les_trois_en_tetes_sans_ecraser_une_existante(): void
    {
        $ofsh = Organization::factory()->create(['slug' => 'ofsh']);
        $main = Organization::factory()->create(['slug' => 'main']);
        EmailHeader::create(['organization_id' => $main->id, 'html' => '<div>Déjà là</div>']);

        (require database_path('migrations/2026_12_07_110000_create_email_headers_table.php'))->up();

        $this->assertStringContainsString('Organismes de formation', EmailHeader::where('organization_id', $ofsh->id)->value('html'));
        $this->assertSame('<div>Déjà là</div>', EmailHeader::where('organization_id', $main->id)->value('html'));
        // `launchpals` n'existe pas ici : rien n'est invente.
        $this->assertSame(2, EmailHeader::count());
    }
}
