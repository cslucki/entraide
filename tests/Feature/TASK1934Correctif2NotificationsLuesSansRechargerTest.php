<?php

namespace Tests\Feature;

use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TASK-1934 correctif 2 (demande Cyril, 04/12) — lire une notification, la
 * remettre en non lue ou tout lire se fait sans recharger la page : les trois
 * gestes repondent en JSON avec le compte exact (la page n'a plus qu'a
 * changer l'etat de la ligne), et restent des redirections sans JavaScript.
 * La page dit « Lu » / « Non lue » sur chaque ligne et « Toutes lues » quand
 * il n'y a plus rien a lire.
 */
class TASK1934Correctif2NotificationsLuesSansRechargerTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $alice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->alice = User::factory()->create(['organization_id' => $this->org->id]);
    }

    private function emettre(): MemberNotification
    {
        return (new NotificationEmitter)->emit(
            notificationKey: NotificationCatalogue::LOOP_INVITATION,
            organization: $this->org,
            recipient: $this->alice,
            eventId: (string) Str::uuid(),
            objectType: 'loop_invitation',
            objectId: (string) Str::uuid(),
        );
    }

    public function test_lire_en_json_rend_le_compte_exact_et_marque_lu(): void
    {
        $a = $this->emettre();
        $this->emettre();

        $this->actingAs($this->alice)->postJson(route('notifications.read', ['notification' => $a->id]))
            ->assertOk()
            ->assertExactJson(['count' => 1]);

        $this->assertNotNull($a->fresh()->read_at);
    }

    public function test_remettre_en_non_lu_en_json_rend_le_compte(): void
    {
        $a = $this->emettre();
        $a->markAsReadFor((string) $this->org->id, (string) $this->alice->id);

        $this->actingAs($this->alice)->postJson(route('notifications.unread', ['notification' => $a->id]))
            ->assertOk()
            ->assertExactJson(['count' => 1]);

        $this->assertNull($a->fresh()->read_at);
    }

    public function test_tout_lire_en_json_rend_zero(): void
    {
        $this->emettre();
        $this->emettre();

        $this->actingAs($this->alice)->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertExactJson(['count' => 0]);

        $this->assertSame(0, $this->alice->unreadNotificationsCount((string) $this->org->id));
    }

    public function test_sans_json_les_gestes_redirigent_comme_avant(): void
    {
        $a = $this->emettre();

        $this->actingAs($this->alice)->from(route('notifications.index'))
            ->post(route('notifications.read', ['notification' => $a->id]))
            ->assertRedirect(route('notifications.index'));
    }

    public function test_la_page_dit_lu_ou_non_lue_et_toutes_lues(): void
    {
        $a = $this->emettre();

        $page = $this->actingAs($this->alice)->get(route('notifications.index', ['filtre' => 'toutes']))->assertOk();
        $page->assertSee('data-notification-state-badge', false)
            ->assertSee(__('notifications.unread_badge'))
            ->assertSee('data-notifications-ajax="read"', false);
        // Il reste une notification a lire : « Toutes lues » est cache.
        $this->assertMatchesRegularExpression('/<span data-notifications-all-read\s+class="hidden /', $page->getContent());

        $a->markAsReadFor((string) $this->org->id, (string) $this->alice->id);

        $page = $this->actingAs($this->alice)->get(route('notifications.index', ['filtre' => 'toutes']))->assertOk();
        $page->assertSee(__('notifications.read_badge'))
            ->assertSee('data-notifications-ajax="unread"', false);
        // Plus rien a lire : « Toutes lues » est visible, le bouton « Tout marquer » cache.
        $this->assertDoesNotMatchRegularExpression('/<span data-notifications-all-read\s+class="hidden /', $page->getContent());
        $this->assertStringContainsString(__('notifications.all_read'), $page->getContent());
    }
}
