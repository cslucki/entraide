<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\PointLedger;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Services\OrganizationInvitationMailer;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922 étape 2, famille Compte — les 7 gabarits humanisés, en FR et en EN.
 *
 * Tests réduits au minimum (consigne de Cyril, 30/11) : la CI porte la
 * régression. Le mécanisme de reprise est celui des trois familles précédentes,
 * déjà testé par elles.
 */
class TASK1922FamilleCompteTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_240000_humaniser_gabarits_famille_compte.php';

    /** TASK-1923 — la reprise suivante de la newsletter (`{nouveaux_arrivants;6}`). */
    private const MIGRATION_1923 = 'migrations/2026_12_01_090100_ajouter_nouveaux_arrivants_au_gabarit_newsletter.php';

    /** TASK-1923 C8 — puis les titres dans les blocs et les liens « Voir … ». */
    private const MIGRATION_1923_SECTIONS = 'migrations/2026_12_01_090200_sections_de_la_newsletter_titres_et_liens.php';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1922c', 'name' => 'Entraide du Quartier', 'is_active' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_catalogue_et_base_neuve_portent_les_textes_de_la_reprise(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $reprises = (require database_path(self::MIGRATION))::reprises();
        $this->assertCount(14, $reprises, '7 gabarits × FR/EN');
        $newsletter1923 = (require database_path(self::MIGRATION_1923))::reprises();
        $sections1923 = (require database_path(self::MIGRATION_1923_SECTIONS))::reprises();

        foreach ($reprises as $reprise) {
            $cle = $reprise['slug'].' '.$reprise['locale'];
            $contenu = $reprise['apres_content'];

            // TASK-1923 — la newsletter a reçu ensuite le bloc des nouveaux
            // arrivants. Sa reprise part EXACTEMENT du texte posé ici ; le
            // catalogue et une base neuve portent le sien.
            if ($reprise['slug'] === 'weekly_help_digest') {
                $this->assertSame($contenu, $newsletter1923[$reprise['locale']]['avant'], $cle.' : T1923 part du texte T1922');
                $contenu = $newsletter1923[$reprise['locale']]['apres'];
                $this->assertSame($contenu, $sections1923[$reprise['locale']]['avant'], $cle.' : T1923 C8 part du texte C3');
                $contenu = $sections1923[$reprise['locale']]['apres'];
            }

            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $catalogue[$reprise['slug']]['subject_'.$reprise['locale']], $cle);
            $this->assertSame($this->apresGuillemets($contenu, $reprise['locale']), $catalogue[$reprise['slug']]['content_html_'.$reprise['locale']], $cle);

            $ligne = DB::table('system_email_templates')->whereNull('organization_id')
                ->where('slug', $reprise['slug'])->where('locale', $reprise['locale'])->first();
            $this->assertNotNull($ligne, $cle);
            $this->assertSame($this->apresGuillemets($contenu, $reprise['locale']), $ligne->content_html, $cle);
        }
    }

    public function test_la_bienvenue_salue_au_prenom_et_ne_dit_jamais_zero_point(): void
    {
        $membre = User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => 'Camille', 'name' => 'DURAND',
            'email_verified_at' => now(), 'preferred_locale' => 'fr',
        ]);

        $sansPoint = (new WelcomeNotification)->toMail($membre);
        $this->assertSame('Bienvenue, Camille !', $sansPoint->subject);
        $html = html_entity_decode((string) $sansPoint->render(), ENT_QUOTES);
        $this->assertStringContainsString('découvrez les demandes et les propositions d’aide', $html);
        $this->assertDoesNotMatchRegularExpression('/(?<!\d)0 points?/', $html);
        $this->assertStringNotContainsString('DURAND', $html);

        PointLedger::query()->create(['user_id' => $membre->id, 'organization_id' => $this->org->id, 'delta' => 100, 'reason' => 'welcome_bonus']);
        $html = html_entity_decode((string) (new WelcomeNotification)->toMail($membre)->render(), ENT_QUOTES);
        $this->assertStringContainsString('100 points de bienvenue vous attendent', $html);
    }

    public function test_l_invitation_dans_l_organisation_salue_par_le_nom_saisi_dans_sa_langue(): void
    {
        config(['mail.default' => 'array']);
        Mail::forgetMailers();
        $invitant = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Cyril', 'name' => 'SLUCKI']);
        $envoyer = function (?string $prenom, ?string $nom, string $langue) use ($invitant) {
            $invitation = OrganizationInvitation::factory()->create([
                'organization_id' => $this->org->id, 'created_by_user_id' => $invitant->id,
                'recipient_first_name' => $prenom, 'recipient_name' => $nom, 'locale' => $langue,
            ]);
            app(OrganizationInvitationMailer::class)->send($invitation);

            return Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        };

        $fr = $envoyer('Camille', 'DURAND', 'fr');
        $this->assertSame('Cyril SLUCKI vous invite à rejoindre Entraide du Quartier', $fr->getSubject());
        $this->assertStringContainsString('<p>Bonjour Camille,</p>', (string) $fr->getHtmlBody());

        // Sans prénom : le nom tel que saisi ; sans rien : « Bonjour, » seul.
        $this->assertStringContainsString('<p>Bonjour DURAND,</p>', (string) $envoyer(null, 'DURAND', 'fr')->getHtmlBody());
        $this->assertStringContainsString('<p>Bonjour,</p>', (string) $envoyer(null, null, 'fr')->getHtmlBody());
        // La langue de l'invitation, pas celle de la session.
        app()->setLocale('fr');
        $this->assertStringContainsString('<p>Hello Camille,</p>', (string) $envoyer('Camille', null, 'en')->getHtmlBody());
    }
}
