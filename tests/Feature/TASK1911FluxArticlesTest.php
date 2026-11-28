<?php

namespace Tests\Feature;

use App\Livewire\BlogComments;
use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Services\LoopService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1911 C1 — les Articles dans le Flux.
 *
 * - Un Article ouvert a toute l'Organization a UNE ligne, pour toute
 *   l'Organization, meme lie a une Boucle (arbitrage Cyril, 28/11).
 * - Un commentaire de PREMIER niveau a sa ligne, avec l'audience de l'Article ;
 *   les reponses n'en ont pas, et le titre d'un Article reserve ne sort jamais.
 */
class TASK1911FluxArticlesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $membre;

    private User $exterieur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1911-c1', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->exterieur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->boucle = (new LoopService)->createLoop($this->auteur, 'Boucle C1');
        $this->boucle->update(['visibility' => 'private']);
        (new LoopService)->addMemberByUserId($this->boucle, $this->membre->id);
    }

    private function article(array $attributs = []): BlogPost
    {
        return BlogPost::create(array_merge([
            'organization_id' => $this->org->id,
            'user_id' => $this->auteur->id,
            'title' => 'Article ouvert C1',
            'content' => '<p>Un contenu.</p>',
            'status' => 'published',
            'published_at' => now(),
        ], $attributs));
    }

    private function lignes(string $type): Collection
    {
        return FeedPost::query()->where('type', $type)->get();
    }

    public function test_un_article_publie_sans_boucle_a_une_ligne_pour_toute_l_organisation(): void
    {
        $article = $this->article();

        $lignes = $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG);
        $this->assertCount(1, $lignes);
        $ligne = $lignes->first();
        $this->assertSame((string) $article->id, (string) $ligne->object_id);
        $this->assertSame(FeedEventCatalogue::VISIBILITE_ORGANIZATION, $ligne->visibility);
        $this->assertSame(1, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::ARTICLE_PUBLIE_ORG)->count());

        $html = (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug);
        $this->assertStringContainsString('Article ouvert C1', $html);
        $this->assertStringContainsString('/blog/'.$article->slug, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
    }

    public function test_un_brouillon_n_a_de_ligne_qu_a_sa_publication(): void
    {
        $article = $this->article(['status' => 'draft', 'published_at' => null]);
        $this->assertCount(0, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG));

        $article->update(['status' => 'published', 'published_at' => now()]);
        $this->assertCount(1, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG));
    }

    public function test_un_article_ouvert_lie_a_une_boucle_n_a_qu_une_ligne_celle_de_l_organisation(): void
    {
        $article = $this->article(['status' => 'draft', 'published_at' => null]);
        $article->loops()->attach($this->boucle->id);

        $article->update(['status' => 'published', 'published_at' => now()]);
        app(LoopMessageService::class)->sendArticlePublishedMessage($this->boucle, $this->auteur, $article);

        $this->assertCount(1, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG));
        $this->assertCount(0, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE), 'Pas de seconde ligne pour les membres de la Boucle.');
        $this->assertSame(1, FeedPost::query()->visibleTo($this->membre)->where('object_id', $article->id)->count());
    }

    public function test_un_article_importe_par_rss_n_a_pas_de_ligne(): void
    {
        $this->article(['source_guid' => 'rss-1911']);

        $this->assertCount(0, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG));
    }

    public function test_un_commentaire_de_premier_niveau_a_sa_ligne_et_pas_la_reponse(): void
    {
        $article = $this->article();

        $composant = Livewire::actingAs($this->membre)->test(BlogComments::class, ['post' => $article])
            ->set('content', 'Un commentaire racine.')
            ->call('addComment');

        $commentaire = BlogComment::query()->whereNull('parent_id')->firstOrFail();
        $composant->call('startReply', $commentaire->id)
            ->set('replyContent', 'Une reponse.')
            ->call('addReply');

        $lignes = $this->lignes(FeedEventCatalogue::COMMENTAIRE_ARTICLE);
        $this->assertCount(1, $lignes, 'Une ligne pour le commentaire, aucune pour la reponse.');
        $ligne = $lignes->first();
        $this->assertSame((string) $commentaire->id, (string) $ligne->object_id);
        $this->assertSame(FeedEventCatalogue::VISIBILITE_ORGANIZATION, $ligne->visibility);
        $this->assertStringContainsString('Article ouvert C1', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));
        $this->assertSame('Un commentaire racine.', FeedEventRenderer::apercu($ligne, $this->org->slug)['texte']);
    }

    public function test_le_commentaire_d_un_article_reserve_reste_dans_sa_boucle(): void
    {
        $article = $this->article(['title' => 'Manifeste secret', 'audience' => BlogPost::AUDIENCE_LOOP, 'listed_in_blog' => false]);
        $this->boucle->update(['manifesto_blog_post_id' => $article->id]);

        Livewire::actingAs($this->membre)->test(BlogComments::class, ['post' => $article])
            ->set('content', 'Commentaire interne.')
            ->call('addComment');

        $ligne = $this->lignes(FeedEventCatalogue::COMMENTAIRE_ARTICLE)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame($this->boucle->id, $ligne->loop_id);
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::COMMENTAIRE_ARTICLE)->count(), 'Le titre ne sort pas de la Boucle.');
        $this->assertSame(1, FeedPost::query()->visibleTo($this->membre)->where('type', FeedEventCatalogue::COMMENTAIRE_ARTICLE)->count());
        $this->assertCount(0, $this->lignes(FeedEventCatalogue::ARTICLE_PUBLIE_ORG), 'Un Article reserve n a pas de ligne d Organization.');
    }

    public function test_un_article_reserve_sans_boucle_unique_ne_produit_aucune_ligne(): void
    {
        $article = $this->article(['audience' => BlogPost::AUDIENCE_LOOP, 'listed_in_blog' => false]);

        Livewire::actingAs($this->membre)->test(BlogComments::class, ['post' => $article])
            ->set('content', 'Commentaire sans Boucle.')
            ->call('addComment');

        $this->assertSame(1, BlogComment::count());
        $this->assertCount(0, $this->lignes(FeedEventCatalogue::COMMENTAIRE_ARTICLE));
    }
}
