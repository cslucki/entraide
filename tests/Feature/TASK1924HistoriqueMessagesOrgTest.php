<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1924 L2 (demande Cyril, 01/12) — « Historique de tous les messages »
 * dans l'admin d'organisation : les onglets de /admin/messages (Tous,
 * ChatLoop, Echanges, Messages prives), jamais au-dela de l'Organization.
 */
class TASK1924HistoriqueMessagesOrgTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['slug' => 'org-a-1924', 'is_active' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-b-1924', 'is_active' => true]);
        $this->adminA = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->orgA->update(['admin_id' => $this->adminA->id]);
    }

    private function messages(Organization $org, string $suffixe): void
    {
        $amandine = User::factory()->create(['organization_id' => $org->id, 'first_name' => 'Amandine']);
        $benoit = User::factory()->create(['organization_id' => $org->id]);

        $privee = Transaction::factory()->create([
            'organization_id' => $org->id, 'buyer_id' => $amandine->id, 'seller_id' => $benoit->id,
            'service_id' => null, 'request_id' => null, 'points_proposed' => 0, 'status' => 'pending',
        ]);
        Message::query()->create(['transaction_id' => $privee->id, 'sender_id' => $amandine->id, 'organization_id' => $org->id, 'body' => 'Prive '.$suffixe]);

        $service = Service::factory()->create([
            'organization_id' => $org->id, 'user_id' => $benoit->id,
            'category_id' => Category::factory()->create(['organization_id' => $org->id])->id,
        ]);
        $echange = Transaction::factory()->create([
            'organization_id' => $org->id, 'buyer_id' => $amandine->id, 'seller_id' => $benoit->id,
            'service_id' => $service->id, 'request_id' => null, 'points_proposed' => 20, 'status' => 'pending',
        ]);
        Message::query()->create(['transaction_id' => $echange->id, 'sender_id' => $amandine->id, 'organization_id' => $org->id, 'body' => 'Echange '.$suffixe]);

        $boucle = Loop::factory()->create(['organization_id' => $org->id, 'name' => 'Boucle '.$suffixe, 'visibility' => 'public', 'status' => 'active']);
        LoopMessage::query()->create(['loop_id' => $boucle->id, 'sender_id' => $amandine->id, 'organization_id' => $org->id, 'body' => 'ChatLoop '.$suffixe, 'type' => 'user']);
    }

    private function page(array $parametres = [])
    {
        return $this->actingAs($this->adminA)
            ->get(route('organization.admin.messages', ['organization' => $this->orgA->slug, ...$parametres]))
            ->assertOk();
    }

    public function test_chaque_onglet_montre_sa_nature_de_message_et_rien_d_une_autre_organisation(): void
    {
        $this->messages($this->orgA, 'A');
        $this->messages($this->orgB, 'B');

        $tous = $this->page();
        $tous->assertSeeInOrder(['data-org-admin-messages-tab="all"', 'data-org-admin-messages-tab="chatloop"', 'data-org-admin-messages-tab="exchanges"', 'data-org-admin-messages-tab="private"'], false)
            ->assertSee('Prive A')->assertSee('Echange A')->assertSee('ChatLoop A')->assertSee('Boucle A')
            ->assertSee('data-org-admin-message-row="private"', false)
            ->assertSee('data-org-admin-message-row="exchange"', false)
            ->assertSee('data-org-admin-message-row="chatloop"', false);

        foreach (['all', 'chatloop', 'exchanges', 'private'] as $onglet) {
            $this->page(['filter' => $onglet])
                ->assertDontSee('Prive B')->assertDontSee('Echange B')->assertDontSee('ChatLoop B');
        }

        $this->page(['filter' => 'chatloop'])->assertSee('ChatLoop A')->assertDontSee('Echange A')->assertDontSee('Prive A');
        $this->page(['filter' => 'exchanges'])->assertSee('Echange A')->assertDontSee('Prive A')->assertDontSee('ChatLoop A');
        $this->page(['filter' => 'private'])->assertSee('Prive A')->assertDontSee('Echange A')->assertDontSee('ChatLoop A');

        $this->page(['filter' => 'all', 'search' => 'ChatLoop'])->assertSee('ChatLoop A')->assertDontSee('Echange A');
        // Un filtre inconnu retombe sur « Tous ».
        $this->page(['filter' => 'nimporte'])->assertSee('Echange A')->assertSee('ChatLoop A');
    }

    public function test_un_membre_simple_et_l_admin_d_une_autre_organisation_sont_refuses(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);
        $adminB = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->orgB->update(['admin_id' => $adminB->id]);
        $url = route('organization.admin.messages', ['organization' => $this->orgA->slug]);

        $this->actingAs($membre)->get($url)->assertForbidden();
        // Isolation inter-organisations (T1692) : l'URL d'une autre organisation n'existe pas.
        $this->actingAs($adminB)->get($url)->assertNotFound();
        $this->assertSame('Private messages', trans('navigation.org_admin_messages_tab_private', [], 'en'));
    }
}
