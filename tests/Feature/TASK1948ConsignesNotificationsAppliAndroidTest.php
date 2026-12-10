<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Pwa\PwaInstallContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1948 — dans l'appli installée sur Android, des notifications refusées
 * se rouvrent dans les paramètres du TÉLÉPHONE, pas dans « les réglages du site ».
 *
 * ## Ce qui a été mesuré le 10/12/2026 (Samsung S23, Android 16, Chrome 159)
 *
 * Dans l'appli du Play Store, Chrome confie l'autorisation des notifications à
 * l'application Android, et il ne relit cette autorisation qu'à son propre
 * démarrage. La consigne affichée jusque-là — « réglages du site (icône à côté
 * de l'adresse) » — n'existe pas dans l'appli : pas de barre d'adresse. Et
 * autoriser dans Android sans redémarrer ne changeait rien à l'écran. La seule
 * consigne qui débloque tous les cas mesurés tient en deux gestes : autoriser
 * l'appli dans les paramètres Android, puis redémarrer le téléphone.
 *
 * ## Le partage des rôles
 *
 * Le choix du texte se fait dans le navigateur (appli installée + Android) :
 * il ne se lit pas depuis PHP. Ce fichier mesure donc ce que le serveur doit
 * fournir — les deux consignes, dans les deux langues — et garde, sur la
 * source des scripts, la règle qui choisit entre elles. Le rendu réel est
 * consigné dans la recette du TASK file.
 */
class TASK1948ConsignesNotificationsAppliAndroidTest extends TestCase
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

    public function test_la_page_de_l_appareil_fournit_la_consigne_propre_a_l_appli_android(): void
    {
        $this->actingAs($this->membre)->get(route('notifications.device.edit'))->assertOk()
            ->assertSee('data-text-denied-android="'.e(__('push.state_denied_android')).'"', false)
            ->assertSee('data-text-denied-android-help="'.e(__('push.denied_android_help')).'"', false)
            // La consigne du navigateur reste servie : elle vaut hors de l'appli.
            ->assertSee('data-text-denied-help="'.e(__('push.denied_help')).'"', false);
    }

    public function test_la_carte_de_premier_lancement_fournit_la_consigne_propre_a_l_appli_android(): void
    {
        if (! PwaInstallContext::annonceLesNotifications()) {
            $this->markTestSkipped('canal fermé sur cette branche : le bloc n’est pas rendu');
        }

        $this->actingAs($this->membre)->get('/boucles')->assertOk()
            ->assertSee('data-push-text-denied-android-body="'.e(__('pwa.first_run_denied_android_body')).'"', false)
            ->assertSee('data-push-text-denied-body', false);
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
    public function test_la_consigne_android_nomme_le_chemin_du_telephone_et_le_redemarrage(
        string $langue,
        string $chemin,
        string $redemarrage,
        array $interdits,
    ): void {
        app()->setLocale($langue);

        foreach (['pwa.first_run_denied_android_body', 'push.denied_android_help'] as $cle) {
            $texte = __($cle);

            $this->assertNotSame($cle, $texte, "clé absente en {$langue} : {$cle}");
            $this->assertStringContainsString($chemin, $texte, $cle);
            $this->assertStringContainsString('Notifications', $texte, $cle);
            // Sans redémarrage, Chrome garde l'ancien état : la consigne
            // serait suivie à la lettre et ne changerait rien à l'écran.
            $this->assertStringContainsStringIgnoringCase($redemarrage, $texte, $cle);

            foreach ($interdits as $interdit) {
                $this->assertStringNotContainsStringIgnoringCase($interdit, $texte, "{$cle} : « {$interdit} »");
            }
        }

        // Le libellé d'état ne doit plus accuser « le navigateur » dans l'appli.
        $etat = __('push.state_denied_android');
        $this->assertNotSame('push.state_denied_android', $etat);
        $this->assertStringNotContainsStringIgnoringCase($langue === 'fr' ? 'navigateur' : 'browser', $etat);

        // Le diagnostic PWA complet donnait déjà le chemin Android : il lui
        // manquait le redémarrage.
        $this->assertStringContainsStringIgnoringCase($redemarrage, __('pwa.diagnostic.help.push_permission'));
    }

    public function test_les_scripts_choisissent_la_consigne_android_dans_l_appli_installee(): void
    {
        $commun = file_get_contents(resource_path('js/push-abonnement.js'));
        $appareil = file_get_contents(resource_path('js/push-device.js'));
        $premierLancement = file_get_contents(resource_path('js/push-first-run.js'));

        // La règle vit à UN endroit, et repose sur les deux faits mesurés :
        // appli lancée installée, sur Android.
        $this->assertStringContainsString('export const estAppliAndroid', $commun);
        $this->assertMatchesRegularExpression(
            '/export const estAppliAndroid[\s\S]{0,700}display-mode: standalone[\s\S]{0,400}Android/',
            $commun,
        );

        // Les deux écrans la consultent, et gardent la consigne du navigateur
        // en repli : un attribut absent ne doit jamais laisser un écran vide.
        $this->assertStringContainsString('estAppliAndroid()', $appareil);
        $this->assertStringContainsString('textes.textDeniedAndroid', $appareil);
        $this->assertStringContainsString('textes.textDeniedAndroidHelp', $appareil);

        $this->assertStringContainsString('estAppliAndroid()', $premierLancement);
        $this->assertStringContainsString('pushTextDeniedAndroidBody', $premierLancement);
    }
}
