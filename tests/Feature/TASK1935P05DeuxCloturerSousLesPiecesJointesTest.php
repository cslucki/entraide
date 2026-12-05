<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 P5 (demande Cyril, 05/12) — sur la page de la demande, l'aidé a ses DEUX « Clôturer »
 * sous les pièces jointes, de couleurs différentes : « Clôturer » (la demande est pourvue) et
 * « Clôturer : les commentaires ont suffi », offert dès qu'une autre personne a commenté.
 *
 * Ce second bouton vivait dans le bloc des commentaires (TASK-1934 C4.e, dont ce fichier reprend
 * les règles : l'auteur seulement, après le commentaire d'une AUTRE personne).
 */
class TASK1935P05DeuxCloturerSousLesPiecesJointesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p5', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id, 'status' => 'open',
        ]);
    }

    private function commenter(User $qui): EntraideComment
    {
        return EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $qui->id, 'content' => 'Un commentaire.', 'is_approved' => true,
        ]);
    }

    private function urlFiche(): string
    {
        return route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $this->demande]);
    }

    private function urlCloturer(): string
    {
        return route('organization.requests.destroy', ['organization' => $this->org->slug, 'request' => $this->demande]);
    }

    private function fiche(User $qui): string
    {
        return $this->actingAs($qui)->get($this->urlFiche())->assertOk()->getContent();
    }

    public function test_l_aide_a_modifier_et_cloturer_en_boutons_sous_les_pieces_jointes(): void
    {
        $html = $this->fiche($this->auteur);

        $zone = strpos($html, 'data-request-owner-actions');
        $this->assertNotFalse($zone);
        // Sous la description (et donc sous les pièces jointes), au-dessus des commentaires.
        $this->assertGreaterThan(strpos($html, 'prose prose-sm'), $zone);
        $this->assertLessThan(strpos($html, 'data-entraide-comments'), $zone);

        // Des boutons, pas des liens nus.
        $this->assertMatchesRegularExpression('#<a href="[^"]+/edit"\s+data-request-edit[^>]*data-bento-btn="ghost"#', $html);
        $this->assertMatchesRegularExpression('#<form method="POST" action="'.preg_quote($this->urlCloturer(), '#').'"[^>]*data-request-close>#', $html);
        $this->assertStringContainsString('data-bento-btn="ok-solid"', $html);

        // Sans commentaire d'une autre personne : un seul « Clôturer ».
        $this->assertStringNotContainsString('data-request-close-comments', $html);
    }

    public function test_le_second_cloturer_n_apparait_qu_a_l_aide_apres_le_commentaire_d_une_autre_personne(): void
    {
        // Son propre commentaire ne suffit pas.
        $this->commenter($this->auteur);
        $this->assertStringNotContainsString('data-request-close-comments', $this->fiche($this->auteur));

        // Celui d'une autre personne : le second bouton, d'une AUTRE couleur que le premier.
        $this->commenter($this->aidant);
        $html = $this->fiche($this->auteur);

        $this->assertStringContainsString('data-request-close-comments', $html);
        $this->assertStringContainsString(e(__('requests.show.close_comments')), $html);
        preg_match('#data-request-close>.*?data-bento-btn="([a-z-]+)"#s', $html, $premier);
        preg_match('#data-request-close-comments>.*?data-bento-btn="([a-z-]+)"#s', $html, $second);
        $this->assertSame('ok-solid', $premier[1]);
        $this->assertSame('soft', $second[1]);

        // Ni l'aidant ni un tiers n'ont ces boutons.
        $pourLAidant = $this->fiche($this->aidant);
        $this->assertStringNotContainsString('data-request-owner-actions', $pourLAidant);
        $this->assertStringNotContainsString('data-request-close', $pourLAidant);
    }

    public function test_le_bandeau_a_quitte_le_bloc_des_commentaires(): void
    {
        $this->commenter($this->aidant);

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertDontSeeHtml('data-entraide-close-request')
            ->assertDontSeeHtml('wire:click="cloturer"');
    }

    public function test_cloturer_depuis_la_fiche_pourvoit_la_demande_et_y_ramene(): void
    {
        $this->commenter($this->aidant);
        $enAttente = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->auteur->id, 'seller_id' => $this->aidant->id,
            'request_id' => $this->demande->id, 'service_id' => null, 'status' => 'pending', 'points_proposed' => 20,
        ]);

        $this->actingAs($this->auteur)->from($this->urlFiche())->delete($this->urlCloturer())
            ->assertRedirect($this->urlFiche())
            ->assertSessionHas('success', __('requests.notification.closed'));

        $this->assertSame('closed', $this->demande->fresh()->status);
        $this->assertSame('refused', $enAttente->fresh()->status, 'la proposition en attente est déclinée, comme depuis le tableau de bord');

        // La fiche d'une demande pourvue n'offre plus ni « Modifier » ni « Clôturer » : elle se relance.
        $html = $this->fiche($this->auteur);
        $this->assertStringContainsString('data-request-relaunch', $html);
        $this->assertStringNotContainsString('data-request-close', $html);
        $this->assertStringNotContainsString('data-request-edit', $html);
    }

    public function test_un_tiers_ne_cloture_pas(): void
    {
        $this->commenter($this->aidant);

        $this->actingAs($this->aidant)->from($this->urlFiche())->delete($this->urlCloturer())->assertForbidden();

        $this->assertSame('open', $this->demande->fresh()->status);
    }
}
