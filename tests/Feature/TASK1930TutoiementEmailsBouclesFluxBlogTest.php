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
 * TASK-1930 lot 2 — les 15 emails des Boucles, du Flux et du Blog passent au
 * « tu ». Même méthode que le lot 1 : catalogue, texte de secours et reprise
 * en base à égalité stricte, avec sauvegarde.
 */
class TASK1930TutoiementEmailsBouclesFluxBlogTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_150000_tutoyer_les_emails_boucles_flux_blog.php';

    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    /** « vous / votre / vos », et les verbes en « -ez » (« allez », « copiez ») ; « chez » n'en est pas un. */
    private const VOUVOIEMENT = '/\b(vous|votre|vos)\b|\b(?!chez\b)\p{L}+ez\b/iu';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    public function test_les_15_modeles_ne_vouvoient_plus_et_le_catalogue_porte_le_texte_de_la_reprise(): void
    {
        $reprises = $this->migration()::reprises();
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $this->assertCount(15, $reprises);

        foreach ($reprises as $reprise) {
            $slug = $reprise['slug'];
            $this->assertSame('fr', $reprise['locale'], $slug.' : seul le français change');
            $this->assertMatchesRegularExpression(self::VOUVOIEMENT, $reprise['avant_subject'].$reprise['avant_content'], $slug.' : le texte d’avant vouvoyait');
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $reprise['apres_subject'].$reprise['apres_content'], $slug);
            $this->assertSame($reprise['apres_subject'], $catalogue[$slug]['subject_fr'], $slug);
            $this->assertSame($reprise['apres_content'], $catalogue[$slug]['content_html_fr'], $slug);
        }
    }

    public function test_une_base_neuve_porte_deja_le_tutoiement(): void
    {
        // Les modèles posés par des migrations existent dans une base neuve ;
        // la reprise est passée sur eux.
        foreach (['loop_mention_created', 'loop_member_added', 'feed_post_mention_created', 'blog_todo_assigned'] as $slug) {
            $ligne = DB::table('system_email_templates')->whereNull('organization_id')
                ->where('slug', $slug)->where('locale', 'fr')->first(['subject', 'content_html']);

            $this->assertNotNull($ligne, $slug);
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $ligne->subject.$ligne->content_html, $slug);
        }
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_sauvegarde_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->firstWhere('slug', 'loop_mention_created');
        $org = Organization::factory()->create(['slug' => 'org-1930b', 'is_active' => true]);
        $global = fn () => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'loop_mention_created')->where('locale', 'fr')->firstOrFail();

        $global()->update(['subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content']]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'loop_mention_created', 'locale' => 'fr', 'organization_id' => $org->id, 'name' => 'Mention',
            'subject' => 'On parle de vous', 'content_html' => '<p>À nous</p>', 'enabled' => true,
        ]);

        $migration = $this->migration();
        $migration->up();

        $this->assertSame($reprise['apres_subject'], $global()->subject);
        $this->assertSame($reprise['apres_content'], $global()->content_html);
        $this->assertSame('On parle de vous', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');
        $this->assertSame('boucles_flux_blog', DB::table(self::SAUVEGARDE)->where('template_id', $global()->id)->value('famille'));

        $migration->up();
        $this->assertSame($reprise['apres_subject'], $global()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($reprise['avant_subject'], $global()->subject);
        $this->assertSame($reprise['avant_content'], $global()->content_html);
        $this->assertSame('On parle de vous', $personnalise->fresh()->subject);
    }

    public function test_defaire_le_lot_2_laisse_le_lot_1_et_sa_sauvegarde(): void
    {
        // Une base neuve naît déjà au « tu » (les migrations d'ajout lisent le
        // catalogue) : on remet une ligne de chaque lot telle que la PROD la
        // porte avant la TASK, puis on passe les deux reprises.
        $migrationLot1 = require database_path('migrations/2026_12_02_140000_tutoyer_les_emails_entraide_et_echanges.php');
        foreach ([[$migrationLot1, 'entraide_declined'], [$this->migration(), 'loop_member_added']] as [$migration, $slug]) {
            $reprise = collect($migration::reprises())->firstWhere('slug', $slug);
            DB::table('system_email_templates')->whereNull('organization_id')->where('slug', $slug)->where('locale', 'fr')
                ->update(['subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content']]);
            $migration->up();
        }
        $this->assertSame(1, DB::table(self::SAUVEGARDE)->where('famille', 'boucles_flux_blog')->count());
        $lot1 = DB::table('system_email_templates')->whereNull('organization_id')
            ->where('slug', 'entraide_declined')->where('locale', 'fr')->value('subject');

        $this->migration()->down();

        $this->assertSame(0, DB::table(self::SAUVEGARDE)->where('famille', 'boucles_flux_blog')->count());
        $this->assertGreaterThan(0, DB::table(self::SAUVEGARDE)->where('famille', 'entraide_echanges')->count());
        $this->assertTrue(Schema::hasTable(self::SAUVEGARDE), 'la table reste tant que le lot 1 y a des lignes');
        $this->assertSame($lot1, DB::table('system_email_templates')->whereNull('organization_id')
            ->where('slug', 'entraide_declined')->where('locale', 'fr')->value('subject'));
    }
}
