<?php

namespace App\Observers;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Dossiers\DossierArticleIndexingDispatcher;
use App\Services\LoopMessageService;
use App\Support\Blog\BlogPostMentionNotifier;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventEmitter;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;

class BlogPostObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private DossierArticleIndexingDispatcher $indexing,
        private LoopMessageService $loopMessages,
    ) {}

    /**
     * TASK-1911 C1 — un Article peut naitre DEJA publie (`BlogController::store()`) :
     * aucune transition `updated` ne le verrait.
     */
    public function created(BlogPost $post): void
    {
        // Relu en base : le modele cree ne porte pas les defauts de colonne
        // (`listed_in_blog`), que `statusIsPublished()` exige.
        $frais = $post->fresh();

        if ($frais?->statusIsPublished()) {
            $this->publierDansLeFlux($frais);
            $this->prevenirLesPersonnesMentionnees($frais);
        }
    }

    public function updated(BlogPost $post): void
    {
        if (! $post->wasChanged(['content', 'status', 'published_at'])) {
            return;
        }

        $this->indexing->dispatchForBlogPost($post);

        // TASK-1826 — le SEUL endroit ou la transition brouillon -> publie se
        // constate pour TOUT Article, quel que soit le bouton qui l'a
        // declenchee : c'est pourquoi le declencheur vit ici plutot que
        // duplique dans chaque controleur de publication.
        //
        // Ne couvre PAS le cas « Article deja publie, partage ensuite dans
        // une Boucle » — aucun statut ne change alors, cette methode ne
        // tourne pas. Ce second cas est couvert aux points d'ATTACHE
        // eux-memes (`BlogPostLoopController::store()`,
        // `DossierArticleController::store()`), qui appellent la MEME methode
        // idempotente : les deux chemins ne peuvent jamais produire deux
        // annonces pour la meme paire (Boucle, Article).
        if ($post->wasChanged(['status', 'published_at']) && $post->statusIsPublished()) {
            $this->annoncerDansSesBoucles($post);
        }

        if ($post->wasChanged(['status', 'published_at']) && ($frais = $post->fresh())?->statusIsPublished()) {
            $this->publierDansLeFlux($frais);
        }

        // TASK-1950 correctif 10 — les mentions du TEXTE : a la publication, et
        // a chaque modification du texte d'un article publie (seules les
        // personnes nouvellement mentionnees sont prevenues, voir le notifier).
        // Relu en base, comme ci-dessus : un modele tout juste cree ne porte
        // pas `listed_in_blog`, que `statusIsPublished()` exige.
        if (($frais = $post->fresh())?->statusIsPublished()) {
            $this->prevenirLesPersonnesMentionnees($frais);
        }
    }

    /**
     * TASK-1950 correctif 10 — la personne qui ecrit (session), sinon l'auteur
     * de l'article. Jamais d'echec remonte : une publication ne doit pas
     * tomber pour une notification.
     */
    private function prevenirLesPersonnesMentionnees(BlogPost $post): void
    {
        try {
            $courant = auth()->user();
            $auteur = $courant instanceof User && (string) $courant->organization_id === (string) $post->organization_id
                ? $courant
                : User::query()->find($post->user_id);

            if ($auteur !== null) {
                app(BlogPostMentionNotifier::class)->notifier($post, $auteur);
            }
        } catch (\Throwable $echec) {
            Log::warning('TASK-1950 C10 mentions d un article non traitees', [
                'blog_post_id' => $post->id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }

    /**
     * TASK-1911 C1 (arbitrage Cyril, 28/11) — l'Article publie, ouvert a toute
     * l'Organization, a SA ligne de Flux pour l'Organization, qu'il soit lie
     * a une Boucle ou non. Un Article reserve a une Boucle n'en a pas ici
     * (son annonce de Boucle s'en charge) ; un Article importe par RSS non
     * plus : un import peut en publier des dizaines d'un coup (anti-infobesite).
     */
    private function publierDansLeFlux(BlogPost $post): void
    {
        if (! $post->estOuvertALOrganisation() || $post->source_guid !== null || $post->user === null) {
            return;
        }

        rescue(fn () => app(FeedEventEmitter::class)->emettre(
            FeedEventCatalogue::ARTICLE_PUBLIE_ORG, $post, $post->user, (string) $post->organization_id,
        ), report: true);
    }

    private function annoncerDansSesBoucles(BlogPost $post): void
    {
        $auteur = $post->user;

        if ($auteur === null) {
            return;
        }

        // TASK-1942 R — DEUX temps, comme pour une demande d'aide (Q) :
        // l'article est d'abord annonce dans toutes ses Boucles, puis leurs
        // membres sont prevenus. Le Push est compose des qu'une notification
        // est ecrite : prevenir Boucle apres Boucle ferait partir celui de la
        // premiere avant que les suivantes existent, et l'unique notification
        // d'un membre ne pourrait pas dire « Alpha et 2 autres ».
        $aPrevenir = [];

        foreach ($post->linkedLoops() as $loop) {
            try {
                $message = $this->loopMessages->sendArticlePublishedMessage($loop, $auteur, $post, prevenir: false);

                // `null` : deja annonce dans cette Boucle, donc deja prevenue.
                if ($message !== null) {
                    $aPrevenir[] = [$loop, $message];
                }
            } catch (\Throwable $e) {
                Log::warning('TASK-1826 : annonce de publication impossible dans la Boucle', [
                    'blog_post_id' => $post->id,
                    'loop_id' => $loop->id,
                    'erreur' => $e->getMessage(),
                ]);
            }
        }

        foreach ($aPrevenir as [$loop, $message]) {
            try {
                $this->loopMessages->prevenirDeLArticleAnnonce($loop, $auteur, $message);
            } catch (\Throwable $e) {
                // L'article EST annonce dans la Boucle : une notification qui
                // echoue se signale, elle ne defait pas l'annonce.
                Log::warning('TASK-1942 : notification de publication impossible dans la Boucle', [
                    'blog_post_id' => $post->id,
                    'loop_id' => $loop->id,
                    'erreur' => $e->getMessage(),
                ]);
            }
        }
    }

    public function deleted(BlogPost $post): void
    {
        if ($post->isForceDeleting()) {
            return;
        }

        $this->indexing->dispatchForBlogPost($post);
    }

    public function restored(BlogPost $post): void
    {
        $this->indexing->dispatchForBlogPost($post);
    }
}
