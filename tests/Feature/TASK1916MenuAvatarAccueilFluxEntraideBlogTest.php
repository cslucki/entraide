<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1916 C1 — menu avatar des homepages personnalisees (main, ofsh,
 * launchpals) : Flux puis Entraide juste apres Notifications, Blog juste avant
 * « Mon profil public », chacun avec l'icone du rail gauche. Le menu du rail,
 * lui, ne change pas.
 */
class TASK1916MenuAvatarAccueilFluxEntraideBlogTest extends TestCase
{
    use RefreshDatabase;

    private const GABARITS = [
        'bouclepro_hero_v2' => 't1916-main',
        'artscilab_hero' => 't1916-launchpals',
        'ofsh_hero' => 't1916-ofsh',
    ];

    private function membre(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'email_verified_at' => now(),
            'approved_at' => now(),
        ]);
    }

    private function panneau(string $html): string
    {
        $debut = strpos($html, 'class="bpam-panel"');
        $this->assertNotFalse($debut, 'Panneau du menu absent.');

        return substr($html, $debut, strpos($html, 'data-user-menu-deconnexion', $debut) - $debut);
    }

    /** Le `d` de l'icone rendue dans l'entree qui porte ce marqueur. */
    private function icone(string $panneau, string $marqueur): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($marqueur, '/').'[^>]*>\s*<svg[^>]*><path d="([^"]+)"/', $panneau, $m), "Icone absente : {$marqueur}");

        return $m[1];
    }

    public function test_les_homepages_ajoutent_flux_entraide_et_blog_a_leur_place_avec_les_icones_du_rail(): void
    {
        foreach (self::GABARITS as $gabarit => $slug) {
            $organization = Organization::factory()->create([
                'slug' => $slug, 'is_active' => true, 'is_public' => true,
                'homepage_template' => $gabarit, 'feed_post_publish_mode' => 'members',
            ]);

            $panneau = $this->panneau($this->actingAs($this->membre($organization))->get('/org/'.$slug)->assertOk()->getContent());

            $position = fn (string $repere): int|false => strpos($panneau, $repere);
            $ordre = [
                'data-user-menu-notifications',
                'data-user-menu-flux',
                'data-user-menu-entraide',
                'data-user-menu-loops',
                'data-user-menu-blog',
                route('organization.profile.show', ['organization' => $slug, 'user' => User::latest('id')->first()->profileRouteKey()]),
            ];
            foreach ($ordre as $repere) {
                $this->assertNotFalse($position($repere), "{$gabarit} : absent : {$repere}");
            }
            for ($i = 1; $i < count($ordre); $i++) {
                $this->assertLessThan($position($ordre[$i]), $position($ordre[$i - 1]), "{$gabarit} : {$ordre[$i - 1]} doit preceder {$ordre[$i]}");
            }

            $this->assertStringContainsString(route('organization.explorer', ['organization' => $slug]), $panneau);
            $this->assertStringContainsString(route('organization.blog.index', ['organization' => $slug]), $panneau);

            $this->assertSame(config('navigation_icons.feed'), $this->icone($panneau, 'data-user-menu-flux'), $gabarit);
            $this->assertSame(config('navigation_icons.exchanges'), $this->icone($panneau, 'data-user-menu-entraide'), $gabarit);
            $this->assertSame(config('navigation_icons.blog'), $this->icone($panneau, 'data-user-menu-blog'), $gabarit);
        }
    }

    public function test_le_menu_du_rail_ne_recoit_ni_entraide_ni_blog(): void
    {
        $organization = Organization::factory()->create(['slug' => 't1916-rail', 'is_active' => true, 'feed_post_publish_mode' => 'members']);

        $html = $this->actingAs($this->membre($organization))->get(route('organization.members.index', $organization))->assertOk()->getContent();

        $this->assertStringContainsString('data-user-menu-flux', $html);
        $this->assertStringNotContainsString('data-user-menu-entraide', $html);
        $this->assertStringNotContainsString('data-user-menu-blog', $html);
    }
}
