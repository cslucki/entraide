<?php

namespace Tests\Feature;

use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1936 etape 3 — les listes Superadmin bornees a UNE personne, cibles des liens « Superadmin »
 * de la Fiche membre : fil, Boucles (creatrice, membre), messages de Boucle, echanges (acheteur,
 * vendeur), avis (donnes, recus). Chaque liste ne garde que la personne et le DIT (bandeau).
 */
class TASK1936FiltresSuperadminParPersonneTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    private Organization $org;

    private User $cible;

    private User $autre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->superadmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->cible = User::factory()->create(['organization_id' => $this->org->id]);
        $this->autre = User::factory()->create(['organization_id' => $this->org->id]);
    }

    private function liste(string $route, array $params, string $cle): int
    {
        $reponse = $this->actingAs($this->superadmin)->get(route($route, $params))->assertOk();

        if (! empty(array_filter($params, fn ($v) => $v === $this->cible->id))) {
            $reponse->assertSee('data-filtre-personne', false);
        }

        return $reponse->viewData($cle)->total();
    }

    public function test_fil(): void
    {
        foreach ([$this->cible, $this->autre] as $auteur) {
            FeedPost::create([
                'organization_id' => $this->org->id, 'user_id' => $auteur->id, 'type' => FeedPost::TYPE_ANNOUNCEMENT,
                'title' => 'Annonce', 'content' => 'Contenu.', 'status' => FeedPost::STATUS_PUBLISHED, 'published_at' => now(),
            ]);
        }

        $this->assertSame(1, $this->liste('admin.feed', ['user_id' => $this->cible->id], 'posts'));
    }

    public function test_boucles_creees_et_rejointes(): void
    {
        Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $this->cible->id]);
        $rejointe = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $this->autre->id]);
        LoopMember::factory()->create(['loop_id' => $rejointe->id, 'user_id' => $this->cible->id]);

        $this->assertSame(1, $this->liste('admin.loops', ['organization_id' => 'all', 'user_id' => $this->cible->id], 'loops'));
        $this->assertSame(1, $this->liste('admin.loops', ['organization_id' => 'all', 'membre_id' => $this->cible->id], 'loops'));
    }

    public function test_messages_de_boucle(): void
    {
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id]);
        LoopMessage::factory()->create(['loop_id' => $boucle->id, 'sender_id' => $this->cible->id]);
        LoopMessage::factory()->create(['loop_id' => $boucle->id, 'sender_id' => $this->autre->id]);

        // Sans `filter`, le filtre impose l'onglet ChatLoop.
        $this->assertSame(1, $this->liste('admin.messages', ['organization_id' => 'all', 'sender_id' => $this->cible->id], 'messages'));
    }

    public function test_echanges_acheteur_et_vendeur(): void
    {
        Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->cible->id, 'seller_id' => $this->autre->id]);
        Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->autre->id, 'seller_id' => $this->autre->id]);

        $this->assertSame(1, $this->liste('admin.transactions', ['organization_id' => 'all', 'buyer_id' => $this->cible->id], 'transactions'));
        $this->assertSame(0, $this->liste('admin.transactions', ['organization_id' => 'all', 'seller_id' => $this->cible->id], 'transactions'));
    }

    public function test_avis_donnes_et_recus(): void
    {
        $avis = function (User $auteur, User $destinataire): void {
            $echange = Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $auteur->id, 'seller_id' => $destinataire->id]);
            Review::factory()->forTransaction($echange)->create(['organization_id' => $this->org->id, 'reviewer_id' => $auteur->id, 'reviewed_id' => $destinataire->id]);
        };
        $avis($this->cible, $this->autre);
        $avis($this->autre, $this->cible);
        $avis($this->autre, $this->superadmin);

        $this->assertSame(1, $this->liste('admin.reviews', ['organization_id' => 'all', 'reviewer_id' => $this->cible->id], 'reviews'));
        $this->assertSame(1, $this->liste('admin.reviews', ['organization_id' => 'all', 'reviewed_id' => $this->cible->id], 'reviews'));
    }

    public function test_une_valeur_forgee_ne_rend_rien_sans_erreur(): void
    {
        $this->assertSame(0, $this->liste('admin.transactions', ['organization_id' => 'all', 'buyer_id' => 'pas-un-uuid'], 'transactions'));
    }

    public function test_la_fiche_pointe_vers_ces_listes(): void
    {
        $acces = $this->actingAs($this->superadmin)
            ->getJson(route('admin.users.profile-summary', $this->cible))
            ->json('acces');

        $this->assertSame(route('admin.feed', ['user_id' => $this->cible->id]), $acces[__('admin.users_profile_feed')]['superadmin']);
        $this->assertSame(
            route('admin.messages', ['organization_id' => 'all', 'filter' => 'chatloop', 'sender_id' => $this->cible->id]),
            $acces[__('admin.users_profile_loop_messages')]['superadmin'],
        );
        $this->assertSame(route('admin.loops', ['organization_id' => 'all', 'membre_id' => $this->cible->id]), $acces[__('admin.users_profile_memberships')]['superadmin']);
        $this->assertSame(route('admin.reviews', ['organization_id' => 'all', 'reviewed_id' => $this->cible->id]), $acces[__('admin.users_profile_reviews_received')]['superadmin']);
    }
}
