<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1923 C7 (demande Cyril, 01/12) — l'editeur d'un modele systeme porte
 * les memes onglets « Apercu » / « Code » que /admin/newsletter.
 */
class TASK1923EditeurModeleOngletsTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_editeur_propose_apercu_et_code(): void
    {
        $this->assertSame('Aperçu', trans('admin.html_preview_tab_render', [], 'fr'));
        $this->assertSame('Preview', trans('admin.html_preview_tab_render', [], 'en'));
        $org = Organization::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['organization_id' => $org->id, 'is_admin' => true]);
        $modele = SystemEmailTemplate::query()->whereNull('organization_id')->where('locale', 'fr')->orderBy('id')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.system-email-templates.edit', $modele))
            ->assertOk()
            ->assertSee('data-template-preview-tab="render"', false)
            ->assertSee('data-template-preview-tab="code"', false)
            ->assertSee('data-template-preview-code', false)
            // TASK-1923 C10 — + « Code simple » entre les deux.
            ->assertSee('data-email-code-simple', false)
            ->assertSeeInOrder(['>'.__('admin.html_preview_tab_render').'</button>', '>'.__('admin.html_preview_tab_simple').'</button>', '>'.__('admin.html_preview_tab_full').'</button>'], false)
            // Le champ modifiable reste celui du code source.
            ->assertSee('name="content_html"', false);
    }
}
