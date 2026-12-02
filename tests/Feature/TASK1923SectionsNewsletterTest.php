<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Support\Email\HelpDigestBlocks;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1923 C8 (demande Cyril, 01/12) — les cinq sections de la newsletter
 * se comportent de meme : titre dans le bloc (`{type;N;Titre}`), rien du
 * tout a 0 ou sans element, un lien « Voir … » en fin de section.
 */
class TASK1923SectionsNewsletterTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_01_090200_sections_de_la_newsletter_titres_et_liens.php';

    private const MIGRATION_C3 = 'migrations/2026_12_01_090100_ajouter_nouveaux_arrivants_au_gabarit_newsletter.php';

    private const SAUVEGARDE = 'system_email_templates_textes_avant_1923_sections';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-sections']);
        app()->forgetInstance('current_organization');
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function contenuComplet(): void
    {
        $auteur = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Léa']);
        $auteur->forceFill(['created_at' => now()->subDays(60)])->save();
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $this->org->id, 'user_id' => $auteur->id, 'title' => 'Une demande', 'status' => 'open',
        ]));
        Service::withoutGlobalScopes()->forceCreate(Service::factory()->raw([
            'organization_id' => $this->org->id, 'user_id' => $auteur->id, 'title' => 'Une proposition',
        ]));
        (new BlogPost)->forceFill([
            'user_id' => $auteur->id, 'organization_id' => $this->org->id, 'title' => 'Un billet', 'summary' => 'Resume',
            'content' => '<p>x</p>', 'status' => 'published', 'published_at' => now()->subHour(), 'listed_in_blog' => true,
        ])->save();
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'created_by' => $auteur->id, 'visibility' => 'private']);
        (new LoopEvent)->forceFill([
            'organization_id' => $this->org->id, 'loop_id' => $boucle->id, 'created_by' => $auteur->id, 'title' => 'Un atelier',
            'format' => LoopEvent::FORMAT_IN_PERSON, 'location' => 'Salle A', 'starts_at' => now()->addDays(2),
            'timezone' => 'Europe/Paris', 'visibility' => LoopEvent::VISIBILITY_ORGANIZATION, 'status' => LoopEvent::STATUS_SCHEDULED,
        ])->save();
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Nora', 'name' => 'Petit']);
    }

    public function test_a_zero_comme_sans_element_chaque_section_disparait_avec_son_titre(): void
    {
        $blocs = new HelpDigestBlocks;
        $gabarit = '<p>A</p>{evenements;3;Agenda}{nouveaux_arrivants;6;Arrivants}{demande_aide;3;Besoins}{proposition_aide;3;Offres}{billets_blog;3;Blog}<p>B</p>';

        // Rien a montrer : plus de titre ni de code brut (le defaut signale par Cyril).
        $this->assertSame('<p>A</p><p>B</p>', $blocs->developper($gabarit, $this->org, 'fr'));

        $this->contenuComplet();
        $blocs = new HelpDigestBlocks;
        $this->assertSame('<p>A</p><p>B</p>', $blocs->developper($gabarit, $this->org, 'fr', 0, 0, 0, 0, 0));
        $this->assertSame('<p>A</p><p>B</p>', $blocs->developper(str_replace(';3;', ';0;', str_replace(';6;', ';0;', $gabarit)), $this->org, 'fr'));
    }

    public function test_chaque_section_porte_son_titre_et_son_lien_voir_tout(): void
    {
        $this->contenuComplet();

        $fr = (new HelpDigestBlocks)->developper('{evenements;3}{nouveaux_arrivants;6}{demande_aide;3}{proposition_aide;3}{billets_blog;3}', $this->org, 'fr');

        // Sans titre ecrit : le titre par defaut de la langue.
        foreach (['>Agenda</h2>', '>Ils viennent de nous rejoindre</h2>', '>Ils ont besoin d’aide</h2>', '>Ils proposent leur aide</h2>', '>À lire sur le blog</h2>'] as $titre) {
            $this->assertStringContainsString($titre, $fr);
        }
        $liens = [
            'Voir l’agenda' => route('organization.events.agenda', ['organization' => 'org-sections']),
            'Voir l’annuaire' => route('organization.members.index', ['organization' => 'org-sections', 'view' => 'latest']),
            'Voir les demandes d’aide' => route('organization.explorer', ['organization' => 'org-sections', 'tab' => 'requests']),
            'Voir les propositions d’aide' => route('organization.explorer', ['organization' => 'org-sections', 'tab' => 'services']),
            'Voir tout le blog' => route('organization.blog.index', ['organization' => 'org-sections']),
        ];
        foreach ($liens as $libelle => $url) {
            $this->assertStringContainsString('<a href="'.e($url).'" style="font-weight:600">'.$libelle.'</a>', $fr, $libelle);
        }
        $this->assertStringNotContainsString('Voir toutes les demandes et propositions', $fr);

        $en = (new HelpDigestBlocks)->developper('{demande_aide;3}{proposition_aide;3}{billets_blog;3}{evenements;3}{nouveaux_arrivants;6}', $this->org, 'en');
        foreach (['They need help', 'They offer their help', 'See all help requests', 'See all help offers', 'See the whole blog', 'See the calendar', 'See the directory'] as $texte) {
            $this->assertStringContainsString($texte, $en);
        }
    }

    public function test_le_titre_ecrit_dans_le_modele_remplace_le_titre_par_defaut_et_reste_echappe(): void
    {
        $this->contenuComplet();

        $html = (new HelpDigestBlocks)->developper('{demande_aide;3;Un coup de main ?}{billets_blog;3;Nos &laquo;&nbsp;billets&nbsp;&raquo; <b>}', $this->org, 'fr');

        $this->assertStringContainsString('>Un coup de main ?</h2>', $html);
        $this->assertStringNotContainsString('Ils ont besoin d’aide', $html);
        $this->assertStringContainsString('>Nos «'."\u{00A0}".'billets'."\u{00A0}".'» &lt;b&gt;</h2>', $html, 'Entites du modele decodees, puis titre echappe.');
        $this->assertStringContainsString('Une demande', $html);
    }

    public function test_catalogue_et_base_neuve_portent_le_texte_de_c8(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions()['weekly_help_digest'];
        $c3 = (require database_path(self::MIGRATION_C3))::reprises();

        foreach ($this->migration()::reprises() as $locale => $reprise) {
            $ligne = SystemEmailTemplate::query()->whereNull('organization_id')
                ->where('slug', 'weekly_help_digest')->where('locale', $locale)->firstOrFail();

            $this->assertSame($c3[$locale]['apres'], $reprise['avant'], $locale.' : C8 part du texte de C3');
            // TASK-1930 — puis le tutoiement de la phrase de désinscription (FR).
            $this->assertSame($this->apresTutoiement1930($reprise['apres']), $catalogue['content_html_'.$locale], $locale);
            $this->assertSame($this->apresTutoiement1930($reprise['apres']), $ligne->content_html, $locale);
            $this->assertStringNotContainsString('<h2', $reprise['apres'], $locale.' : plus de titre hors bloc');
            $this->assertStringNotContainsString('explorer_url', $reprise['apres'], $locale.' : plus de bouton global');
            $this->assertStringContainsString('{evenements;3;Agenda}', $reprise['apres'], $locale);
            $this->assertLessThan(strpos($reprise['apres'], '{demande_aide;3;'), strpos($reprise['apres'], '{nouveaux_arrivants;6;'), $locale);
        }
    }

    public function test_la_reprise_ne_touche_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = $this->migration()::reprises()['fr'];
        $org = Organization::factory()->create(['is_active' => true]);
        $global = SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'weekly_help_digest')->where('locale', 'fr')->firstOrFail();
        // L'etat du jumeau et de la PROD avant la reprise : le texte de C3.
        $global->forceFill(['content_html' => $reprise['avant']])->save();
        $surcharge = $global->replicate()->forceFill(['organization_id' => $org->id, 'content_html' => $reprise['avant']]);
        $surcharge->save();
        $modifie = $global->replicate()->forceFill(['organization_id' => Organization::factory()->create()->id, 'content_html' => '<p>Texte maison</p>{demande_aide;3}']);
        $modifie->save();

        $migration = $this->migration();
        $migration->up();
        $migration->up();

        $this->assertSame($reprise['apres'], $global->fresh()->content_html);
        $this->assertSame($reprise['apres'], $surcharge->fresh()->content_html);
        $this->assertSame('<p>Texte maison</p>{demande_aide;3}', $modifie->fresh()->content_html, 'Un texte modifie n est jamais ecrase.');
        $this->assertSame(2, DB::table(self::SAUVEGARDE)->count(), 'Une sauvegarde par ligne reprise, pas de doublon.');

        $surcharge->forceFill(['content_html' => $reprise['apres'].'<p>Ajout</p>'])->save();
        $migration->down();

        $this->assertSame($reprise['avant'], $global->fresh()->content_html);
        $this->assertSame($reprise['apres'].'<p>Ajout</p>', $surcharge->fresh()->content_html, 'Modifie depuis : down() le garde.');
        $this->assertFalse(Schema::hasTable(self::SAUVEGARDE));
    }
}
