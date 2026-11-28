<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Livewire\MessageThread;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1910 C2 — jusqu'a 4 images dans UN message (ChatLoop et Messagerie).
 */
class TASK1910MultipleImagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $alice;

    private User $bob;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1910-c2']);
        $this->alice = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->bob = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        app()->instance('current_organization', $this->org);

        $this->boucle = (new LoopService)->createLoop($this->alice, 'Boucle images');
        (new LoopService)->addMemberByUserId($this->boucle, $this->bob->id);
    }

    /** @return list<UploadedFile> */
    private function images(int $nombre): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("photo-{$i}.jpg", 400, 300), range(1, $nombre));
    }

    public function test_chatloop_envoie_trois_images_en_un_seul_message(): void
    {
        Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $this->images(3))
            ->assertHasNoErrors()
            ->set('body', 'Trois photos')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSet('photos', []);

        $messages = LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'user')->get();
        $this->assertCount(1, $messages, 'Un seul message, pas trois.');

        $message = $messages->first();
        $this->assertCount(3, $message->imagePaths());
        $this->assertSame($message->image_path, $message->imagePaths()[0]);
        foreach ($message->imagePaths() as $chemin) {
            Storage::disk('public')->assertExists($chemin);
            $this->assertStringEndsWith('.webp', $chemin);
        }
    }

    public function test_une_image_seule_reste_au_format_habituel(): void
    {
        Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $this->images(1))
            ->call('sendMessage')
            ->assertHasNoErrors();

        $message = LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'user')->sole();
        $this->assertNotNull($message->image_path);
        $this->assertArrayNotHasKey('images', $message->metadata ?? []);
        $this->assertCount(1, $message->imagePaths());
    }

    public function test_au_dela_de_quatre_images_un_message_explicite_et_quatre_gardees(): void
    {
        $composant = Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $this->images(5))
            ->assertHasErrors('photos');

        $this->assertCount(4, $composant->get('photos'));

        // Une selection qui S'AJOUTE ne depasse pas non plus 4.
        $composant->call('removePhotoAt', 0)
            ->assertHasNoErrors('photos');
        $this->assertCount(3, $composant->get('photos'));
    }

    public function test_le_serveur_refuse_plus_de_quatre_images_a_l_envoi(): void
    {
        // Contourne `updatedPhotos()` : la regle d'envoi tient seule.
        Livewire::actingAs($this->alice)
            ->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $this->images(4))
            ->set('photo', UploadedFile::fake()->image('camera.jpg'))
            ->call('sendMessage');

        $message = LoopMessage::where('loop_id', $this->boucle->id)->where('type', 'user')->sole();
        $this->assertCount(4, $message->imagePaths(), 'Jamais plus de 4 images publiees.');
    }

    public function test_messagerie_deux_images_un_message_une_notification(): void
    {
        Notification::fake();

        $echange = Transaction::factory()->create([
            'organization_id' => $this->org->id,
            'buyer_id' => $this->alice->id,
            'seller_id' => $this->bob->id,
            'status' => 'accepted',
            'points_proposed' => 10,
        ]);

        Livewire::actingAs($this->alice)
            ->test(MessageThread::class, ['transaction' => $echange])
            ->set('photos', $this->images(2))
            ->assertHasNoErrors()
            ->call('sendMessage')
            ->assertHasNoErrors();

        $message = Message::where('transaction_id', $echange->id)->sole();
        $this->assertCount(2, $message->imagePaths());
        $this->assertSame(2, count($message->imageUrls()));

        Notification::assertSentToTimes($this->bob, NewMessageReceived::class, 1);
    }
}
