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
 * TASK-1923 C3 — `{nouveaux_arrivants;6}` entre dans `weekly_help_digest`,
 * juste apres l'agenda, par reprise a egalite stricte du texte T1922.
 */
class TASK1923GabaritNewsletterArrivantsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_01_090100_ajouter_nouveaux_arrivants_au_gabarit_newsletter.php';

    private const SAUVEGARDE = 'system_email_templates_textes_avant_1923';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    public function test_catalogue_et_base_neuve_portent_le_bloc_apres_l_agenda(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions()['weekly_help_digest'];

        foreach (['fr', 'en'] as $locale) {
            $ligne = SystemEmailTemplate::query()->whereNull('organization_id')
                ->where('slug', 'weekly_help_digest')->where('locale', $locale)->firstOrFail();

            $this->assertSame($this->migration()::reprises()[$locale]['apres'], $catalogue['content_html_'.$locale], $locale);
            $this->assertSame($catalogue['content_html_'.$locale], $ligne->content_html, $locale);
            $this->assertSame(1, substr_count($ligne->content_html, '{nouveaux_arrivants;6}'), $locale);
            $this->assertStringContainsString('{evenements;3}{nouveaux_arrivants;6}<h2', $ligne->content_html, $locale);
            // Rien d'autre ne change : retirer le bloc rend le texte T1922.
            $this->assertSame($this->migration()::reprises()[$locale]['avant'], str_replace('{nouveaux_arrivants;6}', '', $ligne->content_html), $locale);
        }
    }

    public function test_la_reprise_ne_touche_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = $this->migration()::reprises()['fr'];
        $org = Organization::factory()->create(['is_active' => true]);
        $global = SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'weekly_help_digest')->where('locale', 'fr')->firstOrFail();
        // L'etat de la PROD avant la reprise : le texte T1922.
        $global->forceFill(['content_html' => $reprise['avant']])->save();
        $surcharge = $global->replicate()->forceFill(['organization_id' => $org->id, 'content_html' => $reprise['avant']]);
        $surcharge->save();
        $modifie = $global->replicate()->forceFill(['organization_id' => Organization::factory()->create()->id, 'content_html' => '<p>Texte maison</p>{evenements;3}']);
        $modifie->save();

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame($reprise['apres'], $global->fresh()->content_html);
        $this->assertSame($reprise['apres'], $surcharge->fresh()->content_html, 'Une surcharge identique au texte T1922 suit.');
        $this->assertSame('<p>Texte maison</p>{evenements;3}', $modifie->fresh()->content_html, 'Un texte modifie n est jamais ecrase.');
        $this->assertSame(2, DB::table(self::SAUVEGARDE)->count(), 'Une sauvegarde par ligne reprise, pas de doublon.');

        // Modifie depuis dans l'administration : down() le garde.
        $surcharge->forceFill(['content_html' => $reprise['apres'].'<p>Ajout</p>'])->save();
        $migration->down();

        $this->assertSame($reprise['avant'], $global->fresh()->content_html);
        $this->assertSame($reprise['apres'].'<p>Ajout</p>', $surcharge->fresh()->content_html);
        $this->assertFalse(Schema::hasTable(self::SAUVEGARDE));
    }
}
