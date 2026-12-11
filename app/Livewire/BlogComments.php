<?php

namespace App\Livewire;

use App\Livewire\Concerns\JointDesFichiersAuxCommentaires;
use App\Models\BlogComment;
use App\Models\BlogCommentFile;
use App\Models\BlogPost;
use App\Models\Organization;
use App\Models\User;
use App\Support\Comments\CommentFiles;
use App\Support\Comments\CommentMentionNotifier;
use App\Support\Comments\CommentMentions;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventEmitter;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmissionConflict;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Ramsey\Uuid\Uuid;

/**
 * TASK-1697 — les commentaires d'un article deviennent un composant Livewire.
 *
 * ## Pourquoi un composant, et pas une retouche de la vue
 *
 * Cyril a signale quatre choses qui n'en font qu'une :
 *
 * - « quand on fait un commentaire la page se rafraichit et revient au debut
 *   de l'article » — un POST plein cadre recharge tout ;
 * - « quand X ajoute un commentaire, Y doit rafraichir la page pour le voir »
 *   — il faut `wire:poll`, donc un composant ;
 * - « on voit les reponses aux commentaires que si on clique sur le picto » —
 *   tout le bloc vivait derriere `x-show="showComments"` ;
 * - « sur un commentaire, on ne voit pas de bouton Repondre » — il etait DANS
 *   ce bloc masque.
 *
 * Une seule conversion repond aux quatre. `wire:poll` est l'idiome deja en
 * place ici (`loop-chat` 3 s, `message-thread` 3000 ms) ; `BROADCAST_CONNECTION`
 * vaut `log`, il n'y a pas de websocket a solliciter.
 *
 * ## Les gardes RECOPIENT celles du controleur, elles n'en inventent aucune
 *
 * `BlogCommentController` reste en place et inchange : c'est encore lui que
 * sollicite un navigateur sans JavaScript. Ses regles sont donc reproduites a
 * l'identique — frontiere d'Organization, `max:2000`, parent appartenant a
 * l'article, suppression reservee a l'auteur ou a un administrateur. Deux
 * autorites qui divergeraient vaudraient moins qu'une.
 *
 * ## `postId` est verrouille
 *
 * `#[Locked]` : sans lui, le client pourrait reecrire la propriete et
 * commenter l'article d'une autre Organization avec un composant monte sur le
 * sien.
 */
class BlogComments extends Component
{
    use JointDesFichiersAuxCommentaires, WithFileUploads;

    #[Locked]
    public string $postId;

    public string $content = '';

    /** Identifiant du commentaire auquel on repond, ou `null`. */
    public ?string $replyTo = null;

    public string $replyContent = '';

    /**
     * TASK-1942 C5 — photos et fichiers joints, comme l'entraide (« Photo »,
     * « Prendre photo » sur téléphone, « Fichiers ») : du commentaire, puis de
     * la réponse en cours.
     *
     * @var array<int, TemporaryUploadedFile>
     */
    public array $pieces = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $piecesReponse = [];

    /**
     * TASK-1950 C13 (correctif « 12 » de Cyril, 11/12) — le commentaire en cours
     * de modification, comme l'entraide (`EntraideComments`) : son texte, les
     * fichiers à retirer à l'enregistrement, les fichiers ajoutés.
     */
    public ?string $modifierId = null;

    public string $modifierTexte = '';

    /** @var list<string> */
    public array $fichiersARetirer = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $piecesModif = [];

    protected function proprietesDePieces(): array
    {
        return ['pieces', 'piecesReponse', 'piecesModif'];
    }

    public function updatedPieces(): void
    {
        $this->trierLesPieces('pieces');
    }

    public function updatedPiecesReponse(): void
    {
        $this->trierLesPieces('piecesReponse');
    }

    public function mount(BlogPost $post): void
    {
        $this->postId = (string) $post->id;
    }

    /**
     * L'article, re-resolu et re-garde a CHAQUE appel.
     *
     * Une requete Livewire est une requete HTTP a part entiere : elle ne
     * rejoue pas le `abort(404)` de `BlogController::show()`. La frontiere de
     * tenant doit donc etre refaite ici, sur chaque geste.
     */
    private function post(): BlogPost
    {
        $organization = currentOrganization();
        $post = BlogPost::find($this->postId);

        abort_if(! $organization || ! $post || $post->organization_id !== $organization->id, 404);

        return $post;
    }

