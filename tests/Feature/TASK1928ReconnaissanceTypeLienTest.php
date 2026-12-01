<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProfileLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Tests\TestCase;

/**
 * TASK-1928 lot 2 (decisions D3-D4 de Cyril, 01/12) — reconnaitre le type
 * d'un lien depuis son adresse, d'une seule table, cote serveur et dans le
 * bloc « Autres liens » partage par les formulaires.
 */
class TASK1928ReconnaissanceTypeLienTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_table_du_cahier_est_reconnue_sous_domaines_compris(): void
    {
        $attendus = [
            'https://www.tiktok.com/@moi' => 'tiktok',
            'https://vm.tiktok.com/ZMabc/' => 'tiktok',
            'tiktok.com/@moi' => 'tiktok',
            'https://calendly.com/moi/30min' => 'calendly',
            'https://linktr.ee/moi' => 'linktree',
            'HTTPS://WWW.LinkTr.ee/Moi' => 'linktree',
            'https://www.instagram.com/moi/' => 'instagram',
            'https://x.com/moi' => 'twitter',
            'https://twitter.com/moi' => 'twitter',
            'https://www.facebook.com/moi' => 'facebook',
            'https://m.facebook.com/moi' => 'facebook',
            'https://fb.com/moi' => 'facebook',
            'https://www.youtube.com/@moi' => 'youtube',
            'youtu.be/abc' => 'youtube',
            'http://tiktok.com/@moi' => 'tiktok',
        ];

        foreach ($attendus as $url => $type) {
            $this->assertSame($type, ProfileLinks::typeDepuisUrl($url), $url);
        }
    }

    public function test_un_hote_piege_inconnu_ou_hors_http_ne_suggere_rien(): void
    {
        foreach ([
            'https://faketiktok.com.evil.fr/',
            'https://tiktok.com.evil.fr/@moi',
            'https://eviltiktok.com/@moi',
            'https://notlinktr.ee/moi',
            'https://instagram.com.example.org/moi',
            'https://www.linkedin.com/in/moi',
            'https://fr.linkedin.com/in/moi',
            'https://monsite.fr',
            'javascript://tiktok.com/%0Aalert(1)',
            'ftp://tiktok.com/fichier',
            '',
            '   ',
        ] as $url) {
            $this->assertNull(ProfileLinks::typeDepuisUrl($url), "« {$url} » ne doit rien suggerer.");
        }
    }

    public function test_chaque_type_de_la_table_existe_au_catalogue(): void
    {
        foreach (ProfileLinks::HOTES as $hote => $type) {
            $this->assertContains($type, ProfileLinks::clefs(), "{$hote} pointe vers un type inconnu.");
        }
    }

    public function test_un_type_qui_contredit_l_adresse_reconnue_est_un_choix_a_la_main(): void
    {
        $lignes = ProfileLinks::lignesDeFormulaire([
            ['type' => 'website', 'url' => 'https://www.youtube.com/@moi'],
            ['type' => 'youtube', 'url' => 'https://www.youtube.com/@moi'],
            ['type' => 'app', 'url' => 'https://www.linkedin.com/in/moi'],
            'pas une ligne',
        ]);

        $this->assertSame([true, false, false, false], array_column($lignes, 'typeChoisi'));
        $this->assertSame([0, 1, 2, 3], array_column($lignes, '_k'));
        $this->assertSame(['website', 'youtube', 'app', ''], array_column($lignes, 'type'));
        $this->assertSame([], ProfileLinks::lignesDeFormulaire(null));
    }

    public function test_le_profil_du_membre_et_la_creation_superadmin_partagent_le_bloc(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1928-l2', 'is_active' => true, 'is_default' => true]);
        app()->instance('current_organization', $org);
        $liens = [['type' => 'website', 'url' => 'https://www.youtube.com/@moi']];
        $membre = User::factory()->complete()->create(['organization_id' => $org->id, 'email_verified_at' => now(), 'profile_links' => $liens]);
        $superAdmin = User::factory()->create(['organization_id' => $org->id, 'is_admin' => true]);

        $table = Js::from(ProfileLinks::HOTES)->toHtml();

        $profil = $this->actingAs($membre)->get(route('organization.profile.edit', $org))->assertOk()->getContent();
        $this->assertStringContainsString($table, $profil, 'La table hote -> type est recue de PHP.');
        $this->assertStringContainsString(Js::from(ProfileLinks::lignesDeFormulaire($liens))->toHtml(), $profil);
        $this->assertStringContainsString('@input="deviner(lien)"', $profil);
        $this->assertStringContainsString('@change="choisir(lien)"', $profil);

        $creation = $this->actingAs($superAdmin)->get(route('admin.users.create'))->assertOk()->getContent();
        $this->assertStringContainsString('data-profile-links', $creation);
        $this->assertStringContainsString($table, $creation);
        $this->assertStringContainsString('@input="deviner(lien)"', $creation);
        $this->assertStringContainsString(__('profile.links_heading'), $creation);
    }
}
