<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1942 C6 — l'annuaire UNIQUE des menus de mention (`POST /mentions-membres`) :
 * tri par prénom, avatar, recherche prénom / nom / structure / ville sans casse ni
 * accents dès 2 caractères, personnes déjà nommées retirées, pagination, contexte
 * chiffré rédigé pour CE compte.
 */
class TASK1942MentionAnnuaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $moi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->moi = $this->membre('Moi', 'Auteur');
    }

    private function membre(string $prenom, string $nom, array $plus = []): User
    {
        return User::factory()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom] + $plus);
    }

    private function contexte(array $exclus = [], string $mode = ContexteDeMention::ORGANISATION, array $boucles = []): ContexteDeMention
    {
        return new ContexteDeMention((string) $this->org->id, (string) $this->moi->id, $mode, $boucles, $exclus, 10);
    }

    private function chercher(array $donnees, ?ContexteDeMention $contexte = null)
    {
        return $this->actingAs($this->moi)->postJson(route('mentions.membres'), ['contexte' => ($contexte ?? $this->contexte())->jeton()] + $donnees);
    }

    public function test_tries_par_prenom_avec_avatar_sans_soi_ni_exclus(): void
    {
        $this->membre('Zoé', 'Zeta');
        $this->membre('alice', 'Alpha');
        $this->membre('Élodie', 'Epsilon');
        $exclu = $this->membre('Bruno', 'Exclu');

        $r = $this->chercher([], $this->contexte([(string) $exclu->id]))->assertOk()->json();

        $this->assertSame(['alice Alpha', 'Élodie Epsilon', 'Zoé Zeta'], array_column($r['personnes'], 'nom'));
        $this->assertNotEmpty($r['personnes'][0]['avatar']);
        $this->assertSame(3, $r['total']);
        $this->assertSame(10, $r['max']);
    }

    public function test_recherche_sans_casse_ni_accents_sur_prenom_nom_structure_ville_des_deux_caracteres(): void
    {
        $this->membre('Élodie', 'Martin', ['structure' => 'Atelier Nord', 'city' => 'Lyon']);
        $this->membre('Paul', 'Lévêque', ['structure' => 'Coop Sud', 'city' => 'Besançon']);

        $noms = fn (string $q) => array_column($this->chercher(['q' => $q])->json('personnes'), 'nom');

        $this->assertSame(['Élodie Martin'], $noms('ELODIE'));
        $this->assertSame(['Paul Lévêque'], $noms('leveque'));
        $this->assertSame(['Élodie Martin'], $noms('atelier'));
        $this->assertSame(['Paul Lévêque'], $noms('besancon'));
        $this->assertCount(2, $noms('e'), 'un seul caractère ne filtre pas');
    }

    public function test_une_personne_deja_nommee_n_est_plus_proposee(): void
    {
        $alice = $this->membre('Alice', 'Durand');
        $this->membre('Bruno', 'Petit');

        $r = $this->chercher(['texte' => 'Bonjour @Alice Durand et @Alice Durand !'])->json();

        $this->assertSame(['Bruno Petit'], array_column($r['personnes'], 'nom'));
        $this->assertSame([['id' => (string) $alice->id, 'nom' => 'Alice Durand']], $r['deja']);
    }

    public function test_pagination_par_vingt(): void
    {
        foreach (range(1, 25) as $i) {
            $this->membre('Membre', sprintf('N%02d', $i));
        }

        $p1 = $this->chercher(['page' => 1])->json();
        $p2 = $this->chercher(['page' => 2])->json();

        $this->assertCount(AnnuaireDesMentions::PAR_PAGE, $p1['personnes']);
        $this->assertTrue($p1['plus']);
        $this->assertCount(5, $p2['personnes']);
        $this->assertFalse($p2['plus']);
    }

    public function test_un_visiteur_non_connecte_est_refuse(): void
    {
        $this->postJson(route('mentions.membres'), ['contexte' => $this->contexte()->jeton()])->assertUnauthorized();
    }

    public function test_un_jeton_falsifie_ou_redige_pour_un_autre_compte_est_refuse(): void
    {
        $autre = $this->membre('Autre', 'Compte');

        $this->actingAs($this->moi)->postJson(route('mentions.membres'), ['contexte' => 'falsifie'])->assertForbidden();
        $this->actingAs($autre)->postJson(route('mentions.membres'), ['contexte' => $this->contexte()->jeton()])->assertForbidden();
    }

    public function test_mode_boucles_ne_garde_que_les_boucles_autorisees_et_cochees(): void
    {
        $autorisee = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $this->moi->id]);
        $interdite = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $this->moi->id]);
        $dedans = $this->membre('Dina', 'Dedans');
        $ailleurs = $this->membre('Hugo', 'Ailleurs');
        LoopMember::factory()->create(['loop_id' => $autorisee->id, 'user_id' => $dedans->id]);
        LoopMember::factory()->create(['loop_id' => $interdite->id, 'user_id' => $ailleurs->id]);

        $contexte = $this->contexte(mode: ContexteDeMention::BOUCLES, boucles: [(string) $autorisee->id]);

        $noms = array_column($this->chercher(['boucles' => [(string) $autorisee->id, (string) $interdite->id]], $contexte)->json('personnes'), 'nom');
        $this->assertSame(['Dina Dedans'], $noms);

        $this->assertSame([], $this->chercher(['boucles' => []], $contexte)->json('personnes'), 'aucune Boucle cochée');
    }
}
