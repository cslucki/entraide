<?php

namespace App\Livewire;

use App\Models\EntraideComment;
use App\Models\EntraideCommentFile;
use App\Models\Organization;
use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Comments\CommentMentionNotifier;
use App\Support\Comments\CommentMentions;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmissionConflict;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Ramsey\Uuid\Uuid;

/**
 * TASK-1786 — « Commentaires et suggestions » sous une proposition de service ou
 * une demande d'aide.
 *
 * Un composant Livewire et non un POST plein cadre, pour la raison deja retenue
 * en T1697 : un rechargement complet ramene le lecteur en haut de la fiche, et
 * `wire:poll` fait voir a B le commentaire que A vient d'ecrire.
 *
 * ## UN composant pour les DEUX types d'annonce
 *
 * Le CDC demande « un seul mecanisme d'emission commun aux deux types ». Le type
 * voyage donc en propriete, et tout le reste est commun. Deux composants jumeaux
 * auraient diverge au premier correctif.
 *
 * ## Les deux proprietes sont VERROUILLEES, et c'est la garde principale
 *
 * `#[Locked]` sur `annonceId` **et** sur `annonceType`. Sans le verrou, le client
 * reecrit la propriete et commente l'annonce d'une AUTRE Organization depuis un
 * composant monte sur la sienne. Et verrouiller l'identifiant seul ne suffirait
 * pas : `commentable_type` entre dans l'identite de la cible, donc le laisser
 * libre permettrait de viser une `ServiceRequest` portant le meme UUID qu'un
 * `Service` — improbable, mais ce n'est pas a l'improbable qu'on confie une
 * frontiere de tenant.
 *
 * ## Les gardes sont refaites a CHAQUE geste
 *
 * Une requete Livewire est une requete HTTP a part entiere : elle ne rejoue NI
 * le `abort(404)` de `ServiceController::show()`, NI celui de
 * `RequestController::show()`. `annonce()` les reproduit donc, et il est appele
 * par chaque action — jamais une seule fois au montage.
 *
 * ## Lecture et ECRITURE n'ont pas la meme regle, et c'est demande
 *
 * Le CDC §4 exige de « definir explicitement si les commentaires restent
 * consultables en lecture seule » sur une annonce fermee. Reponse :
 *
 *  - la LECTURE suit l'annonce, sans rien ajouter. `ServiceController::show()`
 *    rend deja 404 a quiconque n'est pas le proprietaire d'un service non
 *    `active` ; `RequestController::show()` ne controle aucun statut, donc une
 *    demande clôturee reste visible, et ses commentaires avec elle ;
 *  - l'ECRITURE est refusee sur une annonce qui n'accepte plus rien. Suggerer
 *    une amelioration a une annonce clôturee n'a pas d'objet, et un commentaire
 *    n'engage personne — le CDC le rappelle.
 *
 * Les statuts admis viennent des contraintes CHECK de PostgreSQL, pas d'une
 * lecture des donnees : `services` ∈ {active, paused, deleted},
 * `service_requests` ∈ {open, in_progress, closed}. Une demande `in_progress`
 * reste commentable — un echange en cours est precisement un moment ou une
 * precision sert.
 *
 * ## L'ecriture precede l'emission, et une emission ratee ne defait rien
 *
 * Le commentaire est commis AVANT que la notification soit emise (CDC §5). Un
 * `NotificationEmissionConflict` signifie que l'auteur a DEJA ete prevenu de ce
 * commentaire : c'est un rejeu, pas une anomalie. Tout autre echec est
 * journalise et le commentaire reste. L'inverse — perdre le commentaire parce
 * qu'un courriel n'est pas parti — serait absurde.
 */
