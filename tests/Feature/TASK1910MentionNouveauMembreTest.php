<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1910 C7 — un membre ajoute a la Boucle est mentionnable tout de suite,
 * sans recharger la page.
 */
class TASK1910MentionNouveauMembreTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $proprietaire;

    private User $arrivant;

    private Loop $loop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1910-c7']);
        $this->proprietaire = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice']);
        $this->arrivant = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Bruno']);
        app()->instance('current_organization', $this->org);

        // La Boucle ne compte que sa proprietaire : liste des mentionnables vide.
        $this->loop = (new LoopService)->createLoop($this->proprietaire, 'Boucle C7');
    }

    public function test_le_menu_des_mentions_est_pret_meme_sans_autre_membre(): void
    {
        $composant = Livewire::actingAs($this->proprietaire)->test(LoopChat::class, ['loop' => $this->loop]);

        $this->assertSame([], $composant->get('mentionables'));
        $html = $composant->html();
        $this->assertStringContainsString('mentionDetecter($el)', $html, 'Le champ detecte deja « @ ».');
        $this->assertStringContainsString('bp-mentionables.window', $html, 'Le composeur ecoute la liste a jour.');
    }

    public function test_l_ajout_d_un_membre_renvoie_la_liste_au_composeur(): void
    {
        $composant = Livewire::actingAs($this->proprietaire)->test(LoopChat::class, ['loop' => $this->loop]);

        (new LoopService)->addMemberByUserId($this->loop, $this->arrivant->id);
        $composant->dispatch('loop-members-changed');

        $ids = array_column($composant->get('mentionables'), 'id');
        $this->assertContains((string) $this->arrivant->id, $ids);
        $composant->assertDispatched('bp-mentionables', function (string $nom, array $params) {
            return in_array((string) $this->arrivant->id, array_column($params['liste'], 'id'), true);
        });
    }
}
