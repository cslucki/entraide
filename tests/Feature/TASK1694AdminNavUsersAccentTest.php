<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1694, bug AM — « Utilisateurs » : un repère visuel, et à sa place.
 *
 * **Demande de Cyril** : « mets une couleur différente pour Utilisateurs car
 * j'y vais souvent et ainsi j'aurais un repère visuel. Et le mettre juste après
 * "Organisations" et avant "Page d'accueil de la plateforme". »
 *
 * ## Pourquoi mesurer la POSITION dans la page
 *
 * L'ordre du tableau source ne prouve rien : c'est l'ordre **rendu** qui se
 * parcourt à l'œil. Le test compare donc les positions des trois liens dans le
 * HTML, pas dans le code.
 *
 * ## L'état actif reste commun
 *
 * Une entrée marquée garde sa couleur propre tant qu'elle n'est **pas** active.
 * Active, elle reprend le fond commun : l'indication « vous êtes ici » doit
 * rester la même partout, sinon deux entrées actives ne se ressembleraient
 * plus.
 */
class TASK1694AdminNavUsersAccentTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $organization = Organization::factory()->create(['slug' => 'org-1694am', 'is_active' => true]);

        $this->superAdmin = User::factory()->create([
            'organization_id' => $organization->id,
            'is_admin' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function html(string $route = 'admin.organizations'): string
    {
        return $this->actingAs($this->superAdmin)
            ->get(route($route))
            ->assertOk()
            ->getContent();
    }

    /** LE repère : l'entrée porte sa marque. */
    public function test_the_users_entry_carries_its_own_accent(): void
    {
        $html = $this->html();

        $this->assertStringContainsString('data-admin-nav-accent="admin.users"', $html);
        $this->assertStringContainsString('text-amber-300', $html);
    }

    /**
     * Et elle est la SEULE — sinon ce n'est plus un repère.
     *
     * Une couleur que plusieurs entrées partagent ne distingue rien : c'est la
     * moitié qui donne son sens à la demande.
     */
    public function test_it_is_the_only_accented_entry(): void
    {
        $this->assertSame(1, substr_count($this->html(), 'data-admin-nav-accent='));
    }

    /**
     * TASK-1913 C3 (demande Cyril, 28/11) — « Utilisateurs » a QUITTE la
     * section « Organisations » (position de TASK-1694 bug AM) : il est en
     * haut du rail, juste sous le lien vers le tableau de bord de
     * l'Organization, avant la premiere section (Design).
     */
    public function test_it_sits_at_the_top_under_the_organization_dashboard(): void
    {
        $html = $this->html();

        $utilisateurs = strpos($html, 'data-admin-nav-accent="admin.users"');
        $this->assertNotFalse($utilisateurs);

        $tableauOrg = strrpos(substr($html, 0, $utilisateurs), 'data-admin-nav-org-dashboard=');
        $this->assertNotFalse($tableauOrg, 'Le tableau de bord de l\'org doit preceder « Utilisateurs ».');
        $this->assertSame(1, substr_count(substr($html, $tableauOrg, $utilisateurs - $tableauOrg), '<a '), 'Aucune entree entre les deux (seul le lien « Utilisateurs » lui-meme).');

        $design = strpos($html, '<!-- Design group -->', $utilisateurs);
        $organisations = strpos($html, '<!-- Organisations group -->');
        $this->assertNotFalse($design, '« Utilisateurs » doit preceder la premiere section.');
        $this->assertLessThan($organisations, $utilisateurs, '« Utilisateurs » n\'est plus dans la section Organisations.');
        $this->assertSame(1, substr_count($html, 'href="'.route('admin.users').'"'), 'Une seule entree « Utilisateurs ».');
    }

    /**
     * Sur l'écran lui-même, l'entrée prend le fond ACTIF, pas sa couleur.
     *
     * Sans cette moitié, on aurait un repère permanent mais plus aucune
     * indication de l'endroit où l'on est — on aurait gagné un repère en
     * perdant l'autre.
     */
    public function test_on_its_own_screen_it_takes_the_common_active_background(): void
    {
        $html = $this->html('admin.users');

        $position = strpos($html, 'data-admin-nav-accent="admin.users"');
        $this->assertNotFalse($position);

        // La classe active est posée sur le MEME élément : on lit l'attribut
        // `class` de ce lien, pas la page entière — « bg-indigo-600 » existe
        // ailleurs.
        $debut = strrpos(substr($html, 0, $position), '<a ');
        $lien = substr($html, $debut, $position - $debut + 60);

        $this->assertStringContainsString('bg-indigo-600', $lien);
        $this->assertStringNotContainsString('text-amber-300', $lien);
    }
}
