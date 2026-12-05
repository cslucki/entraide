<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1935 correctif 2 (demande Cyril, 05/12) — le bandeau « Connecté sous … /
 * Retour au compte admin » doit s'afficher sur TOUTES les pages, quel que soit
 * leur gabarit, tant que la session est en mode admin (`admin_original_id`).
 */
class TASK1935Correctif2BandeauConnecteSousToutesLesPagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superadmin;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'slug' => 't1935-c2', 'is_active' => true, 'is_public' => true,
            'homepage_template' => 'bouclepro_hero_v2',
        ]);
        $this->superadmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->membre = User::factory()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(), 'approved_at' => now(),
            'first_name' => 'Alice', 'name' => 'Martin',
        ]);
        $this->org->update(['admin_id' => $this->membre->id]);
    }

    private function enMode(): static
    {
        return $this->actingAs($this->membre)->withSession(['admin_original_id' => $this->superadmin->id]);
    }

    private function assertBandeauUneFois(string $html, string $page): void
    {
        $this->assertSame(1, substr_count($html, 'data-impersonation-banner'), "{$page} : le bandeau doit etre present UNE fois.");
        $this->assertStringContainsString('Retour au compte admin', $html, $page);
        $this->assertStringContainsString(route('admin.back-to-admin'), $html, $page);
        $this->assertStringContainsString('Alice Martin', $html, $page);
        // Juste apres l'ouverture de <body>.
        $this->assertSame(1, preg_match('/<body\b[^>]*>\s*(?:<[^>]+>\s*)*?<div data-impersonation-banner/i', $html), "{$page} : le bandeau suit <body>.");
    }

    public function test_le_bandeau_est_sur_une_page_membre_une_homepage_autonome_l_admin_d_organisation_et_une_page_d_erreur(): void
    {
        $pages = [
            'membre (layouts/app)' => route('organization.members.index', $this->org),
            'homepage autonome' => '/org/'.$this->org->slug,
            'admin d\'organisation (layouts/org-admin)' => route('organization.admin.dashboard', ['organization' => $this->org->slug]),
            'mentions legales' => organizationScopedUrl('mentions-legales', 'organization.mentions-legales') ?: '/mentions-legales',
            'page d\'erreur 404 levee par une route' => route('organization.requests.show', ['organization' => $this->org->slug, 'request' => '00000000-0000-4000-8000-000000000000']),
        ];

        foreach ($pages as $nom => $url) {
            $reponse = $this->enMode()->get($url);
            $this->assertContains($reponse->getStatusCode(), [200, 404], "{$nom} : statut inattendu ".$reponse->getStatusCode());
            $this->assertBandeauUneFois($reponse->getContent(), $nom);
        }
    }

    public function test_le_gabarits_des_trois_homepages_portent_le_bandeau(): void
    {
        foreach (['bouclepro_hero_v2', 'artscilab_hero', 'ofsh_hero'] as $gabarit) {
            $this->org->update(['homepage_template' => $gabarit]);
            $this->assertBandeauUneFois($this->enMode()->get('/org/'.$this->org->slug)->assertOk()->getContent(), $gabarit);
        }
    }

    public function test_sans_le_mode_admin_aucun_bandeau_nulle_part(): void
    {
        foreach (['/org/'.$this->org->slug, route('organization.members.index', $this->org)] as $url) {
            $this->assertStringNotContainsString('data-impersonation-banner', $this->actingAs($this->membre)->get($url)->getContent(), $url);
        }
    }

    public function test_ni_le_json_ni_les_redirections_ni_les_requetes_ajax_ne_sont_touches(): void
    {
        $json = $this->enMode()->getJson(route('notifications.unread-count'));
        $this->assertStringNotContainsString('data-impersonation-banner', $json->getContent());
        $json->assertOk();

        // Une homepage autonome (le gabarit ne porte pas le bandeau) demandee en AJAX : pas d'injection.
        $ajax = $this->enMode()->get('/org/'.$this->org->slug, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertStringNotContainsString('data-impersonation-banner', $ajax->getContent());
    }
}
