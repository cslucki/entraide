<?php

namespace Tests\Feature;

use App\Jobs\GenerateAiAgentResponse;
use App\Livewire\LoopChat;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Services\Loops\LoopMessageForwarder;
use App\Services\Loops\LoopMessageForwardRefused;
use App\Services\LoopService;
use App\Support\Loops\PostableLoops;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1910 C1 — transferer un message de Boucle vers d'autres Boucles.
 *
 * Arbitrages Cyril (28/11/2026) : « Message transfere » seul, messages
 * humains seulement, l'agent IA ignore un transfert, 5 Boucles au plus.
 */
class TASK1910ForwardLoopMessageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $alice;

    private User $bob;

    private Loop $source;

    private Loop $cibleA;

    private Loop $cibleB;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1910']);
        $this->alice = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice', 'name' => 'Martin']);
        $this->bob = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Bob', 'name' => 'Durand']);

        app()->instance('current_organization', $this->org);

        $service = new LoopService;
        $this->source = $service->createLoop($this->alice, 'Boucle source');
        $service->addMemberByUserId($this->source, $this->bob->id);

        // Bob transfere ; il est membre des deux cibles. Alice aussi : elle y
        // recevrait une notification si la mention etait reinterpretee.
        $this->cibleA = $service->createLoop($this->bob, 'Cible A');
        $service->addMemberByUserId($this->cibleA, $this->alice->id);
        $this->cibleB = $service->createLoop($this->bob, 'Cible B');
        $service->addMemberByUserId($this->cibleB, $this->alice->id);
    }

    private function nom(User $u): string
    {
        return $u->fresh()->publicDisplayName();
    }

    /** Un message d'Alice, envoye par le vrai composeur, qui mentionne Bob et `@tous`. */
    private function messageAvecMentions(): LoopMessage
    {
        Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->source])
            ->set('body', 'Bonjour @'.$this->nom($this->bob).' et @tous, voici le compte rendu.')
            ->set('mentionsSelectionnees', [$this->bob->id])
            ->call('sendMessage')
            ->assertHasNoErrors();

        return LoopMessage::where('loop_id', $this->source->id)->where('type', 'user')->latest('created_at')->firstOrFail();
    }

    private function transferer(LoopMessage $message, array $cibles, ?User $par = null): Collection
    {
        return app(LoopMessageForwarder::class)->forward($this->source, $message, $par ?? $this->bob, $cibles);
    }

    private function refus(callable $appel): string
    {
        try {
            $appel();
        } catch (LoopMessageForwardRefused $refus) {
            return $refus->reason;
        }

        $this->fail('Le transfert aurait du etre refuse.');
    }

    private function notificationsDeMention(): int
    {
        return MemberNotification::where('notification_key', NotificationCatalogue::LOOP_MENTION_CREATED)->count();
    }

    public function test_une_copie_par_boucle_publiee_par_celui_qui_transfere_sans_toucher_l_original(): void
    {
        Storage::disk('public')->put('message-images/'.$this->org->id.'/loop-messages/photo.webp', 'IMG');
        $original = app(LoopMessageService::class)->sendUserMessage(
            $this->source, $this->alice, 'Le compte rendu', ['url_preview' => ['url' => 'https://exemple.test']], null,
            'message-images/'.$this->org->id.'/loop-messages/photo.webp',
        );
        $avant = $original->fresh()->toArray();

        $copies = $this->transferer($original, [$this->cibleA->id, $this->cibleB->id]);

        $this->assertCount(2, $copies);
        $this->assertEqualsCanonicalizing([$this->cibleA->id, $this->cibleB->id], $copies->pluck('loop_id')->all());

        foreach ($copies as $copie) {
            $copie->refresh();
            $this->assertSame('Le compte rendu', $copie->body);
            $this->assertSame($this->bob->id, $copie->sender_id, 'l expediteur affiche est celui qui transfere');
            $this->assertSame('user', $copie->type);
            $this->assertTrue($copie->isForwarded());
            $this->assertSame([
                'from_message_id' => $original->id,
                'from_loop_id' => $this->source->id,
                'original_sender_id' => $this->alice->id,
            ], $copie->metadata['forwarded']);
            $this->assertSame(['url' => 'https://exemple.test'], $copie->metadata['url_preview']);
            $this->assertNotSame($original->image_path, $copie->image_path, 'chaque copie a son fichier');
            Storage::disk('public')->assertExists($copie->image_path);
            $this->assertFalse($copie->isEditableBy($this->bob), 'la mention « transfere » doit rester vraie');
        }

        $this->assertSame($avant, $original->fresh()->toArray(), 'l original est intact');
    }

    /**
     * Le test demande par Cyril : un transfert ne declenche AUCUNE
     * notification de mention, ni nominative ni `@tous`, et les mentions ne
     * redeviennent pas des references (pas de mise en valeur, pas de lien).
     */
    public function test_un_transfert_ne_declenche_aucune_notification_de_mention(): void
    {
        $original = $this->messageAvecMentions();

        // Garde de la precondition : le message d'origine A BIEN notifie (sinon
        // ce test passerait pour une mauvaise raison).
        $this->assertTrue($original->metadata['mention_all'] ?? false);
        $avant = $this->notificationsDeMention();
        $this->assertGreaterThan(0, $avant);

        Notification::fake();
        Mail::fake();

        $copies = $this->transferer($original, [$this->cibleA->id]);

        $this->assertSame($avant, $this->notificationsDeMention(), 'aucune nouvelle notification de mention');
        Notification::assertNothingSent();
        Mail::assertNothingQueued();
        Mail::assertNothingSent();

        $copie = $copies->first()->fresh();
        $this->assertArrayNotHasKey('mentions', $copie->metadata);
        $this->assertArrayNotHasKey('mention_all', $copie->metadata);
        $this->assertStringContainsString('@'.$this->nom($this->bob), $copie->body, 'la mention reste lisible');

        Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->cibleA])
            ->assertSee(__('messages.forwarded'))
            ->assertSee('@'.$this->nom($this->bob))
            ->assertDontSeeHtml('data-mention-user-id="'.$this->bob->id.'"');
    }

    public function test_seules_les_boucles_ou_l_on_peut_publier_sont_proposees_et_acceptees(): void
    {
        $service = new LoopService;
        $sansBob = $service->createLoop($this->alice, 'Sans Bob');
        $archivee = $service->createLoop($this->bob, 'Archivee');
        $archivee->forceFill(['status' => 'archived'])->save();
        $autreOrg = Organization::factory()->create(['is_active' => true, 'slug' => 'ailleurs-1910']);
        $proprietaireAilleurs = User::factory()->complete()->create(['organization_id' => $autreOrg->id]);
        $etrangere = $service->createLoop($proprietaireAilleurs, 'Ailleurs');
        // Etat hostile force en base : Bob « membre » d'une Boucle d'une autre
        // organisation. Seule la frontiere d'organisation doit le refuser.
        LoopMember::create(['loop_id' => $etrangere->id, 'user_id' => $this->bob->id, 'role' => 'member', 'status' => 'active', 'joined_at' => now(), 'organization_id' => $autreOrg->id]);

        $cibles = Livewire::actingAs($this->bob)
            ->test(LoopChat::class, ['loop' => $this->source])
            ->instance()
            ->forwardTargets(app(PostableLoops::class));

        $this->assertEqualsCanonicalizing([$this->cibleA->id, $this->cibleB->id], array_column($cibles, 'id'),
            'ni la Boucle source, ni une Boucle sans appartenance, archivee ou d une autre organisation');

        $message = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');

        foreach ([$sansBob, $archivee, $etrangere, $this->source] as $interdite) {
            $this->assertSame(LoopMessageForwardRefused::NOT_ALLOWED,
                $this->refus(fn () => $this->transferer($message, [$this->cibleA->id, $interdite->id])));
        }

        $this->assertSame(0, LoopMessage::whereIn('loop_id', [$this->cibleA->id, $sansBob->id, $archivee->id, $etrangere->id])->count(),
            'tout ou rien : la cible valide n a rien recu non plus');
    }

    public function test_cinq_boucles_au_plus_et_au_moins_une(): void
    {
        $message = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');
        $service = new LoopService;
        $six = collect(range(1, 6))->map(fn ($i) => $service->createLoop($this->bob, 'Cible '.$i)->id)->all();

        $this->assertSame(LoopMessageForwardRefused::TOO_MANY, $this->refus(fn () => $this->transferer($message, $six)));
        $this->assertSame(LoopMessageForwardRefused::NONE_SELECTED, $this->refus(fn () => $this->transferer($message, [])));
        $this->assertCount(5, $this->transferer($message, array_slice($six, 0, 5)));
    }

    public function test_un_double_envoi_est_refuse(): void
    {
        $message = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');

        $this->transferer($message, [$this->cibleA->id]);

        $this->assertSame(LoopMessageForwardRefused::DUPLICATE,
            $this->refus(fn () => $this->transferer($message, [$this->cibleA->id])));
        $this->assertSame(1, LoopMessage::where('loop_id', $this->cibleA->id)->count());
    }

    public function test_seuls_les_messages_humains_visibles_se_transferent_et_par_un_membre(): void
    {
        $humain = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');
        $ia = LoopMessage::create([
            'loop_id' => $this->source->id, 'organization_id' => $this->org->id,
            'sender_id' => null, 'type' => 'ai', 'body' => 'Reponse IA',
        ]);
        $supprime = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Efface');
        $supprime->forceFill(['deleted_at' => now()])->save();
        $intrus = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->assertSame(LoopMessageForwardRefused::NOT_ALLOWED, $this->refus(fn () => $this->transferer($ia, [$this->cibleA->id])));
        $this->assertSame(LoopMessageForwardRefused::NOT_ALLOWED, $this->refus(fn () => $this->transferer($supprime, [$this->cibleA->id])));
        $this->assertSame(LoopMessageForwardRefused::NOT_ALLOWED, $this->refus(fn () => $this->transferer($humain, [$this->cibleA->id], $intrus)),
            'un non-membre de la Boucle source ne transfere rien');
    }

    public function test_l_agent_ia_ne_repond_pas_a_un_transfert(): void
    {
        $this->cibleA->forceFill(['type' => 'ai_agent'])->save();
        $message = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');
        Queue::fake();

        // Controle : un message ORDINAIRE dans cette Boucle declenche bien l'agent.
        app(LoopMessageService::class)->sendUserMessage($this->cibleA->fresh(), $this->bob, 'Question');
        Queue::assertPushed(GenerateAiAgentResponse::class, 1);

        $this->transferer($message, [$this->cibleA->id]);

        Queue::assertPushed(GenerateAiAgentResponse::class, 1);
    }

    public function test_le_chatloop_transfere_et_confirme(): void
    {
        $message = app(LoopMessageService::class)->sendUserMessage($this->source, $this->alice, 'Texte');

        $composant = Livewire::actingAs($this->bob)->test(LoopChat::class, ['loop' => $this->source]);
        $composant->assertSeeHtml('data-action="forward"')->assertSee(__('loops.forward_title'));

        $reponse = $composant->instance()->forwardMessage($message->id, [$this->cibleA->id, $this->cibleB->id], app(LoopMessageForwarder::class));

        $this->assertTrue($reponse['ok']);
        $this->assertSame(2, $reponse['count']);
        $this->assertSame(trans_choice('loops.forward_done', 2, ['count' => 2]), $reponse['message']);
    }
}
