<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionStatusChangedEmail;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\TransactionStatusChanged;
use App\Services\Transactions\TransactionProposalMailer;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922 étape 3 — un texte par situation pour la proposition d'entraide
 * et pour ses suites (acceptée, déclinée, terminée), et plus d'email de
 * statut à la personne qui vient d'agir.
 *
 * Tests réduits au minimum (consigne de Cyril, 30/11) : la CI porte la
 * régression.
 */
class TASK1922Etape3GabaritsParSituationTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_250000_creer_gabarits_entraide_par_situation.php';

    private Organization $org;

    private User $aide;

    private User $aidant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922s', 'name' => 'Entraide du Quartier', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->aide = $this->membre('Camille', 'DURAND');
        $this->aidant = $this->membre('Cyril', 'SLUCKI');
    }

    private function membre(string $prenom, string $nom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'preferred_locale' => 'fr', 'points_balance' => 200,
        ]);
    }

    /** L'aidant répond à la DEMANDE de l'aidé. */
    private function surUneDemande(array $plus = []): Transaction
    {
        $demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'title' => 'Réparer un vélo',
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id, 'status' => 'open',
        ]);

        return Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create(array_merge([
            'organization_id' => $this->org->id, 'request_id' => $demande->id, 'service_id' => null,
            'status' => 'pending', 'points_proposed' => 20,
        ], $plus));
    }

    /** L'aidé demande l'aide que PROPOSE l'aidant. */
    private function surUneProposition(array $plus = []): Transaction
    {
        $service = Service::factory()->forUser($this->aidant)->create(['organization_id' => $this->org->id, 'title' => 'Cours de guitare']);

        return Transaction::factory()->forBuyer($this->aide)->forSeller($this->aidant)->create(array_merge([
            'organization_id' => $this->org->id, 'service_id' => $service->id, 'request_id' => null,
            'status' => 'pending', 'points_proposed' => 20,
        ], $plus));
    }

    public function test_catalogue_et_base_neuve_portent_les_six_textes(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $gabarits = (require database_path(self::MIGRATION))::gabarits();
        $this->assertCount(6, $gabarits);

        foreach ($gabarits as $slug => $g) {
            foreach (['fr', 'en'] as $locale) {
                $this->assertSame($this->apresGuillemets($g['subject_'.$locale], $locale, true), $catalogue[$slug]['subject_'.$locale], $slug);
                $this->assertSame($this->apresGuillemets($g['content_html_'.$locale], $locale), $catalogue[$slug]['content_html_'.$locale], $slug);
                $this->assertSame($this->apresGuillemets($g['content_html_'.$locale], $locale), DB::table('system_email_templates')->whereNull('organization_id')
                    ->where('slug', $slug)->where('locale', $locale)->value('content_html'), $slug.' '.$locale);
            }
        }
    }

    public function test_la_proposition_a_un_texte_par_situation(): void
    {
        $mailer = app(TransactionProposalMailer::class);

        $offre = $mailer->compose($this->surUneDemande(), $this->aide, $this->aidant, 'https://exemple.test/x', 'fr');
        $this->assertNull($offre['fallback_reason']);
        $this->assertSame('Cyril S. propose de t’aider', $offre['subject']);
        $this->assertStringContainsString("a vu ta demande «\u{00A0}Réparer un vélo\u{00A0}» et propose de t’aider (20 points)", html_entity_decode($offre['body'], ENT_QUOTES | ENT_HTML5));
        $this->assertStringContainsString('Répondre à Cyril</a>', $offre['body']);

        $demande = $mailer->compose($this->surUneProposition(['points_proposed' => 0]), $this->aidant, $this->aide, 'https://exemple.test/x', 'fr');
        $this->assertSame('Camille D. aimerait profiter de ton aide', $demande['subject']);
        $this->assertStringContainsString("«\u{00A0}Cours de guitare\u{00A0}» (coup de main offert)", html_entity_decode($demande['body'], ENT_QUOTES | ENT_HTML5));
    }

    public function test_les_suites_ont_un_texte_par_situation_et_un_lien_dans_l_organisation(): void
    {
        $this->seed(SystemEmailTemplateSeeder::class);
        $rendu = fn (Transaction $t, User $qui) => (new TransactionStatusChanged($t->fresh()))->toMail($qui);
        $html = fn ($mail) => html_entity_decode((string) $mail->render(), ENT_QUOTES);

        // Aide acceptée : l'aidé a décidé, l'aidant est prévenu.
        $acceptee = $rendu($this->surUneDemande(['status' => 'accepted']), $this->aidant);
        $this->assertSame('Camille D. accepte ton aide', $acceptee->subject);
        $this->assertStringContainsString('Écrire à Camille', $html($acceptee));
        // TASK-1930 — tutoiement : la personne avec qui s'organiser est nommée.
        $this->assertStringContainsString('Il ne reste plus qu’à t’organiser avec Camille.', $html($acceptee));
        // Constat B : le lien porte l'organisation de l'entraide.
        $this->assertStringContainsString('/org/org-1922s/messages/', $html($acceptee));

        $accordee = $rendu($this->surUneProposition(['status' => 'accepted']), $this->aide);
        $this->assertSame('Cyril S. accepte de t’aider', $accordee->subject);

        $declinee = $rendu($this->surUneDemande(['status' => 'refused']), $this->aidant);
        $this->assertSame("Camille D. t’a répondu pour «\u{00A0}Réparer un vélo\u{00A0}»", $declinee->subject);
        $this->assertStringContainsString('/org/org-1922s/explorer', $html($declinee));

        $merci = $rendu($this->surUneDemande(['status' => 'completed', 'points_agreed' => 20]), $this->aidant);
        $this->assertSame('Merci pour ton aide à Camille D.', $merci->subject);
        $this->assertStringContainsString('est terminée. 20 points t’ont été transférés.', $html($merci));
        // Arbitrage de Cyril : « coup de main » ne revient pas deux fois.
        $this->assertStringContainsString('Merci pour ton aide :', $html($merci));
        $this->assertStringNotContainsString('SLUCKI', $html($merci));
    }

    public function test_la_reprise_du_merci_ne_remplace_que_l_ancien_texte_exact_et_se_defait(): void
    {
        $migration = require database_path('migrations/2026_11_30_255000_reformuler_merci_a_l_aidant.php');
        $fr = collect($migration::reprises())->firstWhere('locale', 'fr');
        $ligne = fn () => DB::table('system_email_templates')->whereNull('organization_id')
            ->where('slug', 'entraide_completed_thanks')->where('locale', 'fr');
        $this->assertSame($this->apresGuillemets($fr['apres_content'], 'fr'), $ligne()->value('content_html'), 'une base neuve porte déjà la nouvelle phrase');

        // TASK-1930 — une base neuve a ensuite tutoyé l'objet : on remet la
        // ligne telle que T1922 la trouvait, objet compris.
        $ligne()->update(['subject' => $fr['subject'], 'content_html' => $fr['avant_content']]);
        $migration->up();
        $this->assertSame($fr['apres_content'], $ligne()->value('content_html'));
        $migration->down();
        $this->assertSame($fr['avant_content'], $ligne()->value('content_html'));

        $ligne()->update(['content_html' => '<p>Texte écrit par l’organisation</p>']);
        $migration->up();
        $this->assertSame('<p>Texte écrit par l’organisation</p>', $ligne()->value('content_html'), 'jamais écrasé');
    }

    public function test_a_la_cloture_seul_l_aidant_recoit_un_email_de_statut(): void
    {
        Queue::fake();
        $entraide = $this->surUneProposition(['status' => 'accepted', 'points_agreed' => 20]);

        $this->actingAs($this->aide)->patch(route('transactions.complete', $entraide));

        $this->assertSame('completed', $entraide->fresh()->status, 'précondition : l’entraide est close');
        Queue::assertPushed(SendTransactionStatusChangedEmail::class, 1);
        Queue::assertPushed(SendTransactionStatusChangedEmail::class, fn ($job) => $job->recipientId === (string) $this->aidant->id);
    }
}
