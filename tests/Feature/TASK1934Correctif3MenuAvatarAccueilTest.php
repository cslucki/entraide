<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1934 correctif 3 (demande Cyril, 04/12) — le menu avatar des homepages
 * personnalisees (main, launchpals, ofsh) : le basculeur clair / sombre en
 * haut, Flux pour tout membre, et Annuaire, Agenda, Dossiers, Messagerie
 * sous « Boucles », avec les icones du rail. Le menu du rail ne change pas.
 */
class TASK1934Correctif3MenuAvatarAccueilTest extends TestCase
{
    use RefreshDatabase;

    private const GABARITS = [
        'bouclepro_hero_v2' => 't1934-main',
        'artscilab_hero' => 't1934-launchpals',
        'ofsh_hero' => 't1934-ofsh',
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

    private function icone(string $panneau, string $marqueur): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($marqueur, '/').'[^>]*>\s*<svg[^>]*><path d="([^"]+)"/', $panneau, $m), "Icone absente : {$marqueur}");

        return $m[1];
    }

    public function test_les_homepages_ont_le_basculeur_et_les_quatre_entrees_sous_boucles_avec_les_icones_du_rail(): void
    {
        foreach (self::GABARITS as $gabarit => $slug) {
            $organization = Organization::factory()->create([
                'slug' => $slug, 'is_active' => true, 'is_public' => true,
                'homepage_template' => $gabarit, 'feed_post_publish_mode' => 'admin',
            ]);

            $panneau = $this->panneau($this->actingAs($this->membre($organization))->get('/org/'.$slug)->assertOk()->getContent());

            $this->assertStringContainsString('data-bpam-mode', $panneau, "{$gabarit} : basculeur clair / sombre absent.");

            // Flux, meme quand le membre ne peut pas publier (mode « admin »).
            $ordre = ['data-user-menu-notifications', 'data-user-menu-flux', 'data-user-menu-entraide', 'data-user-menu-loops',
                'data-user-menu-directory', 'data-user-menu-agenda', 'data-user-menu-dossiers', 'data-user-menu-messages', 'data-user-menu-blog'];
            foreach ($ordre as $repere) {
                $this->assertNotFalse(strpos($panneau, $repere), "{$gabarit} : absent : {$repere}");
            }
            for ($i = 1; $i < count($ordre); $i++) {
                $this->assertLessThan(strpos($panneau, $ordre[$i]), strpos($panneau, $ordre[$i - 1]), "{$gabarit} : {$ordre[$i - 1]} doit preceder {$ordre[$i]}");
            }

            $this->assertStringContainsString(route('organization.members.index', ['organization' => $slug]), $panneau);
            $this->assertStringContainsString(route('organization.events.agenda', ['organization' => $slug]), $panneau);
            $this->assertStringContainsString(route('organization.dossiers.index', ['organization' => $slug]), $panneau);
            $this->assertStringContainsString(route('organization.messages.index', ['organization' => $slug]), $panneau);

            $this->assertSame(config('navigation_icons.directory'), $this->icone($panneau, 'data-user-menu-directory'), $gabarit);
            $this->assertSame(config('navigation_icons.agenda'), $this->icone($panneau, 'data-user-menu-agenda'), $gabarit);
            $this->assertSame(config('navigation_icons.my_dossiers'), $this->icone($panneau, 'data-user-menu-dossiers'), $gabarit);
            $this->assertSame(config('navigation_icons.messaging'), $this->icone($panneau, 'data-user-menu-messages'), $gabarit);
        }
    }

    public function test_sans_boucles_l_agenda_disparait_comme_au_rail(): void
    {
        $organization = Organization::factory()->create([
            'slug' => 't1934-sans-boucles', 'is_active' => true, 'is_public' => true,
            'homepage_template' => 'bouclepro_hero_v2', 'loops_enabled' => false,
        ]);

        $panneau = $this->panneau($this->actingAs($this->membre($organization))->get('/org/t1934-sans-boucles')->assertOk()->getContent());

        $this->assertStringNotContainsString('data-user-menu-agenda', $panneau);
        $this->assertStringNotContainsString('data-user-menu-loops', $panneau);
        $this->assertStringContainsString('data-user-menu-directory', $panneau);
        $this->assertStringContainsString('data-user-menu-messages', $panneau);
    }

    /** « Mes usages IA » : sous « Profil et paramètres », seulement quand l'IA est activée pour l'Organization. */
    public function test_mes_usages_ia_n_apparait_que_si_l_ia_est_activee_pour_l_organization(): void
    {
        $organization = Organization::factory()->create([
            'slug' => 't1934-ia', 'is_active' => true, 'is_public' => true, 'homepage_template' => 'bouclepro_hero_v2',
        ]);
        $membre = $this->membre($organization);

        $sans = $this->panneau($this->actingAs($membre)->get('/org/t1934-ia')->assertOk()->getContent());
        $this->assertStringNotContainsString('data-nav-ai-usage', $sans, 'IA non activee : pas de « Mes usages IA ».');

        OrganizationAiSetting::create([
            'organization_id' => $organization->id,
            'provider' => 'openrouter',
            'model' => 'openai/gpt-4o-mini',
            'api_key' => 'sk-test-not-a-real-key',
            'is_enabled' => true,
        ]);

        $avec = $this->panneau($this->actingAs($membre)->get('/org/t1934-ia')->assertOk()->getContent());
        $this->assertStringContainsString('data-nav-ai-usage', $avec);
        $this->assertLessThan(strpos($avec, 'data-nav-ai-usage'), strpos($avec, 'data-user-menu-profile'), '« Mes usages IA » vient sous « Profil et paramètres ».');
    }

    public function test_le_menu_du_rail_ne_recoit_aucune_de_ces_entrees(): void
    {
        $organization = Organization::factory()->create(['slug' => 't1934-rail', 'is_active' => true, 'feed_post_publish_mode' => 'members']);

        $html = $this->actingAs($this->membre($organization))->get(route('organization.members.index', $organization))->assertOk()->getContent();

        foreach (['data-bpam-mode', 'data-user-menu-directory', 'data-user-menu-agenda', 'data-user-menu-dossiers', 'data-user-menu-messages'] as $marqueur) {
            $this->assertStringNotContainsString($marqueur, $html, "Le rail ne porte pas {$marqueur}.");
        }
    }
}
