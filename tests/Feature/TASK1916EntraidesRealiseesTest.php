<?php

namespace Tests\Feature;

use App\Livewire\Explorer;
use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopMarketplaceLink;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1916 C3 — l'onglet « Entraides réalisées » de l'Explorer : une fiche
 * par demande ou proposition qui compte au moins un échange terminé, avec ses
 * personnes, sa note (avis modérés exclus), et le nom d'une Boucle privée
 * réservé à ses membres.
 */
class TASK1916EntraidesRealiseesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Category $categorie;

    private Skill $competence;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['slug' => 'org-1916-c3', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $this->competence = Skill::factory()->create(['category_id' => $this->categorie->id, 'name' => 'Préparation aux audits']);
    }

    private function membre(string $prenom): User
    {
        return User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => 'Recette']);
    }

    private function demande(User $auteur, string $titre): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $auteur->id, 'category_id' => $this->categorie->id,
            'skill_id' => $this->competence->id, 'title' => $titre, 'description' => 'Le detail de la demande.', 'status' => 'open',
        ]);
    }

    private function echange(array $attributs, string $statut = 'completed'): Transaction
    {
        return Transaction::factory()->create(array_merge([
            'organization_id' => $this->org->id, 'status' => $statut, 'points_agreed' => 30,
            'completed_at' => $statut === 'completed' ? now() : null,
        ], $attributs));
    }

    private function avis(Transaction $echange, int $note, ?string $commentaire, int $ilYaJours, bool $masque = false): void
    {
        $avis = Review::factory()->create([
            'transaction_id' => $echange->id, 'reviewer_id' => $echange->buyer_id, 'reviewed_id' => $echange->seller_id,
            'rating' => $note, 'comment' => $commentaire, 'organization_id' => $this->org->id,
        ]);
        DB::table('reviews')->where('id', $avis->id)->update([
            'created_at' => now()->subDays($ilYaJours), 'hidden_at' => $masque ? now() : null,
        ]);
    }

    private function onglet(User $lecteur)
    {
        $this->actingAs($lecteur);

        return Livewire::test(Explorer::class)->set('tab', 'completed');
    }

    public function test_une_demande_entre_des_son_premier_echange_termine_meme_encore_ouverte(): void
    {
        $nadia = $this->membre('Nadia');
        $julien = $this->membre('Julien');
        $sophie = $this->membre('Sophie');
        $aidee = $this->demande($nadia, 'Préparer l’audit Qualiopi');
        $sansFin = $this->demande($nadia, 'Demande sans echange termine');

        $this->echange(['request_id' => $aidee->id, 'buyer_id' => $nadia->id, 'seller_id' => $julien->id]);
        $this->echange(['request_id' => $aidee->id, 'buyer_id' => $nadia->id, 'seller_id' => $sophie->id], 'accepted');
        $this->echange(['request_id' => $sansFin->id, 'buyer_id' => $nadia->id, 'seller_id' => $sophie->id], 'accepted');
        $this->echange(['buyer_id' => $nadia->id, 'seller_id' => $sophie->id]); // echange direct, sans titre

        $html = $this->onglet($julien)->html();

        $this->assertSame(1, substr_count($html, 'data-entraide-realisee='), 'Une seule fiche : la demande au premier echange termine.');
        $this->assertStringContainsString('data-entraide-realisee="d-'.$aidee->id.'"', $html);
        $this->assertSame('open', $aidee->fresh()->status, 'La demande reste ouverte a d autres aidants.');
        $this->assertStringContainsString('data-entraide-auteur>Nadia Recette<', $html);
        $this->assertStringContainsString('data-entraide-autres-libelle>Personne aidante<', $html);
        $this->assertStringContainsString('Julien Recette', $html);
        $this->assertStringNotContainsString('Sophie Recette', $html, 'Un echange seulement accepte ne compte pas.');
        $this->assertStringContainsString('data-entraide-competence>Préparation aux audits<', $html);
        $this->assertStringContainsString('data-entraide-boucle-aucune>Tout le monde<', $html);
        $this->assertStringContainsString('Pas encore évaluée', $html);
        $this->assertStringContainsString('data-entraide-description>Le detail de la demande.<', $html);
        $this->assertStringNotContainsString('wire:model.live="sortBy"', $html, 'Pas de tri sur les archives.');
    }

    public function test_une_proposition_regroupe_ses_personnes_aidees_et_sa_note_sans_les_avis_moderes(): void
    {
        $thomas = $this->membre('Thomas');
        $proposition = Service::factory()->forUser($thomas)->create([
            'organization_id' => $this->org->id, 'category_id' => $this->categorie->id, 'title' => 'Atelier prompts',
        ]);
        $proposition->skills()->attach($this->competence->id);

        $ines = $this->membre('Ines');
        $paul = $this->membre('Paul');
        $marc = $this->membre('Marc');
        $this->avis($this->echange(['service_id' => $proposition->id, 'buyer_id' => $ines->id, 'seller_id' => $thomas->id]), 5, 'Concret et utile.', 1);
        $this->avis($this->echange(['service_id' => $proposition->id, 'buyer_id' => $paul->id, 'seller_id' => $thomas->id]), 4, 'Bien.', 3);
        $this->avis($this->echange(['service_id' => $proposition->id, 'buyer_id' => $marc->id, 'seller_id' => $thomas->id]), 1, 'COMMENTAIRE MASQUE', 0, masque: true);

        $html = $this->onglet($ines)->html();

        $this->assertStringContainsString('data-entraide-realisee="s-'.$proposition->id.'" data-entraide-type="service"', $html);
        $this->assertStringContainsString('data-entraide-auteur>Thomas Recette<', $html);
        $this->assertStringContainsString('data-entraide-autres-libelle>3 personnes aidées<', $html);
        $this->assertStringContainsString('data-entraide-note="4,5"', $html, 'Moyenne des seuls avis visibles : (5 + 4) / 2.');
        $this->assertStringContainsString('2 évaluations', $html);
        $this->assertStringContainsString('« Concret et utile. »', $html, 'Le commentaire visible le plus recent.');
        $this->assertStringNotContainsString('COMMENTAIRE MASQUE', $html);
    }

    public function test_le_nom_d_une_boucle_privee_n_est_donne_qu_a_ses_membres(): void
    {
        $nadia = $this->membre('Nadia');
        $julien = $this->membre('Julien');
        $exterieur = $this->membre('Exterieur');
        $demande = $this->demande($nadia, 'Demande posee dans une Boucle privee');
        $this->echange(['request_id' => $demande->id, 'buyer_id' => $nadia->id, 'seller_id' => $julien->id]);

        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => 'Referents qualite', 'visibility' => 'private', 'created_by' => $nadia->id]);
        LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $julien->id, 'organization_id' => $this->org->id]);
        LoopMarketplaceLink::create(['organization_id' => $this->org->id, 'loop_id' => $boucle->id, 'added_by' => $nadia->id, 'service_request_id' => $demande->id]);

        $this->assertStringContainsString('Referents qualite', $this->onglet($julien)->html());

        $html = $this->onglet($exterieur)->html();
        $this->assertStringContainsString('data-entraide-realisee="d-'.$demande->id.'"', $html, 'L entraide reste visible.');
        $this->assertStringNotContainsString('Referents qualite', $html);
        $this->assertStringContainsString('Boucle privée', $html);
    }

    public function test_la_pagination_est_progressive(): void
    {
        $nadia = $this->membre('Nadia');
        $julien = $this->membre('Julien');
        foreach (['Premiere', 'Seconde'] as $i => $titre) {
            $demande = $this->demande($nadia, $titre);
            $this->echange(['request_id' => $demande->id, 'buyer_id' => $nadia->id, 'seller_id' => $julien->id, 'completed_at' => now()->subDays($i)]);
        }

        $this->actingAs($julien);
        $page = Livewire::test(Explorer::class)->set('tab', 'completed')->set('perPage', 1);

        $this->assertSame(1, substr_count($page->html(), 'data-entraide-realisee='));
        $page->assertSee('data-entraides-plus', false)->assertSee('Premiere');

        $page->call('loadMore');
        $this->assertSame(2, substr_count($page->html(), 'data-entraide-realisee='));
        $page->assertDontSee('data-entraides-plus', false);
    }
}
