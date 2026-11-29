<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C1 — le menu avatar (homepage et rail) du superadmin porte
 * « Superadmin » vers `/admin/dashboard`, et l'administration de
 * l'Organization ou il se trouve s'il l'administre.
 */
class TASK1913MenuAvatarSuperadminTest extends TestCase
{
    use RefreshDatabase;

    private function panneau(string $html): string
    {
        $debut = strpos($html, 'class="bpam-panel"');
        $this->assertNotFalse($debut, 'Panneau du menu absent.');

        return substr($html, $debut, strpos($html, '</div>', strpos($html, 'data-user-menu-deconnexion', $debut)) - $debut);
    }

    private function compte(Organization $organization, bool $superadmin): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'email_verified_at' => now(),
            'approved_at' => now(),
            'is_admin' => $superadmin,
        ]);
    }

    private function homepage(string $slug): Organization
    {
        return Organization::factory()->create(['slug' => $slug, 'is_active' => true, 'is_public' => true, 'homepage_template' => 'ofsh_hero']);
    }

    public function test_le_superadmin_qui_administre_l_organisation_voit_les_deux_liens(): void
    {
        $organization = $this->homepage('t1913-a');
        $superadmin = $this->compte($organization, true);
        $organization->update(['admin_id' => $superadmin->id]);

        $panneau = $this->panneau($this->actingAs($superadmin)->get('/org/t1913-a')->assertOk()->getContent());

        $this->assertStringContainsString('href="'.route('admin.dashboard').'" data-user-menu-superadmin', $panneau);
        $this->assertStringContainsString('Superadmin', $panneau);
        $this->assertStringContainsString('href="'.route('organization.admin.dashboard', ['organization' => 't1913-a']).'" data-user-menu-org-admin', $panneau);
    }

    public function test_ailleurs_le_superadmin_ne_voit_que_le_superadmin(): void
    {
        $sienne = $this->homepage('t1913-b');
        $autre = $this->homepage('t1913-c');
        $superadmin = $this->compte($sienne, true);
        $sienne->update(['admin_id' => $superadmin->id]);
        $autre->update(['admin_id' => $this->compte($autre, false)->id]);

        $panneau = $this->panneau($this->actingAs($superadmin)->get('/org/t1913-c')->assertOk()->getContent());

        $this->assertStringContainsString('data-user-menu-superadmin', $panneau);
        $this->assertStringNotContainsString('data-user-menu-org-admin', $panneau);
    }

    public function test_l_administrateur_d_organisation_garde_son_lien_sans_superadmin(): void
    {
        $organization = $this->homepage('t1913-d');
        $admin = $this->compte($organization, false);
        $organization->update(['admin_id' => $admin->id]);

        $panneau = $this->panneau($this->actingAs($admin)->get('/org/t1913-d')->assertOk()->getContent());

        $this->assertStringContainsString('data-user-menu-org-admin', $panneau);
        $this->assertStringNotContainsString('data-user-menu-superadmin', $panneau);
    }
}
