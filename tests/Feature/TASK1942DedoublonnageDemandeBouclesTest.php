<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\LoopHelpRequestRelay;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\LoopNotificationPreference;
use App\Models\MemberNotification;
use App\Models\MemberNotificationDelivery;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\HelpRequestRelayService;
use App\Services\LoopMessageService;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmailDeliverer;
use App\Support\Notifications\NotificationPushText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1942 Q (demande Cyril, 09/12) — dedoublonnage : une demande d'aide
 * diffusee dans plusieurs Boucles ne produit, pour chaque membre, qu'UNE
 * notification, UN Push et UN email, qui disent qu'elle est dans plusieurs
 * Boucles. Vaut aussi quand un envoi attend la validation du proprietaire ou
 * d'un administrateur et part plus tard. Aucun nouveau modele d'email ni de
 * notification : la mention passe par la variable « nom de la Boucle ».
 */
class TASK1942DedoublonnageDemandeBouclesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Category $categorie;

    private User $marc;   // auteur ; proprietaire d'Alpha, Beta, Gamma ; simple membre de Delta

    private User $lea;    // membre d'Alpha, Beta, Gamma et Delta

    private User $nina;   // membre de Beta seulement

    private User $olivia; // proprietaire de Delta

    private User $paul;   // membre de Delta seulement

    private Loop $alpha;

    private Loop $beta;

    private Loop $gamma;

    private Loop $delta;

    protected function setUp(): void
    {
        parent::setUp();

        // Files simulees : chaque test declenche lui-meme la livraison qu'il
        // observe. Le test de la panne de diffusion les retablit.
        Queue::fake();
        app()->setLocale('fr');

        $this->org = Organization::factory()->create(['slug' => 'org-1942-q', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);

        foreach (['marc' => 'Marc', 'lea' => 'Lea', 'nina' => 'Nina', 'olivia' => 'Olivia', 'paul' => 'Paul'] as $propriete => $prenom) {
            $this->{$propriete} = User::factory()->complete()->create([
                'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => 'Recette', 'preferred_locale' => 'fr',
            ]);
        }

        $this->alpha = $this->boucle('Boucle Alpha', $this->marc, [$this->lea]);
        $this->beta = $this->boucle('Boucle Beta', $this->marc, [$this->lea, $this->nina]);
        $this->gamma = $this->boucle('Boucle Gamma', $this->marc, [$this->lea]);
        $this->delta = $this->boucle('Boucle Delta', $this->olivia, [$this->marc, $this->lea, $this->paul]);
    }

    private function boucle(string $nom, User $proprietaire, array $membres): Loop
    {
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => $nom, 'visibility' => 'public', 'created_by' => $proprietaire->id]);
        LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $proprietaire->id, 'role' => 'owner', 'organization_id' => $this->org->id]);
        foreach ($membres as $membre) {
            LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $membre->id, 'organization_id' => $this->org->id]);
        }

        return $boucle;
    }

    private function publier(string $titre, array $boucles): ServiceRequest
    {
        $this->actingAs($this->marc)->post(route('organization.requests.store', $this->org->slug), [
            'title' => $titre,
            'description' => str_repeat('Je cherche une relecture attentive et structurée avant le dépôt. ', 2),
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 10,
            'relay_loop_ids' => array_map(fn (Loop $b) => $b->id, $boucles),
        ])->assertSessionHasNoErrors();

        return ServiceRequest::withoutGlobalScopes()->where('title', $titre)->firstOrFail();
    }

    /** @return Collection<int, MemberNotification> */
    private function prevenu(User $personne): Collection
    {
        return MemberNotification::query()
            ->where('recipient_id', $personne->id)
            ->where('notification_key', NotificationCatalogue::LOOP_HELP_REQUEST_CREATED)
            ->orderBy('created_at')
            ->get();
    }

    private function projections(Loop $boucle): int
    {
        return LoopMessage::withoutGlobalScopes()->where('loop_id', $boucle->id)->where('type', 'help_request')->count();
    }

    private function livraisons(User $personne, string $canal): int
    {
        return MemberNotificationDelivery::query()
            ->whereIn('notification_id', $this->prevenu($personne)->modelKeys())
            ->forChannel($canal)
            ->count();
    }

    private function email(MemberNotification $notification): EmailLog
    {
        app(NotificationEmailDeliverer::class)->deliver((string) $notification->id);

        return EmailLog::query()->where('notification_id', $notification->id)->firstOrFail();
    }

    public function test_une_demande_dans_trois_boucles_ne_previent_chaque_membre_qu_une_fois(): void
    {
        $this->publier('Relire mon dossier Qualiopi', [$this->alpha, $this->beta, $this->gamma]);

        foreach ([$this->alpha, $this->beta, $this->gamma] as $boucle) {
            $this->assertSame(1, $this->projections($boucle), 'La demande est bien posee dans '.$boucle->name.'.');
        }

        // Lea partage les trois Boucles avec Marc : une notification, un email.
        $lea = $this->prevenu($this->lea);
        $this->assertCount(1, $lea);
        $this->assertSame((string) $this->alpha->id, (string) $lea->first()->object_id, 'La premiere Boucle atteinte porte la notification.');
        $this->assertSame(1, $this->livraisons($this->lea, NotificationCatalogue::CHANNEL_EMAIL));

        // Nina n'est que dans Beta : elle est prevenue par Beta, une fois.
        $nina = $this->prevenu($this->nina);
        $this->assertCount(1, $nina);
        $this->assertSame((string) $this->beta->id, (string) $nina->first()->object_id);

        $this->assertCount(0, $this->prevenu($this->marc), 'L auteur n est jamais prevenu de sa propre demande.');
    }

    public function test_l_email_le_push_et_le_centre_disent_que_la_demande_est_dans_plusieurs_boucles(): void
    {
        $this->publier('Relire mon dossier Qualiopi', [$this->alpha, $this->beta, $this->gamma]);

        $lea = $this->prevenu($this->lea)->first();
        $journal = $this->email($lea);
        $this->assertStringContainsString('Boucle Alpha et 2 autres', $journal->subject);
        $this->assertStringContainsString('<strong>Boucle Alpha et 2 autres</strong>', $journal->body_html);
        $this->assertStringContainsString('Relire mon dossier Qualiopi', $journal->body_html);

        $this->assertSame('Marc · Boucle Alpha et 2 autres', app(NotificationPushText::class)->pour($lea)['title']);

        $this->actingAs($this->lea)->get(route('organization.notifications.index', $this->org->slug))
            ->assertOk()
            ->assertSee('dans la Boucle « Boucle Alpha et 2 autres »', false);

        // Nina ne partage qu'une Boucle : rien ne change pour elle, et aucun
        // nom des Boucles dont elle n'est pas membre ne lui parvient.
        $nina = $this->prevenu($this->nina)->first();
        $journalNina = $this->email($nina);
        $this->assertStringContainsString('Boucle Beta', $journalNina->subject);
        foreach (['autre', 'Alpha', 'Gamma'] as $absent) {
            $this->assertStringNotContainsString($absent, $journalNina->subject.$journalNina->body_html);
        }
        $this->assertSame('Marc · Boucle Beta', app(NotificationPushText::class)->pour($nina)['title']);

        // En anglais, la meme regle, dans la meme variable.
        app()->setLocale('en');
        $this->assertSame('Marc · Boucle Alpha and 2 others', app(NotificationPushText::class)->pour($lea)['title']);
    }

    public function test_un_envoi_valide_plus_tard_ne_previent_pas_une_seconde_fois(): void
    {
        // Marc tient Beta (envoi direct) mais pas Delta (validation d'Olivia).
        $this->publier('Relire mon dossier Qualiopi', [$this->beta, $this->delta]);

        $this->assertSame(1, $this->projections($this->beta));
        $this->assertSame(0, $this->projections($this->delta));
        $this->assertCount(1, $this->prevenu($this->lea));
        $this->assertCount(0, $this->prevenu($this->paul));

        $relais = LoopHelpRequestRelay::where('loop_id', $this->delta->id)->firstOrFail();
        $this->actingAs($this->olivia)->post(route('organization.help-relays.approve', [$this->org->slug, $relais->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, $this->projections($this->delta), 'La validation pose bien la demande dans Delta.');

        // Lea etait deja prevenue par Beta : ni seconde notification, ni second email.
        $lea = $this->prevenu($this->lea);
        $this->assertCount(1, $lea);
        $this->assertSame((string) $this->beta->id, (string) $lea->first()->object_id);
        $this->assertSame(1, $this->livraisons($this->lea, NotificationCatalogue::CHANNEL_EMAIL));

        // Sa notification, relue apres la validation, compte desormais Delta.
        $this->actingAs($this->lea)->get(route('organization.notifications.index', $this->org->slug))
            ->assertOk()
            ->assertSee('dans la Boucle « Boucle Beta et 1 autre »', false);

        // Paul n'est que dans Delta : il est prevenu a la validation.
        $paul = $this->prevenu($this->paul);
        $this->assertCount(1, $paul);
        $this->assertSame((string) $this->delta->id, (string) $paul->first()->object_id);
    }

    public function test_une_boucle_en_sourdine_laisse_la_suivante_prevenir(): void
    {
        $sourdine = new LoopNotificationPreference(['collective_enabled' => false]);
        $sourdine->organization_id = (string) $this->org->id;
        $sourdine->loop_id = (string) $this->alpha->id;
        $sourdine->user_id = (string) $this->lea->id;
        $sourdine->save();

        $this->publier('Relire mon dossier Qualiopi', [$this->alpha, $this->beta]);

        $lea = $this->prevenu($this->lea);
        $this->assertCount(1, $lea);
        $this->assertSame((string) $this->beta->id, (string) $lea->first()->object_id, 'Alpha est coupee pour Lea : c est Beta qui la previent.');
    }

    public function test_une_boucle_ajoutee_apres_coup_ne_reprevient_pas(): void
    {
        $demande = $this->publier('Relire mon dossier Qualiopi', [$this->alpha]);
        $this->assertCount(1, $this->prevenu($this->lea));

        // Depuis la modification de la demande : diffusion sans email dans Beta.
        $envoi = app(HelpRequestRelayService::class)->envoyer($demande, $this->marc, collect([$this->beta]), sansEmail: true);

        $this->assertCount(1, $envoi['envoyees']);
        $this->assertCount(1, $this->prevenu($this->lea), 'Lea connait deja cette demande par Alpha.');
        $this->assertCount(1, $this->prevenu($this->nina), 'Nina la decouvre par Beta.');
        $this->assertSame(0, $this->livraisons($this->nina, NotificationCatalogue::CHANNEL_EMAIL), 'Diffusion apres coup : sans email (TASK-1935).');
    }

    public function test_deux_demandes_distinctes_previennent_chacune_et_une_demande_native_n_est_pas_concernee(): void
    {
        $this->publier('Relire mon dossier Qualiopi', [$this->alpha, $this->beta]);
        $this->publier('Trouver une salle pour vendredi', [$this->alpha, $this->beta]);

        $this->assertCount(2, $this->prevenu($this->lea), 'Une notification par DEMANDE, pas une pour toutes.');

        // Une demande ecrite directement dans une Boucle n'est liee a aucune autre.
        foreach ([$this->alpha, $this->beta] as $boucle) {
            app(LoopMessageService::class)->sendHelpRequestMessage($boucle, $this->marc, 'Un coup de main ?', 'Relecture', 'Une relecture', 'Cette semaine', 'relecture');
        }

        $this->assertCount(4, $this->prevenu($this->lea));
    }

    /**
     * Trouve en recette (09/12) : sans serveur de diffusion temps reel, publier
     * dans deux Boucles rendait une erreur 500. Sous le pilote `sync`, la
     * diffusion part au commit de chaque message et leve si le serveur est
     * injoignable. La demande est alors DEJA posee : l'envoi continue, et les
     * membres sont prevenus.
     */
    public function test_une_panne_de_diffusion_temps_reel_n_empeche_ni_l_envoi_ni_les_notifications(): void
    {
        // Les vraies files : la diffusion doit reellement partir au commit.
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        config()->set('queue.default', 'sync');
        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'test-key');
        config()->set('broadcasting.connections.reverb.secret', 'test-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'test-app');
        config()->set('broadcasting.connections.reverb.options.host', '127.0.0.1');
        config()->set('broadcasting.connections.reverb.options.port', 1);
        config()->set('broadcasting.connections.reverb.options.scheme', 'http');
        config()->set('broadcasting.connections.reverb.options.useTLS', false);
        config()->set('broadcasting.connections.reverb.client_options', ['timeout' => 1, 'connect_timeout' => 1]);

        $pannes = 0;
        Log::listen(function ($evenement) use (&$pannes) {
            if (str_contains((string) $evenement->message, 'TASK-1942 diffusion temps reel en echec')) {
                $pannes++;
            }
        });

        $this->actingAs($this->marc)->post(route('organization.requests.store', $this->org->slug), [
            'title' => 'Relire mon dossier Qualiopi',
            'description' => str_repeat('Je cherche une relecture attentive et structurée avant le dépôt. ', 2),
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 10,
            'relay_loop_ids' => [$this->alpha->id, $this->beta->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, $pannes, 'Le test doit reellement passer par la panne, une fois par Boucle.');
        $this->assertSame(1, $this->projections($this->alpha));
        $this->assertSame(1, $this->projections($this->beta));
        $this->assertCount(1, $this->prevenu($this->lea));
        $this->assertCount(1, $this->prevenu($this->nina), 'Les membres de la seconde Boucle sont prevenus malgre la panne.');
        $this->assertSame(1, EmailLog::query()->whereIn('notification_id', $this->prevenu($this->lea)->modelKeys())->count());
    }

    public function test_l_echec_d_une_boucle_ne_defait_pas_les_autres(): void
    {
        $demande = $this->publier('Relire mon dossier Qualiopi', []);
        $this->gamma->update(['status' => 'archived']);

        $envoi = app(HelpRequestRelayService::class)->envoyer($demande, $this->marc, collect([$this->alpha, $this->gamma->fresh(), $this->beta]));

        $this->assertCount(2, $envoi['envoyees']);
        $this->assertCount(1, $envoi['echecs']);
        $this->assertSame(1, $this->projections($this->alpha));
        $this->assertSame(0, $this->projections($this->gamma));
        $this->assertSame(1, $this->projections($this->beta));
        $this->assertCount(1, $this->prevenu($this->lea));
        $this->assertCount(1, $this->prevenu($this->nina));
    }
}
