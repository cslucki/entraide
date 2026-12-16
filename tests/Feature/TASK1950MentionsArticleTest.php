<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Loop;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Services\Blog\BlogPostMentionMailer;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationTargetResolver;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * TASK-1950 correctif 10 — mentionner des membres dans le texte d'un article :
 * notification in-app + email `blog_post_mention_created` (FR/EN, administrable),
 * à la publication, une fois par personne, puis seulement aux personnes
 * nouvellement mentionnées ; 10 au plus.
 */
class TASK1950MentionsArticleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $gaia;

    private User $paolo;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->org = Organization::factory()->create(['slug' => 'org-1950c10', 'is_active' => true, 'locale' => 'fr']);
        $this->auteur = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice', 'name' => 'Martin', 'email_verified_at' => now()]);
        $this->gaia = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Gaia', 'name' => 'Rossi', 'email_verified_at' => now()]);
        $this->paolo = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Paolo', 'name' => 'Conte', 'email_verified_at' => now()]);

        app()->instance('current_organization', $this->org);
    }

    private function article(string $contenu, string $statut = 'published'): BlogPost
    {
        $this->actingAs($this->auteur);

        return BlogPost::create([
            'organization_id' => $this->org->id, 'user_id' => $this->auteur->id,
            'title' => 'Apprendre l’italien en entreprise', 'slug' => 'italien-'.uniqid(),
            'summary' => 'Un retour d’expérience sur six mois de cours.',
            'content' => $contenu, 'status' => $statut,
            'published_at' => $statut === 'published' ? now()->subMinute() : null,
        ]);
    }

    private function mention(User $u): string
    {
        return '@'.trim($u->publicDisplayName());
    }

    /** @return list<string> */
    private function prevenus(BlogPost $post): array
    {
        return MemberNotification::query()
            ->where('notification_key', NotificationCatalogue::BLOG_POST_MENTION_CREATED)
            ->where('object_id', $post->id)
            ->pluck('recipient_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
    }

    public function test_publier_previent_chaque_personne_mentionnee_une_seule_fois(): void
    {
        $post = $this->article('<p>Merci '.$this->mention($this->gaia).' et encore '.$this->mention($this->gaia).', et '.$this->mention($this->paolo).'.</p>');

        $attendus = collect([(string) $this->gaia->id, (string) $this->paolo->id])->sort()->values()->all();
        $this->assertSame($attendus, $this->prevenus($post));
    }

    public function test_l_auteur_et_un_membre_d_une_autre_organisation_ne_sont_pas_prevenus(): void
    {
        $autreOrg = Organization::factory()->create(['is_active' => true]);
        $etranger = User::factory()->create(['organization_id' => $autreOrg->id, 'first_name' => 'Luca', 'name' => 'Verdi']);

        $post = $this->article('<p>'.$this->mention($this->auteur).' '.$this->mention($etranger).' '.$this->mention($this->gaia).'</p>');

        $this->assertSame([(string) $this->gaia->id], $this->prevenus($post));
    }

    public function test_un_brouillon_ne_previent_personne_sa_publication_si(): void
    {
        $post = $this->article('<p>'.$this->mention($this->gaia).'</p>', 'draft');
        $this->assertSame([], $this->prevenus($post));

        $post->update(['status' => 'published', 'published_at' => now()->subMinute()]);

        $this->assertSame([(string) $this->gaia->id], $this->prevenus($post));
    }

    public function test_une_modification_ne_previent_que_les_personnes_nouvellement_mentionnees(): void
    {
        $post = $this->article('<p>'.$this->mention($this->gaia).'</p>');
        $post->update(['content' => '<p>'.$this->mention($this->gaia).' et '.$this->mention($this->paolo).'</p>']);
        $post->update(['content' => '<p>'.$this->mention($this->gaia).' et '.$this->mention($this->paolo).' !</p>']);

        $this->assertSame(1, MemberNotification::query()->where('recipient_id', $this->gaia->id)->where('object_id', $post->id)->count());
        $this->assertSame(1, MemberNotification::query()->where('recipient_id', $this->paolo->id)->where('object_id', $post->id)->count());
    }

    public function test_plus_de_dix_mentions_sont_refusees_a_l_enregistrement(): void
    {
        $membres = User::factory()->count(11)->sequence(fn ($s) => ['first_name' => 'Membre'.chr(65 + $s->index), 'name' => 'Test'])
            ->create(['organization_id' => $this->org->id]);
        $post = $this->article('<p>Texte.</p>', 'draft');
        $texte = '<p>'.$membres->map(fn (User $u) => $this->mention($u))->implode(' ').'</p>';

        $this->actingAs($this->auteur)
            ->put(route('organization.blog.update', ['organization' => $this->org->slug, 'post' => $post->slug]), [
                'title' => 'Titre', 'summary' => 'Résumé.', 'content' => $texte, 'status' => 'draft',
            ])
            ->assertSessionHasErrors('content');

        $this->assertSame('<p>Texte.</p>', $post->fresh()->content);
    }

    public function test_l_email_porte_titre_resume_categorie_boucles_et_bouton(): void
    {
        $this->seed(SystemEmailTemplateSeeder::class);
        $categorie = Category::create(['name_b2c' => 'Langues', 'name_b2b' => 'Langues', 'slug' => 'langues', 'organization_id' => $this->org->id]);
        $post = $this->article('<p>'.$this->mention($this->gaia).'</p>');
        $post->update(['category_id' => $categorie->id]);

        $sansBoucle = app(BlogPostMentionMailer::class)->compose($post->fresh(), $this->gaia, $this->auteur, 'https://exemple.test/article', 'fr');

        $this->assertNull($sansBoucle['fallback_reason'] ?? null);
        $this->assertStringContainsString('Alice t’a mentionné dans', $sansBoucle['subject']);
        $this->assertStringContainsString('Apprendre l’italien en entreprise', $sansBoucle['subject']);
        $this->assertStringContainsString('Bonjour Gaia', $sansBoucle['body']);
        $this->assertStringContainsString('Un retour d’expérience sur six mois de cours.', $sansBoucle['body']);
        $this->assertStringContainsString('Catégorie : Langues', $sansBoucle['body']);
        $this->assertStringContainsString('Boucles : Général', $sansBoucle['body']);
        $this->assertStringContainsString('href="https://exemple.test/article"', $sansBoucle['body']);
        $this->assertStringContainsString('Consulter l’article', $sansBoucle['body']);

        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => 'Formateurs Nantes']);
        $post->loops()->attach($boucle->id);
        $avecBoucle = app(BlogPostMentionMailer::class)->compose($post->fresh(), $this->gaia, $this->auteur, 'https://exemple.test/article', 'en');
        $this->assertStringContainsString('Loops: Formateurs Nantes', $avecBoucle['body']);
        $this->assertStringContainsString('Read the article', $avecBoucle['body']);
    }

    public function test_un_titre_long_est_abrege_dans_l_objet(): void
    {
        $this->assertSame(str_repeat('a', 60).'…', BlogPostMentionMailer::titreCourt(str_repeat('a', 80)));
        $this->assertSame('Court', BlogPostMentionMailer::titreCourt('Court'));
    }

    public function test_la_notification_mene_a_la_page_de_l_article(): void
    {
        $post = $this->article('<p>'.$this->mention($this->gaia).'</p>');
        $notification = MemberNotification::query()->where('recipient_id', $this->gaia->id)->firstOrFail();

        $this->assertSame(
            route('organization.blog.show', ['organization' => $this->org->slug, 'post' => $post->slug]),
            app(NotificationTargetResolver::class)->resolve($notification),
        );
    }

    public function test_l_editeur_de_l_article_porte_le_menu_de_mentions(): void
    {
        $post = $this->article('<p>Texte.</p>', 'draft');

        $html = $this->actingAs($this->auteur)
            ->get(route('organization.blog.edit', ['organization' => $this->org->slug, 'post' => $post->slug]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-mentions="', $html);
        $this->assertStringContainsString('data-mentions-cible="mentions-content"', $html);
        $this->assertStringContainsString('data-mentions-selecteur="mentions-content"', $html);
        $this->assertStringContainsString('role="toolbar" class="bp-toolbar-scroll', $html);
    }
}
