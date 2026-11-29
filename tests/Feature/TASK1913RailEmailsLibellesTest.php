<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C14 — rail SuperAdmin, section « Email&Messages » : « Modèles
 * d'email » et « Template email système ».
 */
class TASK1913RailEmailsLibellesTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_deux_entrees_portent_leur_nouveau_libelle(): void
    {
        $this->assertSame("Modèles d'email", trans('admin.emailer_templates', [], 'fr'));
        $this->assertSame('Template email système', trans('admin.emailer_system_rail', [], 'fr'));

        $admin = User::factory()->create(['is_admin' => true]);
        $html = $this->actingAs($admin)->get(route('admin.users'))->assertOk()->getContent();

        foreach ([
            'admin.email-templates' => __('admin.emailer_templates'),
            'admin.system-email-templates' => __('admin.emailer_system_rail'),
        ] as $route => $libelle) {
            $this->assertMatchesRegularExpression(
                '#href="'.preg_quote(route($route), '#').'"[^>]*>(?:(?!</a>).)*'.preg_quote(e($libelle), '#').'#s',
                $html,
                "{$route} : libelle attendu {$libelle}"
            );
        }
    }
}
