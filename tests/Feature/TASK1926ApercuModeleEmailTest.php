<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1926 (Cyril, 01/12) — sur /admin/email-templates, le nom mene a
 * l'email en WYSIWYG, avec les onglets de l'editeur : Aperçu, Code simple,
 * HTML complet. Variables interpolees avec celles de l'administrateur.
 */
class TASK1926ApercuModeleEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_nom_mene_a_l_email_en_wysiwyg_avec_ses_trois_onglets(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'first_name' => 'Cyril']);
        $modele = EmailTemplate::factory()->create([
            'name' => 'Annonce de test',
            'subject' => 'Bonjour {{ first_name }}',
            'content_html' => '<p>Bienvenue {{ first_name }} !</p>',
        ]);

        $this->actingAs($admin)->get(route('admin.email-templates'))->assertOk()
            ->assertSee('data-email-template-name-link', false)
            ->assertSee('href="'.route('admin.email-templates.show', $modele).'"', false);

        $page = $this->actingAs($admin)->get(route('admin.email-templates.show', $modele))->assertOk();
        $page->assertSee('data-admin-email-template-show-preview', false)
            ->assertSeeInOrder(['data-email-tab="apercu"', 'data-email-tab="simple"', 'data-email-tab="full"'], false)
            ->assertSee('Bonjour Cyril')
            // Le rendu part dans l'iframe (srcdoc), interpole et echappe.
            ->assertSee('srcdoc="&lt;p&gt;Bienvenue Cyril !&lt;/p&gt;"', false)
            ->assertDontSee('{{ first_name }} !', false);
    }
}
