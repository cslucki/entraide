<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EmailLog;
use App\Models\EntraideComment;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1934 correctif 4.b (demande Cyril, 04/12) — l'auteur d'un commentaire
 * peut le modifier tant que l'email de notification n'est pas parti (journal
 * `email_logs`) ; ensuite plus.
 */
class TASK1934Correctif4bModifierSonCommentaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    private EntraideComment $commentaire;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1934-c4b', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $this->commentaire = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Texte initial.', 'is_approved' => true,
        ]);
    }

    /** Un email de notification journalise pour ce commentaire. */
    private function emailParti(string $statut): void
    {
        $notification = MemberNotification::query()->forceCreate([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'recipient_id' => $this->auteur->id,
            'notification_key' => NotificationCatalogue::ENTRAIDE_COMMENT_CREATED,
            'event_id' => (string) Str::uuid(),
            'object_type' => NotificationCatalogue::OBJECT_ENTRAIDE_COMMENT, 'object_id' => $this->commentaire->id,
        ]);

        $journal = new EmailLog(['to_email' => $this->auteur->email, 'subject' => 'x', 'status' => $statut, 'organization_id' => $this->org->id]);
        $journal->notification_id = (string) $notification->id;
        $journal->save();
    }

    public function test_l_auteur_modifie_son_commentaire_tant_que_l_email_n_est_pas_parti(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSeeHtml('data-entraide-comment-edit-start="'.$this->commentaire->id.'"')
            ->call('startEdit', $this->commentaire->id)
            ->assertSet('modifierTexte', 'Texte initial.')
            ->set('modifierTexte', 'Texte corrigé.')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->assertSet('modifierId', null)
            ->assertSee('Texte corrigé.')
            ->assertSeeHtml('data-entraide-comment-edited');

        $this->commentaire->refresh();
        $this->assertSame('Texte corrigé.', $this->commentaire->content);
        $this->assertNotNull($this->commentaire->edited_at);
    }

    public function test_email_envoye_ou_d_issue_inconnue_verrouille_la_modification(): void
    {
        foreach ([EmailLog::STATUS_SENT, EmailLog::STATUS_AMBIGUOUS] as $statut) {
            EmailLog::query()->delete();
            $this->emailParti($statut);

            Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
                ->assertDontSeeHtml('data-entraide-comment-edit-start')
                ->call('startEdit', $this->commentaire->id)
                ->assertStatus(403);
        }

        $this->assertSame('Texte initial.', $this->commentaire->fresh()->content);
    }

    public function test_un_envoi_echoue_ne_verrouille_pas(): void
    {
        $this->emailParti(EmailLog::STATUS_FAILED);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSeeHtml('data-entraide-comment-edit-start="'.$this->commentaire->id.'"');
    }

    public function test_seul_l_auteur_modifie_ni_un_tiers_ni_le_superadmin(): void
    {
        $admin = User::factory()->complete()->create(['organization_id' => $this->org->id, 'is_admin' => true]);

        foreach ([$this->auteur, $admin] as $autre) {
            Livewire::actingAs($autre)->test(EntraideComments::class, ['annonce' => $this->demande])
                ->assertDontSeeHtml('data-entraide-comment-edit-start')
                ->call('startEdit', $this->commentaire->id)
                ->assertStatus(404);
        }
    }

    public function test_un_texte_vide_est_refuse_et_la_modification_est_refusee_sur_une_annonce_fermee(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)->set('modifierTexte', '')->call('saveEdit')->assertHasErrors('modifierTexte');

        $this->demande->update(['status' => 'closed']);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande->fresh()])
            ->call('startEdit', $this->commentaire->id)->assertStatus(403);
    }
}
