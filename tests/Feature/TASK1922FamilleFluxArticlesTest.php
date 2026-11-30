<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\BlogPostInvitation;
use App\Models\BlogTodo;
use App\Models\EmailLog;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\Blog\BlogTodoAssignedMailer;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\AppliqueLesGuillemetsInsecables1922;
use Tests\TestCase;

/**
 * TASK-1922 étape 2, famille Flux et articles — les 5 gabarits humanisés, en
 * FR et en EN : `feed_post_comment_created`, `feed_post_mention_created`,
 * `blog_comment_created`, `blog_todo_assigned`, `blog_contribution_invitation`.
 *
 * L'invitation à lire un article (invitation extérieure) salue par le nom
 * saisi ou par « Bonjour, » seul, et son bouton mène enfin à l'invitation :
 * l'ancien texte pointait vers `{{ article_url }}`, qu'aucun envoi ne fournit.
 */
class TASK1922FamilleFluxArticlesTest extends TestCase
{
    use AppliqueLesGuillemetsInsecables1922;
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_30_230000_humaniser_gabarits_famille_flux_articles.php';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'slug' => 'org-1922f', 'name' => 'Entraide du Quartier', 'is_active' => true,
            'is_default' => true, 'is_public' => true, 'locale' => 'fr',
        ]);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }

    private function membre(?string $prenom, string $nom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'preferred_locale' => 'fr',
        ]);
    }

    private function article(User $auteur): BlogPost
    {
        return BlogPost::create([
            'user_id' => $auteur->id, 'organization_id' => $this->org->id,
            'title' => 'Nos semis d’hiver', 'slug' => 'nos-semis-d-hiver',
            'content' => 'Contenu.', 'status' => 'published', 'published_at' => now(),
        ]);
    }

    public function test_le_catalogue_du_seeder_porte_exactement_les_textes_de_la_reprise(): void
    {
        $catalogue = SystemEmailTemplateSeeder::definitions();
        $reprises = $this->migration()::reprises();
        $this->assertCount(10, $reprises, '5 gabarits × FR/EN');

        foreach ($reprises as $reprise) {
            $definition = $catalogue[$reprise['slug']];
            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $definition['subject_'.$reprise['locale']], $reprise['slug']);
            $this->assertSame($this->apresGuillemets($reprise['apres_content'], $reprise['locale']), $definition['content_html_'.$reprise['locale']], $reprise['slug']);
            foreach ($reprise['variables'] as $variable) {
                $this->assertContains($variable, $definition['variables'], $reprise['slug']);
            }
        }
    }

    public function test_une_base_neuve_recoit_les_nouveaux_textes(): void
    {
        foreach ($this->migration()::reprises() as $reprise) {
            $ligne = DB::table('system_email_templates')->whereNull('organization_id')
                ->where('slug', $reprise['slug'])->where('locale', $reprise['locale'])->first();

            $this->assertNotNull($ligne, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_subject'], $reprise['locale'], true), $ligne->subject, $reprise['slug'].' '.$reprise['locale']);
            $this->assertSame($this->apresGuillemets($reprise['apres_content'], $reprise['locale']), $ligne->content_html, $reprise['slug'].' '.$reprise['locale']);
        }
    }

    public function test_la_reprise_ne_remplace_que_le_texte_exact_et_se_defait(): void
    {
        $reprise = collect($this->migration()::reprises())->first(fn ($r) => $r['slug'] === 'blog_contribution_invitation' && $r['locale'] === 'fr');
        $autre = Organization::factory()->create(['slug' => 'org-1922f-autre', 'is_active' => true]);

        $copie = SystemEmailTemplate::query()->create([
            'slug' => 'blog_contribution_invitation', 'locale' => 'fr', 'organization_id' => $this->org->id, 'name' => 'Invitation',
            'subject' => $reprise['avant_subject'], 'content_html' => $reprise['avant_content'],
            'variables' => ['sender_name', 'recipient_name'], 'enabled' => true,
        ]);
        $personnalise = SystemEmailTemplate::query()->create([
            'slug' => 'blog_contribution_invitation', 'locale' => 'fr', 'organization_id' => $autre->id, 'name' => 'Invitation',
            'subject' => 'Texte écrit par l’organisation', 'content_html' => '<p>À nous</p>',
            'variables' => ['sender_name'], 'enabled' => true,
        ]);

        $migration = $this->migration();
        $migration->up();

        $copie->refresh();
        $this->assertSame($reprise['apres_subject'], $copie->subject);
        $this->assertSame($reprise['apres_content'], $copie->content_html);
        $this->assertContains('recipient_greeting', $copie->variables);
        $this->assertContains('invitation_url', $copie->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject, 'un texte personnalisé n’est jamais écrasé');

        $migration->up();
        $this->assertSame($reprise['apres_subject'], $copie->fresh()->subject, 'rejouée, la reprise ne change rien');

        $migration->down();
        $copie->refresh();
        $this->assertSame($reprise['avant_subject'], $copie->subject);
        $this->assertSame($reprise['avant_content'], $copie->content_html);
        $this->assertSame(['sender_name', 'recipient_name'], $copie->variables);
        $this->assertSame('Texte écrit par l’organisation', $personnalise->fresh()->subject);
    }

    public function test_l_invitation_a_lire_un_article_salue_et_mene_a_l_invitation(): void
    {
        // Pas `Mail::fake()` : l'envoi passe par `Mail::html()`, qu'il ne voit pas.
        config(['mail.default' => 'array']);
        Mail::forgetMailers();
        $auteur = $this->membre('Cyril', 'SLUCKI');
        $article = $this->article($auteur);

        foreach (['camille@exemple.fr' => 'Camille Durand', 'anonyme@exemple.fr' => null] as $email => $nom) {
            $this->actingAs($auteur)->postJson(route('blog.invite.store', ['post' => $article]), array_filter([
                'recipient_email' => $email, 'recipient_name' => $nom,
            ]))->assertSuccessful();

            $invitation = BlogPostInvitation::query()->where('recipient_email', $email)->firstOrFail();
            $envoi = collect(Mail::mailer()->getSymfonyTransport()->messages()->all())
                ->map(fn ($m) => $m->getOriginalMessage())
                ->first(fn ($m) => $m->getTo()[0]->getAddress() === $email);
            $this->assertNotNull($envoi);
            $corps = html_entity_decode((string) $envoi->getHtmlBody(), ENT_QUOTES);

            // L'invité ne connaît pas forcément l'invitant : son nom complet reste.
            $this->assertSame("Cyril SLUCKI vous invite à lire «\u{00A0}Nos semis d’hiver\u{00A0}»", $envoi->getSubject());
            $this->assertSame($envoi->getSubject(), EmailLog::query()->where('to_email', $email)->value('subject'));
            $this->assertStringContainsString($nom ? 'Bonjour Camille Durand,' : '<p>Bonjour,</p>', $corps);
            $this->assertStringNotContainsString('Bonjour '.$email, $corps, 'jamais l’adresse dans le salut');
            $this->assertStringContainsString('href="'.route('blog.invite.show', ['token' => $invitation->token]).'"', $corps,
                'le bouton mène à l’invitation');
            $this->assertStringNotContainsString('{{', $corps);
        }
    }

    public function test_la_tache_confiee_nomme_cyril_s_et_salue_au_prenom(): void
    {
        $auteur = $this->membre('Cyril', 'SLUCKI');
        $destinataire = $this->membre('Camille', 'DURAND');
        $article = $this->article($auteur);
        $tache = BlogTodo::create([
            'blog_post_id' => $article->id, 'organization_id' => $this->org->id, 'user_id' => $auteur->id,
            'assigned_to' => $destinataire->id, 'title' => 'Relire l’introduction', 'status' => 'open', 'position' => 1,
        ]);

        $rendu = app(BlogTodoAssignedMailer::class)->compose($tache, $article, $destinataire, $auteur, 'https://exemple.test/a', 'fr');
        $corps = html_entity_decode($rendu['body'], ENT_QUOTES);

        $this->assertNull($rendu['fallback_reason']);
        $this->assertSame('Cyril S. vous confie une tâche : Relire l’introduction', $rendu['subject']);
        $this->assertStringContainsString('Bonjour Camille,', $corps);
        $this->assertStringContainsString('Cyril S. vous confie une tâche sur l’article', $corps);
        $this->assertStringNotContainsString('SLUCKI', $corps);
        $this->assertStringNotContainsString('DURAND', $corps);
    }
}
