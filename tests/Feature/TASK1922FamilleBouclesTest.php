<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\LoopMember;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Services\Loops\LoopInvitationMailer;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmailDeliverer;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922 étape 2, famille Boucles — les 9 gabarits humanisés, en FR et en EN.
 *
 * Deux données nouvelles, calculées par le code :
 * - `request_title` : la demande d'aide dit enfin CE QUI est demandé ;
 * - `recipient_greeting` : l'invitation extérieure salue par le nom saisi, ou
 *   par « Bonjour, » seul — jamais par l'adresse email.
 */
class TASK1922FamilleBouclesTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_220000_humaniser_gabarits_famille_boucles.php';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922b', 'name' => 'Entraide du Quartier', 'is_active' => true]);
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
            'email_verified_at' => now(), 'preferred_locale' => 'fr',
        ]);
    }

    private function boucle(User $proprietaire, User ...$membres): Loop
    {
        $boucle = Loop::factory()->create([
            'organization_id' => $this->org->id, 'created_by' => $proprietaire->id,
            'name' => 'Jardin partagé', 'status' => 'active',
        ]);

        foreach ([$proprietaire, ...$membres] as $personne) {
            LoopMember::create([
                'loop_id' => $boucle->id, 'user_id' => $personne->id, 'organization_id' => $this->org->id,
                'role' => $personne->is($proprietaire) ? 'owner' : 'member', 'status' => 'active', 'joined_at' => now(),
            ]);
        }

        return $boucle;
    }

    public function test_le_catalogue_du_seeder_porte_exactement_les_textes_de_la_reprise(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $reprises = $this->migration()::reprises();
        $this->assertCount(18, $reprises, '9 gabarits × FR/EN');

        foreach ($reprises as $reprise) {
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
        // Sur une base neuve, ces gabarits naissent du catalogue actuel : ils
        // portent d'emblée les nouveaux textes, sans passer par la reprise.
        foreach ($this->migration()::reprises() as $reprise) {
            $ligne = DB::table('system_email_templates')->whereNull('organization_id')
                ->where('slug', $reprise['slug'])->where('locale', $reprise['locale'])->first();

            $this->assertNotNull($ligne, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $ligne->subject, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_content'], $reprise['locale']), $ligne->content_html, $reprise['slug'].' '.$reprise['locale']);
        }
    }

    public function test_le_texte_d_avant_des_acceptations_groupees_est_celui_de_sa_migration(): void
    {
        // Gabarit ajouté le 28/11, après la reprise T1894 : une base installée
        // porte exactement le texte de sa migration d'origine.
        $origine = file_get_contents(database_path('migrations/2026_11_28_120000_add_loop_join_requests_accepted_grouped_email_template.php'));

        foreach ($this->migration()::reprises() as $reprise) {
            if ($reprise['slug'] !== 'loop_join_requests_accepted_grouped') {
                continue;
            }

            foreach (['avant_subject', 'avant_content'] as $cle) {
                $this->assertStringContainsString(str_replace("'", "\\'", $reprise[$cle]), $origine, $reprise['locale'].' '.$cle);
            }
        }
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->first(fn ($r) => $r['slug'] === 'loop_invitation' && $r['locale'] === 'fr');
        $autre = Organization::factory()->create(['slug' => 'org-1922b-autre', 'is_active' => true]);

        // Une copie conforme du texte d'avant, propre à une organisation : reprise.
        $copie = SystemEmailTemplate::query()->create([
            'slug' => 'loop_invitation', 'locale' => 'fr', 'organization_id' => $this->org->id, 'name' => 'Invitation',
            'subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content'],
            'variables' => ['recipient_name', 'sender_name'], 'enabled' => true,
        ]);
        // Un texte écrit par l'organisation : jamais écrasé.
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'loop_invitation', 'locale' => 'fr', 'organization_id' => $autre->id, 'name' => 'Invitation',
            'subject' => 'Texte écrit par l’organisation', 'content_html' => '<p>À nous</p>',
            'variables' => ['recipient_name'], 'enabled' => true,
        ]);

        $migration = $this->migration();
        $migration->up();

        $copie->refresh();
        $this->assertSame($reprise['apres_subject'], $copie->subject);
        $this->assertSame($reprise['apres_content'], $copie->content_html);
        $this->assertContains('recipient_greeting', $copie->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');

        $migration->up();
        $this->assertSame($reprise['apres_subject'], $copie->fresh()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $copie->refresh();
        $this->assertSame($reprise['avant_subject'], $copie->subject);
        $this->assertSame($reprise['avant_content'], $copie->content_html);
        $this->assertSame(['recipient_name', 'sender_name'], $copie->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject);
    }

    public function test_la_demande_d_aide_dit_ce_qui_est_demande(): void
    {
        Queue::fake();
        $auteur = $this->membre('Cyril', 'SLUCKI');
        $destinataire = $this->membre('Camille', 'DURAND');
        $boucle = $this->boucle($auteur, $destinataire);

        app(LoopMessageService::class)->sendHelpRequestMessage(
            $boucle, $auteur, 'Je pars deux semaines.', 'Arroser les tomates pendant mes vacances',
            'Un arrosage tous les deux jours', 'Vacances', 'coup_de_main',
        );
        $notification = MemberNotification::query()
            ->where('notification_key', NotificationCatalogue::LOOP_HELP_REQUEST_CREATED)
            ->where('recipient_id', $destinataire->id)->firstOrFail();

        app(NotificationEmailDeliverer::class)->deliver((string) $notification->id);

        $journal = EmailLog::query()->where('to_email', $destinataire->email)->latest('id')->firstOrFail();
        $corps = html_entity_decode((string) $journal->body_html, ENT_QUOTES);

        $this->assertSame("Cyril S. a besoin d’un coup de main dans «\u{00A0}Jardin partagé\u{00A0}»", $journal->subject);
        $this->assertStringContainsString('Bonjour Camille,', $corps);
        $this->assertStringContainsString('Arroser les tomates pendant mes vacances', $corps);
        $this->assertStringContainsString('Voir la demande</a>', $corps);
        $this->assertStringNotContainsString('SLUCKI', $corps);
        $this->assertStringNotContainsString('DURAND', $corps);
        $this->assertStringNotContainsString('{{', $corps);
    }

    public function test_l_invitation_exterieure_salue_par_le_nom_saisi_ou_par_bonjour_seul(): void
    {
        $this->seed(SystemEmailTemplateSeeder::class);
        $invitant = $this->membre('Cyril', 'SLUCKI');
        $boucle = $this->boucle($invitant);
        $invitation = fn (?string $nom) => LoopInvitation::factory()->create([
            'loop_id' => $boucle->id, 'organization_id' => $this->org->id, 'sender_id' => $invitant->id,
            'recipient_email' => 'camille@exemple.fr', 'recipient_name' => $nom, 'message' => null,
        ]);
        $mailer = app(LoopInvitationMailer::class);

        $avecNom = $mailer->compose($invitation('Camille Durand'), 'https://exemple.test/i', 'fr');
        $this->assertNull($avecNom['fallback_reason']);
        // L'invité ne connaît pas forcément l'invitant : son nom complet reste.
        $this->assertSame("Cyril SLUCKI vous invite dans la Boucle «\u{00A0}Jardin partagé\u{00A0}»", $avecNom['subject']);
        $this->assertStringContainsString('<p>Bonjour Camille Durand,</p>', $avecNom['body']);

        $sansNom = $mailer->compose($invitation(null), 'https://exemple.test/i', 'fr');
        $this->assertStringContainsString('<p>Bonjour,</p>', $sansNom['body']);
        $this->assertStringNotContainsString('Bonjour camille@exemple.fr', $sansNom['body'], 'jamais l’adresse dans le salut');

        $anglais = $mailer->compose($invitation('  '), 'https://exemple.test/i', 'en');
        $this->assertStringContainsString('<p>Hello,</p>', $anglais['body']);
    }
}
