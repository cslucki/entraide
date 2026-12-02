<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * TASK-1930 lot 3 — les 7 derniers emails (inscription, invitations, liaison
 * de comptes, newsletter) passent au « tu », ainsi que tout ce qui part par
 * email sans être un modèle : pied commun, anciens textes de secours, vues de
 * repli, réinitialisation du mot de passe.
 */
class TASK1930TutoiementEmailsCompteInvitationsNewsletterTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_160000_tutoyer_les_emails_compte_invitations_newsletter.php';

    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    /** « vous / votre / vos », et les verbes en « -ez » (« allez », « copiez ») ; « chez » n'en est pas un. */
    private const VOUVOIEMENT = '/\b(vous|votre|vos)\b|\b(?!chez\b)\p{L}+ez\b/iu';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    public function test_les_7_modeles_ne_vouvoient_plus_et_le_catalogue_porte_le_texte_de_la_reprise(): void
    {
        $reprises = $this->migration()::reprises();
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $this->assertCount(7, $reprises);

        foreach ($reprises as $reprise) {
            $slug = $reprise['slug'];
            $this->assertSame('fr', $reprise['locale'], $slug.' : seul le français change');
            $this->assertMatchesRegularExpression(self::VOUVOIEMENT, $reprise['avant_subject'].$reprise['avant_content'], $slug.' : le texte d’avant vouvoyait');
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $reprise['apres_subject'].$reprise['apres_content'], $slug);
            $this->assertSame($reprise['apres_subject'], $catalogue[$slug]['subject_fr'], $slug);
            $this->assertSame($reprise['apres_content'], $catalogue[$slug]['content_html_fr'], $slug);
        }
    }

    public function test_plus_aucun_modele_francais_du_catalogue_ne_vouvoie(): void
    {
        foreach (SystemEmailTemplateSeeder::definitions() as $slug => $definition) {
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, strip_tags($definition['subject_fr'].' '.$definition['content_html_fr']), $slug);
        }
    }

    public function test_les_textes_d_email_hors_modeles_tutoient(): void
    {
        $textes = [
            'welcome_points_sentence' => trans('notifications.welcome_points_sentence', [], 'fr'),
            'email_exchange' => trans('messages.email_exchange', [], 'fr'),
            'auth.myorg_mail et reset_mail' => collect(trans('auth', [], 'fr'))->filter(fn ($v, $k) => str_starts_with($k, 'myorg_mail_') || str_starts_with($k, 'reset_mail_'))->all(),
            'fr.json' => json_decode(File::get(lang_path('fr.json')), true),
        ];
        // Les anciens textes de secours, et le pied « Pour ne plus recevoir cet email ».
        foreach (trans('notifications.email', [], 'fr') as $cle => $texte) {
            $textes['notifications.email.'.$cle] = $texte;
        }
        // Les vues de repli et la fin commune, commentaires Blade retirés.
        foreach (File::allFiles(resource_path('views/emails')) as $vue) {
            $textes['vue '.$vue->getRelativePathname()] = preg_replace('/\{\{--.*?--\}\}/s', '', $vue->getContents());
        }

        foreach ($textes as $cle => $texte) {
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, strip_tags(implode(' ', (array) collect($texte)->flatten()->all())), $cle);
        }
    }

    public function test_une_base_neuve_porte_deja_le_tutoiement(): void
    {
        $lignes = DB::table('system_email_templates')->whereNull('organization_id')->where('locale', 'fr')
            ->whereIn('slug', collect($this->migration()::reprises())->pluck('slug'))->get(['slug', 'subject', 'content_html']);

        $this->assertNotEmpty($lignes, 'précondition : des modèles du lot existent dans une base neuve');
        foreach ($lignes as $ligne) {
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $ligne->subject.$ligne->content_html, $ligne->slug);
        }
    }

    public function test_la_reprise_de_la_newsletter_ne_remplace_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->firstWhere('slug', 'weekly_help_digest');
        $org = Organization::factory()->create(['slug' => 'org-1930c', 'is_active' => true]);
        $global = fn () => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'weekly_help_digest')->where('locale', 'fr')->firstOrFail();

        $global()->update(['subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content']]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'weekly_help_digest', 'locale' => 'fr', 'organization_id' => $org->id, 'name' => 'Newsletter',
            'subject' => 'Notre lettre', 'content_html' => '<p>Vous recevez notre lettre</p>', 'enabled' => true,
        ]);

        $migration = $this->migration();
        $migration->up();

        $this->assertSame($reprise['apres_content'], $global()->content_html);
        $this->assertStringContainsString('Tu reçois cette lettre parce que tu es membre de', $global()->content_html);
        $this->assertSame('<p>Vous recevez notre lettre</p>', $personnalise->fresh()->content_html, 'un texte personnalisé n’est jamais écrasé');
        $this->assertSame('compte_invitations_newsletter', DB::table(self::SAUVEGARDE)->where('template_id', $global()->id)->value('famille'));

        $migration->up();
        $this->assertSame($reprise['apres_content'], $global()->content_html, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($reprise['avant_subject'], $global()->subject);
        $this->assertSame($reprise['avant_content'], $global()->content_html);
        $this->assertSame('<p>Vous recevez notre lettre</p>', $personnalise->fresh()->content_html);
    }
}