class EntraideComments extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $annonceId;

    #[Locked]
    public string $annonceType;

    public string $content = '';

    /**
     * TASK-1934 C4.d, puis TASK-1935 P14 (demande Cyril, 05/12) — les fichiers
     * joints au commentaire, et ceux de la reponse : PLUSIEURS, images ou non.
     *
     * Les trois boutons de la vue (« Photo », « Prendre photo », « Fichiers »)
     * ecrivent dans la MEME liste : Livewire AJOUTE chaque selection a la
     * precedente (`_finishUpload`, `$append`). `updatedPieces()` trie ensuite.
     *
     * @var array<int, TemporaryUploadedFile>
     */
    public array $pieces = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $piecesReponse = [];

    /**
     * Le message de confirmation du CDC §2, et l'identifiant du commentaire
     * qu'on vient d'ecrire pour « revenir sur le commentaire publie ».
     *
     * Une propriete et non un `session()->flash()` : avec `wire:poll`, le flash
     * serait consomme par le premier rafraichissement et le message
     * disparaitrait sans que personne l'ait lu.
     */
    public string $confirmation = '';

    public ?string $dernierPublie = null;

    /** TASK-1934 C4 — le commentaire racine auquel on repond, et le texte de la reponse. */
    public ?string $repondreA = null;

    public string $reponse = '';

    /** TASK-1934 C4.b — le commentaire en cours de modification, et son nouveau texte. */
    public ?string $modifierId = null;

    public string $modifierTexte = '';

    /**
     * TASK-1935 P15 (demande Cyril, 05/12) — les fichiers du commentaire en
     * cours de modification que l'auteur a retires. Rien ne part avant
     * « Enregistrer » : « Annuler » les rend tous.
     *
     * @var array<int, string>
     */
    public array $fichiersARetirer = [];

    /**
     * TASK-1935 P19 (demande Cyril, 05/12) — les fichiers AJOUTES pendant la
     * modification (memes trois boutons qu'a la publication). Le plafond porte
     * sur le total : fichiers gardes + fichiers ajoutes.
     *
     * @var array<int, TemporaryUploadedFile>
     */
    public array $piecesModif = [];

    /** Tentatives d'ecriture par minute et par membre. */
    public const ECRITURES_PAR_MINUTE = 10;

    public function mount(Service|ServiceRequest $annonce): void
    {
        $this->annonceId = (string) $annonce->getKey();
        $this->annonceType = $annonce->getMorphClass();
    }

    /**
     * L'annonce, re-resolue et re-gardee a chaque appel.
     *
     * `withoutGlobalScopes()` puis frontiere reposee A LA MAIN, plutot que de
     * s'appuyer sur `BelongsToOrganizationScope` : cette portee echoue FERME
     * quand `current_organization` n'est pas liee, et un 404 dont la cause est
     * un contexte manquant ne se distingue pas d'un 404 legitime. Une frontiere
     * qu'on ecrit se relit ; une frontiere implicite se devine.
     */
    private function annonce(): Service|ServiceRequest
    {
        $organization = currentOrganization();

        abort_if($organization === null, 404);
        abort_unless(in_array($this->annonceType, EntraideComment::TYPES_COMMENTABLES, true), 404);

        /** @var class-string<Service|ServiceRequest> $classe */
        $classe = $this->annonceType;

        // Portee d'Organization retiree NOMMEMENT, jamais en bloc :
        // `withoutGlobalScopes()` retire AUSSI `SoftDeletingScope`, et une
        // annonce supprimee redeviendrait commentable.
        $annonce = $classe::query()
            ->withoutGlobalScope(BelongsToOrganizationScope::class)
            ->whereKey($this->annonceId)
            ->first();

        abort_if($annonce === null, 404);
        abort_if((string) $annonce->organization_id !== (string) $organization->id, 404);

        // Les MEMES refus que les deux controleurs `show()`, reproduits parce
        // qu'une requete Livewire ne les traverse pas.
        abort_if($annonce->user?->banned_at !== null, 404);

        if ($annonce instanceof Service
            && $annonce->status !== 'active'
            && (string) auth()->id() !== (string) $annonce->user_id) {
            abort(404);
        }

        return $annonce;
    }

    /** L'annonce accepte-t-elle encore des commentaires ? */
    private function ouverteAuxCommentaires(Service|ServiceRequest $annonce): bool
    {
        return $annonce instanceof Service
            ? $annonce->status === 'active'
            : in_array($annonce->status, ['open', 'in_progress'], true);
    }

    public function addComment(): void
    {
        abort_unless(auth()->check(), 403);

        $annonce = $this->annonce();

        // Une annonce fermee se lit, ne s'ecrit plus. Le formulaire est deja
        // masque dans la vue ; ceci est la garde SERVEUR, la seule qui compte.
        abort_unless($this->ouverteAuxCommentaires($annonce), 403);

        $this->validate([
            'content' => 'required|string|max:'.EntraideComment::CONTENU_MAX,
            ...$this->reglesDesPieces('pieces'),
        ]);

        // TASK-1942 C3 — les mentions `@Prénom Nom` (5 au plus), avant tout envoi.
        $mentionnes = $this->mentionnes($annonce, $this->content, null, 'content');

        if ($mentionnes === null) {
            return;
        }

        // CDC §4, limitation de frequence. Bornee au MEMBRE et non a l'annonce :
        // c'est la personne qu'on limite, pas la page.
        $cle = 'entraide-comment:'.auth()->id();

        if (RateLimiter::tooManyAttempts($cle, self::ECRITURES_PAR_MINUTE)) {
            $this->addError('content', __('entraide.commentaires.trop_rapide', [
                'secondes' => RateLimiter::availableIn($cle),
            ]));

            return;
        }

        RateLimiter::hit($cle, 60);

        $commentaire = $this->creer($annonce, $this->content, null, $this->pieces);
        app(CommentMentionNotifier::class)->notifier($commentaire, $mentionnes, auth()->user());

        $this->content = '';
        $this->pieces = [];
        $this->viderEditeur('entraide-comment-content');
        $this->confirmation = __('entraide.commentaires.publie');
        $this->dernierPublie = (string) $commentaire->id;

        $this->dispatch('entraide-comment-added', id: (string) $commentaire->id);
    }

    /**
     * TASK-1934 C4 — ouvrir le champ de reponse sous un commentaire. Une
     * reponse a une reponse se range sous le meme commentaire RACINE : le fil
     * n'a qu'un niveau.
     */
    public function startReply(string $commentId): void
    {
        abort_unless(auth()->check(), 403);

        $annonce = $this->annonce();
        abort_unless($this->ouverteAuxCommentaires($annonce), 403);

        $this->repondreA = (string) $this->racinePour($annonce, $commentId)->id;
        $this->reponse = '';
        $this->piecesReponse = [];
        $this->resetErrorBag(['reponse', 'piecesReponse']);
        $this->ouvrirEditeur('[data-entraide-reply-compose]');
    }

    /**
     * TASK-1934 C4.b — modifier SON commentaire. TASK-1935 P18 : a tout moment
     * (plus de verrou « email deja parti »), sans renvoyer d'email. Auteur seulement :
     * un SuperAdmin modere en supprimant, il ne reecrit pas la parole d'autrui.
     */
    public function startEdit(string $commentId): void
    {
        $commentaire = $this->commentaireModifiable($commentId);

        $this->modifierId = (string) $commentaire->id;
        $this->modifierTexte = (string) $commentaire->content;
        $this->fichiersARetirer = [];
        $this->piecesModif = [];
        $this->resetErrorBag(['modifierTexte', 'piecesModif']);
        $this->ouvrirEditeur('[data-entraide-comment-edit-form]');
    }

    public function cancelEdit(): void
    {
        $this->modifierId = null;
        $this->modifierTexte = '';
        $this->fichiersARetirer = [];
        $this->piecesModif = [];
        $this->resetErrorBag(['modifierTexte', 'piecesModif']);
    }

    /**
     * TASK-1935 P19 — combien de fichiers le commentaire en cours de
     * modification peut encore recevoir : le plafond moins ceux qu'il garde.
     */
    private function placePourLaModification(): int
    {
        if ($this->modifierId === null) {
            return 0;
        }

        $gardes = EntraideCommentFile::query()
            ->where('entraide_comment_id', $this->modifierId)
            ->whereNotIn('id', $this->fichiersARetirer)
            ->count();

        return max(0, EntraideCommentFile::FICHIERS_MAX - $gardes);
    }

    public function updatedPiecesModif(): void
    {
        abort_if($this->modifierId === null, 422);
        $this->commentaireModifiable($this->modifierId);

        $this->trierLesPieces('piecesModif', $this->placePourLaModification());
    }

    /**
     * TASK-1935 P15 — retirer un fichier du commentaire en cours de
     * modification. Seulement un fichier de CE commentaire, que son auteur
     * peut encore modifier (`commentaireModifiable` : 404 / 403 sinon).
     */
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
            'modifierTexte' => 'required|string|max:'.EntraideComment::CONTENU_MAX,
            'piecesModif' => ['array', 'max:'.$this->placePourLaModification()],
            'piecesModif.*' => self::regleDUnePiece(),
        ]);

        // TASK-1942 C3 — une mention AJOUTÉE en modification prévient la personne ;
        // celles déjà prévenues pour ce commentaire ne le sont pas une seconde
        // fois (identifiant d'événement déterministe du notificateur).
        $mentionnes = $this->mentionnes($this->annonce(), $this->modifierTexte, $commentaire->parent_id !== null ? (string) $commentaire->parent_id : null, 'modifierTexte');

        if ($mentionnes === null) {
            return;
        }

        // TASK-1935 P15 — les fichiers retires partent avec l'enregistrement : les
        // lignes dans la meme transaction que le texte, le disque APRES (un
        // fichier efface du disque pour une ecriture annulee serait perdu).
        $chemins = DB::transaction(function () use ($commentaire): array {
            $commentaire->forceFill(['content' => $this->modifierTexte, 'edited_at' => now()])->save();

            $retires = $commentaire->files()->whereKey($this->fichiersARetirer)->get();
            $commentaire->files()->whereKey($retires->modelKeys())->delete();

            // TASK-1935 P19 — les fichiers ajoutes, sous l'Organization du commentaire.
            foreach ($this->piecesModif as $fichier) {
                $commentaire->files()->create([
                    'organization_id' => $commentaire->organization_id,
                    'path' => $fichier->store(EntraideCommentFile::DOSSIER, 'public'),
                    'original_name' => $fichier->getClientOriginalName(),
                    'mime_type' => $fichier->getMimeType(),
                    'size' => (int) $fichier->getSize(),
                ]);
            }

            return $retires->pluck('path')->all();
        });

        if ($chemins !== []) {
            Storage::disk('public')->delete($chemins);
        }

        app(CommentMentionNotifier::class)->notifier($commentaire, $mentionnes, auth()->user());

        $this->modifierId = null;
        $this->modifierTexte = '';
        $this->fichiersARetirer = [];
        $this->piecesModif = [];
        $this->confirmation = __('entraide.commentaires.modifiee');
        $this->dernierPublie = (string) $commentaire->id;

        $this->dispatch('entraide-comment-added', id: (string) $commentaire->id);
    }

    /**
     * Le commentaire de l'auteur connecte, sur CETTE annonce. 404 si ce n'est
     * pas le sien ; 403 si l'annonce ne prend plus de commentaires.
     */
    private function commentaireModifiable(string $commentId): EntraideComment
    {
        abort_unless(auth()->check(), 403);

        $annonce = $this->annonce();
        abort_unless($this->ouverteAuxCommentaires($annonce), 403);

        $commentaire = EntraideComment::query()
            ->whereKey($commentId)
            ->where('organization_id', $annonce->organization_id)
            ->where('commentable_type', $annonce->getMorphClass())
            ->where('commentable_id', $annonce->getKey())
            ->where('is_approved', true)
            ->where('user_id', auth()->id())
            ->first();

        abort_if($commentaire === null, 404);

        // TASK-1935 P18 (demande Cyril, 05/12) — plus de verrou « email deja parti » : l'auteur
        // modifie son commentaire quand il veut, et la modification ne renvoie AUCUN email
        // (`saveEdit()` n'emet rien).

        return $commentaire;
    }

    /** TASK-1935 P14 — une selection vient de s'ajouter : on trie la liste. */
    public function updatedPieces(): void
    {
        $this->trierLesPieces('pieces');
    }

    public function updatedPiecesReponse(): void
    {
        $this->trierLesPieces('piecesReponse');
    }

    /**
     * TASK-1935 P14 — un fichier refuse (type, poids) n'entre pas dans la
     * liste, et on le NOMME : avec plusieurs fichiers, « un fichier est
     * refuse » ne dit pas lequel. Au-dela du plafond, les premiers sont gardes.
     * Meme idiome que `ImagesMultiples` (Messagerie).
     */
    private function trierLesPieces(string $propriete, int $max = EntraideCommentFile::FICHIERS_MAX): void
    {
        $refuses = [];
        $gardes = [];

        foreach ((array) $this->{$propriete} as $fichier) {
            if (! $fichier instanceof TemporaryUploadedFile) {
                continue;
            }

            if (validator(['piece' => $fichier], ['piece' => self::regleDUnePiece()])->fails()) {
                $refuses[] = $fichier->getClientOriginalName();

                continue;
            }

            $gardes[] = $fichier;
        }

        $this->resetErrorBag($propriete);

        if ($refuses !== []) {
            $this->addError($propriete, trans_choice('entraide.commentaires.fichiers_refuses', count($refuses), ['noms' => implode(', ', $refuses)]));
        }

        if (count($gardes) > $max) {
            $gardes = array_slice($gardes, 0, $max);
            $this->addError($propriete, __('entraide.commentaires.fichiers_max', ['max' => EntraideCommentFile::FICHIERS_MAX]));
        }

        $this->{$propriete} = $gardes;
    }

    /** @return array<int, string> la regle d'UN fichier joint */
    private static function regleDUnePiece(): array
    {
        return ['file', 'mimes:'.EntraideCommentFile::MIMES, 'max:'.EntraideCommentFile::TAILLE_MAX_KO];
    }

    /**
     * Revalidation serveur a la publication : la liste a deja ete triee a la
     * selection, ceci est la garde qui compte.
     *
     * @return array<string, mixed>
     */
    private function reglesDesPieces(string $propriete): array
    {
        return [
            $propriete => ['array', 'max:'.EntraideCommentFile::FICHIERS_MAX],
            $propriete.'.*' => self::regleDUnePiece(),
        ];
    }

    /**
     * TASK-1934 C4.d — retirer un fichier choisi avant l'envoi. TASK-1935 P14 :
     * vise par le nom de son fichier TEMPORAIRE, pas par son rang — deux clics
     * rapides sur deux « × » retireraient sinon le mauvais (le rang du second
     * a change entre-temps).
     */
    public function retirerPiece(string $propriete, string $fichierTemporaire): void
    {
        abort_unless(in_array($propriete, ['pieces', 'piecesReponse', 'piecesModif'], true), 404);

        $this->{$propriete} = array_values(array_filter(
            $this->{$propriete},
            fn ($fichier) => ! $fichier instanceof TemporaryUploadedFile || $fichier->getFilename() !== $fichierTemporaire,
        ));
        $this->resetErrorBag($propriete);
    }

    public function cancelReply(): void
    {
        $this->repondreA = null;
        $this->reponse = '';
        $this->piecesReponse = [];
        $this->resetErrorBag(['reponse', 'piecesReponse']);
    }

    public function addReply(): void
    {
        abort_unless(auth()->check(), 403);

        $annonce = $this->annonce();
        abort_unless($this->ouverteAuxCommentaires($annonce), 403);
        abort_if($this->repondreA === null, 422);

        $racine = $this->racinePour($annonce, $this->repondreA);

        $this->validate([
            'reponse' => 'required|string|max:'.EntraideComment::CONTENU_MAX,
            ...$this->reglesDesPieces('piecesReponse'),
        ]);

        // TASK-1942 C3 — l'auteur du commentaire auquel on répond est prévenu
        // par « réponse à ton commentaire » : il ne peut pas être mentionné.
        $mentionnes = $this->mentionnes($annonce, $this->reponse, (string) $racine->id, 'reponse');

        if ($mentionnes === null) {
            return;
        }

        $cle = 'entraide-comment:'.auth()->id();

        if (RateLimiter::tooManyAttempts($cle, self::ECRITURES_PAR_MINUTE)) {
            $this->addError('reponse', __('entraide.commentaires.trop_rapide', ['secondes' => RateLimiter::availableIn($cle)]));

            return;
        }

        RateLimiter::hit($cle, 60);

        $commentaire = $this->creer($annonce, $this->reponse, (string) $racine->id, $this->piecesReponse);
        app(CommentMentionNotifier::class)->notifier($commentaire, $mentionnes, auth()->user());

        $this->reponse = '';
        $this->piecesReponse = [];
        $this->repondreA = null;
        $this->confirmation = __('entraide.commentaires.reponse_publiee');
        $this->dernierPublie = (string) $commentaire->id;

        $this->dispatch('entraide-comment-added', id: (string) $commentaire->id);
    }

    /**
     * Le commentaire RACINE d'un commentaire de CETTE annonce (frontiere de
     * tenant reposee) : lui-meme s'il est de premier niveau, son parent sinon.
     */
    private function racinePour(Service|ServiceRequest $annonce, string $commentId): EntraideComment
    {
        $commentaire = EntraideComment::query()
            ->whereKey($commentId)
            ->where('organization_id', $annonce->organization_id)
            ->where('commentable_type', $annonce->getMorphClass())
            ->where('commentable_id', $annonce->getKey())
            ->where('is_approved', true)
            ->first();

        abort_if($commentaire === null, 404);

        if ($commentaire->parent_id === null) {
            return $commentaire;
        }

        $racine = EntraideComment::query()->whereKey($commentaire->parent_id)->first();
        abort_if($racine === null, 404);

        return $racine;
    }

    public function deleteComment(string $commentId): void
    {
        abort_unless(auth()->check(), 403);

        $annonce = $this->annonce();

        $commentaire = EntraideComment::query()
            ->whereKey($commentId)
            ->where('organization_id', $annonce->organization_id)
            ->where('commentable_type', $annonce->getMorphClass())
            ->where('commentable_id', $annonce->getKey())
            ->first();

        abort_if($commentaire === null, 404);

        $estAuteur = (string) auth()->id() === (string) $commentaire->user_id;
        $estAdmin = (bool) auth()->user()->is_admin;

        abort_unless($estAuteur || $estAdmin, 403);

        // La MODERATION se distingue du retrait par l'auteur. Sans cette trace,
        // `deleted_at` seul ne dirait pas lequel des deux gestes a eu lieu — et
        // c'est la question qu'on se pose apres coup.
        if (! $estAuteur && $estAdmin) {
            $commentaire->forceFill([
                'moderated_by' => auth()->id(),
                'moderated_at' => now(),
            ])->saveQuietly();
        }

        // Supprime le COMMENTAIRE, jamais l'annonce (CDC §4). `SoftDeletes` :
        // la ligne reste, elle cesse d'etre rendue.
        // TASK-1934 C4 — supprimer un commentaire racine retire aussi ses reponses.
        if ($commentaire->parent_id === null) {
            EntraideComment::query()->where('parent_id', $commentaire->id)->delete();
        }

        $commentaire->delete();

        // Une confirmation qui survivrait a la suppression mentirait.
        if ($this->dernierPublie === (string) $commentaire->id) {
            $this->confirmation = '';
            $this->dernierPublie = null;
        }

        $this->dispatch('entraide-comment-removed');
    }

    /**
     * Ecrit le commentaire, puis previent l'auteur.
     *
     * L'ordre est le contrat du CDC §5 : « le commentaire doit etre enregistre
     * avant l'emission de sa notification ». La transaction ne couvre QUE
     * l'ecriture — envelopper l'emission dedans ferait qu'un echec de courriel
     * annulerait un commentaire valide, et qu'une notification serait emise pour
     * une ecriture encore annulable.
     */
    /** @param  array<int, TemporaryUploadedFile>  $fichiers */
    private function creer(Service|ServiceRequest $annonce, string $contenu, ?string $parentId, array $fichiers = []): EntraideComment
    {
        $commentaire = DB::transaction(function () use ($annonce, $contenu, $parentId, $fichiers) {
            $commentaire = EntraideComment::create([
                // L'Organization vient de l'ANNONCE, jamais du contexte de requete.
                'organization_id' => $annonce->organization_id,
                'commentable_type' => $annonce->getMorphClass(),
                'commentable_id' => $annonce->getKey(),
                'user_id' => auth()->id(),
                'parent_id' => $parentId,
                'content' => $contenu,
                'is_approved' => true,
            ]);

            // TASK-1934 C4.d — les fichiers joints, ranges sous l'Organization de
            // l'ANNONCE, dans la meme transaction que le commentaire.
            foreach ($fichiers as $fichier) {
                $commentaire->files()->create([
                    'organization_id' => $annonce->organization_id,
                    'path' => $fichier->store(EntraideCommentFile::DOSSIER, 'public'),
                    'original_name' => $fichier->getClientOriginalName(),
                    'mime_type' => $fichier->getMimeType(),
                    'size' => (int) $fichier->getSize(),
                ]);
            }

            return $commentaire;
        });

        $this->prevenirLAuteur($annonce, $commentaire);
        $this->prevenirLAuteurDuCommentaire($annonce, $commentaire);

        return $commentaire;
    }

    /**
     * Le destinataire est l'auteur de l'annonce, et LUI SEUL.
     *
     * Le CDC le dit en creux par une liste de qui ne doit PAS etre prevenu :
     * l'auteur de son propre commentaire, tous les membres de l'Organization,
     * les participants d'une Boucle. Il n'y a donc aucune diffusion ici — un
     * seul `emit()`, un seul destinataire.
     *
     * Trois raisons de ne RIEN emettre, et aucune n'est une erreur :
     *
     *  - on commente sa propre annonce : se notifier soi-meme est du bruit ;
     *  - l'auteur n'existe plus ;
     *  - l'auteur a quitte l'Organization. Les invariants refusent un
     *    destinataire hors tenant, et le docblock de `NotificationEmitter` exige
     *    que le PRODUCTEUR resolve l'appartenance AVANT d'appeler.
     */
    private function prevenirLAuteur(Service|ServiceRequest $annonce, EntraideComment $commentaire): void
    {
        if ((string) $annonce->user_id === (string) auth()->id()) {
            return;
        }

        // TASK-1934 C4.c — l'auteur de l'annonce, s'il est aussi l'auteur du
        // commentaire auquel on repond, recoit le message « reponse a votre
        // commentaire » (`prevenirLAuteurDuCommentaire`) : un seul email.
        if ($commentaire->parent_id !== null
            && (string) EntraideComment::query()->whereKey($commentaire->parent_id)->value('user_id') === (string) $annonce->user_id) {
            return;
        }

        $auteur = User::find($annonce->user_id);

        if ($auteur === null
            || (string) $auteur->organization_id !== (string) $annonce->organization_id) {
            return;
        }

        $acteur = auth()->user();

        try {
            app(NotificationEmitter::class)->emit(
                notificationKey: NotificationCatalogue::ENTRAIDE_COMMENT_CREATED,
                organization: (string) $annonce->organization_id,
                recipient: $auteur,
                eventId: $this->identifiantEvenement($commentaire),
                objectType: NotificationCatalogue::objectTypeFor(NotificationCatalogue::ENTRAIDE_COMMENT_CREATED),
                objectId: (string) $commentaire->id,
                actor: $acteur !== null && (string) $acteur->organization_id === (string) $annonce->organization_id ? $acteur : null,
            );
        } catch (NotificationEmissionConflict) {
            // L'auteur a deja ete prevenu de CE commentaire. Un rejeu n'est pas
            // une anomalie.
        } catch (\Throwable $echec) {
            Log::warning('TASK-1786 notification de commentaire d entraide non emise', [
                'entraide_comment_id' => $commentaire->id,
                'commentable_type' => $commentaire->commentable_type,
                'commentable_id' => $commentaire->commentable_id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }

    /**
     * TASK-1934 C4.c — une REPONSE previent aussi l'auteur du commentaire
     * auquel elle repond (l'aidant quand l'aide repond, et inversement), avec
     * le gabarit « Reponse a votre commentaire ». Memes garde-fous que
     * `prevenirLAuteur()` : personne ne se previent soi-meme, et le destinataire
     * doit etre de l'Organization. Quand l'auteur de l'annonce est aussi l'auteur
     * du commentaire, il n'y a qu'un seul message (celui-ci, le plus precis).
     */
    private function prevenirLAuteurDuCommentaire(Service|ServiceRequest $annonce, EntraideComment $reponse): void
    {
        if ($reponse->parent_id === null) {
            return;
        }

        $parent = EntraideComment::query()->whereKey($reponse->parent_id)->first();
        $destinataire = $parent?->user_id ? User::find($parent->user_id) : null;

        if ($destinataire === null
            || (string) $destinataire->id === (string) auth()->id()
            || (string) $destinataire->organization_id !== (string) $annonce->organization_id) {
            return;
        }

        $acteur = auth()->user();

        try {
            app(NotificationEmitter::class)->emit(
                notificationKey: NotificationCatalogue::ENTRAIDE_COMMENT_CREATED,
                organization: (string) $annonce->organization_id,
                recipient: $destinataire,
                eventId: $this->identifiantEvenement($reponse, (string) $destinataire->id),
                objectType: NotificationCatalogue::objectTypeFor(NotificationCatalogue::ENTRAIDE_COMMENT_CREATED),
                objectId: (string) $reponse->id,
                actor: $acteur !== null && (string) $acteur->organization_id === (string) $annonce->organization_id ? $acteur : null,
            );
        } catch (NotificationEmissionConflict) {
            // Deja prevenu de CETTE reponse : un rejeu, pas une anomalie.
        } catch (\Throwable $echec) {
            Log::warning('TASK-1934 notification de reponse a un commentaire d entraide non emise', [
                'entraide_comment_id' => $reponse->id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }

    /**
     * TASK-1942 C3 — les personnes qu'on ne peut pas mentionner : l'auteur de
     * l'annonce et, pour une réponse, l'auteur du commentaire racine — tous deux
     * déjà prévenus par « a commenté » / « a répondu ».
     *
     * @return list<string|null>
     */
    private function exclusDesMentions(Service|ServiceRequest $annonce, ?string $parentId): array
    {
        $parent = $parentId !== null ? EntraideComment::query()->whereKey($parentId)->value('user_id') : null;

        return [(string) $annonce->user_id, $parent !== null ? (string) $parent : null];
    }

    /**
     * Les ids des personnes mentionnées, ou `null` après avoir posé l'erreur
     * (plus de 5 personnes) sur le champ.
     *
     * @return list<string>|null
     */
    private function mentionnes(Service|ServiceRequest $annonce, string $contenu, ?string $parentId, string $champ): ?array
    {
        $organisation = Organization::query()->whereKey($annonce->organization_id)->first();

        if ($organisation === null) {
            return [];
        }

        $analyse = app(CommentMentions::class)->analyser($contenu, $organisation, auth()->user(), $this->exclusDesMentions($annonce, $parentId));

        if ($analyse['erreur'] !== null) {
            $this->addError($champ, $analyse['erreur']);

            return null;
        }

        return $analyse['personnes'];
    }

    /** La configuration du menu `@` d'un éditeur (null hors connexion). */
    private function menuDesMentions(Service|ServiceRequest $annonce, ?string $parentId): ?array
    {
        $organisation = Organization::query()->whereKey($annonce->organization_id)->first();

        if (! auth()->check() || $organisation === null) {
            return null;
        }

        return app(CommentMentions::class)->configurationDuMenu($organisation, auth()->user(), $this->exclusDesMentions($annonce, $parentId));
    }

    /**
     * TASK-1934 C4.d — l'editeur TipTap est dans un conteneur `wire:ignore` :
     * Livewire ne repeint pas son contenu. Apres un envoi reussi, on le vide
     * par l'evenement que l'editeur ecoute.
     */
    private function viderEditeur(string $nom): void
    {
        $this->js("document.dispatchEvent(new CustomEvent('bp:markdown-editor:set-content', { detail: { name: '".$nom."', markdown: '' } }))");
    }

    /**
     * TASK-1934 C4.d — un editeur injecte APRES le chargement (champ de reponse,
     * de modification) s'initialise a la demande, puis prend le focus.
     */
    private function ouvrirEditeur(string $conteneur): void
    {
        $this->js("setTimeout(() => { document.dispatchEvent(new CustomEvent('bp:markdown-editor:init')); document.querySelector('".$conteneur." [data-tiptap-container]')?._tiptapEditor?.commands.focus(); }, 80)");
    }

    /**
     * L'identite de l'EVENEMENT, derivee de la cle et du commentaire.
     *
     * `uuid5` DETERMINISTE, meme idiome que `BlogComments` : rejouer le meme
     * producteur sur le meme fait **constate** la premiere notification au lieu
     * d'en creer une seconde. Un `Str::uuid()` frais aurait duplique a chaque
     * rejeu — c'est exactement ce que le point 18 du CDC interdit.
     *
     * La cle entre dans le nom, donc un second type de notification sur le meme
     * commentaire aurait un identifiant DIFFERENT : le contrat de
     * `NotificationEmitter` l'exige explicitement.
     */
    private function identifiantEvenement(EntraideComment $commentaire, ?string $destinataireId = null): string
    {
        // TASK-1934 C4.c — le destinataire entre dans le nom quand ce n'est pas
        // l'auteur de l'annonce : un meme commentaire peut prevenir deux
        // personnes, chacune avec SON evenement. Sans destinataire, l'identifiant
        // reste celui d'avant (rejeu idempotent).
        return (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'bouclepro:notification:'.NotificationCatalogue::ENTRAIDE_COMMENT_CREATED.':'.$commentaire->id.($destinataireId !== null ? ':'.$destinataireId : ''),
        );
    }

    /** @return Collection<int, EntraideComment> */
    private function fil(Service|ServiceRequest $annonce): Collection
    {
        return EntraideComment::query()
            ->pourAnnonce($annonce)
            ->whereNull('parent_id')
            ->with(['user', 'files', 'replies.user', 'replies.files'])
            ->get();
    }

    /**
     * @param  Collection<int, EntraideComment>  $racines
     * @return array<string, true>
     */
    private function modifiablesParMoi(Collection $racines): array
    {
        $miens = $racines->flatMap(fn (EntraideComment $c) => collect([$c])->concat($c->replies))
            ->filter(fn (EntraideComment $c) => (string) $c->user_id === (string) auth()->id())
            ->pluck('id')->map(fn ($id) => (string) $id)->all();

        // TASK-1935 P18 — tous les miens, que l'email soit parti ou non.
        return collect($miens)->mapWithKeys(fn (string $id) => [$id => true])->all();
    }

    public function render()
    {
        $annonce = $this->annonce();
        $commentaires = $this->fil($annonce);

        return view('livewire.entraide-comments', [
            'annonce' => $annonce,
            'estDemande' => $annonce instanceof ServiceRequest,
            'ouverte' => $this->ouverteAuxCommentaires($annonce),
            // TASK-1934 C4.b / TASK-1935 P18 — mes commentaires : ceux que je peux modifier.
            'modifiables' => $this->modifiablesParMoi($commentaires),
            // TASK-1935 P19 — ce que le commentaire en cours de modification peut encore recevoir.
            'placeModif' => $this->placePourLaModification(),
            'commentaires' => $commentaires,
            // TASK-1942 C3 — le menu `@` de chaque éditeur : nouveau commentaire,
            // réponse (sans l'auteur du commentaire racine), modification.
            'menuMentions' => $this->menuDesMentions($annonce, null),
            'menuMentionsReponse' => $this->repondreA !== null ? $this->menuDesMentions($annonce, $this->repondreA) : null,
            'menuMentionsModif' => $this->modifierId !== null
                ? $this->menuDesMentions($annonce, (string) EntraideComment::query()->whereKey($this->modifierId)->value('parent_id') ?: null)
                : null,
            // Le total compte les reponses aussi : ce sont des commentaires.
            'total' => $commentaires->count() + $commentaires->sum(fn (EntraideComment $c) => $c->replies->count()),
        ]);
    }
}
