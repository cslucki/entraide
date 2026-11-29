<?php

namespace Tests\Feature;

use App\Livewire\LoopMarketplaceCard;
use App\Models\Category;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopCard;
use App\Models\LoopMarketplaceLink;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\LoopService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1911 C4 — une Offre ou une Demande mise en avant dans la Boucle a sa
 * ligne, pour la Boucle. Remettre en avant la meme annonce, corriger le mot,
 * retirer : rien.
 */
class TASK1911FluxMiseEnAvantTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private User $exterieur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1911-c4', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $animateur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->exterieur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $loops = new LoopService;
        $this->boucle = $loops->createLoop($animateur, 'Reseau C4')->fresh();
        $this->boucle->update(['visibility' => 'private']);
        $loops->addMember($this->boucle, $this->membre, 'member');
        LoopCard::firstOrCreate(
            ['loop_id' => $this->boucle->id, 'card_key' => 'core.marketplace'],
            ['organization_id' => $this->org->id, 'enabled' => true],
        );
    }

    private function categorie(): Category
    {
        return Category::firstOrCreate(
            ['organization_id' => $this->org->id, 'slug' => 'artisanat'],
            ['name_b2c' => 'Artisanat', 'name_b2b' => 'Artisanat', 'color' => 'gray'],
        );
    }

    private function carte()
    {
        return Livewire::actingAs($this->membre)->test(LoopMarketplaceCard::class, ['loop' => $this->boucle]);
    }

    private function ligne(string $type): FeedPost
    {
        $ligne = FeedPost::query()->where('type', $type)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame($this->boucle->id, $ligne->loop_id);
        $this->assertSame(1, FeedPost::query()->visibleTo($this->membre)->where('type', $type)->count());
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', $type)->count());
        $this->assertStringContainsString('Reseau C4', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));

        return $ligne;
    }

    private function offre(): Service
    {
        return Service::create([
            'organization_id' => $this->org->id,
            'category_id' => $this->categorie()->id,
            'user_id' => $this->membre->id,
            'title' => 'Je sais souder',
            'description' => 'Une description.',
            'delivery_mode' => 'remote',
            'points_cost' => 10,
            'status' => 'active',
        ]);
    }

    public function test_une_offre_mise_en_avant_a_une_seule_ligne(): void
    {
        $offre = $this->offre();

        $this->carte()->call('highlightOffer', $offre->id);
        $this->carte()->set('note', 'Un mot de plus')->call('highlightOffer', $offre->id);

        $ligne = $this->ligne(FeedEventCatalogue::OFFRE_MISE_EN_AVANT);
        $this->assertSame((string) LoopMarketplaceLink::sole()->id, (string) $ligne->object_id);
        $this->assertSame('Je sais souder', FeedEventRenderer::apercu($ligne, $this->org->slug)['titre']);
        $this->assertStringContainsString((string) $offre->id, (string) FeedEventRenderer::lien($ligne, $this->org->slug));

    }

    public function test_retirer_ne_fait_pas_de_ligne_et_la_ligne_perd_son_apercu(): void
    {
        $this->carte()->call('highlightOffer', $this->offre()->id);
        $this->carte()->call('remove', LoopMarketplaceLink::sole()->id);

        $this->assertSame(0, LoopMarketplaceLink::count());
        $ligne = FeedPost::query()->where('type', FeedEventCatalogue::OFFRE_MISE_EN_AVANT)->sole();
        $this->assertNull(FeedEventRenderer::apercu($ligne, $this->org->slug));
    }

    public function test_une_demande_mise_en_avant_a_sa_ligne(): void
    {
        $demande = ServiceRequest::create([
            'organization_id' => $this->org->id,
            'category_id' => $this->categorie()->id,
            'user_id' => $this->membre->id,
            'title' => 'Je cherche un soudeur',
            'description' => 'Une description.',
            'delivery_mode' => 'remote',
            'budget_min' => 0,
            'budget_max' => 100,
            'status' => 'open',
        ]);

        $this->carte()->call('highlightRequest', $demande->id);

        $ligne = $this->ligne(FeedEventCatalogue::DEMANDE_MISE_EN_AVANT);
        $this->assertSame('Je cherche un soudeur', FeedEventRenderer::apercu($ligne, $this->org->slug)['titre']);
        $this->assertStringContainsString((string) $demande->id, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
        $this->assertSame(0, FeedPost::query()->where('type', FeedEventCatalogue::OFFRE_MISE_EN_AVANT)->count());
    }
}
