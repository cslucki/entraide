<?php

namespace Tests\Feature;

use App\Livewire\LoopChat;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1950 correctif 5 (demande Cyril, 11/12) — l'aperçu de membre des Boucles montre
 * l'e-mail et le téléphone cochés dans « Confidentialité », par le composant de l'annuaire
 * et du profil public. Rien de coché : ni dans le HTML, ni dans l'instantané Livewire —
 * filtré côté serveur, pas masqué dans le navigateur. « Écrire un message privé » est bleu,
 * icône blanche.
 */
class TASK1950ContactApercuBoucleTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'contact-apercu@exemple.test';

    private const TELEPHONE = '06 12 34 56 78';

    private Organization $org;

    private User $auteur;

    private User $lecteur;

    private Loop $loop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1950c5']);
        $this->auteur = User::factory()->complete()->create([
            'organization_id' => $this->org->id,
            'email' => self::EMAIL,
            'phone' => self::TELEPHONE,
            'country_code' => 'FR',
        ]);
        $this->lecteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        app()->instance('current_organization', $this->org);

        $service = new LoopService;
        $this->loop = $service->createLoop($this->auteur, 'Boucle des contacts');
        $service->addMemberByUserId($this->loop, $this->lecteur->id);

        Livewire::actingAs($this->auteur)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->set('body', 'Bonjour tout le monde')
            ->call('sendMessage');
    }

    public function test_l_apercu_montre_l_e_mail_et_le_telephone_coches(): void
    {
        $this->auteur->update(['show_email' => true, 'show_phone' => true]);

        $popup = $this->popup($this->apercu()->html());

        $this->assertStringContainsString('href="mailto:'.self::EMAIL.'"', $popup);
        $this->assertStringContainsString('href="tel:+33612345678"', $popup);
        $this->assertStringContainsString('data-member-contact="email"', $popup);
        $this->assertStringContainsString('data-member-contact="phone"', $popup);
    }

    public function test_seul_ce_qui_est_coche_s_affiche(): void
    {
        $this->auteur->update(['show_email' => false, 'show_phone' => true]);

        $apercu = $this->apercu();

        $this->assertStringContainsString('href="tel:+33612345678"', $apercu->html());
        $this->assertDonneeAbsente(self::EMAIL, $apercu);
    }

    public function test_rien_de_coche_rien_dans_la_page_ni_dans_l_instantane(): void
    {
        $this->auteur->update(['show_email' => false, 'show_phone' => false]);

        $ferme = Livewire::actingAs($this->lecteur)->test(LoopChat::class, ['loop' => $this->loop]);
        $ouvert = $this->apercu();

        $this->assertStringContainsString('data-member-preview=', $ouvert->html());
        $this->assertStringNotContainsString('data-member-contact', $ouvert->html());

        foreach ([$ferme, $ouvert] as $etat) {
            foreach ([self::EMAIL, self::TELEPHONE, '0612345678', '+33612345678'] as $donnee) {
                $this->assertDonneeAbsente($donnee, $etat);
            }
        }
    }

    public function test_ecrire_un_message_prive_est_bleu_avec_l_icone_blanche(): void
    {
        $popup = $this->popup($this->apercu()->html());

        $this->assertMatchesRegularExpression(
            '#<a href="[^"]+" data-member-preview-write\s+class="[^"]*\bbg-indigo-600\b[^"]*\btext-white\b[^"]*">\s*<svg #',
            $popup,
        );
    }

    private function apercu(): Testable
    {
        return Livewire::actingAs($this->lecteur)
            ->test(LoopChat::class, ['loop' => $this->loop])
            ->call('ouvrirApercuMembre', $this->auteur->id)
            ->assertSet('apercuMembreId', (string) $this->auteur->id);
    }

    private function popup(string $html): string
    {
        $debut = strpos($html, 'data-member-preview=');
        $this->assertNotFalse($debut, 'la pop-up devrait être ouverte');

        return substr($html, $debut);
    }

    private function assertDonneeAbsente(string $donnee, Testable $etat): void
    {
        $this->assertStringNotContainsString($donnee, $etat->html(), "« {$donnee} » ne doit pas être dans le HTML");
        $this->assertStringNotContainsString($donnee, json_encode($etat->snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "« {$donnee} » ne doit pas être dans l'instantané Livewire");
    }
}
