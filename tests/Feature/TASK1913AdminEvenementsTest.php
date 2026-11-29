<?php

namespace Tests\Feature;

use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopEventResponse;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\User;
use App\Support\Feed\FeedEventCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C10 — `/admin/loop-events` : le SuperAdmin voit les Evenements de
 * toutes les Organizations (filtres Organization puis Boucle), les modifie et
 * les annule (annonce dans la Boucle comme l'animateur), les supprime meme
 * avec des reponses, et gere les participants (ajout parmi les membres qui
 * n'ont pas repondu, changement, retrait). La Roadmap rejoint la section
 * « Boucles » du rail.
 */
class TASK1913AdminEvenementsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $superAdmin;

    private User $animateur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['name' => 'Org A C10', 'is_default' => true]);
        $this->orgB = Organization::factory()->create(['name' => 'Org B C10']);
        app()->instance('current_organization', $this->orgA);
        $this->superAdmin = User::factory()->create(['organization_id' => $this->orgA->id, 'is_admin' => true]);

        $this->animateur = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->boucle = Loop::factory()->create(['organization_id' => $this->orgB->id, 'created_by' => $this->animateur->id, 'name' => 'Boucle B C10', 'visibility' => 'public']);
        $this->membre($this->animateur, 'owner');
    }

    private function membre(User $qui, string $role = 'member'): User
    {
        LoopMember::create([
            'loop_id' => $this->boucle->id, 'user_id' => $qui->id, 'role' => $role,
            'status' => 'active', 'joined_at' => now(), 'organization_id' => $this->orgB->id,
        ]);

        return $qui;
    }

    private function evenement(array $attributs = []): LoopEvent
    {
        return LoopEvent::create($attributs + [
            'organization_id' => $this->orgB->id, 'loop_id' => $this->boucle->id, 'created_by' => $this->animateur->id,
            'title' => 'Atelier C10', 'format' => LoopEvent::FORMAT_IN_PERSON, 'location' => 'Salle 1',
            'starts_at' => CarbonImmutable::now()->addDays(5)->setTime(17, 0), 'timezone' => 'Europe/Paris',
            'visibility' => LoopEvent::VISIBILITY_LOOP, 'status' => LoopEvent::STATUS_SCHEDULED,
        ]);
    }

    private function repondre(LoopEvent $event, User $qui, string $reponse = LoopEventResponse::GOING): void
    {
        LoopEventResponse::create(['organization_id' => $event->organization_id, 'event_id' => $event->id, 'user_id' => $qui->id, 'response' => $reponse]);
    }

    public function test_liste_filtres_et_rail(): void
    {
        $ici = $this->evenement();
        $autreBoucle = Loop::factory()->create(['organization_id' => $this->orgA->id, 'created_by' => $this->superAdmin->id, 'name' => 'Boucle A C10']);
        $ailleurs = $this->evenement(['organization_id' => $this->orgA->id, 'loop_id' => $autreBoucle->id, 'title' => 'Reunion A C10']);
        $this->repondre($ici, $this->membre(User::factory()->create(['organization_id' => $this->orgB->id])));

        $html = $this->actingAs($this->superAdmin)->get(route('admin.loop-events'))->assertOk()->getContent();
        $this->assertStringContainsString('Atelier C10', $html);
        $this->assertStringContainsString('Reunion A C10', $html);
        $this->assertStringContainsString(route('admin.loop-events.show', $ici->id), $html);

        // Rail : « Evenements » et « Roadmap » dans la section Boucles, Roadmap hors « Echanges ».
        $boucles = strpos($html, 'href="'.route('admin.loops').'"');
        $this->assertNotFalse($boucles);
        $this->assertGreaterThan($boucles, strpos($html, 'href="'.route('admin.loop-events').'"'));
        $this->assertGreaterThan($boucles, strpos($html, 'href="'.route('admin.roadmap').'"'));
        $this->assertSame(1, substr_count($html, 'href="'.route('admin.roadmap').'"'));

        $filtre = $this->actingAs($this->superAdmin)->get(route('admin.loop-events', ['organization_id' => $this->orgB->id]))->getContent();
        $this->assertStringContainsString('Atelier C10', $filtre);
        $this->assertStringNotContainsString('Reunion A C10', $filtre);
        $this->assertStringContainsString('<option value="'.$this->boucle->id.'"', $filtre);
        $this->assertStringNotContainsString('<option value="'.$autreBoucle->id.'"', $filtre);

        $parBoucle = $this->actingAs($this->superAdmin)->get(route('admin.loop-events', ['loop_id' => $autreBoucle->id]))->getContent();
        $this->assertStringContainsString('Reunion A C10', $parBoucle);
        $this->assertStringNotContainsString('Atelier C10', $parBoucle);
        $this->assertNotNull($ailleurs);
    }

    public function test_modifier_la_date_s_annonce_dans_la_boucle_au_nom_du_superadmin(): void
    {
        $event = $this->evenement();
        $nouvelle = CarbonImmutable::now()->addDays(12)->setTime(18, 30);

        $this->actingAs($this->superAdmin)->put(route('admin.loop-events.update', $event->id), [
            'title' => 'Atelier C10 deplace', 'description' => '', 'format' => LoopEvent::FORMAT_IN_PERSON,
            'starts_at' => $nouvelle->format('Y-m-d\TH:i'), 'ends_at' => '', 'timezone' => 'Europe/Paris',
            'location' => 'Salle 2', 'meeting_url' => '', 'visibility' => LoopEvent::VISIBILITY_LOOP,
        ])->assertSessionHas('success');

        $event->refresh();
        $this->assertSame('Atelier C10 deplace', $event->title);
        $this->assertSame('Salle 2', $event->location);
        $this->assertSame($nouvelle->format('Y-m-d H:i'), $event->startsAtLocal()->format('Y-m-d H:i'));

        $message = LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'loop_event')->sole();
        $this->assertSame($this->superAdmin->id, $message->sender_id);
        $this->assertSame('updated', $message->metadata['event']);
        $this->assertSame(1, FeedPost::where('type', FeedEventCatalogue::EVENEMENT_REPORTE)->count());
    }

    public function test_annuler_puis_supprimer_meme_avec_des_reponses(): void
    {
        $event = $this->evenement();
        $this->repondre($event, $this->membre(User::factory()->create(['organization_id' => $this->orgB->id])));

        $this->actingAs($this->superAdmin)->patch(route('admin.loop-events.cancel', $event->id))->assertSessionHas('success');
        $this->assertTrue($event->fresh()->isCancelled());
        $this->assertSame('cancelled', LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'loop_event')->sole()->metadata['event']);

        $this->actingAs($this->superAdmin)->delete(route('admin.loop-events.destroy', $event->id))
            ->assertRedirect(route('admin.loop-events'));
        $this->assertNull(LoopEvent::find($event->id));
        $this->assertSame(0, LoopEventResponse::where('event_id', $event->id)->count(), 'Les reponses partent avec l evenement.');
    }

    public function test_gerer_les_participants(): void
    {
        $event = $this->evenement();
        $deja = $this->membre(User::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Deja Repondu']));
        $this->repondre($event, $deja, LoopEventResponse::MAYBE);
        $candidat = $this->membre(User::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Candidat Boucle']));
        $horsBoucle = User::factory()->create(['organization_id' => $this->orgB->id, 'name' => 'Hors Boucle']);

        $html = $this->actingAs($this->superAdmin)->get(route('admin.loop-events.show', $event->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-participant="'.$deja->id.'"', $html);
        $this->assertStringContainsString('<option value="'.$candidat->id.'"', $html);
        $this->assertStringNotContainsString('<option value="'.$deja->id.'"', $html, 'Qui a repondu n est plus candidat.');
        $this->assertStringNotContainsString('<option value="'.$horsBoucle->id.'"', $html, 'Evenement de Boucle : pas les membres de l org.');

        $this->actingAs($this->superAdmin)->post(route('admin.loop-events.participants.add', $event->id), [
            'user_ids' => [$candidat->id], 'response' => LoopEventResponse::GOING,
        ])->assertSessionHas('success');
        $this->assertSame(LoopEventResponse::GOING, LoopEventResponse::where('event_id', $event->id)->where('user_id', $candidat->id)->value('response'));

        // Hors du vivier : refuse, rien d'ecrit.
        $this->actingAs($this->superAdmin)->post(route('admin.loop-events.participants.add', $event->id), [
            'user_ids' => [$horsBoucle->id], 'response' => LoopEventResponse::GOING,
        ])->assertSessionHas('error');
        $this->assertFalse(LoopEventResponse::where('event_id', $event->id)->where('user_id', $horsBoucle->id)->exists());

        // Evenement ouvert a l'Organization : ses membres deviennent candidats.
        $event->update(['visibility' => LoopEvent::VISIBILITY_ORGANIZATION]);
        $html = $this->actingAs($this->superAdmin)->get(route('admin.loop-events.show', $event->id))->getContent();
        $this->assertStringContainsString('<option value="'.$horsBoucle->id.'"', $html);

        $this->actingAs($this->superAdmin)->put(route('admin.loop-events.participants.update', [$event->id, $deja->id]), ['response' => LoopEventResponse::NOT_GOING])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(LoopEventResponse::NOT_GOING, LoopEventResponse::where('event_id', $event->id)->where('user_id', $deja->id)->value('response'));

        $this->actingAs($this->superAdmin)->delete(route('admin.loop-events.participants.remove', [$event->id, $deja->id]))->assertSessionHas('success');
        $this->assertFalse(LoopEventResponse::where('event_id', $event->id)->where('user_id', $deja->id)->exists());
        $this->assertSame(0, LoopMessage::where('loop_id', $this->boucle->id)->count(), 'Gerer les participants n annonce rien.');
    }

    public function test_un_non_superadmin_n_y_a_pas_acces(): void
    {
        $event = $this->evenement();
        $this->orgB->update(['admin_id' => $this->animateur->id]);

        $this->actingAs($this->animateur)->get(route('admin.loop-events'))->assertForbidden();
        $this->actingAs($this->animateur)->delete(route('admin.loop-events.destroy', $event->id))->assertForbidden();
        $this->assertNotNull(LoopEvent::find($event->id));
    }
}
