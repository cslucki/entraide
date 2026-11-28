<?php

namespace Tests\Feature;

use App\Livewire\LoopDecisionsCard;
use App\Livewire\LoopManifestoCard;
use App\Models\BlogPost;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopCard;
use App\Models\LoopDecision;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Loops\LoopCardCompositionService;
use App\Services\LoopService;
use App\Services\LoopTypeSettingsService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1911 C2 — la gouvernance de la Boucle dans le Flux, pour la Boucle :
 * une Decision consignee (saisie ou promue) ; un Manifeste designe ou
 * remplace depuis la Card (une ligne par changement). Corrections,
 * remplacements de Decision et creation automatique du Manifeste : rien.
 */
class TASK1911FluxGouvernanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $animateur;

    private User $membre;

    private User $exterieur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1911-c2', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->animateur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->exterieur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        // Le Manifeste nait avec la Boucle si le preset l'active (TASK-1679).
        $reglages = app(LoopTypeSettingsService::class);
        $reglages->save('project', array_merge($reglages->cardsFor('project'), ['core.manifesto']), $reglages->isAvailable('project'));

        $loops = new LoopService;
        $this->boucle = $loops->createLoop($this->animateur, 'Boucle C2', type: 'project');
        $this->boucle->update(['visibility' => 'private']);
        $loops->addMember($this->boucle, $this->membre, 'member');
        app(LoopCardCompositionService::class)->enable($this->boucle, 'core.manifesto');
        LoopCard::firstOrCreate(
            ['loop_id' => $this->boucle->id, 'card_key' => 'core.decisions'],
            ['organization_id' => $this->org->id, 'enabled' => true],
        );
    }

    private function decisions()
    {
        return Livewire::actingAs($this->animateur)->test(LoopDecisionsCard::class, ['loop' => $this->boucle]);
    }

    private function lignes(string $type)
    {
        return FeedPost::query()->where('type', $type)->get();
    }

    public function test_une_decision_consignee_a_sa_ligne_pour_la_boucle(): void
    {
        $this->decisions()
            ->set('showForm', true)
            ->set('title', 'On part sur Postgres')
            ->set('rationale', 'Pour les contraintes')
            ->call('save');

        $decision = LoopDecision::sole();
        $ligne = $this->lignes(FeedEventCatalogue::DECISION_CONSIGNEE)->sole();
        $this->assertSame((string) $decision->id, (string) $ligne->object_id);
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame($this->boucle->id, $ligne->loop_id);
        $this->assertSame(1, FeedPost::query()->visibleTo($this->membre)->where('type', FeedEventCatalogue::DECISION_CONSIGNEE)->count());
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::DECISION_CONSIGNEE)->count());

        $this->assertStringContainsString('Boucle C2', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));
        $apercu = FeedEventRenderer::apercu($ligne, $this->org->slug);
        $this->assertSame('On part sur Postgres', $apercu['titre']);
        $this->assertSame('Pour les contraintes', $apercu['texte']);
        $this->assertStringEndsWith('/loops/'.$this->boucle->slug, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
    }

    public function test_la_correction_n_a_pas_de_ligne_la_promotion_en_a_une_seule(): void
    {
        $this->decisions()->set('showForm', true)->set('title', 'Premier choix')->call('save');
        $decision = LoopDecision::sole();

        $this->decisions()->call('startEditing', $decision->id)->set('title', 'Premier choix corrige')->call('save');
        $this->assertCount(1, $this->lignes(FeedEventCatalogue::DECISION_CONSIGNEE), 'Une correction ne fait pas de ligne.');

        $message = LoopMessage::create([
            'organization_id' => $this->org->id,
            'loop_id' => $this->boucle->id,
            'sender_id' => $this->membre->id,
            'body' => 'On garde le vendredi.',
        ]);
        $this->decisions()->set('title', 'Reunion le vendredi')->call('promote', $message->id);
        $this->decisions()->set('title', 'Reunion le vendredi')->call('promote', $message->id);

        $this->assertSame(2, LoopDecision::count());
        $this->assertCount(2, $this->lignes(FeedEventCatalogue::DECISION_CONSIGNEE), 'La promotion a sa ligne, une seule.');
    }

    public function test_designer_un_nouveau_manifeste_a_une_ligne_par_changement(): void
    {
        $this->assertNotNull($this->boucle->fresh()->manifesto_blog_post_id, 'Le Manifeste nait avec la Boucle.');
        $this->assertCount(0, $this->lignes(FeedEventCatalogue::MANIFESTE_DESIGNE), 'La naissance du Manifeste n a pas de ligne.');

        $article = BlogPost::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->animateur->id,
            'title' => 'Notre nouveau cap',
            'content' => '<p>Ce qui nous reunit.</p>',
            'status' => 'published',
            'published_at' => now(),
        ]);
        $article->loops()->attach($this->boucle->id);

        Livewire::actingAs($this->animateur)->test(LoopManifestoCard::class, ['loop' => $this->boucle])
            ->call('designate', $article->id);
        Livewire::actingAs($this->animateur)->test(LoopManifestoCard::class, ['loop' => $this->boucle->fresh()])
            ->call('designate', $article->id);

        $this->assertSame($article->id, $this->boucle->fresh()->manifesto_blog_post_id);
        $ligne = $this->lignes(FeedEventCatalogue::MANIFESTE_DESIGNE)->sole();
        $this->assertSame((string) $article->id, (string) $ligne->object_id);
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::MANIFESTE_DESIGNE)->count());
        $this->assertSame(1, FeedPost::query()->visibleTo($this->membre)->where('type', FeedEventCatalogue::MANIFESTE_DESIGNE)->count());

        $this->assertStringContainsString('Boucle C2', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));
        $this->assertStringContainsString('/blog/'.$article->fresh()->slug, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
    }
}
