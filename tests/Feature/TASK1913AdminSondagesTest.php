<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopPoll;
use App\Models\LoopPollOption;
use App\Models\LoopPollVote;
use App\Models\LoopPollVoteOption;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C9 — `/admin/surveys` : le SuperAdmin voit les Sondages de toutes
 * les Organizations (resultats deplies), filtre par Organization puis Boucle,
 * corrige le texte toujours et les options seulement sans voix, clot ou
 * rouvre, et supprime meme avec des voix.
 */
class TASK1913AdminSondagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['name' => 'Org A C9', 'is_default' => true]);
        $this->orgB = Organization::factory()->create(['name' => 'Org B C9']);
        app()->instance('current_organization', $this->orgA);
        $this->superAdmin = User::factory()->create(['organization_id' => $this->orgA->id, 'is_admin' => true]);
    }

    /** @param list<string> $libelles  @param list<int> $voix  voix par option (un votant par voix) */
    private function sondage(Organization $org, string $boucle, string $question, array $libelles, array $voix = []): LoopPoll
    {
        $auteur = User::factory()->create(['organization_id' => $org->id]);
        $loop = Loop::factory()->create(['organization_id' => $org->id, 'created_by' => $auteur->id, 'name' => $boucle]);
        $poll = LoopPoll::create([
            'organization_id' => $org->id, 'loop_id' => $loop->id, 'created_by' => $auteur->id,
            'question' => $question, 'selection_type' => LoopPoll::TYPE_SINGLE, 'status' => LoopPoll::STATUS_OPEN,
        ]);
        foreach ($libelles as $i => $libelle) {
            $option = LoopPollOption::create(['poll_id' => $poll->id, 'label' => $libelle, 'position' => $i]);
            for ($n = 0; $n < ($voix[$i] ?? 0); $n++) {
                $vote = LoopPollVote::create(['organization_id' => $org->id, 'poll_id' => $poll->id, 'user_id' => User::factory()->create(['organization_id' => $org->id])->id]);
                LoopPollVoteOption::create(['vote_id' => $vote->id, 'option_id' => $option->id]);
            }
        }

        return $poll;
    }

    public function test_la_liste_montre_toutes_les_organisations_resultats_deplies_et_filtres(): void
    {
        $a = $this->sondage($this->orgA, 'Boucle A C9', 'Question A ?', ['Oui', 'Non'], [3, 1]);
        $b = $this->sondage($this->orgB, 'Boucle B C9', 'Question B ?', ['Lundi', 'Mardi']);

        $html = $this->actingAs($this->superAdmin)->get(route('admin.surveys'))->assertOk()->getContent();
        $this->assertStringContainsString('Question A ?', $html);
        $this->assertStringContainsString('Question B ?', $html);
        $this->assertStringContainsString(e(__('polls.result_line', ['votes' => 3, 'percentage' => 75])), $html);
        $this->assertStringContainsString('style="width: 75%"', $html);
        $this->assertStringContainsString(e(trans_choice('admin.surveys_voters', 4, ['count' => 4])), $html);
        $this->assertStringContainsString('href="'.route('admin.surveys').'"', $html, 'Entree du rail.');
        // Avec voix : options verrouillees ; sans voix : options modifiables.
        $this->assertSame(1, substr_count($html, 'data-marqueur="sondage-options-verrouillees"'));
        $this->assertSame(1, substr_count($html, 'data-marqueur="sondage-options"'));

        $filtre = $this->actingAs($this->superAdmin)->get(route('admin.surveys', ['organization_id' => $this->orgB->id]))->getContent();
        $this->assertStringNotContainsString('Question A ?', $filtre);
        $this->assertStringContainsString('<option value="'.$b->loop_id.'"', $filtre);
        $this->assertStringNotContainsString('<option value="'.$a->loop_id.'"', $filtre);

        $parBoucle = $this->actingAs($this->superAdmin)->get(route('admin.surveys', ['loop_id' => $a->loop_id]))->getContent();
        $this->assertStringContainsString('Question A ?', $parBoucle);
        $this->assertStringNotContainsString('Question B ?', $parBoucle);
    }

    public function test_le_texte_se_corrige_toujours_les_options_seulement_sans_voix(): void
    {
        $vote = $this->sondage($this->orgB, 'Boucle B C9', 'Qestion ?', ['Oui', 'Non'], [1, 0]);
        $vierge = $this->sondage($this->orgB, 'Boucle B2 C9', 'Vierge ?', ['Un', 'Deux']);

        $this->actingAs($this->superAdmin)->put(route('admin.surveys.update', $vote->id), [
            'question' => 'Question ?', 'description' => 'Corrigee',
        ])->assertSessionHas('success');
        $this->assertSame('Question ?', $vote->fresh()->question);
        $this->assertSame(1, LoopPollVote::where('poll_id', $vote->id)->count(), 'La voix est conservee.');

        // Forcer des options sur un sondage vote : refuse, rien ne change.
        $this->actingAs($this->superAdmin)->put(route('admin.surveys.update', $vote->id), [
            'question' => 'Question ?', 'selection_type' => LoopPoll::TYPE_SINGLE, 'options' => ['A', 'B'],
        ])->assertSessionHas('error');
        $this->assertSame(['Oui', 'Non'], $vote->options()->pluck('label')->all());

        $this->actingAs($this->superAdmin)->put(route('admin.surveys.update', $vierge->id), [
            'question' => 'Vierge ?', 'selection_type' => LoopPoll::TYPE_MULTIPLE, 'options' => ['Un', 'Deux', 'Trois', ''],
        ])->assertSessionHas('success');
        $this->assertSame(['Un', 'Deux', 'Trois'], $vierge->options()->pluck('label')->all());
        $this->assertTrue($vierge->fresh()->allowsMultiple());
    }

    public function test_clore_rouvrir_et_supprimer_meme_avec_des_voix(): void
    {
        $poll = $this->sondage($this->orgB, 'Boucle B C9', 'A clore ?', ['Oui', 'Non'], [2, 0]);

        $this->actingAs($this->superAdmin)->patch(route('admin.surveys.close', $poll->id))->assertRedirect();
        $this->assertTrue($poll->fresh()->isClosed());
        $this->assertSame($this->superAdmin->id, $poll->fresh()->closed_by);

        $this->actingAs($this->superAdmin)->patch(route('admin.surveys.reopen', $poll->id))->assertRedirect();
        $this->assertTrue($poll->fresh()->isOpen());
        $this->assertNull($poll->fresh()->closed_at);

        $this->actingAs($this->superAdmin)->delete(route('admin.surveys.destroy', $poll->id))->assertRedirect();
        $this->assertNull(LoopPoll::find($poll->id));
        $this->assertSame(0, LoopPollVote::where('poll_id', $poll->id)->count(), 'Les voix partent avec le sondage.');
    }

    public function test_un_non_superadmin_n_y_a_pas_acces(): void
    {
        $poll = $this->sondage($this->orgB, 'Boucle B C9', 'Garde ?', ['Oui', 'Non']);
        $adminDOrg = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->orgB->update(['admin_id' => $adminDOrg->id]);

        $this->actingAs($adminDOrg)->get(route('admin.surveys'))->assertForbidden();
        $this->actingAs($adminDOrg)->delete(route('admin.surveys.destroy', $poll->id))->assertForbidden();
        $this->assertNotNull(LoopPoll::find($poll->id));
    }
}