    public function addComment(): void
    {
        abort_unless(auth()->check(), 403);

        $this->validate(['content' => 'required|string|max:2000', ...$this->reglesDesPieces('pieces')]);

        $post = $this->post();

        // TASK-1942 C4 — les mentions `@Prénom Nom` (5 au plus), avant tout envoi.
        $mentionnes = $this->mentionnes($post, $this->content, null, 'content');

        if ($mentionnes === null) {
            return;
        }

        $commentaire = $this->creer($post, $this->content, null, $this->pieces);
        $this->publierDansLeFlux($post, $commentaire);
        app(CommentMentionNotifier::class)->notifier($commentaire, $mentionnes, auth()->user());

        $this->content = '';
        $this->pieces = [];
        $this->viderEditeur('blog-comment-content');
        $this->dispatch('comment-added');
    }

    public function startReply(string $commentId): void
    {
        abort_unless(auth()->check(), 403);

        // On ne repond qu'a un commentaire DE CET ARTICLE. TASK-1942 C4 : comme
        // l'entraide, on peut repondre a une REPONSE ; elle se range sous le
        // commentaire racine — le fil n'a toujours qu'un niveau.
        $this->cancelEdit();
        $this->replyTo = (string) $this->racinePour($this->post(), $commentId)->id;
        $this->replyContent = '';
        $this->piecesReponse = [];
        $this->resetErrorBag(['replyContent', 'piecesReponse']);
        $this->ouvrirEditeur('[data-reply-compose]');
    }

    public function cancelReply(): void
    {
        $this->replyTo = null;
        $this->replyContent = '';
        $this->piecesReponse = [];
        $this->resetErrorBag(['replyContent', 'piecesReponse']);
    }

    public function addReply(): void
    {
        abort_unless(auth()->check(), 403);
        abort_if($this->replyTo === null, 404);

        $this->validate(['replyContent' => 'required|string|max:2000', ...$this->reglesDesPieces('piecesReponse')]);

        $post = $this->post();

        $parent = BlogComment::where('id', $this->replyTo)
            ->where('blog_post_id', $post->id)
            ->whereNull('parent_id')
            ->first();

        abort_if($parent === null, 404);

        // TASK-1942 C4 — l'auteur du commentaire racine ne peut pas être mentionné.
        $mentionnes = $this->mentionnes($post, $this->replyContent, (string) $parent->id, 'replyContent');

        if ($mentionnes === null) {
            return;
        }

        $reponse = $this->creer($post, $this->replyContent, (string) $parent->id, $this->piecesReponse);
        app(CommentMentionNotifier::class)->notifier($reponse, $mentionnes, auth()->user());

        $this->cancelReply();
        $this->dispatch('comment-added');
    }

    /**
     * TASK-1950 C13 — modifier SON commentaire (ou sa réponse), à tout moment et
     * sans renvoyer aucun email ni aucune ligne de Flux : le lien d'une
     * notification mène toujours à la version à jour. Auteur seulement — un
     * administrateur modère en supprimant, il ne réécrit pas la parole d'autrui.
     */
    public function startEdit(string $commentId): void
    {
        $commentaire = $this->commentaireModifiable($commentId);

        $this->cancelReply();
        $this->modifierId = (string) $commentaire->id;
        $this->modifierTexte = (string) $commentaire->content;
        $this->fichiersARetirer = [];
        $this->piecesModif = [];
        $this->resetErrorBag(['modifierTexte', 'piecesModif']);
        $this->ouvrirEditeur('[data-comment-edit-form]');
    }

    public function cancelEdit(): void
    {
        $this->modifierId = null;
        $this->modifierTexte = '';
        $this->fichiersARetirer = [];
        $this->piecesModif = [];
        $this->resetErrorBag(['modifierTexte', 'piecesModif']);
    }

    /** Combien de fichiers le commentaire modifié peut encore recevoir : le plafond moins ceux qu'il garde. */
    private function placePourLaModification(): int
    {
        if ($this->modifierId === null) {
            return 0;
        }

        $gardes = BlogCommentFile::query()
            ->where('blog_comment_id', $this->modifierId)
            ->whereNotIn('id', $this->fichiersARetirer)
            ->count();

        return max(0, CommentFiles::FICHIERS_MAX - $gardes);
    }

    public function updatedPiecesModif(): void
    {
        abort_if($this->modifierId === null, 422);
        $this->commentaireModifiable($this->modifierId);

        $this->trierLesPieces('piecesModif', $this->placePourLaModification());
    }

