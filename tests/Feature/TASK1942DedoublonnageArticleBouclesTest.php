<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\LoopNotificationPreference;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationPushText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TASK-1942 R (accord Cyril, 09/12) — meme regle que pour une demande d'aide
 * (correctif Q) : un article lie a plusieurs Boucles ne produit, pour chaque
 * membre, qu'UNE notification et UN Push, qui disent qu'il est dans plusieurs
 * Boucles. Vaut pour la publication, le partage ulterieur dans une autre
 * Boucle et le rangement dans un Dossier de Boucle (meme methode d'annonce).
 */
class TASK1942DedoublonnageArticleBouclesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $marc;   // auteur ; proprietaire de toutes les Boucles

    private User $lea;    // membre d'Alpha, Beta, Gamma et Delta

    private User $nina;   // membre de Beta seulement

    private User $paul;   // membre de Delta seulement

    private Loop $alpha;

    private Loop $beta;

    private Loop $gamma;

    private Loop $delta;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        app()->setLocale('fr');

        $this->org = Organization::factory()->create(['slug' => 'org-1942-r', 'is_active' => true]);
        app()->instance('current_organization', $this->org);

        foreach (['marc' => 'Marc', 'lea' => 'Lea', 'nina' => 'Nina', 'paul' => 'Paul'] as $propriete => $prenom) {
            $this->{$propriete} = User::factory()->complete()->create([
                'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => 'Recette', 'preferred_locale' => 'fr',
            ]);
        }

        $this->alpha = $this->boucle('Boucle Alpha', [$this->lea]);
        $this->beta = $this->boucle('Boucle Beta', [$this->lea, $this->nina]);
        $this->gamma = $this->boucle('Boucle Gamma', [$this->lea]);
        $this->delta = $this->boucle('Boucle Delta', [$this->lea, $this->paul]);
    }

    private function boucle(string $nom, array $membres): Loop
    {
        $boucle = Loop::factory()->create(['organization_id' => $this->org->id, 'name' => $nom, 'visibility' => 'public', 'created_by' => $this->marc->id]);
        LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $this->marc->id, 'role' => 'owner', 'organization_id' => $this->org->id]);
        foreach ($membres as $membre) {
            LoopMember::factory()->create(['loop_id' => $boucle->id, 'user_id' => $membre->id, 'organization_id' => $this->org->id]);
        }

        return $boucle;
    }

    /** Un article reserve a ses Boucles, encore en brouillon, deja lie a ces Boucles. */
    private function brouillon(string $titre, array $boucles): BlogPost
    {
        $article = BlogPost::create([
            'organization_id' => $this->org->id, 'user_id' => $this->marc->id,
            'title' => $titre, 'slug' => 'article-'.Str::lower(Str::random(8)), 'content' => '<p>Contenu.</p>',
            'status' => 'draft',
        ]);
        $article->forceFill(['audience' => BlogPost::AUDIENCE_LOOP])->save();
        $article->loops()->attach(array_map(fn (Loop $b) => $b->id, $boucles));

        return $article->fresh();
    }

    private function publier(BlogPost $article): void
    {
        // `listed_in_blog` : sans lui, `statusIsPublished()` est faux et rien n'est annonce.
        $article->update(['status' => 'published', 'published_at' => now(), 'listed_in_blog' => true]);
    }

    /** @return Collection<int, MemberNotification> */
    private function prevenu(User $personne): Collection
    {
        return MemberNotification::query()
            ->where('recipient_id', $personne->id)
            ->where('notification_key', NotificationCatalogue::LOOP_ARTICLE_PUBLISHED)
            ->orderBy('created_at')
            ->get();
    }

    private function annonces(Loop $boucle): int
    {
        return LoopMessage::withoutGlobalScopes()->where('loop_id', $boucle->id)->where('type', 'blog_post')->count();
    }

    private function nomDeLaBoucle(MemberNotification $notification): string
    {
        return (string) Loop::withoutGlobalScopes()->whereKey($notification->object_id)->value('name');
    }

    public function test_un_article_publie_dans_trois_boucles_ne_previent_chaque_membre_qu_une_fois(): void
    {
        $this->publier($this->brouillon('Réussir son audit Qualiopi', [$this->alpha, $this->beta, $this->gamma]));

        foreach ([$this->alpha, $this->beta, $this->gamma] as $boucle) {
            $this->assertSame(1, $this->annonces($boucle), 'L article est bien annonce dans '.$boucle->name.'.');
        }

        $this->assertCount(1, $this->prevenu($this->lea), 'Lea partage les trois Boucles : une seule notification.');

        $nina = $this->prevenu($this->nina);
        $this->assertCount(1, $nina);
        $this->assertSame((string) $this->beta->id, (string) $nina->first()->object_id, 'Nina n est que dans Beta.');

        $this->assertCount(0, $this->prevenu($this->marc), 'L auteur n est jamais prevenu de son propre article.');
        $this->assertCount(0, $this->prevenu($this->paul), 'Delta n est pas liee a l article.');
    }

    public function test_le_push_et_le_centre_disent_que_l_article_est_dans_plusieurs_boucles(): void
    {
        $this->publier($this->brouillon('Réussir son audit Qualiopi', [$this->alpha, $this->beta, $this->gamma]));

        $lea = $this->prevenu($this->lea)->first();
        $boucle = $this->nomDeLaBoucle($lea);

        $this->assertSame('Marc · '.$boucle.' et 2 autres', app(NotificationPushText::class)->pour($lea)['title']);

        $this->actingAs($this->lea)->get(route('organization.notifications.index', $this->org->slug))
            ->assertOk()
            ->assertSee('Un nouvel article a été publié dans la Boucle « '.$boucle.' et 2 autres »', false);

        // Nina ne partage qu'une Boucle : rien ne change pour elle.
        $nina = $this->prevenu($this->nina)->first();
        $this->assertSame('Marc · Boucle Beta', app(NotificationPushText::class)->pour($nina)['title']);
        $this->actingAs($this->nina)->get(route('organization.notifications.index', $this->org->slug))
            ->assertOk()
            ->assertSee('dans la Boucle « Boucle Beta »', false)
            ->assertDontSee('autres »', false);
    }

    public function test_un_article_partage_plus_tard_dans_une_autre_boucle_ne_reprevient_pas(): void
    {
        $article = $this->brouillon('Réussir son audit Qualiopi', [$this->alpha]);
        $this->publier($article);
        $this->assertCount(1, $this->prevenu($this->lea));

        // Ce que font le partage dans une Boucle et le rangement dans son Dossier.
        $article->loops()->attach($this->delta->id);
        app(LoopMessageService::class)->sendArticlePublishedMessage($this->delta, $this->marc, $article->fresh());

        $this->assertSame(1, $this->annonces($this->delta));
        $this->assertCount(1, $this->prevenu($this->lea), 'Lea connait deja cet article par Alpha.');
        $this->assertCount(1, $this->prevenu($this->paul), 'Paul le decouvre par Delta.');

        $this->actingAs($this->lea)->get(route('organization.notifications.index', $this->org->slug))
            ->assertOk()
            ->assertSee('dans la Boucle « Boucle Alpha et 1 autre »', false);
    }

    public function test_une_boucle_en_sourdine_laisse_la_suivante_prevenir(): void
    {
        $sourdine = new LoopNotificationPreference(['collective_enabled' => false]);
        $sourdine->organization_id = (string) $this->org->id;
        $sourdine->loop_id = (string) $this->alpha->id;
        $sourdine->user_id = (string) $this->lea->id;
        $sourdine->save();

        $this->publier($this->brouillon('Réussir son audit Qualiopi', [$this->alpha, $this->beta]));

        $lea = $this->prevenu($this->lea);
        $this->assertCount(1, $lea);
        $this->assertSame((string) $this->beta->id, (string) $lea->first()->object_id, 'Alpha est coupee pour Lea : c est Beta qui la previent.');
    }

    public function test_deux_articles_distincts_previennent_chacun(): void
    {
        $this->publier($this->brouillon('Réussir son audit Qualiopi', [$this->alpha, $this->beta]));
        $this->publier($this->brouillon('Financer une formation en 2027', [$this->alpha, $this->beta]));

        $this->assertCount(2, $this->prevenu($this->lea), 'Une notification par ARTICLE, pas une pour tous.');
    }

    /**
     * Meme panne que celle trouvee en recette pour les demandes (Q) : sans
     * serveur de diffusion temps reel et sous le pilote `sync`, la diffusion
     * leve au commit de chaque annonce. L'article est alors DEJA annonce : les
     * membres sont prevenus quand meme.
     */
    public function test_une_panne_de_diffusion_temps_reel_n_empeche_ni_l_annonce_ni_les_notifications(): void
    {
        $this->app->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
        config()->set('queue.default', 'sync');
        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb.key', 'test-key');
        config()->set('broadcasting.connections.reverb.secret', 'test-secret');
        config()->set('broadcasting.connections.reverb.app_id', 'test-app');
        config()->set('broadcasting.connections.reverb.options.host', '127.0.0.1');
        config()->set('broadcasting.connections.reverb.options.port', 1);
        config()->set('broadcasting.connections.reverb.options.scheme', 'http');
        config()->set('broadcasting.connections.reverb.options.useTLS', false);
        config()->set('broadcasting.connections.reverb.client_options', ['timeout' => 1, 'connect_timeout' => 1]);

        $pannes = 0;
        Log::listen(function ($evenement) use (&$pannes) {
            if (str_contains((string) $evenement->message, 'TASK-1942 diffusion temps reel en echec, article deja annonce')) {
                $pannes++;
            }
        });

        $this->publier($this->brouillon('Réussir son audit Qualiopi', [$this->alpha, $this->beta]));

        $this->assertSame(2, $pannes, 'Le test doit reellement passer par la panne, une fois par Boucle.');
        $this->assertSame(1, $this->annonces($this->alpha));
        $this->assertSame(1, $this->annonces($this->beta));
        $this->assertCount(1, $this->prevenu($this->lea));
        $this->assertCount(1, $this->prevenu($this->nina), 'Les membres de la seconde Boucle sont prevenus malgre la panne.');
    }
}
