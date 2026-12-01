<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Email\HelpDigestBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1923 C1 — le bloc `{nouveaux_arrivants;N}` de la newsletter.
 *
 * Arbitrages de Cyril (01/12) : titre de section dans le bloc, l'arrivant ne
 * se voit pas dans sa liste, des arrivants suffisent a faire une newsletter
 * — sauf pour le seul arrivant d'une organisation sans autre nouvelle.
 */
class TASK1923NouveauxArrivantsBlocTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'requires_account_approval' => true]);
        // Aucun tenant lie : la situation d'un job de la Managed Queue.
        app()->forgetInstance('current_organization');
    }

    private function arrivant(string $prenom, int $ilYaJours, array $attributs = [], ?Organization $org = null): User
    {
        $membre = User::factory()->create($attributs + [
            'organization_id' => ($org ?? $this->org)->id,
            'first_name' => $prenom,
            'name' => 'Martin',
            'city' => 'Lyon',
            'slogan' => 'Slogan de '.$prenom,
        ]);
        $membre->forceFill(['created_at' => now()->subDays($ilYaJours)->subMinutes(5)])->save();

        return $membre;
    }

    public function test_les_arrivants_de_la_periode_du_plus_recent_au_plus_ancien(): void
    {
        $this->arrivant('Ancien', 20);
        $this->arrivant('Second', 3);
        $premier = $this->arrivant('Premier', 1);
        $this->arrivant('Ailleurs', 1, [], Organization::factory()->create(['is_active' => true]));

        $html = app(HelpDigestBlocks::class)->developper('{nouveaux_arrivants;5}', $this->org, 'fr', arrivesDepuis: now()->subDays(7));

        $this->assertStringContainsString('<h2 style="font-size:18px;margin:24px 0 8px">Ils viennent de nous rejoindre</h2>', $html);
        $this->assertStringContainsString('Premier M.', $html, 'Prenom et initiale du nom, comme T1922.');
        $this->assertStringContainsString('— Lyon', $html);
        $this->assertStringContainsString('Slogan de Premier', $html);
        $this->assertStringContainsString(route('organization.profile.show', ['organization' => $this->org->slug, 'user' => $premier->profileRouteKey()]), $html);
        $this->assertLessThan(strpos($html, 'Second M.'), strpos($html, 'Premier M.'));
        $this->assertStringNotContainsString('Ancien', $html, 'Hors de la periode.');
        $this->assertStringNotContainsString('Ailleurs', $html, 'Jamais un membre d une autre organisation.');
        $this->assertStringNotContainsString('autres', $html);
        $this->assertFalse(app()->bound('current_organization'), 'Le tenant est rendu apres la requete.');
    }

    public function test_seuls_les_comptes_qui_peuvent_entrer_dans_une_boucle_et_non_bloques(): void
    {
        $this->arrivant('Valide', 1);
        $this->arrivant('Nonverifie', 1, ['email_verified_at' => null]);
        $this->arrivant('Enattente', 1, ['approved_at' => null]);
        $this->arrivant('Banni', 1, ['banned_at' => now()]);
        $this->arrivant('Bloque', 1, ['login_blocked_at' => now()]);

        $html = app(HelpDigestBlocks::class)->developper('{nouveaux_arrivants;10}', $this->org, 'fr');

        $this->assertStringContainsString('Valide M.', $html);
        foreach (['Nonverifie', 'Enattente', 'Banni', 'Bloque'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }

    public function test_le_destinataire_ne_se_voit_pas_et_le_reste_mene_a_l_annuaire(): void
    {
        $lui = $this->arrivant('Malik', 0);
        foreach (['Ines', 'Thomas', 'Aicha', 'Hugo'] as $i => $prenom) {
            $this->arrivant($prenom, $i + 1);
        }

        $blocs = new HelpDigestBlocks;
        $pourLui = $blocs->developper('{nouveaux_arrivants;2}', $this->org, 'fr', destinataire: $lui);
        $pourUnAutre = $blocs->developper('{nouveaux_arrivants;2}', $this->org, 'fr');

        $this->assertStringNotContainsString('Malik', $pourLui);
        $this->assertStringContainsString('Ines M.', $pourLui);
        $this->assertStringContainsString('Thomas M.', $pourLui);
        $this->assertStringContainsString('… et 2 autres.', $pourLui, 'Il ne se compte pas non plus dans le reste.');
        $this->assertStringContainsString(e(route('organization.members.index', ['organization' => $this->org->slug, 'view' => 'latest'])), $pourLui);

        $this->assertStringContainsString('Malik M.', $pourUnAutre);
        $this->assertStringContainsString('… et 3 autres.', $pourUnAutre);
    }

    public function test_zero_ou_personne_rien_du_tout_titre_compris(): void
    {
        $blocs = new HelpDigestBlocks;

        $this->assertSame('<p>A</p><p>B</p>', $blocs->developper('<p>A</p>{nouveaux_arrivants;6}<p>B</p>', $this->org, 'fr'));

        $this->arrivant('Lea', 1);
        // Une instance par job : la liste vide d'au-dessus est memorisee.
        $blocs = new HelpDigestBlocks;
        $this->assertSame('', $blocs->developper('{nouveaux_arrivants;6}', $this->org, 'fr', nArrivants: 0));
        $this->assertStringContainsString('Lea M.', $blocs->developper('{nouveaux_arrivants;6}', $this->org, 'fr'));
    }

    public function test_en_anglais_et_textes_echappes(): void
    {
        $this->arrivant('<b>Zoe</b>', 1, ['slogan' => '<script>alert(1)</script>']);
        foreach (['Ana', 'Ben'] as $prenom) {
            $this->arrivant($prenom, 2);
        }

        $html = app(HelpDigestBlocks::class)->developper('{nouveaux_arrivants;1}', $this->org, 'en');

        $this->assertStringContainsString('>They just joined us</h2>', $html);
        $this->assertStringContainsString('… and 2 more.', $html);
        $this->assertStringContainsString('Meet them in the directory', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>Zoe', $html);
        $this->assertStringContainsString('&lt;b&gt;Zoe&lt;/b&gt;', $html);
    }

    public function test_la_periode_fait_partie_de_la_memoire(): void
    {
        $this->arrivant('Recent', 2);
        $this->arrivant('Plusvieux', 10);

        $blocs = new HelpDigestBlocks;
        $sept = $blocs->developper('{nouveaux_arrivants;6}', $this->org, 'fr', arrivesDepuis: now()->subDays(7));
        $trente = $blocs->developper('{nouveaux_arrivants;6}', $this->org, 'fr', arrivesDepuis: now()->subDays(30));

        $this->assertStringNotContainsString('Plusvieux', $sept);
        $this->assertStringContainsString('Plusvieux M.', $trente);
    }

    public function test_des_arrivants_suffisent_sauf_pour_le_seul_arrivant(): void
    {
        $blocs = new HelpDigestBlocks;
        $this->assertFalse($blocs->aDuContenu($this->org, 0, 0, 0, 0, 6));

        $seul = $this->arrivant('Seul', 1);
        $blocs = new HelpDigestBlocks;

        $this->assertTrue($blocs->aDuContenu($this->org, 0, 0, 0, 0, 6), 'Pour les autres membres, il y a un arrivant a accueillir.');
        $this->assertFalse($blocs->aDuContenu($this->org, 0, 0, 0, 0, 6, destinataire: $seul), 'Lui n aurait rien a lire.');
        $this->assertFalse($blocs->aDuContenu($this->org, 0, 0, 0, 0, 0), 'Bloc demande a 0 : il ne compte pas.');
    }
}
