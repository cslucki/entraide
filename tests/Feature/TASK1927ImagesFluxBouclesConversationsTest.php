<?php

namespace Tests\Feature;

use App\Jobs\ProcessImageVariants;
use App\Livewire\CreateFeedPost;
use App\Livewire\EditFeedPost;
use App\Livewire\LoopChat;
use App\Livewire\MessageThread;
use App\Models\FeedPost;
use App\Models\ImageVariant;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Services\LoopService;
use App\Support\Images\ImageOptimizationInventory;
use App\Support\Images\ImagePresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1927 (cahier `261130-SuperAdmin-images-manquantes`, TASK A) — les
 * images du Flux, des Boucles et des conversations privees entrent dans
 * l'outil `/admin/images`, et l'affichage sert leur version reduite.
 *
 * Le comptage de l'outil passe par une requete propre a chaque moteur
 * (`json_array_elements` sous PostgreSQL, `json_each` sous SQLite) : ce test
 * se rejoue sous les deux.
 */
class TASK1927ImagesFluxBouclesConversationsTest extends TestCase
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

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1927', 'feed_post_publish_mode' => 'members']);
        $this->alice = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->bob = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        app()->instance('current_organization', $this->org);

        $this->boucle = (new LoopService)->createLoop($this->alice, 'Boucle images 1927');
        (new LoopService)->addMemberByUserId($this->boucle, $this->bob->id);
    }

    /** Une vraie image sur le disque : la derivation doit pouvoir la lire. */
    private function image(string $chemin): string
    {
        Storage::disk('public')->put($chemin, UploadedFile::fake()->image('source.jpg', 1200, 800)->getContent());

        return $chemin;
    }

    private function messageDeBoucle(array $attributs): LoopMessage
    {
        return LoopMessage::factory()->create($attributs + [
            'loop_id' => $this->boucle->id,
            'sender_id' => $this->alice->id,
            'organization_id' => $this->org->id,
        ]);
    }

    private function echange(): Transaction
    {
        return Transaction::factory()->create([
            'organization_id' => $this->org->id,
            'buyer_id' => $this->alice->id,
            'seller_id' => $this->bob->id,
            'status' => 'accepted',
            'points_proposed' => 10,
        ]);
    }

    private function publication(?string $image, array $attributs = []): FeedPost
    {
        return FeedPost::create($attributs + [
            'organization_id' => $this->org->id,
            'user_id' => $this->alice->id,
            'type' => FeedPost::TYPE_ANNOUNCEMENT,
            'content' => '<p>Annonce 1927</p>',
            'image_path' => $image,
            'status' => FeedPost::STATUS_PUBLISHED,
            'published_at' => now(),
            'visibility' => 'organization',
        ]);
    }

    private function deriver(string $surface, string $chemin): void
    {
        ProcessImageVariants::dispatchSync($surface, $chemin, $this->org->id);
    }

    private function variantesDe(string $chemin): int
    {
        return ImageVariant::query()->where('source_path', $chemin)->count();
    }

    public function test_les_trois_surfaces_sont_rattrapees_avec_les_tailles_existantes(): void
    {
        $presets = app(ImagePresets::class);

        foreach (['feed_image' => 'cover_md', 'loop_message_image' => 'cover_sm', 'message_image' => 'cover_sm'] as $surface => $taille) {
            $this->assertContains($surface, $presets->backfillSurfaces());
            $this->assertSame([$taille], array_keys($presets->forSurface($surface)), "{$surface} : aucun nouveau format.");
            $this->assertSame($taille, $presets->referencePreset($surface));

            foreach (['fr', 'en'] as $langue) {
                $this->assertNotSame("admin.image_optimizer.surface_{$surface}", __("admin.image_optimizer.surface_{$surface}", [], $langue));
            }
        }
    }

    public function test_l_inventaire_eclate_la_liste_sans_compter_deux_fois_la_premiere_image(): void
    {
        // Boucle : 1re image dans `image_path` ET dans la liste.
        $this->messageDeBoucle(['image_path' => 'mi/a.webp', 'metadata' => ['images' => ['mi/a.webp', 'mi/b.webp', 'mi/c.webp']]]);
        $this->messageDeBoucle(['image_path' => 'mi/d.webp']);
        // Supprime : ni son image, ni sa liste.
        $this->messageDeBoucle(['image_path' => 'mi/e.webp', 'metadata' => ['images' => ['mi/e.webp', 'mi/f.webp']], 'deleted_at' => now()]);
        // Listes malformees : ni erreur, ni faux chemin.
        $this->messageDeBoucle(['metadata' => ['images' => 'pas-une-liste']]);
        $this->messageDeBoucle(['metadata' => ['images' => ['cle' => 'mi/objet.webp']]]);
        $this->messageDeBoucle(['metadata' => ['images' => [123, '', 'https://exemple.test/x.png']]]);
        $this->messageDeBoucle(['metadata' => ['url_preview' => ['title' => 'sans image']]]);

        // Conversation privee : meme forme, aucune suppression.
        Message::factory()->forTransaction($this->echange())->create([
            'organization_id' => $this->org->id, 'image_path' => 'mp/g.webp', 'metadata' => ['images' => ['mp/g.webp', 'mp/h.webp']],
        ]);

        // Flux : la publication supprimee sort.
        $this->publication('feed/i.webp');
        $this->publication('feed/j.webp')->delete();

        // Une autre Organization.
        $autre = Organization::factory()->create();
        $boucleAutre = Loop::factory()->create(['organization_id' => $autre->id]);
        LoopMessage::factory()->create(['loop_id' => $boucleAutre->id, 'organization_id' => $autre->id, 'image_path' => 'mi/k.webp']);

        $inventaire = app(ImageOptimizationInventory::class);
        $resume = $inventaire->summary();

        $this->assertSame(5, $resume['loop_message_image']['total'], 'a, b, c, d et k : la 1re image comptee une fois.');
        $this->assertSame(2, $resume['message_image']['total']);
        $this->assertSame(1, $resume['feed_image']['total']);

        $this->assertSame(
            ['mi/a.webp', 'mi/b.webp', 'mi/c.webp', 'mi/d.webp'],
            $inventaire->pending('loop_message_image', $this->org->id, 20)->map(fn ($source) => $source->path)->all(),
        );
        $this->assertSame(4, $inventaire->summary($this->org->id)['loop_message_image']['total']);
        $this->assertSame(['mp/g.webp', 'mp/h.webp'], $inventaire->pending('message_image', null, 20)->map(fn ($source) => $source->path)->all());
        $this->assertSame(['feed/i.webp'], $inventaire->pending('feed_image', null, 20)->map(fn ($source) => $source->path)->all());
    }

    public function test_l_affichage_sert_la_version_reduite_des_qu_elle_est_prete_et_l_original_avant(): void
    {
        $a = $this->image('message-images/x/loop-messages/a.jpg');
        $b = $this->image('message-images/x/loop-messages/b.jpg');
        $message = $this->messageDeBoucle(['image_path' => $a, 'metadata' => ['images' => [$a, $b]]]);
        $original = Storage::disk('public')->url($a);

        $this->assertSame($original, $message->imageUrl(), 'Rien de pret : l original, a l identique.');

        $this->deriver('loop_message_image', $a);
        $this->deriver('loop_message_image', $b);
        $message->refresh();

        $this->assertStringContainsString('/image-variants/cover_sm-v1/', $message->imageUrl());
        $this->assertCount(2, array_filter($message->imageUrls(), fn ($url) => str_contains($url, '/image-variants/cover_sm-v1/')));
        $this->assertSame($original, $message->originalImageUrl());
        $this->assertSame([$original, Storage::disk('public')->url($b)], $message->originalImageUrls());

        // Supprime : plus aucune image, reduite ou originale.
        $message->forceFill(['deleted_at' => now()])->save();
        $this->assertNull($message->imageUrl());
        $this->assertNull($message->originalImageUrl());
        $this->assertSame([], $message->imageUrls());

        // Conversation privee.
        $g = $this->image('message-images/x/messages/g.jpg');
        $prive = Message::factory()->forTransaction($this->echange())->create(['organization_id' => $this->org->id, 'image_path' => $g]);
        $this->assertSame(Storage::disk('public')->url($g), $prive->imageUrl());
        $this->deriver('message_image', $g);
        $this->assertStringContainsString('/image-variants/cover_sm-v1/', $prive->imageUrl());
        $this->assertSame(Storage::disk('public')->url($g), $prive->originalImageUrl());

        // Flux : 960 px.
        $i = $this->image('feed-post-images/x/i.jpg');
        $post = $this->publication($i);
        $this->assertSame(Storage::disk('public')->url($i), $post->imageUrl());
        $this->deriver('feed_image', $i);
        $this->assertStringContainsString('/image-variants/cover_md-v1/', $post->imageUrl());
    }

    public function test_la_bulle_affiche_la_version_reduite_et_l_agrandissement_ouvre_l_original(): void
    {
        $seule = $this->image('message-images/x/loop-messages/seule.jpg');
        $a = $this->image('message-images/x/loop-messages/a.jpg');
        $b = $this->image('message-images/x/loop-messages/b.jpg');
        $this->messageDeBoucle(['image_path' => $seule]);
        $grille = $this->messageDeBoucle(['image_path' => $a, 'metadata' => ['images' => [$a, $b]]]);

        foreach ([$seule, $a, $b] as $chemin) {
            $this->deriver('loop_message_image', $chemin);
        }

        $html = Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle])->html();

        foreach ([$seule, $a, $b] as $chemin) {
            $original = Storage::disk('public')->url($chemin);
            $this->assertStringContainsString("open-image', { url: ".Js::from($original)->toHtml().' }', $html, "{$chemin} : l agrandissement ouvre l original.");
            $this->assertStringNotContainsString('src="'.$original.'"', $html, "{$chemin} : la vignette n est plus l original.");
        }

        $this->assertStringContainsString('src="'.$grille->imageUrls()[1].'"', $html);
        $this->assertStringContainsString('/image-variants/cover_sm-v1/', $html);
    }

    public function test_la_bulle_d_une_conversation_privee_ouvre_aussi_l_original(): void
    {
        $g = $this->image('message-images/x/messages/g.jpg');
        $echange = $this->echange();
        $message = Message::factory()->forTransaction($echange)->create([
            'organization_id' => $this->org->id, 'sender_id' => $this->alice->id, 'image_path' => $g,
        ]);
        $this->deriver('message_image', $g);

        $html = Livewire::actingAs($this->alice)->test(MessageThread::class, ['transaction' => $echange])->html();

        $this->assertStringContainsString('src="'.$message->imageUrl().'"', $html);
        $this->assertStringContainsString("open-image', { url: ".Js::from(Storage::disk('public')->url($g))->toHtml().' }', $html);
    }

    public function test_l_envoi_met_en_file_la_version_reduite_seulement_sur_une_file_asynchrone(): void
    {
        $images = fn (int $n) => array_map(fn ($i) => UploadedFile::fake()->image("photo-{$i}.jpg", 400, 300), range(1, $n));
        $poussees = fn (string $surface) => Queue::pushed(ProcessImageVariants::class, fn (ProcessImageVariants $job) => $job->surface === $surface
            && $job->organizationId === $this->org->id && $job->queue === 'images' && $job->afterCommit === true);

        // PROD : `sync`, rien n'est calcule ni mis en file a l'envoi.
        Queue::fake();
        config(['image_variants.queue_connection' => null, 'queue.default' => 'sync']);
        Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $images(2))->call('sendMessage')->assertHasNoErrors();
        Queue::assertNotPushed(ProcessImageVariants::class);

        // File asynchrone : une mise en file par image.
        config(['image_variants.queue_connection' => 'database']);

        Livewire::actingAs($this->alice)->test(LoopChat::class, ['loop' => $this->boucle])
            ->set('photos', $images(2))->call('sendMessage')->assertHasNoErrors();
        $this->assertCount(2, $poussees('loop_message_image'));

        Livewire::actingAs($this->alice)->test(MessageThread::class, ['transaction' => $this->echange()])
            ->set('photos', $images(2))->call('sendMessage')->assertHasNoErrors();
        $this->assertCount(2, $poussees('message_image'));

        Livewire::actingAs($this->alice)->test(CreateFeedPost::class)
            ->set('content', '<p>Annonce avec image</p>')
            ->set('image', UploadedFile::fake()->image('annonce.jpg', 800, 600))
            ->call('submit')->assertHasNoErrors();
        $post = FeedPost::query()->where('user_id', $this->alice->id)->where('type', FeedPost::TYPE_ANNOUNCEMENT)->sole();
        $this->assertCount(1, $poussees('feed_image'));

        Livewire::actingAs($this->alice)->test(EditFeedPost::class, ['feedPost' => $post])
            ->set('image', UploadedFile::fake()->image('nouvelle.jpg', 800, 600))
            ->call('submit')->assertHasNoErrors();
        $this->assertCount(2, $poussees('feed_image'));
        $this->assertNotSame($post->image_path, $post->fresh()->image_path);
    }

    public function test_les_versions_reduites_partent_avec_le_message_ou_la_publication(): void
    {
        // Message de Boucle supprime par son auteur.
        $a = $this->image('message-images/x/loop-messages/a.jpg');
        $b = $this->image('message-images/x/loop-messages/b.jpg');
        $message = $this->messageDeBoucle(['image_path' => $a, 'metadata' => ['images' => [$a, $b]]]);
        $this->deriver('loop_message_image', $a);
        $this->deriver('loop_message_image', $b);
        $fichier = ImageVariant::query()->where('source_path', $a)->value('path');
        Storage::disk('public')->assertExists($fichier);

        app(LoopMessageService::class)->deleteMessage($this->boucle, $message, $this->alice);

        $this->assertSame(0, $this->variantesDe($a) + $this->variantesDe($b));
        Storage::disk('public')->assertMissing($fichier);
        Storage::disk('public')->assertExists($a);

        // Publication du Flux : image remplacee, puis suppression douce.
        $ancienne = $this->image('feed-post-images/x/ancienne.jpg');
        $nouvelle = $this->image('feed-post-images/x/nouvelle.jpg');
        $post = $this->publication($ancienne);
        $this->deriver('feed_image', $ancienne);
        $post->update(['image_path' => $nouvelle]);
        $this->assertSame(0, $this->variantesDe($ancienne));

        $this->deriver('feed_image', $nouvelle);
        $post->delete();
        $this->assertSame(0, $this->variantesDe($nouvelle));
        Storage::disk('public')->assertExists($nouvelle);

        // Suppression definitive par l'admin.
        $definitive = $this->image('feed-post-images/x/definitive.jpg');
        $autre = $this->publication($definitive);
        $this->deriver('feed_image', $definitive);
        $autre->forceDelete();
        $this->assertSame(0, $this->variantesDe($definitive));
    }

    public function test_la_suppression_d_une_boucle_par_l_admin_retire_les_versions_reduites(): void
    {
        $c = $this->image('message-images/x/loop-messages/c.jpg');
        $this->messageDeBoucle(['image_path' => $c]);
        $this->deriver('loop_message_image', $c);
        $this->assertSame(1, $this->variantesDe($c));

        $superAdmin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true]);
        $this->actingAs($superAdmin)
            ->delete(route('admin.loops.destroy', ['loop' => $this->boucle->getKey()]))
            ->assertRedirect(route('admin.loops'));

        $this->assertSame(0, $this->variantesDe($c));
        Storage::disk('public')->assertExists($c);
    }
}
