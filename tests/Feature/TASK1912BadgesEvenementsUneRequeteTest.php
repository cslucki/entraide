<?php

namespace Tests\Feature;

use App\Livewire\LoopEventsCard;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use App\Services\Loops\LoopEventService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1912 — le badge « Reporté » des cartes d'Evenement du Flux coute UNE
 * requete pour toute la page, quel que soit le nombre d'Evenements.
 */
class TASK1912BadgesEvenementsUneRequeteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $animateur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1912', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        $this->animateur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->boucle = Loop::create([
            'organization_id' => $this->org->id,
            'name' => 'Boucle 1912',
            'slug' => 'boucle-1912',
            'type' => 'general',
            'status' => 'active',
            'visibility' => 'private',
            'created_by' => $this->animateur->id,
        ]);
        app(LoopTypeRegistry::class)->applyPreset($this->boucle);
        LoopMember::create([
            'organization_id' => $this->org->id,
            'loop_id' => $this->boucle->id,
            'user_id' => $this->animateur->id,
            'role' => 'owner',
            'status' => 'active',
        ]);
    }

    private function evenement(int $dansJours): LoopEvent
    {
        return app(LoopEventService::class)->create($this->animateur, $this->boucle, [
            'title' => 'Atelier '.$dansJours,
            'description' => null,
            'format' => LoopEvent::FORMAT_IN_PERSON,
            'starts_at' => CarbonImmutable::now()->addDays($dansJours)->setTime(18, 0)->format('Y-m-d\TH:i'),
            'ends_at' => '',
            'timezone' => 'Europe/Paris',
            'location' => 'Salle',
            'meeting_url' => '',
            'visibility' => LoopEvent::VISIBILITY_LOOP,
        ]);
    }

    public function test_le_badge_reporte_coute_une_requete_pour_toute_la_page(): void
    {
        $evenements = collect([3, 4, 5, 6, 7])->map(fn (int $j) => $this->evenement($j));
        $reporte = $evenements->first();

        // Un rendu AVANT le report : la liste memoisee doit etre oubliee ensuite.
        $ligneDuReporte = FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_CREE)->where('object_id', $reporte->id)->sole();
        $this->assertNull(FeedEventRenderer::apercu($ligneDuReporte, $this->org->slug)['badge']);

        Livewire::actingAs($this->animateur)->test(LoopEventsCard::class, ['loop' => $this->boucle])
            ->call('openEditForm', $reporte->id)
            ->set('startsAt', CarbonImmutable::now()->addDays(20)->setTime(18, 0)->format('Y-m-d\TH:i'))
            ->call('save');

        $lignes = FeedPost::query()->where('type', FeedEventCatalogue::EVENEMENT_CREE)->get();
        $this->assertCount(5, $lignes);

        $requetesDeBadge = 0;
        DB::listen(function (QueryExecuted $requete) use (&$requetesDeBadge) {
            if (in_array(FeedEventCatalogue::EVENEMENT_REPORTE, $requete->bindings, true)) {
                $requetesDeBadge++;
            }
        });

        $badges = $lignes->mapWithKeys(fn (FeedPost $ligne) => [
            (string) $ligne->object_id => FeedEventRenderer::apercu($ligne, $this->org->slug)['badge'],
        ]);

        $this->assertSame(1, $requetesDeBadge, 'Une seule requete pour les 5 cartes.');
        $this->assertSame('Reporté', $badges[(string) $reporte->id]);
        $this->assertSame(4, $badges->filter(fn ($b) => $b === null)->count());
    }
}
