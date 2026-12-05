<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1934 correctif 4 (points 1, 3 et 4, demande Cyril, 04/12) — sous une
 * proposition d'entraide ou une demande d'aide : un mini-fil de reponses a un
 * niveau, des boutons-icones (repondre, supprimer), et plus de lien « Voir mon
 * commentaire » (la page defile d'elle-meme).
 */
class TASK1934Correctif4ReponsesAuxCommentairesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    private Service $proposition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1934-c4', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $this->proposition = Service::factory()->forUser($this->auteur)->forCategory(Category::factory()->create())
            ->create(['organization_id' => $this->org->id, 'status' => 'active']);
    }

    private function commentaire($annonce, User $auteur, string $texte, ?string $parentId = null): EntraideComment
    {
        return EntraideComment::create([
            'organization_id' => $annonce->organization_id, 'commentable_type' => $annonce->getMorphClass(),
            'commentable_id' => $annonce->getKey(), 'user_id' => $auteur->id, 'parent_id' => $parentId,
            'content' => $texte, 'is_approved' => true,
        ]);
    }

    public function test_l_auteur_repond_a_un_commentaire_et_la_reponse_se_range_sous_la_racine(): void
    {
        $racine = $this->commentaire($this->demande, $this->aidant, 'Je peux aider.');

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $racine->id)
            ->assertSet('repondreA', $racine->id)
            ->set('reponse', 'Merci, quand es-tu disponible ?')
            ->call('addReply')
            ->assertHasNoErrors()
            ->assertSet('repondreA', null)
            ->assertSet('reponse', '')
            ->assertDispatched('entraide-comment-added')
            ->assertSee('Merci, quand es-tu disponible ?')
            ->assertSee(__('entraide.commentaires.reponse_publiee'));

        $this->assertDatabaseHas('entraide_comments', ['parent_id' => $racine->id, 'user_id' => $this->auteur->id, 'content' => 'Merci, quand es-tu disponible ?']);
    }

    public function test_repondre_a_une_reponse_reste_sous_la_meme_racine(): void
    {
        $racine = $this->commentaire($this->proposition, $this->aidant, 'Question ?');
        $reponse = $this->commentaire($this->proposition, $this->auteur, 'Voici la réponse.', $racine->id);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->proposition])
            ->call('startReply', $reponse->id)
            ->assertSet('repondreA', $racine->id)
            ->set('reponse', 'Parfait, merci.')
            ->call('addReply');

        $this->assertDatabaseHas('entraide_comments', ['parent_id' => $racine->id, 'content' => 'Parfait, merci.']);
        $this->assertDatabaseMissing('entraide_comments', ['parent_id' => $reponse->id]);
    }

    public function test_le_total_compte_les_reponses_et_le_fil_est_rendu_sous_la_racine(): void
    {
        $racine = $this->commentaire($this->demande, $this->aidant, 'Premier.');
        $this->commentaire($this->demande, $this->auteur, 'Deuxième.', $racine->id);

        $html = Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])->html();

        $this->assertStringContainsString('2 commentaires', $html);
        $this->assertStringContainsString('data-entraide-thread="'.$racine->id.'"', $html);
        $this->assertStringContainsString('data-entraide-comment-reply', $html);
    }

    public function test_pas_de_reponse_sur_un_commentaire_d_une_autre_annonce(): void
    {
        $ailleurs = $this->commentaire($this->proposition, $this->aidant, 'Sur la proposition.');

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $ailleurs->id)
            ->assertStatus(404);
    }

    public function test_une_reponse_vide_est_refusee_et_sur_une_annonce_fermee_aussi(): void
    {
        $racine = $this->commentaire($this->demande, $this->aidant, 'Je peux aider.');

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $racine->id)->set('reponse', '')->call('addReply')->assertHasErrors('reponse');

        $this->demande->update(['status' => 'closed']);

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande->fresh()])
            ->call('startReply', $racine->id)->assertStatus(403);
    }

    public function test_supprimer_la_racine_retire_ses_reponses_et_un_tiers_ne_supprime_pas(): void
    {
        $racine = $this->commentaire($this->demande, $this->aidant, 'Racine.');
        $reponse = $this->commentaire($this->demande, $this->auteur, 'Réponse.', $racine->id);
        $tiers = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        Livewire::actingAs($tiers)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('deleteComment', $racine->id)->assertStatus(403);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('deleteComment', $racine->id);

        $this->assertSoftDeleted('entraide_comments', ['id' => $racine->id]);
        $this->assertSoftDeleted('entraide_comments', ['id' => $reponse->id]);
    }

    public function test_plus_de_lien_voir_mon_commentaire_et_des_boutons_icones(): void
    {
        $racine = $this->commentaire($this->demande, $this->auteur, 'Mon commentaire.');

        $html = Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Un autre.')->call('addComment')->html();

        $this->assertStringNotContainsString('data-entraide-comment-goto', $html);
        $this->assertStringNotContainsString(__('entraide.commentaires.voir_mon_commentaire'), $html);
        $this->assertStringContainsString('data-entraide-comment-reply-start="'.$racine->id.'"', $html);
        // Boutons-icones : un libelle accessible (aria-label), pas un texte visible.
        $this->assertMatchesRegularExpression('/data-entraide-comment-delete="[^"]+"[^>]*>\s*<svg/', $html);
    }
}
