<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Entraide\TempsPartage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TASK-1916 C2 — plusieurs aidants pour une demande d'aide (decision Cyril).
 *
 * La demande reste ouverte apres une acceptation ; seul son auteur la declare
 * pourvue. Une proposition declinee peut etre reprise (« Continuer
 * l'echange ») tant que la demande n'est pas pourvue. Chaque acceptation verifie
 * que le solde couvre AUSSI les echanges deja acceptes : pas de decouvert.
 */
class TASK1916PlusieursAidantsParDemandeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $demandeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create(['slug' => 'org-1916', 'is_active' => true, 'is_public' => true]);
        $this->demandeur = $this->membre(500);

        Http::preventStrayRequests();
        Http::fake();
    }

    private function membre(int $points = 500): User
    {
        return User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
            'points_balance' => $points,
        ]);
    }

    private function demande(string $status = 'open'): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'user_id' => $this->demandeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => $status,
            'title' => 'Demande a plusieurs aidants',
        ]);
    }

    private function echange(ServiceRequest $demande, User $aidant, string $status, int $points = 20): Transaction
    {
        return Transaction::factory()->create([
            'organization_id' => $this->organization->id,
            'request_id' => $demande->id,
            'buyer_id' => $this->demandeur->id,
            'seller_id' => $aidant->id,
            'points_proposed' => $points,
            'points_agreed' => $status === 'pending' || $status === 'refused' ? null : $points,
            'status' => $status,
        ]);
    }

    private function geste(User $qui, string $nom, Transaction $echange): TestResponse
    {
        return $this->actingAs($qui)->patch(route('organization.transactions.'.$nom, [
            'organization' => $this->organization->slug,
            'transaction' => $echange,
        ]));
    }

    public function test_continuer_l_echange_remet_une_proposition_declinee_en_attente(): void
    {
        $demande = $this->demande();
        $declinee = $this->echange($demande, $this->membre(), 'refused');

        $this->geste($this->demandeur, 'resume', $declinee)->assertRedirect()->assertSessionHas('success');

        $this->assertSame('pending', $declinee->fresh()->status);
        $this->assertSame(1, Message::where('transaction_id', $declinee->id)->where('body', __('messages.systeme.echange_repris'))->count());

        // Puis le geste habituel l'accepte.
        $this->geste($this->demandeur, 'approve', $declinee->fresh())->assertRedirect()->assertSessionMissing('error');
        $this->assertSame('accepted', $declinee->fresh()->status);
    }

    public function test_continuer_l_echange_est_refuse_sur_une_demande_pourvue_ou_a_l_aidant(): void
    {
        $aidant = $this->membre();
        $declinee = $this->echange($this->demande(), $aidant, 'refused');

        $this->geste($aidant, 'resume', $declinee)->assertForbidden();

        $surPourvue = $this->echange($this->demande('closed'), $this->membre(), 'refused');
        $this->geste($this->demandeur, 'resume', $surPourvue)->assertForbidden();

        $this->assertSame('refused', $declinee->fresh()->status);
        $this->assertSame('refused', $surPourvue->fresh()->status);
    }

    public function test_continuer_l_echange_ne_double_pas_un_echange_deja_vivant_avec_la_meme_personne(): void
    {
        $demande = $this->demande();
        $aidant = $this->membre();
        $declinee = $this->echange($demande, $aidant, 'refused');
        $this->echange($demande, $aidant, 'pending');

        $this->geste($this->demandeur, 'resume', $declinee)->assertRedirect()->assertSessionHas('error', __('requests.lifecycle.exchange_already_active'));

        $this->assertSame('refused', $declinee->fresh()->status);
    }

    /** Pas de decouvert : le solde doit couvrir l'echange ET ceux deja acceptes. */
    public function test_une_acceptation_compte_les_points_deja_engages(): void
    {
        $this->demandeur->forceFill(['points_balance' => 40])->save();
        $demande = $this->demande();
        $premiere = $this->echange($demande, $this->membre(), 'pending');
        $seconde = $this->echange($demande, $this->membre(), 'pending');
        $troisieme = $this->echange($demande, $this->membre(), 'pending');

        $this->geste($this->demandeur, 'approve', $premiere)->assertSessionMissing('error');
        $this->geste($this->demandeur, 'approve', $seconde)->assertSessionMissing('error');
        $this->geste($this->demandeur, 'approve', $troisieme)->assertSessionHas('error', __('requests.lifecycle.insufficient_balance'));

        $this->assertSame('accepted', $seconde->fresh()->status);
        $this->assertSame('pending', $troisieme->fresh()->status);
    }

    public function test_la_page_detail_montre_les_aidants_et_offre_pourvue_et_continuer(): void
    {
        $demande = $this->demande();
        $aidant = $this->membre();
        $declinee = $this->echange($demande, $aidant, 'refused');

        $html = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->organization->slug, 'serviceRequest' => $demande]))
            ->assertOk()
            ->getContent();

        // TASK-1935 P24 — la page de suivi est la fiche de la demande : « Cloturer » (`data-request-close`).
        $this->assertStringContainsString('data-request-close', $html);
        $this->assertStringContainsString(e($aidant->full_name), $html);
        $this->assertStringContainsString('data-request-respondent-resume', $html);
        $this->assertStringContainsString(route('organization.transactions.resume', ['organization' => $this->organization->slug, 'transaction' => $declinee]), $html);
    }

    /** Liste « Mes demandes d'aide » : des boutons, « pourvue » offert, plus de « Voir tout ». */
    public function test_la_liste_offre_pourvue_en_bouton_et_montre_les_demandes_pourvues(): void
    {
        $ouverte = $this->demande();
        $pourvue = $this->demande('closed');

        $html = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests', ['organization' => $this->organization->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-request-mark-fulfilled="'.$ouverte->id.'"', $html);
        $this->assertStringNotContainsString('data-request-mark-fulfilled="'.$pourvue->id.'"', $html);
        $this->assertStringContainsString('data-request-state="closed"', $html);
        $this->assertStringNotContainsString('>'.e(__('dashboard.view_all')).'<', $html);
        $this->assertStringNotContainsString('>'.e(__('dashboard.table_delivery_mode')).'</th>', $html);
        $this->assertStringNotContainsString('>'.e(__('dashboard.table_attachments')).'</th>', $html);
    }

    /** Propositions d'aide : meme design (bouton, sans « Voir tout », colonnes allegees, carte des aides). */
    public function test_les_pages_propositions_d_aide_suivent_le_meme_design(): void
    {
        $aide = $this->membre();
        $service = Service::factory()->create([
            'user_id' => $this->demandeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => 'active',
        ]);
        Transaction::factory()->create([
            'organization_id' => $this->organization->id,
            'service_id' => $service->id,
            'buyer_id' => $aide->id,
            'seller_id' => $this->demandeur->id,
            'status' => 'pending',
        ]);

        $liste = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.services', ['organization' => $this->organization->slug]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('data-service-actions="'.$service->id.'"', $liste);
        $this->assertStringNotContainsString('>'.e(__('dashboard.view_all')).'<', $liste);
        $this->assertStringNotContainsString('>'.e(__('dashboard.table_delivery_mode')).'</th>', $liste);

        $detail = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.services.detail', ['organization' => $this->organization->slug, 'service' => $service]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString(e(__('dashboard.service_status.active')), $detail);
        $this->assertStringContainsString(e($aide->full_name), $detail);
        $this->assertStringContainsString('data-respondent-status="pending"', $detail);
    }

    /** Le TEMPS en minutes (listes), puis son equivalent en points (details) ; « personnes aidantes / aidees ». */
    public function test_le_temps_en_minutes_et_les_personnes_aidantes_ou_aidees(): void
    {
        $demande = $this->demande();
        $demande->forceFill(['budget_min' => 20, 'budget_max' => 30])->save();
        $vide = $this->demande();
        $this->echange($demande, $this->membre(), 'pending', 25);

        $liste = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests', ['organization' => $this->organization->slug]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('>'.e(__('dashboard.table_time')).'</th>', $liste);
        $this->assertStringContainsString(e(TempsPartage::fourchette(20, 30)), $liste);
        $this->assertStringContainsString(e(trans_choice('dashboard.helpers_count', 1)), $liste);

        $detail = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->organization->slug, 'serviceRequest' => $demande]))
            ->assertOk()->getContent();
        // TASK-1935 P24 — le temps de la fiche : « 20 min – 30 min », puis les points.
        $this->assertStringContainsString(e(TempsPartage::duree(20, offertSiZero: false).' – '.TempsPartage::duree(30, offertSiZero: false)), $detail);
        $this->assertStringContainsString(e(trans_choice('dashboard.helpers', 1)).'</h3>', $detail);
        $this->assertStringContainsString(e(TempsPartage::minutesEtPoints(25)), $detail);

        $sansAidant = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->organization->slug, 'serviceRequest' => $vide]))
            ->assertOk()->getContent();
        $this->assertStringNotContainsString(e(trans_choice('dashboard.helpers', 1)).'</h3>', $sansAidant);
        $this->assertStringNotContainsString(e(trans_choice('dashboard.helpers', 2)).'</h3>', $sansAidant);
    }

    /** Proposition sans personne aidee : un SEUL bouton « Modifier » (celui du haut), aucune mention vide. */
    public function test_une_proposition_sans_personne_aidee_n_a_qu_un_bouton_modifier(): void
    {
        $service = Service::factory()->create([
            'user_id' => $this->demandeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->organization->id])->id,
            'status' => 'active',
            'points_cost' => 45,
        ]);

        $detail = $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.services.detail', ['organization' => $this->organization->slug, 'service' => $service]))
            ->assertOk()->getContent();

        $edition = route('organization.services.edit', ['organization' => $this->organization->slug, 'service' => $service]);
        $this->assertSame(1, substr_count($detail, 'href="'.$edition.'"'));
        // TASK-1935 P24 — la page de suivi est la fiche : le temps (« 45 min »), les points en sous-titre.
        $this->assertStringContainsString(e(TempsPartage::duree(45)), $detail);
        $this->assertStringContainsString(e(trans_choice('entraide.temps.sous_titre', 45, ['points' => 45])), $detail);
        $this->assertStringNotContainsString(e(trans_choice('dashboard.helped', 2)).'</h3>', $detail);
    }

    /** Les pages detail ET les listes disent la sous-categorie de competences. */
    public function test_les_pages_detail_montrent_la_sous_categorie_de_competences(): void
    {
        $categorie = Category::factory()->create(['organization_id' => $this->organization->id]);
        $competence = Skill::factory()->create(['category_id' => $categorie->id, 'organization_id' => $this->organization->id, 'name' => 'Competence T1916']);

        $demande = $this->demande();
        $demande->forceFill(['category_id' => $categorie->id, 'skill_id' => $competence->id])->save();

        $service = Service::factory()->create([
            'user_id' => $this->demandeur->id,
            'organization_id' => $this->organization->id,
            'category_id' => $categorie->id,
            'status' => 'active',
        ]);
        $service->skills()->attach($competence->id);

        $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->organization->slug, 'serviceRequest' => $demande]))
            ->assertOk()
            ->assertSee('data-request-skill', false)
            ->assertSee('Competence T1916');

        $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.services.detail', ['organization' => $this->organization->slug, 'service' => $service]))
            ->assertOk()
            ->assertSee('data-service-skill', false)
            ->assertSee('Competence T1916');

        // Et les deux listes du tableau de bord.
        $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.requests', ['organization' => $this->organization->slug]))
            ->assertOk()
            ->assertSee('data-request-skill', false)
            ->assertSee('Competence T1916');

        $this->actingAs($this->demandeur)
            ->get(route('organization.dashboard.services', ['organization' => $this->organization->slug]))
            ->assertOk()
            ->assertSee('data-service-skill', false)
            ->assertSee('Competence T1916');
    }

    public function test_la_migration_rouvre_les_demandes_en_cours(): void
    {
        $enCours = $this->demande('in_progress');
        $pourvue = $this->demande('closed');

        (require database_path('migrations/2026_11_29_150000_reopen_in_progress_service_requests.php'))->up();

        $this->assertSame('open', DB::table('service_requests')->where('id', $enCours->id)->value('status'));
        $this->assertSame('closed', DB::table('service_requests')->where('id', $pourvue->id)->value('status'));
    }
}
