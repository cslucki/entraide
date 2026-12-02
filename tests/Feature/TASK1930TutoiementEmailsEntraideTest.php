<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-1930 lot 1 — les 13 emails d'entraide et d'échanges passent au « tu ».
 *
 * Trois sources disent le même texte : le catalogue du seeder, le texte de
 * secours `lang/fr/gabarits_email.php` (égalité déjà imposée par
 * `TASK1922Etape4TextesParDefautTest`) et la base, reprise par la migration
 * à égalité stricte.
 */
class TASK1930TutoiementEmailsEntraideTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_140000_tutoyer_les_emails_entraide_et_echanges.php';

    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    /** « vous / votre / vos », et les verbes en « -ez » (« allez », « copiez ») ; « chez » n'en est pas un. */
    private const VOUVOIEMENT = '/\b(vous|votre|vos)\b|\b(?!chez\b)\p{L}+ez\b/iu';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    public function test_les_13_modeles_ne_vouvoient_plus_et_le_catalogue_porte_le_texte_de_la_reprise(): void
    {
        $reprises = $this->migration()::reprises();
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $this->assertCount(13, $reprises);

        foreach ($reprises as $reprise) {
            $slug = $reprise['slug'];
            $this->assertSame('fr', $reprise['locale'], $slug.' : seul le français change');
            $this->assertMatchesRegularExpression(self::VOUVOIEMENT, $reprise['avant_subject'].$reprise['avant_content'], $slug.' : le texte d’avant vouvoyait');
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $reprise['apres_subject'].$reprise['apres_content'], $slug);
            $this->assertSame($reprise['apres_subject'], $catalogue[$slug]['subject_fr'], $slug);
            $this->assertSame($reprise['apres_content'], $catalogue[$slug]['content_html_fr'], $slug);
        }
    }

    public function test_la_phrase_des_points_recus_tutoie(): void
    {
        $this->assertSame('1 point t’a été transféré.', trans_choice('notifications.entraide_points_received_sentence', 1, [], 'fr'));
        $this->assertSame('20 points t’ont été transférés.', trans_choice('notifications.entraide_points_received_sentence', 20, [], 'fr'));
    }

    public function test_les_deux_accepte_nomment_la_personne_avec_qui_s_organiser(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();

        foreach (['entraide_accepted_helper', 'entraide_accepted_helped'] as $slug) {
            $this->assertStringContainsString('Il ne reste plus qu’à t’organiser avec {{ sender_first_name }}.', $catalogue[$slug]['content_html_fr'], $slug);
            $this->assertContains('sender_first_name', $catalogue[$slug]['variables'], $slug);
        }
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_sauvegarde_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->firstWhere('slug', 'transaction_help_offered');
        $org = Organization::factory()->create(['slug' => 'org-1930', 'is_active' => true]);
        $global = fn () => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'transaction_help_offered')->where('locale', 'fr')->firstOrFail();

        // Une base installée : la ligne porte le texte d'avant (celui de la PROD au 02/12).
        $global()->update(['subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content']]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'transaction_help_offered', 'locale' => 'fr', 'organization_id' => $org->id, 'name' => 'Proposition',
            'subject' => 'Texte écrit par l’organisation, avec vous', 'content_html' => '<p>À nous</p>', 'enabled' => true,
        ]);
        $anglais = SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'transaction_help_offered')->where('locale', 'en')->firstOrFail()->subject;

        $migration = $this->migration();
        $migration->up();

        $this->assertSame($reprise['apres_subject'], $global()->subject);
        $this->assertSame($reprise['apres_content'], $global()->content_html);
        $this->assertSame('Texte écrit par l’organisation, avec vous', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');
        $this->assertSame($anglais, SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'transaction_help_offered')->where('locale', 'en')->firstOrFail()->subject, 'l’anglais ne change pas');
        $this->assertSame($reprise['avant_subject'], DB::table(self::SAUVEGARDE)->where('template_id', $global()->id)->value('subject'));

        $migration->up();
        $this->assertSame($reprise['apres_subject'], $global()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($reprise['avant_subject'], $global()->subject);
        $this->assertSame($reprise['avant_content'], $global()->content_html);
        $this->assertSame('Texte écrit par l’organisation, avec vous', $personnalise->fresh()->subject);
        $this->assertTrue(! Schema::hasTable(self::SAUVEGARDE) || DB::table(self::SAUVEGARDE)->where('famille', 'entraide_echanges')->doesntExist(),
            'les lignes du lot 1 quittent la sauvegarde (la table disparaît quand elle est vide)');
    }

    public function test_un_texte_modifie_depuis_n_est_pas_restaure_par_down(): void
    {
        $reprise = collect($this->migration()::reprises())->firstWhere('slug', 'entraide_declined');
        $global = fn () => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'entraide_declined')->where('locale', 'fr')->firstOrFail();
        $global()->update(['subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content']]);

        $migration = $this->migration();
        $migration->up();
        $global()->update(['subject' => 'Réécrit dans l’administration']);
        $migration->down();

        $this->assertSame('Réécrit dans l’administration', $global()->subject);
    }
}
