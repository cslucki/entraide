<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1924 L1 (demande Cyril, 01/12) — la section « Email » du rail de
 * l'admin d'organisation : les modeles email et l'historique des messages y
 * sont deplaces, en FR et en EN.
 */
class TASK1924RailEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_section_email_regroupe_les_outils_d_email_de_l_organisation(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-rail-1924', 'is_active' => true]);
        $admin = User::factory()->create(['organization_id' => $org->id]);
        $org->update(['admin_id' => $admin->id]);

        $page = $this->actingAs($admin)->get(route('organization.admin.messages', ['organization' => $org->slug]))->assertOk();

        $page->assertSee('data-org-admin-email-section', false)
            ->assertSeeInOrder([
                __('navigation.org_admin_section_email'),
                route('organization.admin.crm.templates', ['organization' => $org->slug]),
                route('organization.admin.messages', ['organization' => $org->slug]),
                __('navigation.org_admin_section_administration'),
            ], false);
        // Une seule entree chacun : ils ont quitte « Relations » et « Communaute ».
        $this->assertSame(1, substr_count($page->getContent(), 'href="'.route('organization.admin.crm.templates', ['organization' => $org->slug]).'"'));
        $this->assertSame(1, substr_count($page->getContent(), 'href="'.route('organization.admin.messages', ['organization' => $org->slug]).'"'));

        $this->assertSame('Email', trans('navigation.org_admin_section_email', [], 'fr'));
        $this->assertSame('Historique de tous les messages', trans('navigation.org_admin_messages_history', [], 'fr'));
        $this->assertSame('All messages history', trans('navigation.org_admin_messages_history', [], 'en'));
    }
}