    /** Retirer un fichier de CE commentaire ; il ne part qu'à « Enregistrer ». */
    public function retirerFichierExistant(string $fichierId): void
    {
        abort_if($this->modifierId === null, 422);

        $commentaire = $this->commentaireModifiable($this->modifierId);
        abort_unless($commentaire->files()->whereKey($fichierId)->exists(), 404);

        if (! in_array($fichierId, $this->fichiersARetirer, true)) {
            $this->fichiersARetirer[] = $fichierId;
        }
    }

    public function saveEdit(): void
    {
        abort_if($this->modifierId === null, 422);

        $commentaire = $this->commentaireModifiable($this->modifierId);

        $this->validate([
            'modifierTexte' => 'required|string|max:2000',
            'piecesModif' => ['array', 'max:'.$this->placePourLaModification()],
            'piecesModif.*' => self::regleDUnePiece(),
        ]);

        // Une mention AJOUTÉE prévient la personne ; une personne déjà prévenue
        // pour ce commentaire ne l'est pas deux fois (identifiant déterministe).
        $mentionnes = $this->mentionnes($this->post(), $this->modifierTexte, $commentaire->parent_id !== null ? (string) $commentaire->parent_id : null, 'modifierTexte');

        if ($mentionnes === null) {
            return;
        }

        // Les lignes dans la même transaction que le texte, le disque APRÈS : un
        // fichier effacé pour une écriture annulée serait perdu.
        $chemins = DB::transaction(function () use ($commentaire): array {
            $commentaire->forceFill(['content' => $this->modifierTexte, 'edited_at' => now()])->save();

            $retires = $commentaire->files()->whereKey($this->fichiersARetirer)->get();
            $commentaire->files()->whereKey($retires->modelKeys())->delete();

            $this->rangerLesFichiers($commentaire, (string) $this->post()->organization_id, $this->piecesModif, BlogCommentFile::DOSSIER);

            return $retires->pluck('path')->all();
        });

        if ($chemins !== []) {
            Storage::disk('public')->delete($chemins);
        }

        app(CommentMentionNotifier::class)->notifier($commentaire, $mentionnes, auth()->user());

        $this->cancelEdit();
        $this->dispatch('comment-edited');
    }

    /** Le commentaire de l'auteur connecté, sur CET article ; 404 sinon. */
    private function commentaireModifiable(string $commentId): BlogComment
    {
        abort_unless(auth()->check(), 403);

        $commentaire = BlogComment::query()
            ->whereKey($commentId)
            ->where('blog_post_id', $this->post()->id)
            ->where('is_approved', true)
            ->where('user_id', auth()->id())
            ->first();

        abort_if($commentaire === null, 404);

        return $commentaire;
    }

    public function deleteComment(string $commentId): void
    {
        abort_unless(auth()->check(), 403);

        $post = $this->post();

        $comment = BlogComment::where('id', $commentId)
            ->where('blog_post_id', $post->id)
            ->first();

        abort_if($comment === null, 404);

        // MEME regle que `BlogCommentController::destroy()`.
        abort_unless(auth()->id() === $comment->user_id || auth()->user()->is_admin, 403);

        $comment->delete();

        $this->dispatch('comment-removed');
    }

    /**
     * TASK-1911 C1 (arbitrage Cyril, 28/11) — un commentaire de PREMIER niveau
     * a sa ligne de Flux ; les reponses (`addReply()`) n'en ont pas.
     *
     * L'audience est celle de l'Article (`FeedEventCatalogue::audiencePour()`) :
     * toute l'Organization pour un Article ouvert, sa Boucle seule pour un
     * Article reserve. Article reserve sans Boucle UNIQUE : aucune ligne —
     * on ne devine pas une audience, et son titre ne doit jamais sortir.
     */
    private function publierDansLeFlux(BlogPost $post, BlogComment $commentaire): void
    {
        $acteur = auth()->user();

        if (! $acteur instanceof User || $post->status !== 'published') {
            return;
        }

        $boucle = null;

        if (! $post->estOuvertALOrganisation()) {
            $boucle = $post->boucleUnique();

            if ($boucle === null) {
                return;
            }
        }

        rescue(fn () => app(FeedEventEmitter::class)->emettre(
            FeedEventCatalogue::COMMENTAIRE_ARTICLE, $commentaire, $acteur, (string) $post->organization_id, $boucle,
        ), report: true);
    }

