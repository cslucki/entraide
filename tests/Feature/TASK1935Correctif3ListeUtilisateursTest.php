<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Database\SqlAccentFold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * TASK-1935 correctif 3 (demande Cyril, 05/12) — `/admin/users` :
 *  1. tri qui ignore accents et casse (« Aïché » avant « Axel »),
 *  2. compteurs du haut cliquables,
 *  3. plusieurs Organizations combinables,
 *  4. export Excel de la vue en cours.
 */
class TASK1935Correctif3ListeUtilisateursTest extends TestCase
{
    use RefreshDatabase;

    private Organization $ofsh;

    private Organization $boucle;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ofsh = Organization::factory()->create(['slug' => 'ofsh-1935', 'name' => 'OFSH', 'is_active' => true, 'is_default' => false]);
        $this->boucle = Organization::factory()->create(['slug' => 'main-1935', 'name' => 'BouclePro', 'is_active' => true, 'is_default' => true]);
        $this->superAdmin = User::factory()->create(['organization_id' => $this->boucle->id, 'is_admin' => true, 'email_verified_at' => now(), 'first_name' => 'Zz', 'name' => 'Super']);
    }

    private function membre(Organization $org, string $prenom, string $nom = 'Dupont', array $extra = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $org->id, 'first_name' => $prenom, 'name' => $nom,
            'is_available' => true, 'banned_at' => null, 'email_verified_at' => now(),
        ], $extra));
    }

    /** @return list<string> prénoms dans l'ordre de la page */
    private function prenomsDeLaPage(string $url): array
    {
        $reponse = $this->actingAs($this->superAdmin)->get($url)->assertOk();

        return $reponse->viewData('users')->getCollection()->pluck('first_name')->all();
    }

    // ---- 1. tri sans accents --------------------------------------------------------------

    public function test_le_tri_par_prenom_ignore_les_accents_et_la_casse(): void
    {
        foreach (['Axel', 'Aïché', 'Aaron', 'Élodie', 'émile', 'Eric', 'Zoé', 'Œdipe', 'Odile'] as $p) {
            $this->membre($this->ofsh, $p);
        }

        $attendu = ['Aaron', 'Aïché', 'Axel', 'Élodie', 'émile', 'Eric', 'Odile', 'Œdipe', 'Zoé'];
        $asc = $this->prenomsDeLaPage(route('admin.users', ['organization_id' => $this->ofsh->id, 'sort' => 'name', 'direction' => 'asc']));
        $this->assertSame($attendu, $asc, 'ordre du dictionnaire : « Aïché » avant « Axel »');

        $desc = $this->prenomsDeLaPage(route('admin.users', ['organization_id' => $this->ofsh->id, 'sort' => 'name', 'direction' => 'desc']));
        $this->assertSame(array_reverse($attendu), $desc);
    }

    public function test_l_expression_de_pliage_range_les_accents_comme_leur_lettre_de_base(): void
    {
        foreach (['Éric', 'eric', 'Eric'] as $p) {
            $this->membre($this->ofsh, $p, 'Fold');
        }
        $plies = DB::table('users')->where('name', 'Fold')
            ->selectRaw(SqlAccentFold::expression('first_name').' as plie')->pluck('plie')->unique()->all();

        $this->assertSame(['eric'], $plies);
    }

    // ---- 2. compteurs cliquables ------------------------------------------------------------

    public function test_chaque_compteur_du_haut_est_un_lien_vers_son_filtre(): void
    {
        $html = $this->actingAs($this->superAdmin)->get(route('admin.users'))->assertOk()->getContent();

        foreach (['available', 'admin', 'banned', 'new', 'unverified'] as $statut) {
            $this->assertStringContainsString('href="'.route('admin.users', ['status' => $statut]).'"', $html, $statut);
        }
        // « Comptes » = tous, sans filtre de statut.
        $this->assertSame(6, substr_count($html, 'data-users-stat="'), 'six compteurs, tous des liens');
        $this->assertSame(1, preg_match('#<a href="'.preg_quote(route('admin.users'), '#').'"\s+title="[^"]*"\s+data-users-stat="total"#', $html));
    }

    public function test_le_filtre_nouveaux_ce_mois_montre_ceux_que_le_compteur_compte(): void
    {
        $this->membre($this->ofsh, 'Récent', 'A', ['created_at' => now()]);
        $this->membre($this->ofsh, 'Ancien', 'B', ['created_at' => now()->subMonths(3)]);

        $reponse = $this->actingAs($this->superAdmin)->get(route('admin.users', ['status' => 'new', 'organization_id' => $this->ofsh->id]))->assertOk();

        $this->assertSame(['Récent'], $reponse->viewData('users')->getCollection()->pluck('first_name')->all());
        $this->assertSame(1, $reponse->viewData('stats')['nouveaux']);
    }

    public function test_un_compteur_garde_la_selection_d_organizations_et_laisse_tomber_le_reste(): void
    {
        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.users', ['organization_id' => [$this->ofsh->id, $this->boucle->id], 'search' => 'x', 'sort' => 'name']))
            ->assertOk()->getContent();

        // La selection est relue dans l'ordre alphabétique des noms : BouclePro, puis OFSH.
        $attendu = route('admin.users', ['status' => 'banned', 'organization_id' => [$this->boucle->id, $this->ofsh->id]]);
        $this->assertStringContainsString('href="'.e($attendu).'"', $html);
        // La tuile ne reprend NI la recherche ni le tri.
        preg_match('#<a href="([^"]*)"[^>]*data-users-stat="banned"#', $html, $tuile);
        $this->assertNotEmpty($tuile);
        $this->assertStringNotContainsString('search', $tuile[1]);
        $this->assertStringNotContainsString('sort', $tuile[1]);
    }

    // ---- 3. plusieurs Organizations -----------------------------------------------------------

    public function test_on_peut_combiner_plusieurs_organizations(): void
    {
        $this->membre($this->ofsh, 'Ofsh1');
        $this->membre($this->boucle, 'Bou1');
        $autre = Organization::factory()->create(['name' => 'Autre', 'is_active' => true, 'is_default' => false]);
        $this->membre($autre, 'Autre1');

        $deux = $this->prenomsDeLaPage(route('admin.users', ['organization_id' => [$this->ofsh->id, $this->boucle->id], 'sort' => 'name', 'direction' => 'asc']));
        $this->assertContains('Ofsh1', $deux);
        $this->assertContains('Bou1', $deux);
        $this->assertNotContains('Autre1', $deux);

        // La forme simple des liens existants marche toujours.
        $un = $this->prenomsDeLaPage(route('admin.users', ['organization_id' => $this->ofsh->id]));
        $this->assertSame(['Ofsh1'], $un);
    }

    public function test_les_compteurs_sont_bornes_a_la_selection_et_la_forge_est_ignoree(): void
    {
        $this->membre($this->ofsh, 'O1');
        $this->membre($this->ofsh, 'O2');
        $this->membre($this->boucle, 'B1');
        $autre = Organization::factory()->create(['is_active' => true, 'is_default' => false]);
        $this->membre($autre, 'X1');

        $reponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.users', ['organization_id' => [$this->ofsh->id, $this->boucle->id, 'pas-un-uuid']]))->assertOk();

        // 2 (OFSH) + 1 (membre) + 1 (super admin de BouclePro) = 4 ; « Autre » exclue.
        $this->assertSame(4, $reponse->viewData('stats')['total']);
        $this->assertCount(2, $reponse->viewData('scopedOrganizations'));
        $this->assertNull($reponse->viewData('scopedOrganization'), 'plusieurs organisations : pas de fiche unique');
    }

    public function test_cliquer_une_organization_s_ajoute_a_la_selection_et_recliquer_la_retire(): void
    {
        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.users', ['organization_id' => $this->ofsh->id]))->assertOk()->getContent();

        // OFSH est selectionnee : le lien de BouclePro les COMBINE.
        $this->assertStringContainsString(
            'href="'.e(route('admin.users', ['organization_id' => [$this->ofsh->id, $this->boucle->id]])).'"',
            $html
        );
        // Recliquer OFSH la retire : retour a « toutes ».
        $this->assertStringContainsString('data-users-org-counter="'.$this->ofsh->id.'"', $html);
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.users'), '#').'"\s+data-users-org-counter="'.$this->ofsh->id.'"#', $html);
    }

    // ---- 4. export Excel ----------------------------------------------------------------------

    /** @return list<list<string>> */
    private function lignesDuClasseur(string $contenu): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'x1935');
        file_put_contents($chemin, $contenu);
        $lignes = IOFactory::load($chemin)->getActiveSheet()->toArray(null, false, false, false);
        unlink($chemin);

        return $lignes;
    }

    public function test_l_export_porte_la_vue_en_cours_filtre_trie_et_complet(): void
    {
        foreach (['Axel', 'Aïché', 'Aaron'] as $p) {
            $this->membre($this->ofsh, $p);
        }
        $this->membre($this->boucle, 'Hors-vue');
        // Plus de 20 comptes : l'export n'est PAS limite a la page.
        User::factory()->count(22)->create(['organization_id' => $this->ofsh->id, 'first_name' => 'Zeta', 'name' => 'Bis', 'email_verified_at' => now()]);

        $reponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.users.export', ['organization_id' => $this->ofsh->id, 'sort' => 'name', 'direction' => 'asc']))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $reponse->headers->get('content-disposition'));

        $lignes = $this->lignesDuClasseur($reponse->streamedContent());

        $this->assertSame(__('admin.users_export_columns'), $lignes[0]);
        $this->assertCount(1 + 25, $lignes, 'en-tête + 25 comptes d\'OFSH (au-delà d\'une page de 20)');
        $this->assertSame(['Aaron', 'Aïché', 'Axel'], array_column(array_slice($lignes, 1, 3), 0), 'même tri que l\'écran');
        $this->assertNotContains('Hors-vue', array_column($lignes, 0));
        $this->assertSame('OFSH', $lignes[1][3]);
    }

    public function test_l_export_respecte_le_statut_et_la_recherche(): void
    {
        $this->membre($this->ofsh, 'Visible', 'Cherche');
        $this->membre($this->ofsh, 'Autre', 'Cherche', ['banned_at' => now()]);
        $this->membre($this->ofsh, 'Absent', 'Ailleurs');

        $lignes = $this->lignesDuClasseur(
            $this->actingAs($this->superAdmin)->get(route('admin.users.export', ['search' => 'cherche', 'status' => 'available']))->streamedContent()
        );

        $this->assertSame(['Visible'], array_column(array_slice($lignes, 1), 0));
    }

    public function test_l_export_n_interprete_jamais_une_formule_et_reste_reserve_aux_admins(): void
    {
        $this->membre($this->ofsh, '=HYPERLINK("http://x")', '+cmd');

        $contenu = $this->actingAs($this->superAdmin)->get(route('admin.users.export', ['organization_id' => $this->ofsh->id]))->streamedContent();
        $chemin = tempnam(sys_get_temp_dir(), 'x1935');
        file_put_contents($chemin, $contenu);
        $cellule = IOFactory::load($chemin)->getActiveSheet()->getCell('A2');
        unlink($chemin);

        $this->assertSame('s', $cellule->getDataType(), 'texte explicite, jamais une formule');
        $this->assertSame('=HYPERLINK("http://x")', $cellule->getValue());

        $this->actingAs($this->membre($this->ofsh, 'Simple'))->get(route('admin.users.export'))->assertStatus(403);
        auth()->logout();
        $this->get(route('admin.users.export'))->assertRedirect();
    }

    public function test_le_bouton_d_export_porte_la_vue_en_cours(): void
    {
        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.users', ['organization_id' => $this->ofsh->id, 'sort' => 'name', 'direction' => 'asc', 'page' => 2]))
            ->assertOk()->getContent();

        $this->assertStringContainsString(
            'href="'.e(route('admin.users.export', ['organization_id' => $this->ofsh->id, 'sort' => 'name', 'direction' => 'asc'])).'"',
            $html
        );
        $this->assertStringContainsString('data-users-export', $html);
    }
}
