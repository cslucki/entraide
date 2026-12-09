<?php

namespace Tests\Feature;

use App\Livewire\BlogComments;
use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationTargetResolver;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 C4 — commentaires d'article : éditeur TipTap (Markdown), menu « @ »,
 * mentions notifiées, lien direct vers le commentaire, anciens commentaires
 * en texte brut toujours lisibles.
 */
class TASK1942BlogCommentMentionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $patrick;

    private User $sylvie;

    private User $alain;

    private User $luis;

    private BlogPost $article;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['slug' => 'org-1942-blog', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $membre = fn (string $prenom, string $nom) => User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom, 'email_verified_at' => now()]);
        $this->patrick = $membre('Patrick', 'Auteur');
        $this->sylvie = $membre('Sylvie', 'Commente');
        $this->alain = $membre('Alain', 'Mentionne');
        $this->luis = $membre('Luis', 'Lecteur');

        $this->article = BlogPost::create([
            'user_id' => $this->patrick->id, 'organization_id' => $this->org->id, 'title' => 'Pratiques commerciales',
            'slug' => 'pratiques-'.Str::random(6), 'content' => 'Contenu.', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);
    }

    private function composant(User $qui)
    {
        return Livewire::actingAs($qui)->test(BlogComments::class, ['post' => $this->article]);
    }

    /** @return list<string> */
    private function recu(User $qui): array
    {
        return MemberNotification::query()->where('recipient_id', $qui->id)->pluck('notification_key')->sort()->values()->all();
    }

    public function test_alain_repond_a_sylvie_et_mentionne_sylvie_et_luis(): void
    {
        $this->composant($this->sylvie)->set('content', 'Très juste.')->call('addComment')->assertHasNoErrors();
        $sylvie = BlogComment::query()->where('user_id', $this->sylvie->id)->sole();
        MemberNotification::query()->delete();

        $this->composant($this->alain)
            ->call('startReply', $sylvie->id)
            ->set('replyContent', 'Oui @Sylvie Commente, et **@Luis Lecteur** a un exemple.')
            ->call('addReply')
            ->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED], $this->recu($this->luis));
        $this->assertSame([], $this->recu($this->sylvie), 'Sylvie, auteure du commentaire parent, ne peut pas être mentionnée');
        $this->assertSame([NotificationCatalogue::BLOG_COMMENT_CREATED], $this->recu($this->patrick));
    }

    public function test_un_commentaire_mentionne_et_l_auteur_de_l_article_jamais(): void
    {
        $this->composant($this->alain)
            ->set('content', 'Merci @Patrick Auteur, @Sylvie Commente et @Luis Lecteur')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED], $this->recu($this->sylvie));
        $this->assertSame([NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED], $this->recu($this->luis));
        $this->assertSame([NotificationCatalogue::BLOG_COMMENT_CREATED], $this->recu($this->patrick));
    }

    public function test_le_lien_de_la_mention_mene_au_commentaire(): void
    {
        $this->composant($this->alain)->set('content', 'Vu @Luis Lecteur')->call('addComment')->assertHasNoErrors();
        $commentaire = BlogComment::query()->where('user_id', $this->alain->id)->sole();
        $notification = MemberNotification::query()->where('recipient_id', $this->luis->id)->sole();

        $this->assertStringEndsWith('#commentaire-'.$commentaire->id, (string) app(NotificationTargetResolver::class)->resolve($notification));

        $this->composant($this->luis)->assertSeeHtml('id="commentaire-'.$commentaire->id.'"');
    }

    public function test_plus_de_dix_mentions_sont_refusees(): void
    {
        $noms = collect(range(1, 11))
            ->map(fn (int $i) => User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Membre', 'name' => 'Numero'.chr(64 + $i)]))
            ->map(fn (User $u) => '@'.$u->publicDisplayName())
            ->implode(' ');

        $this->composant($this->alain)->set('content', $noms)->call('addComment')->assertHasErrors('content');
        $this->assertSame(0, BlogComment::query()->count());
    }

    public function test_editeur_menu_et_rendu_markdown_avec_ancien_texte_brut_lisible(): void
    {
        BlogComment::create([
            'blog_post_id' => $this->article->id, 'user_id' => $this->sylvie->id, 'organization_id' => $this->org->id,
            'content' => "Ancien commentaire\nsur deux lignes <script>x</script>", 'is_approved' => true,
        ]);
        BlogComment::create([
            'blog_post_id' => $this->article->id, 'user_id' => $this->luis->id, 'organization_id' => $this->org->id,
            'content' => 'Un **mot fort**', 'is_approved' => true,
        ]);

        $vue = $this->composant($this->alain);

        $vue->assertSeeHtml('data-tiptap-container')
            ->assertSeeHtml('<strong>mot fort</strong>')
            ->assertSeeHtml('Ancien commentaire<br />')
            ->assertDontSeeHtml('<script>x</script>');

        $noms = collect(app(AnnuaireDesMentions::class)->chercher(ContexteDeMention::depuisJeton($vue->viewData('menuMentions')['source']['contexte']))['personnes'])->pluck('nom')->all();
        $this->assertContains('Sylvie Commente', $noms);
        $this->assertNotContains('Patrick Auteur', $noms, 'l\'auteur de l\'article');
        $this->assertNotContains('Alain Mentionne', $noms, 'soi-même');
    }
}
