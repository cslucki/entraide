<?php

namespace Tests\Feature;

use App\Livewire\BlogComments;
use App\Models\BlogComment;
use App\Models\BlogCommentFile;
use App\Models\BlogPost;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1950 C13 (correctif « 12 » de Cyril, 11/12) — l'auteur d'un commentaire
 * d'article (ou d'une réponse) le modifie comme un commentaire d'entraide :
 * texte, fichiers retirés et ajoutés, « modifié » affiché, aucun email ni
 * notification renvoyés ; une mention AJOUTÉE prévient la personne une fois.
 */
class TASK1950ModifierUnCommentaireDArticleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $patrick;

    private User $sylvie;

    private User $luis;

    private BlogPost $article;

    private BlogComment $commentaire;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['slug' => 'org-1950-c13', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $membre = fn (string $prenom, string $nom) => User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom, 'email_verified_at' => now()]);
        $this->patrick = $membre('Patrick', 'Auteur');
        $this->sylvie = $membre('Sylvie', 'Commente');
        $this->luis = $membre('Luis', 'Lecteur');

        $this->article = BlogPost::create([
            'user_id' => $this->patrick->id, 'organization_id' => $this->org->id, 'title' => 'Pratiques',
            'slug' => 'pratiques-'.Str::random(6), 'content' => 'Contenu.', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);

        // Sylvie commente avec un tableau : Patrick est prévenu une fois.
        $this->composant($this->sylvie)
            ->set('content', 'Premier jet.')
            ->set('pieces', [UploadedFile::fake()->create('budget.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')])
            ->call('addComment')
            ->assertHasNoErrors();
        $this->commentaire = BlogComment::query()->sole();
    }

    private function composant(User $qui)
    {
        return Livewire::actingAs($qui)->test(BlogComments::class, ['post' => $this->article]);
    }

    public function test_l_auteur_modifie_texte_et_fichiers_sans_renvoyer_de_notification(): void
    {
        $tableau = $this->commentaire->files()->sole();
        $avant = MemberNotification::query()->count();

        $this->composant($this->sylvie)
            ->assertSeeHtml('data-comment-edit-start="'.$this->commentaire->id.'"')
            ->call('startEdit', (string) $this->commentaire->id)
            ->assertSet('modifierTexte', 'Premier jet.')
            ->assertSeeHtml('data-comment-edit-file-remove="'.$tableau->id.'"')
            ->call('retirerFichierExistant', (string) $tableau->id)
            ->assertDontSeeHtml('data-comment-edit-file="'.$tableau->id.'"')
            ->set('piecesModif', [UploadedFile::fake()->create('devis.pdf', 20, 'application/pdf')])
            ->set('modifierTexte', 'Version corrigée.')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->assertSet('modifierId', null)
            ->assertSee('Version corrigée.')
            ->assertSeeHtml('data-comment-edited');

        $frais = $this->commentaire->fresh();
        $this->assertSame('Version corrigée.', $frais->content);
        $this->assertNotNull($frais->edited_at);
        $this->assertSame(['devis.pdf'], BlogCommentFile::query()->pluck('original_name')->all());
        Storage::disk('public')->assertMissing($tableau->path);

        // Aucune nouvelle notification (ni à Patrick, ni ailleurs) : pas de second email.
        $this->assertSame($avant, MemberNotification::query()->count());
    }

    public function test_annuler_ne_change_rien(): void
    {
        $tableau = $this->commentaire->files()->sole();

        $this->composant($this->sylvie)
            ->call('startEdit', (string) $this->commentaire->id)
            ->call('retirerFichierExistant', (string) $tableau->id)
            ->set('modifierTexte', 'Autre chose.')
            ->call('cancelEdit')
            ->assertSet('fichiersARetirer', []);

        $this->assertSame('Premier jet.', $this->commentaire->fresh()->content);
        $this->assertNull($this->commentaire->fresh()->edited_at);
        $this->assertSame(1, BlogCommentFile::query()->count());
    }

    public function test_une_mention_ajoutee_previent_une_seule_fois(): void
    {
        foreach (['Merci @Luis Lecteur', 'Merci encore @Luis Lecteur'] as $texte) {
            $this->composant($this->sylvie)
                ->call('startEdit', (string) $this->commentaire->id)
                ->set('modifierTexte', $texte)
                ->call('saveEdit')
                ->assertHasNoErrors();
        }

        $this->assertSame(
            [NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED],
            MemberNotification::query()->where('recipient_id', $this->luis->id)->pluck('notification_key')->all(),
        );
    }

    public function test_une_reponse_se_modifie_aussi(): void
    {
        $this->composant($this->luis)
            ->call('startReply', (string) $this->commentaire->id)
            ->set('replyContent', 'Je réponds.')
            ->call('addReply')
            ->assertHasNoErrors();
        $reponse = BlogComment::query()->whereNotNull('parent_id')->sole();

        $this->composant($this->luis)
            ->call('startEdit', (string) $reponse->id)
            ->assertSeeHtml('data-comment-edit-form="'.$reponse->id.'"')
            ->set('modifierTexte', 'Je réponds, corrigé.')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame('Je réponds, corrigé.', $reponse->fresh()->content);
        $this->assertNotNull($reponse->fresh()->edited_at);
    }

    public function test_personne_d_autre_ne_modifie_meme_un_admin(): void
    {
        $this->composant($this->luis)
            ->assertDontSeeHtml('data-comment-edit-start="'.$this->commentaire->id.'"')
            ->call('startEdit', (string) $this->commentaire->id)
            ->assertNotFound();

        $this->patrick->forceFill(['is_admin' => true])->save();
        $this->composant($this->patrick)
            ->call('startEdit', (string) $this->commentaire->id)
            ->assertNotFound();

        $this->assertSame('Premier jet.', $this->commentaire->fresh()->content);
    }
}
