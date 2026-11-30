<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopHelpRequestRelay;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1916 C4 — une demande d'aide s'envoie dans plusieurs Boucles ; hors des
 * Boucles qu'on tient (ou qu'on administre), l'envoi attend la validation du
 * proprietaire ou d'un administrateur.
 */
class TASK1916RelaisDemandeBouclesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Category $categorie;

    private User $olivia; // proprietaire de la Boucle A

    private User $marc;   // auteur, proprietaire de la Boucle B, simple membre de A

    private User $lea;    // simple membre de A et B

    private User $adminOrg;

    private Loop $boucleA;

    private Loop $boucleB;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['slug' => 'org-1916-c4', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);

        foreach (['olivia' => 'Olivia', 'marc' => 'Marc', 'lea' => 'Lea', 'adminOrg' => 'Adele'] as $propriete => $prenom) {
            $this->{$propriete} = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => 'Recette']);
        }
        $this->org->update(['admin_id' => $this->adminOrg->id]);

        $this->boucleA = $this->boucle('Boucle Alpha', $this->olivia, [$this->marc, $this->lea]);
        $this->boucleB = $this->boucle('Boucle Beta', $this->marc, [$this->lea]);
    }

    private function boucle(string $nom, User $proprietaire, array $membres): Loop
    {
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => $nom, 'visibility' => 'public', 'created_by' => $proprietaire->id]);
        LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $proprietaire->id, 'role' => 'owner', 'organization_id' => $this->org->id]);
        foreach ($membres as $membre) {
            LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $membre->id, 'organization_id' => $this->org->id]);
        }

        return $boucle;
    }

    private function publier(User $auteur, string $titre, array $boucles)
    {
        return $this->actingAs($auteur)->post(route('organization.requests.store', $this->org->slug), [
            'title' => $titre,
            'description' => str_repeat('Je cherche une relecture attentive et structurée avant le dépôt. ', 2),
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 10,
            'relay_loop_ids' => array_map(fn (Loop $b) => $b->id, $boucles),
        ]);
    }

    private function projections(Loop $boucle): int
    {
        return LoopMessage::withoutGlobalScopes()->where('loop_id', $boucle->id)->where('type', 'help_request')->count();
    }

    private function notifications(User $destinataire, string $cle): int
    {
        return MemberNotification::withoutGlobalScopes()->where('recipient_id', $destinataire->id)->where('notification_key', $cle)->count();
    }

    public function test_le_formulaire_propose_plusieurs_boucles_et_signale_celles_qui_attendent_une_validation(): void
    {
        $html = $this->actingAs($this->marc)->get(route('organization.requests.create', $this->org->slug))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'name="relay_loop_ids[]"'));
        $this->assertSame(1, substr_count($html, 'data-relay-loop-approval'), 'Seule la Boucle Alpha, que Marc ne tient pas, attend une validation.');
        $this->assertStringNotContainsString('<select id="relay_loop_id"', $html);
    }

    public function test_l_envoi_part_dans_la_boucle_qu_on_tient_et_attend_dans_l_autre(): void
    {
        $this->publier($this->marc, 'Relire mon dossier Qualiopi', [$this->boucleA, $this->boucleB])
            ->assertRedirect(route('organization.dashboard.requests', $this->org->slug))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Boucle Beta') && str_contains($m, 'En attente de validation pour : Boucle Alpha'));

        $this->assertSame(1, $this->projections($this->boucleB), 'Marc tient la Boucle Beta : envoi direct.');
        $this->assertSame(0, $this->projections($this->boucleA), 'Rien ne part dans Alpha avant validation.');
        $this->assertSame(LoopHelpRequestRelay::STATUS_PENDING, LoopHelpRequestRelay::where('loop_id', $this->boucleA->id)->value('status'));
        $this->assertSame(1, $this->notifications($this->olivia, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_PENDING));
        $this->assertSame(0, $this->notifications($this->lea, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_PENDING));
        $this->assertSame(1, $this->notifications($this->lea, NotificationCatalogue::LOOP_HELP_REQUEST_CREATED), 'Lea n est prevenue que pour Beta.');
    }

    public function test_le_proprietaire_valide_depuis_sa_boucle_et_un_simple_membre_ne_le_peut_pas(): void
    {
        $this->publier($this->marc, 'Relire mon dossier Qualiopi', [$this->boucleA]);
        $relais = LoopHelpRequestRelay::firstOrFail();

        $this->actingAs($this->olivia)->get(route('organization.loops.show', [$this->org->slug, $this->boucleA]))
            ->assertOk()->assertSee('data-relais="'.$relais->id.'"', false);
        $this->actingAs($this->lea)->get(route('organization.loops.show', [$this->org->slug, $this->boucleA]))
            ->assertOk()->assertDontSee('data-relais="'.$relais->id.'"', false);

        $this->actingAs($this->lea)->post(route('organization.help-relays.approve', [$this->org->slug, $relais->id]))->assertForbidden();
        $this->assertSame(0, $this->projections($this->boucleA));

        $this->actingAs($this->olivia)->post(route('organization.help-relays.approve', [$this->org->slug, $relais->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, $this->projections($this->boucleA));
        $this->assertSame(LoopHelpRequestRelay::STATUS_APPROVED, $relais->fresh()->status);
        $this->assertSame($this->olivia->id, $relais->fresh()->decided_by);
        $this->assertSame(1, $this->notifications($this->marc, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_APPROVED));
        $this->assertSame(1, $this->notifications($this->lea, NotificationCatalogue::LOOP_HELP_REQUEST_CREATED), 'Les membres sont prevenus a la validation.');

        $this->actingAs($this->olivia)->post(route('organization.help-relays.approve', [$this->org->slug, $relais->id]))
            ->assertSessionHas('info');
        $this->assertSame(1, $this->projections($this->boucleA), 'Valider deux fois n envoie pas deux fois.');
    }

    public function test_le_superadmin_refuse_depuis_sa_page_et_l_admin_d_organisation_voit_la_sienne(): void
    {
        $superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->publier($this->marc, 'Demande a refuser', [$this->boucleA]);
        $relais = LoopHelpRequestRelay::firstOrFail();

        $this->actingAs($this->adminOrg)->get(route('organization.admin.requests-moderation', $this->org->slug))
            ->assertOk()->assertSee('Demande a refuser');
        $this->actingAs($this->adminOrg)->get(route('organization.admin.dashboard', $this->org->slug))
            ->assertOk()->assertSee('data-relais="'.$relais->id.'"', false);
        $this->actingAs($superAdmin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('data-relais="'.$relais->id.'"', false);

        $this->actingAs($superAdmin)->get(route('admin.requests-moderation'))->assertOk()->assertSee('Demande a refuser');
        $this->actingAs($superAdmin)->post(route('admin.requests-moderation.reject', $relais->id))->assertSessionHas('success');

        $this->assertSame(LoopHelpRequestRelay::STATUS_REJECTED, $relais->fresh()->status);
        $this->assertSame(0, $this->projections($this->boucleA));
        $this->assertSame(1, $this->notifications($this->marc, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_REJECTED));
        $this->assertSame(0, $this->notifications($this->lea, NotificationCatalogue::LOOP_HELP_REQUEST_CREATED));

        $this->actingAs($superAdmin)->get(route('admin.dashboard'))
            ->assertOk()->assertDontSee('data-marqueur="relais-demandes-aide"', false);
    }

    public function test_l_admin_d_organisation_envoie_directement(): void
    {
        LoopMember::factory()->create(['loop_id' => $this->boucleA->id, 'user_id' => $this->adminOrg->id, 'organization_id' => $this->org->id]);

        $this->publier($this->adminOrg, 'Annonce de l admin', [$this->boucleA])
            ->assertRedirect(route('organization.loops.show', [$this->org->slug, $this->boucleA]));

        $this->assertSame(1, $this->projections($this->boucleA));
        $this->assertSame(0, LoopHelpRequestRelay::count());
        $this->assertSame(1, ServiceRequest::withoutGlobalScopes()->count());
    }
}
