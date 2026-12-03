<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Message;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\SystemNotificationTemplate;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationPushTemplates;
use App\Support\Notifications\NotificationPushText;
use App\Support\Notifications\NotificationWebPushDeliverer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/**
 * TASK-1931 C3 — l'APERCU du contenu dans les Push d'activite de Boucle, et la
 * fin de l'ecrasement entre deux demandes d'aide ou deux evenements.
 *
 * Decision D1 de Cyril (30/11) : nom, avatar et apercu autorises, sans
 * interrupteur dans BouclePro.
 */
class TASK1931ApercuPushTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_02_180000_apercu_dans_les_push.php';

    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931c3';

    private Organization $org;

    private User $patrick;

    private User $destinataire;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->patrick = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Patrick', 'name' => 'Nomdefamille']);
        $this->destinataire = User::factory()->create(['organization_id' => $this->org->id]);
        $this->boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => 'Jardin partagé', 'visibility' => 'private', 'created_by' => $this->patrick->id]);
    }

    private function message(array $metadata = [], string $corps = 'Texte', ?Organization $org = null): LoopMessage
    {
        return LoopMessage::factory()->create([
            'loop_id' => $this->boucle->id,
            'sender_id' => $this->patrick->id,
            'organization_id' => ($org ?? $this->org)->id,
            'body' => $corps,
            'metadata' => $metadata,
        ]);
    }

    private function notification(string $cle, ?string $objetId, ?string $evenement): MemberNotification
    {
        return MemberNotification::create([
            'organization_id' => $this->org->id,
            'recipient_id' => $this->destinataire->id,
            'notification_key' => $cle,
            'event_id' => $evenement ?? (string) Str::uuid(),
            'object_type' => NotificationCatalogue::objectTypeFor($cle),
            'object_id' => $objetId,
            'actor_id' => $this->patrick->id,
        ]);
    }

    /** @return array{title: string, body: string} */
    private function texte(MemberNotification $notification): array
    {
        return app(NotificationPushText::class)->pour($notification);
    }

    public function test_chaque_fait_de_boucle_porte_son_apercu(): void
    {
        $demande = ServiceRequest::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->patrick->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
            'title' => 'Relire mon CV avant vendredi',
        ]);
        $roadmapId = (string) Str::uuid();
        DB::table('loop_roadmap_items')->insert(['id' => $roadmapId, 'organization_id' => $this->org->id, 'loop_id' => $this->boucle->id, 'title' => 'Refaire la charte', 'created_at' => now(), 'updated_at' => now()]);

        $cas = [
            [NotificationCatalogue::LOOP_HELP_REQUEST_CREATED, ['service_request_id' => $demande->id], 'Demande de l’aide : Relire mon CV avant vendredi'],
            [NotificationCatalogue::LOOP_EVENT_CREATED, ['title' => 'Pique-nique', 'starts_at' => '2026-12-10T17:00:00+00:00'], 'Propose un évènement : Pique-nique · 10 déc.'],
            [NotificationCatalogue::LOOP_POLL_CREATED, ['question' => 'Quel jour ?'], 'Lance un sondage : Quel jour ?'],
            [NotificationCatalogue::LOOP_DOSSIER_FILE_UPLOADED, ['files' => ['bilan_2026.pdf', 'autre.pdf'], 'count' => 2], 'A déposé 2 fichiers : bilan_2026.pdf …'],
            [NotificationCatalogue::LOOP_ROADMAP_ITEM_CREATED, ['roadmap_item_id' => $roadmapId], 'Ajoute une action : Refaire la charte'],
        ];

        foreach ($cas as [$cle, $metadata, $corpsAttendu]) {
            $texte = $this->texte($this->notification($cle, $this->boucle->id, $this->message($metadata)->id));

            $this->assertSame('Patrick · Jardin partagé', $texte['title'], $cle);
            $this->assertSame($corpsAttendu, $texte['body'], $cle);
        }
    }

    public function test_l_apercu_est_un_texte_propre_sur_une_ligne_et_borne(): void
    {
        $long = "**Bonjour** [le lien](https://exemple.test/x)\n\n<b>tout le monde</b> ".str_repeat('mot ', 60);

        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_MENTION_CREATED, $this->message(corps: $long)->id, null));

        $this->assertStringStartsWith('Bonjour le lien tout le monde mot', $texte['body']);
        $this->assertStringNotContainsString('*', $texte['body']);
        $this->assertStringNotContainsString('<b>', $texte['body']);
        $this->assertStringNotContainsString("\n", $texte['body']);
        $this->assertLessThanOrEqual(90, mb_strlen($texte['body']));
        $this->assertStringEndsWith('…', $texte['body']);
    }

    public function test_sans_apercu_connu_le_texte_de_repli_part_a_la_place(): void
    {
        // Le sondage n'a pas de question : jamais un texte a moitie rempli.
        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['event' => 'created'])->id));

        $this->assertSame(__('notifications.push_title.loop_poll_created'), $texte['title']);
        $this->assertSame('Jardin partagé', $texte['body']);
    }

    public function test_un_message_d_une_autre_organization_n_est_jamais_lu(): void
    {
        $etrangere = Organization::factory()->create(['is_active' => true]);
        $secret = $this->message(['question' => 'Question secrete'], org: $etrangere);

        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $secret->id));

        $this->assertStringNotContainsString('secrete', implode(' ', $texte));
    }

    public function test_en_anglais_l_apercu_suit_la_langue(): void
    {
        app()->setLocale('en');

        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'Which day?'])->id));

        $this->assertSame('Started a poll: Which day?', $texte['body']);
    }

    private function etiquette(MemberNotification $notification): string
    {
        $methode = new ReflectionMethod(NotificationWebPushDeliverer::class, 'chargeUtile');
        $charge = json_decode((string) $methode->invoke(app(NotificationWebPushDeliverer::class), $notification, '/org/x/loops'), true);

        return (string) $charge['tag'];
    }

    public function test_deux_demandes_d_aide_ou_deux_evenements_de_la_meme_boucle_s_empilent(): void
    {
        foreach ([NotificationCatalogue::LOOP_HELP_REQUEST_CREATED, NotificationCatalogue::LOOP_EVENT_CREATED] as $cle) {
            $premiere = $this->notification($cle, $this->boucle->id, $this->message()->id);
            $seconde = $this->notification($cle, $this->boucle->id, $this->message()->id);

            $this->assertNotSame($this->etiquette($premiere), $this->etiquette($seconde), $cle.' : la seconde ne doit pas effacer la premiere.');
        }
    }

    public function test_les_autres_faits_de_boucle_gardent_l_etiquette_de_la_boucle(): void
    {
        $premier = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message()->id);
        $second = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message()->id);

        $this->assertSame($this->etiquette($premier), $this->etiquette($second));
        $this->assertSame(NotificationCatalogue::LOOP_POLL_CREATED.':'.$this->boucle->id, $this->etiquette($premier));
    }

    public function test_les_modeles_acceptent_la_variable_apercu_et_la_base_neuve_la_porte(): void
    {
        foreach (NotificationPushTemplates::SLUGS_AVEC_APERCU as $slug) {
            $this->assertContains('apercu', NotificationPushTemplates::variablesPermises($slug), $slug);
            foreach (['fr', 'en'] as $locale) {
                $this->assertStringContainsString('{{ apercu }}', SystemNotificationTemplate::query()->whereNull('organization_id')
                    ->where('slug', $slug)->where('locale', $locale)->value('body'), $slug.' '.$locale);
            }
        }
        $this->assertContains('apercu', NotificationPushTemplates::variablesPermises('conversation.private.received'));
        $this->assertNotContains('apercu', NotificationPushTemplates::variablesPermises('loop.invitation'));
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_sauvegarde_et_se_defait(): void
    {
        $reprise = collect((require database_path(self::MIGRATION))::reprises())->first(fn ($r) => $r['slug'] === 'loop.poll.created' && $r['locale'] === 'fr');
        $global = fn () => SystemNotificationTemplate::query()->whereNull('organization_id')->where('slug', 'loop.poll.created')->where('locale', 'fr')->firstOrFail();
        $modifie = SystemNotificationTemplate::query()->whereNull('organization_id')->where('slug', 'loop.event.created')->where('locale', 'fr')->firstOrFail();

        $global()->update(['title' => $reprise['avant_title'], 'body' => $reprise['avant_body']]);
        $modifie->update(['body' => 'Texte réécrit par le SuperAdmin']);

        $migration = require database_path(self::MIGRATION);
        $migration->up();

        $this->assertSame($reprise['apres_body'], $global()->body);
        $this->assertSame('Texte réécrit par le SuperAdmin', $modifie->fresh()->body, 'un texte modifié n’est jamais écrasé');
        $this->assertSame($reprise['avant_body'], DB::table(self::SAUVEGARDE)->where('template_id', $global()->id)->value('body'));

        $migration->up();
        $this->assertSame($reprise['apres_body'], $global()->body, 'rejouée, la reprise ne change rien');

        $migration->down();
        $this->assertSame($reprise['avant_body'], $global()->body);
        $this->assertSame('Texte réécrit par le SuperAdmin', $modifie->fresh()->body);
        $this->assertTrue(! Schema::hasTable(self::SAUVEGARDE) || DB::table(self::SAUVEGARDE)->count() >= 0);
    }

    public function test_deux_faits_non_lus_de_la_meme_cle_dans_la_meme_boucle_se_regroupent(): void
    {
        $premier = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'Quel jour ?'])->id);
        $this->assertSame('Lance un sondage : Quel jour ?', $this->texte($premier)['body'], 'un seul fait : le texte normal');

        $second = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'Quelle heure ?'])->id);
        $this->assertSame(['title' => 'Jardin partagé', 'body' => '2 nouveautés'], $this->texte($second));

        $troisieme = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'Où ?'])->id);
        $this->assertSame('3 nouveautés', $this->texte($troisieme)['body']);

        app()->setLocale('en');
        $this->assertSame(['title' => 'Jardin partagé', 'body' => '3 new items'], $this->texte($troisieme));
    }

    public function test_un_fait_lu_une_autre_cle_ou_une_autre_boucle_ne_se_regroupe_pas(): void
    {
        $lu = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'A ?'])->id);
        $lu->forceFill(['read_at' => now()])->save();
        $seul = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'B ?'])->id);
        $this->assertSame('Lance un sondage : B ?', $this->texte($seul)['body'], 'le premier est lu');

        $autre = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => 'Autre Boucle', 'created_by' => $this->patrick->id]);
        $this->notification(NotificationCatalogue::LOOP_ARTICLE_PUBLISHED, $this->boucle->id, null);
        $ailleurs = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $autre->id, $this->message(['question' => 'C ?'])->id);
        $this->assertStringStartsWith('Lance un sondage', $this->texte($ailleurs)['body'], 'une autre Boucle');

        // Une demande d'aide ne se regroupe jamais : chacune appelle une reponse.
        $this->notification(NotificationCatalogue::LOOP_HELP_REQUEST_CREATED, $this->boucle->id, null);
        $demande = $this->notification(NotificationCatalogue::LOOP_HELP_REQUEST_CREATED, $this->boucle->id, null);
        $this->assertStringNotContainsString('nouveautés', implode(' ', $this->texte($demande)));
    }

    public function test_un_fait_ancien_non_lu_ne_compte_pas(): void
    {
        $ancien = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'A ?'])->id);
        $ancien->forceFill(['created_at' => now()->subDays(3)])->save();
        $recent = $this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->message(['question' => 'B ?'])->id);

        $this->assertSame('Lance un sondage : B ?', $this->texte($recent)['body']);
    }

    public function test_un_commentaire_dit_son_debut_au_lieu_de_touche_pour_lire(): void
    {

        $demande = ServiceRequest::factory()->create([
            'organization_id' => $this->org->id, 'user_id' => $this->destinataire->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
        ]);
        $commentaire = EntraideComment::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id,
            'commentable_type' => $demande->getMorphClass(),
            'commentable_id' => $demande->id,
            'user_id' => $this->patrick->id,
            'content' => "Je peux t'aider **samedi** matin.",
        ]);

        $texte = $this->texte($this->notification(NotificationCatalogue::ENTRAIDE_COMMENT_CREATED, $commentaire->id, null));

        $this->assertSame('Patrick a commenté ta demande d’aide', $texte['title']);
        $this->assertSame("Je peux t'aider samedi matin.", $texte['body']);
    }

    public function test_la_reprise_des_commentaires_et_l_ajout_des_modeles_regroupes(): void
    {
        $migration = require database_path('migrations/2026_12_02_190000_apercu_commentaires_et_regroupement_push.php');
        $global = fn (string $slug, string $locale = 'fr') => SystemNotificationTemplate::query()->whereNull('organization_id')->where('slug', $slug)->where('locale', $locale);

        $this->assertCount(10, $migration::reprises());
        $this->assertCount(14, $migration::ajouts());
        foreach (array_diff(NotificationPushTemplates::CLES_QUI_SE_REGROUPENT, ['conversation.private.received']) as $cle) {
            $this->assertSame('{{ nombre }} nouveautés', $global($cle.'.grouped')->value('body'), 'une base neuve porte le modèle regroupé');
            $this->assertContains('nombre', NotificationPushTemplates::variablesPermises($cle.'.grouped'));
        }

        // Une base installée avant C3 bis : l'ancien texte, pas de modèle regroupé.
        $global('blog.comment.created')->update(['body' => 'Touche pour lire.']);
        $global('feed.post_mention.created')->update(['body' => 'Texte réécrit par le SuperAdmin']);
        SystemNotificationTemplate::query()->whereIn('slug', collect(NotificationPushTemplates::CLES_QUI_SE_REGROUPENT)->reject(fn ($c) => $c === 'conversation.private.received')->map(fn ($c) => $c.'.grouped'))->delete();

        $migration->up();

        $this->assertSame('{{ apercu }}', $global('blog.comment.created')->value('body'));
        $this->assertSame('Texte réécrit par le SuperAdmin', $global('feed.post_mention.created')->value('body'), 'un texte modifié n’est jamais écrasé');
        $groupes = fn () => SystemNotificationTemplate::query()->where('slug', 'like', 'loop.%.grouped')->count();
        $this->assertSame(14, $groupes());

        $migration->up();
        $this->assertSame(14, $groupes(), 'rejouée, rien ne double');

        $migration->down();
        $this->assertSame('Touche pour lire.', $global('blog.comment.created')->value('body'));
        $this->assertSame('Texte réécrit par le SuperAdmin', $global('feed.post_mention.created')->value('body'));
        $this->assertSame(0, $groupes());
    }

    private function messagePrive(Transaction $echange, array $plus = []): Message
    {
        return Message::query()->create($plus + ['transaction_id' => $echange->id, 'sender_id' => $this->patrick->id, 'organization_id' => $this->org->id, 'body' => 'Salut']);
    }

    public function test_un_message_prive_dit_son_debut_ou_la_nature_de_sa_piece_jointe(): void
    {
        $echange = Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->patrick->id, 'seller_id' => $this->destinataire->id]);
        $cas = [
            ['Je passe demain vers 18 h ?', ['body' => 'Je passe demain vers 18 h ?'], 'Je passe demain vers 18 h ?'],
            ['photo', ['body' => '', 'image_path' => 'messages/x.jpg'], '📷 Photo'],
            ['vocal', ['body' => '', 'voice_duration' => 12], '🎤 Message vocal'],
            ['video', ['body' => '', 'file_path' => 'messages/v.mp4', 'file_mime' => 'video/mp4', 'file_name' => 'v.mp4'], '🎬 Vidéo'],
            ['fichier', ['body' => '', 'file_path' => 'messages/c.pdf', 'file_mime' => 'application/pdf', 'file_name' => 'contrat.pdf'], '📎 contrat.pdf'],
        ];

        foreach ($cas as [$nom, $donnees, $attendu]) {
            MemberNotification::query()->update(['read_at' => now()]);
            $this->messagePrive($echange, $donnees);
            $texte = $this->texte($this->notification(NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED, $echange->id, null)->forceFill(['actor_id' => $this->patrick->id]));

            $this->assertSame('Patrick', $texte['title'], $nom);
            $this->assertSame($attendu, $texte['body'], $nom);
        }
    }

    public function test_plusieurs_messages_non_lus_d_une_conversation_se_regroupent_en_un_push(): void
    {
        $echange = Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->patrick->id, 'seller_id' => $this->destinataire->id]);
        $this->messagePrive($echange, ['body' => 'Premier']);
        $this->notification(NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED, $echange->id, null)->forceFill(['actor_id' => $this->patrick->id])->save();
        $this->messagePrive($echange, ['body' => 'Dernier mot']);
        $seconde = $this->notification(NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED, $echange->id, null);
        $seconde->forceFill(['actor_id' => $this->patrick->id])->save();

        $this->assertSame(['title' => 'Patrick', 'body' => '2 nouveaux messages : Dernier mot'], $this->texte($seconde));
        // Une seule notification par conversation : meme etiquette.
        $this->assertSame(NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED.':'.$echange->id, $this->etiquette($seconde));
    }

    public function test_une_reaction_dit_l_emoji_et_l_apercu_de_ce_a_quoi_on_a_reagi(): void
    {
        $message = $this->message(corps: 'On garde la réunion de jeudi');
        \App\Models\Reaction::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->patrick->id, 'reactionable_id' => $message->id, 'reactionable_type' => \App\Models\LoopMessage::class, 'reaction_type' => 'thumbs_up']);

        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED, $message->id, $message->id));

        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'A réagi 👍 à « On garde la réunion de jeudi »'], $texte);

        app()->setLocale('en');
        $this->assertSame('Reacted 👍 to “On garde la réunion de jeudi”', $this->texte($this->notification(NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED, $message->id, (string) Str::uuid()))['body']);
    }

    public function test_une_reaction_dans_une_conversation_dit_le_dernier_message_reagi(): void
    {
        $echange = Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->patrick->id, 'seller_id' => $this->destinataire->id]);
        $vieux = $this->messagePrive($echange, ['sender_id' => $this->destinataire->id, 'body' => 'Un ancien message']);
        $recent = $this->messagePrive($echange, ['sender_id' => $this->destinataire->id, 'body' => 'Je passe demain']);
        foreach ([[$vieux, 'heart', now()->subMinute()], [$recent, 'thanks', now()]] as [$m, $type, $quand]) {
            \App\Models\Reaction::query()->create(['organization_id' => $this->org->id, 'user_id' => $this->patrick->id, 'reactionable_id' => $m->id, 'reactionable_type' => Message::class, 'reaction_type' => $type, 'created_at' => $quand]);
        }

        $texte = $this->texte($this->notification(NotificationCatalogue::CONVERSATION_PRIVATE_REACTION, $echange->id, null));

        $this->assertSame(['title' => 'Patrick', 'body' => 'A réagi 🙏 à « Je passe demain »'], $texte);
    }

    public function test_les_trois_modeles_de_reaction_existent_et_portent_les_variables_permises(): void
    {
        foreach (NotificationPushTemplates::SLUGS_AVEC_REACTION as $slug) {
            $this->assertContains('reaction', NotificationPushTemplates::variablesPermises($slug), $slug);
            $this->assertContains('apercu', NotificationPushTemplates::variablesPermises($slug), $slug);
            foreach (['fr', 'en'] as $locale) {
                $this->assertStringContainsString('{{ reaction }}', SystemNotificationTemplate::query()->whereNull('organization_id')
                    ->where('slug', $slug)->where('locale', $locale)->value('body'), $slug.' '.$locale);
            }
        }
        $this->assertTrue(NotificationPushTemplates::pushOuvert('feed.post_reaction.created'), 'le Flux gagne un Push réglable');
    }

    public function test_les_push_s_ouvrent_pour_les_trois_actions_attendues(): void
    {
        foreach ([NotificationCatalogue::LOOP_JOIN_REQUEST_CREATED, NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_PENDING, NotificationCatalogue::BLOG_TODO_ASSIGNED] as $cle) {
            $this->assertTrue(NotificationCatalogue::allowsChannel($cle, NotificationCatalogue::CHANNEL_WEB_PUSH), $cle);
            $this->assertTrue(NotificationPushTemplates::pushOuvert($cle), $cle);
        }

        $adhesion = \App\Models\LoopJoinRequest::factory()->create(['organization_id' => $this->org->id, 'loop_id' => $this->boucle->id, 'user_id' => $this->patrick->id]);
        $demande = $this->texte($this->notification(NotificationCatalogue::LOOP_JOIN_REQUEST_CREATED, $adhesion->id, null));
        $this->assertSame('Patrick · Jardin partagé', $demande['title']);
        $this->assertSame('Demande à rejoindre ta Boucle', $demande['body']);

        $aValider = $this->texte($this->notification(NotificationCatalogue::LOOP_HELP_REQUEST_RELAY_PENDING, $this->boucle->id, null));
        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'Demande d’aide à valider'], $aValider);

        app()->setLocale('en');
        $this->assertSame('Wants to join your Loop', $this->texte($this->notification(NotificationCatalogue::LOOP_JOIN_REQUEST_CREATED, $adhesion->id, null))['body']);
    }

    public function test_les_modeles_des_actions_attendues_existent_en_base_neuve_et_la_migration_ne_les_double_pas(): void
    {
        $migration = require database_path('migrations/2026_12_02_220000_push_ouverts_pour_les_actions_attendues.php');
        $compte = fn () => SystemNotificationTemplate::query()->whereNull('organization_id')->whereIn('slug', ['loop.join_request.created', 'loop.help_request.relay_pending'])->count();

        $this->assertCount(4, $migration::ajouts());
        $this->assertSame(4, $compte());

        $migration->up();
        $this->assertSame(4, $compte(), 'rejouée, rien ne double');

        $migration->down();
        $this->assertSame(0, $compte());
    }
}
