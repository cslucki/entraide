<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C12 — le numero de version en haut du rail SuperAdmin.
 */
class TASK1913VersionRailAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_rail_superadmin_affiche_la_version_en_tete(): void
    {
        config(['app.version' => '9.876']);
        $admin = User::factory()->create(['is_admin' => true]);

        $html = $this->actingAs($admin)->get(route('admin.users'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-marqueur="version-application">\s*'.preg_quote(__('navigation.version'), '/').' 9\.876\s*</', $html);
        // En tete du rail : avant la navigation.
        $this->assertLessThan(strpos($html, '<nav '), strpos($html, 'data-marqueur="version-application"'));
    }
}
