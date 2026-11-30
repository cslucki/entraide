<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1919 — depuis T1916, une demande d'aide est « ouverte » jusqu'a ce que
 * son auteur la declare pourvue (« clôturée ») : le formulaire d'edition du
 * SuperAdmin ne propose plus « En cours » et le serveur refuse `in_progress`.
 */
class TASK1919StatutInProgressRetireTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create();
        $categorie = Category::factory()->create(['organization_id' => $org->id]);
        $auteur = User::factory()->create(['organization_id' => $org->id]);
        $this->superAdmin = User::factory()->create(['is_admin' => true]);
        $this->demande = ServiceRequest::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $auteur->id,
            'category_id' => $categorie->id,
            'title' => 'Demande 1919',
            'status' => 'open',
        ]);
    }

    private function champs(string $statut): array
    {
        return [
            'title' => 'Demande 1919 modifiee',
            'description' => 'Description de la demande modifiee par le SuperAdmin.',
            'category_id' => $this->demande->category_id,
            'delivery_mode' => 'remote',
            'budget_min' => 20,
            'status' => $statut,
        ];
    }

    public function test_le_formulaire_ne_propose_plus_en_cours(): void
    {
        $html = $this->actingAs($this->superAdmin)
            ->get(route('admin.requests.edit', $this->demande->id))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<option value="open"', $html);
        $this->assertStringContainsString('<option value="closed"', $html);
        $this->assertStringNotContainsString('value="in_progress"', $html);
    }

    public function test_une_requete_directe_avec_in_progress_est_refusee(): void
    {
        $this->actingAs($this->superAdmin)
            ->from(route('admin.requests.edit', $this->demande->id))
            ->put(route('admin.requests.update', $this->demande->id), $this->champs('in_progress'))
            ->assertRedirect(route('admin.requests.edit', $this->demande->id))
            ->assertSessionHasErrors('status');

        $this->demande->refresh();
        $this->assertSame('open', $this->demande->status);
        $this->assertSame('Demande 1919', $this->demande->title, 'Rien n est ecrit quand la validation echoue.');
    }

    public function test_les_statuts_ouverte_et_cloturee_restent_modifiables(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('admin.requests.update', $this->demande->id), $this->champs('closed'))
            ->assertRedirect(route('admin.requests'))
            ->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->demande->fresh()->status);

        $this->actingAs($this->superAdmin)
            ->put(route('admin.requests.update', $this->demande->id), $this->champs('open'))
            ->assertRedirect(route('admin.requests'))
            ->assertSessionHasNoErrors();
        $this->assertSame('open', $this->demande->fresh()->status);
        $this->assertSame('Demande 1919 modifiee', $this->demande->fresh()->title);
    }

    public function test_seul_le_superadmin_modifie_une_demande(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->demande->organization_id]);

        $this->actingAs($membre)->get(route('admin.requests.edit', $this->demande->id))->assertForbidden();
        $this->actingAs($membre)
            ->put(route('admin.requests.update', $this->demande->id), $this->champs('closed'))
            ->assertForbidden();

        $this->assertSame('open', $this->demande->fresh()->status);
    }
}
