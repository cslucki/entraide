<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1910 C8 — l'annuaire « Nouveaux arrives » se charge par pages de 12,
 * la suite au clic sur « Voir plus » seulement.
 */
class TASK1910AnnuaireNouveauxProgressifTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $visiteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1910-c8', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        $this->visiteur = User::factory()->create(['organization_id' => $this->org->id, 'approved_at' => now()]);

        // 15 membres de plus : 16 en tout, soit une page de 12 puis 4.
        User::factory()->count(15)->create(['organization_id' => $this->org->id, 'approved_at' => now()]);
    }

    private function page(array $parametres): string
    {
        return $this->actingAs($this->visiteur)
            ->get(route('organization.members.index', $this->org).'?'.http_build_query($parametres))
            ->assertOk()->getContent();
    }

    public function test_la_premiere_page_ne_montre_que_douze_membres_et_un_voir_plus_au_clic(): void
    {
        $html = $this->page(['view' => 'latest']);

        $this->assertSame(HomeController::NOUVEAUX_PAR_PAGE, substr_count($html, 'data-member-row'));
        $this->assertStringContainsString('data-directory-more', $html);
        $this->assertStringContainsString('data-auto="0"', $html, 'Pas de chargement automatique au defilement.');
        $this->assertStringContainsString('loading="lazy"', $html);
    }

    public function test_la_page_suivante_apporte_le_reste(): void
    {
        $html = $this->page(['view' => 'latest', 'page' => 2]);

        $this->assertSame(4, substr_count($html, 'data-member-row'));
        $this->assertStringNotContainsString('data-directory-more-link', $html);
    }

    public function test_la_grille_normale_garde_ses_36_et_son_anticipation(): void
    {
        $html = $this->page([]);

        $this->assertStringNotContainsString('data-directory-more-link', $html, '16 membres tiennent sur une page de 36.');
    }
}
