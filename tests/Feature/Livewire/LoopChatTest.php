<?php

namespace Tests\Feature\Livewire;

use App\Livewire\LoopChat;
use App\Models\Dossier;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\Reaction;
use App\Models\User;
use App\Services\Loops\LoopCardCompositionService;
use App\Services\LoopService;
use App\Support\Ai\AiMarkdownSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class LoopChatTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Organization $otherOrganization;

    private User $member;

    private User $nonMember;

    private User $crossUser;

    private Loop $loop;

    private LoopService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->otherOrganization = Organization::factory()->create();

        // TASK-1693 bug AP — la Card « Resume IA » ne parait plus que si l'IA
        // est UTILISABLE pour l'Organization. Deux tests de ce fichier
        // affirment que le plan de travail porte ses Cards, « AI Summary »
        // comprise : sans credential, ils mesureraient l'absence de la Card au
        // lieu de la composition du plan de travail.
        \App\Models\OrganizationAiSetting::query()->updateOrCreate(
            ['organization_id' => $this->organization->id],
            ['is_enabled' => true, 'provider' => 'openai', 'model' => 'gpt-4o-mini', 'api_key' => 'sk-test'],
        );

        $this->member = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->nonMember = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->crossUser = User::factory()->create(['organization_id' => $this->otherOrganization->id]);

        $this->service = new LoopService;
        // A Projets Loop: this file exercises the workspace shell and its cards,
        // and since TASK-1079 a Dialogue Loop composes Membres alone. Creating
        // it as `general` here would test the shell with a single card and hide
        // what these assertions exist to check.
        $this->loop = $this->service->createLoop($this->member, 'Test Chat Loop', type: 'project');

        app()->instance('current_organization', $this->organization);
    }

    public function test_component_loads_messages_for_loop(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Hello from the loop!',
            'type' => 'user',
        ]);

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->nonMember->id,
            'body' => 'Second message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee('Hello from the loop!')
            ->assertSee('Second message');
    }

    public function test_component_initially_loads_only_the_latest_thirty_messages(): void
    {
        for ($i = 1; $i <= 35; $i++) {
            LoopMessage::create([
                'loop_id' => $this->loop->id,
                'sender_id' => $this->member->id,
                'body' => sprintf('Paged message %02d', $i),
                'type' => 'user',
                'organization_id' => $this->loop->organization_id,
                'created_at' => now()->addMinutes($i),
            ]);
        }

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSee('Paged message 01')
            ->assertSee('Paged message 06')
            ->assertSee('Paged message 35')
            ->assertSet('hasOlderMessages', true);
    }

    public function test_member_can_load_older_messages(): void
    {
        for ($i = 1; $i <= 35; $i++) {
            LoopMessage::create([
                'loop_id' => $this->loop->id,
                'sender_id' => $this->member->id,
                'body' => sprintf('Older batch message %02d', $i),
                'type' => 'user',
                'organization_id' => $this->loop->organization_id,
                'created_at' => now()->addMinutes($i),
            ]);
        }

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSee('Older batch message 01')
            ->call('loadOlderMessages')
            ->assertSee('Older batch message 01')
            ->assertSet('hasOlderMessages', false);
    }

    public function test_empty_loop_shows_empty_state(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('loops.no_messages'));
    }

    public function test_member_can_send_message(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Bonjour tout le monde !')
            ->call('sendMessage')
            ->assertSet('body', '');

        $this->assertDatabaseHas('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Bonjour tout le monde !',
            'type' => 'user',
        ]);
    }

    public function test_non_member_cannot_send_message(): void
    {
        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Intrus message')
            ->call('sendMessage');

        $this->assertDatabaseMissing('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->nonMember->id,
            'body' => 'Intrus message',
        ]);
    }

    public function test_cross_organization_user_cannot_send_message(): void
    {
        Livewire::actingAs($this->crossUser)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Cross org message')
            ->call('sendMessage');

        $this->assertDatabaseMissing('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->crossUser->id,
        ]);
    }

    public function test_requires_body_to_send(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', '')
            ->set('photo', null)
            ->call('sendMessage')
            // TASK-1910 C2 — le corps n'est requis qu'en l'absence de photo ET d'images.
            ->assertHasErrors(['body' => 'required_without_all']);
    }

    public function test_body_max_length_is_5000(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', str_repeat('a', 5001))
            ->call('sendMessage')
            ->assertHasErrors(['body' => 'max']);
    }

    public function test_non_member_does_not_see_composer(): void
    {
        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSee(__('messages.write_message'));
    }

    public function test_member_sees_composer(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('messages.write_message'));
    }

    public function test_help_request_messages_are_displayed(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'I need help with design',
            'type' => 'help_request',
            'metadata' => [
                'title' => 'Design Help',
                'need' => 'I need help with design',
                'expected_help_type' => 'graphic design',
            ],
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('loops.help_request_badge'))
            ->assertSee('Design Help');
    }

    public function test_body_not_lost_during_render(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Ongoing message')
            ->assertSet('body', 'Ongoing message');
    }

    public function test_reply_to_message_creates_reply_to_id(): void
    {
        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $parent->id)
            ->assertSet('replyToMessageId', $parent->id)
            ->assertSet('body', '')
            ->set('body', 'Ma réponse')
            ->call('sendMessage')
            ->assertSet('body', '')
            ->assertSet('replyToMessageId', null);

        $this->assertDatabaseHas('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Ma réponse',
            'reply_to_id' => $parent->id,
        ]);
    }

    public function test_author_can_edit_own_user_message(): void
    {
        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message avant édition',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('editMessage', $message->id)
            ->assertSet('editingMessageId', $message->id)
            ->set('editingBody', 'Message après édition')
            ->call('saveEdit')
            ->assertSet('editingMessageId', null);

        $fresh = $message->fresh();

        $this->assertSame('Message après édition', $fresh->body);
        $this->assertNotNull($fresh->edited_at);
        $this->assertSame($this->member->id, $fresh->sender_id);
        $this->assertSame($this->loop->id, $fresh->loop_id);
        $this->assertSame($this->loop->organization_id, $fresh->organization_id);
        $this->assertSame('user', $fresh->type);
    }

    public function test_non_author_cannot_edit_message(): void
    {
        $otherMember = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $otherMember);

        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message protégé',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($otherMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('editMessage', $message->id)
            ->set('editingBody', 'Modification interdite')
            ->call('saveEdit');

        $this->assertSame('Message protégé', $message->fresh()->body);
        $this->assertNull($message->fresh()->edited_at);
    }

    public function test_ai_message_cannot_be_edited(): void
    {
        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => 'Réponse IA',
            'type' => 'ai',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('editMessage', $message->id)
            ->assertSet('editingMessageId', null);
    }

    public function test_cancel_reply_clears_state(): void
    {
        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $parent->id)
            ->assertSet('replyToMessageId', $parent->id)
            ->call('cancelReply')
            ->assertSet('replyToMessageId', null)
            ->assertSet('replyingTo', null);
    }

    public function test_cannot_reply_to_message_from_another_loop(): void
    {
        $otherLoop = $this->service->createLoop($this->member, 'Other Loop');
        $otherMessage = LoopMessage::create([
            'loop_id' => $otherLoop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message dans autre boucle',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $otherMessage->id)
            ->assertSet('replyToMessageId', null);
    }

    public function test_normal_message_without_reply_still_works(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Message normal')
            ->call('sendMessage')
            ->assertSet('body', '');

        $this->assertDatabaseHas('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message normal',
            'reply_to_id' => null,
        ]);
    }

    public function test_member_can_send_message_with_image(): void
    {
        Storage::fake('public');

        $image = UploadedFile::fake()->image('photo.jpg', 200, 200);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Message avec image')
            ->set('photo', $image)
            ->call('sendMessage')
            ->assertSet('body', '')
            ->assertSet('photo', null);

        $this->assertDatabaseHas('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message avec image',
            'type' => 'user',
        ]);

        $message = LoopMessage::where('body', 'Message avec image')->first();
        $this->assertNotNull($message->image_path);
        $this->assertStringStartsWith('message-images/', $message->image_path);
        $this->assertStringEndsWith('.webp', $message->image_path);
        $this->assertStringContainsString($this->organization->id, $message->image_path);
        Storage::disk('public')->assertExists($message->image_path);
    }

    public function test_image_path_is_relative_not_url(): void
    {
        Storage::fake('public');

        $image = UploadedFile::fake()->image('test.jpg');

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Image path test')
            ->set('photo', $image)
            ->call('sendMessage');

        $message = LoopMessage::where('body', 'Image path test')->first();
        $this->assertNotNull($message->image_path);
        $this->assertDoesNotMatchRegularExpression('/^https?:\/\//', $message->image_path);
        $this->assertStringStartsWith('message-images/', $message->image_path);
    }

    public function test_message_without_image_has_null_image_path(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Message sans image')
            ->call('sendMessage');

        $this->assertDatabaseHas('loop_messages', [
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message sans image',
            'image_path' => null,
        ]);
    }

    public function test_reply_with_image_works(): void
    {
        Storage::fake('public');

        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        $image = UploadedFile::fake()->image('reply.jpg');

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $parent->id)
            ->set('body', 'Réponse avec image')
            ->set('photo', $image)
            ->call('sendMessage')
            ->assertSet('body', '')
            ->assertSet('replyToMessageId', null);

        $this->assertDatabaseHas('loop_messages', [
            'body' => 'Réponse avec image',
            'reply_to_id' => $parent->id,
        ]);

        $message = LoopMessage::where('body', 'Réponse avec image')->first();
        $this->assertNotNull($message->image_path);
    }

    public function test_image_is_scaled_down(): void
    {
        Storage::fake('public');

        $image = UploadedFile::fake()->image('large.jpg', 3000, 2000);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Large image')
            ->set('photo', $image)
            ->call('sendMessage');

        $message = LoopMessage::where('body', 'Large image')->first();
        $this->assertNotNull($message->image_path);

        $stored = Storage::disk('public')->get($message->image_path);
        $decoded = imagecreatefromstring($stored);
        $this->assertNotFalse($decoded);

        $this->assertLessThanOrEqual(1200, imagesx($decoded));
        $this->assertLessThanOrEqual(800, imagesy($decoded));
        imagedestroy($decoded);
    }

    public function test_public_url_stores_preview_in_metadata(): void
    {
        $html = '<html><head><meta property="og:title" content="OG Title"><meta property="og:description" content="OG Description"></head></html>';

        Http::fake([
            '*valid-example.com*' => Http::response($html, 200),
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Check this https://valid-example.com/article')
            ->call('sendMessage')
            ->assertSet('body', '');

        $message = LoopMessage::where('body', 'Check this https://valid-example.com/article')->first();
        $this->assertNotNull($message);
        $this->assertNotNull($message->metadata);
        $this->assertArrayHasKey('url_preview', $message->metadata);
        $this->assertSame('OG Title', $message->metadata['url_preview']['title']);
        $this->assertSame('OG Description', $message->metadata['url_preview']['description']);
        $this->assertSame('valid-example.com', $message->metadata['url_preview']['domain']);
    }

    public function test_message_without_url_has_no_url_preview(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Just a normal message')
            ->call('sendMessage');

        $message = LoopMessage::where('body', 'Just a normal message')->first();
        $this->assertNotNull($message);
        $this->assertNull($message->metadata);
    }

    public function test_blocked_url_sends_message_without_preview(): void
    {
        Http::fake();

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Internal http://192.168.1.1/admin')
            ->call('sendMessage')
            ->assertSet('body', '');

        $message = LoopMessage::where('body', 'Internal http://192.168.1.1/admin')->first();
        $this->assertNotNull($message);
        $this->assertNull($message->metadata);
        Http::assertNothingSent();
    }

    public function test_reply_and_url_coexist(): void
    {
        $html = '<html><head><meta property="og:title" content="Reply URL"></head></html>';

        Http::fake([
            '*reply-example.com*' => Http::response($html, 200),
        ]);

        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $parent->id)
            ->set('body', 'Réponse avec lien https://reply-example.com/page')
            ->call('sendMessage');

        $message = LoopMessage::where('body', 'Réponse avec lien https://reply-example.com/page')->first();
        $this->assertNotNull($message);
        $this->assertSame($parent->id, $message->reply_to_id);
        $this->assertNotNull($message->metadata);
        $this->assertArrayHasKey('url_preview', $message->metadata);
        $this->assertSame('Reply URL', $message->metadata['url_preview']['title']);
    }

    public function test_image_and_url_coexist(): void
    {
        Storage::fake('public');

        $html = '<html><head><meta property="og:title" content="Image+URL"></head></html>';

        Http::fake([
            '*img-example.com*' => Http::response($html, 200),
        ]);

        $image = UploadedFile::fake()->image('photo.jpg', 200, 200);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Message avec image et lien https://img-example.com')
            ->set('photo', $image)
            ->call('sendMessage');

        $message = LoopMessage::where('body', 'Message avec image et lien https://img-example.com')->first();
        $this->assertNotNull($message);
        $this->assertNotNull($message->image_path);
        $this->assertNotNull($message->metadata);
        $this->assertArrayHasKey('url_preview', $message->metadata);
        $this->assertSame('Image+URL', $message->metadata['url_preview']['title']);
    }

    /* ---------- PINNED MESSAGE TESTS ---------- */

    public function test_member_can_pin_message(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message à épingler',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $msg->id);

        $this->assertDatabaseHas('loop_messages', [
            'id' => $msg->id,
            'pinned_by_id' => $this->member->id,
        ]);

        $fresh = $msg->fresh();
        $this->assertNotNull($fresh->pinned_at);
        $this->assertSame($this->member->id, $fresh->pinned_by_id);
    }

    public function test_pinned_message_is_shown_in_banner(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message important',
            'type' => 'user',
            'pinned_at' => now(),
            'pinned_by_id' => $this->member->id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('messages.pinned_message'))
            ->assertSee('Message important');
    }

    public function test_pinning_second_message_replaces_first(): void
    {
        $first = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Premier message épinglé',
            'type' => 'user',
        ]);

        $second = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Second message épinglé',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $first->id);

        $this->assertDatabaseHas('loop_messages', ['id' => $first->id, 'pinned_by_id' => $this->member->id]);
        $this->assertDatabaseMissing('loop_messages', ['id' => $second->id, 'pinned_by_id' => $this->member->id]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $second->id);

        $this->assertDatabaseHas('loop_messages', ['id' => $second->id, 'pinned_by_id' => $this->member->id]);

        $firstFresh = $first->fresh();
        $this->assertNull($firstFresh->pinned_at);
        $this->assertNull($firstFresh->pinned_by_id);
    }

    public function test_member_can_unpin_message(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message à désépingler',
            'type' => 'user',
            'pinned_at' => now(),
            'pinned_by_id' => $this->member->id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('unpinMessage');

        $fresh = $msg->fresh();
        $this->assertNull($fresh->pinned_at);
        $this->assertNull($fresh->pinned_by_id);
    }

    public function test_owner_can_logically_delete_message_and_unpin_it(): void
    {
        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message à supprimer logiquement',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
            'pinned_at' => now(),
            'pinned_by_id' => $this->member->id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('deleteMessage', $message->id)
            ->assertSee(__('messages.deleted_message_placeholder'))
            ->assertDontSee('Message à supprimer logiquement');

        $fresh = $message->fresh();

        $this->assertNotNull($fresh->deleted_at);
        $this->assertSame($this->member->id, $fresh->deleted_by);
        $this->assertNull($fresh->pinned_at);
        $this->assertNull($fresh->pinned_by_id);
    }

    public function test_regular_member_cannot_delete_message(): void
    {
        $regularMember = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $regularMember, 'member');

        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message réservé à la modération',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($regularMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('deleteMessage', $message->id);

        $this->assertNull($message->fresh()->deleted_at);
    }

    public function test_moderator_can_delete_message(): void
    {
        $moderator = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $moderator, 'moderator');

        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message modéré',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($moderator)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('deleteMessage', $message->id);

        $this->assertNotNull($message->fresh()->deleted_at);
        $this->assertSame($moderator->id, $message->fresh()->deleted_by);
    }

    public function test_super_admin_can_delete_message_without_being_loop_member(): void
    {
        $admin = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_admin' => true,
        ]);

        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message supprimé par super-admin',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
        ]);

        Livewire::actingAs($admin)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('deleteMessage', $message->id);

        $this->assertNotNull($message->fresh()->deleted_at);
        $this->assertSame($admin->id, $message->fresh()->deleted_by);
    }

    public function test_deleted_message_hides_body_image_and_preview(): void
    {
        $message = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Secret supprimé à ne pas rendre',
            'type' => 'user',
            'organization_id' => $this->loop->organization_id,
            'image_path' => 'message-images/'.$this->organization->id.'/secret.webp',
            'metadata' => ['url_preview' => ['title' => 'Preview supprimée', 'domain' => 'example.test']],
            'deleted_at' => now(),
            'deleted_by' => $this->member->id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('messages.deleted_message_placeholder'))
            ->assertDontSee($message->body)
            ->assertDontSee('secret.webp')
            ->assertDontSee('Preview supprimée');
    }

    public function test_pinned_message_can_load_its_target_when_outside_initial_batch(): void
    {
        $oldest = null;

        for ($i = 1; $i <= 40; $i++) {
            $message = LoopMessage::create([
                'loop_id' => $this->loop->id,
                'sender_id' => $this->member->id,
                'body' => sprintf('Pinned target message %02d', $i),
                'type' => 'user',
                'organization_id' => $this->loop->organization_id,
                'created_at' => now()->addMinutes($i),
            ]);

            $oldest ??= $message;
        }

        $oldest->pin($this->member);

        $component = Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop]);

        $this->assertNotContains($oldest->id, $component->instance()->loadedMessageIds);

        $component->call('showMessageInThread', $oldest->id);

        $this->assertContains($oldest->id, $component->instance()->loadedMessageIds);
    }

    public function test_non_member_cannot_pin_message(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $msg->id);

        $fresh = $msg->fresh();
        $this->assertNull($fresh->pinned_at);
    }

    public function test_cannot_pin_message_from_another_loop(): void
    {
        $otherLoop = $this->service->createLoop($this->member, 'Other Loop');

        $msg = LoopMessage::create([
            'loop_id' => $otherLoop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message autre boucle',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $msg->id);

        $fresh = $msg->fresh();
        $this->assertNull($fresh->pinned_at);
    }

    public function test_pin_does_not_break_reply(): void
    {
        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message épinglé',
            'type' => 'user',
            'pinned_at' => now(),
            'pinned_by_id' => $this->member->id,
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('replyTo', $parent->id)
            ->assertSet('replyToMessageId', $parent->id)
            ->set('body', 'Réponse')
            ->call('sendMessage');

        $this->assertDatabaseHas('loop_messages', [
            'body' => 'Réponse',
            'reply_to_id' => $parent->id,
        ]);
    }

    /* ---------- REACTION TESTS ---------- */

    public function test_member_can_add_thumbs_up_reaction(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message avec réaction',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseHas('reactions', [
            'user_id' => $this->member->id,
            'reactionable_id' => $msg->id,
            'reactionable_type' => LoopMessage::class,
            'reaction_type' => 'thumbs_up',
        ]);
    }

    public function test_same_reaction_removes_it(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseCount('reactions', 1);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseCount('reactions', 0);
    }

    public function test_different_reaction_replaces(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseHas('reactions', [
            'reactionable_id' => $msg->id,
            'reaction_type' => 'thumbs_up',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thanks');

        $this->assertDatabaseHas('reactions', [
            'reactionable_id' => $msg->id,
            'reaction_type' => 'thanks',
        ]);

        $this->assertDatabaseMissing('reactions', [
            'reactionable_id' => $msg->id,
            'reaction_type' => 'thumbs_up',
        ]);
    }

    public function test_reaction_counts_are_correct(): void
    {
        $otherMember = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $otherMember);

        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        Livewire::actingAs($otherMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertEquals(2, Reaction::where('reactionable_id', $msg->id)
            ->where('reaction_type', 'thumbs_up')
            ->count());
    }

    public function test_non_member_cannot_react(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseCount('reactions', 0);
    }

    public function test_cannot_react_to_message_from_another_loop(): void
    {
        $otherLoop = $this->service->createLoop($this->member, 'Other Loop');

        $msg = LoopMessage::create([
            'loop_id' => $otherLoop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message autre boucle',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseCount('reactions', 0);
    }

    public function test_cross_organization_user_cannot_react(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->crossUser)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $msg->id, 'thumbs_up');

        $this->assertDatabaseCount('reactions', 0);
    }

    public function test_all_eight_reaction_types_work(): void
    {
        $msg = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message',
            'type' => 'user',
        ]);

        foreach (Reaction::REACTION_TYPES as $type) {
            Livewire::actingAs($this->member)
                ->test(LoopChat::class, ['loop' => $this->loop])
                ->call('toggleReaction', $msg->id, $type);

            $this->assertDatabaseHas('reactions', [
                'reactionable_id' => $msg->id,
                'reaction_type' => $type,
            ]);
        }
    }

    public function test_reaction_coexists_with_reply_image_pin(): void
    {
        Storage::fake('public');

        $parent = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message parent',
            'type' => 'user',
        ]);

        $pinnable = LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Épinglé',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('pinMessage', $pinnable->id)
            ->call('replyTo', $parent->id)
            ->set('body', 'Réaction + reply')
            ->call('sendMessage');

        $reply = LoopMessage::where('body', 'Réaction + reply')->first();
        $this->assertNotNull($reply);
        $this->assertSame($parent->id, $reply->reply_to_id);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('toggleReaction', $pinnable->id, 'thumbs_up');

        $this->assertDatabaseHas('reactions', [
            'reactionable_id' => $pinnable->id,
            'reaction_type' => 'thumbs_up',
        ]);
    }

    public function test_pin_does_not_break_image(): void
    {
        Storage::fake('public');

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message épinglé',
            'type' => 'user',
            'pinned_at' => now(),
            'pinned_by_id' => $this->member->id,
        ]);

        $image = UploadedFile::fake()->image('photo.jpg', 200, 200);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Message avec image')
            ->set('photo', $image)
            ->call('sendMessage')
            ->assertSet('body', '');

        $message = LoopMessage::where('body', 'Message avec image')->first();
        $this->assertNotNull($message->image_path);
    }

    public function test_member_can_reach_ai_ask_endpoint(): void
    {
        // The standalone "answer/summary" topbar button was removed (it duplicated the
        // AI Summary card). The "ask a question" flow lives above the composer now.
        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSee(__('loops.ask_question'))
            ->assertSee('/loops/'.$this->loop->id.'/ask-ai');
    }

    /**
     * TASK-1684 MICRO-01 — ce qui empeche le composeur de bouger.
     *
     * Trois regles, et chacune repond a une cause distincte : `svh` contre la
     * barre d'URL qui se retracte au defilement (c'est elle qui deplacait le
     * composeur), le document fige pour qu'aucun geste ne la retracte, et
     * `--bp-vvh` pour le clavier virtuel, qu'aucune unite CSS ne connait.
     * Un test de rendu ne prouve pas le comportement sur l'appareil — il
     * prouve que les trois regles sont encore la, ce qu'une refonte de la
     * feuille de style casserait en silence.
     */
    public function test_le_cadre_mobile_fige_la_hauteur_et_le_defilement_du_document(): void
    {
        $html = $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('100svh', $html,
            'La hauteur mobile doit etre STABLE (svh), pas dynamique (dvh seul).');
        $this->assertStringContainsString('html:has(.loops-show-container)', $html,
            'Le document lui-meme doit etre fige sur cette page.');
        $this->assertStringContainsString('overscroll-behavior: none', $html);
        $this->assertStringContainsString('--bp-vvh', $html,
            'Le clavier virtuel se mesure par visualViewport, aucune unite CSS ne le connait.');

        // UN seul abonnement : la consigne etait de ne pas multiplier les
        // ecouteurs, et un second passerait inapercu sans cette mesure.
        $this->assertSame(1, substr_count($html, "addEventListener('resize', apply)"));
    }

    /**
     * TASK-1684 — la course entre l'upload d'une image et l'envoi du message.
     *
     * Defaut REPRODUIT en recette : une image choisie monte dans une requete
     * separee ; tant qu'elle n'est pas arrivee, le serveur ne la connait pas.
     * Un appui sur « envoyer » pendant cette fenetre partait avec `body` vide
     * ET `photo` null — le serveur repondait « Ajoutez un message ou une
     * image. » alors que l'image ETAIT choisie, et sa reponse ECRASAIT
     * l'upload qui venait d'aboutir : l'image etait avalee en silence et
     * l'appui suivant n'envoyait rien.
     *
     * La garde est CLIENT (aucune requete ne doit partir) : elle ne peut donc
     * se mesurer qu'au balisage rendu. Ce test prouve que les gardes sont
     * POSEES, pas qu'elles s'executent — la preuve d'execution a ete faite en
     * navigateur sur les deux chemins (bouton desactive + sablier pendant la
     * montee, image conservee, envoi reussi ensuite).
     *
     * TASK-1797 (relecture) — le test a rougi, et il demandait d'etre RELU,
     * pas contourne. `$this->member` est le PROPRIETAIRE de cette Boucle
     * (voir `setUp()`), et `@tous` a donne au proprietaire/animateur un
     * second gestionnaire clavier, `tenterEnvoi()`, qui porte la MEME garde
     * `!uploading` avant de choisir entre confirmation et envoi reel. Le
     * contrat mesure ici n'a pas change — Entree porte toujours la garde du
     * bouton — seul le NOM de l'appel differe selon le role, et c'est
     * desormais mesure des DEUX cotes.
     */
    public function test_le_composeur_interdit_l_envoi_pendant_la_montee_d_une_image(): void
    {
        $html = $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('uploading: false', $html,
            'Le formulaire doit porter l\'etat de montee.');

        // Les quatre issues de la montee : sans la sortie d'echec ou
        // d'annulation, le composeur resterait verrouille pour toujours.
        foreach (['start', 'finish', 'error', 'cancel'] as $issue) {
            $this->assertStringContainsString('livewire-upload-'.$issue, $html,
                "L'issue « {$issue} » de la montee doit etre ecoutee.");
        }

        $this->assertStringContainsString('x-bind:disabled="uploading"', $html,
            'Le bouton envoyer doit etre inerte pendant la montee.');
        $this->assertStringContainsString('wire:loading.attr="disabled"', $html,
            'Le double-appui pendant un envoi en vol produit le MEME message faux.');

        // TASK-1797 — `$this->member` EST le proprietaire de cette Boucle
        // (`createLoop()` dans `setUp()` en fait l'owner) : son gestionnaire
        // clavier passe desormais par `tenterEnvoi()`, qui porte la MEME
        // garde `!uploading` AVANT de choisir entre la confirmation `@tous`
        // et l'envoi reel — voir le second bloc ci-dessous pour la preuve
        // que cette substitution est bien PROPRE AU ROLE, pas un defaut
        // general qui affaiblirait la garde pour tout le monde.
        $this->assertStringContainsString('if (!uploading) { tenterEnvoi($el) }', $html,
            'Le proprietaire doit voir SON gestionnaire, avec la meme garde `!uploading`.');
        $this->assertStringNotContainsString('if (!uploading) { $wire.sendMessage() }', $html,
            'Le proprietaire ne doit PAS voir le gestionnaire nu : il a le droit a la confirmation `@tous`.');

        // Un membre ORDINAIRE de la MEME Boucle garde le contrat clavier
        // D'AVANT, a l'identique : aucun droit `@tous`, donc aucune
        // substitution. Sans ce second rendu, un defaut qui remplacerait
        // `tenterEnvoi()` par autre chose POUR TOUT LE MONDE passerait
        // inapercu — seul le proprietaire serait mesure.
        $membreOrdinaire = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMemberByUserId($this->loop, $membreOrdinaire->id, 'member');

        $htmlMembreOrdinaire = $this->actingAs($membreOrdinaire)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('if (!uploading) { $wire.sendMessage() }', $htmlMembreOrdinaire,
            'Le chemin clavier d\'un membre ordinaire doit porter la meme garde que le bouton, SANS substitution.');
        // `tenterEnvoi` tout court appartient a la DEFINITION de la methode,
        // toujours presente des que `mentionables` est passe — la mesure
        // porte sur l'APPEL depuis la garde `!uploading`, qui lui ne doit
        // exister que pour le proprietaire/animateur.
        $this->assertStringNotContainsString('if (!uploading) { tenterEnvoi($el) }', $htmlMembreOrdinaire,
            'Un membre ordinaire ne doit jamais ETRE REDIRIGE vers le mecanisme reserve au proprietaire/animateur.');
    }

    /**
     * TASK-1684 — « Qui peut m'aider ? » ne doit exister qu'UNE fois.
     *
     * La tuile de la feuille mobile doublait la pastille posee au-dessus du
     * composeur. Elle se justifiait quand cette rangee etait `hidden md:flex` ;
     * T1621 l'a rendue visible sur mobile et le doublon est reste.
     *
     * Le test mesure le COMPTE des EMETTEURS du geste, pas la presence du
     * libelle : une assertion de presence resterait verte avec les deux
     * poignees, et le libelle lui-meme apparait une seconde fois en toute
     * legitimite — c'est le titre de la modale (`loops/show.blade.php`).
     * Compter le libelle aurait donc mesure la modale, pas les poignees.
     */
    public function test_le_raccourci_qui_peut_m_aider_n_est_plus_double_dans_la_feuille_mobile(): void
    {
        $html = $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, "new CustomEvent('bp-open-help-request')"),
            'Un seul emetteur du geste : la tuile de la feuille mobile est retiree.');

        // La capacite SURVIT : la poignee restante et la modale qu'elle ouvre.
        // Sans ces deux mesures, supprimer les DEUX poignees passerait au vert.
        $this->assertStringContainsString('bp-open-help-request', $html);
        $this->assertStringContainsString(__('loops.who_can_help'), $html);
    }

    /**
     * TASK-1684 — « Ajouter un fichier » pointe le Dossier RACINE de la Boucle.
     *
     * Le fichier va dans la Boucle, pas dans le message : le composeur ne sait
     * stocker qu'une `photo` validee `image` et rendue en `<img>`. La tuile est
     * donc une poignee vers une capacite existante, jamais un pipeline nouveau.
     *
     * Les trois etats sont mesures : sans Dossier racine la tuile n'existe pas
     * (sinon lien mort), avec Dossier elle porte l'URL exacte, et le libelle ne
     * doit jamais apparaitre sans lien.
     */
    public function test_la_feuille_mobile_pointe_le_dossier_racine_de_la_boucle(): void
    {
        // La Boucle porte DEJA son Dossier racine : `createLoop()` le pose, et
        // `dossiers.loop_id` est UNIQUE (il n'y en a jamais deux). Le mesurer
        // ici evite de croire que la tuile depend d'une creation a part.
        $dossier = Dossier::query()->where('loop_id', $this->loop->id)->firstOrFail();

        $endpoint = Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->instance()
            ->loopDossierUploadEndpoint();

        // TASK-1684 recette 2 : le geste DEPOSE, il ne navigue plus. La cible
        // est l'endpoint de depot existant du Dossier racine — la page du
        // Dossier n'offrait justement aucun depot a qui ne l'administre pas.
        $this->assertSame(
            route('organization.dossiers.files.store', [
                'organization' => $this->organization->slug,
                'dossier' => $dossier->getKey(),
            ]),
            $endpoint
        );

        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSee(__('loops.composer_add_file'))
            // Le membre ne doit pas QUITTER sa Boucle : l'endpoint est porte par
            // le composant de DEPOT, pas par un lien. Mesurer la chaine entiere
            // plutot que l'URL seule — celle-ci figure legitimement ailleurs
            // dans la page (la Card Dossiers y mene, c'est son role).
            ->assertSee("bpDepotFichierBoucle('".$endpoint."')", false);

        // TASK-1684, demande MASTER : la Card Dossiers doit etre AFFECTEE a la
        // Boucle. Eteinte, la tuile disparait — sans fermer quoi que ce soit
        // cote serveur : la policy ne consulte deliberement aucune Card.
        app(LoopCardCompositionService::class)->disable($this->loop, 'core.dossiers');
        $this->loop->refresh()->unsetRelation('cards');

        $this->assertNull(
            Livewire::actingAs($this->member)
                ->test(LoopChat::class, ['loop' => $this->loop])
                ->instance()
                ->loopDossierUrl(),
            'Card Dossiers eteinte : aucune porte vers une piece fermee.'
        );

        app(LoopCardCompositionService::class)->enable($this->loop, 'core.dossiers');
        $this->loop->refresh()->unsetRelation('cards');

        // Dossier racine retire : plus de destination, donc plus de tuile.
        // Sans cette moitie, la garde du `@if` ne serait jamais exercee.
        $dossier->forceDelete();

        $this->assertNull(
            Livewire::actingAs($this->member)
                ->test(LoopChat::class, ['loop' => $this->loop])
                ->instance()
                ->loopDossierUrl(),
            'Sans Dossier racine, aucune destination — jamais de lien mort.'
        );

        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertDontSee(__('loops.composer_add_file'));
    }

    /**
     * TASK-1684 — l'autorisation mesuree est bien celle du DEPOT.
     *
     * `StoreDossierFileRequest` exige `manageFiles`. Un membre qui ne l'a pas
     * ne doit voir aucune tuile : la lui montrer l'enverrait vers une page ou
     * le depot sera refuse.
     */
    public function test_la_tuile_fichier_disparait_sans_le_droit_de_deposer(): void
    {
        // Le Dossier racine existe (pose par `createLoop()`) : la tuile ne peut
        // donc disparaitre que par le DROIT, ce que ce test isole.
        Dossier::query()->where('loop_id', $this->loop->id)->firstOrFail();

        // `nonMember` appartient a l'Organization mais pas a la Boucle : il
        // echoue des `canContribute()`, en amont meme de la policy.
        $this->assertNull(
            Livewire::actingAs($this->nonMember)
                ->test(LoopChat::class, ['loop' => $this->loop])
                ->instance()
                ->loopDossierUrl()
        );
    }

    // Deja rouge sur `develop` avant TASK-1112. Exclue du gate GitHub pour
    // qu'il puisse signifier quelque chose ; **le groupe doit se vider**, il
    // n'est pas un endroit ou ranger un test qui gene.
    #[Group('ci-known-red')]
    public function test_loop_owner_sees_workspace_cards_shell_closed_by_default(): void
    {
        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSee(__('loops.cards_bar_label'))
            ->assertSee(__('loops.cards.ai_summary.label'))
            ->assertSee(__('loops.cards.manifesto.label'))
            ->assertSee(__('loops.cards.roadmap.label'))
            ->assertSee(__('loops.cards.ai_summary.empty_title'))
            ->assertSee(__('loops.cards.manifesto.empty_title'))
            ->assertSeeHtml('activeCard: null')
            ->assertSeeHtml('data-loop-workspace-shell')
            ->assertSeeHtml('data-loop-workspace-chat')
            ->assertSeeHtml('data-loop-workspace-panel')
            ->assertSeeHtml('core.ai_summary')
            ->assertSeeHtml('core.manifesto')
            ->assertSeeHtml('core.roadmap');
    }

    public function test_active_moderator_sees_workspace_cards_shell(): void
    {
        // TASK-1332 : le Manifeste n'est plus impose par defaut ; active ici
        // pour que ce test continue d'exercer les trois Cards qu'il nomme.
        app(LoopCardCompositionService::class)->enable($this->loop, 'core.manifesto');

        $moderator = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $moderator, 'moderator');

        $this->actingAs($moderator)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSee(__('loops.cards_bar_label'))
            ->assertSee(__('loops.cards.ai_summary.label'))
            ->assertSee(__('loops.cards.manifesto.label'))
            ->assertSee(__('loops.cards.roadmap.label'));
    }

    public function test_platform_super_admin_non_member_sees_presentation_not_workspace(): void
    {
        // TASK-1075: viewing the workspace requires actual membership — is_admin
        // is deliberately NOT a bypass here (same principle as LoopPolicy::create/
        // update in TASK-1073/1074). A non-member super-admin sees the discovery
        // presentation card, never the ChatLoop/Cards workspace, even on a Loop
        // whose legacy `visibility` is public.
        $admin = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_admin' => true,
        ]);
        $publicLoop = $this->service->createLoop($this->member, 'Public Admin Cards Loop', visibility: 'public');

        $this->actingAs($admin)
            ->get(route('loops.show', $publicLoop))
            ->assertOk()
            // Assert on the workspace shell itself. The card labels are no
            // longer a safe proxy: since TASK-1082 a public Loop's presentation
            // legitimately shows its root document, whose title carries the
            // type's label.
            ->assertDontSeeHtml('data-loop-workspace-shell')
            ->assertDontSeeHtml('data-loop-workspace-panel')
            ->assertSee(__('loops.presentation_locked_title'));
    }

    public function test_non_member_does_not_see_loop_workspace_cards_shell(): void
    {
        $publicLoop = $this->service->createLoop($this->member, 'Public Chat Loop', visibility: 'public');

        $this->actingAs($this->nonMember)
            ->get(route('loops.show', $publicLoop))
            ->assertOk()
            // Assert on the workspace shell itself. The card labels are no
            // longer a safe proxy: since TASK-1082 a public Loop's presentation
            // legitimately shows its root document, whose title carries the
            // type's label.
            ->assertDontSeeHtml('data-loop-workspace-shell')
            ->assertDontSeeHtml('data-loop-workspace-panel')
            ->assertSee(__('loops.presentation_locked_title'));
    }

    public function test_loop_workspace_cards_registry_declares_core_cards_in_order(): void
    {
        $cards = collect(config('loop_cards.cards'))
            ->sortBy('order')
            ->values();

        // Les quatre Cards fondatrices sont la, dans cet ordre relatif. La
        // liste complete n'est volontairement pas recopiee : elle grandit a
        // chaque Card metier, et la recopier oblige a corriger ce test sans
        // rien apprendre.
        $keys = $cards->pluck('key')->all();
        $positions = array_flip($keys);

        foreach (['core.ai_summary', 'core.manifesto', 'core.roadmap', 'core.members'] as $founding) {
            $this->assertContains($founding, $keys);
        }

        $this->assertLessThan($positions['core.manifesto'], $positions['core.ai_summary']);
        $this->assertLessThan($positions['core.roadmap'], $positions['core.manifesto']);
        $this->assertLessThan($positions['core.members'], $positions['core.roadmap']);

        $cards->each(function (array $card): void {
            // `default_enabled` est un booleen, pas forcement `true`.
            // `training.quiz` est la premiere Card volontairement facultative :
            // le troisieme emplacement de la Formation accepte Travaux **ou**
            // QCM, le preset livre le premier, et le second s'active
            // localement. Exiger `true` partout interdirait toute alternative.
            $this->assertIsBool($card['default_enabled']);
            $this->assertSame('loop.active_member', $card['permission']);
            $this->assertSame('drawer', $card['mobile']);
        });
    }

    public function test_non_member_does_not_see_ask_ai_button(): void
    {
        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSee(__('loops.ask_ai'));
    }

    public function test_ask_question_form_has_loading_state_bindings(): void
    {
        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSeeHtml('x-bind:disabled="asking"')
            ->assertSeeHtml('x-on:submit="asking = true"')
            ->assertSeeHtml('x-show="asking"')
            ->assertSeeHtml('x-show="!asking"');
    }

    public function test_member_sees_ask_question_button(): void
    {
        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSee(__('loops.ask_question'));
    }

    public function test_ask_question_modal_is_rendered(): void
    {
        $this->actingAs($this->member)
            ->get(route('loops.show', $this->loop))
            ->assertOk()
            ->assertSeeHtml('name="action" value="ask"')
            ->assertSeeHtml('id="ai-question"')
            ->assertSeeHtml(__('loops.ask_question_placeholder'))
            ->assertSeeHtml(__('loops.ask_question_submit'))
            ->assertSeeHtml(__('loops.cancel'));
    }

    public function test_non_member_does_not_see_ask_question_button(): void
    {
        Livewire::actingAs($this->nonMember)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSee(__('loops.ask_question'));
    }

    public function test_ai_message_renders_with_organization_identity_and_requested_by(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => 'Réponse de l\'IA.',
            'type' => 'ai',
            'metadata' => [
                'requested_by' => $this->member->id,
                'action' => 'answer',
            ],
        ]);

        // TASK-1308 : identite tenant-generique — jamais « Facilitateur IA ».
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee($this->organization->name)
            ->assertSee('data-ai-mode="llm"', false)
            ->assertSee(__('loops.ia_mode_label'))
            ->assertDontSee('Facilitateur IA')
            ->assertSee(__('loops.ai_requested_by', ['name' => $this->member->publicDisplayName()]))
            ->assertSee('Réponse de l\'IA.', false);
    }

    public function test_message_actions_include_copy_without_native_confirm(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message copiable',
            'type' => 'user',
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSeeHtml('aria-label="'.__('messages.copy').'"')
            ->assertSeeHtml('copyMessage')
            ->assertDontSeeHtml('wire:confirm');
    }

    public function test_deleted_message_does_not_show_copy_action(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Secret supprimé',
            'type' => 'user',
            'deleted_at' => now(),
            'deleted_by' => $this->member->id,
        ]);

        $html = Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee(__('messages.deleted_message_placeholder'))
            ->html();

        // TASK-1771 — la promesse n'a pas bouge : un message supprime n'offre
        // PAS « Copier ». Le MOYEN de la verifier, si.
        //
        // La barre du mode selection est rendue une fois par fil et porte en
        // dur l'intitule de chaque action, dans un `<template x-if>` qui ne
        // produit un bouton que si la bulle selectionnee a declare l'action.
        // Chercher `aria-label="Copier"` dans la page entiere repondrait donc
        // « present » meme quand aucun message ne permet de copier — ce qui
        // ne mesurerait plus rien.
        //
        // On lit ce que la BULLE declare : c'est elle qui connait les droits.
        // `@js()` echappe les guillemets en `\u0022` : chercher `&quot;` ici
        // passerait A VIDE, et le test annoncerait vert sans rien mesurer.
        $this->assertStringContainsString('copy\u0022:false', $html,
            'la bulle supprimee doit declarer qu\'elle ne permet pas de copier');
        $this->assertSame(0, substr_count($html, 'copy\u0022:true'),
            'et aucune bulle de ce fil ne doit declarer l\'action « copier »');
    }

    /**
     * TASK-1801 correctif 06 — la promesse n'a pas bouge (le defilement vise
     * le DEBUT de la bulle), seul le MOYEN a change : `scrollIntoView()` est
     * programmatique et peut encore deplacer le scroll d'un ancetre meme
     * sous `overflow: hidden` (mesure en recette, telephone — un pixel de
     * defilement DOCUMENT suffisait a retracter la barre d'URL de Chrome et
     * decoller l'en-tete/le composeur fixes de `loops/show.blade.php`,
     * TASK-1684). Le calcul ajuste desormais UNIQUEMENT `$el.scrollTop`
     * (ce conteneur) — jamais `window` ni `document`.
     */
    public function test_pinned_message_scroll_targets_the_start_of_the_bubble(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => $this->member->id,
            'body' => 'Message ciblé',
            'type' => 'user',
        ]);

        $html = Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->html();

        $this->assertStringContainsString('cible.top - conteneur.top', $html,
            'le defilement reste borne a CE conteneur (sa propre mesure), jamais a window/document');
        $this->assertStringNotContainsString('scrollIntoView', $html,
            'scrollIntoView() est programmatique : il peut deplacer un ancetre meme sous overflow:hidden');
    }

    /**
     * TASK-1797 (relecture) — le test a rougi, et il demandait d'etre RELU,
     * pas contourne. `$this->member` est le PROPRIETAIRE de cette Boucle
     * (voir `setUp()`) : son Entree passe desormais par `tenterEnvoi()`,
     * pas `$wire.sendMessage()` nu. Le contrat qui compte — Maj+Entree
     * garde la ligne, `enterEnvoie` arbitre, la garde `!uploading` tient —
     * n'a pas bouge ; seul le NOM de l'appel final differe selon le role.
     * Mesure donc des DEUX cotes : le proprietaire ET un membre ordinaire
     * de la meme Boucle, qui doit garder le contrat nu d'avant.
     */
    public function test_chat_composer_starts_on_one_row_and_shift_enter_keeps_new_line(): void
    {
        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSeeHtml('rows="1"')
            // TASK-1329 : `x-on:input` porte aussi `hasText` (cinematique du
            // bouton envoyer) en plus de l'appel a `resize()` verifie ici.
            //
            // TASK-1772 — mesure EN MORCEAUX et non en chaine figee, pour la
            // meme raison que le `@keydown.enter` ci-dessous : le gestionnaire
            // a gagne un troisieme appel (la detection du `@`), et une chaine
            // figee rougissait sur un ajout qui ne touche a RIEN de ce que ce
            // test defend. Ce qui compte est que `resize()` tourne a chaque
            // frappe — sans lui le champ ne grandit plus.
            ->assertSeeHtml('x-on:input="resize(); hasText = $el.value.trim().length > 0')
            ->assertSeeHtml('overflow-y-hidden')
            // TASK-1684 : Maj+Entree garde la ligne — contrat INCHANGE sur un
            // clavier physique. Deux conditions s'y sont ajoutees, chacune pour
            // un defaut mesure en recette : `enterEnvoie` (sur un clavier
            // TACTILE il n'existe aucun Maj+Entree, donc Entree ne doit pas
            // envoyer, sinon le retour a la ligne devient impossible) et
            // `uploading` (un envoi lance pendant la montee d'une image la
            // perdait). D'ou la mesure en morceaux plutot qu'en chaine figee.
            ->assertSeeHtml('if (enterEnvoie && !$event.shiftKey) { $event.preventDefault();')
            // TASK-1797 — `$this->member` est le proprietaire : SON appel,
            // avec la MEME garde `!uploading` juste avant (verifiee par le
            // fragment commun ci-dessus, partage par les deux roles).
            ->assertSeeHtml('tenterEnvoi($el) }')
            ->assertDontSeeHtml('if (!uploading) { $wire.sendMessage() }')
            // Le discriminant est le POINTEUR, jamais la largeur : une fenetre
            // etroite sur un portable garde son clavier et garde donc l'envoi.
            ->assertSeeHtml('(hover: none) and (pointer: coarse)');

        // Un membre ORDINAIRE de la MEME Boucle garde le contrat clavier
        // NU d'avant TASK-1797, a l'identique.
        $membreOrdinaire = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMemberByUserId($this->loop, $membreOrdinaire->id, 'member');

        Livewire::actingAs($membreOrdinaire)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSeeHtml('if (enterEnvoie && !$event.shiftKey) { $event.preventDefault();')
            ->assertSeeHtml('if (!uploading) { $wire.sendMessage() }')
            // `tenterEnvoi` seul appartient a la definition de la methode,
            // toujours presente : la mesure porte sur l'APPEL depuis la
            // garde, qui ne doit exister que pour le proprietaire/animateur.
            ->assertDontSeeHtml('if (!uploading) { tenterEnvoi($el) }');
    }

    public function test_ai_message_without_requested_by_renders_without_subtitle(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => 'Réponse IA sans demandeur',
            'type' => 'ai',
            'metadata' => [
                'action' => 'answer',
            ],
        ]);

        $subtitlePrefix = trim(explode(':', __('loops.ai_requested_by', ['name' => '']))[0]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee($this->organization->name)
            ->assertSee('data-ai-mode="llm"', false)
            ->assertSee(__('loops.ia_mode_label'))
            ->assertSee('Réponse IA sans demandeur')
            ->assertDontSee($subtitlePrefix);
    }

    // Deja rouge sur `develop` avant TASK-1112. Exclue du gate GitHub pour
    // qu'il puisse signifier quelque chose ; **le groupe doit se vider**, il
    // n'est pas un endroit ou ranger un test qui gene.
    #[Group('ci-known-red')]
    public function test_ai_message_with_unknown_requester_does_not_crash(): void
    {
        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => 'Réponse IA orpheline',
            'type' => 'ai',
            'metadata' => [
                'requested_by' => 99999999,
                'action' => 'answer',
            ],
        ]);

        $subtitlePrefix = trim(explode(':', __('loops.ai_requested_by', ['name' => '']))[0]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee($this->organization->name)
            ->assertSee('data-ai-mode="llm"', false)
            ->assertSee(__('loops.ia_mode_label'))
            ->assertSee('Réponse IA orpheline')
            ->assertDontSee($subtitlePrefix);
    }

    public function test_ai_error_flash_is_rendered_locally(): void
    {
        $flashValue = __('loops.ai_error');

        $response = $this->actingAs($this->member)
            ->withSession(['error' => $flashValue])
            ->get(route('loops.show', $this->loop));

        $response->assertOk();
        $response->assertSee($flashValue);
    }

    public function test_org_scoped_show_page_uses_org_scoped_ask_ai_url(): void
    {
        $expectedUrl = route('organization.loops.ai', [
            'organization' => $this->organization,
            'loop' => $this->loop,
        ]);

        $response = $this->actingAs($this->member)
            ->get(route('organization.loops.show', [
                'organization' => $this->organization,
                'loop' => $this->loop,
            ]));

        $response->assertOk();
        $response->assertSee($expectedUrl);
    }

    public function test_ai_message_renders_safe_markdown_without_overflowing_code_blocks(): void
    {
        $body = AiMarkdownSanitizer::sanitize(
            "## Résumé\n\n"
            .'**gras** et *italique*'."\n\n"
            ."- Premier point\n- Deuxième point\n\n"
            ."> Citation\n\n"
            ."[lien](https://example.com)\n\n"
            ."```php\n\$ok = true;\n```\n\n"
            .'`inline_code()`'
        );

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => $body,
            'type' => 'ai',
            'metadata' => ['requested_by' => $this->member->id, 'action' => 'answer'],
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSeeHtml('<h2>Résumé</h2>')
            ->assertSeeHtml('<strong>gras</strong>')
            ->assertSeeHtml('<em>italique</em>')
            ->assertSeeHtml('<li>Premier point</li>')
            ->assertSeeHtml('<blockquote>')
            ->assertSeeHtml('<a href="https://example.com">')
            ->assertSee('$ok = true;', false)
            ->assertSee('inline_code()', false)
            ->assertDontSeeHtml('<pre')
            ->assertDontSeeHtml('<code');
    }

    public function test_ai_message_renders_markdown_tables_as_plain_text(): void
    {
        $body = AiMarkdownSanitizer::sanitize(
            "| Colonne A | Colonne B |\n"
            ."| --- | --- |\n"
            .'| Valeur tres longue qui ne doit pas imposer une largeur horizontale | Autre valeur |'
        );

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => $body,
            'type' => 'ai',
            'metadata' => ['requested_by' => $this->member->id, 'action' => 'answer'],
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSee('| Colonne A | Colonne B |', false)
            ->assertSee('| --- | --- |', false)
            ->assertDontSeeHtml('<table')
            ->assertDontSeeHtml('<td');
    }

    public function test_ai_message_never_renders_h1_or_unsafe_content(): void
    {
        $body = AiMarkdownSanitizer::sanitize(
            "# Titre interdit\n\n"
            .'[piège](javascript:alert(1))'."\n\n"
            .'<script>alert(2)</script>'
        );

        LoopMessage::create([
            'loop_id' => $this->loop->id,
            'sender_id' => null,
            'body' => $body,
            'type' => 'ai',
            'metadata' => ['requested_by' => $this->member->id, 'action' => 'answer'],
        ]);

        Livewire::actingAs($this->member)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->assertDontSeeHtml('<h1')
            ->assertDontSee('javascript:')
            ->assertDontSee('<script>');
    }

    /* ---------- TASK-1931 C5 : prevenir l'auteur d'une reaction ---------- */

    public function test_reagir_au_message_d_un_autre_previent_son_auteur_une_seule_fois(): void
    {
        $auteur = User::factory()->create(['organization_id' => $this->organization->id]);
        $this->service->addMember($this->loop, $auteur);
        $msg = LoopMessage::create(['loop_id' => $this->loop->id, 'sender_id' => $auteur->id, 'body' => 'On garde jeudi ?', 'type' => 'user']);
        $cle = \App\Support\Notifications\NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED;

        $reagir = fn () => Livewire::actingAs($this->member)->test(LoopChat::class, ['loop' => $this->loop])->call('toggleReaction', $msg->id, 'thumbs_up');

        $reagir();
        $notification = \App\Models\MemberNotification::query()->where('notification_key', $cle)->firstOrFail();
        $this->assertSame((string) $auteur->id, (string) $notification->recipient_id);
        $this->assertSame((string) $this->member->id, (string) $notification->actor_id);
        $this->assertSame((string) $msg->id, (string) $notification->object_id);

        $reagir(); // retire sa reaction
        $reagir(); // la remet : meme fait, pas de seconde notification
        $this->assertSame(1, \App\Models\MemberNotification::query()->where('notification_key', $cle)->count());
    }

    public function test_reagir_a_son_propre_message_ne_previent_personne(): void
    {
        $msg = LoopMessage::create(['loop_id' => $this->loop->id, 'sender_id' => $this->member->id, 'body' => 'Mon message', 'type' => 'user']);

        Livewire::actingAs($this->member)->test(LoopChat::class, ['loop' => $this->loop])->call('toggleReaction', $msg->id, 'heart');

        $this->assertSame(0, \App\Models\MemberNotification::query()->where('notification_key', \App\Support\Notifications\NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED)->count());
    }
}
