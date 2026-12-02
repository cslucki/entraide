<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Support\Email\HelpDigestBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1923 C9 (demande Cyril, 01/12) — /admin/newsletter allégé : les
 * longues aides disparaissent ; sous chaque nombre, une ligne donne la clé de
 * la section telle qu'elle est écrite dans le modèle.
 */
class TASK1923EcranNewsletterClesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create(['is_active' => true]);
        $this->admin = User::factory()->create(['organization_id' => $org->id, 'is_admin' => true]);
    }

    public function test_sous_chaque_nombre_la_cle_du_modele_et_plus_les_longues_aides(): void
    {
        $page = $this->actingAs($this->admin)->get(route('admin.newsletter'))->assertOk();

        foreach ([
            'evenements' => '{evenements;3;Agenda}',
            'nouveaux_arrivants' => '{nouveaux_arrivants;6;Ils viennent de nous rejoindre}',
            'demande_aide' => '{demande_aide;3;Ils ont besoin d’aide}',
            'proposition_aide' => '{proposition_aide;3;Ils proposent leur aide}',
            'billets_blog' => '{billets_blog;3;À lire sur le blog}',
        ] as $type => $cle) {
            $page->assertSee('data-admin-newsletter-key="'.$type.'">Clé : <code>'.$cle.'</code>', false);
        }
        $page->assertSee('data-admin-newsletter-key="subject">Clés : <code>{{ organization_name }}</code>, <code>{{ newsletter_date }}</code>', false);

        foreach ([
            'Les dernières demandes et propositions d\'aide, envoyées à chaque membre',
            'Laissé tel quel, chaque membre reçoit',
            'Les prochains des Boucles publiques',
            'Les membres arrivés dans l\'organisation du membre',
            'Chaque section a son titre et finit par son lien',
            'Les plus récents de l\'organisation du membre',
        ] as $texte) {
            $page->assertDontSee($texte, false);
        }
    }

    public function test_la_cle_suit_le_modele_modifie_et_signale_une_section_absente(): void
    {
        $modele = SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'weekly_help_digest')->where('locale', 'fr')->firstOrFail();
        $modele->forceFill(['content_html' => '<p>Bonjour</p>{demande_aide;2;Un coup de main ?}{demande_aide;3}{evenements;3}'])->save();

        $this->actingAs($this->admin)->get(route('admin.newsletter'))->assertOk()
            ->assertSee('Clé : <code>{demande_aide;2;Un coup de main ?}</code>', false)
            ->assertSee('Clé : <code>{evenements;3}</code>', false)
            ->assertSee('data-admin-newsletter-key="billets_blog">Clé absente du modèle', false);

        $this->assertSame(
            ['demande_aide' => '{demande_aide;2;Un coup de main ?}', 'evenements' => '{evenements;3}'],
            HelpDigestBlocks::cles('<p>Bonjour</p>{demande_aide;2;Un coup de main ?}{demande_aide;3}{evenements;3}'),
            'La première clé de chaque type.'
        );
    }
}
