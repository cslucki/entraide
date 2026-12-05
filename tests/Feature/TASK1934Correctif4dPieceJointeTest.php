<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\EntraideCommentFile;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1934 correctif 4.d (demande Cyril, 04/12) — joindre un fichier a un
 * commentaire ou a une reponse : memes types et meme plafond que les pieces
 * jointes d'une demande, range sous l'Organization de l'annonce.
 *
 * TASK-1935 P14 — la piece unique (`piece`) est devenue une liste (`pieces`) :
 * ces tests suivent, le detail des fichiers multiples est dans
 * `TASK1935P14PlusieursFichiersParCommentaireTest`.
 */
class TASK1934Correctif4dPieceJointeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->org = Organization::factory()->create(['slug' => 'org-1934-c4d', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
    }

    public function test_un_commentaire_avec_un_pdf_est_publie_et_le_fichier_range_sous_l_organization(): void
    {
        $pdf = UploadedFile::fake()->create('devis.pdf', 200, 'application/pdf');

        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Voici mon devis.')
            ->set('pieces', [$pdf])
            ->call('addComment')
            ->assertHasNoErrors()
            ->assertSet('pieces', [])
            ->assertSeeHtml('data-entraide-comment-file=')
            ->assertSee('devis.pdf');

        $fichier = EntraideCommentFile::query()->firstOrFail();
        $this->assertSame($this->org->id, $fichier->organization_id);
        $this->assertSame('devis.pdf', $fichier->original_name);
        $this->assertSame('application/pdf', $fichier->mime_type);
        $this->assertStringStartsWith(EntraideCommentFile::DOSSIER.'/', $fichier->path);
        Storage::disk('public')->assertExists($fichier->path);
        $this->assertSame(EntraideComment::query()->value('id'), $fichier->entraide_comment_id);
    }

    public function test_une_image_est_rendue_en_vignette(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Une photo.')
            ->set('pieces', [UploadedFile::fake()->image('photo.png', 300, 200)])
            ->call('addComment')
            ->assertSeeHtml('alt="photo.png"');
    }

    public function test_la_reponse_peut_porter_un_fichier(): void
    {
        $racine = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Je peux aider.', 'is_approved' => true,
        ]);

        Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $racine->id)
            ->set('reponse', 'Voici le cahier des charges.')
            ->set('piecesReponse', [UploadedFile::fake()->create('cdc.docx', 80, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')])
            ->call('addReply')
            ->assertHasNoErrors();

        $reponse = EntraideComment::query()->where('parent_id', $racine->id)->firstOrFail();
        $this->assertSame(1, $reponse->files()->count());
    }

    public function test_un_type_interdit_et_un_fichier_trop_gros_sont_refuses(): void
    {
        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])->set('content', 'Texte.');

        // TASK-1935 P14 — le refus tombe a la SELECTION : le fichier n'entre pas dans la liste.
        $composant->set('pieces', [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertHasErrors('pieces')->assertSet('pieces', [])->assertSee('virus.exe');

        $composant->set('pieces', [UploadedFile::fake()->create('enorme.pdf', EntraideCommentFile::TAILLE_MAX_KO + 1, 'application/pdf')])
            ->assertHasErrors('pieces')->assertSet('pieces', [])->assertSee('enorme.pdf');

        $this->assertSame(0, EntraideComment::query()->count());
        $this->assertSame(0, EntraideCommentFile::query()->count());
    }

    public function test_retirer_le_fichier_choisi_avant_l_envoi(): void
    {
        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('pieces', [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]);

        $composant->call('retirerPiece', 'pieces', $composant->get('pieces')[0]->getFilename())
            ->assertSet('pieces', []);
    }

    public function test_la_purge_d_une_annonce_supprimee_retire_aussi_les_fichiers_du_disque(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Avec fichier.')
            ->set('pieces', [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->call('addComment');

        $chemin = EntraideCommentFile::query()->value('path');
        Storage::disk('public')->assertExists($chemin);

        EntraideComment::purgerPourAnnonceSupprimee($this->demande);

        Storage::disk('public')->assertMissing($chemin);
        $this->assertSame(0, EntraideCommentFile::query()->count());
        $this->assertSame(0, EntraideComment::withTrashed()->count());
    }
}
