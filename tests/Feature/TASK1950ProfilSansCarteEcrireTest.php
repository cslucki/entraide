<?php

namespace Tests\Feature;

use App\Models\MemberAiProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Ai\AllumeLeSocleIa;
use Tests\TestCase;

/**
 * TASK-1950 correctif 6 — la carte « Écrire à … » quitte le profil public.
 *
 * Demande de Cyril (11/12) : le bouton bleu « Écrire un message privé », sur
 * la ligne du nom, remplace la carte « Écrire à … / Démarrer une conversation
 * humaine directe », sur bureau comme sur telephone. Sur telephone, ou il
 * etait masque, le bouton s'affiche desormais sous le nom.
 *
 * Les cartes de l'agent IA sont rendues aux memes endroits (le bloc du
 * telephone, la colonne du bureau) : elles doivent rester intactes, et le
 * bloc du telephone ne doit plus etre rendu vide quand il n'y a pas d'agent.
 *
 * Les textes de la carte supprimee sont ecrits en clair : leurs cles de
 * traduction ont ete retirees avec elle.
 */
class TASK1950ProfilSansCarteEcrireTest extends TestCase
{
    use AllumeLeSocleIa;
    use RefreshDatabase;

    private Organization $org;

    private User $visiteur;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['is_active' => true, 'is_default' => true]);
        $this->org = Organization::factory()->create([
            'is_active' => true, 'is_public' => true, 'slug' => 'org-1950c6',
            'ai_profiles_enabled' => true,
        ]);

        app()->instance('current_organization', $this->org);

        // TASK-1950 correctif 7 — la carte de l'agent suit le socle complet.
        $this->reglerLeSocleIa($this->org);

        $this->visiteur = User::factory()->complete()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(),
        ]);
        $this->membre = User::factory()->complete()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(),
            'first_name' => 'Gaia', 'name' => 'Rossi',
        ]);
    }

    private function fiche(User $lecteur): string
    {
        return $this->actingAs($lecteur)
            ->get(route('organization.profile.show', [
                'organization' => $this->org->slug,
                'user' => $this->membre->fresh()->slug ?? $this->membre->id,
            ]))
            ->assertOk()
            ->getContent();
    }

    private function agent(string $etat): void
    {
        MemberAiProfile::factory()->{$etat}()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->membre->id,
        ]);
    }

    /** Le lien du chat de l'agent, tel que la fiche le rend. */
    private function cheminDuChat(): string
    {
        return '/profile/'.$this->membre->id.'/agent-ia';
    }

    public function test_la_carte_ecrire_a_n_existe_plus_et_le_bouton_bleu_s_affiche_aussi_sur_telephone(): void
    {
        $html = $this->fiche($this->visiteur);

        $this->assertStringNotContainsString('Écrire à Gaia Rossi', $html);
        $this->assertStringNotContainsString('Démarrer une conversation humaine directe', $html);

        $this->assertSame(1, preg_match('/<a[^>]*data-profile-write-inline.*?<\/a>/s', $html, $bouton),
            'Le bouton bleu de la ligne du nom doit rester : c\'est desormais le seul chemin pour ecrire.');
        $this->assertStringNotContainsString('hidden sm:inline-flex', $bouton[0], 'Le bouton est encore masque sur telephone.');
        $this->assertStringContainsString('<span class="sm:hidden lg:inline">', $bouton[0],
            'Sur telephone, le bouton porte son texte ; de sm a lg, l\'icone seule.');
    }

    public function test_la_carte_de_l_agent_ia_reste_sur_telephone_et_sur_bureau(): void
    {
        $this->agent('published');

        $html = $this->fiche($this->visiteur);

        $this->assertSame(2, substr_count($html, e(__('profile.agent_cta_title'))),
            'Une carte de l\'agent IA par largeur : le bloc du telephone et la colonne du bureau.');
        $this->assertSame(2, substr_count($html, $this->cheminDuChat()));
        $this->assertStringContainsString('space-y-3 md:hidden', $html);
        $this->assertStringNotContainsString('Écrire à Gaia Rossi', $html);
    }

    public function test_un_agent_non_publie_ne_montre_ni_carte_ia_ni_bloc_vide(): void
    {
        $this->agent('draft');

        $html = $this->fiche($this->visiteur);

        $this->assertStringNotContainsString(e(__('profile.agent_cta_title')), $html);
        $this->assertStringNotContainsString($this->cheminDuChat(), $html);
        $this->assertStringNotContainsString('space-y-3 md:hidden', $html,
            'Sans carte de l\'agent, le bloc du telephone ne doit pas etre rendu vide.');
    }

    public function test_sur_sa_propre_fiche_le_membre_voit_son_agent_sans_carte_de_visiteur(): void
    {
        $this->agent('published');

        $html = $this->fiche($this->membre);

        $this->assertStringContainsString(e(__('profile.ai_agent_available')), $html);
        $this->assertStringNotContainsString(e(__('profile.agent_cta_title')), $html);
        $this->assertStringNotContainsString('data-profile-write-inline', $html);
        $this->assertStringNotContainsString('space-y-3 md:hidden', $html);
    }
}
