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
 * TASK-1934 correctif 4.e (demande Cyril, 04/12) — « Clôturer cette demande »
 * (« car les commentaires ont résolu ma demande ») : pour l'auteur de la
 * demande, des qu'une autre personne a commente.
 */
class TASK1934Correctif4eCloturerLaDemandeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1934-c4e', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
    }

    private function commenter(User $qui, ?ServiceRequest $annonce = null): EntraideComment
    {
        $annonce ??= $this->demande;

        return EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $annonce->getMorphClass(), 'commentable_id' => $annonce->getKey(),
            'user_id' => $qui->id, 'content' => 'Un commentaire.', 'is_approved' => true,
        ]);
    }

    public function test_le_bouton_n_apparait_qu_a_l_auteur_apres_le_commentaire_d_une_autre_personne(): void
    {
        // Aucun commentaire : pas de bouton.
        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertDontSeeHtml('data-entraide-close-request');

        // Son propre commentaire ne suffit pas.
        $this->commenter($this->auteur);
        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertDontSeeHtml('data-entraide-close-request');

        // Celui d'une autre personne : le bouton et sa mention.
        $this->commenter($this->aidant);
        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSeeHtml('data-entraide-close-request-button')
            ->assertSee(__('entraide.commentaires.cloturer'))
            ->assertSee(__('entraide.commentaires.cloturer_motif'));

        // Et pas pour l'aidant, ni pour un tiers.
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertDontSeeHtml('data-entraide-close-request');
    }

    public function test_l_auteur_cloture_la_demande_comme_pourvue(): void
    {
        $this->commenter($this->aidant);

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])->call('cloturer');

        $this->assertSame('closed', $this->demande->fresh()->status);
    }

    public function test_un_tiers_ne_cloture_pas_et_une_demande_fermee_ne_se_recloture_pas(): void
    {
        $this->commenter($this->aidant);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])->call('cloturer')->assertStatus(403);
        $this->assertSame('open', $this->demande->fresh()->status);

        $this->demande->update(['status' => 'closed']);
        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande->fresh()])
            ->assertDontSeeHtml('data-entraide-close-request')
            ->call('cloturer')->assertStatus(403);
    }

    public function test_pas_de_bouton_sur_une_proposition_de_service(): void
    {
        $proposition = Service::factory()->forUser($this->auteur)->forCategory(Category::factory()->create())
            ->create(['organization_id' => $this->org->id, 'status' => 'active']);
        EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $proposition->getMorphClass(), 'commentable_id' => $proposition->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Question.', 'is_approved' => true,
        ]);

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $proposition])
            ->assertDontSeeHtml('data-entraide-close-request')
            ->call('cloturer')->assertStatus(404);
    }
}
