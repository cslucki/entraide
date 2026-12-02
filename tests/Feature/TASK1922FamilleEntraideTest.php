<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Models\SystemEmailTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922 étape 2, famille Entraide — les 5 gabarits humanisés.
 *
 * `new_message`, `private_message_received`, `entraide_evaluation_invite`,
 * `entraide_review_received`, `entraide_comment_created`, en FR et en EN.
 */
class TASK1922FamilleEntraideTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_210000_humaniser_gabarits_famille_entraide.php';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922e', 'name' => 'Entraide du Quartier', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function membre(?string $prenom, string $nom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'points_balance' => 200,
        ]);
    }

    public function test_le_catalogue_du_seeder_porte_exactement_les_textes_de_la_reprise(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();

        foreach ($this->migration()::reprises() as $reprise) {
            $definition = $catalogue[$reprise['slug']];
            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $definition['subject_'.$reprise['locale']], $reprise['slug']);
            $this->assertSame($this->apresGuillemets($reprise['apres_content'], $reprise['locale']), $definition['content_html_'.$reprise['locale']], $reprise['slug']);
            foreach ($reprise['variables'] as $variable) {
                $this->assertContains($variable, $definition['variables'], $reprise['slug']);
            }
        }
    }

    public function test_une_base_neuve_recoit_les_nouveaux_textes(): void
    {
        // Les gabarits posés par des migrations ont été repris à l'installation :
        // leur texte « avant » est donc bien celui qu'une base installée porte.
        $reprises = collect($this->migration()::reprises())->where('slug', '!=', 'new_message');
        $this->assertCount(8, $reprises);

        foreach ($reprises as $reprise) {
            $ligne = DB::table('system_email_templates')->whereNull('organization_id')
                ->where('slug', $reprise['slug'])->where('locale', $reprise['locale'])->first();

            $this->assertNotNull($ligne, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $ligne->subject, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_content'], $reprise['locale']), $ligne->content_html, $reprise['slug'].' '.$reprise['locale']);
        }
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->first(fn ($r) => $r['slug'] === 'new_message' && $r['locale'] === 'fr');

        $global = SystemEmailTemplate::query()->create([
            'slug' => 'new_message', 'locale' => 'fr', 'organization_id' => null, 'name' => 'Nouveau message reçu',
            'subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content'],
            'variables' => ['name', 'sender_name'], 'enabled' => true,
        ]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'new_message', 'locale' => 'fr', 'organization_id' => $this->org->id, 'name' => 'Nouveau message reçu',
            'subject' => 'Texte écrit par l’organisation', 'content_html' => '<p>À nous</p>',
            'variables' => ['name'], 'enabled' => true,
        ]);

        $migration = $this->migration();
        $migration->up();

        $global->refresh();
        $this->assertSame($reprise['apres_subject'], $global->subject);
        $this->assertSame($reprise['apres_content'], $global->content_html);
        $this->assertContains('sender_first_name', $global->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');

        $migration->up();
        $this->assertSame($reprise['apres_subject'], $global->fresh()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $global->refresh();
        $this->assertSame($reprise['avant_subject'], $global->subject);
        $this->assertSame($reprise['avant_content'], $global->content_html);
        $this->assertSame(['name', 'sender_name'], $global->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject);
    }

    public function test_le_message_d_entraide_salue_au_prenom_et_nomme_cyril_s(): void
    {
        $this->seed(SystemEmailTemplateSeeder::class);

        $expediteur = $this->membre('Cyril', 'SLUCKI');
        $destinataire = $this->membre('Camille', 'DURAND');
        $service = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $destinataire->id, 'title' => 'Réparer un vélo']);
        $transaction = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $expediteur->id, 'seller_id' => $destinataire->id,
            'service_id' => $service->id, 'request_id' => null, 'points_proposed' => 20, 'status' => 'pending',
        ]);
        $message = Message::query()->create([
            'transaction_id' => $transaction->id, 'sender_id' => $expediteur->id,
            'organization_id' => $this->org->id, 'body' => 'Je peux passer samedi matin, ça vous va ?',
        ]);

        $mail = (new NewMessageReceived($transaction, $message))->toMail($destinataire);
        $html = (string) $mail->render();

        $this->assertSame('Cyril S. vous a écrit au sujet de « Réparer un vélo »', $mail->subject);
        $this->assertStringContainsString('Bonjour Camille,', $html);
        $this->assertStringContainsString('Répondre à Cyril</a>', $html);
        $this->assertStringNotContainsString('SLUCKI', $html);
        $this->assertStringNotContainsString('DURAND', $html);
        $this->assertStringNotContainsString('{{', $html);

        // Sans prénom : le nom tel que saisi, jusque dans le bouton.
        $expediteur->forceFill(['first_name' => null])->save();
        $html = (string) (new NewMessageReceived($transaction, $message->fresh()))->toMail($destinataire)->render();
        $this->assertStringContainsString('Répondre à SLUCKI</a>', $html);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function points(): array
    {
        return [
            'plusieurs points' => [20, '20 points lui ont été transférés.'],
            'un point' => [1, '1 point lui a été transféré.'],
            'coup de main offert' => [0, 'C’était un coup de main offert.'],
        ];
    }

    #[DataProvider('points')]
    public function test_l_invitation_a_remercier_dit_les_points_ou_le_coup_de_main_offert(int $points, string $phrase): void
    {
        config(['mail.default' => 'array']);
        Mail::forgetMailers();

        $aide = $this->membre('Camille', 'DURAND');
        $aidant = $this->membre('Cyril', 'SLUCKI');
        // Une annonce rattachée : sans elle, 0 point ferait une simple
        // conversation directe (`isDirectConversation()`), pas une entraide.
        $service = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $aidant->id]);
        $entraide = Transaction::factory()->forBuyer($aide)->forSeller($aidant)->accepted()->create([
            'organization_id' => $this->org->id, 'service_id' => $service->id,
            'points_proposed' => $points, 'points_agreed' => $points,
        ]);

        $this->actingAs($aide)->patch(route('transactions.complete', $entraide));

        $invitations = array_values(array_filter(
            array_values(Mail::mailer()->getSymfonyTransport()->messages()->all()),
            fn ($m) => str_contains((string) $m->getOriginalMessage()->getSubject(), 'remercier'),
        ));
        $this->assertCount(1, $invitations);

        $message = $invitations[0]->getOriginalMessage();
        $this->assertSame('Un mot pour remercier Cyril S. ?', $message->getSubject());
        $corps = html_entity_decode((string) $message->getHtmlBody(), ENT_QUOTES);
        $this->assertStringContainsString('Bonjour Camille,', $corps);
        $this->assertStringContainsString('Votre entraide avec Cyril S. est terminée. '.$phrase, $corps);
        $this->assertStringContainsString('Remercier Cyril</a>', $corps);
        $this->assertDoesNotMatchRegularExpression('/(?<!\d)0 points?/', $corps, 'jamais « 0 points »');
    }
}
