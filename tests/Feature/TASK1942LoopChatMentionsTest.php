<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use App\Support\Mentions\ContexteDeMention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 C6b (demande Cyril, 09/12) — le Chatloop sur l'annuaire et le pop-up
 * COMMUNS : membres de la Boucle seulement, triés par prénom, avec avatar ;
 * bouton « Mentionner membres » et tuile « Mentions ».
 */
class TASK1942LoopChatMentionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $moi;

    private Loop $loop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1942c']);
        $this->moi = $this->membre('Moi', 'Auteur');
        app()->instance('current_organization', $this->org);

        $this->loop = (new LoopService)->createLoop($this->moi, 'Boucle des mentions');
    }

    private function membre(string $prenom, string $nom): User
    {
        return User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom]);
    }

    private function dansLaBoucle(User $u): User
    {
        (new LoopService)->addMemberByUserId($this->loop, $u->id);

        return $u;
    }

    public function test_les_mentionnables_sont_tries_par_prenom_avec_avatar(): void
    {
        $this->dansLaBoucle($this->membre('Zoé', 'Alpha'));
        $this->dansLaBoucle($this->membre('Élodie', 'Zeta'));
        $this->dansLaBoucle($this->membre('bruno', 'Beta'));

        $liste = Livewire::actingAs($this->moi)->test(LoopChat::class, ['loop' => $this->loop])->get('mentionables');

        $this->assertSame(['bruno Beta', 'Élodie Zeta', 'Zoé Alpha'], array_column($liste, 'nom'));
        $this->assertArrayHasKey('avatar', $liste[0]);
    }

    public function test_l_annuaire_du_chatloop_ne_propose_que_les_membres_de_la_boucle(): void
    {
        $dedans = $this->dansLaBoucle($this->membre('Alice', 'Dedans'));
        $this->membre('Bob', 'Dehors');

        $composant = Livewire::actingAs($this->moi)->test(LoopChat::class, ['loop' => $this->loop]);
        $source = $composant->get('sourceMentions');

        $contexte = ContexteDeMention::depuisJeton($source['contexte']);
        $this->assertSame(ContexteDeMention::BOUCLES, $contexte->mode);
        $this->assertSame([(string) $this->loop->id], $contexte->boucles);
        $this->assertSame(LoopChat::MENTIONS_MAX, $contexte->max);

        $r = $this->actingAs($this->moi)->postJson($source['url'], ['contexte' => $source['contexte']])->assertOk()->json();

        $this->assertSame([(string) $dedans->id], array_column($r['personnes'], 'id'));
        $this->assertSame(10, $r['max']);
    }

    public function test_le_composeur_porte_le_bouton_la_tuile_et_le_pop_up_commun(): void
    {
        Livewire::actingAs($this->moi)->test(LoopChat::class, ['loop' => $this->loop])
            ->assertSeeHtml('data-mentions-bouton')
            ->assertSeeHtml('data-mentions-tuile')
            ->assertSeeHtml('data-mentions-selecteur="mentions-body"')
            ->assertSee(__('mentions.bouton'))
            ->assertSee(__('mentions.bouton_court'));
    }
}
