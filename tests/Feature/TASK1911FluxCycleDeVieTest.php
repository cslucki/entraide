<?php

namespace Tests\Feature;

use App\Livewire\LoopEventsCard;
use App\Livewire\LoopPollsCard;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use App\Services\Loops\LoopEventService;
use App\Services\Loops\LoopPollService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1911 C5 — cycle de vie : un sondage clos (avec son resultat), un
 * evenement annule ou reporte (nouvelle ligne + badge sur la carte « cree »,
 * objet = l'annonce ChatLoop). Un lieu ou un lien change : rien.
 */
class TASK1911FluxCycleDeVieTest extends TestCase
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

        $this->org = Organization::factory()->create(['slug' => 'org-1911-c5', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->animateur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->exterieur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        // Publique : un evenement peut alors etre ouvert a toute l'Organization.
        $this->boucle = Loop::create([
            'organization_id' => $this->org->id,
            'name' => 'Boucle C5',
            'slug' => 'boucle-c5',
            'type' => 'general',
            'status' => 'active',
            'visibility' => 'public',
            'created_by' => $this->animateur->id,
        ]);
        app(LoopTypeRegistry::class)->applyPreset($this->boucle);
        foreach ([[$this->animateur, 'owner'], [$this->membre, 'member']] as [$qui, $role]) {
            LoopMember::create([
                'organization_id' => $this->org->id,
                'loop_id' => $this->boucle->id,
                'user_id' => $qui->id,
                'role' => $role,
                'status' => 'active',
            ]);
        }
    }

    private function evenement(string $visibilite = LoopEvent::VISIBILITY_LOOP): LoopEvent
    {
        return app(LoopEventService::class)->create($this->animateur, $this->boucle, [
            'title' => 'Atelier C5',
            'description' => null,
            'format' => LoopEvent::FORMAT_IN_PERSON,
            'starts_at' => CarbonImmutable::now()->addDays(3)->setTime(18, 0)->format('Y-m-d\TH:i'),
            'ends_at' => '',
            'timezone' => 'Europe/Paris',
            'location' => 'Salle du fond',
            'meeting_url' => '',
            'visibility' => $visibilite,
        ]);
    }

    private function carteEvenements()
    {
        return Livewire::actingAs($this->animateur)->test(LoopEventsCard::class, ['loop' => $this->boucle]);
    }

    private function ligneCree(): FeedPost
    {
        return FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_CREE)->sole();
    }

    public function test_un_sondage_clos_a_sa_ligne_avec_le_resultat(): void
    {
        $sondages = app(LoopPollService::class);
        $sondage = $sondages->create($this->animateur, $this->boucle, 'On se voit quand ?', null, 'single', ['Lundi', 'Jeudi']);
        $jeudi = $sondage->options()->where('label', 'Jeudi')->value('id');
        $sondages->vote($this->animateur, $sondage, $this->boucle, [$jeudi]);
        $sondages->vote($this->membre, $sondage, $this->boucle, [$jeudi]);

        Livewire::actingAs($this->animateur)->test(LoopPollsCard::class, ['loop' => $this->boucle])->call('close', $sondage->id);

        $ligne = FeedPost::query()->where('type', FeedEventCatalogue::SONDAGE_CLOS)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::SONDAGE_CLOS)->count());
        $apercu = FeedEventRenderer::apercu($ligne, $this->org->slug);
        $this->assertSame('On se voit quand ?', $apercu['titre']);
        $this->assertSame('Résultat : Jeudi (100 %) · 2 votants', $apercu['texte']);
        $this->assertStringContainsString('?message='.$ligne->object_id, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
    }

    public function test_un_evenement_annule_a_sa_ligne_et_la_carte_cree_porte_le_badge(): void
    {
        $evenement = $this->evenement();

        $this->carteEvenements()->call('cancelEvent', $evenement->id);
        $this->carteEvenements()->call('cancelEvent', $evenement->id);

        $ligne = FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_ANNULE)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertStringContainsString('Atelier C5', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));
        $this->assertSame('Annulé', FeedEventRenderer::apercu($this->ligneCree(), $this->org->slug)['badge']);
    }

    public function test_un_evenement_d_organisation_reporte_a_sa_ligne_pour_toute_l_organisation(): void
    {
        $evenement = $this->evenement(LoopEvent::VISIBILITY_ORGANIZATION);
        $this->assertNull(FeedEventRenderer::apercu($this->ligneCree(), $this->org->slug)['badge']);

        // Lieu change : ChatLoop seulement.
        $this->carteEvenements()->call('openEditForm', $evenement->id)->set('location', 'Salle du haut')->call('save');
        $this->assertSame(0, FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_REPORTE)->count());

        // Date changee : reporte.
        $this->carteEvenements()->call('openEditForm', $evenement->id)
            ->set('startsAt', CarbonImmutable::now()->addDays(10)->setTime(18, 0)->format('Y-m-d\TH:i'))
            ->call('save');

        $ligne = FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_REPORTE)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_ORGANIZATION, $ligne->visibility);
        $this->assertSame(1, FeedPost::query()->visibleTo($this->exterieur)->where('type', FeedEventCatalogue::EVENEMENT_REPORTE)->count());
        $this->assertStringContainsString('#agenda-event-'.$evenement->id, (string) FeedEventRenderer::lien($ligne, $this->org->slug));
        $this->assertSame('Reporté', FeedEventRenderer::apercu($ligne, $this->org->slug)['badge']);
    }
}
