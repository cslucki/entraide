<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922, arbitrage de Cyril (30/11) — des espaces insécables dans les
 * guillemets français des gabarits d'email, pour que « » » ne passe plus seul
 * à la ligne.
 */
class TASK1922GuillemetsInsecablesTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_260000_espaces_insecables_guillemets_gabarits_email.php';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    public function test_catalogue_et_base_neuve_n_ont_plus_de_guillemet_a_espace_ordinaire(): void
    {
        $migration = $this->migration();
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $this->assertCount(21, $migration::avant());

        foreach ($catalogue as $slug => $definition) {
            $this->assertDoesNotMatchRegularExpression('/« | »/u', $definition['subject_fr'].$definition['content_html_fr'], $slug);
        }

        // TASK-1930 — puis le tutoiement, quand il part exactement de ce texte.
        foreach ($migration::avant() as $slug => $avant) {
            $this->assertSame($this->apresTutoiement1930($migration::objetApres($avant['subject']), true), $catalogue[$slug]['subject_fr'], $slug);
            $this->assertSame($this->apresTutoiement1930($migration::corpsApres($avant['content_html'])), $catalogue[$slug]['content_html_fr'], $slug);
        }

        // Base neuve : aucune ligne française n'a plus de guillemet à espace
        // ordinaire. Pas d'égalité stricte avec le catalogue : une base neuve
        // applique aussi, après lui, des reprises antérieures à T1922 (le
        // bouton stylé de T1894, par exemple).
        foreach (DB::table('system_email_templates')->where('locale', 'fr')->get(['slug', 'subject', 'content_html']) as $ligne) {
            $this->assertDoesNotMatchRegularExpression('/« | »/u', $ligne->subject.$ligne->content_html, $ligne->slug);
        }
    }

    public function test_la_reprise_ne_touche_que_le_texte_exact_et_se_defait(): void
    {
        $migration = $this->migration();
        $avant = $migration::avant()['entraide_declined'];
        $org = Organization::factory()->create(['slug' => 'org-1922g', 'is_active' => true]);
        $global = fn () => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'entraide_declined')->where('locale', 'fr')->firstOrFail();

        // Une base installée : la ligne porte le texte d'avant.
        $global()->update(['subject' => $avant['subject'], 'content_html' => $avant['content_html']]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'entraide_declined', 'locale' => 'fr', 'organization_id' => $org->id, 'name' => 'Déclinée',
            'subject' => 'Réponse pour « {{ title }} »', 'content_html' => '<p>À nous « {{ title }} »</p>', 'enabled' => true,
        ]);

        $migration->up();
        $this->assertSame("{{ sender_short_name }} vous a répondu pour «\u{00A0}{{ title }}\u{00A0}»", $global()->subject);
        $this->assertStringContainsString('pour «&nbsp;{{ title }}&nbsp;».', $global()->content_html);
        $this->assertSame('Réponse pour « {{ title }} »', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');

        $migration->up();
        $this->assertSame($migration::objetApres($avant['subject']), $global()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($avant['subject'], $global()->subject);
        $this->assertSame($avant['content_html'], $global()->content_html);
        $this->assertFalse(Schema::hasTable('system_email_templates_guillemets_avant_1922'));
    }
}
