<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemNotificationTemplate;
use App\Support\Notifications\NotificationPushTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TASK-1931 — les notifications Push tutoient (français seulement).
 *
 * Le texte par défaut (fichier de langue) et la base (reprise par la
 * migration, à égalité stricte, avec sauvegarde) disent la même chose.
 */
class TASK1931TutoiementPushTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_170000_tutoyer_les_push.php';

    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931';

    private const VOUVOIEMENT = '/\b(vous|votre|vos)\b|\b(?!chez\b)\p{L}+ez\b/iu';

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function global(string $slug): SystemNotificationTemplate
    {
        return SystemNotificationTemplate::query()->whereNull('organization_id')
            ->where('slug', $slug)->where('locale', 'fr')->firstOrFail();
    }

    public function test_aucun_modele_push_francais_ne_vouvoie_et_le_defaut_porte_le_texte_de_la_reprise(): void
    {
        foreach (NotificationPushTemplates::slugs() as $slug) {
            $texte = NotificationPushTemplates::texteParDefaut($slug, 'fr');
            $this->assertDoesNotMatchRegularExpression(self::VOUVOIEMENT, $texte['title'].' '.$texte['body'], $slug);
        }

        $reprises = $this->migration()::reprises();
        $this->assertCount(13, $reprises);
        foreach ($reprises as $reprise) {
            $this->assertSame('fr', $reprise['locale']);
            $this->assertMatchesRegularExpression(self::VOUVOIEMENT, $reprise['avant_title'].' '.$reprise['avant_body'], $reprise['slug'].' : le texte d’avant vouvoyait');
            $defaut = NotificationPushTemplates::texteParDefaut($reprise['slug'], 'fr');
            $this->assertSame($reprise['apres_title'], $defaut['title'], $reprise['slug']);
            $this->assertSame($this->apresApercu($reprise['slug'], $reprise['apres_body']), $defaut['body'], $reprise['slug']);
        }
    }

    public function test_une_base_neuve_porte_deja_le_tutoiement(): void
    {
        foreach ($this->migration()::reprises() as $reprise) {
            $ligne = $this->global($reprise['slug']);
            $this->assertSame($reprise['apres_title'], $ligne->title, $reprise['slug']);
            $this->assertSame($this->apresApercu($reprise['slug'], $reprise['apres_body']), $ligne->body, $reprise['slug']);
        }
    }

    /** TASK-1931 C3 a ensuite ajoute l'apercu : le texte d'arrivee de cette reprise suit la chaine. */
    private function apresApercu(string $slug, string $corps): string
    {
        foreach (['migrations/2026_12_02_180000_apercu_dans_les_push.php', 'migrations/2026_12_02_190000_apercu_commentaires_et_regroupement_push.php', 'migrations/2026_12_02_200000_messages_prives_facon_whatsapp_push.php'] as $fichier) {
            foreach ((require database_path($fichier))::reprises() as $reprise) {
                if ($reprise['slug'] === $slug && $reprise['locale'] === 'fr' && $reprise['avant_body'] === $corps) {
                    $corps = $reprise['apres_body'];

                    break;
                }
            }
        }

        return $corps;
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_sauvegarde_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->firstWhere('slug', 'loop.invitation');
        $org = Organization::factory()->create(['is_active' => true]);

        $this->global('loop.invitation')->update(['title' => $reprise['avant_title'], 'body' => $reprise['avant_body']]);
        $propre = SystemNotificationTemplate::query()->create([
            'slug' => 'loop.invitation', 'locale' => 'fr', 'organization_id' => $org->id,
            'title' => '{{ prenom }} vous attend', 'body' => 'Venez vite.', 'enabled' => true,
        ]);
        // Un modèle global modifié dans l'administration n'est jamais écrasé.
        $modifie = $this->global('transaction.proposal_created');
        $modifie->update(['title' => 'Texte réécrit par le SuperAdmin']);

        $migration = $this->migration();
        $migration->up();

        $this->assertSame($reprise['apres_title'], $this->global('loop.invitation')->title);
        $this->assertSame($reprise['apres_body'], $this->global('loop.invitation')->body);
        $this->assertSame('{{ prenom }} vous attend', $propre->fresh()->title, 'la copie d’une organisation n’est jamais touchée');
        $this->assertSame('Texte réécrit par le SuperAdmin', $modifie->fresh()->title, 'un texte modifié n’est jamais écrasé');
        $this->assertSame($reprise['avant_title'], DB::table(self::SAUVEGARDE)->where('template_id', $this->global('loop.invitation')->id)->value('title'));
        $this->assertSame('{{ prenom }} invites you to “{{ boucle }}”', SystemNotificationTemplate::query()->whereNull('organization_id')
            ->where('slug', 'loop.invitation')->where('locale', 'en')->value('title'), 'l’anglais ne change pas');

        $migration->up();
        $this->assertSame($reprise['apres_title'], $this->global('loop.invitation')->title, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($reprise['avant_title'], $this->global('loop.invitation')->title);
        $this->assertSame($reprise['avant_body'], $this->global('loop.invitation')->body);
        $this->assertSame('{{ prenom }} vous attend', $propre->fresh()->title);
        $this->assertFalse(Schema::hasTable(self::SAUVEGARDE), 'la table de sauvegarde disparaît quand elle est vide');
    }
}
