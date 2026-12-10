<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Pwa\PwaInstallContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1949 — dans l'appli installée sur Android, un appui sur « Activer »
 * qui ne se termine ni par un accord ni par un refus affiche la consigne.
 *
 * ## Ce qui a été mesuré le 10/12/2026 (appli du Play Store réinstallée)
 *
 * Après une réinstallation, tant que Chrome n'a pas redémarré, il ne reconnaît
 * plus l'appli : la demande d'autorisation ne peut pas s'afficher, et elle se
 * termine sans accord ni refus. La page repeignait alors « Non activées » sans
 * un mot — cinq appuis de suite, aucune fenêtre, aucun message. La consigne de
 * TASK-1948 ne couvrait que le refus.
 *
 * ## Le partage des rôles
 *
 * Comme pour TASK-1948, le choix se fait dans le navigateur. Ce fichier mesure
 * ce que le serveur fournit (la consigne, dans les deux langues) et garde, sur
 * la source des scripts, la règle qui l'affiche. Le rendu réel est consigné
 * dans la recette du TASK file.
 */
class TASK1949ActiverSansEffetAppliAndroidTest extends TestCase
{
    use RefreshDatabase;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('webpush.enabled', true);
        config()->set('webpush.vapid.public_key', str_repeat('B', 87));

        $organization = Organization::factory()->create(['is_active' => true]);
        $this->membre = User::factory()->create(['organization_id' => $organization->id]);
    }

    public function test_la_page_de_l_appareil_fournit_la_consigne_de_l_appui_sans_effet(): void
    {
        $this->actingAs($this->membre)->get(route('notifications.device.edit'))->assertOk()
            ->assertSee(
                'data-text-enable-no-effect-android-help="'.e(__('push.enable_no_effect_android_help')).'"',
                false,
            );
    }

    public function test_la_carte_de_premier_lancement_fournit_la_consigne_de_l_appui_sans_effet(): void
    {
        if (! PwaInstallContext::annonceLesNotifications()) {
            $this->markTestSkipped('canal fermé sur cette branche : le bloc n’est pas rendu');
        }

        $this->actingAs($this->membre)->get('/boucles')->assertOk()
            ->assertSee(
                'data-push-text-no-effect-android-body="'.e(__('pwa.first_run_no_effect_android_body')).'"',
                false,
            );
    }

    /**
     * @return array<string, array{string, string, string, list<string>}>
     */
    public static function consignesParLangue(): array
    {
        return [
            'français' => ['fr', 'Applications', 'redémarre', ['adresse', 'navigateur', 'vous ', 'votre', 'vos ']],
            'anglais' => ['en', 'Apps', 'restart', ['address', 'browser']],
        ];
    }

    /**
     * @param  list<string>  $interdits
     */
    #[DataProvider('consignesParLangue')]
    public function test_la_consigne_nomme_le_chemin_du_telephone_et_le_redemarrage(
        string $langue,
        string $chemin,
        string $redemarrage,
        array $interdits,
    ): void {
        app()->setLocale($langue);

        foreach (['pwa.first_run_no_effect_android_body', 'push.enable_no_effect_android_help'] as $cle) {
            $texte = __($cle);

            $this->assertNotSame($cle, $texte, "clé absente en {$langue} : {$cle}");
            $this->assertStringContainsString($chemin, $texte, $cle);
            $this->assertStringContainsString('Notifications', $texte, $cle);
            $this->assertStringContainsStringIgnoringCase($redemarrage, $texte, $cle);

            foreach ($interdits as $interdit) {
                $this->assertStringNotContainsStringIgnoringCase($interdit, $texte, "{$cle} : « {$interdit} »");
            }
        }
    }

    public function test_les_scripts_affichent_la_consigne_quand_la_demande_reste_sans_reponse(): void
    {
        $appareil = file_get_contents(resource_path('js/push-device.js'));
        $premierLancement = file_get_contents(resource_path('js/push-first-run.js'));

        // Page de l'appareil : la branche « ni accord ni refus » ne repeint
        // plus en silence dans l'appli installée sur Android.
        $this->assertMatchesRegularExpression(
            "/permission !== 'granted'[\s\S]{0,900}estAppliAndroid\(\)[\s\S]{0,200}textes\.textEnableNoEffectAndroidHelp/",
            $appareil,
        );

        // Carte du bas : même règle, et AUCUN report — après le redémarrage,
        // la proposition doit revenir d'elle-même.
        $this->assertStringContainsString('pushTextNoEffectAndroidBody', $premierLancement);
        $this->assertMatchesRegularExpression(
            "/Notification\.permission !== 'granted' && estAppliAndroid\(\)/",
            $premierLancement,
        );
        $this->assertStringContainsString("proposer('sans-effet')", $premierLancement);
        $this->assertMatchesRegularExpression('/if \(!sansReport\) reporter\(\);/', $premierLancement);
    }
}
