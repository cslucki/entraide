<?php

namespace Tests\Feature;

use App\Livewire\BlogComments;
use App\Models\BlogComment;
use App\Models\BlogCommentFile;
use App\Models\BlogPost;
use App\Models\Organization;
use App\Models\User;
use App\Support\Comments\CommentFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 C5 — photos et fichiers joints aux commentaires d'article, avec le
 * MÊME composant que l'entraide (`JointDesFichiersAuxCommentaires`,
 * `livewire.partials.commentaire-pieces`, `x-entraide.piece-jointe`).
 */
class TASK1942BlogCommentFilesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $lecteur;

    private BlogPost $article;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->org = Organization::factory()->create(['slug' => 'org-1942-c5', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->lecteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->article = BlogPost::create([
            'user_id' => $this->auteur->id, 'organization_id' => $this->org->id, 'title' => 'Article',
            'slug' => 'article-'.Str::random(6), 'content' => 'Contenu.', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function composant()
    {
        return Livewire::actingAs($this->lecteur)->test(BlogComments::class, ['post' => $this->article]);
    }

    public function test_les_trois_boutons_sont_sous_l_editeur(): void
    {
        $this->composant()
            ->assertSeeHtml('data-entraide-comment-pieces="pieces"')
            ->assertSeeHtml('data-entraide-comment-add="photo"')
            ->assertSeeHtml('data-entraide-comment-add="camera"')
            ->assertSeeHtml('data-entraide-comment-add="fichiers"');
    }

    public function test_un_commentaire_avec_un_pdf_et_une_photo_est_publie_sous_l_organization_de_l_article(): void
    {
        $this->composant()
            ->set('content', 'Voici le devis et une photo.')
            ->set('pieces', [UploadedFile::fake()->create('devis.pdf', 200, 'application/pdf'), UploadedFile::fake()->image('photo.png', 300, 200)])
            ->call('addComment')
            ->assertHasNoErrors()
            ->assertSet('pieces', [])
            ->assertSeeHtml('data-comment-file=')
            ->assertSee('devis.pdf');

        $fichiers = BlogCommentFile::query()->orderBy('original_name')->get();
        $this->assertSame(['devis.pdf', 'photo.png'], $fichiers->pluck('original_name')->all());

        foreach ($fichiers as $fichier) {
            $this->assertSame($this->org->id, $fichier->organization_id);
            $this->assertStringStartsWith(BlogCommentFile::DOSSIER.'/', $fichier->path);
            Storage::disk('public')->assertExists($fichier->path);
            $this->assertSame(BlogComment::query()->value('id'), $fichier->blog_comment_id);
        }
    }

    public function test_une_reponse_porte_ses_fichiers(): void
    {
        $racine = BlogComment::create([
            'blog_post_id' => $this->article->id, 'user_id' => $this->auteur->id, 'organization_id' => $this->org->id,
            'content' => 'Racine.', 'is_approved' => true,
        ]);

        $this->composant()
            ->call('startReply', (string) $racine->id)
            ->assertSeeHtml('data-entraide-comment-pieces="piecesReponse"')
            ->set('replyContent', 'Avec un tableau.')
            ->set('piecesReponse', [UploadedFile::fake()->create('budget.xlsx', 50, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')])
            ->call('addReply')
            ->assertHasNoErrors()
            ->assertSet('piecesReponse', []);

        $reponse = BlogComment::query()->where('parent_id', $racine->id)->sole();
        $this->assertSame(['budget.xlsx'], $reponse->files->pluck('original_name')->all());
    }

    public function test_type_refuse_et_plafond_comme_l_entraide(): void
    {
        $composant = $this->composant()
            ->set('pieces', [UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream')])
            ->assertHasErrors('pieces')
            ->assertCount('pieces', 0);

        $six = array_map(fn (int $i) => UploadedFile::fake()->create('doc-'.$i.'.pdf', 10, 'application/pdf'), range(1, CommentFiles::FICHIERS_MAX + 1));
        $composant->set('pieces', $six)->assertCount('pieces', CommentFiles::FICHIERS_MAX)->assertHasErrors('pieces');

        $this->assertSame(0, BlogCommentFile::query()->count());
    }

    public function test_retirer_une_piece_ne_vise_que_les_listes_du_blog(): void
    {
        $pdf = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');
        $composant = $this->composant()->set('pieces', [$pdf]);
        $nom = $composant->get('pieces')[0]->getFilename();

        $composant->call('retirerPiece', 'pieces', $nom)->assertCount('pieces', 0);
        $composant->call('retirerPiece', 'postId', 'x')->assertStatus(404);
    }
}
