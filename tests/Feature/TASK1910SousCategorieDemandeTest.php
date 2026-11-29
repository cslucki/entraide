<?php

namespace Tests\Feature;

use App\Livewire\Explorer;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1910 C6 — une demande d'aide porte UNE sous-categorie ; l'Explorer
 * filtre les demandes par sous-categorie, fait defiler cette rangee, et la
 * carte entiere mene au detail (sauf le profil).
 */
class TASK1910SousCategorieDemandeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private Category $categorie;

    private Category $categorieSansSous;

    private Skill $qualiopi;

    private Skill $preuves;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1910-c6', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $this->categorieSansSous = Category::factory()->create(['organization_id' => $this->org->id]);
        $this->qualiopi = Skill::factory()->create(['category_id' => $this->categorie->id, 'name' => 'Référentiel Qualiopi']);
        $this->preuves = Skill::factory()->create(['category_id' => $this->categorie->id, 'name' => 'Gestion des preuves']);
    }

    private function envoyer(array $extra = [])
    {
        return $this->actingAs($this->membre)->post(route('organization.requests.store', $this->org->slug), array_merge([
            'title' => 'Relire mon dossier Qualiopi',
            'description' => str_repeat('Je cherche une relecture attentive et structurée avant le dépôt. ', 2),
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 10,
        ], $extra));
    }

    public function test_le_formulaire_propose_les_sous_categories_en_choix_unique(): void
    {
        $html = $this->actingAs($this->membre)->get(route('organization.requests.create', $this->org->slug))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-request-subcategory="'.$this->categorie->id.'"', $html);
        $this->assertStringNotContainsString('data-request-subcategory="'.$this->categorieSansSous->id.'"', $html);
        $this->assertSame(2, substr_count($html, 'type="radio" name="skill_id"'), 'Des boutons radio : une seule sous-categorie.');
    }

    public function test_la_demande_enregistre_sa_sous_categorie(): void
    {
        $this->envoyer(['skill_id' => $this->preuves->id])->assertSessionHasNoErrors();

        $this->assertSame($this->preuves->id, ServiceRequest::withoutGlobalScopes()->first()->skill_id);
    }

    public function test_la_sous_categorie_est_obligatoire_si_la_categorie_en_propose(): void
    {
        $this->envoyer()->assertSessionHasErrors('skill_id');
        $this->assertSame(0, ServiceRequest::withoutGlobalScopes()->count());
    }

    public function test_une_categorie_sans_sous_categorie_n_en_exige_aucune(): void
    {
        $this->envoyer(['category_id' => $this->categorieSansSous->id])->assertSessionHasNoErrors();
        $this->assertNull(ServiceRequest::withoutGlobalScopes()->first()->skill_id);
    }

    public function test_une_sous_categorie_d_une_autre_categorie_est_refusee(): void
    {
        $etrangere = Skill::factory()->create(['category_id' => $this->categorieSansSous->id]);

        $this->envoyer(['skill_id' => $etrangere->id])->assertSessionHasErrors('skill_id');
        $this->envoyer(['skill_id' => [$this->qualiopi->id, $this->preuves->id]])->assertSessionHasErrors('skill_id');
    }

    public function test_la_modification_change_la_sous_categorie(): void
    {
        $demande = ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->membre->id, 'category_id' => $this->categorie->id, 'skill_id' => $this->qualiopi->id]);

        $this->actingAs($this->membre)->get(route('organization.requests.edit', [$this->org->slug, $demande]))
            ->assertOk()->assertSee("selectedSkill: '".$this->qualiopi->id."'", false);

        $this->actingAs($this->membre)->put(route('organization.requests.update', [$this->org->slug, $demande]), [
            'title' => $demande->title.' modifiee',
            'description' => str_repeat('Une description suffisamment longue pour la regle. ', 3),
            'category_id' => $this->categorie->id,
            'skill_id' => $this->preuves->id,
            'delivery_mode' => 'remote',
            'budget_min' => 10,
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->preuves->id, $demande->fresh()->skill_id);
    }

    public function test_l_explorer_filtre_les_demandes_par_sous_categorie(): void
    {
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->membre->id, 'category_id' => $this->categorie->id, 'skill_id' => $this->qualiopi->id, 'title' => 'Demande Qualiopi', 'status' => 'open']);
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->membre->id, 'category_id' => $this->categorie->id, 'skill_id' => $this->preuves->id, 'title' => 'Demande Preuves', 'status' => 'open']);

        $this->actingAs($this->membre);
        Livewire::test(Explorer::class)
            ->set('tab', 'requests')
            ->call('toggleCategory', $this->categorie->id)
            ->assertSee('data-explorer-skills', false)
            ->call('toggleSkill', $this->qualiopi->id)
            ->assertSee('Demande Qualiopi')
            ->assertDontSee('Demande Preuves');
    }

    public function test_la_carte_entiere_mene_au_detail_sauf_le_profil(): void
    {
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->membre->id, 'category_id' => $this->categorie->id, 'status' => 'open']);
        Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->membre->id, 'category_id' => $this->categorie->id, 'status' => 'active']);

        $this->actingAs($this->membre);
        foreach (['requests', 'services'] as $onglet) {
            $html = Livewire::test(Explorer::class)->set('tab', $onglet)->html();
            $this->assertStringContainsString('after:absolute after:inset-0', $html, $onglet);
            $this->assertMatchesRegularExpression('/data-explorer-card-profile\s+class="relative z-10/', $html, $onglet);
        }
    }
}
