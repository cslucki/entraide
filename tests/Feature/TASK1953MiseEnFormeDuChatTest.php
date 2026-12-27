<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Livewire\MessageThread;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Services\LoopService;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1953 — la mise en forme du composer (Boucles, messagerie privée).
 *
 * L'éditeur vit dans le navigateur ; ce qui se garde ici est ce que le serveur
 * en fait : où l'option existe, ce qui s'affiche, ce qui est notifié.
 */
class TASK1953MiseEnFormeDuChatTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;

    private User $bob;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create(['is_active' => true]);
        app()->instance('current_organization', $org);

        $this->alice = User::factory()->complete()->create(['organization_id' => $org->id, 'first_name' => 'Alice', 'name' => 'Martin']);
        $this->bob = User::factory()->complete()->create(['organization_id' => $org->id, 'first_name' => 'Jean_Paul', 'name' => 'Du_rand']);

        $service = new LoopService;
        $this->boucle = $service->createLoop($this->alice, 'Boucle de mise en forme');
        $service->addMemberByUserId($this->boucle, $this->bob->id);
    }

    private function publier(string $corps): Testable
    {
        LoopMessage::factory()->create([
            'loop_id' => $this->boucle->id,
            'organization_id' => $this->boucle->organization_id,
            'sender_id' => $this->bob->id,
            'body' => $corps,
        ]);

        return Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle]);
    }

    private function conversation(): Transaction
    {
        return Transaction::factory()->create([
            'organization_id' => $this->boucle->organization_id,
            'buyer_id' => $this->alice->id,
            'seller_id' => $this->bob->id,
            // Une discussion directe : ni service, ni demande, ni points.
            'service_id' => null,
            'request_id' => null,
            'points_proposed' => 0,
        ]);
    }

    public function test_les_boucles_et_la_messagerie_ont_le_bouton_aa(): void
    {
        Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle])
            ->assertSeeHtml('data-composer-aa')
            ->assertSeeHtml('data-composer-plein')
            ->assertSeeHtml('data-variante="chat"');

        Livewire::actingAs($this->alice)->test(MessageThread::class, ['transaction' => $this->conversation()])
            ->assertSeeHtml('data-composer-aa')
            ->assertSeeHtml('data-composer-plein')
            ->assertSeeHtml('data-variante="chat"');
    }

    /** Le chat de l'agent IA partage le composer sans demander l'option. */
    public function test_sans_l_option_le_composer_ne_porte_aucune_trace_de_l_editeur(): void
    {
        $this->assertStringNotContainsString('mise-en-forme', file_get_contents(resource_path('views/livewire/ai-agent-chat.blade.php')));

        $rendu = Blade::render('<x-conversation.composer model="question" />');

        foreach (['data-composer-aa', 'data-tiptap', 'data-editeur', 'data-adresse', 'data-composer-plein', 'bpMiseEnFormeDuChat', 'riche'] as $trace) {
            $this->assertStringNotContainsString($trace, $rendu);
        }
    }

    public function test_un_message_mis_en_forme_s_affiche_dans_la_bulle(): void
    {
        $this->publier("## Atelier\n\nOn se voit **jeudi**\n\n1. relire\n2. valider")
            ->assertSeeHtml('<h2>Atelier</h2>')
            ->assertSeeHtml('<strong>jeudi</strong>')
            ->assertSeeHtml('<li>relire</li>');
    }

    public function test_un_ancien_message_en_texte_brut_garde_ses_lignes(): void
    {
        $this->publier("Bonjour,\nça va ? 5 * 3 = 15\n\nÀ bientôt")
            ->assertSeeHtml("<p>Bonjour,<br />\nça va ? 5 * 3 = 15</p>")
            ->assertSeeHtml('<p>À bientôt</p>');
    }

    public function test_le_html_est_neutralise_et_seul_youtube_donne_un_lecteur(): void
    {
        $composant = $this->publier(implode("\n\n", [
            '<script>alert(1)</script>',
            '<iframe src="https://mechant.test"></iframe>',
            '[piège](javascript:alert(1))',
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]));

        $composant->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertDontSeeHtml('<iframe src="https://mechant.test"')
            ->assertDontSeeHtml('href="javascript:')
            ->assertSeeHtml('<iframe src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"');
    }

    public function test_une_mention_avec_tiret_bas_dans_un_message_mis_en_forme_est_notifiee(): void
    {
        $nom = $this->bob->fresh()->publicDisplayName();
        $this->assertStringContainsString('_', $nom);

        Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('body', "## Atelier\n\n- **@{$nom}** relit")
            ->set('mentionsSelectionnees', [$this->bob->id])
            ->call('sendMessage')
            ->assertHasNoErrors();

        $this->assertSame([$this->bob->id], MemberNotification::query()
            ->where('notification_key', NotificationCatalogue::LOOP_MENTION_CREATED)
            ->pluck('recipient_id')->all());
    }

    public function test_la_reponse_citee_ne_montre_pas_les_marques(): void
    {
        $composant = $this->publier("## Atelier\n\n**jeudi**");
        $message = LoopMessage::where('loop_id', $this->boucle->id)->where('sender_id', $this->bob->id)->sole();

        $composant->call('replyTo', $message->id)->assertSet('replyingTo.body', 'Atelier jeudi');

        $transaction = $this->conversation();
        $prive = Message::factory()->create([
            'transaction_id' => $transaction->id,
            'organization_id' => $transaction->organization_id,
            'sender_id' => $this->bob->id,
            'body' => 'voir **[ici](https://example.com)**',
        ]);

        Livewire::actingAs($this->alice)->test(MessageThread::class, ['transaction' => $transaction])
            ->call('replyTo', $prive->id)
            ->assertSet('replyingTo.body', 'voir ici');
    }

    /** Cyril, 27/12 : « que le message revienne dans le chatcomposer, comme fait WhatsApp ». */
    public function test_modifier_un_message_se_fait_dans_le_composer(): void
    {
        foreach ($this->ecransAvecUnMessage('**gras**') as [$composant, $message, $champ]) {
            $composant->assertDontSeeHtml('data-composer-bandeau-edition')
                ->set($champ, 'mon brouillon')
                ->call('editMessage', $message->id)
                ->assertSeeHtml('data-composer-bandeau-edition')
                ->assertSeeHtml('data-en-modification')
                ->assertSet($champ, '**gras**')
                ->assertDispatched('composer-edition', ouverte: true)
                ->set($champ, "## Titre\n\n1. **un**")
                ->call('sendMessage')
                ->assertHasNoErrors()
                ->assertSet($champ, 'mon brouillon')
                ->assertDispatched('composer-edition', ouverte: false)
                ->assertDontSeeHtml('data-composer-bandeau-edition')
                ->assertSeeHtml('<li><strong>un</strong></li>');

            $this->assertSame("## Titre\n\n1. **un**", $message->fresh()->body);
            $this->assertNotNull($message->fresh()->edited_at);
            $this->assertSame(1, $message::query()->where('sender_id', $this->alice->id)->count(), 'modifier n\'envoie pas un second message');
        }
    }

    public function test_annuler_rend_le_brouillon_meme_apres_deux_modifications(): void
    {
        foreach ($this->ecransAvecUnMessage('un') as [$composant, $message, $champ]) {
            $autre = $message->replicate()->fill(['body' => 'deux']);
            $autre->save();

            $composant->set($champ, 'mon brouillon')
                ->call('editMessage', $message->id)
                ->call('editMessage', $autre->id)
                ->assertSet($champ, 'deux')
                ->call('cancelEdit')
                ->assertSet($champ, 'mon brouillon')
                ->assertSet('editingMessageId', null);

            $this->assertSame('un', $message->fresh()->body);
        }
    }

    public function test_une_modification_videe_est_refusee_et_reste_ouverte(): void
    {
        foreach ($this->ecransAvecUnMessage('un') as [$composant, $message, $champ]) {
            $composant->call('editMessage', $message->id)
                ->set($champ, '  ')
                ->call('sendMessage')
                ->assertHasErrors('editingBody')
                ->assertSet('editingMessageId', $message->id);

            $this->assertSame('un', $message->fresh()->body);
        }
    }

    /** @return list<array{Testable, Message|LoopMessage, string}> */
    private function ecransAvecUnMessage(string $corps): array
    {
        $transaction = $this->conversation();
        $commun = ['organization_id' => $transaction->organization_id, 'sender_id' => $this->alice->id, 'body' => $corps];
        $prive = Message::factory()->create($commun + ['transaction_id' => $transaction->id]);
        $public = LoopMessage::factory()->create($commun + ['loop_id' => $this->boucle->id]);

        return [
            [Livewire::actingAs($this->alice)->test(MessageThread::class, ['transaction' => $transaction]), $prive, 'newMessage'],
            [Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle]), $public, 'body'],
        ];
    }
}
