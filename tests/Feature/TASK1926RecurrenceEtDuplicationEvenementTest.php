<?php

namespace Tests\Feature;

use App\Livewire\LoopEventsCard;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\User;
use App\Services\Loops\EventException;
use App\Services\Loops\LoopEventService;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1926 C2 (demande Cyril, 01/12) — « repeter un evenement de facon
 * recurrente » : definir une recurrence (chaque semaine, mois) et dupliquer
 * un evenement depuis la Card de la Boucle ou depuis l'agenda (a venir comme
 * passe).
 */
class TASK1926RecurrenceEtDuplicationEvenementTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $animateur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1926', 'loops_enabled' => true]);
        $admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $admin->id]);

        $this->animateur = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);

        $this->boucle = Loop::create([
            'organization_id' => $this->org->id,
            'name' => 'Boucle 1926',
            'slug' => 'boucle-1926-'.uniqid(),
            'type' => 'general',
            'status' => 'active',
            'visibility' => 'public',
            'created_by' => $admin->id,
        ]);
        app(LoopTypeRegistry::class)->applyPreset($this->boucle);

        LoopMember::create([
            'organization_id' => $this->org->id,
            'loop_id' => $this->boucle->id,
            'user_id' => $this->animateur->id,
            'role' => 'owner',
            'status' => 'active',
        ]);

        app()->instance('current_organization', $this->org);
    }

    /** @param  array<string, mixed>  $extra */
    private function creer(array $extra = []): LoopEvent
    {
        return app(LoopEventService::class)->create($this->animateur, $this->boucle, $extra + [
            'title' => 'Atelier du jeudi',
            'format' => LoopEvent::FORMAT_ONLINE,
            'meeting_url' => 'https://meet.example.org/atelier',
            'timezone' => 'Europe/Paris',
            'starts_at' => '2027-03-18 19:00',
            'ends_at' => '2027-03-18 20:00',
        ]);
    }

    /** @return list<string> */
    private function datesLocales(LoopEvent $premiere): array
    {
        return LoopEvent::where('series_id', $premiere->series_id)->orderBy('starts_at')->get()
            ->map(fn (LoopEvent $e) => $e->startsAtLocal()->format('Y-m-d H:i').'/'.$e->endsAtLocal()?->format('H:i'))
            ->all();
    }

    public function test_chaque_semaine_cree_une_vraie_rencontre_par_date_a_la_meme_heure_locale(): void
    {
        // Le passage a l'heure d'ete (28/03/2027) tombe au milieu : 19 h reste 19 h.
        $premiere = $this->creer(['recurrence' => 'weekly', 'recurrence_until' => '2027-04-08']);

        $this->assertNotNull($premiere->series_id);
        $this->assertSame('weekly', $premiere->recurrence);
        $this->assertSame([
            '2027-03-18 19:00/20:00',
            '2027-03-25 19:00/20:00',
            '2027-04-01 19:00/20:00',
            '2027-04-08 19:00/20:00',
        ], $this->datesLocales($premiere));
        $this->assertSame(4, LoopEvent::where('series_id', $premiere->series_id)->where('recurrence', 'weekly')->count());
    }

    public function test_toutes_les_deux_semaines_et_chaque_mois(): void
    {
        $quinzaine = $this->creer(['recurrence' => 'biweekly', 'recurrence_until' => '2027-04-15']);
        $this->assertSame(['2027-03-18 19:00/20:00', '2027-04-01 19:00/20:00', '2027-04-15 19:00/20:00'], $this->datesLocales($quinzaine));

        // Meme quantieme, ramene au dernier jour d'un mois plus court.
        $mois = $this->creer([
            'starts_at' => '2027-01-31 18:30', 'ends_at' => '',
            'recurrence' => 'monthly', 'recurrence_until' => '2027-04-30',
        ]);
        $this->assertSame(['2027-01-31 18:30/', '2027-02-28 18:30/', '2027-03-31 18:30/', '2027-04-30 18:30/'], $this->datesLocales($mois));
    }

    public function test_sans_recurrence_rien_ne_change(): void
    {
        $seule = $this->creer(['recurrence' => '', 'recurrence_until' => '2027-06-01']);

        $this->assertNull($seule->series_id);
        $this->assertNull($seule->recurrence);
        $this->assertSame(1, LoopEvent::count());
    }

    public function test_une_recurrence_incomplete_ou_trop_longue_est_refusee_sans_rien_creer(): void
    {
        foreach ([
            ['recurrence' => 'weekly', 'recurrence_until' => ''],
            ['recurrence' => 'weekly', 'recurrence_until' => '2027-03-01'],
            ['recurrence' => 'weekly', 'recurrence_until' => '2028-03-19'],
            ['recurrence' => 'daily', 'recurrence_until' => '2027-04-01'],
        ] as $saisie) {
            try {
                $this->creer($saisie);
                $this->fail('Recurrence acceptee : '.json_encode($saisie));
            } catch (EventException) {
                // attendu
            }
        }

        $this->assertSame(0, LoopEvent::count());
    }

    public function test_la_card_annonce_une_serie_une_seule_fois_avec_son_rythme(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Paris'));

        Livewire::actingAs($this->animateur)
            ->test(LoopEventsCard::class, ['loop' => $this->boucle])
            ->call('openCreateForm', 'Europe/Paris')
            ->set('title', 'Cafe hebdo')
            ->set('format', LoopEvent::FORMAT_ONLINE)
            ->set('meetingUrl', 'https://meet.example.org/cafe')
            ->set('startsAt', '2027-03-04T09:00')
            ->set('recurrence', 'weekly')
            ->assertSet('recurrenceUntil', '2027-06-04')
            ->set('recurrenceUntil', '2027-03-25')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('errorMessage', null);

        $this->assertSame(4, LoopEvent::where('title', 'Cafe hebdo')->count());

        $messages = LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'loop_event')->get();
        $this->assertCount(1, $messages, 'Une serie doit s\'annoncer une seule fois.');
        $this->assertStringContainsString('chaque semaine', $messages->first()->body);
        $this->assertStringContainsString('25 mars 2027', $messages->first()->body);
    }

    public function test_la_card_duplique_une_rencontre_passee_sur_la_semaine_a_venir(): void
    {
        $original = $this->creer();
        $this->travelTo(CarbonImmutable::parse('2027-04-20 12:00', 'Europe/Paris'));

        Livewire::actingAs($this->animateur)
            ->test(LoopEventsCard::class, ['loop' => $this->boucle])
            ->assertSeeHtml('data-event-duplicate="'.$original->id.'"')
            ->call('openDuplicateForm', $original->id)
            ->assertSet('editingId', null)
            ->assertSet('duplicatingTitle', 'Atelier du jeudi')
            ->assertSet('title', 'Atelier du jeudi')
            ->assertSet('meetingUrl', 'https://meet.example.org/atelier')
            // Le jeudi a venir, meme heure, meme duree.
            ->assertSet('startsAt', '2027-04-22T19:00')
            ->assertSet('endsAt', '2027-04-22T20:00')
            ->assertSeeHtml('data-event-duplicate-notice')
            ->call('save')
            ->assertSet('errorMessage', null);

        $copies = LoopEvent::where('title', 'Atelier du jeudi')->orderBy('starts_at')->get();
        $this->assertCount(2, $copies);
        $this->assertSame('2027-03-18 19:00', $copies[0]->startsAtLocal()->format('Y-m-d H:i'), 'L\'original ne doit pas bouger.');
        $this->assertSame('2027-04-22 19:00', $copies[1]->startsAtLocal()->format('Y-m-d H:i'));
        $this->assertNull($copies[1]->series_id);
    }

    public function test_l_agenda_propose_dupliquer_et_montre_le_rythme_d_une_serie(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00', 'Europe/Paris'));
        $premiere = $this->creer(['recurrence' => 'weekly', 'recurrence_until' => '2027-04-08']);

        $this->actingAs($this->animateur)->get('/org/'.$this->org->slug.'/agenda')->assertOk()
            ->assertSee('data-agenda-duplicate="'.$premiere->id.'"', false)
            ->assertSee('href="'.route('organization.events.agenda.create', ['organization' => $this->org->slug, 'dupliquer' => $premiere->id]).'"', false)
            ->assertSee('data-event-recurrence-badge="weekly"', false);

        // Passee, elle se duplique toujours.
        $this->travelTo(CarbonImmutable::parse('2027-05-01 10:00', 'Europe/Paris'));
        $this->actingAs($this->animateur)->get('/org/'.$this->org->slug.'/agenda?when=past')->assertOk()
            ->assertSee('data-agenda-duplicate="'.$premiere->id.'"', false);
    }

    public function test_l_agenda_ouvre_le_formulaire_rempli_puis_cree_la_copie(): void
    {
        $original = $this->creer();
        $this->travelTo(CarbonImmutable::parse('2027-04-20 12:00', 'Europe/Paris'));

        $this->actingAs($this->animateur)
            ->get('/org/'.$this->org->slug.'/agenda/nouveau?dupliquer='.$original->id)
            ->assertOk()
            ->assertSee('data-agenda-duplicate-notice', false)
            ->assertSee('value="Atelier du jeudi"', false)
            ->assertSee('value="2027-04-22T19:00"', false)
            ->assertSee('value="2027-04-22T20:00"', false)
            ->assertSee('value="Europe/Paris"', false)
            ->assertSee('data-agenda-recurrence', false);

        $this->actingAs($this->animateur)->post('/org/'.$this->org->slug.'/agenda', [
            'loop_id' => $this->boucle->id,
            'title' => 'Atelier du jeudi',
            'format' => LoopEvent::FORMAT_ONLINE,
            'meeting_url' => 'https://meet.example.org/atelier',
            'timezone' => 'Europe/Paris',
            'starts_at' => '2027-04-22T19:00',
            'ends_at' => '2027-04-22T20:00',
            'recurrence' => 'monthly',
            'recurrence_until' => '2027-06-30',
        ])->assertRedirect()->assertSessionHas('status', __('events.series_created', ['count' => 3]));

        $this->assertSame(4, LoopEvent::where('title', 'Atelier du jeudi')->count());
    }

    public function test_dupliquer_un_evenement_hors_d_atteinte_rend_404(): void
    {
        $autreOrg = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1926-b', 'loops_enabled' => true]);
        $etranger = LoopEvent::create([
            'organization_id' => $autreOrg->id,
            'loop_id' => Loop::create([
                'organization_id' => $autreOrg->id, 'name' => 'Ailleurs', 'slug' => 'ailleurs-'.uniqid(),
                'type' => 'general', 'status' => 'active', 'visibility' => 'public', 'created_by' => $this->animateur->id,
            ])->id,
            'created_by' => $this->animateur->id,
            'title' => 'Secret',
            'format' => LoopEvent::FORMAT_ONLINE,
            'meeting_url' => 'https://meet.example.org/secret',
            'timezone' => 'Europe/Paris',
            'starts_at' => now()->addWeek(),
            'visibility' => LoopEvent::VISIBILITY_LOOP,
            'status' => LoopEvent::STATUS_SCHEDULED,
        ]);

        foreach ([$etranger->id, (string) Str::uuid(), 'pas-un-uuid'] as $id) {
            $this->actingAs($this->animateur)
                ->get('/org/'.$this->org->slug.'/agenda/nouveau?dupliquer='.$id)
                ->assertNotFound();
        }
    }
}
