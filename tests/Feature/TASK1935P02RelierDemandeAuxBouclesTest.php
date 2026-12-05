<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopHelpRequestRelay;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\MemberNotificationDelivery;
use App\Models\Message;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Services\HelpRequestRelayService;
use App\Services\LoopMessageService;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * TASK-1935 P2 (demande Cyril, 05/12) — depuis la MODIFICATION de sa demande, l'aidé peut la
 * relier à une ou plusieurs boucles : elle y est diffusée, sans email — « juste un push PWA +
 * notification App ».
 */
class TASK1935P02RelierDemandeAuxBouclesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private User $voisin;

    private Loop $laMienne;

    private Loop $celleDUnAutre;

    private Loop $etrangere;

    private Category $categorie;

    private ServiceRequest $demande;

    private const DESCRIPTION = 'Une description suffisamment longue pour passer la règle de validation du formulaire de demande, sans rien dire de plus.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p2', 'is_active' => true, 'is_public' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();

        $this->aide = $this->membre('Cyril');
        $this->voisin = $this->membre('Voisin');
        $proprietaire = $this->membre('Proprio');

        // Une boucle que l'aidé TIENT (envoi direct), une dont il est simple membre (envoi après
        // validation), une où il n'est pas.
        $this->laMienne = $this->boucle('La mienne', $this->aide, [$this->voisin]);
        $this->celleDUnAutre = $this->boucle('Celle d un autre', $proprietaire, [$this->aide, $this->voisin]);
        $this->etrangere = $this->boucle('Etrangere', $proprietaire, []);

        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'category_id' => $this->categorie->id,
            'status' => 'open', 'title' => 'Témoignages pour la newsletter', 'description' => self::DESCRIPTION,
            'delivery_mode' => 'remote', 'budget_min' => 30, 'budget_max' => 60, 'deadline' => null, 'skill_id' => null,
        ]);
    }

    private function membre(string $prenom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => 'Test',
            'email_verified_at' => now(), 'approved_at' => now(),
        ]);
    }

    /** @param  list<User>  $membres */
    private function boucle(string $nom, User $proprietaire, array $membres): Loop
    {
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $proprietaire->id, 'status' => 'active', 'name' => $nom]);
        foreach (array_merge([$proprietaire], $membres) as $personne) {
            LoopMember::create([
                'loop_id' => $boucle->id, 'user_id' => $personne->id, 'organization_id' => $this->org->id,
                'role' => $personne->is($proprietaire) ? 'owner' : 'member', 'status' => 'active', 'joined_at' => now(),
            ]);
        }

        return $boucle;
    }

    /** @param  list<string>  $boucles */
    private function modifier(array $boucles, array $changements = [])
    {
        return $this->actingAs($this->aide)->put(route('organization.requests.update', [$this->org->slug, $this->demande]), array_merge([
            'title' => $this->demande->title,
            'description' => self::DESCRIPTION,
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 30,
            'budget_max' => 60,
            'relay_loop_ids' => $boucles,
        ], $changements));
    }

    private function messagesDansLaBoucle(Loop $boucle): int
    {
        return LoopMessage::query()->withoutGlobalScopes()->where('loop_id', $boucle->id)->where('type', 'help_request')
            ->get()->filter(fn (LoopMessage $m) => ($m->metadata['service_request_id'] ?? null) === $this->demande->id)->count();
    }

    /** @return list<string> les canaux planifiés pour la notification de demande reçue par cette personne */
    private function canauxPlanifies(User $destinataire): array
    {
        $notification = MemberNotification::query()
            ->where('notification_key', NotificationCatalogue::LOOP_HELP_REQUEST_CREATED)
            ->where('recipient_id', $destinataire->id)
            ->latest('created_at')->first();
        $this->assertNotNull($notification, 'la notification dans l\'application doit exister');

        return MemberNotificationDelivery::query()->where('notification_id', $notification->id)->pluck('channel')->sort()->values()->all();
    }

    public function test_le_formulaire_de_modification_propose_les_boucles_dont_l_aide_est_membre(): void
    {
        $html = $this->actingAs($this->aide)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertOk()->getContent();

        $this->assertStringContainsString('data-relay-loops', $html);
        $this->assertStringContainsString('name="relay_loop_ids[]" value="'.$this->laMienne->id.'"', $html);
        $this->assertStringContainsString('name="relay_loop_ids[]" value="'.$this->celleDUnAutre->id.'"', $html);
        $this->assertStringNotContainsString($this->etrangere->id, $html);
        // La boucle d'un autre : l'envoi attendra sa validation, et le formulaire le dit.
        $this->assertSame(1, substr_count($html, 'data-relay-loop-approval'));
        $this->assertStringContainsString(e(__('requests.edit.relay_help')), $html);
    }

    public function test_relier_a_une_boucle_que_je_tiens_y_diffuse_la_demande_sans_email(): void
    {
        // Témoin : la MÊME diffusion faite à la création planifie un email.
        app(LoopMessageService::class)->sendServiceRequestProjection($this->laMienne, $this->aide, $this->demande);
        $canauxCreation = $this->canauxPlanifies($this->voisin);
        $this->assertContains(NotificationCatalogue::CHANNEL_EMAIL, $canauxCreation, 'témoin : à la création, l\'email est planifié');
        LoopMessage::query()->withoutGlobalScopes()->where('loop_id', $this->laMienne->id)->delete();
        MemberNotification::query()->delete();

        $this->modifier([(string) $this->laMienne->id])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, $this->messagesDansLaBoucle($this->laMienne), 'la demande est diffusée dans la boucle');
        $canaux = $this->canauxPlanifies($this->voisin);
        $this->assertNotContains(NotificationCatalogue::CHANNEL_EMAIL, $canaux, 'aucun email');
        // Rien d'autre n'a été retiré : mêmes canaux qu'à la création, l'email en moins.
        $this->assertSame(array_values(array_diff($canauxCreation, [NotificationCatalogue::CHANNEL_EMAIL])), $canaux);
        $this->assertStringContainsString('La mienne', (string) session('success'));
    }

    public function test_la_boucle_deja_reliee_est_verrouillee_et_n_est_jamais_renvoyee(): void
    {
        $this->modifier([(string) $this->laMienne->id])->assertSessionHasNoErrors();
        // Un champ forgé qui la renvoie : rien ne part une seconde fois.
        $this->modifier([(string) $this->laMienne->id])->assertSessionHasNoErrors();

        $this->assertSame(1, $this->messagesDansLaBoucle($this->laMienne));

        $html = $this->actingAs($this->aide)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertOk()->getContent();
        $this->assertStringContainsString('data-relay-loop-state="diffusee"', $html);
        $this->assertStringNotContainsString('name="relay_loop_ids[]" value="'.$this->laMienne->id.'"', $html);
        $this->assertStringContainsString(e(__('requests.edit.relay_already')), $html);
    }

    public function test_dans_la_boucle_d_un_autre_l_envoi_attend_la_validation_et_reste_sans_email(): void
    {
        $this->modifier([(string) $this->celleDUnAutre->id])->assertSessionHasNoErrors();

        $relais = LoopHelpRequestRelay::query()->where('service_request_id', $this->demande->id)->firstOrFail();
        $this->assertSame(LoopHelpRequestRelay::STATUS_PENDING, $relais->status);
        $this->assertTrue($relais->without_email, 'la consigne « sans email » attend avec le relais');
        $this->assertSame(0, $this->messagesDansLaBoucle($this->celleDUnAutre), 'rien n\'est diffusé avant la validation');

        $proprietaire = $this->celleDUnAutre->owners()->with('user')->first()->user;
        app(HelpRequestRelayService::class)->valider($relais, $proprietaire);

        $this->assertSame(1, $this->messagesDansLaBoucle($this->celleDUnAutre));
        $this->assertNotContains(NotificationCatalogue::CHANNEL_EMAIL, $this->canauxPlanifies($this->voisin));

        $html = $this->actingAs($this->aide)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertOk()->getContent();
        $this->assertStringContainsString('data-relay-loop-state="diffusee"', $html);
    }

    public function test_une_boucle_dont_je_ne_suis_pas_membre_est_refusee_et_rien_n_est_ecrit(): void
    {
        $this->modifier([(string) $this->etrangere->id], ['title' => 'Un titre qui ne doit pas passer'])
            ->assertSessionHasErrors('relay_loop_ids');

        $this->assertSame('Témoignages pour la newsletter', $this->demande->fresh()->title);
        $this->assertSame(0, $this->messagesDansLaBoucle($this->etrangere));
    }

    public function test_relier_une_boucle_sans_rien_changer_d_autre_ne_previent_pas_les_aidants(): void
    {
        $echange = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->aide->id, 'seller_id' => $this->voisin->id,
            'request_id' => $this->demande->id, 'service_id' => null, 'status' => 'accepted', 'points_proposed' => 30,
        ]);

        $this->modifier([(string) $this->laMienne->id])->assertSessionHasNoErrors();

        $this->assertSame(0, Message::where('transaction_id', $echange->id)->where('type', 'system')->count());
        $this->assertSame(1, $this->messagesDansLaBoucle($this->laMienne));
    }
}
