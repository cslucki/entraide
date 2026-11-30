<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1917 C2 — dans une Boucle, « Je peux aider » (pendant de « Qui peut
 * m'aider ? ») mene au formulaire de proposition d'aide de l'Organization.
 */
class TASK1917JePeuxAiderTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private Loop $boucle;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['slug' => 'org-1917-c2', 'is_active' => true]);
        app()->instance('current_organization', $this->org);

        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'visibility' => 'public', 'created_by' => $this->membre->id]);
        LoopMember::factory()->create(['loop_id' => $this->boucle->id, 'user_id' => $this->membre->id, 'role' => 'owner', 'organization_id' => $this->org->id]);
    }

    public function test_le_membre_voit_je_peux_aider_a_cote_de_qui_peut_m_aider(): void
    {
        $html = $this->actingAs($this->membre)
            ->get(route('organization.loops.show', [$this->org->slug, $this->boucle]))
            ->assertOk()
            ->getContent();

        $cible = route('organization.services.create', ['organization' => $this->org->slug]);
        $this->assertMatchesRegularExpression('/href="'.preg_quote($cible, '/').'"\s+data-loop-help-offer/', $html);
        $this->assertStringContainsString('Je peux aider', $html);
        $this->assertLessThan(
            strpos($html, 'data-loop-help-offer'),
            strpos($html, 'Qui peut m&#039;aider ?'),
            '« Je peux aider » suit « Qui peut m\'aider ? ».',
        );
    }

    public function test_le_lien_garde_l_organisation_de_la_boucle_hors_requete_de_page(): void
    {
        $this->actingAs($this->membre);

        Livewire::test(LoopChat::class, ['loop' => $this->boucle])
            ->assertSee(route('organization.services.create', ['organization' => $this->org->slug]), false);
    }
}
