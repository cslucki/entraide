<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\BulkEmailSendRecipient;
use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Email\RelancesCiblees;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * TASK-1925 R2 — l'envoi des relances, sur le circuit de la newsletter :
 * destinataires figes a la creation, lots de 50, ecran de progression,
 * historique. Un membre qui a fait l'etape entre-temps ne recoit rien.
 */
class TASK1925EnvoiRelancesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'Org Alpha']);
        $this->superadmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true, 'bio' => 'Admin', 'preferred_locale' => 'fr']);
        $this->demande($this->superadmin, 'Demande de l admin');
    }

    private function demande(User $user, string $titre): void
    {
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $this->org->id, 'user_id' => $user->id, 'title' => $titre,
        ]));
    }

    /** @return array<string, mixed> */
    private function formulaire(array $plus = []): array
    {
        return $plus + [
            'public' => RelancesCiblees::SANS_DEMANDE,
            'scope' => 'selection',
            'organization_ids' => [$this->org->id],
            'show_requests' => '0',
            'show_offers' => '0',
        ];
    }

    public function test_envoyer_suivre_et_ne_pas_relancer_celui_qui_a_fait_l_etape_entre_temps(): void
    {
        $camille = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Camille', 'preferred_locale' => 'fr']);
        $jordan = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Jordan', 'preferred_locale' => 'en']);
        $presse = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Presse']);
        User::factory()->create(['organization_id' => $this->org->id, 'login_blocked_at' => now()]);

        $reponse = $this->actingAs($this->superadmin)->post(route('admin.relances.store'), $this->formulaire());

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();
        $reponse->assertRedirect(route('admin.relances.show', $send));
        $this->assertSame(RelancesCiblees::SANS_DEMANDE, $send->member_filter);
        $this->assertSame('relance_demande_aide', $send->system_template_slug);
        $this->assertSame(3, $send->total_recipients, 'Camille, Jordan, Presse ; ni l admin (sa demande) ni le bloque.');
        $this->assertSame([$this->org->id], $send->organizations->pluck('id')->all());
        $this->assertSame(['show_requests' => false, 'show_offers' => false, 'excluded_loop_ids' => []], $send->reminder_options);

        // Entre la creation et l'envoi, Presse fait sa demande : il n'est pas relance.
        $this->demande($presse, 'Ma premiere demande');

        $this->actingAs($this->superadmin)->get(route('admin.relances.show', $send))->assertOk()
            ->assertSee('data-admin-relances-progress', false)
            // TASK-1938 C1 — suivi commun qui ne s'arrete plus sur une erreur (`suivi-envoi`).
            ->assertSee('x-text="statut"', false)->assertSee('jetonPerime', false)->assertDontSee('Interrompu')
            ->assertSee('Sans demande d’aide');

        $etat = $this->actingAs($this->superadmin)->postJson(route('admin.relances.batch', $send))->assertOk()->json();
        $this->assertSame(2, $etat['sent']);
        $this->assertSame(1, $etat['skipped']);
        $this->assertTrue($etat['done']);
        $this->assertSame(BulkEmailSend::STATUS_COMPLETED, $send->fresh()->status);
        $this->assertSame(BulkEmailSendRecipient::STATUS_SKIPPED, $send->recipients()->where('user_id', $presse->id)->value('status'));

        $logs = EmailLog::query()->where('data->source', 'relance')->get()->keyBy('user_id');
        $this->assertCount(2, $logs);
        $this->assertSame('Camille, que souhaites-tu recevoir du collectif ?', $logs[$camille->id]->subject);
        $this->assertSame('Jordan, what would you like to receive from the community?', $logs[$jordan->id]->subject, 'Chaque membre recoit sa langue.');
        $this->assertSame(RelancesCiblees::SANS_DEMANDE, $logs[$camille->id]->data['public']);
        $this->assertSame($send->id, $logs[$camille->id]->data['bulk_email_send_id']);
        $this->assertStringNotContainsString('Demande de l admin', $logs[$camille->id]->body_html, 'Option decochee : email simple.');

        // Historique sur la page, et journal des emails.
        $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('data-admin-relances-history', false)
            ->assertSee(route('admin.relances.show', $send), false)
            ->assertSee('2 / 3 envoyés');
        $this->actingAs($this->superadmin)->get(route('admin.email-logs', ['source' => 'relance']))->assertOk()->assertSee('Relance ciblée');

        // Une relance ne se suit pas comme une newsletter, et inversement.
        $this->actingAs($this->superadmin)->get(route('admin.newsletter.show', $send))->assertNotFound();
    }

    public function test_les_options_sont_figees_avec_l_envoi(): void
    {
        // L'auteur fixe : la fabrique en creerait un par Boucle, sans Boucle lui-meme.
        $auteur = ['created_by' => $this->superadmin->id];
        $principale = Loop::factory()->create($auteur + ['organization_id' => $this->org->id]);
        $this->org->forceFill(['primary_loop_id' => $principale->id])->save();
        $jardin = Loop::factory()->create($auteur + ['organization_id' => $this->org->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Jardin partage']);
        $test = Loop::factory()->create($auteur + ['organization_id' => $this->org->id, 'visibility' => 'private', 'access_mode' => 'invitation', 'name' => 'Boucle de test']);
        LoopMember::factory()->create(['loop_id' => $jardin->id, 'user_id' => $this->superadmin->id]);
        $seul = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Seul']);

        $this->actingAs($this->superadmin)->post(route('admin.relances.store'), $this->formulaire([
            'public' => RelancesCiblees::SANS_BOUCLE,
            'excluded_loop_ids' => [$test->id],
        ]))->assertRedirect();

        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->firstOrFail();
        $this->assertSame([$test->id], $send->optionRelance('excluded_loop_ids'));
        $this->assertSame(1, $send->total_recipients);
        $this->actingAs($this->superadmin)->get(route('admin.relances.show', $send))->assertSee('Boucles exclues : Boucle de test');

        $this->actingAs($this->superadmin)->postJson(route('admin.relances.batch', $send))->assertOk();
        $corps = EmailLog::query()->where('data->source', 'relance')->where('user_id', $seul->id)->value('body_html');
        $this->assertStringContainsString('Jardin partage', $corps);
        $this->assertStringNotContainsString('Boucle de test', $corps, 'La Boucle exclue ne part pas.');

        // Demandes en cours cochees : la liste part avec l'email.
        $sansDemande = User::factory()->create(['organization_id' => $this->org->id]);
        $this->actingAs($this->superadmin)->post(route('admin.relances.store'), $this->formulaire(['show_requests' => '1']))->assertRedirect();
        $avecListe = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_RELANCE)->latest('created_at')->get()->firstWhere('member_filter', RelancesCiblees::SANS_DEMANDE);
        $this->assertTrue($avecListe->optionRelance('show_requests'));
        $this->assertSame([], $avecListe->optionRelance('excluded_loop_ids'), 'Les exclusions ne valent que pour la relance Boucles.');
        $this->actingAs($this->superadmin)->postJson(route('admin.relances.batch', $avecListe))->assertOk();
        $this->assertStringContainsString('Demande de l admin', EmailLog::query()->where('data->bulk_email_send_id', $avecListe->id)->where('user_id', $sansDemande->id)->value('body_html'));
    }

    public function test_un_public_de_relance_ne_passe_ni_par_envoi_emails_ni_sans_son_type(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('Unknown member_filter [no_request]. Allowed: all, no_presentation.'));

        $this->actingAs($this->superadmin)->post(route('admin.email-bulksending.store'), [
            'organization_id' => $this->org->id,
            'member_filter' => RelancesCiblees::SANS_DEMANDE,
            'content_source' => BulkEmailSend::CONTENT_SOURCE_CUSTOM,
            'subject' => 'Test',
            'content_format' => BulkEmailSend::CONTENT_FORMAT_PLAIN,
            'content_raw' => 'Bonjour',
        ])->assertSessionHasErrors('member_filter');
        $this->assertSame(0, BulkEmailSend::query()->count());

        BulkEmailSend::create([
            'member_filter' => RelancesCiblees::SANS_DEMANDE,
            'content_source' => BulkEmailSend::CONTENT_SOURCE_CUSTOM,
            'status' => BulkEmailSend::STATUS_DRAFT,
        ]);
    }

    public function test_une_relance_n_accepte_pas_le_public_tous(): void
    {
        $this->expectException(InvalidArgumentException::class);

        BulkEmailSend::create([
            'member_filter' => BulkEmailSend::MEMBER_FILTER_ALL,
            'content_source' => BulkEmailSend::CONTENT_SOURCE_RELANCE,
            'status' => BulkEmailSend::STATUS_DRAFT,
        ]);
    }

    public function test_la_page_propose_l_envoi_avec_confirmation(): void
    {
        $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('data-admin-relances-send', false)
            ->assertSee('data-admin-relances-send-button', false)
            ->assertSee('Confirmer l’envoi')
            ->assertSee(route('admin.relances.store'), false);

        $this->actingAs($this->superadmin)->post(route('admin.relances.store'), $this->formulaire(['public' => 'all']))
            ->assertSessionHasErrors('public');
        $this->assertSame(0, BulkEmailSend::query()->count());
    }
}
