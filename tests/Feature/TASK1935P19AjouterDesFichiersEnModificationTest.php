<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\EntraideCommentFile;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 P19 (demande Cyril, 05/12) — « Quand on modifie on ne peut plus ajouter de
 * fichiers » : en modification, les mêmes trois boutons qu'à la publication ; le plafond
 * (5) compte les fichiers gardés ; aucun email.
 */
class TASK1935P19AjouterDesFichiersEnModificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aidant;

    private ServiceRequest $demande;

    private EntraideComment $commentaire;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->org = Organization::factory()->create(['slug' => 'org-1935-p19', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $this->commentaire = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Texte.', 'is_approved' => true,
        ]);
    }

    private function fichierExistant(string $nom): EntraideCommentFile
    {
        return $this->commentaire->files()->create([
            'organization_id' => $this->org->id, 'path' => EntraideCommentFile::DOSSIER.'/'.$nom, 'original_name' => $nom, 'mime_type' => 'application/pdf', 'size' => 1,
        ]);
    }

    public function test_en_modification_les_trois_boutons_ajoutent_des_fichiers_sans_email(): void
    {
        Mail::fake();
        $this->fichierExistant('ancien.pdf');
        $notifications = MemberNotification::query()->count();

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertDontSeeHtml('wire:model="piecesModif"')
            ->call('startEdit', $this->commentaire->id)
            ->assertSeeHtml('data-entraide-comment-pieces="piecesModif"')
            ->assertSeeHtml('data-entraide-comment-add="photo"')
            ->assertSeeHtml('data-entraide-comment-add="camera"')
            ->assertSeeHtml('data-entraide-comment-add="fichiers"')
            ->set('piecesModif', [UploadedFile::fake()->image('nouvelle.png', 200, 100), UploadedFile::fake()->create('devis.pdf', 20, 'application/pdf')])
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->assertSet('piecesModif', []);

        $this->assertSame(['ancien.pdf', 'devis.pdf', 'nouvelle.png'], $this->commentaire->files()->orderBy('original_name')->pluck('original_name')->all());
        foreach ($this->commentaire->files()->where('original_name', '!=', 'ancien.pdf')->get() as $fichier) {
            $this->assertSame($this->org->id, $fichier->organization_id);
            Storage::disk('public')->assertExists($fichier->path);
        }
        $this->assertSame($notifications, MemberNotification::query()->count());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_le_plafond_compte_les_fichiers_gardes_et_un_retrait_libere_une_place(): void
    {
        $existants = array_map(fn (int $i) => $this->fichierExistant('ancien-'.$i.'.pdf'), range(1, 4));

        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)
            ->set('piecesModif', [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')])
            ->assertCount('piecesModif', 1)
            ->assertHasErrors('piecesModif');

        // 4 gardés + 1 ajouté = 5 : les boutons d'ajout du formulaire de modification s'effacent
        // (seuls restent ceux du formulaire de publication, plus haut).
        // (masqués, pas retirés : P21) — ceux du formulaire de publication, plus haut, restent visibles.
        $this->assertSame(1, substr_count($composant->html(), '<span class="hidden" data-entraide-comment-add-group>'));

        $composant->call('retirerFichierExistant', $existants[0]->id);
        $this->assertSame(0, substr_count($composant->html(), '<span class="hidden" data-entraide-comment-add-group>'));

        $composant
            ->set('piecesModif', [UploadedFile::fake()->create('c.pdf', 5, 'application/pdf')])
            ->assertCount('piecesModif', 2)
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame(EntraideCommentFile::FICHIERS_MAX, $this->commentaire->files()->count());
    }

    public function test_annuler_oublie_les_fichiers_ajoutes(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startEdit', $this->commentaire->id)
            ->set('piecesModif', [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])
            ->call('cancelEdit')
            ->assertSet('piecesModif', []);

        $this->assertSame(0, $this->commentaire->files()->count());
    }

    public function test_hors_modification_rien_ne_s_ajoute(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('piecesModif', [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])
            ->assertStatus(422);
    }
}