    /** @param  array<int, TemporaryUploadedFile>  $fichiers */
    private function creer(BlogPost $post, string $contenu, ?string $parentId, array $fichiers = []): BlogComment
    {
        // TASK-1942 C5 — le commentaire et ses fichiers, ensemble ou pas du tout.
        $commentaire = DB::transaction(function () use ($post, $contenu, $parentId, $fichiers) {
            $commentaire = BlogComment::create([
                'blog_post_id' => $post->id,
                'user_id' => auth()->id(),
                'parent_id' => $parentId,
                'content' => $contenu,
                'is_approved' => true,
            ]);

            // Sous l'Organization de l'ARTICLE, jamais celle du contexte de requête.
            $this->rangerLesFichiers($commentaire, (string) $post->organization_id, $fichiers, BlogCommentFile::DOSSIER);

            return $commentaire;
        });

        $this->prevenirLAuteur($post, $commentaire);

        return $commentaire;
    }

    /**
     * TASK-1697 — « quand un utilisateur fait un commentaire, il faut que
     * l'auteur de l'article recoive une notification » (Cyril).
     *
     * Canal : **dans l'application** seulement. Arbitrage de Cyril ; un
     * courriel par commentaire serait bruyant, et le catalogue permettra de
     * l'ajouter en une ligne.
     *
     * ## Trois raisons de ne RIEN emettre, et aucune n'est une erreur
     *
     * - on commente son propre article : se notifier soi-meme est du bruit ;
     * - l'auteur n'existe plus ;
     * - l'auteur a quitte l'Organization. Les invariants refusent un
     *   destinataire hors tenant, et le producteur doit resoudre
     *   l'appartenance AVANT d'appeler — c'est ce que dit le docblock de
     *   `NotificationEmitter`, pas une precaution de mon cru.
     *
     * ## Un echec d'emission ne defait pas le commentaire
     *
     * Le commentaire est ecrit et le restera. Un `NotificationEmissionConflict`
     * signifie que l'auteur a DEJA ete prevenu de ce fait — un rejeu, pas une
     * anomalie. Tout autre echec est journalise. Meme forme que
     * `LoopService::notifierDecisionDAdhesion()`.
     */
    private function prevenirLAuteur(BlogPost $post, BlogComment $commentaire): void
    {
        if ((string) $post->user_id === (string) auth()->id()) {
            return;
        }

        $auteur = User::find($post->user_id);

        if ($auteur === null || (string) $auteur->organization_id !== (string) $post->organization_id) {
            return;
        }

        $acteur = auth()->user();

        try {
            app(NotificationEmitter::class)->emit(
                notificationKey: NotificationCatalogue::BLOG_COMMENT_CREATED,
                organization: (string) $post->organization_id,
                recipient: $auteur,
                eventId: $this->identifiantEvenement($commentaire),
                objectType: NotificationCatalogue::objectTypeFor(NotificationCatalogue::BLOG_COMMENT_CREATED),
                objectId: (string) $commentaire->id,
                actor: $acteur !== null && (string) $acteur->organization_id === (string) $post->organization_id ? $acteur : null,
            );
        } catch (NotificationEmissionConflict) {
            // Deja prevenu de ce commentaire. Un rejeu n'est pas une anomalie.
        } catch (\Throwable $echec) {
            Log::warning('TASK-1697 notification de commentaire non emise', [
                'blog_comment_id' => $commentaire->id,
                'blog_post_id' => $post->id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }

    /**
     * L'identite de l'EVENEMENT, derivee de la CLE et du commentaire.
     *
     * MEME idiome que `LoopService::identifiantEvenementDecision()` : un
     * `uuid5` deterministe. La cle entre dans le nom, donc un second type de
     * notification sur le meme commentaire aurait un identifiant DIFFERENT —
     * ce que le contrat de `NotificationEmitter` exige explicitement.
     *
     * Deterministe a dessein : rejouer le meme producteur sur le meme fait ne
     * cree pas une seconde notification, il constate la premiere. Un
     * `Str::uuid()` frais aurait, lui, duplique a chaque rejeu.
     */
    private function identifiantEvenement(BlogComment $commentaire): string
    {
        return (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'bouclepro:notification:'.NotificationCatalogue::BLOG_COMMENT_CREATED.':'.$commentaire->id,
        );
    }

    /**
     * TASK-1942 C4 — le commentaire RACINE d'un commentaire de CET article :
     * lui-même s'il est de premier niveau, son parent sinon.
     */
    private function racinePour(BlogPost $post, string $commentId): BlogComment
    {
        $commentaire = BlogComment::where('id', $commentId)->where('blog_post_id', $post->id)->first();
        abort_if($commentaire === null, 404);

        if ($commentaire->parent_id === null) {
            return $commentaire;
        }

        $racine = BlogComment::where('id', $commentaire->parent_id)->where('blog_post_id', $post->id)->whereNull('parent_id')->first();
        abort_if($racine === null, 404);

        return $racine;
    }

    /**
     * TASK-1942 C4 — qui ne peut pas être mentionné : l'auteur de l'article et,
     * pour une réponse, l'auteur du commentaire racine (déjà prévenus).
     *
     * @return list<string|null>
     */
    private function exclusDesMentions(BlogPost $post, ?string $parentId): array
    {
        $parent = $parentId !== null ? BlogComment::query()->whereKey($parentId)->value('user_id') : null;

        return [(string) $post->user_id, $parent !== null ? (string) $parent : null];
    }

    /**
     * Les ids des personnes mentionnées, ou `null` après avoir posé l'erreur.
     *
     * @return list<string>|null
     */
    private function mentionnes(BlogPost $post, string $contenu, ?string $parentId, string $champ): ?array
    {
        $organisation = Organization::query()->whereKey($post->organization_id)->first();

        if ($organisation === null) {
            return [];
        }

        $analyse = app(CommentMentions::class)->analyser($contenu, $organisation, auth()->user(), $this->exclusDesMentions($post, $parentId));

        if ($analyse['erreur'] !== null) {
            $this->addError($champ, $analyse['erreur']);

            return null;
        }

        return $analyse['personnes'];
    }

    private function menuDesMentions(BlogPost $post, ?string $parentId): ?array
    {
        $organisation = Organization::query()->whereKey($post->organization_id)->first();

        if (! auth()->check() || $organisation === null) {
            return null;
        }

        return app(CommentMentions::class)->configurationDuMenu($organisation, auth()->user(), $this->exclusDesMentions($post, $parentId));
    }

    /** L'éditeur vit sous `wire:ignore` : on le vide par l'événement qu'il écoute. */
    private function viderEditeur(string $nom): void
    {
        $this->js("document.dispatchEvent(new CustomEvent('bp:markdown-editor:set-content', { detail: { name: '".$nom."', markdown: '' } }))");
    }

    /** Un éditeur injecté après le chargement (réponse) s'initialise à la demande. */
    private function ouvrirEditeur(string $conteneur): void
    {
        $this->js("setTimeout(() => { document.dispatchEvent(new CustomEvent('bp:markdown-editor:init')); document.querySelector('".$conteneur." [data-tiptap-container]')?._tiptapEditor?.commands.focus(); }, 80)");
    }

    /**
     * @return Collection<int, BlogComment>
     */
    private function fil(BlogPost $post): Collection
    {
        return BlogComment::query()
            ->where('blog_post_id', $post->id)
            ->whereNull('parent_id')
            ->where('is_approved', true)
            ->with([
                'user',
                'files',
                // Les reponses en ordre CHRONOLOGIQUE : un fil se lit du plus
                // ancien au plus recent. La relation `replies()` du modele est
                // en `latest()` et sert ailleurs — on ordonne ici plutot que
                // de la retourner pour tout le monde.
                'replies' => fn ($q) => $q->where('is_approved', true)->oldest()->with(['user', 'files']),
            ])
            ->latest()
            ->get();
    }

    public function render()
    {
        $post = $this->post();
        $commentaires = $this->fil($post);

        return view('livewire.blog-comments', [
            'post' => $post,
            'commentaires' => $commentaires,
            // TASK-1942 C4 — le menu `@` des deux éditeurs.
            'menuMentions' => $this->menuDesMentions($post, null),
            'menuMentionsReponse' => $this->replyTo !== null ? $this->menuDesMentions($post, $this->replyTo) : null,
            // TASK-1950 C13 — la modification : son menu `@` et la place pour de nouveaux fichiers.
            'menuMentionsModif' => $this->modifierId !== null
                ? $this->menuDesMentions($post, (string) BlogComment::query()->whereKey($this->modifierId)->value('parent_id') ?: null)
                : null,
            'placeModif' => $this->placePourLaModification(),
            'total' => $commentaires->count() + $commentaires->sum(fn ($c) => $c->replies->count()),
        ]);
    }
}
