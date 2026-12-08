<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Services\BulkEmailSendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1939 points 2 et 3 (demande Cyril, 08/12) — `/admin/newsletter` : un menu
 * de choix du modele de newsletter (defaut `weekly_help_digest`).
 */
class TASK1939NewsletterModelesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'OFSH test']);
        $this->admin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        app()->forgetInstance('current_organization');
    }

    public function test_le_menu_des_modeles_choisit_weekly_help_digest_par_defaut(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter'))
            ->assertOk()
            ->assertSee('data-admin-newsletter-model', false)
            ->assertSee('<option value="'.BulkEmailSendService::NEWSLETTER_SLUG.'" selected', false);
    }

    public function test_un_modele_inconnu_retombe_sur_le_defaut(): void
    {
        $this->actingAs($this->admin)->get(route('admin.newsletter', ['modele' => 'grille-pain']))
            ->assertOk()
            ->assertSee('<option value="'.BulkEmailSendService::NEWSLETTER_SLUG.'" selected', false);
    }
}
