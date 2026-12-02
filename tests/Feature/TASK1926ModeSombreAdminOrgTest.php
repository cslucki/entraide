<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1926 C6 (demande Cyril, 01/12) — « consulter chaque page de l'admin
 * d'une organisation scopee en dark mode et voir si le texte est illisible »,
 * et mettre « des boutons premiums au lieu de simples liens pour faire des
 * actions ».
 */
class TASK1926ModeSombreAdminOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->org = Organization::factory()->create(['slug' => 'org-1926-c6', 'is_active' => true, 'locale' => 'fr']);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $this->admin->id]);
        app()->instance('current_organization', $this->org);
    }

    private function page(string $route): string
    {
        return $this->actingAs($this->admin)
            ->get(route($route, ['organization' => $this->org->slug]))
            ->assertOk()->getContent();
    }

    public function test_aucune_vue_de_l_admin_d_organisation_n_utilise_gray_750(): void
    {
        // `gray-750` n'existe pas dans Tailwind : en mode sombre, seul le
        // survol clair (`hover:bg-gray-50`) s'appliquait sous un texte clair.
        $fautifs = collect(File::allFiles(resource_path('views/admin/org')))
            ->merge(File::allFiles(resource_path('views/components/admin')))
            ->filter(fn ($f) => preg_match('/\bbg-gray-750\b/', $f->getContents()))
            ->map(fn ($f) => $f->getRelativePathname())
            ->values()->all();

        $this->assertSame([], $fautifs);
    }

    public function test_la_page_invitations_s_affiche_avec_le_membre_invite(): void
    {
        // Elle rendait une erreur 500 : la relation `referredUser` n'existe pas.
        $invite = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Zoe', 'name' => 'Invitee']);
        Referral::factory()->forOrganization($this->org)->create([
            'referrer_user_id' => $this->admin->id,
            'referred_user_id' => $invite->id,
        ]);

        $html = $this->page('organization.admin.invitations');

        $this->assertStringContainsString(e($invite->name), $html);
        $this->assertStringNotContainsString('gray-750', $html);
    }

    public function test_les_actions_des_boucles_sont_des_boutons_lisibles_en_mode_sombre(): void
    {
        Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $this->admin->id, 'name' => 'Boucle C6']);

        $html = $this->page('organization.admin.loops');

        $this->assertMatchesRegularExpression('/<a href="[^"]+"\s+class="[^"]*rounded-lg border[^"]*dark:text-indigo-200[^"]*"\s+data-marqueur="outils-boucle"/', $html);
        // « Archiver » n'avait aucune couleur de texte.
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*class="[^"]*rounded-lg border[^"]*dark:text-gray-200[^"]*"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*<span>\s*'.preg_quote(e(__('navigation.org_admin_archive_loop')), '/').'/s', $html);
        $this->assertStringNotContainsString('text-indigo-600 hover:underline text-xs">', $html, 'Le lien du createur garde une variante sombre.');
    }

    public function test_la_pastille_de_categorie_choisit_un_texte_lisible_sur_sa_couleur(): void
    {
        // Un texte toujours blanc etait illisible sur une couleur claire.
        $this->assertSame('#111827', (new Category(['color' => '#f5e663']))->couleurDuTexte(), 'Jaune clair : texte fonce.');
        $this->assertSame('#111827', (new Category(['color' => '#0fcc51']))->couleurDuTexte(), 'Vert vif : texte fonce.');
        $this->assertSame('#ffffff', (new Category(['color' => '#6366f1']))->couleurDuTexte(), 'Indigo : texte blanc.');
        $this->assertSame('#ffffff', (new Category(['color' => '#084913']))->couleurDuTexte(), 'Vert sombre : texte blanc.');
        $this->assertSame('#ffffff', (new Category(['color' => 'pas-une-couleur']))->couleurDuTexte());
    }

    public function test_le_compteur_de_pagination_reste_lisible_en_mode_sombre(): void
    {
        User::factory()->count(26)->create(['organization_id' => $this->org->id]);

        $html = $this->page('organization.admin.users');

        $this->assertStringContainsString('text-sm text-gray-700 leading-5 dark:text-gray-400', $html);
        $this->assertStringNotContainsString('leading-5 dark:text-gray-600', $html);
    }
}
