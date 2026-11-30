<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Organization;
use App\Models\PointLedger;
use App\Models\Service;
use App\Models\SystemEmailTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use App\Notifications\WelcomeNotification;
use App\Services\EmailerService;
use App\Services\Transactions\TransactionProposalMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1922 étape 1 — les prénoms et « Prénom I. » sont disponibles dans les
 * envois, sans qu'aucun texte de gabarit ne change.
 *
 * Décisions de Cyril (30/11) : saluer au prénom ; nommer l'autre personne
 * « Cyril S. » à sa 1re mention ; sans prénom, le nom tel que saisi ;
 * l'initiale est la 1re lettre du nom, en majuscule.
 */
class TASK1922PrenomsDansLesEmailsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_200000_declarer_variables_prenoms_gabarits_email.php';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922', 'name' => 'Entraide 1922', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();
    }

    private function membre(?string $prenom, string $nom, array $plus = []): User
    {
        return User::factory()->create(array_merge([
            'organization_id' => $this->org->id,
            'first_name' => $prenom,
            'name' => $nom,
            'email_verified_at' => now(),
        ], $plus));
    }

    /** Un gabarit propre à l'organisation : il passe avant le Global, quel que soit le jeu de données. */
    private function gabarit(string $slug, string $sujet, array $variables): SystemEmailTemplate
    {
        return SystemEmailTemplate::query()->create([
            'slug' => $slug, 'locale' => 'fr', 'organization_id' => $this->org->id,
            'name' => "Gabarit {$slug}", 'subject' => $sujet,
            'content_html' => '<p>'.$sujet.'</p>', 'variables' => $variables, 'enabled' => true,
        ]);
    }

    public function test_le_prenom_suit_la_regle_de_cyril(): void
    {
        $this->assertSame('Cyril', $this->membre('Cyril', 'SLUCKI')->publicFirstName());
        // Sans prénom : le nom TEL QUE SAISI, ni découpé ni converti.
        $this->assertSame('Marie DUPONT', $this->membre(null, 'Marie DUPONT')->publicFirstName());
        $this->assertSame('Marie DUPONT', $this->membre('   ', 'Marie DUPONT')->publicFirstName());
        // Un compte désactivé ne révèle jamais son nom.
        $this->assertSame(__('profile.deactivated_user'), $this->membre('Cyril', 'SLUCKI', ['banned_at' => now()])->publicFirstName());
    }

    public function test_le_nom_court_est_le_prenom_et_l_initiale_du_nom(): void
    {
        $this->assertSame('Cyril S.', $this->membre('Cyril', 'SLUCKI')->publicShortName());
        // 1re lettre du nom, en majuscule, particule comprise.
        $this->assertSame('Jean D.', $this->membre('Jean', 'de La Fontaine')->publicShortName());
        $this->assertSame('Jeanne D.', $this->membre('Jeanne', "d'Arc")->publicShortName());
        $this->assertSame('Élodie É.', $this->membre('Élodie', 'étienne')->publicShortName());
        // Sans prénom : le nom tel que saisi ; sans nom : le prénom seul.
        $this->assertSame('Marie DUPONT', $this->membre(null, 'Marie DUPONT')->publicShortName());
        $this->assertSame('Cyril', $this->membre('Cyril', ' ')->publicShortName());
        $this->assertSame(__('profile.deactivated_user'), $this->membre('Cyril', 'SLUCKI', ['banned_at' => now()])->publicShortName());
    }

    public function test_un_message_fournit_le_prenom_du_destinataire_et_le_nom_court_de_l_expediteur(): void
    {
        $this->gabarit('new_message', '{{ recipient_first_name }} / {{ sender_short_name }} / {{ sender_name }}',
            ['recipient_first_name', 'sender_short_name', 'sender_name']);

        $expediteur = $this->membre('Cyril', 'SLUCKI');
        $destinataire = $this->membre('Mélanie', 'Scoubart');
        $service = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $destinataire->id]);
        $transaction = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $expediteur->id, 'seller_id' => $destinataire->id,
            'service_id' => $service->id, 'request_id' => null, 'points_proposed' => 20, 'status' => 'pending',
        ]);
        $message = Message::query()->create([
            'transaction_id' => $transaction->id, 'sender_id' => $expediteur->id,
            'organization_id' => $this->org->id, 'body' => 'Bonjour',
        ]);

        $sujet = (new NewMessageReceived($transaction, $message))->toMail($destinataire)->subject;

        // `sender_name` garde sa valeur d'avant : aucun texte actuel ne change.
        $this->assertSame('Mélanie / Cyril S. / SLUCKI', $sujet);
    }

    public function test_le_moteur_commun_fournit_les_prenoms_des_deux_personnes(): void
    {
        $this->gabarit(TransactionProposalMailer::SLUG,
            '{{ recipient_first_name }} | {{ sender_first_name }} | {{ sender_short_name }} | {{ first_name }}',
            ['recipient_first_name', 'sender_first_name', 'sender_short_name']);

        $acteur = $this->membre(null, 'Marie DUPONT');
        $destinataire = $this->membre('Mélanie', 'Scoubart');
        $transaction = Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $acteur->id, 'seller_id' => $destinataire->id,
            'points_proposed' => 20, 'status' => 'pending',
        ]);

        $rendu = app(TransactionProposalMailer::class)->compose($transaction, $destinataire, $acteur, 'https://exemple.test/x', 'fr');

        $this->assertNull($rendu['fallback_reason']);
        // `{{ first_name }}` reste le prénom brut de l'AUTEUR (vide ici) : c'est
        // le piège que l'admin signale désormais.
        $this->assertSame('Mélanie | Marie DUPONT | Marie DUPONT | ', $rendu['subject']);
    }

    public function test_le_mail_de_bienvenue_annonce_les_points_reellement_credites(): void
    {
        $this->gabarit(WelcomeNotification::SLUG, '{{ recipient_first_name }} : {{ welcome_points }} points',
            ['recipient_first_name', 'welcome_points']);

        $membre = $this->membre('Camille', 'Durand');
        PointLedger::query()->create([
            'user_id' => $membre->id, 'organization_id' => $this->org->id, 'delta' => 100, 'reason' => 'welcome_bonus',
        ]);
        // Le réglage de l'organisation n'est lu par aucune inscription : l'email
        // ne doit pas le reprendre.
        $this->org->forceFill(['welcome_points' => 500])->save();

        $sujet = (new WelcomeNotification)->toMail($membre->fresh())->subject;

        $this->assertSame('Camille : 100 points', $sujet);
    }

    public function test_la_migration_declare_les_variables_sans_toucher_aux_textes(): void
    {
        $instantane = fn () => DB::table('system_email_templates')->orderBy('id')
            ->get(['id', 'subject', 'content_html'])->map(fn ($l) => (array) $l)->all();
        $variables = fn (string $slug) => (array) json_decode((string) DB::table('system_email_templates')
            ->whereNull('organization_id')->where('slug', $slug)->where('locale', 'fr')->value('variables'), true);

        $this->assertNotNull(DB::table('system_email_templates')->whereNull('organization_id')
            ->where('slug', 'loop_mention_created')->where('locale', 'fr')->first(), 'précondition : le gabarit global existe');

        // Une base installée avant T1922 : sa liste ignore encore les prénoms.
        // (Une base neuve naît avec, le catalogue les déclarant désormais.)
        $avant = ['recipient_name', 'author_name', 'loop_name', 'message_excerpt'];
        DB::table('system_email_templates')->whereNull('organization_id')
            ->where('slug', 'loop_mention_created')->where('locale', 'fr')
            ->update(['variables' => json_encode($avant)]);

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $textesApres = $instantane();
        $declarees = $variables('loop_mention_created');

        $migration->down();
        $this->assertSame($textesApres, $instantane(), 'down() ne touche à aucun sujet ni corps');
        $this->assertSame($avant, $variables('loop_mention_created'), 'down() remet la liste d\'avant');

        $migration->up();
        $this->assertSame($textesApres, $instantane(), 'up() ne touche à aucun sujet ni corps');
        $this->assertSame($declarees, $variables('loop_mention_created'));
        foreach (['recipient_first_name', 'author_first_name', 'author_short_name', 'author_name'] as $cle) {
            $this->assertContains($cle, $declarees);
        }

        $migration->up();
        $this->assertSame($declarees, $variables('loop_mention_created'), 'rejouée, la migration n\'ajoute rien');
    }

    public function test_l_apercu_montre_les_valeurs_de_l_envoi_reel(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $mention = $this->gabarit('loop_mention_created', 'x', ['first_name', 'author_short_name', 'recipient_first_name']);
        $this->actingAs($admin)
            ->postJson(route('admin.system-email-templates.preview', $mention), [
                'subject' => '{{ first_name }} | {{ author_short_name }} | {{ recipient_first_name }}',
                'content_html' => '<p>x</p>',
            ])->assertOk()->assertJsonPath('subject', 'Alex | Alex M. | Camille');

        // Les messages passent le NOM DE FAMILLE seul en `sender_name`.
        $message = $this->gabarit('new_message', 'x', ['sender_name', 'sender_first_name', 'first_name']);
        $this->actingAs($admin)
            ->postJson(route('admin.system-email-templates.preview', $message), [
                'subject' => '{{ sender_first_name }} {{ sender_name }} → {{ first_name }}',
                'content_html' => '<p>x</p>',
            ])->assertOk()->assertJsonPath('subject', 'Alex MARTIN → Camille');
    }

    public function test_tout_voir_et_l_editeur_signalent_que_first_name_designe_l_auteur(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $html = $this->actingAs($admin)->get(route('admin.system-email-templates.view-all', ['locale' => 'fr']))
            ->assertOk()->getContent();

        $attendus = SystemEmailTemplate::query()->whereNull('organization_id')->where('locale', 'fr')
            ->whereIn('slug', EmailerService::GABARITS_OU_FIRST_NAME_DESIGNE_L_AUTEUR)->count();
        $this->assertGreaterThan(0, $attendus, 'précondition : des gabarits concernés existent');
        $this->assertSame($attendus, substr_count($html, 'data-system-email-base-vars-author'));

        $mention = SystemEmailTemplate::query()->whereNull('organization_id')->where('locale', 'fr')
            ->where('slug', 'loop_mention_created')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.system-email-templates.edit', $mention))
            ->assertOk()->assertSee('data-system-email-base-vars-author', false)
            ->assertSee('{{ recipient_first_name }}', false);

        $bienvenue = SystemEmailTemplate::query()->whereNull('organization_id')->where('locale', 'fr')
            ->where('slug', WelcomeNotification::SLUG)->firstOrFail();
        $this->actingAs($admin)->get(route('admin.system-email-templates.edit', $bienvenue))
            ->assertOk()->assertDontSee('data-system-email-base-vars-author', false);
    }
}
