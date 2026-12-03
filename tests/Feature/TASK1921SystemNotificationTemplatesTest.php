<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\PushSubscription;
use App\Models\SystemNotificationTemplate;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationPushTemplates;
use App\Support\Notifications\NotificationPushText;
use App\Support\Notifications\NotificationWebPushDeliverer;
use App\Support\Push\PushTestPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TASK-1921 — « Template notification système » : les textes des Push en
 * base, modifiables depuis le SuperAdmin, avec le fichier de langue en repli.
 */
class TASK1921SystemNotificationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    private User $patrick;

    private User $destinataire;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'preferred_locale' => 'fr']);
        $this->patrick = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Patrick', 'name' => 'Nomdefamille']);
        $this->destinataire = User::factory()->create(['organization_id' => $this->org->id]);
        $this->boucle = Loop::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Jardin partagé',
            'visibility' => 'private',
            'created_by' => $this->patrick->id,
        ]);
    }

    private function sondage(?Organization $org = null): MemberNotification
    {
        // TASK-1931 C3 — le sondage a sa question : l'apercu du Push. Les precedents sont lus :
        // deux sondages non lus de la meme Boucle se regroupent (C3 bis).
        MemberNotification::query()->update(['read_at' => now()]);
        $message = LoopMessage::factory()->create([
            'loop_id' => $this->boucle->id,
            'sender_id' => $this->patrick->id,
            'organization_id' => $this->org->id,
            'type' => 'poll_event',
            'metadata' => ['event' => 'created', 'question' => 'Quel jour ?'],
        ]);

        return MemberNotification::create([
            'organization_id' => ($org ?? $this->org)->id,
            'recipient_id' => $this->destinataire->id,
            'notification_key' => NotificationCatalogue::LOOP_POLL_CREATED,
            'event_id' => (string) $message->id,
            'object_type' => NotificationCatalogue::OBJECT_LOOP,
            'object_id' => $this->boucle->id,
            'actor_id' => $this->patrick->id,
        ]);
    }

    private function modele(string $slug, ?Organization $org = null, string $locale = 'fr'): SystemNotificationTemplate
    {
        return SystemNotificationTemplate::query()
            ->where('slug', $slug)
            ->where('locale', $locale)
            ->where('organization_id', $org?->id)
            ->firstOrFail();
    }

    /** @return array{title: string, body: string} */
    private function texte(MemberNotification $notification): array
    {
        return app(NotificationPushText::class)->pour($notification);
    }

    public function test_la_migration_seme_chaque_modele_en_global_fr_et_en_avec_le_texte_actuel(): void
    {
        $this->assertSame(count(NotificationPushTemplates::slugs()) * 2, SystemNotificationTemplate::query()->whereNull('organization_id')->count());
        $this->assertSame(0, SystemNotificationTemplate::query()->whereNotNull('organization_id')->count(), 'Rien n est seme pour une Organization.');
        $this->assertSame(0, SystemNotificationTemplate::query()->where('enabled', false)->count());

        $sondage = $this->modele('loop.poll.created');
        $this->assertSame(['{{ prenom }} · {{ boucle }}', 'Lance un sondage : {{ apercu }}'], [$sondage->title, $sondage->body]);
        $this->assertSame('A déposé {{ nombre }} fichiers : {{ apercu }}', $this->modele('loop.dossier_file.uploaded')->body);
        $this->assertSame('A déposé un fichier : {{ apercu }}', $this->modele('loop.dossier_file.uploaded.one')->body);
        $this->assertSame('{{ apercu }}', $this->modele('loop.mention.created', null, 'en')->body);

        foreach (SystemNotificationTemplate::all() as $ligne) {
            $this->assertSame([], array_values(array_diff(
                NotificationPushTemplates::variablesDuTexte($ligne->title.' '.$ligne->body),
                NotificationPushTemplates::variablesPermises($ligne->slug),
            )), "{$ligne->slug} [{$ligne->locale}] porte une variable que l envoi ne sait pas remplir.");
        }
    }

    public function test_le_push_part_avec_le_texte_modifie_dans_le_superadmin(): void
    {
        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'Lance un sondage : Quel jour ?'], $this->texte($this->sondage()),
            'Seme a l identique, le modele ne change rien au Push de TASK-1920.');

        $this->modele('loop.poll.created')->update(['title' => '{{ prenom }} demande votre avis', 'body' => 'Dans {{ boucle }}']);

        $this->assertSame(['title' => 'Patrick demande votre avis', 'body' => 'Dans Jardin partagé'], $this->texte($this->sondage()));
    }

    public function test_un_modele_desactive_laisse_la_place_au_texte_du_code(): void
    {
        $this->modele('loop.poll.created')->update(['title' => 'Texte en base', 'enabled' => false]);

        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'Lance un sondage : Quel jour ?'], $this->texte($this->sondage()));
    }

    public function test_le_modele_d_une_organization_l_emporte_sur_le_global_et_seulement_chez_elle(): void
    {
        $autre = Organization::factory()->create(['is_active' => true]);

        SystemNotificationTemplate::create(['organization_id' => $this->org->id, 'locale' => 'fr', 'slug' => 'loop.poll.created', 'title' => '{{ prenom }} sonde la Boucle', 'body' => 'Votez', 'enabled' => true]);
        SystemNotificationTemplate::create(['organization_id' => $autre->id, 'locale' => 'fr', 'slug' => 'loop.poll.created', 'title' => 'Texte de l autre tenant', 'body' => 'Jamais ici', 'enabled' => true]);

        $this->assertSame(['title' => 'Patrick sonde la Boucle', 'body' => 'Votez'], $this->texte($this->sondage()));

        $this->modele('loop.poll.created', $this->org)->update(['enabled' => false]);

        $this->assertSame('Patrick · Jardin partagé', $this->texte($this->sondage())['title'], 'Desactive, il rend la main au Global.');
    }

    public function test_sans_acteur_le_texte_generique_revient_meme_avec_un_modele_en_base(): void
    {
        $notification = $this->sondage();
        $notification->forceFill(['actor_id' => null]);

        $this->assertSame(['title' => __('notifications.push_title.loop_poll_created'), 'body' => 'Jardin partagé'], $this->texte($notification));
    }

    public function test_la_liste_s_ouvre_en_francais_avec_ses_compteurs_et_ses_colonnes(): void
    {
        $nombre = count(NotificationPushTemplates::slugs());

        $reponse = $this->actingAs($this->superAdmin)->get(route('admin.system-notification-templates'))->assertOk();

        $reponse->assertSee('data-system-notification-count-shown="'.$nombre.'"', false)
            ->assertSee('data-system-notification-count-total="'.($nombre * 2).'"', false)
            ->assertSee(e(route('admin.system-notification-templates.edit', $this->modele('conversation.private.received'))), false)
            ->assertSee('Messagerie privée')
            // TASK-1931 C6 (D5) : plus aucun modele n'a son Push ferme (la tache d'article s'est ouverte).
            ->assertDontSee('Push fermé')
            ->assertDontSee('data-template-locale="en"', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates', ['locale' => 'en', 'organization_id' => 'global']))
            ->assertOk()
            ->assertSee('To everyone: ')
            ->assertDontSee('Lance un sondage');
    }

    public function test_la_modification_refuse_une_variable_que_l_envoi_ne_sait_pas_remplir(): void
    {
        $message = $this->modele('conversation.private.received');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.system-notification-templates.update', $message), ['title' => '{{ prenom }} dans {{ boucle }}', 'body' => 'Nouveau message', 'enabled' => '1'])
            ->assertSessionHasErrors('title');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.system-notification-templates.update', $message), ['title' => '{{ prenom }}', 'body' => str_repeat('a', 201), 'enabled' => '1'])
            ->assertSessionHasErrors('body');

        $this->assertSame('{{ prenom }}', $message->fresh()->title, 'Rien n est ecrit quand la validation echoue.');

        $this->actingAs($this->superAdmin)
            ->put(route('admin.system-notification-templates.update', $message), ['title' => '{{ prenom }} vous écrit', 'body' => 'Touchez pour lire.', 'enabled' => '0'])
            ->assertRedirect(route('admin.system-notification-templates.edit', $message))
            ->assertSessionHasNoErrors();

        $this->assertSame(['{{ prenom }} vous écrit', 'Touchez pour lire.', false], [$message->fresh()->title, $message->fresh()->body, $message->fresh()->enabled]);
    }

    public function test_personnaliser_pour_une_organization_cree_une_copie_desactivee_sans_doublon(): void
    {
        $donnees = ['slug' => 'loop.poll.created', 'organization_id' => $this->org->id, 'locale' => 'fr'];

        $this->actingAs($this->superAdmin)->post(route('admin.system-notification-templates.store'), $donnees)->assertRedirect();
        $this->actingAs($this->superAdmin)->post(route('admin.system-notification-templates.store'), $donnees)->assertRedirect();

        $copie = $this->modele('loop.poll.created', $this->org);
        $this->assertFalse($copie->enabled, 'Creee desactivee : on relit avant d activer.');
        $this->assertSame('{{ prenom }} · {{ boucle }}', $copie->title);
        $this->assertSame(1, SystemNotificationTemplate::query()->where('organization_id', $this->org->id)->count());
    }

    public function test_tout_voir_rend_chaque_modele_comme_sur_un_telephone(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates.view-all', ['locale' => 'fr']))
            ->assertOk()
            ->assertSee('data-system-notification-view-all-count="'.count(NotificationPushTemplates::slugs()).'"', false)
            ->assertSee('Patrick · Jardin partagé')
            ->assertSee('A déposé 3 fichiers')
            ->assertSee('Patrick t’invite dans « Jardin partagé »')
            ->assertDontSee('{{ prenom }}', false);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates.view-all', ['locale' => 'en']))
            ->assertOk()
            ->assertSee('Patrick · Shared garden');
    }

    public function test_tout_voir_s_ouvre_en_francais_par_defaut(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates.view-all'))
            ->assertOk()
            ->assertSee('data-locale="fr"', false)
            ->assertSee('Lance un sondage');

        // Meme depuis la liste filtree en anglais, le bouton ouvre le francais.
        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates', ['locale' => 'en']))
            ->assertSee(e(route('admin.system-notification-templates.view-all', ['locale' => 'fr'])), false)
            ->assertDontSee(e(route('admin.system-notification-templates.view-all', ['locale' => 'en'])), false);
    }

    public function test_tout_voir_mene_a_l_outil_de_test_avec_le_texte_pre_rempli(): void
    {
        $lien = route('admin.outils.test-notification', ['title' => 'Patrick · Jardin partagé', 'body' => 'Lance un sondage : '.__('admin.system_notification_example_preview')]);

        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates.view-all', ['locale' => 'fr']))
            ->assertSee('data-system-notification-send-test', false)
            ->assertSee(e($lien), false);

        $recetteur = User::factory()->create(['organization_id' => $this->org->id, 'email' => 'main.member1@bouclepro.test']);

        $page = $this->actingAs($this->superAdmin)->get($lien)->assertOk();

        $page->assertSee('value="Patrick · Jardin partagé"', false)
            ->assertSee('value="Lance un sondage : '.e(__('admin.system_notification_example_preview')).'"', false)
            // Le texte suit le choix du destinataire.
            ->assertSee(e(route('admin.outils.test-notification', ['user' => $recetteur->id, 'q' => '', 'title' => 'Patrick · Jardin partagé', 'body' => 'Lance un sondage'])), false);
    }

    public function test_l_envoi_de_test_transmet_un_chemin_que_le_telephone_resout_sur_son_origine(): void
    {
        config()->set('webpush.enabled', true);
        $recetteur = User::factory()->create(['organization_id' => $this->org->id, 'email' => 'main.member1@bouclepro.test']);
        $appareil = new PushSubscription;
        $appareil->forceFill([
            'user_id' => $recetteur->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/recette-1921',
            'p256dh' => 'p256dh',
            'auth' => 'auth',
            'created_env' => (string) config('app.env'),
            'last_seen_at' => now(),
        ])->save();

        $charge = null;
        $this->mock(NotificationWebPushDeliverer::class, function ($simulacre) use (&$charge): void {
            $simulacre->shouldReceive('envoyerUnTest')->once()->andReturnUsing(function ($appareils, array $donnees) use (&$charge): array {
                $charge = $donnees;

                return ['ok' => 1, 'revoque' => 0, 'echec' => 0, 'motifs' => [], 'http' => []];
            });
        });

        $this->actingAs($this->superAdmin)
            ->post(route('admin.outils.test-notification.send'), [
                'user' => $recetteur->id,
                'subscription' => $appareil->id,
                'title' => 'Patrick · Jardin partagé',
                'body' => 'Lance un sondage',
            ])
            ->assertRedirect();

        $this->assertSame('/notifications', $charge['url'] ?? null, 'Une adresse absolue serait refusee par un appareil abonne via un tunnel.');
        $this->assertSame('Patrick · Jardin partagé', $charge['title']);
    }

    public function test_la_liste_des_comptes_reels_admis_au_test_se_regle_par_variable_d_environnement(): void
    {
        // La cle doit etre DECLAREE et lire la variable : sans elle, la liste
        // restait vide quoi qu'on pose sur Laravel Cloud.
        $this->assertSame('', (require config_path('webpush.php'))['test_recipients']);

        putenv('WEB_PUSH_TEST_RECIPIENTS=Cyril.Reel@Exemple.com, autre@exemple.org');

        try {
            $lu = (require config_path('webpush.php'))['test_recipients'];
        } finally {
            putenv('WEB_PUSH_TEST_RECIPIENTS');
        }

        $this->assertSame('Cyril.Reel@Exemple.com, autre@exemple.org', $lu);

        // Lue par la politique : l'adresse listee est admise, casse ignoree ;
        // un autre compte reel reste refuse.
        config()->set('webpush.test_recipients', $lu);
        $liste = User::factory()->create(['organization_id' => $this->org->id, 'email' => 'cyril.reel@exemple.com']);
        $autre = User::factory()->create(['organization_id' => $this->org->id, 'email' => 'quelqu.un@exemple.com']);
        $politique = app(PushTestPolicy::class);

        $this->assertTrue($politique->destinataireEstAdmis($liste));
        $this->assertFalse($politique->destinataireEstAdmis($autre));
        $this->assertTrue($politique->destinatairesAdmis()->whereKey($liste->id)->exists());
    }

    public function test_le_formulaire_affiche_les_variables_possibles_et_l_apercu(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates.edit', $this->modele('loop.dossier_file.uploaded')))
            ->assertOk()
            ->assertSee('data-system-notification-variable="nombre"', false)
            ->assertSee('data-apercu-titre', false)
            ->assertSee('data-system-notification-customize', false);
    }

    public function test_seul_le_superadmin_voit_et_modifie_les_modeles(): void
    {
        $modele = $this->modele('loop.poll.created');

        $this->actingAs($this->patrick)->get(route('admin.system-notification-templates'))->assertForbidden();
        $this->actingAs($this->patrick)->get(route('admin.system-notification-templates.view-all'))->assertForbidden();
        $this->actingAs($this->patrick)
            ->put(route('admin.system-notification-templates.update', $modele), ['title' => 'Pirate', 'body' => 'Pirate', 'enabled' => '1'])
            ->assertForbidden();

        $this->assertSame('{{ prenom }} · {{ boucle }}', $modele->fresh()->title);
    }

    public function test_le_rail_porte_l_entree_dans_la_section_notifications(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.system-notification-templates'))
            ->assertSee(e(route('admin.system-notification-templates')), false)
            ->assertSee('Template notification système');
    }
}
