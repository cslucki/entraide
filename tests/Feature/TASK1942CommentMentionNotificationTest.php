<?php

namespace Tests\Feature;

use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\MemberNotification;
use App\Models\MemberNotificationPreference;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Comments\CommentMentionMailer;
use App\Support\Comments\CommentMentionNotifier;
use App\Support\Notifications\NotificationCatalogue;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * TASK-1942 C2 — « Tu as été mentionné dans un commentaire » : deux clés
 * (article, entraide), in-app NON désactivable, email désactivable, un gabarit
 * global, jamais deux fois la même personne pour le même commentaire.
 */
class TASK1942CommentMentionNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $alice;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Paul', 'name' => 'Martin']);
        $this->alice = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice', 'name' => 'Durand']);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open', 'title' => 'Trouver une alternance',
        ]);
    }

    private function commentaireEntraide(string $texte): EntraideComment
    {
        return EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->auteur->id, 'content' => $texte, 'is_approved' => true,
        ]);
    }

    private function commentaireBlog(string $texte): BlogComment
    {
        $article = BlogPost::create([
            'user_id' => $this->auteur->id, 'organization_id' => $this->org->id, 'title' => 'Pratiques commerciales',
            'slug' => 'pratiques-'.Str::random(6), 'content' => 'Contenu.', 'status' => 'published', 'published_at' => now()->subDay(),
        ]);

        return BlogComment::create([
            'blog_post_id' => $article->id, 'user_id' => $this->auteur->id, 'organization_id' => $this->org->id,
            'content' => $texte, 'is_approved' => true,
        ]);
    }

    /** @return list<string> */
    private function canaux(MemberNotification $notification): array
    {
        return DB::table('member_notification_deliveries')->where('notification_id', $notification->id)->pluck('channel')->sort()->values()->all();
    }

    public function test_l_in_app_n_est_pas_desactivable_et_l_email_l_est(): void
    {
        foreach ([NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED, NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED] as $cle) {
            $this->assertFalse(NotificationCatalogue::channelIsConfigurable($cle, NotificationCatalogue::CHANNEL_IN_APP), $cle);
            $this->assertTrue(NotificationCatalogue::channelIsConfigurable($cle, NotificationCatalogue::CHANNEL_EMAIL), $cle);
        }

        $this->expectException(InvalidArgumentException::class);
        $p = new MemberNotificationPreference([
            'notification_key' => NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED,
            'channel' => NotificationCatalogue::CHANNEL_IN_APP,
            'enabled' => false,
        ]);
        $p->user_id = (string) $this->alice->id;
        $p->save();
    }

    public function test_une_mention_previent_la_personne_une_seule_fois_sur_trois_canaux(): void
    {
        $commentaire = $this->commentaireEntraide('Merci @Alice Durand');
        $notifier = app(CommentMentionNotifier::class);

        $notifier->notifier($commentaire, [(string) $this->alice->id], $this->auteur);
        $notifier->notifier($commentaire, [(string) $this->alice->id], $this->auteur);

        $notifications = MemberNotification::query()->where('recipient_id', $this->alice->id)->get();
        $this->assertCount(1, $notifications, 'un rejeu (ou une modification) ne prévient pas deux fois');
        $this->assertSame(NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED, $notifications[0]->notification_key);
        $this->assertSame((string) $this->auteur->id, (string) $notifications[0]->actor_id);
        $this->assertSame([NotificationCatalogue::CHANNEL_EMAIL, NotificationCatalogue::CHANNEL_WEB_PUSH], $this->canaux($notifications[0]));
    }

    public function test_email_coupe_il_reste_la_notification_app(): void
    {
        $p = new MemberNotificationPreference([
            'notification_key' => NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED,
            'channel' => NotificationCatalogue::CHANNEL_EMAIL,
            'enabled' => false,
        ]);
        $p->user_id = (string) $this->alice->id;
        $p->save();

        app(CommentMentionNotifier::class)->notifier($this->commentaireBlog('Merci @Alice Durand'), [(string) $this->alice->id], $this->auteur);

        $notification = MemberNotification::query()->where('recipient_id', $this->alice->id)->sole();
        $this->assertSame(NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED, $notification->notification_key);
        $this->assertNotContains(NotificationCatalogue::CHANNEL_EMAIL, $this->canaux($notification));
    }

    public function test_ni_l_auteur_ni_une_autre_organization_ne_sont_prevenus(): void
    {
        $ailleurs = User::factory()->complete()->create(['organization_id' => Organization::factory()->create()->id]);

        app(CommentMentionNotifier::class)->notifier($this->commentaireEntraide('@x'), [(string) $this->auteur->id, (string) $ailleurs->id], $this->auteur);

        $this->assertSame(0, MemberNotification::query()->count());
    }

    public function test_le_courriel_porte_le_titre_l_extrait_et_le_lien_et_le_journal_est_expurge(): void
    {
        $mailer = app(CommentMentionMailer::class);

        $entraide = $mailer->compose($this->commentaireEntraide('Bonjour **@Alice Durand**, une piste ?'), $this->alice, $this->auteur, 'https://exemple.test/c', 'fr');
        $this->assertNull($entraide['fallback_reason'], 'le gabarit global répond, pas le repli');
        $this->assertSame($this->auteur->publicShortName().' t’a mentionné dans un commentaire', $entraide['subject']);
        $this->assertStringContainsString('la demande d’aide', $entraide['body']);
        $this->assertStringContainsString('Trouver une alternance', $entraide['body']);
        $this->assertStringContainsString('une piste ?', $entraide['body']);
        $this->assertStringContainsString('https://exemple.test/c', $entraide['body']);

        $blog = $mailer->compose($this->commentaireBlog('Vu, @Alice Durand'), $this->alice, $this->auteur, 'https://exemple.test/b', 'en');
        $this->assertSame($this->auteur->publicShortName().' mentioned you in a comment', $blog['subject']);
        $this->assertStringContainsString('the article', $blog['body']);
        $this->assertStringContainsString('Pratiques commerciales', $blog['body']);

        $journal = $mailer->compose($this->commentaireEntraide('Secret @Alice Durand'), $this->alice, $this->auteur, '[url]', 'fr', pourJournal: true);
        $this->assertStringContainsString(CommentMentionMailer::EXTRAIT_EXPURGE, $journal['body']);
        $this->assertStringNotContainsString('Secret', $journal['body']);
    }
}
