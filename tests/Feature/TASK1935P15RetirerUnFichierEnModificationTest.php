<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EmailLog;
use App\Models\EntraideComment;
use App\Models\EntraideCommentFile;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 P15 (demande Cyril, 05/12) — en modifiant son commentaire, l'auteur
 * retire une photo ou un fichier joint. Rien ne part avant « Enregistrer » ;
 * « Annuler » les rend tous.
 */
class TASK1935P15RetirerUnFichierEnModificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    private EntraideComment $commentaire;

    private EntraideCommentFile $photo;

    private EntraideCommentFile $devis;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->org = Organization::factory()->create(['slug' => 'org-1935-p15', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $this->commentaire = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Une photo et un devis.', 'is_approved' => true,
        ]);
        $this->photo = $this->fichier('photo.png', 'image/png');
        $this->devis = $this->fichier('devis.pdf', 'application/pdf');
    }

    private function fichier(string $nom, string $type): EntraideCommentFile
    {
        $chemin = EntraideCommentFile::DOSSIER.'/'.Str::uuid().'-'.$nom;
        Storage::disk('public')->put($chemin, 'contenu');

        return $this->commentaire->files()->create([
            'organization_id' => $this->org->id, 'path' => $chemin, 'original_name' => $nom, 'mime_type' => $type, 'size' => 7,
        ]);
    }

    public function test_l_auteur_retire_un_fichier_et_il_part_a_l_enregistrement(): void
    {
        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)
            ->assertSeeHtml('data-entraide-comment-edit-file-remove="'.$this->photo->id.'"')
            ->assertSeeHtml('data-entraide-comment-edit-file-remove="'.$this->devis->id.'"')
            ->call('retirerFichierExistant', $this->photo->id)
            ->assertDontSeeHtml('data-entraide-comment-edit-file="'.$this->photo->id.'"')
            ->assertSee('1 fichier sera retiré à l’enregistrement');

        // Rien ne part avant « Enregistrer ».
        $this->assertSame(2, $this->commentaire->files()->count());
        Storage::disk('public')->assertExists($this->photo->path);

        $composant->call('saveEdit')->assertHasNoErrors()->assertSet('fichiersARetirer', []);

        $this->assertSame(['devis.pdf'], $this->commentaire->files()->pluck('original_name')->all());
        Storage::disk('public')->assertMissing($this->photo->path);
        Storage::disk('public')->assertExists($this->devis->path);
        $this->assertNotNull($this->commentaire->fresh()->edited_at);
    }

    public function test_annuler_rend_les_fichiers(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)
            ->call('retirerFichierExistant', $this->photo->id)
            ->call('retirerFichierExistant', $this->devis->id)
            ->call('cancelEdit')
            ->assertSet('fichiersARetirer', [])
            ->assertSeeHtml('data-entraide-comment-file="'.$this->photo->id.'"');

        $this->assertSame(2, $this->commentaire->files()->count());
        Storage::disk('public')->assertExists($this->photo->path);
    }

    public function test_hors_modification_les_fichiers_n_ont_pas_de_croix(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSeeHtml('data-entraide-comment-file="'.$this->photo->id.'"')
            ->assertDontSeeHtml('data-entraide-comment-edit-file-remove=');
    }

    public function test_seul_un_fichier_de_ce_commentaire_peut_etre_retire(): void
    {
        $autre = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Un autre commentaire.', 'is_approved' => true,
        ]);
        $fichierDAutre = $autre->files()->create([
            'organization_id' => $this->org->id, 'path' => 'entraide-comment-files/x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'size' => 1,
        ]);

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)
            ->call('retirerFichierExistant', $fichierDAutre->id)
            ->assertStatus(404);

        // Sans modification en cours : refusé.
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('retirerFichierExistant', $this->photo->id)
            ->assertStatus(422);
    }

    public function test_quelqu_un_d_autre_ne_retire_rien(): void
    {
        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('modifierId', (string) $this->commentaire->id)
            ->call('retirerFichierExistant', $this->photo->id)
            ->assertStatus(404);

        $this->assertSame(2, $this->commentaire->files()->count());
    }

    public function test_une_fois_l_email_parti_plus_rien_ne_se_retire(): void
    {
        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id);

        $notification = MemberNotification::query()->forceCreate([
            'id' => (string) Str::uuid(), 'organization_id' => $this->org->id, 'recipient_id' => $this->auteur->id,
            'notification_key' => NotificationCatalogue::ENTRAIDE_COMMENT_CREATED, 'event_id' => (string) Str::uuid(),
            'object_type' => NotificationCatalogue::OBJECT_ENTRAIDE_COMMENT, 'object_id' => $this->commentaire->id,
        ]);
        $journal = new EmailLog(['to_email' => $this->auteur->email, 'subject' => 'x', 'status' => 'sent', 'organization_id' => $this->org->id]);
        $journal->notification_id = (string) $notification->id;
        $journal->save();

        $composant->call('retirerFichierExistant', $this->photo->id)->assertStatus(403);
        $this->assertSame(2, $this->commentaire->files()->count());
    }
}
