<?php

namespace Tests\Feature;

use App\Livewire\ViewFeedPost;
use App\Models\FeedPost;
use App\Models\FeedPostComment;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Services\Comments\CommentMentionMailer;
use App\Services\Feed\FeedCommentMailer;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationTargetResolver;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 G (demande Cyril, 09/12) — les commentaires du Flux reçoivent
 * l'éditeur TipTap et les mentions des articles et de l'entraide : même
 * plafond (10), même dédoublonnage, notification App + email avec un lien
 * direct vers le commentaire.
 */
class TASK1942FeedCommentMentionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $alain;

    private User $sylvie;

    private FeedPost $annonce;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = $this->membre('Patrick', 'Auteur');
        $this->alain = $this->membre('Alain', 'Commente');
        $this->sylvie = $this->membre('Sylvie', 'Mentionnee');

        $this->annonce = FeedPost::create([
            'organization_id' => $this->org->id,
            'user_id' => $this->auteur->id,
            'type' => FeedPost::TYPE_ANNOUNCEMENT,
            'title' => 'Atelier de décembre',
            'content' => '<p>Venez nombreux.</p>',
            'status' => FeedPost::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    private function membre(string $prenom, string $nom): User
    {
        return User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom]);
    }

    private function commenter(User $qui, string $texte)
    {
        return Livewire::actingAs($qui)
            ->test(ViewFeedPost::class, ['feedPost' => $this->annonce])
            ->set('commentForms.'.$this->annonce->id, $texte)
            ->call('addComment', $this->annonce->id);
    }

    /** @return list<string> */
    private function recu(User $qui): array
    {
        return MemberNotification::query()->where('recipient_id', $qui->id)->pluck('notification_key')->sort()->values()->all();
    }

    public function test_la_personne_mentionnee_est_prevenue_et_l_auteur_garde_a_commente(): void
    {
        $this->commenter($this->alain, 'Bonne idée, **@Sylvie Mentionnee** et @Sylvie Mentionnee, tu viens ?')->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::FEED_COMMENT_MENTION_CREATED], $this->recu($this->sylvie), 'une seule notification, même nommée deux fois');
        $this->assertSame([NotificationCatalogue::FEED_POST_COMMENT_CREATED], $this->recu($this->auteur));
        $this->assertSame([], $this->recu($this->alain));
    }

    public function test_l_auteur_de_l_item_n_est_pas_mentionnable(): void
    {
        $this->commenter($this->alain, 'Merci @Patrick Auteur')->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::FEED_POST_COMMENT_CREATED], $this->recu($this->auteur));
    }

    public function test_au_dela_de_dix_mentions_le_commentaire_est_refuse(): void
    {
        $noms = [];
        for ($i = 1; $i <= 11; $i++) {
            $noms[] = '@'.$this->membre('Membre'.chr(64 + $i), 'Numero')->publicDisplayName();
        }

        $this->commenter($this->alain, implode(' ', $noms))->assertHasErrors('commentForms.'.$this->annonce->id);

        $this->assertSame(0, FeedPostComment::count());
        $this->assertSame(0, MemberNotification::count());
    }

    public function test_le_lien_et_l_email_menent_au_commentaire_dans_le_flux(): void
    {
        $this->commenter($this->alain, 'Pour **@Sylvie Mentionnee** : à lire.')->assertHasNoErrors();
        $commentaire = FeedPostComment::query()->sole();
        $notification = MemberNotification::query()->where('recipient_id', $this->sylvie->id)->sole();

        $lien = app(NotificationTargetResolver::class)->resolve($notification);
        $this->assertStringEndsWith('#commentaire-'.$commentaire->id, (string) $lien);

        $email = app(CommentMentionMailer::class)->compose($commentaire, $this->sylvie, $this->alain, 'https://exemple.test/flux#c', 'fr');
        $this->assertStringContainsString('la publication du Flux', $email['body']);
        $this->assertStringContainsString('Atelier de décembre', $email['body']);
        $this->assertStringContainsString('Pour @Sylvie Mentionnee : à lire.', html_entity_decode($email['body']));
        $this->assertStringNotContainsString('**', $email['body']);
        $this->assertStringContainsString('https://exemple.test/flux#c', $email['body']);

        $journal = app(CommentMentionMailer::class)->compose($commentaire, $this->sylvie, $this->alain, '[url]', 'fr', pourJournal: true);
        $this->assertStringNotContainsString('à lire', $journal['body']);
    }

    public function test_l_email_a_commente_donne_un_extrait_en_texte(): void
    {
        $this->commenter($this->alain, 'Un **avis** important')->assertHasNoErrors();

        $email = app(FeedCommentMailer::class)->compose(FeedPostComment::query()->sole(), $this->auteur, $this->alain, 'https://exemple.test/x', 'fr');

        $this->assertStringContainsString('Un avis important', $email['body']);
        $this->assertStringNotContainsString('**', $email['body']);
    }

    public function test_la_carte_porte_l_editeur_differe_les_mentions_et_l_ancre(): void
    {
        $this->commenter($this->alain, 'Un **avis**')->assertHasNoErrors();
        $commentaire = FeedPostComment::query()->sole();

        Livewire::actingAs($this->sylvie)
            ->test(ViewFeedPost::class, ['feedPost' => $this->annonce])
            ->assertSeeHtml('name="feed-comment-'.$this->annonce->id.'"')
            ->assertSeeHtml('data-tiptap-differe')
            ->assertSeeHtml('data-mentions-selecteur="mentions-feed-comment-'.$this->annonce->id.'"')
            ->assertSeeHtml('id="commentaire-'.$commentaire->id.'"')
            ->assertSeeHtml('<strong>avis</strong>');
    }
}
