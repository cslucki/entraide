<?php

namespace App\Livewire;

use App\Ai\MultiAssistant\AssistantOutcome;
use App\Ai\ProviderResolver;
use App\Livewire\Concerns\ImagesMultiples;
use App\Livewire\Concerns\ModifieDansLeComposer;
use App\Models\BlogPost;
use App\Models\DerivedKnowledgeNote;
use App\Models\Dossier;
use App\Models\DossierFile;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopJournalEntry;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\LoopPermissionSetting;
use App\Models\LoopRoadmapItem;
use App\Models\LoopWatchItem;
use App\Models\Reaction;
use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Ai\LoopKnowledgeAnswerService;
use App\Services\Ai\LoopMultiAiOrchestrator;
use App\Services\Ai\LoopPluginAiModels;
use App\Services\ChatLoop\AiResponseExplanationService;
use App\Services\ChatLoop\ChatLoopAiService;
use App\Services\Knowledge\ClaimPatch;
use App\Services\Knowledge\HumanClaimCorrection;
use App\Services\Knowledge\LoopMemoryDigest;
use App\Services\LoopMessageService;
use App\Services\Loops\LoopAiAssistants;
use App\Services\Loops\LoopAnswerCapitalizationService;
use App\Services\Loops\LoopDossierAnswerService;
use App\Services\Loops\LoopEventService;
use App\Services\Loops\LoopLifecycleService;
use App\Services\Loops\LoopMessageForwarder;
use App\Services\Loops\LoopMessageForwardRefused;
use App\Services\Loops\LoopMultiAiPublisher;
use App\Services\Loops\LoopPluginActivation;
use App\Services\Loops\LoopWatchService;
use App\Services\UrlPreviewService;
use App\Support\Ai\AiExecutionPath;
use App\Support\Ai\AiFeatureGate;
use App\Support\Ai\AiTurnLock;
use App\Support\Ai\AiTurnReason;
use App\Support\Ai\LoopAiTurnSignal;
use App\Support\Loops\LoopPermissionResolver;
use App\Support\Loops\LoopRoleRegistry;
use App\Support\Loops\LoopTypeRegistry;
use App\Support\Loops\PostableLoops;
use App\Support\Markdown\TexteBrut;
use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class LoopChat extends Component
{
    use ImagesMultiples;
    use ModifieDansLeComposer;
    use WithFileUploads;

    public Loop $loop;

    public string $body = '';

    /**
     * L'adhésion ACTIVE de ce spectateur, conclue à chaque requête par
     * {@see self::booted()}.
     *
     * `#[Locked]` — REMÉDIATION R2 (audit Codex F5). Livewire applique les
     * mises à jour du client APRÈS `booted()` : une requête portant à la fois
     * `isMember: true` et un appel de méthode écrasait donc la conclusion
     * serveur pour toute la durée de cet appel. Aucune écriture n'en découlait
     * — `AiResponseExplanationService::canView()` et `HumanClaimCorrection`
     * relisent l'adhésion en base — mais la couche d'honnêteté d'affichage,
     * elle, s'ouvrait, et le refus final se présentait comme un conflit de
     * concurrence au lieu d'un refus de droit. Ce verrou ferme l'honnêteté
     * Livewire ; il ne déplace AUCUNE autorité métier vers la vue.
     */
    #[Locked]
    public bool $isMember = false;

    /**
     * TASK-1772 — l'identifiant de la fiche d'annuaire ouverte, ou `null`.
     *
     * `#[Locked]` : elle voyage dans le snapshot, et sans verrou le client
     * pourrait la reecrire directement, sans passer par `ouvrirApercuMembre()`
     * et ses quatre portes. C'est la lecon de `$isMember` deux lignes plus
     * haut — une propriete publique est une ENTREE, pas une conclusion.
     */
    #[Locked]
    public ?string $apercuMembreId = null;

    public ?string $replyToMessageId = null;

    /**
     * TASK-1879 (demande Cyril, 22/11) — les cartes du fil auxquelles on
     * repond comme a un message (`replyTo()` accepte deja tout message de la
     * Boucle ; seule l'action manquait a l'ecran).
     */
    public const TYPES_CARTES_REPONDABLES = [
        'loop_event', 'dossier_file', 'poll_event', 'roadmap_action',
        'watch_item', 'blog_post', 'help_request', 'journal_entry',
    ];

    public ?array $replyingTo = null;

    /**
     * TASK-1308 : le moteur du PROCHAIN tour, choisi independamment du fil
     * de conversation (reply_to_id) — `normal` (message humain, aucun appel
     * IA), `ia` (LLM direct) ou `dossiers` (RAG Loop-scoped). Un reply
     * PRESELECTIONNE ce mode depuis le parent (voir `replyTo()`) mais ne le
     * verrouille jamais : le membre peut toujours le changer avant d'envoyer.
     *
     * TASK-1309 : quatrieme etat `ia_dossiers` — les DEUX moteurs sur le meme
     * message. Ce n'est pas un troisieme bouton : c'est les deux boutons
     * existants actifs en meme temps (voir `toggleComposerEngine()`).
     */
    /**
     * TASK-1619 / SLICE E — l'etat des assistants du tour EN COURS.
     *
     * EPHEMERE, et c'est un arbitrage produit, pas une facilite technique
     * (MASTER, 21/09). Les reponses reussies deviennent des bulles permanentes
     * du fil ; ce qui vit ici est ce que le fil ne doit PAS garder — « Traverse
     * est momentanement indisponible », son bouton « Reessayer », et rien
     * d'autre. Visible du SEUL demandeur, perdu au rechargement.
     *
     * Le fil est lu par tout le cercle et pour toujours. Un incident de trente
     * secondes y resterait des mois, pour des gens qui n'ont pas pose la
     * question.
     *
     * @var array<string, array{status: string, label: string, retryable: bool}>
     */
    public array $multiAiStates = [];

    /**
     * TASK-1622 — le membre a-t-il deja confirme qu'il accepte d'ecraser le
     * texte en cours par la reformulation proposee ?
     *
     * Remis a `false` a chaque nouvelle abstention : une confirmation vaut
     * pour CE geste, jamais pour le suivant.
     */
    public bool $suggestionEcrasementConfirme = false;

    /**
     * La question du tour, conservee pour « Reessayer ». Sans elle, un reessai
     * reposerait une question vide ou obligerait le membre a la retaper.
     */
    public string $multiAiQuestion = '';

    /**
     * Les roles qui RESTENT a lancer pour le tour en cours. (TASK-1621)
     *
     * C'est le decouplage demande par MASTER : `sendMessage()` publie le
     * message humain, remplit cette file et REND LA MAIN. Le membre voit son
     * message tout de suite. Le blade insere alors un `wire:init` qui declenche
     * une SECONDE requete, laquelle lance le premier role, publie sa reponse,
     * et laisse la file plus courte — ce qui insere un nouveau `wire:init`
     * pour le suivant.
     *
     * Precedent du depot : `loop-ai-summary-card.blade.php`, meme mecanisme et
     * meme garde (« une tentative au plus, jamais de boucle »). Ici la garde
     * est la file elle-meme : la cle est CONSOMMEE avant le moindre appel, si
     * bien qu'un `wire:init` qui partirait deux fois ne trouve plus rien.
     *
     * @var list<string>
     */
    public array $pourContreQueue = [];

    /**
     * La bulle QUESTION deja publiee. Un reessai s'y raccroche au lieu d'en
     * publier une seconde : le membre a demande une fois, le fil ne doit pas
     * laisser croire qu'il a demande trois fois.
     */
    public ?string $multiAiQuestionMessageId = null;

    public string $composerMode = 'normal';

    /**
     * Les quatre etats du composeur (TASK-1308 / TASK-1309), et le seul
     * endroit ou cette liste existe.
     *
     * @var list<string>
     */
    /**
     * TASK-1620 — `multi_ai` rejoint les modes du composeur, et c'est la
     * correction de fond.
     *
     * TASK-1619 avait fait des assistants des ACTIONS : cliquer « Demander a
     * Aperio » lisait le composeur et generait AUSSITOT, sans que le message
     * humain ait ete soumis. Le declencheur n'etait donc pas le meme que celui
     * de tous les autres moteurs du composeur, et un membre pouvait voir « 3
     * assistants IA reflechit… » sur un texte qu'il n'avait pas envoye.
     *
     * Le mode retablit la regle unique du composeur : on CHOISIT un moteur, on
     * ENVOIE, et c'est l'envoi qui declenche. Rien d'autre.
     */
    private const COMPOSER_MODES = ['normal', 'ia', 'dossiers', 'ia_dossiers', self::MODE_MULTI_AI];

    /** Le mode « Demander aux 3 IA ». EXCLUSIF : il ne se combine avec aucun autre. */
    public const MODE_MULTI_AI = 'multi_ai';

    /**
     * TASK-1549 : les deux gestes de correction, et le seul endroit où cette
     * liste existe. `startCorrection()` comme `submitCorrection()` s'y
     * réfèrent — aucune des deux ne fait autorité toute seule.
     */
    public const MODE_RETRACT = 'retract';

    public const MODE_UPDATE = 'update';

    /** @var list<string> */
    private const CORRECTION_MODES = [self::MODE_RETRACT, self::MODE_UPDATE];

    /**
     * TASK-1550 : les deux ANCRES depuis lesquelles un énoncé mémoire peut être
     * corrigé — et il n'y en aura pas de troisième sans décision.
     *
     * L'ancre n'est pas un second chemin de correction : le moteur
     * (`HumanClaimCorrection`), les gardes, les trois issues et les clés de
     * langue sont les mêmes. Ce qui change, et seulement cela, c'est **comment
     * l'énoncé est adressé** :
     *
     *  - `why`    — une bulle IA et sa référence de citation (`S1`…), T1549 ;
     *  - `digest` — la carte « Depuis cet échange… » et un jeton d'énoncé,
     *               opaque et lié au sujet ({@see LoopMemoryDigest::jeton()}).
     *
     * Chaque ancre a sa propre carte de versions figées, et la soumission ne
     * lit QUE celle de l'ancre du formulaire ouvert.
     */
    public const ANCRE_WHY = 'why';

    public const ANCRE_DIGEST = 'digest';

    /** @var list<string> */
    private const ANCRES = [self::ANCRE_WHY, self::ANCRE_DIGEST];

    public $photo = null;

    public int $messagePageSize = 30;

    public array $loadedMessageIds = [];

    public bool $hasOlderMessages = false;

    /**
     * TASK-1835 — derniere empreinte connue (voir {@see computePollFingerprint()})
     * et horodatage Unix du dernier rendu COMPLET. Deux scalaires, pas une
     * collection : le meme principe que `$loadedMessageIds` ci-dessus, qui
     * voyage deja dans le snapshot Livewire sans jamais y stocker de messages.
     *
     * `#[Locked]` (revue MASTER du 15/11) : aucune des deux ne voyage jamais
     * vers un `wire:model` ni n'est censee etre modifiable depuis le JS de la
     * page — un `$wire.set()` client (console, XSS) sur l'une d'elles pourrait
     * sinon forcer un `skipRender()` perpetuel ou neutraliser la soupape. Le
     * checksum de snapshot de Livewire empeche deja la FALSIFICATION d'un
     * snapshot complet ; `#[Locked]` ferme en plus la voie, plus etroite mais
     * reelle, d'un appel client legitime-en-apparence sur CES proprietes
     * precises.
     */
    #[Locked]
    public ?string $pollFingerprint = null;

    #[Locked]
    public int $lastFullRenderAt = 0;

    /**
     * TASK-1835 — purement generique depuis le dernier arbitrage MASTER du
     * 15/11 : un filet de securite contre un angle mort qu'on n'aurait pas
     * encore identifie dans {@see computePollFingerprint()}, PAS une
     * protection pour les cartes projetees externes (ServiceRequest/Article/
     * Dossier/Feuille de route, T1826). Ces dernieres sont desormais gerees
     * EN AMONT, structurellement : {@see pollChat()} renonce entierement au
     * court-circuit — jamais de soupape, rendu complet a CHAQUE cycle de 3s,
     * comme avant cette TASK — des que {@see fenetreReferenceUnContenuProjete()}
     * detecte l'une d'elles dans la fenetre chargee, car leur visibilite peut
     * changer INDEPENDAMMENT de la Boucle (permission externe revoquee) et
     * les reverifier a chaque cycle couterait presque aussi cher qu'un rendu
     * complet. Un acces REVOQUE a la Boucle elle-meme (retrait, depart,
     * desactivation) n'est jamais non plus masque par cette soupape :
     * `pollChat()` re-derive `isMember` a CHAQUE requete (T1772, dans
     * `booted()`) et ne court-circuite jamais quand il est faux. Reportee a
     * 30s (valeur d'origine) : son UNIQUE role restant est de borner un
     * oubli non identifie, pas un risque connu et disclosee — les
     * conversations ordinaires, qui ne portent aucune carte projetee,
     * profitent donc pleinement du gain mesure (~91% de reduction sur un
     * palier inactif), conformement a l'objectif.
     */
    private const INTERVALLE_SOUPAPE_SECONDES = 30;

    /**
     * TASK-1310 : etat du formulaire « Ajouter au Dossier ». `null` = ferme.
     * Rien n'est ecrit tant que l'humain n'a pas valide : ces quatre champs
     * sont un BROUILLON, editable jusqu'a l'enregistrement.
     */
    public ?string $capitalizingMessageId = null;

    public string $capitalizeTitle = '';

    public string $capitalizeContent = '';

    public string $capitalizeDossierId = '';

    /**
     * La confirmation d'enregistrement, portee par l'ETAT du composant et non
     * par un flash de session.
     *
     * PIEGE DEJA PAYE AILLEURS (T1213) : cette page porte un `wire:poll`. Un
     * flash de session est lu — donc consomme — par le premier re-render venu,
     * y compris celui du poll, et l'utilisateur ne voit rien. Constate en
     * recette reelle sur ce meme geste. Une propriete publique, elle, survit
     * aux re-renders et ne disparait que lorsque NOUS la vidons.
     */
    public string $capitalizeFlash = '';

    public ?string $editingMessageId = null;

    public string $editingBody = '';

    /**
     * TASK-1328 : panneau « Pourquoi cette réponse ? ». `null` = fermé. Un
     * seul panneau à la fois, état côté serveur — il survit donc au
     * `wire:poll` de la page (même motif que `$capitalizingMessageId`).
     * `$whyPanel` ne contient QUE ce que le service a jugé montrable à CE
     * spectateur : il voyage dans le snapshot, qui est lisible côté client.
     *
     * `#[Locked]` — REMÉDIATION R2 (audit Codex F1). Cette propriété désigne
     * la bulle dont les citations seront RE-RÉSOLUES à la soumission d'une
     * correction : c'est elle, et non la référence affichée, qui décide quel
     * énoncé est muté. Laissée réinscriptible, elle rendait le verrou de
     * `$correctingRef` inopérant — un formulaire ouvert sur la bulle X
     * rétractait l'énoncé cité par la bulle Y dès que les deux nommaient leur
     * source `S1` et partageaient un numéro de version, avec ACCUSÉ DE
     * RÉCEPTION POSITIF. Le verrou ne suffit pas à lui seul : voir
     * `$whyMemoryVersions`, dont la clé porte désormais le message.
     */
    #[Locked]
    public ?string $whyMessageId = null;

    public ?array $whyPanel = null;

    /**
     * TASK-1549 : le spectateur peut-il CONTRIBUER ici — calculé à l'ouverture
     * du panneau, côté serveur, pour que la vue n'offre jamais un geste
     * impossible. Les vraies gardes restent dans le service à la soumission.
     */
    public bool $whyCanCorrect = false;

    /**
     * TASK-1549 : la version de chaque énoncé mémoire AU MOMENT où le panneau
     * l'a affiché. C'est la version que la personne a LUE — l'idempotence de
     * T1548 corrige une VERSION, jamais un sujet. `#[Locked]` : le poll ne la
     * fait pas bouger, et le client ne peut pas la forger.
     *
     * REMÉDIATION R2 (audit Codex F1) — la clé porte le MESSAGE, pas seulement
     * la référence : `"<message_id>|S1" => version`.
     *
     * Indexée par la seule référence affichée, cette carte ne disait pas DE
     * QUELLE BULLE la version venait. Deux bulles qui nomment toutes deux leur
     * source `S1`, sur deux sujets différents en même version, satisfaisaient
     * donc trivialement la garde d'appariement : `S1 == S1`, `1 == 1`. La
     * garde comparait deux valeurs vraies pour conclure à un couple qu'elle
     * n'avait jamais vérifié.
     *
     * La clé composite fait porter au couple ce qui l'identifie réellement.
     * C'est la défense en profondeur du verrou ci-dessus : même si
     * `$whyMessageId` redevenait réinscriptible, `"<Y>|S1"` serait absent
     * d'une carte figée sur X, et rien ne s'écrirait.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $whyMemoryVersions = [];

    /**
     * TASK-1550 : la carte « Depuis cet échange, BouclePro a retenu… ».
     * `null` = rien à dire, et c'est le cas le plus fréquent.
     *
     * ÉTAT du composant, recalculé à chaque render — « l'état courant des
     * claims au rendu » est une exigence produit, pas un détail : la carte ne
     * doit jamais montrer une mémoire périmée.
     *
     * SAUF pendant qu'un formulaire de correction de la carte est ouvert. Le
     * `wire:poll.3s` ferait alors disparaître l'entrée sous la main de la
     * personne — avec le texte qu'elle est en train d'écrire. Gelée, la carte
     * reste celle qu'elle a LUE, et une version devenue périmée est refusée par
     * l'idempotence de T1548 **avant toute écriture** (`version_perimee` rend
     * `message_id = null`) : le conflit est donc « rien n'a été enregistré »,
     * jamais un message public orphelin.
     */
    public ?array $digestPanel = null;

    /**
     * La version de chaque énoncé de la carte, au moment où la carte l'a
     * affiché — même rôle que `$whyMemoryVersions`, même verrou.
     *
     * La clé est le jeton lui-même : il est déjà dérivé du sujet ET de la
     * Boucle, donc il identifie ce qu'il adresse. C'est ce qui rend ici
     * structurellement impossible la confusion que le triplet de T1549 doit
     * garder : deux entrées ne peuvent pas partager une adresse.
     *
     * @var array<string, int>
     */
    #[Locked]
    public array $digestMemoryVersions = [];

    /**
     * La carte a-t-elle été renvoyée pour CETTE session de composant ?
     *
     * Ce n'est PAS un accusé de lecture et cela ne prétend pas en être un :
     * rien n'est persisté, un rechargement la fait revenir. Le produit ne porte
     * aucune position de lecture de Boucle (mesure du Gate SPEC), et cette
     * TASK n'en crée pas.
     */
    public bool $digestDismissed = false;

    /**
     * Le spectateur peut-il CONTRIBUER ici — recalculé à chaque render, même
     * rôle et même limite que `$whyCanCorrect` : de l'honnêteté d'affichage,
     * jamais une garde.
     */
    public bool $digestCanCorrect = false;

    /**
     * TASK-1550 : l'ANCRE du formulaire ouvert — `why` ou `digest`.
     *
     * `#[Locked]` pour la même raison que l'adresse et la version : elle décide
     * quelle carte figée fait autorité et comment l'énoncé est re-résolu côté
     * serveur. Réinscriptible, elle aurait permis de soumettre une adresse de
     * carte contre la carte du panneau, ou l'inverse.
     */
    #[Locked]
    public ?string $correctingAnchor = null;

    /**
     * TASK-1549 : formulaire « Corriger ». `null` = fermé. L'adresse est la
     * référence de source AFFICHÉE (`S1`…) — jamais `subject_key`, qui est
     * une identité choisie par le modèle : le service la RETROUVE parmi les
     * énoncés actifs, elle n'entre pas dans le snapshot Livewire.
     *
     * `#[Locked]` — REMÉDIATION TASK-1549. Sans ce verrou, l'ADRESSE était
     * réécrivable par le client alors que la VERSION, elle, était figée : le
     * couple se décorrélait, et un formulaire ouvert sur `S1` rétractait `S2`
     * dès que les deux sujets partageaient un numéro de version — avec un
     * ACCUSÉ DE RÉCEPTION POSITIF.
     *
     * Le coût n'était pas seulement un mauvais sujet muté. La forge aurait
     * créé SUR S2 une frontière humaine AUTO-COHÉRENTE MAIS FAUSSE, fondée sur
     * un message qui parle de S1. Elle aurait ensuite influencé
     * l'apprentissage et les corrections FUTURS DE S2 — et potentiellement les
     * `ADD` Loop-wide soumis au compromis fail-closed.
     *
     * Rien dans les données ne permettrait de voir l'écart : la frontière est
     * cohérente avec elle-même, seul son rattachement est faux.
     */
    #[Locked]
    public ?string $correctingRef = null;

    /**
     * La bulle DEPUIS LAQUELLE le formulaire a été ouvert, figée elle aussi
     * (REMÉDIATION R2, audit Codex F1). La soumission exige que la bulle
     * affichée soit encore celle-ci : l'adresse, la version ET le message
     * forment un TRIPLET, capturé ensemble et revérifié ensemble.
     */
    #[Locked]
    public ?string $correctingMessageId = null;

    /** La version LUE, figée à l'ouverture du formulaire. */
    #[Locked]
    public int $correctingVersion = 0;

    /**
     * `retract` (« ce n'est plus vrai ») ou `update` (« c'est devenu… »).
     *
     * `#[Locked]` — REMÉDIATION R2 (audit Codex F2). Ce champ décide entre une
     * réécriture et une SUPPRESSION d'énoncé. `startCorrection()` contrôlait
     * son domaine, `submitCorrection()` ne le refaisait pas : une valeur hors
     * domaine retombait silencieusement sur `retract` — l'opération
     * destructrice — en sautant au passage la validation du nouvel énoncé, et
     * en rendant un ACCUSÉ DE RÉCEPTION POSITIF pour un geste que la personne
     * n'avait pas demandé. Le mode se change désormais par une ACTION
     * ({@see self::setCorrectionMode()}), jamais par liaison de propriété.
     */
    #[Locked]
    public string $correctingMode = self::MODE_RETRACT;

    /** La phrase humaine — obligatoire : c'est la PREUVE, visible dans la Boucle. */
    public string $correctionText = '';

    /** Le nouvel énoncé, mode `update` seulement. */
    public string $correctionNewText = '';

    /**
     * ACK de correction en propriété publique, jamais en flash de session —
     * même piège T1213 que `$capitalizeFlash` : le `wire:poll` consommerait
     * le flash avant que la personne ne le lise.
     */
    public string $correctionFlash = '';

    /**
     * L'un des DEUX états de conflit, en langage humain — jamais une raison
     * technique. Avant message : rien n'est enregistré. Après message : le
     * message humain reste, la mémoire n'est pas corrigée.
     */
    public ?string $correctionConflict = null;

    /**
     * TASK-1550 : l'ancre qui a PRODUIT l'ACK ou le conflit affiché.
     *
     * Deux surfaces peuvent désormais rendre le même message, et sans cette
     * marque elles le rendraient TOUTES LES DEUX : une correction faite depuis
     * le panneau « Pourquoi ? » aurait fait apparaître son accusé de réception
     * dans la carte aussi, comme si la carte avait été corrigée. Le résultat
     * d'un geste s'affiche là où le geste a été fait.
     */
    public ?string $correctionFeedbackAnchor = null;

    public function mount(Loop $loop): void
    {
        $this->loop = $loop;
        $this->refreshMembership();
        $this->loadInitialMessages();

        // TASK-1835 — amorce l'empreinte au rendu initial (deja complet) :
        // le premier `pollChat()` compare contre un etat connu plutot que
        // contre `null`, qui aurait force un rendu complet supplementaire.
        // Sans effet si la fenetre reference deja un contenu projete : ce cas
        // ne consulte jamais `pollFingerprint` (voir `pollChat()`).
        if ($this->isMember) {
            $this->pollFingerprint = $this->computePollFingerprint($this->loadedWindowMessages());
            $this->lastFullRenderAt = now()->getTimestamp();
        }

        // TASK-1772 — calculee ICI, et pas dans `render()` : `wire:poll.3s`
        // la recalculerait toutes les trois secondes, par spectateur, pour
        // une liste qui ne change presque jamais.
        $this->rafraichirMentionables();

        // TASK-1772 — on arrive depuis une notification de mention : l'URL
        // porte `?message={uuid}`. Aucune mecanique nouvelle ici —
        // `showMessageInThread()` existe depuis T1548 : elle charge les
        // messages AUTOUR de la cible (donc meme si elle est hors de la
        // fenetre de trente) puis emet `scroll-to-message`, que la liste
        // ecoute deja en surlignant la bulle.
        //
        // La methode borne elle-meme sur la Boucle ET l'Organization : un
        // identifiant forge dans l'URL ne montre rien.
        $cible = request()->query('message');

        if (is_string($cible) && $cible !== '') {
            $this->showMessageInThread($cible);
        }
    }

    /**
     * Recalculer l'adhesion **a chaque requete**, y compris les mises a jour
     * Livewire.
     *
     * `$isMember` est une propriete publique : elle voyage dans le snapshot, et
     * Livewire la restitue telle qu'elle etait au chargement de la page. Une
     * personne retiree de la Boucle gardait donc `true` et continuait a lire —
     * y compris des messages postes **apres** son depart — en rejouant son
     * dernier snapshot. Le snapshot est une capacite durable : il n'a ni nonce,
     * ni expiration.
     *
     * `booted()` s'execute a l'hydratation comme au montage : l'adhesion est
     * desormais une conclusion tiree a chaque fois, pas un fait recopie.
     */
    public function booted(): void
    {
        $this->refreshMembership();
    }

    private function refreshMembership(): void
    {
        $user = auth()->user();

        $this->isMember = $user
            && ! $user->isDeactivated()
            && LoopMember::where('loop_id', $this->loop->id)
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->exists();
    }

    /**
     * TASK-1839 / TASK-1841 (revue MASTER, 2e NO-GO) — ce composant n'a
     * PLUS de `getListeners()`. Le declenchement temps reel de cette
     * methode passe ENTIEREMENT par `resources/js/
     * chatloop-adaptive-polling.js`, qui ecoute lui-meme `.loop.message.
     * created` sur le canal prive de la Boucle (deja autorise par
     * `routes/channels.php`, aucun changement ici) et appelle
     * `$wire.pollChat()` directement.
     *
     * Une premiere version declarait AUSSI une cle `"echo-private:loop.
     * {id},.loop.message.created" => 'pollChat'` via `getListeners()`,
     * pour que Livewire pose sa PROPRE liaison JS native (`effect` hook,
     * `vendor/livewire/livewire/dist/livewire.js`) en plus de celle du
     * module Alpine. Retiree : MASTER a demande une garantie — « un seul
     * chemin d'ecoute effectif » — et une liaison en PLUS de celle du
     * module Alpine n'aurait jamais pu etre garantie inoffensive. Elle
     * s'est averee peu fiable en recette (abandon silencieux si
     * `window.Echo` n'existe pas encore au moment ou Livewire traite son
     * premier effet `listeners` — course quasi garantie, `echo.js`
     * important Echo de facon asynchrone) ; mais rien ne garantissait
     * l'INVERSE non plus — si Echo finissait par etre pret a temps un
     * jour, dans un environnement plus rapide ou apres un cache chaud,
     * les DEUX liaisons auraient pu reussir en meme temps et declencher
     * DEUX requetes Livewire par message recu (cette methode est
     * idempotente cote resultat affiche, mais pas cote NOMBRE de
     * requetes HTTP). Supprimer cette cle elimine le risque par
     * construction plutot que par observation.
     *
     * Le minuteur 3s de secours (`chatloop-adaptive-polling.js`) reste
     * actif en repli si Reverb est indisponible — aucune dependance a
     * Echo pour rattraper un message manque.
     *
     * TASK-1835 — action appelee par le minuteur (anciennement
     * `wire:poll.3s`), a la place du defaut
     * implicite qui rendait integralement a CHAQUE cycle (mesure : 17-37
     * requetes SQL, 70-97 ms, jusqu'a ~627 Ko de HTML selon la fixture, pour
     * une conversation qui n'a le plus souvent RIEN change entre deux cycles
     * de trois secondes).
     *
     * Deux regimes, tranches par {@see fenetreReferenceUnContenuProjete()} :
     * - la fenetre chargee porte une carte projetee externe (T1826) :
     *   AUCUN court-circuit, jamais — rendu complet a chaque cycle, comme
     *   avant cette TASK. Leur visibilite depend d'une permission EXTERNE a
     *   la Boucle (ex. `DossierPolicy::view`) qu'il faudrait re-verifier a
     *   chaque cycle pour la fingerprinter — un cout proche de celui d'un
     *   rendu complet, qui annulerait le gain recherche pour SEULEMENT ce
     *   cas.
     * - sinon (conversation ordinaire) : compare une empreinte bon marche
     *   (voir {@see computePollFingerprint()}) a celle du dernier rendu
     *   complet. Inchangee, et la soupape periodique pas encore ecoulee :
     *   `skipRender()` — Livewire renvoie alors le meme HTML sans jamais
     *   appeler `render()` (verifie dans `HandleComponents::render()`), donc
     *   aucune des requetes de `render()` ne s'execute. Changee (ou soupape
     *   ecoulee) : on laisse tomber dans un rendu normal, en memorisant la
     *   nouvelle empreinte et l'horodatage.
     */
    public function pollChat(): void
    {
        if (! $this->isMember) {
            return;
        }

        $fenetre = $this->loadedWindowMessages();

        // Arbitrage MASTER du 15/11 (dernier arbitrage) — tant qu'une carte
        // projetee externe (ServiceRequest/Article/Dossier/Feuille de route,
        // T1826) est visible dans la fenetre chargee, on RENONCE purement et
        // simplement au court-circuit : sa visibilite peut changer
        // INDEPENDAMMENT de la Boucle (permission externe revoquee), et la
        // reverifier a chaque cycle couterait presque aussi cher qu'un rendu
        // complet (T1826 le relit deja EN DIRECT a chaque rendu precisement
        // pour cette raison). Remplace la soupape uniforme de 9s : les
        // conversations ORDINAIRES (aucune de ces cartes) ne paient plus
        // JAMAIS ce cout, les conversations sensibles gardent le
        // comportement d'avant cette TASK (rendu complet a chaque cycle de
        // 3s). `$fenetre` ne grandit jamais que par ajout (voir
        // `loadOlderMessages()`/`syncNewerMessages()`) : une fois une carte
        // projetee chargee dans cette fenetre, ce composant reste en mode
        // « complet » pour le reste de la session d'affichage.
        if ($this->fenetreReferenceUnContenuProjete($fenetre)) {
            return;
        }

        $empreinte = $this->computePollFingerprint($fenetre);
        $soupapeEcoulee = (now()->getTimestamp() - $this->lastFullRenderAt) >= self::INTERVALLE_SOUPAPE_SECONDES;

        if ($empreinte === $this->pollFingerprint && ! $soupapeEcoulee) {
            $this->skipRender();

            return;
        }

        $this->pollFingerprint = $empreinte;
        $this->lastFullRenderAt = now()->getTimestamp();
    }

    /**
     * TASK-1835 — les messages de la fenetre CHARGEE (`loadedMessageIds`),
     * avec les SEULES colonnes necessaires a {@see computePollFingerprint()}
     * et {@see fenetreReferenceUnContenuProjete()}. Une SEULE requete,
     * REUTILISEE par les deux (arbitrage MASTER du 15/11 : « reutiliser les
     * informations deja chargees pour eviter une requete couteuse
     * supplementaire ») — jamais une deuxieme pour la meme fenetre dans un
     * seul cycle de poll.
     *
     * Revue MASTER du 15/11 (correctif securite) — `loop_id` ET
     * `organization_id` filtres EXPLICITEMENT, jamais supposes depuis
     * `loadedMessageIds` seul : cette propriete publique n'est PAS
     * `#[Locked]` (elle doit rester modifiable par les actions legitimes du
     * composant — chargement de messages plus anciens, nouveaux messages),
     * donc un identifiant d'une AUTRE Boucle ou d'une AUTRE Organization
     * injecte dedans (snapshot falsifie, ou bug futur) ne doit JAMAIS pouvoir
     * faire contribuer du contenu hors perimetre a l'empreinte ou a la
     * detection de contenu projete. Meme doctrine que {@see loadedCursorMessage()}
     * juste plus bas dans ce fichier, qui scope deja ses deux lectures de la
     * meme maniere.
     */
    private function loadedWindowMessages(): Collection
    {
        if ($this->loadedMessageIds === []) {
            return collect();
        }

        return LoopMessage::query()
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->whereIn('id', $this->loadedMessageIds)
            ->orderBy('id')
            ->get(['id', 'body', 'pinned_at', 'deleted_at', 'edited_at', 'type', 'metadata']);
    }

    /**
     * TASK-1835 — exactement les memes criteres que {@see
     * LoopMessage::isServiceRequestProjection()} et les filtres `type`
     * utilises par `projectedArticles()`/`projectedDossierFiles()`/
     * `projectedRoadmapItems()` plus bas dans ce fichier : si l'un d'eux
     * matche un message de la fenetre, `render()` affichera une carte dont
     * la visibilite depend d'une permission EXTERNE a la Boucle.
     *
     * @param  Collection<int, LoopMessage>  $fenetre
     */
    private function fenetreReferenceUnContenuProjete(Collection $fenetre): bool
    {
        return $fenetre->contains(
            fn (LoopMessage $message) => $message->isServiceRequestProjection()
                || in_array($message->type, ['blog_post', 'dossier_file', 'roadmap_action', 'watch_item', 'journal_entry'], true)
        );
    }

    /**
     * TASK-1835 — une empreinte bon marche de tout ce qui, dans le perimetre
     * de CETTE Boucle, justifierait un rendu complet :
     *
     * - messages : `COUNT`, `MAX(updated_at)`, et un comptage PAR TRANSITION
     *   (epingle/edite/supprime). Creation, edition, epinglage ET
     *   suppression passent tous par `->save()`/`->update()`
     *   ({@see LoopMessage::pin()}, {@see LoopMessageService}) — y compris la
     *   suppression, qui ne retire jamais la ligne (pas de `SoftDeletes`,
     *   seulement un `deleted_at` pose) — mais `updated_at` seul suffit mal :
     *   une base au grain de la seconde rend une edition indiscernable d'une
     *   creation tombee dans la MEME seconde. Les comptages par transition
     *   (`total_epingles`, etc.) restent sensibles quelle que soit cette
     *   precision, dans les deux sens (epingler ET depingler).
     * - reactions : `COUNT` + `MAX(id)`. La table n'a AUCUNE colonne de
     *   suppression douce (verifie dans sa migration) : un retrait est un
     *   DELETE dur, que `MAX` seul raterait sans le `COUNT` qui l'accompagne.
     * - adhesion : statut/role/`updated_at` de L'UTILISATEUR COURANT
     *   uniquement (retrait, depart, promotion) — jamais toute la liste des
     *   membres, que `render()` n'utilise pas pour decider QUOI afficher ici.
     * - memoire : `MAX(updated_at)` sur les notes derivees de cette Boucle
     *   (`source_loop_id`), qui couvre le panneau de digest.
     * - fenetre chargee (ajoute en revue, 15/11) : un hachage du contenu reel
     *   (`body`/`pinned_at`/`deleted_at`/`edited_at`) des seuls messages de
     *   `loadedMessageIds` — AUCUN comptage ni horodatage ne distingue une
     *   deuxieme edition d'un message dans la MEME seconde que la premiere.
     *   Borne a la fenetre chargee : son cout ne depend jamais du nombre
     *   total de messages de la Boucle.
     * - permissions (ajoute en revue, 15/11) : `MAX(updated_at)` sur
     *   `loop_permission_settings`, un reglage GLOBAL (super-admin, sans
     *   `loop_id`) donc une table minuscule, bon marche a verifier a chaque
     *   cycle.
     *
     * Ne couvre PAS les cartes projetees externes : voir la soupape
     * periodique sur `self::INTERVALLE_SOUPAPE_SECONDES`, et la note sur
     * cette constante pour ce qu'elle borne reellement (jamais une
     * revocation d'acces a la Boucle elle-meme, voir {@see pollChat()}).
     */
    /**
     * @param  Collection<int, LoopMessage>  $fenetre  deja chargee par
     *                                                 {@see loadedWindowMessages()} — jamais requetee une deuxieme fois ici.
     */
    private function computePollFingerprint(Collection $fenetre): string
    {
        // Des comptages de TRANSITION (epingle/edite/supprime), pas seulement
        // `MAX(updated_at)` : une base au grain de la seconde (SQLite comme
        // PostgreSQL par defaut ici) peut rendre une edition et la creation
        // du message indiscernables si les deux tombent dans la meme
        // seconde — mesure directement par ce test. Un comptage qui bascule
        // (0 edite -> 1 edite, 1 epingle -> 0 epingle) le reste quelle que
        // soit la precision de l'horodatage.
        $messages = LoopMessage::query()
            ->where('loop_id', $this->loop->id)
            ->selectRaw(
                'COUNT(*) as total, '
                .'MAX(updated_at) as dernier, '
                .'COUNT(CASE WHEN pinned_at IS NOT NULL THEN 1 END) as total_epingles, '
                .'COUNT(CASE WHEN deleted_at IS NOT NULL THEN 1 END) as total_supprimes, '
                .'COUNT(CASE WHEN edited_at IS NOT NULL THEN 1 END) as total_edites'
            )
            ->first();

        $reactions = DB::table('reactions')
            ->join('loop_messages', function ($jointure) {
                $jointure->on('loop_messages.id', '=', 'reactions.reactionable_id')
                    ->where('reactions.reactionable_type', LoopMessage::class);
            })
            ->where('loop_messages.loop_id', $this->loop->id)
            ->selectRaw('COUNT(*) as total, MAX(reactions.id) as dernier')
            ->first();

        $membre = LoopMember::query()
            ->where('loop_id', $this->loop->id)
            ->where('user_id', auth()->id())
            ->select('status', 'role', 'updated_at')
            ->first();

        $memoire = DerivedKnowledgeNote::query()
            ->where('source_loop_id', $this->loop->id)
            ->max('updated_at');

        // Revue MASTER du 15/11 (point 1) — AUCUN comptage ni horodatage
        // n'aurait distingue une DEUXIEME edition d'un message dans la MEME
        // seconde que la premiere (meme sur PostgreSQL : verifie en direct,
        // `edited_at`/`updated_at` sont stockes identiques a la seconde pres,
        // le format de date par defaut d'Eloquent tronque les microsecondes
        // AVANT l'ecriture). Le contenu reel est la seule signature fiable —
        // et il reste bon marche : `$fenetre` est deja chargee par l'appelant
        // ({@see loadedWindowMessages()}), bornee a `loadedMessageIds`
        // (quelques dizaines), jamais a l'historique entier de la Boucle, et
        // AUCUNE requete supplementaire n'est faite ici pour l'obtenir.
        $empreinteFenetre = $fenetre->isEmpty() ? '' : md5(
            $fenetre
                ->map(fn (LoopMessage $m) => "{$m->id}:{$m->body}:{$m->pinned_at}:{$m->deleted_at}:{$m->edited_at}")
                ->implode('|')
        );

        // Revue MASTER du 15/11 (point 2) — reglage GLOBAL (super-admin, sans
        // `loop_id` : voir la migration), donc rarement modifie et bon marche
        // a verifier (table minuscule). Une revocation de permission a
        // l'echelle de la plateforme (ex. « les moderateurs ne peuvent plus
        // supprimer ») doit elle aussi relancer un rendu complet, pas
        // attendre la soupape.
        $permissions = LoopPermissionSetting::query()->max('updated_at');

        return implode('|', [
            $messages->total.':'.$messages->dernier.':'.$messages->total_epingles.':'.$messages->total_supprimes.':'.$messages->total_edites,
            $empreinteFenetre,
            $reactions->total.':'.$reactions->dernier,
            ($membre?->status).':'.($membre?->role).':'.($membre?->updated_at),
            (string) $memoire,
            (string) $permissions,
        ]);
    }

    public function aiRoute(): string
    {
        // L'Organization vient de la **Boucle**, pas de `request()`. Sur une
        // mise a jour Livewire, la requete est le `POST /livewire/update` et ne
        // porte aucun parametre `organization` : la route retombait alors sur
        // sa forme sans prefixe, et changeait donc entre le chargement de la
        // page et le premier clic.
        $organization = request()->route('organization') ?? $this->loop->organization?->slug;

        // `routeIs('organization.*')` ne tient pas non plus sur un POST
        // Livewire — la route courante y est celle de Livewire. C'est
        // l'existence d'une Organization pour cette Boucle qui decide, et elle
        // ne change pas d'une requete a l'autre.
        if ($organization && Route::has('organization.loops.ai')) {
            return route('organization.loops.ai', [
                'organization' => $organization,
                'loop' => $this->loop,
            ]);
        }

        return route('loops.ai', $this->loop);
    }

    /**
     * TASK-1725 (demande Cyril, 29/10) — le formulaire de demande d'aide,
     * atteint DIRECTEMENT quand l'IA de l'Organization est eteinte.
     *
     * « Qui peut m'aider ? » ouvrait un modal de clarification qui, sans IA,
     * se contentait d'expliquer puis de proposer le chemin manuel : deux gestes
     * et une explication pour arriver ou l'on allait de toute facon. Le bouton
     * mene donc droit au formulaire.
     *
     * MEME precaution que `aiRoute()`, et pour la meme raison exactement :
     * l'Organization vient de la BOUCLE des que `request()` ne la porte pas.
     * Sur une mise a jour Livewire la requete est le `POST /livewire/update`,
     * sans parametre `organization` — `organizationScopedUrl()`, qui interroge
     * `request()->segment(1)`, y verrait `livewire-...` et retomberait sur la
     * route SANS prefixe. Le lien aurait alors change entre le chargement de la
     * page et le premier re-render, et `ResolveUrlOrganization` aurait lie
     * l'Organization PAR DEFAUT de la plateforme.
     */
    public function helpRequestRoute(): string
    {
        $organization = request()->route('organization') ?? $this->loop->organization?->slug;

        if ($organization && Route::has('organization.requests.create')) {
            return route('organization.requests.create', ['organization' => $organization]);
        }

        return route('requests.create');
    }

    /**
     * TASK-1917 C2 (demande Cyril, 30/11) — « Je peux aider », le pendant de
     * « Qui peut m'aider ? » pour les aidants : il mene au formulaire de
     * proposition d'aide. MEME precaution d'URL que `helpRequestRoute()`
     * (l'Organization vient de la BOUCLE sur une mise a jour Livewire).
     */
    public function helpOfferRoute(): string
    {
        $organization = request()->route('organization') ?? $this->loop->organization?->slug;

        if ($organization && Route::has('organization.services.create')) {
            return route('organization.services.create', ['organization' => $organization]);
        }

        return route('services.create');
    }

    /**
     * TASK-1684 — « Ajouter un fichier dans la Boucle » (feuille mobile).
     *
     * Le fichier va DANS LA BOUCLE, pas dans le message : l'upload du composeur
     * est une propriete `photo` validee `image` et rendue en `<img>`, un fichier
     * quelconque n'y a pas sa place. La cible est le Dossier RACINE de la
     * Boucle (`dossiers.loop_id`, unique), dont la page porte deja l'upload.
     * Aucun pipeline nouveau : une poignee vers une capacite existante.
     *
     * L'autorisation mesuree est `uploadFiles`, celle que `StoreDossierFileRequest`
     * exige REELLEMENT — et non `attachArticle` que filtre `defaultDossier()`,
     * qui gouverne l'ajout d'un ARTICLE. Les deux ne coincident pas : s'appuyer
     * sur le second aurait montre la tuile a des membres que le depot refuse.
     *
     * TASK-1684, arbitrage MASTER : `uploadFiles` ouvre le DEPOT a tout membre
     * actif d'une Boucle vivante, la ou `manageFiles` le reservait a l'owner.
     * La tuile suit cette porte — jamais une porte plus large qu'elle.
     *
     * Rend `null` — donc aucune tuile — si la Boucle n'a pas de Dossier racine
     * ou si le membre n'a pas le droit d'y deposer : jamais de lien mort.
     *
     * TASK-1684 recette 2 : ne sert PLUS a naviguer. Le depot se fait sur place
     * (voir `loopDossierUploadEndpoint()`), le membre reste dans sa Boucle. Cette
     * adresse reste exposee comme repli de consultation du Dossier.
     */
    public function loopDossierUrl(): ?string
    {
        // Memo de REQUETE : `wire:poll.3s` rend ce composant toutes les trois
        // secondes, et la resolution coute une requete plus un passage de
        // policy. Les proprietes privees ne sont pas serialisees par Livewire,
        // le memo ne survit donc pas d'une requete a l'autre — ce qui est
        // exactement la duree de validite souhaitee.
        if ($this->dossierUrlResolved) {
            return $this->dossierUrlMemo;
        }

        $this->dossierUrlResolved = true;

        $user = auth()->user();

        if (! $this->canContribute($user)) {
            return $this->dossierUrlMemo = null;
        }

        // TASK-1684, demande MASTER : la Card Dossiers doit etre AFFECTEE a la
        // Boucle, sinon pas de tuile.
        //
        // Ce test a l'air de doubler `requires_card => core.dossiers`, porte par
        // la capacite `dossiers.upload_file`. Je l'ai retire pour cette raison —
        // et MESURE : Card eteinte, `uploadFiles` repond encore OUI au
        // proprietaire. Le passage par `manageFiles` (owner / admin
        // d'Organization) court-circuite la capacite, donc son `requires_card`.
        // La garde est bien PORTANTE pour qui mene la Boucle. Remise.
        //
        // Elle vit dans l'INTERFACE, jamais dans la policy :
        // `DossierPolicy::update` documente qu'elle ne consulte AUCUNE Card
        // (T1091 l'avait tente, juge trop large). Cacher une poignee n'est pas
        // fermer une porte.
        if (! in_array('core.dossiers', app(LoopTypeRegistry::class)->activeCardsFor($this->loop), true)) {
            return $this->dossierUrlMemo = null;
        }

        $dossier = Dossier::query()->where('loop_id', $this->loop->id)->first();

        if ($dossier === null || ! $user->can('uploadFiles', $dossier)) {
            return $this->dossierUrlMemo = null;
        }

        // Meme idiome que `aiRoute()` ci-dessus, et pour la meme raison : sur
        // un POST Livewire la requete ne porte aucun parametre `organization`,
        // c'est la Boucle qui doit le fournir.
        $organization = request()->route('organization') ?? $this->loop->organization?->slug;

        if (! $organization || ! Route::has('organization.dossiers.show')) {
            return $this->dossierUrlMemo = null;
        }

        return $this->dossierUrlMemo = route('organization.dossiers.show', [
            'organization' => $organization,
            'dossier' => $dossier->getKey(),
        ]);
    }

    /**
     * TASK-1684 recette 2 — deposer SANS quitter la Boucle.
     *
     * La premiere livraison envoyait vers la page du Dossier. Deux defauts
     * constates par le MASTER : on perd la conversation, et cette page
     * n'offrait justement AUCUN depot a qui n'administre pas le Dossier —
     * son bouton « Nouveau » est garde par `manageFiles`, pas par
     * `uploadFiles`. La poignee menait donc a une piece sans porte.
     *
     * Le depot se fait desormais sur place, contre l'endpoint EXISTANT
     * (`POST .../dossiers/{dossier}/files`, le meme que l'ecran Dossiers
     * appelle deja). Aucun pipeline nouveau, aucune route nouvelle : seules
     * l'origine du geste et la page d'ou il part changent.
     *
     * Memes gardes que `loopDossierUrl()` — Card active, Dossier racine,
     * `uploadFiles` — puisque c'est la meme resolution qui les porte.
     */
    public function loopDossierUploadEndpoint(): ?string
    {
        if ($this->loopDossierUrl() === null) {
            return null;
        }

        $organization = request()->route('organization') ?? $this->loop->organization?->slug;

        if (! $organization || ! Route::has('organization.dossiers.files.store')) {
            return null;
        }

        return route('organization.dossiers.files.store', [
            'organization' => $organization,
            'dossier' => Dossier::query()->where('loop_id', $this->loop->id)->value('id'),
        ]);
    }

    private ?string $dossierUrlMemo = null;

    private bool $dossierUrlResolved = false;

    /**
     * TASK-1685 — memo de `organizationAiAvailable()`. PRIVE a dessein : une
     * propriete publique voyagerait dans l'instantane Livewire, et un etat de
     * garde recalculable n'a rien a faire dans un instantane lisible cote
     * client. Remis a null a chaque requete, donc relu a chaque requete : si le
     * SuperAdmin desactive l'IA pendant la session, le rendu suivant le voit.
     */
    private ?bool $organizationAiAvailable = null;

    /**
     * TASK-1872 correctif 06 — le prefixe de mention que CE composant a pose.
     *
     * Memorise tel quel pour repondre a une seule question : le texte du
     * composeur est-il encore exactement ce que nous y avons ecrit, ou la
     * personne a-t-elle commence a rediger ? De la reponse depend le droit de
     * le remplacer ou de l'effacer. Comparer a un prefixe RECONSTRUIT aurait
     * echoue des qu'un nom change entre deux rendus.
     *
     * `#[Locked]` : c'est un etat SERVEUR. Si le client pouvait le reecrire,
     * il lui suffirait de le faire coincider avec le brouillon de quelqu'un
     * pour nous faire effacer ce brouillon.
     */
    #[Locked]
    public ?string $mentionAutoTexte = null;

    #[Locked]
    public ?string $mentionAutoId = null;

    public function replyTo(string $messageId): void
    {
        // Repondre renonce a la modification en cours : un seul geste a la fois.
        $this->cancelEdit();

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->with('sender')
            ->first();

        if (! $message) {
            return;
        }

        $this->replyToMessageId = $message->id;
        $this->replyingTo = [
            'body' => $message->isDeleted() ? __('messages.deleted_message_placeholder') : TexteBrut::apercu($message->body, 120),
            'sender_name' => $message->type === 'ai'
                ? $this->aiBubbleLabel($message)
                : ($message->sender?->publicDisplayName() ?? __('messages.member')),
        ];
        // TASK-1308 : le mode herite du parent est un DEFAUT visible dans le
        // composeur, jamais un verrou — voir setComposerMode().
        $this->composerMode = $this->defaultModeForParent($message);

        $this->mentionnerLAuteurDuMessage($message);
    }

    /**
     * TASK-1872 correctif 06 — PREVENIR CELUI A QUI L'ON REPOND, sans
     * fabriquer une seconde notification.
     *
     * Demande de Cyril, 21/11 : « au lieu de creer un nouveau mecanisme de
     * notification, on va faire une astuce : quand on repond, mettre l'alias
     * de l'utilisateur automatiquement, exemple "@Cyril : je suis d'accord
     * avec toi". Ce qui fait que cela creera une notification mais avec le
     * mecanisme existant. »
     *
     * ## Le nom insere n'est pas decoratif, c'est une CLE
     *
     * `mentionsRecadrees()` n'accepte une mention que si le corps contient
     * litteralement `'@'.$candidat['nom']`, ou `nom` vaut
     * `publicDisplayName()`. Ecrire « @Cyril » quand la personne s'affiche
     * « Cyril Lucki » poserait donc un texte sans effet : la notification que
     * toute cette astuce cherche a declencher ne partirait pas. Le prefixe est
     * construit depuis la MEME source que la garde.
     *
     * ## Les quatre refus, tous deja portes ailleurs
     *
     * `mentionablesReels()` exclut deja le compte desactive, le non-affichable
     * dans l'Organization, le non-membre actif, et SOI-MEME — on ne se
     * notifie pas de sa propre reponse. Un message de l'IA n'a pas d'auteur
     * dans cette liste, et n'y entre donc jamais. On ne reecrit aucune de ces
     * regles : on interroge la liste.
     *
     * ## Et on n'ecrase JAMAIS un brouillon
     *
     * L'insertion n'a lieu que si le composeur est vide, ou s'il contient
     * encore exactement le prefixe que nous y avions mis — le cas de qui
     * change de cible sans avoir rien ecrit. Dans ce cas la precedente est
     * RETIREE : sans cela, repondre a A puis a B aurait notifie A, qui n'y
     * etait pour rien.
     */
    private function mentionnerLAuteurDuMessage(LoopMessage $message): void
    {
        $auteur = (string) ($message->sender_id ?? '');

        if ($auteur === '' || $message->type === 'ai') {
            return;
        }

        $mentionnable = collect($this->mentionablesReels())->firstWhere('id', $auteur);

        if ($mentionnable === null) {
            return;
        }

        $corps = $this->body ?? '';

        if (trim($corps) !== '' && $corps !== $this->mentionAutoTexte) {
            return;
        }

        $ancien = $this->mentionAutoId;
        $prefixe = '@'.$mentionnable['nom'].' : ';

        $this->body = $prefixe;
        $this->mentionAutoTexte = $prefixe;
        $this->mentionAutoId = $mentionnable['id'];

        $this->mentionsSelectionnees = array_values(array_unique(array_merge(
            array_values(array_diff($this->mentionsSelectionnees, array_filter([$ancien]))),
            [$mentionnable['id']],
        )));

        // `composer-filled` existe depuis T1622 pour exactement ce cas : une
        // valeur ECRITE PAR LE SERVEUR ne declenche ni `input` ni
        // `message-sent`, donc ni le redimensionnement, ni `hasText` — le
        // bouton d'envoi paraitrait mort devant un texte pourtant visible.
        $this->dispatch('composer-filled');

        // Le composeur tient sa PROPRE liste d'identifiants et la reverse
        // telle quelle a chaque mention choisie : sans cette synchronisation,
        // la premiere mention ajoutee a la main effacerait la notre.
        $this->dispatch('bp-mention-auto', id: $mentionnable['id'], ancien: $ancien);
    }

    /**
     * TASK-1879 (demande Cyril, 22/11) — un membre ne cree pas de categorie
     * de veille ; il la DEMANDE au proprietaire. La Card envoie cet evenement,
     * le composeur se pre-remplit de « @Proprietaire : j'aimerais ajouter une
     * categorie de veille, qui serait » et il n'y a plus qu'a completer.
     *
     * Meme mecanique que la mention automatique d'une reponse (T1872) : la
     * mention est SELECTIONNEE (notification au proprietaire a l'envoi), et
     * `composer-filled` donne le focus avec le curseur en fin de texte. Un
     * brouillon deja ecrit n'est jamais efface : la phrase s'ajoute dessous.
     * Rien n'est envoye : c'est la personne qui envoie.
     */
    #[On('veille-suggerer-categorie')]
    public function suggererUneCategorieDeVeille(): void
    {
        $user = auth()->user();

        if (! $user || ! app(LoopWatchService::class)->canCreate($user, $this->loop)) {
            return;
        }

        $proprietaireId = LoopMember::query()
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->where('status', 'active')
            ->where('role', 'owner')
            ->orderBy('created_at')
            ->value('user_id');

        $mentionnable = $proprietaireId === null
            ? null
            : collect($this->mentionablesReels())->firstWhere('id', (string) $proprietaireId);

        $phrase = __('veille.suggest_category_message');
        $texte = $mentionnable !== null ? '@'.$mentionnable['nom'].' : '.$phrase : $phrase;

        $corps = (string) ($this->body ?? '');
        $vierge = trim($corps) === '' || $corps === $this->mentionAutoTexte;

        $this->body = $vierge ? $texte : rtrim($corps)."\n".$texte;

        if ($vierge) {
            // Le texte n'est plus une mention automatique de reponse : la
            // retirer ne doit pas effacer ce que la personne completera.
            $this->mentionAutoTexte = null;
            $this->mentionAutoId = null;
        }

        if ($mentionnable !== null) {
            $this->mentionsSelectionnees = array_values(array_unique(array_merge(
                $this->mentionsSelectionnees,
                [$mentionnable['id']],
            )));
            $this->dispatch('bp-mention-auto', id: $mentionnable['id'], ancien: null);
        }

        $this->dispatch('composer-filled');
    }

    public function cancelReply(): void
    {
        $this->replyToMessageId = null;
        $this->replyingTo = null;
        $this->composerMode = 'normal';

        // TASK-1872 correctif 06 — annuler la reponse retire la mention que
        // nous avions posee, mais SEULEMENT si elle est restee intacte :
        // ce que la personne a ecrit lui appartient.
        if ($this->mentionAutoTexte !== null && ($this->body ?? '') === $this->mentionAutoTexte) {
            $this->body = '';
            $this->dispatch('composer-filled');
            $this->dispatch('bp-mention-auto', id: null, ancien: $this->mentionAutoId);
            $this->mentionsSelectionnees = array_values(
                array_diff($this->mentionsSelectionnees, array_filter([$this->mentionAutoId])),
            );
        }

        $this->mentionAutoTexte = null;
        $this->mentionAutoId = null;
    }

    /**
     * TASK-1308 : selection EXPLICITE du moteur du prochain tour. Ignore
     * silencieusement une valeur inconnue plutot que de lever — un evenement
     * front perime ou un double-clic ne doivent pas casser le composeur.
     */
    public function setComposerMode(string $mode): void
    {
        if (! in_array($mode, self::COMPOSER_MODES, true)) {
            return;
        }

        $this->composerMode = $mode;
    }

    /**
     * TASK-1309 : les DEUX actions existantes — « Demander a l'IA » et
     * « Consulter les Dossiers » — deviennent deux interrupteurs qui se
     * combinent. Quatre etats accessibles sans troisieme bouton et sans
     * redesign : aucun -> normal, IA -> ia, Dossiers -> dossiers, les deux ->
     * ia_dossiers. Le clic sur un moteur DEJA actif l'eteint, ce qui donne
     * enfin son sens au « × » que ces boutons affichaient deja.
     *
     * Ignore une valeur inconnue en silence, comme `setComposerMode()` : un
     * evenement front perime ne doit pas casser le composeur.
     */
    public function toggleComposerEngine(string $engine): void
    {
        if (! in_array($engine, ['ia', 'dossiers'], true)) {
            return;
        }

        $active = $this->activeEngines();
        $active[$engine] = ! ($active[$engine] ?? false);

        $this->composerMode = match (true) {
            $active['ia'] && $active['dossiers'] => 'ia_dossiers',
            $active['ia'] => 'ia',
            $active['dossiers'] => 'dossiers',
            default => 'normal',
        };
    }

    /**
     * Les moteurs actuellement selectionnes, derives du mode — jamais un
     * second etat a maintenir en parallele de `$composerMode`.
     *
     * @return array{ia: bool, dossiers: bool}
     */
    public function activeEngines(): array
    {
        return [
            'ia' => in_array($this->composerMode, ['ia', 'ia_dossiers'], true),
            'dossiers' => in_array($this->composerMode, ['dossiers', 'ia_dossiers'], true),
        ];
    }

    /**
     * TASK-1308 : le mode PRESELECTIONNE quand on repond a `$parent` — un
     * message humain retombe toujours sur `normal` (section 16 : le mode
     * Dossiers/IA reste possible, mais volontaire, jamais herite d'un
     * humain) ; un message IA herite son propre moteur.
     */
    private function defaultModeForParent(LoopMessage $parent): string
    {
        if ($parent->type !== 'ai') {
            return 'normal';
        }

        return match ($this->resolvedAiMode($parent)) {
            'rag' => 'dossiers',
            'llm_rag' => 'ia_dossiers',
            // TASK-1619 — repondre a un assistant ne preselectionne AUCUN
            // moteur du composeur : le plugin n'en est pas un, et heriter
            // `ia` ferait partir la reponse chez un autre moteur que celui a
            // qui le membre croit parler.
            LoopMultiAiPublisher::AI_MODE => 'normal',
            default => 'ia',
        };
    }

    /**
     * TASK-1308 : `ai_mode` est le discriminant canonique ('llm'|'rag'),
     * ecrit par les deux moteurs unifies. Les messages IA anterieurs a cette
     * TASK n'ont pas cette cle : leur `action` historique (knowledge /
     * slash_ia / continuation / ask / answer) permet de deriver le meme
     * discriminant sans migration de donnees.
     *
     * TASK-1309 : troisieme valeur `llm_rag` (mode IA + Dossiers). Aucun
     * message anterieur ne peut la porter — elle n'a donc pas de derivation
     * historique, et n'en aura jamais besoin.
     */
    private function resolvedAiMode(LoopMessage $message): string
    {
        $mode = $message->metadata['ai_mode'] ?? null;

        // TASK-1619 — `multi_ai` rejoint le vocabulaire. Comme `llm_rag` en
        // son temps, aucun message anterieur ne peut le porter : il n'a donc
        // aucune derivation historique a prevoir.
        if (in_array($mode, ['llm', 'rag', 'llm_rag', LoopMultiAiPublisher::AI_MODE], true)) {
            return $mode;
        }

        $action = $message->metadata['action'] ?? null;

        return in_array($action, ['knowledge', 'slash_ia', 'continuation', 'dossiers'], true) ? 'rag' : 'llm';
    }

    /**
     * TASK-1308 : identite tenant-generique d'une bulle IA — jamais
     * « Facilitateur IA », jamais un nom d'Organization code en dur.
     */
    /**
     * L'identite de bulle, exposee a la VUE. (TASK-1619)
     *
     * Publique parce que le blade la reclame : il en portait une copie, et une
     * copie est un correctif qui n'arrive pas a destination.
     */
    public function bubbleLabelFor(LoopMessage $message): string
    {
        return $this->aiBubbleLabel($message);
    }

    /**
     * Le LIBELLE DU BADGE d'une bulle IA, ou `null` pour laisser la carte
     * fermee du composant decider. (TASK-1619)
     *
     * Ne rend quelque chose que pour les assistants : partout ailleurs, le
     * badge reste ce qu'il etait, et un mode inconnu continue de ne produire
     * aucun badge plutot qu'un badge menteur (doctrine T1312).
     */
    public function bubbleBadgeFor(LoopMessage $message): ?string
    {
        $assistant = $message->metadata['assistant_key'] ?? null;

        if ($message->type !== 'ai' || ! is_string($assistant)) {
            return null;
        }

        return $this->resolvedAiMode($message) === LoopMultiAiPublisher::AI_MODE
            ? app(LoopAiAssistants::class)->label($assistant)
            : null;
    }

    private function aiBubbleLabel(LoopMessage $message): string
    {
        // TASK-1619 — trois assistants dans un meme fil ne se distinguent que
        // par leur NOM. « Organization · IA » sur les trois donnerait a lire
        // trois bulles identiques qui se contredisent poliment. L'Organization
        // reste le locuteur — la doctrine T1308 tient, elle est seulement
        // precisee d'un cran.
        $assistant = $message->metadata['assistant_key'] ?? null;

        if ($this->resolvedAiMode($message) === LoopMultiAiPublisher::AI_MODE && is_string($assistant)) {
            $orgName = $this->loop->organization?->name ?? config('app.name', 'BouclePro');

            return $orgName.' · '.app(LoopAiAssistants::class)->label($assistant);
        }

        return $this->aiIdentity($this->resolvedAiMode($message));
    }

    /**
     * TASK-1316 : l'identite affichee d'un moteur — « Organization · Mode ».
     *
     * Extraite d'`aiBubbleLabel()` parce qu'elle sert desormais AUSSI a une
     * ligne qui n'a pas de message a lui : le signal « une reponse est en
     * cours ». Un tour annonce sous une identite puis publie sous une autre
     * serait une promesse trahie ; il n'y a donc qu'un seul endroit ou elle
     * s'ecrit.
     *
     * @param  string  $aiMode  le discriminant canonique T1312 ('llm'|'rag'|'llm_rag')
     */
    private function aiIdentity(string $aiMode): string
    {
        $orgName = $this->loop->organization?->name ?? config('app.name', 'BouclePro');

        return $orgName.' · '.match ($aiMode) {
            'rag' => __('loops.dossiers_mode_label'),
            'llm_rag' => __('loops.hybrid_mode_label'),
            default => __('loops.ia_mode_label'),
        };
    }

    public function updatedPhoto(): void
    {
        if (! $this->photo) {
            return;
        }
        $validator = validator(['photo' => $this->photo], ['photo' => 'image|max:10240']);
        if ($validator->fails()) {
            $this->photo = null;
            $this->addError('photo', __('messages.invalid_file'));
        }
    }

    /**
     * Whether this person may add to the conversation right now.
     *
     * Was six copies of the same three conditions. The fourth — an archived Loop
     * is read-only — would have had to be added to all six, and the next
     * contributor would have had five chances to forget it.
     *
     * Reading is unaffected: `$isMember` still gates what the panel shows, so an
     * archived Loop keeps its history visible to the people who could see it.
     */
    private function canContribute(?User $user): bool
    {
        return $user !== null
            && ! $user->isDeactivated()
            && $this->isMember
            && app(LoopLifecycleService::class)->isWritable($this->loop);
    }

    /**
     * TASK-1772 — le plafond de mentions par message.
     *
     * Arbitrage Cyril : **dix**, et un refus EXPLICITE au-dela, jamais une
     * troncature. Tronquer ne previendrait pas quelqu'un que l'auteur croit
     * avoir prevenu — un silence pire que l'erreur.
     *
     * Une Boucle de quinze personnes ne doit pas pouvoir produire quinze
     * courriels d'un seul geste : ce serait `@tous` deguise, que le CDC a
     * ecarte (D6).
     */
    public const MENTIONS_MAX = 10;

    /**
     * TASK-1797 — le TOKEN litteral de la mention collective.
     *
     * Jamais traduit : c'est une commande ecrite dans le corps du message,
     * pas un libelle d'interface. `MENTION_ALL_TOKEN` est la seule chaine qui
     * doit changer si le token change un jour, et elle est partagee par la
     * detection serveur (`corpsContientMentionTous()`) et le rendu de la
     * bulle (`loop-chat.blade.php`, qui la pousse dans `mention-names`).
     */
    public const MENTION_ALL_TOKEN = 'tous';

    /**
     * TASK-1797 — seuls le proprietaire et l'animateur de CETTE Boucle.
     *
     * Calculee UNE FOIS, aux cotes de `$mentionables` (meme methode,
     * `rafraichirMentionables()`) : meme discipline de cout que T1772, pour
     * la meme raison — `wire:poll.3s` la recalculerait sinon trente fois par
     * minute par spectateur, pour un role qui ne change presque jamais.
     *
     * Elle ne sert QU'A L'AFFICHAGE (montrer ou cacher l'option « Tous les
     * membres » dans le composeur). Elle n'est JAMAIS lue pour autoriser
     * l'envoi : `sendMessage()` et `saveEdit()` re-interrogent la base a
     * chaque fois, exactement comme `mentionsRecadrees()` ne fait jamais
     * confiance a `mentionsSelectionnees`. Une valeur perimee ici degraderait
     * l'affichage, jamais la securite.
     */
    #[Locked]
    public bool $peutMentionnerTous = false;

    /**
     * Les personnes mentionnables, calculees UNE FOIS au montage.
     *
     * `#[Locked]` : le navigateur ne doit pas pouvoir y ajouter quelqu'un. Et
     * la calculer dans `render()` couterait une requete TOUTES LES TROIS
     * SECONDES par spectateur (`wire:poll.3s`), pour une liste qui ne change
     * presque jamais. Elle est donc rafraichie sur l'evenement qui existe
     * deja : `loop-members-changed`, emis par `LoopMembersCard` et jusqu'ici
     * ecoute par personne.
     *
     * @var list<array{id: string, nom: string}>
     */
    #[Locked]
    public array $mentionables = [];

    /**
     * TASK-1772 — la carte `identifiant => nom`, pour le RENDU des bulles.
     *
     * Distincte de `$mentionables`, et ce n'est pas un doublon : celle-la
     * EXCLUT le lecteur (on ne se mentionne pas soi-meme), tandis que
     * celle-ci l'INCLUT — sinon ma propre mention serait la seule a ne pas
     * etre mise en valeur pour moi, c'est-a-dire precisement celle qui
     * compte le plus.
     *
     * Elle evite aussi un N+1 : la bulle ne va pas chercher les noms, on les
     * lui donne.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $nomsPourMentions = [];

    /**
     * Ce que le navigateur PRETEND avoir mentionne.
     *
     * Volontairement NON verrouillee : c'est une saisie. Elle est re-cadree
     * au serveur a l'envoi, et rien de ce qui vient d'ici n'est cru sur
     * parole — voir `mentionsRecadrees()`.
     *
     * @var list<string>
     */
    public array $mentionsSelectionnees = [];

    /**
     * Re-cadrage SERVEUR de ce que le navigateur a envoye.
     *
     * Deux gardes, et la seconde est la moins evidente :
     *
     * 1. **Intersection avec les membres ACTIFS de CETTE Boucle**, dans SON
     *    Organization. Precedent explicite : `LoopMembersCard::add()` —
     *    « quoi qu'ait envoye le navigateur, seuls les candidats reels de
     *    CETTE Organization sont retenus ».
     * 2. **Le nom doit reellement figurer dans le corps.** Sans elle, un POST
     *    forge notifierait n'importe quel co-membre sans qu'aucun `@`
     *    n'apparaisse dans le message — la personne recevrait un courriel
     *    disant qu'on l'a mentionnee, et ne trouverait rien. La regle vit au
     *    SERVEUR et pas dans la vue : corriger la seule vue laisse passer un
     *    POST forge.
     *
     * @return list<string>
     */
    private function mentionsRecadrees(string $corps): array
    {
        $demandes = array_values(array_unique(array_filter(
            array_map(fn ($id) => is_string($id) ? $id : null, $this->mentionsSelectionnees),
        )));

        if ($demandes === []) {
            return [];
        }

        $reels = collect($this->mentionablesReels())->keyBy('id');

        return array_values(array_filter($demandes, function (string $id) use ($reels, $corps): bool {
            $candidat = $reels->get($id);

            if ($candidat === null) {
                return false;
            }

            return str_contains($corps, '@'.$candidat['nom']);
        }));
    }

    /**
     * Les membres actifs de la Boucle, hors l'auteur, lisibles.
     *
     * Trois exclusions, toutes deja portees par le modele : compte desactive,
     * non affichable dans l'Organization, et soi-meme — on ne se mentionne
     * pas (meme regle que `notifierAjoutDirect()` en T1761, qui ne notifie
     * pas l'acteur de son propre geste).
     *
     * @return list<array{id: string, nom: string}>
     */
    private function mentionablesReels(): array
    {
        $moi = auth()->id();

        return User::query()
            ->whereIn(
                'id',
                LoopMember::query()
                    ->where('loop_id', $this->loop->id)
                    ->where('organization_id', $this->loop->organization_id)
                    ->where('status', 'active')
                    ->pluck('user_id'),
            )
            ->whereKeyNot($moi)
            ->get()
            ->reject(fn (User $u) => $u->isDeactivated())
            // `publicDisplayName()` et non une concatenation maison : c'est
            // la MEME fonction que `LoopMembersCard` emploie pour afficher ces
            // personnes. Un test qui re-derive la regle d'une vue finit par
            // diverger d'elle — et ici, c'est pire : le nom sert de garde.
            // TASK-1942 C6b (demande Cyril, 09/12) — triées par PRÉNOM, avec
            // l'avatar : même ordre et même pastille que le pop-up commun
            // (`AnnuaireDesMentions`).
            ->sortBy(fn (User $u) => AnnuaireDesMentions::normaliser((string) ($u->first_name ?: $u->publicDisplayName())).' '.AnnuaireDesMentions::normaliser((string) $u->name))
            ->map(fn (User $u) => ['id' => (string) $u->getKey(), 'nom' => trim($u->publicDisplayName()), 'avatar' => (string) $u->avatar_url])
            ->reject(fn (array $m) => $m['nom'] === '')
            ->values()
            ->all();
    }

    /**
     * TASK-1942 C6b (demande Cyril, 09/12) — la source du pop-up commun
     * « Mentionner membres » : l'annuaire unique (`MentionController`),
     * limité aux membres de CETTE Boucle, chiffré par le serveur.
     *
     * @var array{url: string, contexte: string}|null
     */
    #[Locked]
    public ?array $sourceMentions = null;

    /**
     * TASK-1797 — l'AUTORITE serveur sur `@tous`, re-derivee depuis la base.
     *
     * Deliberement PAS `LoopPermissionResolver::can()`. Ce resolveur accorde
     * `is_admin` et l'administrateur d'Organization a toute permission AVANT
     * meme de regarder le role (ses etapes 3 et 4) — c'est voulu pour la
     * plupart des permissions de Boucle, mais le CDC T1797 l'exclut
     * explicitement ici : « ne pas donner automatiquement ce droit a un
     * administrateur qui n'est ni proprietaire ni animateur de CETTE
     * Boucle ». Passer par le resolveur commun aurait installe exactement
     * l'exception qu'on refuse.
     *
     * Les quatre gardes, toutes necessaires :
     *
     * 1. compte actif, non banni ;
     * 2. adhesion ACTIVE a CETTE Boucle, dans SON Organization — une
     *    adhesion d'une autre Boucle, meme active, ne compte pas ;
     * 3. role CANONIQUE owner/facilitator, alias historiques resolus par
     *    `LoopRoleRegistry` (donc `moderator` compte comme `facilitator`) ;
     * 4. rien d'autre : un simple membre, un visiteur ou un administrateur
     *    qui n'est ni l'un ni l'autre ICI est refuse.
     */
    private function calculerPeutMentionnerTous(User $utilisateur): bool
    {
        if ($utilisateur->isDeactivated()) {
            return false;
        }

        $membership = LoopMember::query()
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->where('user_id', $utilisateur->id)
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            return false;
        }

        $role = app(LoopRoleRegistry::class)->canonical($membership->role);

        return in_array($role, [LoopRoleRegistry::OWNER, LoopRoleRegistry::FACILITATOR], true);
    }

    /**
     * TASK-1797 — le token `@tous` est-il REELLEMENT ecrit dans ce texte ?
     *
     * Mot ENTIER (`\b`) : `@tousled` ou `@Toussaint` ne doivent jamais
     * declencher la commande — meme discipline que `mentionsRecadrees()`,
     * qui ne fait confiance qu'a ce qui est effectivement ecrit dans le
     * corps, jamais a une intention annoncee par le navigateur.
     */
    private function corpsContientMentionTous(string $corps): bool
    {
        return (bool) preg_match('/@'.self::MENTION_ALL_TOKEN.'\b/ui', $corps);
    }

    /**
     * Les mentions candidates a l'edition d'un message.
     *
     * Celles deja enregistrees, PLUS tous les mentionnables : une edition peut
     * en ajouter. Le filtrage reel est fait par `mentionsRecadrees()`, qui ne
     * garde que les noms presents dans le nouveau corps.
     *
     * @return list<string>
     */
    private function mentionsDejaEnregistrees(LoopMessage $message): array
    {
        $deja = $message->metadata['mentions'] ?? [];
        $deja = is_array($deja) ? array_values(array_filter($deja, 'is_string')) : [];

        return array_values(array_unique(array_merge(
            $deja,
            array_column($this->mentionables, 'id'),
        )));
    }

    /**
     * TASK-1772 (recette Cyril, 06/11) — L'APERCU D'ANNUAIRE, AU CLIC SUR
     * L'AVATAR.
     *
     * « Quand on clique sur cet avatar on puisse avoir un pop-up, qui va
     * permettre de voir un apercu de sa card d'annuaire. »
     *
     * ## Pourquoi un identifiant et pas la fiche entiere
     *
     * Cette propriete voyage dans le snapshot Livewire, donc dans le HTML de
     * la page, a chaque `wire:poll.3s`. Y ranger la bio, la structure et le
     * slogan de quelqu'un, c'est les faire voyager trente fois par minute pour
     * un panneau ferme. On ne garde que l'identifiant ; la fiche se relit au
     * rendu, sous les permissions du moment.
     *
     * C'est la meme discipline que `NotificationTargetResolver` : une
     * notification ne porte qu'un `object_id`, et la cible est reconstruite au
     * clic. Rien d'ancien ne se reaffiche.
     *
     * ## Les quatre portes, et pourquoi aucune n'est de trop
     *
     * 1. **lire ce fil** — sans adhesion, cette Boucle ne se lit pas ;
     * 2. **la personne existe et n'est pas desactivee** ;
     * 3. **elle est AFFICHABLE dans l'Organization courante** — exactement la
     *    porte que l'avatar franchit deja dans la vue. Si l'avatar est
     *    decoratif, l'apercu n'existe pas non plus ;
     * 4. **elle a un lien avec CETTE Boucle** — membre actif, ou auteur d'un
     *    message. Sans elle, un identifiant forge ouvrirait la fiche de
     *    n'importe qui de l'Organization. L'annuaire les montre deja, certes,
     *    mais une surface ne doit pas offrir plus que ce qu'elle affiche :
     *    c'est ce qui la rend verifiable.
     *
     * Un refus est SILENCIEUX et ferme le panneau. Il n'y a rien a dire a
     * quelqu'un qui forge un identifiant, et un message d'erreur distinguerait
     * « inconnu » de « non affichable » — soit exactement l'information qu'on
     * ne veut pas donner.
     */
    public function ouvrirApercuMembre(string $userId): void
    {
        $this->apercuMembreId = null;

        if (! $this->isMember) {
            return;
        }

        $organisation = currentOrganization();

        if ($organisation === null) {
            return;
        }

        $membre = User::query()->whereKey($userId)->first();

        if ($membre === null || $membre->isDeactivated() || ! $membre->isDisplayableIn($organisation)) {
            return;
        }

        $lieAuFil = LoopMember::query()
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->where('user_id', $membre->getKey())
            ->where('status', 'active')
            ->exists()
            || LoopMessage::query()
                ->withoutGlobalScope(BelongsToOrganizationScope::class)
                ->where('loop_id', $this->loop->id)
                ->where('organization_id', $this->loop->organization_id)
                ->where('sender_id', $membre->getKey())
                ->exists();

        if (! $lieAuFil) {
            return;
        }

        $this->apercuMembreId = (string) $membre->getKey();
    }

    /**
     * Les deux liens de l'apercu, et le fait que la fiche soit VIDE.
     *
     * ## Pourquoi ce calcul n'est pas reste dans la vue
     *
     * Deux raisons, et la seconde est un defaut silencieux.
     *
     * 1. L'annuaire bati ses liens sur `request()->route('organization')`.
     *    Dans une page rendue, c'est juste. Dans un RE-RENDU Livewire, la
     *    route courante est celle de `/livewire/update` : le parametre est
     *    `null`, la route retombe sur sa forme SANS prefixe, et
     *    `ResolveUrlOrganization` lie alors l'Organization PAR DEFAUT. Le lien
     *    « Ecrire » menait donc ailleurs des le premier rafraichissement —
     *    sans erreur, sans rien signaler. Le repli sur l'Organization de la
     *    Boucle, lui, ne change pas d'une requete a l'autre : c'est le meme
     *    choix que `loopAiUrl()` plus haut.
     * 2. Le bloc `@php … @endphp` qu'il aurait fallu dans la vue a casse le
     *    gabarit entier — voir le commentaire de `loop-chat.blade.php`.
     *
     * @return array{profil: string, ecrire: string, vide: bool}|null
     */
    public function apercuMembreLiens(): ?array
    {
        $membre = $this->apercuMembre;

        if ($membre === null) {
            return null;
        }

        $organization = request()->route('organization') ?? $this->loop->organization?->slug;
        // `…Segment` et non `$cle` : c'est la convention que la garde
        // `TASK1693WriteToMemberTest` lit pour distinguer un SEGMENT D'URL
        // deja calcule d'un modele brut passe a `route()`. Elle avait raison
        // de rougir — la ligne, telle quelle, ne disait pas laquelle des deux
        // choses elle portait.
        $cleSegment = $membre->profileRouteKey();

        return [
            'profil' => $organization && Route::has('organization.profile.show')
                ? route('organization.profile.show', ['organization' => $organization, 'user' => $cleSegment])
                : route('profile.show', $cleSegment),
            'ecrire' => $organization && Route::has('organization.messages.with')
                ? route('organization.messages.with', ['organization' => $organization, 'user' => $cleSegment])
                : route('messages.with', $cleSegment),
            // « Rien a montrer » n'est pas « pas de bio » : une fiche sans bio
            // mais avec une structure et un slogan dit deja quelque chose.
            'vide' => blank($membre->bio)
                && blank($membre->slogan)
                && blank($membre->public_location)
                && ! (structureIsShown() && filled($membre->structure)),
        ];
    }

    public function fermerApercuMembre(): void
    {
        $this->apercuMembreId = null;
    }

    /**
     * La fiche a afficher, relue a CHAQUE rendu.
     *
     * Elle repasse par `ouvrirApercuMembre()` — la meme porte, les memes
     * quatre controles — plutot que de faire confiance a l'identifiant deja
     * pose : entre l'ouverture du panneau et le `wire:poll` suivant, la
     * personne peut avoir quitte la Boucle ou l'Organization. Le panneau se
     * referme alors tout seul, au lieu de continuer a montrer une fiche a
     * laquelle le lecteur n'a plus droit.
     */
    public function getApercuMembreProperty(): ?User
    {
        if ($this->apercuMembreId === null) {
            return null;
        }

        $identifiant = $this->apercuMembreId;
        $this->ouvrirApercuMembre($identifiant);

        return $this->apercuMembreId === null
            ? null
            : User::query()->whereKey($identifiant)->first();
    }

    /** Rafraichir la liste quand la composition de la Boucle change. */
    #[On('loop-members-changed')]
    public function rafraichirMentionables(): void
    {
        $this->mentionables = $this->mentionablesReels();

        $moi = auth()->user();
        $noms = collect($this->mentionables)->pluck('nom', 'id')->all();

        if ($moi !== null) {
            $noms[(string) $moi->getKey()] = trim($moi->publicDisplayName());
        }

        $this->nomsPourMentions = $noms;

        if ($moi !== null && $this->sourceMentions === null) {
            $this->sourceMentions = [
                'url' => route('mentions.membres', [], false),
                'contexte' => (new ContexteDeMention(
                    (string) $this->loop->organization_id,
                    (string) $moi->getKey(),
                    ContexteDeMention::BOUCLES,
                    [(string) $this->loop->getKey()],
                    [],
                    self::MENTIONS_MAX,
                ))->jeton(),
            ];
        }

        // TASK-1797 — re-derive a chaque fois que la composition de la Boucle
        // change, jamais lue depuis une propriete recopiee. Affichage
        // seulement : voir le docblock de la propriete.
        $this->peutMentionnerTous = $moi !== null && $this->calculerPeutMentionnerTous($moi);

        // TASK-1910 C7 — le composeur garde sa liste dans l'etat Alpine :
        // la lui renvoyer, sinon le membre ajoute n'est mentionnable qu'apres
        // un rechargement de la page.
        $this->dispatch('bp-mentionables', liste: array_values($this->mentionables), tous: $this->peutMentionnerTous);
    }

    public function sendMessage(LoopMessageService $service): void
    {
        if ($this->enregistrerLaModification()) {
            return;
        }

        $this->validate([
            // TASK-1910 C2 — jusqu'a 4 images (`photos`), avec ou sans texte.
            'body' => 'required_without_all:photo,photos|string|max:5000',
            'photo' => 'nullable|image|max:10240',
        ] + $this->reglesDesPhotos(), [
            'body.required_without_all' => __('messages.body_or_image_required'),
        ]);

        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        // TASK-1308 : le moteur du tour est le mode EXPLICITE du composeur,
        // jamais un texte special dans le corps (`/ia` retire) ni une
        // auto-detection du parent (`continuationParent()` retiree). Une
        // Boucle agent exclut les deux moteurs : son agent (T-2) repond deja
        // a chaque message — une seconde IA serait une seconde depense.
        // TASK-1772 — le plafond, verifie AVANT d'ecrire quoi que ce soit.
        // Un refus explicite, jamais une troncature : tronquer ne previendrait
        // pas quelqu'un que l'auteur croit avoir prevenu.
        if (count(array_unique($this->mentionsSelectionnees)) > self::MENTIONS_MAX) {
            $this->addError('body', __('loops.mentions_too_many', ['max' => self::MENTIONS_MAX]));

            return;
        }

        // TASK-1797 — le token est re-derive du corps REELLEMENT envoye, et
        // l'autorisation est re-interrogee EN BASE : ni l'un ni l'autre ne
        // vient d'une propriete que le navigateur aurait pu renvoyer. Un
        // refus est EXPLICITE et n'ecrit rien — ni message, ni notification,
        // exactement comme le plafond de dix mentions juste au-dessus.
        $mentionTousDemandee = $this->corpsContientMentionTous($this->body);

        if ($mentionTousDemandee && ! $this->calculerPeutMentionnerTous($user)) {
            $this->addError('body', __('loops.mention_all_unauthorized'));

            return;
        }

        $mode = $this->loop->isAiAgent() ? 'normal' : $this->composerMode;

        if ($mode !== 'normal' && trim($this->body) === '') {
            // Une image seule ne pose pas de question : les modes IA et
            // Dossiers exigent un texte, la meme regle que l'ancien modal
            // Dossiers (`loops.knowledge_question_required`).
            $this->addError('body', __('loops.knowledge_question_required'));

            return;
        }

        // TASK-1311 : publication du message humain PUIS reponse du moteur —
        // les deux moities d'un meme tour, qui doivent tenir sous un seul
        // verrou. Rendu ici sous forme de fermeture pour cette seule raison ;
        // le corps n'a pas change.
        $tour = function () use ($service, $mode, $user, $mentionTousDemandee): bool {
            try {
                // TASK-1910 C2 — chaque image suit le pipeline existant
                // (WebP, disque public) ; la 1re reste `image_path`, la liste
                // complete va dans `metadata.images` des qu'il y en a deux.
                $images = array_map(
                    fn ($fichier) => $this->storeImage($fichier, 'loop-messages'),
                    $this->imagesAEnvoyer($this->photo),
                );
                $imagePath = $images[0] ?? null;
                $this->photo = null;
                $this->photos = [];

                $url = UrlPreviewService::extractFirstUrl($this->body);
                $preview = $url ? app(UrlPreviewService::class)->fetchPreview($url) : null;

                $metadata = $preview !== null ? ['url_preview' => $preview] : null;

                if ($mode !== 'normal') {
                    $metadata = ($metadata ?? []) + ['requested_mode' => $mode];
                }

                if (count($images) > 1) {
                    $metadata = ($metadata ?? []) + ['images' => $images];
                }

                $question = trim($this->body);

                // TASK-1772 — re-cadrage SERVEUR : rien de ce que le
                // navigateur a envoye n'est cru sur parole.
                $mentions = $this->mentionsRecadrees($this->body);

                // TASK-1797 — l'union des destinataires EXPLICITES et de ceux
                // de `@tous`, deduplique AVANT l'appel : c'est ce qui donne
                // gratuitement « aucun doublon si `@tous` et une mention
                // individuelle figurent dans le meme texte » — la meme
                // personne ne sera emise qu'UNE fois pour ce message.
                if ($mentionTousDemandee) {
                    $destinatairesTous = $this->mentionablesReels();

                    // Jamais de troncature silencieuse. 50 est le maximum
                    // documente de membres par Boucle (49 destinataires,
                    // l'auteur excepte) ; le depasser est une anomalie
                    // d'ailleurs, pas une raison de couper la liste — on
                    // notifie tout le monde quand meme et on le signale.
                    if (count($destinatairesTous) + 1 > 50) {
                        Log::warning('loop.mention_all.over_capacity', [
                            'loop_id' => (string) $this->loop->id,
                            'actifs' => count($destinatairesTous) + 1,
                        ]);
                    }

                    $mentions = array_values(array_unique(array_merge(
                        $mentions,
                        array_column($destinatairesTous, 'id'),
                    )));

                    $metadata = ($metadata ?? []) + ['mention_all' => true];
                }

                $message = $service->sendUserMessage($this->loop, $user, $this->body, $metadata, $this->replyToMessageId, $imagePath, $mentions);
                $this->body = '';
                $this->mentionsSelectionnees = [];
                $this->cancelReply();
            } catch (\RuntimeException) {
                $this->addError('body', 'Impossible d\'envoyer le message.');

                return false;
            }

            if ($question !== '') {
                match ($mode) {
                    'ia' => $this->respondWithAi($message, $question, $user),
                    'dossiers' => $this->respondWithDossiers($message, $question, $user),
                    // TASK-1309 : un SEUL tour, un seul appel de generation —
                    // « IA + Dossiers » n'est pas « IA puis Dossiers », ce serait
                    // deux reponses et deux depenses.
                    'ia_dossiers' => $this->respondWithHybrid($message, $question, $user),
                    // TASK-1620 — les 3 assistants partent d'ICI, et de nulle
                    // part ailleurs : apres que le message humain a ete publie,
                    // sous le meme verrou, au meme rang que les autres moteurs.
                    self::MODE_MULTI_AI => $this->respondWithMultiAi($message, $question, $user),
                    default => null,
                };
            }

            return true;
        };

        // TASK-1620 — le mode 3 IA est ONE-SHOT, contrairement aux autres.
        //
        // IA et Dossiers restent armes d'un message a l'autre : c'est leur
        // comportement depuis T1308 et on n'y touche pas. Trois generations
        // par envoi, elles, ne doivent PAS se reconduire en silence — un
        // membre qui a demande trois regards une fois n'a pas demande a en
        // payer trois a chaque phrase. Le desarmement a lieu AVANT le tour :
        // meme si la generation echoue, le mode ne reste pas arme.
        if ($mode === self::MODE_MULTI_AI) {
            $this->composerMode = 'normal';
        }

        if ($mode === 'normal') {
            // Aucun moteur, aucune depense : rien a verrouiller. Un tour NORMAL
            // doit rester exactement ce qu'il etait.
            if (! $tour()) {
                return;
            }
        } else {
            // TASK-1311 : le verrou est pris ICI, AVANT que le message humain
            // n'existe.
            //
            // Le poser seulement dans le service bloquerait bien la seconde
            // generation, mais les DEUX messages humains auraient deja ete
            // publies : le fil mentirait sur ce que l'utilisateur a fait, et le
            // contrat produit dit « double clic -> UN message humain ».
            //
            // `AiTurnLock` est reentrant dans une meme requete : le service
            // reprendra ce meme verrou sans echouer sur lui-meme. Et il garde
            // SA prise — c'est elle, et non celle-ci, qui protege le FAB, le
            // chemin herite et tout appel forge. L'UI n'est jamais la garantie.
            try {
                if (! AiTurnLock::run($this->loop, $user, $tour)) {
                    return;
                }
            } catch (\RuntimeException $exception) {
                // Un tour est deja en cours pour ce membre dans cette Boucle,
                // ou ce declencheur a deja sa reponse. Le message humain n'a PAS
                // ete cree : c'est tout l'interet de verrouiller si tot.
                $this->addError('body', $exception->getMessage());

                return;
            }
        }

        $this->syncNewerMessages();
        $this->dispatch('message-sent');
    }

    /**
     * Mode IA du composeur unifie (TASK-1308) : reponse LLM directe au
     * message HUMAIN deja persiste. Le contexte de fil (reply_to_id, s'il
     * existe) est construit par `ChatLoopAiService::respondInThread()` via
     * `AiConversationContextBuilder` — jamais reconstruit ici.
     */
    private function respondWithAi(LoopMessage $message, string $question, User $user): void
    {
        try {
            app(ChatLoopAiService::class)->respondInThread($this->loop, $user, $question, $message);
        } catch (\RuntimeException $exception) {
            // AiRefusedException comprise : son message est le message
            // produit (credit epuise, budget atteint, IA non configuree).
            $this->addError('body', $exception->getMessage());
        }
    }

    /**
     * Mode Dossiers du composeur unifie (TASK-1308, ex-« /ia » T-1299/T-1300).
     *
     * La chaine est celle de « Consulter les Dossiers » (T-1, TASK-1297) :
     * RAG Loop-scoped (TASK-1294), garde economique existante, sources
     * publiques filtrees par `KnowledgeAnswer::publicSource()`. Le message
     * humain etant deja dans le fil, tout echec ici — refus economique,
     * panne provider, aucune source — le CONSERVE et ne publie aucune
     * fausse reponse : l'auteur seul est prevenu, dans le composeur.
     */
    private function respondWithDossiers(LoopMessage $message, string $question, User $user): void
    {
        try {
            // TASK-1595 : le mode Dossiers passe par le moteur documentaire
            // CANONIQUE — celui de « Posez une question a ce Dossier » —, sur
            // le Dossier RACINE de la Boucle. L'adaptateur porte le chemin
            // `loop_chat.dossiers` (C15 : le point d'entree nomme le sien) et
            // le contrat de publication ; il ne decide de rien d'autre.
            $answer = app(LoopDossierAnswerService::class)
                ->answer($this->loop, $user, $question, inThreadTrigger: $message);

            if ($answer->interactionId === null) {
                // Zero source pertinente : rien n'a coute, rien n'est publie
                // (principe T-1) — mais l'auteur doit savoir pourquoi le fil
                // reste muet.
                $this->addError('body', __('loops.knowledge_no_sources'));
            }
        } catch (\RuntimeException $exception) {
            $this->addError('body', $exception->getMessage());
        }
    }

    /**
     * Mode « IA + Dossiers » du composeur unifie (TASK-1309).
     *
     * Meme chaine que le mode Dossiers — meme service, meme RAG loop-scoped,
     * meme garde economique, meme publication — avec la capability
     * `loop_hybrid_answer` et son prompt dedie. Une seule difference visible
     * ici : le mode peut repondre sans aucune source documentaire, donc
     * `interactionId === null` (le refus « zero source ») ne s'y produit
     * jamais ; seuls les refus economiques et les pannes provider restent, et
     * ils conservent le message humain exactement comme les deux autres modes.
     */
    private function respondWithHybrid(LoopMessage $message, string $question, User $user): void
    {
        try {
            app(LoopKnowledgeAnswerService::class)
                ->answerHybrid($this->loop, $user, $question, inThreadTrigger: $message, executionPath: AiExecutionPath::LOOP_CHAT_IA_DOSSIERS);
        } catch (\RuntimeException $exception) {
            $this->addError('body', $exception->getMessage());
        }
    }

    // ────────────────────────────────────────────────────────────────────────
    // TASK-1619 / SLICE E — les 3 assistants IA dans ChatLoop
    // ────────────────────────────────────────────────────────────────────────

    /**
     * Le plugin est-il utilisable ICI ?
     *
     * `isEnabled()` reconfronte la disponibilite de l'Organization a CHAQUE
     * lecture (garde TASK-1616) : retirer l'autorisation eteint toutes les
     * Boucles d'un coup, sans qu'aucune vue ait a le savoir.
     *
     * TASK-1685 : et l'IA doit etre disponible pour l'Organization. Le plugin
     * pouvait etre autorise a un tenant dont les fonctions IA sont DESACTIVEES
     * — deux reglages distincts, dont un seul etait lu ici. Les assistants
     * s'affichaient alors, et `ProviderResolver` refusait au premier clic.
     * Meme doctrine que le docblock de `multiAiAssistants()` juste en dessous :
     * « l'interface doit le refleter plutot que de proposer une action qui
     * n'aboutira pas. »
     */
    public function multiAiAvailable(): bool
    {
        return $this->isMember
            && $this->organizationAiAvailable()
            && app(LoopPluginActivation::class)->isEnabled(LoopAiAssistants::PLUGIN, $this->loop);
    }

    /**
     * TASK-1685 — l'IA est-elle disponible pour l'Organization de cette Boucle ?
     *
     * Delegue a `ProviderResolver::isAvailableFor()`, la MEME autorite que la
     * garde qui refuse reellement l'appel : ce composant ne reecrit aucun
     * predicat. Elle commande les moteurs IA du composeur (`aiEnginesAvailable`
     * dans le gabarit) et les assistants ci-dessus.
     *
     * Ce qu'elle ne commande PAS, et c'est deliberé : le depot de fichiers, la
     * consultation des Dossiers, la publication d'un message, les reactions —
     * rien de cela n'appelle un provider, et masquer des gestes humains parce
     * que l'IA est eteinte serait une regression, pas une garde.
     *
     * Memoise : le gabarit et les deux rangees de boutons (bureau + feuille
     * mobile) interrogent la meme reponse, une lecture par rendu.
     */
    public function organizationAiAvailable(): bool
    {
        return $this->organizationAiAvailable ??= app(ProviderResolver::class)
            ->isAvailableFor((string) $this->loop->organization_id);
    }

    /** @var array<string, bool> TASK-1929 correctif 4 : une lecture par fonction et par rendu. */
    protected array $aiFeatureAllowed = [];

    /**
     * TASK-1929 correctif 4 — la fonction n'est pas coupee pour l'Organization
     * de la Boucle. Meme autorite (`AiFeatureGate`) que le serveur, qui refuse
     * de toute facon : le bouton disparait quand l'appel serait refuse.
     */
    public function aiFeatureAllowed(string $feature): bool
    {
        return $this->aiFeatureAllowed[$feature] ??= AiFeatureGate::allows((string) $this->loop->organization_id, $feature);
    }

    /**
     * Les assistants ACTIFS de cette Boucle, dans l'ordre du catalogue.
     *
     * Un assistant eteint n'a pas de bouton : c'est un reglage de la Boucle, et
     * l'interface doit le refleter plutot que de proposer une action qui
     * n'aboutira pas.
     *
     * @return list<array{key: string, label: string}>
     */
    /**
     * Le modele qui repondra, par role. (TASK-1621)
     *
     * Sert la mire d'attente : « Préparation des arguments "pour"… » ne disait
     * pas QUI prépare, et deux IA differentes se lisaient comme une seule.
     *
     * Le slug est reduit a sa famille — le fournisseur et le palier tarifaire
     * sont du jargon d'administration, pas une information pour un membre.
     * C'est le MEME abregement que dans la bulle, pour que le membre
     * reconnaisse le meme nom d'un bout a l'autre du tour.
     *
     * @return array<string, string>
     */
    public function multiAiModelLabels(): array
    {
        if (! $this->multiAiAvailable()) {
            return [];
        }

        $sortie = [];

        foreach (app(LoopPluginAiModels::class)->describe() as $ligne) {
            $slug = $ligne['model_slug'] ?? null;

            if (! is_string($slug) || trim($slug) === '') {
                continue;
            }

            $famille = trim(explode(':', basename(trim($slug)))[0]);

            if ($famille !== '') {
                $sortie[(string) $ligne['assistant_key']] = $famille;
            }
        }

        return $sortie;
    }

    public function multiAiAssistants(): array
    {
        if (! $this->multiAiAvailable()) {
            return [];
        }

        return array_values(array_map(
            static fn (array $a): array => ['key' => (string) $a['key'], 'label' => (string) $a['label']],
            array_filter(
                app(LoopAiAssistants::class)->describeFor($this->loop),
                static fn (array $a): bool => (bool) ($a['enabled'] ?? true),
            ),
        ));
    }

    // TASK-1620 — `canConfigureMultiAi()` et `multiAiConfigureUrl()` ont ete
    // RETIREES d'ici. Le lien de configuration a quitte le composeur pour le
    // menu « Gerer la Boucle » (`loops/partials/header-actions`), qui
    // interroge directement `LoopPluginActivation::canConfigure()`. Les
    // laisser aurait laisse deux autorites pour une meme question.

    // TASK-1621 — `canSynthesiseAssistants()`, `multiAiSynthesiserLabel()` et
    // `synthesiseAssistants()` ont ete RETIREES avec la fonctionnalite. Le
    // module « Pour / Contre » rend deux regards ; c'est l'humain qui tranche,
    // et plus aucune IA n'en relit une autre.

    /**
     * APRES publication du message humain : on ARME la file, on ne genere pas.
     * (TASK-1621)
     *
     * C'est ici que le decouplage se joue. TASK-1620 lancait les generations
     * dans la MEME requete que la publication : le membre ne voyait donc son
     * propre message qu'a la fin du tour, des dizaines de secondes plus tard.
     * On se contente desormais de noter QUOI lancer, et la requete rend la
     * main immediatement.
     */
    private function respondWithMultiAi(LoopMessage $message, string $question, User $user): void
    {
        $this->multiAiQuestionMessageId = (string) $message->id;
        $this->multiAiQuestion = $question;
        $this->multiAiStates = [];

        // Seuls les roles ACTIFS de cette Boucle. Un role eteint n'entre pas
        // dans la file : une action ne contourne pas un reglage.
        $actifs = array_column($this->multiAiAssistants(), 'key');

        $this->pourContreQueue = array_values(array_filter(
            LoopMultiAiOrchestrator::ROLES,
            static fn (string $role): bool => in_array($role, $actifs, true),
        ));
    }

    /**
     * UN role de la file, sur la requete differee declenchee par le blade.
     *
     * La cle est retiree AVANT tout appel. Ce qui est TESTE, c'est qu'un appel
     * de trop ne regenere rien (la file est vide, on sort). L'ordre lui-meme
     * est une DEFENSE : si l'appel levait sans etre rattrape, la cle resterait
     * en file et le `wire:init` suivant la relancerait — indefiniment, en
     * facturant a chaque tour.
     *
     * Je n'ai pas su ecrire de test qui distingue cet ordre : `executer()`
     * rattrape les `RuntimeException`, et fabriquer un `Throwable` qui lui
     * echappe aurait demande de tordre le code pour le mesurer. La defense
     * reste, sa raison est ecrite ici, et elle n'est pas comptee comme
     * couverte.
     */
    public function runNextPourContre(): void
    {
        $role = array_shift($this->pourContreQueue);

        if ($role === null) {
            return;
        }

        $user = auth()->user();
        $question = trim($this->multiAiQuestion);

        if (! $this->canContribute($user) || ! $this->multiAiAvailable() || $question === '') {
            $this->pourContreQueue = [];

            return;
        }

        $this->executer(
            fn () => app(LoopMultiAiOrchestrator::class)
                ->runOne(
                    $this->loop,
                    $user,
                    $question,
                    $role,
                    AiExecutionPath::LOOP_CHAT_MULTI_AI,
                    // La borne haute du contexte : le message qui a declenche
                    // le tour. POUR et CONTRE tournent dans deux requetes
                    // differees distinctes ; en transmettant le MEME
                    // declencheur, les deux lisent le meme instantane de la
                    // conversation — et aucun ne relit la question, ni la
                    // reponse de l'autre.
                    $this->multiAiQuestionMessageId !== '' ? $this->multiAiQuestionMessageId : null,
                ),
            $user,
            $question,
            publierLaQuestion: false,
        );
    }

    /**
     * L'interrupteur « Pour / Contre ». (TASK-1620, renomme TASK-1621)
     *
     * Il ne declenche RIEN. Il choisit le moteur du PROCHAIN envoi, exactement
     * comme les interrupteurs IA et Dossiers — aucun appel provider, aucune
     * interaction, aucune invocation, aucun message, aucun indicateur
     * d'attente ne doit naitre d'un clic ici.
     *
     * EXCLUSIF a dessein : l'activer eteint IA et Dossiers. Deux regards EN
     * PLUS d'un moteur documentaire seraient trois generations pour un envoi,
     * et personne ne l'a demande.
     */
    public function toggleMultiAiMode(): void
    {
        if (! $this->multiAiAvailable()) {
            return;
        }

        $this->composerMode = $this->composerMode === self::MODE_MULTI_AI
            ? 'normal'
            : self::MODE_MULTI_AI;
    }

    /** Le mode est-il arme pour le prochain envoi ? */
    public function multiAiModeActive(): bool
    {
        return $this->composerMode === self::MODE_MULTI_AI && $this->multiAiAvailable();
    }

    /**
     * « Reessayer », sur clic HUMAIN.
     *
     * Aucun reessai automatique, jamais : un modele sature qu'on rappelle tout
     * seul reste sature et consomme le quota de tout le monde. C'est une
     * personne qui decide que ca vaut la peine de redemander.
     *
     * La question n'est pas republiee — elle est deja dans le fil.
     */
    public function retryAssistant(string $assistantKey): void
    {
        $this->lancerLesAssistants($this->multiAiQuestion, $assistantKey);
    }

    /**
     * TASK-1622 — poser la reformulation proposee DANS LE COMPOSEUR.
     *
     * Ce que ce geste ne fait PAS, et c'est tout le contrat : il n'envoie
     * rien, il ne publie rien, il ne relance aucun tour et il n'appelle aucun
     * provider. Il prepare un texte que le membre relit, modifie s'il veut,
     * et envoie LUI-MEME. L'IA propose, l'humain garde le dernier geste.
     *
     * RIEN NE VOYAGE DEPUIS LE CLIENT : aucun parametre. Le serveur relit sa
     * propre suggestion dans l'etat du tour. C'est plus strict que la
     * doctrine « l'index voyage, jamais le texte » (TASK-1595), puisqu'ici
     * meme l'index reste au serveur — et il n'existe aucune bulle persistee
     * ou relire le texte, l'abstention ne publiant rien.
     *
     * Le composeur deja rempli n'est jamais ecrase en silence : le premier
     * clic demande confirmation, le second remplace.
     */
    public function useSuggestion(): void
    {
        $suggestion = $this->multiAiStates['_hors_sujet']['suggestion'] ?? null;

        if (! is_string($suggestion) || trim($suggestion) === '') {
            return;
        }

        if (trim($this->body) !== '' && ! $this->suggestionEcrasementConfirme) {
            $this->suggestionEcrasementConfirme = true;

            return;
        }

        // Un reply en cours capturerait l'envoi : la reformulation est une
        // nouvelle question du fil. Meme ordre que `askFollowUp()`, et il
        // n'est pas cosmetique — `cancelReply()` remet le mode a `normal`.
        $this->cancelReply();
        $this->composerMode = self::MODE_MULTI_AI;
        $this->body = trim($suggestion);
        $this->suggestionEcrasementConfirme = false;

        // Le composeur est en `wire:model` DIFFERE : une ecriture serveur ne
        // declenche ni `input` ni `message-sent`, donc ni le redimensionnement
        // ni `hasText` — et `hasText` pilote le bouton d'envoi. Sans cet
        // evenement, le membre lirait sa question sans pouvoir l'envoyer.
        $this->dispatch('composer-filled');
    }

    /** Masquer un avertissement qu'on a lu. */
    public function dismissAssistantState(string $assistantKey): void
    {
        unset($this->multiAiStates[$assistantKey]);
    }

    /**
     * Le corps du reessai : UN role, jamais la file entiere.
     *
     * TASK-1621 — cette methode portait une branche « tous les assistants »
     * qui appelait un `run()` disparu avec le pivot. Aucun appelant ne la
     * prenait : elle etait morte, et elle aurait fatal-error le jour ou
     * quelqu'un l'aurait reveillee. Le reessai est un geste humain, sur un
     * role nomme.
     */
    private function lancerLesAssistants(string $question, string $assistantKey): void
    {
        $user = auth()->user();

        if (! $this->canContribute($user) || ! $this->multiAiAvailable()) {
            return;
        }

        if (trim($question) === '') {
            $this->addError('body', __('loops.knowledge_question_required'));

            return;
        }

        $this->executer(
            fn () => app(LoopMultiAiOrchestrator::class)->runOne(
                $this->loop,
                $user,
                $question,
                $assistantKey,
                AiExecutionPath::LOOP_CHAT_MULTI_AI,
                // Meme borne que le tour initial : un reessai lit la
                // conversation telle qu'elle etait AU MOMENT DE LA QUESTION,
                // pas telle qu'elle est devenue depuis — sans quoi le role
                // reessaye redirait la reponse de son voisin.
                $this->multiAiQuestionMessageId,
            ),
            $user,
            $question,
            publierLaQuestion: false,
        );
    }

    /**
     * Executer un tour, publier ce qui a reussi, retenir ce qui a echoue.
     *
     * L'ordre compte : on PUBLIE d'abord. Un membre doit voir les reponses
     * obtenues meme si une autre a echoue — « Demander aux 3 » n'est jamais une
     * transaction atomique ou « une IA echoue donc tout a echoue » (MASTER).
     */
    private function executer(callable $tour, User $user, string $question, bool $publierLaQuestion): void
    {
        try {
            $run = $tour();
        } catch (\RuntimeException $exception) {
            $this->addError('body', $exception->getMessage());

            return;
        }

        $dejaPubliee = $publierLaQuestion ? null : $this->messageQuestion();

        $publie = app(LoopMultiAiPublisher::class)
            ->publish($this->loop, $user, $question, $run, $dejaPubliee);

        if ($publie['question'] !== null) {
            $this->multiAiQuestionMessageId = (string) $publie['question']->id;
        }

        $this->multiAiQuestion = $question;

        // Les echecs, et EUX SEULS, restent a l'ecran. Une reussite efface son
        // ancien avertissement : le reessai a abouti, il n'y a plus rien a dire.
        //
        // TASK-1621 — une reponse ECOURTEE compte ici comme publiee, pas comme
        // echouee. Elle est entree dans le fil et porte son propre badge
        // « Reponse ecourtee » ; y ajouter un encart jaune ferait DEUX
        // signalements pour un seul defaut, dont un qui dit « n'a pas pu
        // repondre » alors que la bulle est juste au-dessus.
        foreach ($run->outcomes as $outcome) {
            if ($outcome->isPublishable()) {
                unset($this->multiAiStates[$outcome->assistantKey]);

                continue;
            }

            // TASK-1621 — la question ne se prete pas a un pour / contre.
            //
            // POUR s'execute AVANT CONTRE : des que le premier s'abstient, le
            // second n'a rien a faire. Vider la file evite un appel provider
            // qui rendrait exactement le meme verdict, et un second encart qui
            // repeterait le premier.
            //
            // La notice est NEUTRE et unique — elle n'est attachee a aucun
            // role : ce n'est pas l'assistant qui a echoue, c'est la question
            // qui n'a pas de camps.
            if ($outcome->isNotApplicable()) {
                $this->pourContreQueue = [];
                $this->multiAiStates = ['_hors_sujet' => [
                    'status' => 'not_applicable',
                    'label' => '',
                    'retryable' => false,
                    // TASK-1622 — la reformulation proposee par le MEME appel.
                    // `null` quand le modele n'a rien propose de fidele :
                    // l'ecran demande alors une precision plutot que
                    // d'inventer une opposition.
                    'suggestion' => $outcome->suggestion,
                ]];
                $this->suggestionEcrasementConfirme = false;

                continue;
            }

            $this->multiAiStates[$outcome->assistantKey] = [
                'status' => $outcome->status === AssistantOutcome::STATUS_REFUSED
                    ? 'refused'
                    : ($outcome->isRetryable() ? 'rate_limited' : 'failed'),
                'label' => app(LoopAiAssistants::class)->label($outcome->assistantKey),
                'retryable' => $outcome->isRetryable(),
            ];
        }

        if ($publie['bubbles'] !== []) {
            $this->body = '';
            $this->resetErrorBag('body');
            $this->loadInitialMessages();
        }
    }

    /** La bulle question du tour courant, relue DANS cette Boucle. */
    private function messageQuestion(): ?LoopMessage
    {
        if ($this->multiAiQuestionMessageId === null) {
            return null;
        }

        return LoopMessage::where('id', $this->multiAiQuestionMessageId)
            ->where('loop_id', $this->loop->id)
            ->first();
    }

    /**
     * TASK-1595 : une question d'approfondissement devient un tour Dossiers.
     *
     * Le clic RESTE dans la Boucle. Il ne prepare rien ailleurs, n'ouvre aucun
     * Shell et n'invente aucun moteur : il repose exactement la question dans
     * le composeur, en mode `dossiers`, et emprunte donc le chemin
     * `loop_chat.dossiers` comme n'importe quel envoi. C'est la difference avec
     * la page Dossier, dont les memes boutons ouvrent le Shell (CDC §6) : la,
     * il n'y a pas de fil ou poursuivre ; ici, il y en a un.
     *
     * L'INDEX voyage, jamais le texte. La question est relue dans la bulle —
     * elle-meme relue DANS cette Boucle — pour que ce qui part dans le fil soit
     * ce que le serveur a propose, et pas une chaine reecrite par le client.
     */
    public function askFollowUp(string $messageId, int $index, LoopMessageService $service): void
    {
        $user = auth()->user();

        if (! $this->canContribute($user)) {
            return;
        }

        $bulle = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('type', 'ai')
            ->first();

        if (! $bulle) {
            return;
        }

        $questions = $bulle->metadata['follow_up_questions'] ?? null;
        $question = is_array($questions) ? ($questions[$index] ?? null) : null;

        if (! is_string($question) || trim($question) === '') {
            return;
        }

        // Un reply en cours ne doit pas capturer cet envoi : la question est un
        // nouveau message du fil. `cancelReply()` remet le mode a `normal` —
        // d'ou l'ordre, qui n'est pas cosmetique.
        $this->cancelReply();
        $this->composerMode = 'dossiers';
        $this->body = $question;

        $this->sendMessage($service);
    }

    /**
     * TASK-1310 : ouvre le brouillon « Ajouter au Dossier » pour une bulle IA.
     *
     * Rien n'est ecrit : on prepare un titre et un contenu PRE-REMPLIS, que
     * l'humain relit et modifie avant d'enregistrer. Le message est relu DANS
     * cette Boucle — un identifiant venu du front n'ouvre jamais une bulle
     * d'ailleurs — et l'eligibilite est celle du service, jamais une seconde
     * regle locale.
     */
    public function startCapitalization(string $messageId, LoopAnswerCapitalizationService $service): void
    {
        $user = auth()->user();

        if (! $this->canContribute($user)) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if ($message === null || ! $service->isCapitalizable($this->loop, $message)) {
            return;
        }

        $dossier = $service->defaultDossier($this->loop, $user);

        if ($dossier === null) {
            $this->addError('capitalizeDossierId', __('loops.capitalize_no_dossier'));

            return;
        }

        $this->resetErrorBag();
        $this->capitalizeFlash = '';
        $this->capitalizingMessageId = $message->id;
        $this->capitalizeDossierId = (string) $dossier->id;
        $this->capitalizeTitle = $service->suggestedTitle($message);
        $this->capitalizeContent = (string) $message->body;
    }

    /**
     * TASK-1621 : ouvre le brouillon « Ajouter au Dossier » pour un DEBAT
     * « Pour / Contre » entier — les deux camps dans un seul brouillon, titre
     * derive de la question (decision Cyril 22/09).
     *
     * GARDE MASTER : jamais un demi-debat capitalise en silence. Si l'une des
     * deux bulles manque — role encore en generation, echec, verdict
     * NOT_APPLICABLE — la methode ne fait RIEN : l'UI masque le bouton dans
     * ces etats, et une requete forgee qui l'atteindrait quand meme s'arrete
     * ici. Une reponse ECOURTEE (PARTIAL) reste capitalisable, mais son etat
     * est ecrit EN TOUTES LETTRES dans le brouillon : le document ne se
     * presente jamais comme un debat complet qu'il n'est pas.
     *
     * Le flux existant est reutilise tel quel : memes proprietes de brouillon,
     * meme `saveCapitalization()`, memes gardes du service — l'ancre du
     * brouillon est la bulle POUR (une bulle IA eligible, revalidee au save).
     * Les bulles sont relues DANS cette Boucle par `reply_to_id` : un
     * identifiant venu du front n'assemble jamais un debat d'ailleurs.
     */
    public function startDebateCapitalization(string $questionMessageId, LoopAnswerCapitalizationService $service): void
    {
        $user = auth()->user();

        if (! $this->canContribute($user)) {
            return;
        }

        $bulles = LoopMessage::where('loop_id', $this->loop->id)
            ->where('reply_to_id', $questionMessageId)
            ->where('type', 'ai')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (LoopMessage $bulle): bool => ($bulle->metadata['ai_mode'] ?? null) === LoopMultiAiPublisher::AI_MODE
                && is_string($bulle->metadata['assistant_key'] ?? null))
            ->keyBy(fn (LoopMessage $bulle): string => $bulle->metadata['assistant_key']);

        $pour = $bulles->get(LoopMultiAiOrchestrator::ROLE_POUR);
        $contre = $bulles->get(LoopMultiAiOrchestrator::ROLE_CONTRE);

        if ($pour === null || $contre === null
            || ! $service->isCapitalizable($this->loop, $pour)
            || ! $service->isCapitalizable($this->loop, $contre)) {
            return;
        }

        $dossier = $service->defaultDossier($this->loop, $user);

        if ($dossier === null) {
            $this->addError('capitalizeDossierId', __('loops.capitalize_no_dossier'));

            return;
        }

        $this->resetErrorBag();
        $this->capitalizeFlash = '';
        $this->capitalizingMessageId = $pour->id;
        $this->capitalizeDossierId = (string) $dossier->id;
        // `suggestedTitle()` lit `metadata['question']` en premier : sur une
        // bulle « Pour / Contre », c'est exactement la question du debat.
        $this->capitalizeTitle = $service->suggestedTitle($pour);
        $this->capitalizeContent = $this->contenuDuDebat($pour, $contre);
    }

    /**
     * Le contenu pre-rempli du brouillon de debat : POUR puis CONTRE, chaque
     * camp sous son intitule. Un camp ecourte l'annonce dans son intitule —
     * l'information « Reponse ecourtee » que porte le badge de la bulle ne
     * doit pas se perdre dans le document (garde MASTER).
     */
    private function contenuDuDebat(LoopMessage $pour, LoopMessage $contre): string
    {
        $assistants = app(LoopAiAssistants::class);

        $section = function (LoopMessage $bulle) use ($assistants): string {
            $titre = mb_strtoupper($assistants->label((string) $bulle->metadata['assistant_key']));

            if (($bulle->metadata['partial'] ?? null) === AiTurnReason::DEGRADED_OUTPUT_TRUNCATED) {
                $titre .= ' — '.__('loops.plugins_multi_ai_truncated');
            }

            return $titre."\n\n".trim((string) $bulle->body);
        };

        return $section($pour)."\n\n".$section($contre);
    }

    /**
     * TASK-1328 : ouvre le panneau « Pourquoi cette réponse ? » d'une bulle
     * IA. Le composant ne décide RIEN : le service refait toutes les gardes
     * (tenant, adhésion active, bulle vivante de CETTE Boucle) et rend
     * `null` à qui n'a pas à voir — y compris une requête forgée qui
     * atteindrait cette méthode directement. Ouvrir n'écrit rien, nulle
     * part : l'explication est une lecture.
     */
    public function showWhy(string $messageId, AiResponseExplanationService $service): void
    {
        $user = auth()->user();

        if (! $user || ! $this->isMember) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if ($message === null) {
            return;
        }

        $panel = $service->explain($this->loop, $message, $user);

        if ($panel === null) {
            return;
        }

        // REMÉDIATION TASK-1549 : aucune correction ne survit à un changement
        // de contexte. `closeWhy()` fermait déjà le formulaire, `showWhy()` ne
        // le faisait PAS — ouvrir « Pourquoi ? » sur une autre bulle laissait
        // donc le formulaire ouvert, collé à un énoncé différent, en gardant
        // la version figée de l'ANCIEN. Sans la moindre forge : la personne
        // lisait une assertion et en corrigeait une autre, ou lisait « ce point
        // a changé entre-temps » alors que rien n'avait changé.
        $this->cancelCorrection();

        $this->whyMessageId = (string) $message->id;
        $this->applyWhyPanel((string) $message->id, $panel);
        $this->whyCanCorrect = $this->canContribute($user);
        $this->correctionFlash = '';
        $this->correctionConflict = null;
        $this->correctionFeedbackAnchor = null;
    }

    public function closeWhy(): void
    {
        $this->whyMessageId = null;
        $this->whyPanel = null;
        $this->whyCanCorrect = false;
        $this->whyMemoryVersions = [];
        $this->correctionFlash = '';
        $this->correctionConflict = null;
        $this->correctionFeedbackAnchor = null;
        $this->cancelCorrection();
    }

    /**
     * TASK-1549 : poser le panneau ET figer la version de chaque énoncé
     * mémoire que la personne est en train de LIRE — c'est cette version-là,
     * et aucune autre, qu'une correction visera.
     *
     * REMÉDIATION R2 (F1) : la carte est indexée par BULLE ET par référence.
     * Le message est passé explicitement plutôt que relu sur `$this` — ce que
     * la carte décrit, c'est le panneau qu'on est en train de poser, jamais
     * l'état courant du composant.
     *
     * @param  array<string, mixed>  $panel
     */
    private function applyWhyPanel(string $messageId, array $panel): void
    {
        $this->whyPanel = $panel;

        $versions = [];

        foreach ($panel['ledger']['memory']['entries'] ?? [] as $entry) {
            // Seules les entrées CORRIGEABLES entrent dans la carte : une
            // référence cross-Loop ou rétractée n'a pas de version à viser,
            // et `startCorrection` la refusera donc d'emblée — même forgée.
            if (is_array($entry)
                && is_string($entry['ref'] ?? null)
                && is_int($entry['subject_version'] ?? null)
                && ($entry['can_correct'] ?? false) === true) {
                $versions[$this->cleMemoire($messageId, $entry['ref'])] = $entry['subject_version'];
            }
        }

        $this->whyMemoryVersions = $versions;
    }

    /**
     * L'adresse d'un énoncé mémoire DANS LE PANNEAU D'UNE BULLE DONNÉE.
     *
     * Une référence (`S1`) n'est unique qu'à l'intérieur d'une réponse : c'est
     * un numéro d'ordre de citation, pas une identité. Le couple bulle +
     * référence, lui, désigne une seule chose.
     */
    private function cleMemoire(string $messageId, string $ref): string
    {
        return $messageId.'|'.$ref;
    }

    /**
     * TASK-1328 : verdict humain explicite (utile / à améliorer) sur la
     * réponse dont le panneau est ouvert — la primitive TASK-1256, un
     * jugement par personne, remplacé s'il est redonné. Toutes les gardes
     * vivent dans le service.
     */
    public function submitWhyFeedback(string $verdict, AiResponseExplanationService $service): void
    {
        $user = auth()->user();

        if (! $user || ! $this->isMember || $this->whyMessageId === null) {
            return;
        }

        $message = LoopMessage::where('id', $this->whyMessageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if ($message === null) {
            return;
        }

        if ($service->submitFeedback($this->loop, $message, $user, $verdict)) {
            $this->whyPanel = $service->explain($this->loop, $message, $user) ?? $this->whyPanel;
        }
    }

    /**
     * TASK-1549 : ouvrir le formulaire « Corriger » sur un énoncé mémoire du
     * panneau. La version visée est copiée depuis `$whyMemoryVersions` — la
     * version que la personne a LUE à l'ouverture du panneau, figée côté
     * serveur — jamais relue au render : le `wire:poll.3s` la ferait bouger
     * sous la main, et la personne corrigerait une version qu'elle n'a pas
     * lue.
     *
     * TASK-1550 : `$ancre` ouvre le MÊME formulaire depuis la carte « Depuis
     * cet échange… ». Le paramètre est en dernière position et vaut `why` par
     * défaut — la signature de T1549 est donc inchangée, et son contrat avec
     * elle. Un mode ou une ancre hors domaine n'ouvre rien.
     */
    public function startCorrection(string $ref, string $mode, string $ancre = self::ANCRE_WHY): void
    {
        $user = auth()->user();

        // REMÉDIATION TASK-1549 : un droit tombé se DIT. Un `return` muet
        // laissait la personne cliquer dans le vide — « un refus silencieux
        // passe pour une panne » (même motif que le composeur).
        if (! $this->canContribute($user)) {
            $this->cancelCorrection();
            $this->whyCanCorrect = false;
            $this->digestCanCorrect = false;
            $this->correctionConflict = __('loops.correct_refused_right');
            $this->correctionFeedbackAnchor = in_array($ancre, self::ANCRES, true) ? $ancre : self::ANCRE_WHY;

            return;
        }

        if (! in_array($mode, self::CORRECTION_MODES, true) || ! in_array($ancre, self::ANCRES, true)) {
            return;
        }

        if ($ancre === self::ANCRE_WHY && $this->whyMessageId === null) {
            return;
        }

        $cle = $ancre === self::ANCRE_DIGEST
            ? $ref
            : $this->cleMemoire((string) $this->whyMessageId, $ref);

        $carte = $ancre === self::ANCRE_DIGEST ? $this->digestMemoryVersions : $this->whyMemoryVersions;

        if (! array_key_exists($cle, $carte)) {
            return;
        }

        // Le QUADRUPLET est capturé ICI, ensemble : l'ancre lue, la bulle lue
        // (pour l'ancre `why`), la référence lue, la version lue. C'est lui, et
        // lui seul, que la soumission aura le droit de mettre à exécution.
        $this->correctingAnchor = $ancre;
        $this->correctingMessageId = $ancre === self::ANCRE_DIGEST ? null : $this->whyMessageId;
        $this->correctingRef = $ref;
        $this->correctingVersion = $carte[$cle];
        $this->correctingMode = $mode;
        $this->correctionText = '';
        $this->correctionNewText = '';
        $this->correctionConflict = null;
        $this->correctionFlash = '';
        $this->correctionFeedbackAnchor = null;
        $this->resetErrorBag(['correctionText', 'correctionNewText']);
    }

    /**
     * Changer de geste sans fermer le formulaire. C'est une ACTION et non une
     * liaison de propriété (REMÉDIATION R2, F2) : `$correctingMode` est
     * `#[Locked]`, donc le domaine se contrôle à l'entrée, une fois, au lieu
     * d'être supposé partout en aval.
     */
    public function setCorrectionMode(string $mode): void
    {
        if ($this->correctingRef === null || ! in_array($mode, self::CORRECTION_MODES, true)) {
            return;
        }

        $this->correctingMode = $mode;
        $this->resetErrorBag(['correctionText', 'correctionNewText']);
    }

    public function cancelCorrection(): void
    {
        $this->correctingAnchor = null;
        $this->correctingMessageId = null;
        $this->correctingRef = null;
        $this->correctingVersion = 0;
        $this->correctingMode = self::MODE_RETRACT;
        $this->correctionText = '';
        $this->correctionNewText = '';
        $this->resetErrorBag(['correctionText', 'correctionNewText']);
    }

    /**
     * TASK-1549 : soumettre la correction. Le composant ne décide RIEN —
     * la référence affichée est re-résolue MAINTENANT par le service
     * (`citedMemoryNote`), et `HumanClaimCorrection` refait toutes ses
     * gardes. Il rend `{ok, raison, message_id}` : `message_id === null`
     * signifie qu'AUCUNE trace n'existe (pas même un message) ;
     * `message_id !== null` avec `ok === false` signifie que le message
     * humain est bien dans la Boucle mais que la mémoire n'a pas bougé.
     * Aucune raison technique n'atteint l'écran : elle CHOISIT le message,
     * elle n'est pas le message.
     *
     * Fermer AVANT d'annoncer (motif T1310) : le formulaire disparaît, une
     * seconde soumission n'a plus d'état — et côté serveur, l'idempotence de
     * version de T1548 ferme la fenêtre restante.
     */
    public function submitCorrection(
        HumanClaimCorrection $correction,
        AiResponseExplanationService $service,
        // TASK-1550 : la dépendance est DÉCLARÉE — Livewire l'injecte comme les
        // deux autres — mais elle est optionnelle pour une raison précise :
        // trois tests de T1549 appellent cette méthode directement, en
        // contournant l'injection, afin de forcer un état hors domaine. Un
        // paramètre obligatoire aurait exigé de réécrire des appels dans le
        // filet de régression qui garde exactement le comportement qu'on
        // étend ici. Le filet reste donc à diff NUL.
        ?LoopMemoryDigest $digest = null,
    ): void {
        $digest ??= app(LoopMemoryDigest::class);
        $user = auth()->user();

        if (! $this->canContribute($user)) {
            // Le droit est tombé pendant que le panneau était ouvert. Le
            // service refuserait de toute façon — mais il ne doit même pas
            // être appelé, et surtout la personne doit LIRE le refus.
            $this->correctionFeedbackAnchor = in_array((string) $this->correctingAnchor, self::ANCRES, true)
                ? (string) $this->correctingAnchor
                : self::ANCRE_WHY;
            $this->cancelCorrection();
            $this->whyCanCorrect = false;
            $this->digestCanCorrect = false;
            $this->correctionConflict = __('loops.correct_refused_right');

            return;
        }

        if ($this->correctingRef === null || ! in_array((string) $this->correctingAnchor, self::ANCRES, true)) {
            return;
        }

        // L'ancre `why` exige en plus que la bulle du quadruplet soit encore
        // celle que le panneau affiche : c'est la garde R2 de T1549, intacte.
        if ($this->correctingAnchor === self::ANCRE_WHY
            && ($this->whyMessageId === null || $this->correctingMessageId === null)) {
            return;
        }

        // REMÉDIATION R2 (F2) — le domaine du mode se revérifie ICI, au point
        // d'écriture. `#[Locked]` empêche le client de l'écrire ; il n'empêche
        // pas ce code de lire une valeur qu'il n'a jamais contrôlée. Une
        // valeur hors domaine ne retombe PAS sur le geste destructeur : elle
        // ne fait rien, et se dit.
        if (! in_array($this->correctingMode, self::CORRECTION_MODES, true)) {
            $this->correctionFeedbackAnchor = (string) $this->correctingAnchor;
            $this->cancelCorrection();
            $this->correctionConflict = __('loops.correct_conflict_before');

            return;
        }

        // REMÉDIATION TASK-1549 — `MIN_TEXTE` validé ICI, AVANT tout appel.
        //
        // `ClaimPatch::valider()` refuse un énoncé de moins de 15 caractères,
        // mais ce refus arrive APRÈS que `HumanClaimCorrection` a déjà publié
        // le message humain : une faute de saisie laissait donc un message
        // PUBLIC et DÉFINITIF dans la Boucle, puis s'affichait en « conflit,
        // rechargez la version actuelle » — un incident inventé pour une
        // contrainte de saisie, et chaque nouvel essai ajoutait un doublon.
        //
        // La contrainte se nomme, elle ne se déguise pas.
        $this->validate([
            'correctionText' => 'required|string|max:2000',
            'correctionNewText' => $this->correctingMode === self::MODE_UPDATE
                ? 'required|string|min:'.ClaimPatch::MIN_TEXTE.'|max:2000'
                : 'nullable|string|max:2000',
        ], [
            'correctionText.required' => __('loops.correct_text_required'),
            'correctionNewText.required' => __('loops.correct_new_text_required'),
            'correctionNewText.min' => __('loops.correct_new_text_min', ['min' => ClaimPatch::MIN_TEXTE]),
        ]);

        $ancre = (string) $this->correctingAnchor;
        $messageId = $this->correctingMessageId;
        $ref = $this->correctingRef;
        $mode = $this->correctingMode;
        $version = $this->correctingVersion;
        $texte = trim($this->correctionText);
        $nouveau = trim($this->correctionNewText);

        // REMÉDIATION TASK-1549, DURCIE EN R2 (F1) — le TRIPLET se revalide,
        // pas seulement l'adresse, et AVANT toute résolution.
        //
        // `#[Locked]` protège une valeur ; il ne protège pas l'INVARIANT qui
        // en lie plusieurs. L'ancre, la bulle, l'adresse et la version ont été
        // capturées ENSEMBLE à l'ouverture : elles se revérifient ENSEMBLE ici,
        // contre la carte figée de CETTE ancre (elle-même `#[Locked]`).
        //
        // La version R1 comparait `S1` à `S1` et `1` à `1` : deux égalités
        // vraies qui ne prouvaient rien, puisque la carte ne disait pas de
        // quelle bulle la version venait. Un triplet rompu n'écrit rien,
        // plutôt que d'écrire au mauvais endroit.
        //
        // TASK-1550 : la carte de l'ancre `digest` est indexée par le JETON,
        // qui dérive du sujet et de la Boucle. Une adresse de carte ne peut donc
        // pas désigner deux énoncés — la classe de défaut de R2 n'a pas
        // d'équivalent de ce côté, et la garde reste néanmoins posée.
        $cle = $ancre === self::ANCRE_DIGEST ? $ref : $this->cleMemoire((string) $messageId, $ref);
        $carte = $ancre === self::ANCRE_DIGEST ? $this->digestMemoryVersions : $this->whyMemoryVersions;

        if (($ancre === self::ANCRE_WHY && $messageId !== $this->whyMessageId)
            || ! array_key_exists($cle, $carte)
            || $carte[$cle] !== $version) {
            $this->correctionFeedbackAnchor = $ancre;
            $this->cancelCorrection();
            $this->correctionConflict = __('loops.correct_conflict_before');

            return;
        }

        // La bulle dont on re-résout les citations est celle que le QUADRUPLET
        // désigne — jamais celle que le composant affiche au moment du clic.
        // L'ancre `digest` n'en a pas : son jeton se résout dans la mémoire.
        $message = $ancre === self::ANCRE_DIGEST
            ? null
            : LoopMessage::where('id', $messageId)->where('loop_id', $this->loop->id)->first();

        if ($ancre === self::ANCRE_WHY && $message === null) {
            $this->cancelCorrection();

            return;
        }

        // La résolution serveur, par ancre. Les deux rendent la MÊME chose — le
        // sujet à corriger — et aucune ne fait autorité sur le droit : le
        // lecteur standard est reposé de part et d'autre, puis
        // `HumanClaimCorrection` refait toutes ses gardes.
        if ($ancre === self::ANCRE_DIGEST) {
            $subjectKey = $digest->sujetCorrigeable($this->loop->organization, $this->loop, $user, $ref);
        } else {
            $note = $service->citedMemoryNote($this->loop, $message, $user, $ref);
            $subjectKey = $note === null || (string) $note->source_loop_id !== (string) $this->loop->id
                ? null
                : (string) $note->subject_key;
        }

        // Fermer d'abord : quoi qu'il arrive ensuite, une double soumission
        // triviale n'a plus d'état à rejouer.
        $this->cancelCorrection();
        $this->correctionFeedbackAnchor = $ancre;

        if ($subjectKey === null) {
            // La trace citée n'est plus résoluble (l'énoncé a évolué et son
            // chunk a été remplacé), le jeton ne désigne plus aucun énoncé
            // actif, ou le geste vise une autre Boucle — dans tous les cas
            // RIEN n'a été écrit, et on le dit.
            $this->correctionConflict = __('loops.correct_conflict_before');
            $this->refreshPanels($service, $message, $user);

            return;
        }

        $resultat = $mode === self::MODE_UPDATE
            ? $correction->mettreAJour($this->loop->organization, $this->loop, $user, $subjectKey, $version, $texte, $nouveau)
            : $correction->retracter($this->loop->organization, $this->loop, $user, $subjectKey, $version, $texte);

        if ($resultat['ok']) {
            $this->correctionFlash = __('loops.correct_ack');
        } elseif ($resultat['message_id'] === null) {
            $this->correctionConflict = __('loops.correct_conflict_before');
        } else {
            $this->correctionConflict = __('loops.correct_conflict_after');
        }

        $this->refreshPanels($service, $message, $user);
    }

    /**
     * TASK-1550 : renvoyer la carte « Depuis cet échange… » pour cette session
     * de composant. Rien n'est écrit, rien n'est promis : ce n'est pas un
     * accusé de lecture, et un rechargement la fait revenir. Le formulaire
     * ouvert depuis la carte se ferme avec elle — aucune correction ne survit à
     * la disparition de ce qu'elle visait (règle T1549).
     */
    public function dismissDigest(): void
    {
        $this->digestDismissed = true;
        $this->digestPanel = null;
        $this->digestMemoryVersions = [];

        if ($this->correctingAnchor === self::ANCRE_DIGEST) {
            $this->cancelCorrection();
        }

        if ($this->correctionFeedbackAnchor === self::ANCRE_DIGEST) {
            $this->correctionFlash = '';
            $this->correctionConflict = null;
            $this->correctionFeedbackAnchor = null;
        }
    }

    /**
     * TASK-1550 : poser la carte ET figer la version de chaque énoncé qu'elle
     * montre — même discipline que {@see self::applyWhyPanel()}, et pour la
     * même raison : c'est cette version-là, et aucune autre, qu'une correction
     * pourra viser.
     *
     * Seules les entrées CORRIGEABLES entrent dans la carte des versions : une
     * entrée rétractée n'a pas de version active à viser, et
     * `startCorrection()` la refusera donc d'emblée, même forgée.
     *
     * @param  array<string, mixed>  $panel
     */
    private function applyDigestPanel(array $panel): void
    {
        $this->digestPanel = $panel;

        $versions = [];

        foreach ($panel['entries'] ?? [] as $entry) {
            if (is_array($entry)
                && is_string($entry['ref'] ?? null)
                && is_int($entry['subject_version'] ?? null)
                && ($entry['can_correct'] ?? false) === true) {
                $versions[$entry['ref']] = $entry['subject_version'];
            }
        }

        $this->digestMemoryVersions = $versions;
    }

    /**
     * Recalculer la carte, sauf si elle est GELÉE.
     *
     * Deux raisons de geler, et une seule est un choix produit :
     *
     *  - un formulaire de correction ouvert DEPUIS la carte : le `wire:poll.3s`
     *    ferait disparaître l'entrée, et avec elle le texte en cours de saisie.
     *    Une version devenue périmée est de toute façon refusée AVANT toute
     *    écriture par l'idempotence de T1548 (`version_perimee` rend
     *    `message_id = null`), donc geler ne crée aucun risque de message
     *    public orphelin ;
     *  - la carte renvoyée pour cette session.
     *
     * Hors de ces deux cas, elle se recalcule à chaque render : « l'état
     * courant des claims au rendu » est une exigence, pas une optimisation.
     */
    private function syncDigestPanel(LoopMemoryDigest $digest): void
    {
        if ($this->digestDismissed) {
            $this->digestPanel = null;
            $this->digestMemoryVersions = [];

            return;
        }

        if ($this->correctingAnchor === self::ANCRE_DIGEST && $this->digestPanel !== null) {
            return;
        }

        if (! $this->isMember || $this->loop->organization === null) {
            $this->digestPanel = null;
            $this->digestMemoryVersions = [];

            return;
        }

        $panel = $digest->pour($this->loop->organization, $this->loop, auth()->user());

        if ($panel === null) {
            $this->digestPanel = null;
            $this->digestMemoryVersions = [];

            return;
        }

        $this->applyDigestPanel($panel);
    }

    /**
     * Remettre à l'état de la base ce qui était affiché, APRÈS avoir écrit.
     *
     * Le panneau « Pourquoi ? » est un état stocké : il se recalcule ici, comme
     * en T1549. La carte du digest, elle, se recalcule d'elle-même au render
     * suivant — le formulaire vient d'être fermé, donc plus rien ne la gèle.
     * Il suffit de la libérer.
     */
    private function refreshPanels(AiResponseExplanationService $service, ?LoopMessage $message, User $user): void
    {
        $this->digestPanel = null;
        $this->digestMemoryVersions = [];

        if ($message !== null) {
            $this->refreshWhyPanel($service, $message, $user);
        }
    }

    /**
     * Recalculer le panneau APRÈS avoir écrit depuis lui (motif T1328,
     * `submitWhyFeedback`) : l'état affiché — énoncé courant, historique de
     * correction, versions lisibles — redevient celui de la base.
     */
    private function refreshWhyPanel(AiResponseExplanationService $service, LoopMessage $message, User $user): void
    {
        $panel = $service->explain($this->loop, $message, $user);

        if ($panel !== null) {
            $this->applyWhyPanel((string) $message->id, $panel);
        }
    }

    public function cancelCapitalization(): void
    {
        $this->capitalizingMessageId = null;
        $this->capitalizeTitle = '';
        $this->capitalizeContent = '';
        $this->capitalizeDossierId = '';
        $this->resetErrorBag();
    }

    /**
     * Enregistre le brouillon relu comme Article du Dossier.
     *
     * Le composant ne decide RIEN : il transmet ce que l'humain a valide et
     * traduit un refus. Toutes les gardes — tenant, Boucle, eligibilite,
     * permission d'ecriture, appartenance du Dossier au perimetre ecrivable —
     * vivent dans le service, qui est aussi ce qu'atteint une requete forgee.
     */
    public function saveCapitalization(LoopAnswerCapitalizationService $service): void
    {
        $user = auth()->user();

        if (! $this->canContribute($user) || $this->capitalizingMessageId === null) {
            return;
        }

        $message = LoopMessage::where('id', $this->capitalizingMessageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if ($message === null) {
            $this->cancelCapitalization();

            return;
        }

        try {
            $post = $service->capitalize(
                $this->loop,
                $user,
                $message,
                $this->capitalizeDossierId,
                $this->capitalizeTitle,
                $this->capitalizeContent,
            );
        } catch (\RuntimeException $exception) {
            $this->addError('capitalizeTitle', $exception->getMessage());

            return;
        }

        $dossierName = (string) Dossier::query()->whereKey($this->capitalizeDossierId)->value('name');

        // Fermer AVANT d'annoncer : le brouillon disparait, donc une seconde
        // soumission triviale n'a plus d'etat a renvoyer.
        $this->cancelCapitalization();

        $this->dispatch('loop-article-created', articleId: $post->id, title: $post->title);
        $this->capitalizeFlash = __('loops.capitalize_saved', ['dossier' => $dossierName]);
    }

    /** TASK-1910 C2 — la regle existante d'une image du ChatLoop. */
    protected function regleDImage(): array
    {
        return ['image', 'max:10240'];
    }

    protected function photoUniqueEstUneImage(): bool
    {
        return $this->photo !== null;
    }

    public function removePhoto(): void
    {
        $this->photo = null;
    }

    public function pinnedMessage(): ?LoopMessage
    {
        return $this->loop->messages()
            ->pinned()
            ->notDeleted()
            ->where('type', '!=', 'loop_event')
            ->with('sender')
            ->first();
    }

    public function pinMessage(string $messageId): void
    {
        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if (! $message) {
            return;
        }

        // TASK-1890 — un evenement s'epingle par `toggleEventPin()`, sous la
        // regle de l'evenement ; jamais par cette porte ouverte a tous.
        if ($message->isDeleted() || $message->type === 'loop_event') {
            return;
        }

        LoopMessage::where('loop_id', $this->loop->id)
            ->whereNotNull('pinned_at')
            ->where('type', '!=', 'loop_event')
            ->update(['pinned_at' => null, 'pinned_by_id' => null]);

        $message->pin($user);
    }

    public function loadOlderMessages(): void
    {
        if ($this->loadedMessageIds === []) {
            $this->loadInitialMessages();
            $this->dispatch('older-messages-loaded');

            return;
        }

        $oldest = $this->oldestLoadedMessage();

        if (! $oldest) {
            $this->hasOlderMessages = false;
            $this->dispatch('older-messages-loaded');

            return;
        }

        $olderIds = $this->olderThan($oldest)
            ->limit($this->messagePageSize)
            ->pluck('id')
            ->reverse()
            ->values()
            ->all();

        $this->loadedMessageIds = array_values(array_unique(array_merge($olderIds, $this->loadedMessageIds)));
        $this->sortLoadedMessageIds();
        $this->updateHasOlderMessages();
        $this->dispatch('older-messages-loaded');
    }

    public function showMessageInThread(string $messageId): void
    {
        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();

        if (! $message) {
            return;
        }

        if (! in_array($message->id, $this->loadedMessageIds, true)) {
            $nearbyIds = $this->messagesAround($message)
                ->pluck('id')
                ->all();

            $this->loadedMessageIds = array_values(array_unique(array_merge($this->loadedMessageIds, $nearbyIds, [$message->id])));
            $this->sortLoadedMessageIds();
            $this->updateHasOlderMessages();
        }

        $this->dispatch('scroll-to-message', messageId: $message->id);
    }

    /**
     * TASK-1910 C1 — les Boucles ou transferer un message, demandees UNE fois,
     * a la premiere ouverture de la modale ; la selection vit ensuite dans
     * Alpine. Commodite d'affichage : `forwardMessage()` revalide tout.
     *
     * @return list<array{id: string, name: string, image: string|null}>
     */
    public function forwardTargets(PostableLoops $postableLoops): array
    {
        $this->skipRender();

        $user = auth()->user();

        if ($user === null || $user->isDeactivated() || ! $this->isMember) {
            return [];
        }

        return $postableLoops->forUser($user)
            ->reject(fn (Loop $loop) => $loop->id === $this->loop->id)
            ->map(fn (Loop $loop) => [
                'id' => (string) $loop->id,
                'name' => (string) $loop->name,
                'image' => $loop->cover_image_thumb_url,
            ])
            ->values()
            ->all();
    }

    /**
     * TASK-1910 C1 — publie une copie du message dans chaque Boucle choisie.
     * Le fil courant ne change pas : aucun re-rendu.
     *
     * @param  array<int, mixed>  $loopIds
     * @return array{ok: bool, message: string, count?: int}
     */
    public function forwardMessage(string $messageId, array $loopIds, LoopMessageForwarder $forwarder): array
    {
        $this->skipRender();

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();

        $user = auth()->user();

        if ($message === null || $user === null) {
            return ['ok' => false, 'message' => __('loops.forward_not_allowed')];
        }

        try {
            $copies = $forwarder->forward($this->loop, $message, $user, $loopIds);
        } catch (LoopMessageForwardRefused $refus) {
            return ['ok' => false, 'message' => __('loops.forward_'.$refus->reason, ['max' => LoopMessageForwarder::MAX_TARGETS])];
        } catch (\RuntimeException) {
            return ['ok' => false, 'message' => __('loops.forward_failed')];
        }

        return [
            'ok' => true,
            'count' => $copies->count(),
            'message' => trans_choice('loops.forward_done', $copies->count(), ['count' => $copies->count()]),
        ];
    }

    public function editMessage(string $messageId): void
    {
        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();

        if (! $message || ! $message->isEditableBy($user)) {
            return;
        }

        $this->prendreLeComposer((string) $message->body);
        $this->editingMessageId = $message->id;
        $this->editingBody = $message->body;
    }

    protected function champDuComposer(): string
    {
        return 'body';
    }

    public function cancelEdit(): void
    {
        $this->rendreLeComposer();
        $this->editingMessageId = null;
        $this->editingBody = '';
    }

    public function saveEdit(): void
    {
        $this->validate([
            'editingBody' => 'required|string|max:5000',
        ]);

        $user = auth()->user();
        if (! $this->canContribute($user) || $this->editingMessageId === null) {
            return;
        }

        $message = LoopMessage::where('id', $this->editingMessageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();

        if (! $message) {
            $this->cancelEdit();

            return;
        }

        // TASK-1797 — meme refus EXPLICITE qu'a l'envoi : re-derive du texte
        // EDITE et re-interroge en base, jamais de la metadonnee deja posee
        // sur le message (qui dirait seulement ce qu'etait le DROIT a la
        // creation, pas a cet instant). Rien n'est sauvegarde si le refus
        // s'applique — l'edition entiere echoue, pas seulement la mention.
        $mentionTousDemandee = $this->corpsContientMentionTous($this->editingBody);

        if ($mentionTousDemandee && ! $this->calculerPeutMentionnerTous($user)) {
            $this->addError('editingBody', __('loops.mention_all_unauthorized'));

            return;
        }

        try {
            $url = UrlPreviewService::extractFirstUrl($this->editingBody);
            $preview = $url ? app(UrlPreviewService::class)->fetchPreview($url) : null;
            $metadata = $preview !== null ? ['url_preview' => $preview] : null;

            // TASK-1772 — les mentions sont RECALCULEES sur le nouveau corps,
            // et non reprises de la saisie : a l'edition, le navigateur
            // n'envoie pas de selection. On repart donc des mentions deja
            // enregistrees, on ne garde que celles dont le nom figure encore
            // dans le texte, et on ajoute celles que l'edition introduit.
            //
            // Le service FUSIONNE desormais les metadonnees (il ne les ecrase
            // plus) : ce que l'on ne nomme pas ici survit — `requested_mode`
            // le premier, qui etait perdu a chaque correction de faute de
            // frappe depuis toujours.
            // TASK-1953 — celles du brouillon mis de cote sont rendues ensuite.
            $mentionsDuBrouillon = $this->mentionsSelectionnees;
            $this->mentionsSelectionnees = $this->mentionsDejaEnregistrees($message);
            $mentions = $this->mentionsRecadrees($this->editingBody);

            // TASK-1797 — recalculee sur le texte EDITE, jamais reprise de
            // `$message->metadata` : si `@tous` a ete retire, ce message ne
            // doit plus se presenter comme collectif aux PROCHAINS lecteurs
            // de `mention_all` (bulle, gabarit d'email) — sans que cela ne
            // retire la moindre notification deja partie (le CDC l'interdit,
            // et l'identifiant d'evenement deterministe ne le fait jamais).
            if ($mentionTousDemandee) {
                $destinatairesTous = $this->mentionablesReels();

                if (count($destinatairesTous) + 1 > 50) {
                    Log::warning('loop.mention_all.over_capacity', [
                        'loop_id' => (string) $this->loop->id,
                        'actifs' => count($destinatairesTous) + 1,
                    ]);
                }

                $mentions = array_values(array_unique(array_merge(
                    $mentions,
                    array_column($destinatairesTous, 'id'),
                )));
            }

            $metadata = ($metadata ?? []) + ['mentions' => $mentions, 'mention_all' => $mentionTousDemandee];

            app(LoopMessageService::class)->updateUserMessage($this->loop, $message, $user, $this->editingBody, $metadata);
            $this->mentionsSelectionnees = $mentionsDuBrouillon;
            $this->cancelEdit();
        } catch (\RuntimeException) {
            $this->addError('editingBody', __('messages.edit_failed'));
        }
    }

    public function deleteMessage(string $messageId): void
    {
        $user = auth()->user();
        if (! $user || $user->isDeactivated()) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();

        if (! $message) {
            return;
        }

        try {
            app(LoopMessageService::class)->deleteMessage($this->loop, $message, $user);

            if ($this->editingMessageId === $message->id) {
                $this->cancelEdit();
            }
        } catch (\RuntimeException) {
            return;
        }
    }

    public function unpinMessage(): void
    {
        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        LoopMessage::where('loop_id', $this->loop->id)
            ->whereNotNull('pinned_at')
            ->where('type', '!=', 'loop_event')
            ->update(['pinned_at' => null, 'pinned_by_id' => null]);
    }

    /**
     * TASK-1890 (Cyril, 23/11) — epingler la tuile d'un evenement : elle devient
     * un bandeau d'une ligne en tete du chat (« titre — date et heure »).
     *
     * Un emplacement A PART du message epingle : les deux coexistent. Un seul
     * evenement epingle par Boucle ; en epingler un autre remplace le premier.
     * Peut epingler/desepingler qui peut GERER l'evenement
     * (`LoopEventService::canManageEvent()`) : son auteur, et qui a
     * `events.manage` — pas seulement le proprietaire de la Boucle.
     */
    public function toggleEventPin(string $messageId): void
    {
        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('type', 'loop_event')
            ->first();

        if (! $message || $message->isDeleted()) {
            return;
        }

        $event = $this->evenementDuMessage($message);
        if (! $event || ! app(LoopEventService::class)->canManageEvent($user, $event, $this->loop)) {
            return;
        }

        $dejaEpingle = $message->isPinned();
        $this->desepinglerLesEvenements();

        if (! $dejaEpingle && $this->evenementAVenir($event)) {
            $message->pin($user);
        }
    }

    public function unpinEvent(): void
    {
        $user = auth()->user();
        $epingle = $this->messageEvenementEpingle();
        if (! $epingle || ! $this->canContribute($user)) {
            return;
        }

        $event = $this->evenementDuMessage($epingle);
        // Un evenement disparu ne retient plus personne : tout membre peut
        // nettoyer un bandeau devenu orphelin.
        if ($event && ! app(LoopEventService::class)->canManageEvent($user, $event, $this->loop)) {
            return;
        }

        $this->desepinglerLesEvenements();
    }

    /**
     * TASK-1890 — l'evenement du bandeau, relu EN DIRECT : titre et date sont
     * ceux d'AUJOURD'HUI. Rien a afficher s'il est annule, supprime ou passe.
     *
     * @return array{message: LoopMessage, event: LoopEvent}|null
     */
    public function pinnedEvent(): ?array
    {
        $message = $this->messageEvenementEpingle();
        $event = $message ? $this->evenementDuMessage($message) : null;

        if (! $message || ! $event || ! $this->evenementAVenir($event)) {
            return null;
        }

        return ['message' => $message, 'event' => $event];
    }

    private function messageEvenementEpingle(): ?LoopMessage
    {
        return $this->loop->messages()
            ->pinned()
            ->notDeleted()
            ->where('type', 'loop_event')
            ->latest('pinned_at')
            ->first();
    }

    private function desepinglerLesEvenements(): void
    {
        LoopMessage::where('loop_id', $this->loop->id)
            ->whereNotNull('pinned_at')
            ->where('type', 'loop_event')
            ->update(['pinned_at' => null, 'pinned_by_id' => null]);
    }

    private function evenementDuMessage(LoopMessage $message): ?LoopEvent
    {
        $id = $message->metadata['event_id'] ?? null;

        return is_string($id)
            ? LoopEvent::query()->where('loop_id', $this->loop->id)->whereKey($id)->first()
            : null;
    }

    private function evenementAVenir(LoopEvent $event): bool
    {
        $fin = $event->ends_at ?? $event->starts_at;

        return ! $event->isCancelled() && $fin !== null && $fin->isFuture();
    }

    /**
     * TASK-1890 — les tuiles d'evenement que la personne connectee peut
     * epingler : evenement de CETTE Boucle, a venir, et qu'elle peut gerer.
     * Une seule lecture des evenements pour toute la page.
     *
     * @return list<string> identifiants de messages
     */
    private function epinglablesEvenements(Collection $messages, ?User $user): array
    {
        $tuiles = $messages->filter(fn (LoopMessage $m) => $m->type === 'loop_event' && ! $m->isDeleted());
        if (! $user || $tuiles->isEmpty() || ! $this->canContribute($user)) {
            return [];
        }

        $evenements = LoopEvent::query()
            ->where('loop_id', $this->loop->id)
            ->whereIn('id', $tuiles->map(fn (LoopMessage $m) => $m->metadata['event_id'] ?? null)->filter()->unique()->values())
            ->get()
            ->keyBy('id');
        $service = app(LoopEventService::class);

        return $tuiles
            ->filter(function (LoopMessage $m) use ($evenements, $service, $user) {
                $event = $evenements->get($m->metadata['event_id'] ?? '');

                return $event && $this->evenementAVenir($event) && $service->canManageEvent($user, $event, $this->loop);
            })
            ->map(fn (LoopMessage $m) => $m->id)
            ->values()
            ->all();
    }

    public function toggleReaction(string $messageId, string $reactionType): void
    {
        $user = auth()->user();
        if (! $this->canContribute($user)) {
            return;
        }

        if (! in_array($reactionType, Reaction::REACTION_TYPES, true)) {
            return;
        }

        $message = LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->first();

        if (! $message) {
            return;
        }

        if ($message->isDeleted()) {
            return;
        }

        $existing = Reaction::where('user_id', $user->id)
            ->where('reactionable_id', $message->id)
            ->where('reactionable_type', LoopMessage::class)
            ->first();

        if ($existing) {
            if ($existing->reaction_type === $reactionType) {
                $existing->delete();
            } else {
                $existing->update(['reaction_type' => $reactionType]);
            }
        } else {
            Reaction::create([
                'organization_id' => $message->organization_id,
                'user_id' => $user->id,
                'reactionable_id' => $message->id,
                'reactionable_type' => LoopMessage::class,
                'reaction_type' => $reactionType,
            ]);

            $this->prevenirApresReaction($message, $user);
        }
    }

    /**
     * TASK-1931 C5 (decision D3 de Cyril, 30/11) — prevenir l'AUTEUR du message
     * quand quelqu'un y reagit : « Cyril a reagi 👍 a "..." ».
     *
     * Uniquement pour une NOUVELLE reaction, jamais pour sa propre reaction, un
     * message supprime ou un auteur sorti de l'Organization. L'identite de
     * l'evenement est (message, personne) : retirer puis remettre sa reaction
     * ne renotifie pas (meme doctrine que `prevenirApresReactionFlux`).
     */
    private function prevenirApresReaction(LoopMessage $message, User $acteur): void
    {
        if ($message->sender_id === null || (string) $message->sender_id === (string) $acteur->id || $message->isDeleted()) {
            return;
        }

        $destinataire = User::find($message->sender_id);

        // L'organisation est celle de la BOUCLE, jamais deduite du seul message.
        if ($destinataire === null || (string) $destinataire->organization_id !== (string) $this->loop->organization_id) {
            return;
        }

        try {
            app(\App\Support\Notifications\NotificationEmitter::class)->emit(
                notificationKey: \App\Support\Notifications\NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED,
                organization: (string) $this->loop->organization_id,
                recipient: $destinataire,
                eventId: (string) \Ramsey\Uuid\Uuid::uuid5(
                    \Ramsey\Uuid\Uuid::NAMESPACE_URL,
                    'bouclepro:notification:'.\App\Support\Notifications\NotificationCatalogue::LOOP_MESSAGE_REACTION_CREATED.':'.$message->id.':'.$acteur->id,
                ),
                objectType: \App\Support\Notifications\NotificationCatalogue::OBJECT_LOOP_MESSAGE,
                objectId: (string) $message->id,
                actor: $acteur,
            );
        } catch (\App\Support\Notifications\NotificationEmissionConflict) {
            // Cette personne a deja reagi (et deja notifie) a CE message.
        } catch (\Throwable $echec) {
            \Illuminate\Support\Facades\Log::warning('TASK-1931 notification de reaction de Boucle non emise', [
                'loop_message_id' => $message->id,
                'raison' => $echec->getMessage(),
            ]);
        }
    }

    private function storeImage($file, string $subdirectory): string
    {
        // TASK-1623 — le CONTENU, jamais le chemin. Sur un stockage
        // temporaire distant, TemporaryUploadedFile::getPathname() rend un
        // chemin relatif (« livewire-tmp/x.png ») qui n'existe localement
        // nulle part. Idiome du depot, deja utilise par GenerateServiceThumbnail.
        $img = Image::decode($file->get());
        $img->scaleDown(1200, 800);

        $filename = Str::uuid()->toString().'.webp';
        $relativePath = 'message-images/'.$this->loop->organization_id.'/'.$subdirectory.'/'.$filename;

        Storage::disk('public')->put($relativePath, (string) $img->encode(new WebpEncoder(quality: 80)));

        return $relativePath;
    }

    /**
     * Une Card voisine vient de publier une activite dans ce fil.
     *
     * La methode ne fait **rien** : le seul fait d'avoir ete appelee provoque un
     * nouveau rendu, et `render()` appelle deja `syncNewerMessages()`, qui
     * ramene ce qui est plus recent et dedoublonne par identifiant. Y ajouter
     * une requete reviendrait a ecrire deux fois la meme regle.
     *
     * ChatLoop rattrapait deja ces messages au battement suivant de son
     * `wire:poll.3s`. Ce que l'evenement supprime, c'est l'attente — pas une
     * absence. Le sondage periodique reste : il sert les messages des autres
     * personnes, qu'aucune Card locale ne peut annoncer.
     *
     * L'identifiant de Boucle est verifie : plusieurs Boucles peuvent vivre
     * dans un meme onglet, et un fil ne se rafraichit que pour la sienne.
     */
    #[On('loop-activity-published')]
    public function onLoopActivityPublished(?string $loopId = null): void
    {
        if ($loopId !== null && $loopId !== $this->loop->id) {
            $this->skipRender();
        }
    }

    public function render()
    {
        // **Sans adhesion, rien ne se lit.** `$loadedMessageIds` voyage dans le
        // snapshot : une personne retiree de la Boucle gardait sa liste, et
        // `syncNewerMessages()` y ajoutait consciencieusement les messages
        // postes apres son depart. Recalculer l'adhesion ne suffisait pas — il
        // fallait que la lecture en depende.
        if (! $this->isMember) {
            $this->loadedMessageIds = [];
        }

        // REMÉDIATION TASK-1549 : `whyCanCorrect` était calculé UNE fois, à
        // l'ouverture du panneau. Un droit révoqué pendant que le panneau reste
        // ouvert laissait donc les boutons « Corriger » vivants jusqu'au
        // prochain `wire:poll`. Recalculé ici, l'affichage redevient honnête.
        //
        // C'est de l'HONNÊTETÉ D'AFFICHAGE, pas une garde : l'autorité reste
        // côté serveur — `startCorrection()` et `submitCorrection()` refusent
        // et le disent, et `HumanClaimCorrection` refait ses propres gardes.
        // Aucune de ces trois vérifications ne remplace les autres.
        if ($this->whyMessageId !== null) {
            $this->whyCanCorrect = $this->canContribute(auth()->user());
        }

        // TASK-1550 : la carte « Depuis cet échange… » se recalcule ici, à
        // l'état courant de la mémoire. Elle coûte deux requêtes indexées quand
        // il n'y a rien — le cas de loin le plus fréquent sous `wire:poll.3s` —
        // parce que `LoopMemoryDigest` court-circuite sur l'ancre puis sur la
        // date de la dernière compilation avant de lire le moindre lignage.
        $this->syncDigestPanel(app(LoopMemoryDigest::class));

        // Le geste n'est offert qu'à qui peut écrire ici, et c'est recalculé à
        // chaque render pour la même raison que `whyCanCorrect` : un droit
        // révoqué ne doit pas laisser des boutons vivants jusqu'au prochain
        // poll. Ce n'est pas une garde — `startCorrection()` et
        // `submitCorrection()` refusent et le disent.
        $this->digestCanCorrect = $this->digestPanel !== null && $this->canContribute(auth()->user());

        $this->syncNewerMessages();

        $messages = $this->loop->messages()
            ->with('sender')
            ->with('replyTo.sender')
            ->with('reactions')
            ->whereIn('id', $this->loadedMessageIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $pinnedMessage = $this->pinnedMessage();
        $pinnedEvent = $this->pinnedEvent();
        $pinnableEventMessageIds = $this->epinglablesEvenements($messages, auth()->user());
        $canUnpinEvent = $pinnedEvent !== null && auth()->user() !== null && $this->canContribute(auth()->user())
            && app(LoopEventService::class)->canManageEvent(auth()->user(), $pinnedEvent['event'], $this->loop);

        $reactionData = [];
        $myReactions = [];
        $userId = auth()->id();

        foreach ($messages as $msg) {
            $counts = [];
            $myReaction = null;

            foreach ($msg->reactions as $reaction) {
                $type = $reaction->reaction_type;
                $counts[$type] = ($counts[$type] ?? 0) + 1;
                if ($reaction->user_id === $userId) {
                    $myReaction = $type;
                }
            }

            $reactionData[$msg->id] = $counts;
            $myReactions[$msg->id] = $myReaction;
        }

        $requestedByNames = $this->requestedByNames($messages);
        // TASK-1316 : les tours IA en cours, vus par les AUTRES membres. Derive
        // des messages deja charges ci-dessus — voir `LoopAiTurnSignal` pour
        // l'audit qui a ecarte `AiTurnLock` comme source d'etat d'interface.
        $pendingAiTurns = $this->pendingAiTurns($messages);
        $projectedRequests = $this->projectedRequests($messages);
        $projectedRequestUrls = $this->projectedRequestUrls($projectedRequests);
        // TASK-1826 — memes idiome et raison que $projectedRequests juste
        // au-dessus : les trois nouvelles cartes (Article, Fichier(s)
        // Dossier, Action Roadmap) relisent leur objet metier EN DIRECT a
        // CHAQUE rendu, jamais un snapshot fige dans `metadata`. Un objet
        // supprime, retire ou devenu inaccessible depuis l'annonce ne doit
        // JAMAIS laisser fuiter son titre, son resume ou son nom — la meme
        // garantie que `projection_unavailable` pour les demandes d'aide.
        $projectedArticles = $this->projectedArticles($messages);
        $projectedArticleUrls = $this->projectedArticleUrls($projectedArticles);
        $projectedDossierFiles = $this->projectedDossierFiles($messages);
        $projectedDossierFileUrls = $this->projectedDossierFileUrls($projectedDossierFiles);
        $projectedRoadmapItems = $this->projectedRoadmapItems($messages);
        $projectedJournalEntries = $this->projectedJournalEntries($messages);
        $projectedFeedPosts = $this->projectedFeedPosts($messages);
        // TASK-1879 — les veilles annoncees, relues en direct et filtrees par droit.
        $projectedWatchItems = $this->projectedWatchItems($messages);
        $aiRoute = $this->aiRoute();
        $canDeleteMessages = $this->canDeleteDisplayedMessages();
        // La vue retire le compositeur plutot que d'accepter un message que
        // sendMessage() refusera : un refus silencieux passe pour une panne.
        $canContribute = $this->canContribute(auth()->user());
        // TASK-1308 : passe explicitement sous un nom DISTINCT de la
        // propriete publique `loop` — Livewire partage deja ses propres
        // proprietes publiques avec la vue par son propre mecanisme
        // (Utils::getPublicPropertiesDefinedOnSubclass + View::with()), qui
        // s'applique APRES le tableau rendu ici et en ecraserait toute
        // entree nommee `loop` (array_merge, la derniere valeur gagne).
        $viewLoop = $this->loop;

        // TASK-1310 : la vue lit une decision deja prise ici par le service —
        // jamais une regle d'eligibilite reimplantee en Blade, qui pourrait
        // diverger de celle que le serveur applique.
        //
        // TASK-1313 : deux questions DISTINCTES, la ou il n'y en avait qu'une.
        //
        //   `$capitalizableMessageIds` — cette BULLE se prete-t-elle au geste ?
        //   `$canCapitalize`           — cette PERSONNE a-t-elle le droit ?
        //
        // Les confondre revenait a cacher la fonctionnalite a qui n'y a pas
        // droit : un membre ordinaire ne pouvait pas meme SAVOIR qu'elle
        // existe. Elle doit etre decouvrable par tous, et refusee clairement a
        // qui ne peut pas — ce qui est une information, pas une frustration.
        //
        // L'affichage ne fait bien sur autorite sur rien :
        // `startCapitalization()` et `saveCapitalization()` reposent sur le
        // service, qui revalide tout.
        $capitalization = app(LoopAnswerCapitalizationService::class);
        $capitalizableMessageIds = [];
        $writableDossiers = collect();
        $canCapitalize = false;

        if ($canContribute && auth()->user()) {
            $writableDossiers = $capitalization->writableDossiers($this->loop, auth()->user());
            $canCapitalize = $writableDossiers->isNotEmpty();

            foreach ($messages as $msg) {
                if ($capitalization->isCapitalizable($this->loop, $msg)) {
                    $capitalizableMessageIds[] = $msg->id;
                }
            }
        }

        return view('livewire.loop-chat', compact(
            'messages',
            'viewLoop',
            'pinnedMessage',
            'pinnedEvent',
            'pinnableEventMessageIds',
            'canUnpinEvent',
            'reactionData',
            'myReactions',
            'requestedByNames',
            'pendingAiTurns',
            'projectedRequests',
            'projectedRequestUrls',
            'projectedArticles',
            'projectedArticleUrls',
            'projectedDossierFiles',
            'projectedDossierFileUrls',
            'projectedRoadmapItems',
            'projectedJournalEntries',
            'projectedFeedPosts',
            'projectedWatchItems',
            'aiRoute',
            'canDeleteMessages',
            'canCapitalize',
            'canContribute',
            'capitalizableMessageIds',
            'writableDossiers',
        ));
    }

    /**
     * Charge toutes les demandes projetees en une requete, explicitement dans
     * le tenant de la Boucle. Une metadata malformee n'atteint jamais la
     * colonne UUID PostgreSQL et aucune requete ne part depuis Blade.
     *
     * @return Collection<string, ServiceRequest>
     */
    private function projectedRequests(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->isServiceRequestProjection())
            ->map(fn (LoopMessage $message) => $message->metadata['service_request_id'])
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return ServiceRequest::withoutGlobalScope(BelongsToOrganizationScope::class)
            ->where('organization_id', $this->loop->organization_id)
            ->whereIn('id', $ids)
            ->with('user')
            ->get()
            ->reject(fn (ServiceRequest $request) => $request->user?->isDeactivated() ?? true)
            ->keyBy('id');
    }

    /** @param Collection<string, ServiceRequest> $requests */
    private function projectedRequestUrls(Collection $requests): array
    {
        $slug = $this->loop->organization?->slug;

        return $requests->mapWithKeys(function (ServiceRequest $request) use ($slug): array {
            $url = $slug && Route::has('organization.requests.show')
                ? route('organization.requests.show', ['organization' => $slug, 'request' => $request->publicRouteKey()])
                : route('requests.show', $request->publicRouteKey());

            return [$request->id => $url];
        })->all();
    }

    /**
     * TASK-1826 — les Articles annonces (`type='blog_post'`), relus EN
     * DIRECT. Meme discipline que `projectedRequests()` : une requete, dans
     * le tenant de la Boucle, et `scopePublished()` — l'autorite UNIQUE deja
     * posee par `BlogPost` — rejette silencieusement tout Article depublie,
     * supprime ou devenu hors tenant depuis l'annonce.
     *
     * @return Collection<string, BlogPost>
     */
    private function projectedArticles(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->type === 'blog_post')
            ->map(fn (LoopMessage $message) => $message->metadata['blog_post_id'] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return BlogPost::published()
            ->where('organization_id', $this->loop->organization_id)
            ->whereIn('id', $ids)
            ->with('user')
            ->get()
            ->keyBy('id');
    }

    /** @param  Collection<string, BlogPost>  $articles */
    private function projectedArticleUrls(Collection $articles): array
    {
        $slug = $this->loop->organization?->slug;

        return $articles->mapWithKeys(function (BlogPost $post) use ($slug): array {
            $url = $slug && Route::has('organization.blog.show')
                ? route('organization.blog.show', ['organization' => $slug, 'post' => $post])
                : route('blog.show', $post);

            return [$post->id => $url];
        })->all();
    }

    /**
     * TASK-1826 — les fichiers Dossiers annonces (`type='dossier_file'`), s'ils
     * portent `file_ids` (messages posterieurs a cette TASK — voir
     * `LoopMessageService::sendDossierFileMessage()`). Un message ANTERIEUR,
     * qui n'a que des noms, ne resout jamais rien ici : la vue degrade vers
     * son ancien rendu, par simple absence de cle.
     *
     * La policy est revalidee ICI, par personne CONNECTEE, a CHAQUE rendu :
     * un fichier supprime ou dont l'acces a ete retire depuis l'annonce ne
     * doit fuiter ni son nom, ni son type, ni sa taille.
     *
     * @return Collection<string, DossierFile>
     */
    private function projectedDossierFiles(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->type === 'dossier_file')
            ->flatMap(fn (LoopMessage $message) => $message->metadata['file_ids'] ?? [])
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $user = auth()->user();

        return DossierFile::query()
            ->where('organization_id', $this->loop->organization_id)
            ->whereIn('id', $ids)
            ->with('dossier')
            ->get()
            ->filter(fn (DossierFile $file) => $user && $user->can('viewFiles', $file))
            ->keyBy('id');
    }

    /** @param  Collection<string, DossierFile>  $files */
    private function projectedDossierFileUrls(Collection $files): array
    {
        $slug = $this->loop->organization?->slug;

        return $files->mapWithKeys(function (DossierFile $file) use ($slug): array {
            if (! $file->dossier_id) {
                return [$file->id => null];
            }

            $url = $slug && Route::has('organization.dossiers.files.show')
                ? route('organization.dossiers.files.show', ['organization' => $slug, 'dossier' => $file->dossier_id, 'file' => $file->id])
                : null;

            return [$file->id => $url];
        })->filter()->all();
    }

    /**
     * TASK-1826 — les actions de Roadmap annoncees (`type='roadmap_action'`),
     * relues EN DIRECT : le statut rendu doit TOUJOURS etre celui, ACTUEL, de
     * l'action — jamais celui fige au moment de l'annonce. Bornee au Dossier
     * ET a la Boucle courante, et seules les actions NON archivees (soft
     * delete) resolvent — une action archivee degrade silencieusement, comme
     * une demande projetee disparue.
     *
     * @return Collection<string, LoopRoadmapItem>
     */
    /**
     * TASK-1879 — les veilles annoncees (`type='watch_item'`), relues EN DIRECT.
     *
     * Le message ne porte que l'identifiant : tout ce qui s'affiche vient de la
     * veille ACTUELLE. Rien ne resout — et la vue rend « Cette veille n'est
     * plus disponible » — quand la veille est supprimee (soft delete), quand le
     * plugin est eteint dans la Boucle ou l'Organization, ou quand le lecteur
     * n'a pas `veille.view`. Bornee a l'Organization ET a la Boucle courantes.
     *
     * @return Collection<string, LoopWatchItem>
     */
    private function projectedWatchItems(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->type === 'watch_item')
            ->map(fn (LoopMessage $message) => $message->metadata['watch_item_id'] ?? null)
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))
            ->unique()
            ->values();

        $user = auth()->user();

        if ($ids->isEmpty() || ! $user instanceof User
            || ! app(LoopWatchService::class)->canView($user, $this->loop)) {
            return collect();
        }

        return LoopWatchItem::query()
            ->where('organization_id', $this->loop->organization_id)
            ->where('loop_id', $this->loop->id)
            ->whereIn('id', $ids)
            ->with('category:id,name')
            ->get()
            ->keyBy('id');
    }

    /**
     * TASK-1879 (demande Cyril, 22/11) — les annonces du Flux diffusees dans la
     * Boucle (message `user`, `metadata.type = announcement`), relues EN DIRECT
     * et filtrees par ce que le lecteur a le droit de voir dans le Flux.
     *
     * @return Collection<string, FeedPost>
     */
    private function projectedFeedPosts(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => ($message->metadata['type'] ?? null) === 'announcement')
            ->map(fn (LoopMessage $message) => $message->metadata['feed_post_id'] ?? null)
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))
            ->unique()
            ->values();

        $user = auth()->user();

        if ($ids->isEmpty() || ! $user instanceof User) {
            return collect();
        }

        return FeedPost::query()
            ->where('organization_id', $this->loop->organization_id)
            ->whereIn('id', $ids)
            ->published()
            ->visibleTo($user)
            ->with(['user', 'organization'])
            ->get()
            ->keyBy('id');
    }

    /**
     * TASK-1879 — les entrees du Journal annoncees (`type='journal_entry'`),
     * relues EN DIRECT (une correction se voit, un retrait degrade la carte).
     * Rien ne resout sans `journal.view` pour le lecteur.
     *
     * @return Collection<string, LoopJournalEntry>
     */
    private function projectedJournalEntries(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->type === 'journal_entry')
            ->map(fn (LoopMessage $message) => $message->metadata['journal_entry_id'] ?? null)
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))
            ->unique()
            ->values();

        $user = auth()->user();

        if ($ids->isEmpty() || ! $user instanceof User
            || ! app(LoopPermissionResolver::class)->can($user, $this->loop, 'journal.view')) {
            return collect();
        }

        return LoopJournalEntry::query()
            ->where('organization_id', $this->loop->organization_id)
            ->where('loop_id', $this->loop->id)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }

    private function projectedRoadmapItems(Collection $messages): Collection
    {
        $ids = $messages
            ->filter(fn (LoopMessage $message) => $message->type === 'roadmap_action')
            ->map(fn (LoopMessage $message) => $message->metadata['roadmap_item_id'] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return LoopRoadmapItem::query()
            ->where('organization_id', $this->loop->organization_id)
            ->where('loop_id', $this->loop->id)
            ->whereIn('id', $ids)
            ->with('assignees')
            ->get()
            ->keyBy('id');
    }

    private function loadInitialMessages(): void
    {
        if (! $this->isMember) {
            $this->loadedMessageIds = [];

            return;
        }

        $this->loadedMessageIds = $this->loop->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($this->messagePageSize)
            ->pluck('id')
            ->reverse()
            ->values()
            ->all();

        $this->updateHasOlderMessages();
    }

    private function syncNewerMessages(): void
    {
        if (! $this->isMember) {
            return;
        }

        if ($this->loadedMessageIds === []) {
            $this->loadInitialMessages();

            return;
        }

        $newest = $this->newestLoadedMessage();

        if (! $newest) {
            $this->loadInitialMessages();

            return;
        }

        $newerIds = $this->newerThan($newest)
            ->pluck('id')
            ->all();

        if ($newerIds !== []) {
            $this->loadedMessageIds = array_values(array_unique(array_merge($this->loadedMessageIds, $newerIds)));
            $this->sortLoadedMessageIds();
        }
    }

    private function oldestLoadedMessage(): ?LoopMessage
    {
        return $this->loadedCursorMessage($this->loadedMessageIds[0] ?? null);
    }

    private function newestLoadedMessage(): ?LoopMessage
    {
        return $this->loadedCursorMessage($this->loadedMessageIds[array_key_last($this->loadedMessageIds)] ?? null);
    }

    private function loadedCursorMessage(?string $messageId): ?LoopMessage
    {
        if ($messageId === null) {
            return null;
        }

        return LoopMessage::where('id', $messageId)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->first();
    }

    private function olderThan(LoopMessage $message)
    {
        return $this->loop->messages()
            ->where(function ($query) use ($message) {
                $query->where('created_at', '<', $message->created_at)
                    ->orWhere(function ($query) use ($message) {
                        $query->where('created_at', $message->created_at)
                            ->where('id', '<', $message->id);
                    });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function newerThan(LoopMessage $message)
    {
        return $this->loop->messages()
            ->where(function ($query) use ($message) {
                $query->where('created_at', '>', $message->created_at)
                    ->orWhere(function ($query) use ($message) {
                        $query->where('created_at', $message->created_at)
                            ->where('id', '>', $message->id);
                    });
            })
            ->orderBy('created_at')
            ->orderBy('id');
    }

    private function messagesAround(LoopMessage $message): Collection
    {
        $older = $this->olderThan($message)
            ->limit(15)
            ->get();

        $newer = $this->newerThan($message)
            ->limit(15)
            ->get();

        return $older
            ->push($message)
            ->merge($newer)
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->values();
    }

    private function updateHasOlderMessages(): void
    {
        $oldest = $this->oldestLoadedMessage();
        $this->hasOlderMessages = $oldest !== null && $this->olderThan($oldest)->exists();
    }

    private function sortLoadedMessageIds(): void
    {
        $this->loadedMessageIds = LoopMessage::whereIn('id', $this->loadedMessageIds)
            ->where('loop_id', $this->loop->id)
            ->where('organization_id', $this->loop->organization_id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    private function canDeleteDisplayedMessages(): bool
    {
        $user = auth()->user();

        if (! $user || $user->isDeactivated()) {
            return false;
        }

        if ($user->is_admin) {
            return true;
        }

        if ($this->loop->organization_id !== $user->organization_id) {
            return false;
        }

        $role = LoopMember::where('loop_id', $this->loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->value('role');

        // Resolved centrally (CP5ter).
        $user = auth()->user();

        return $user !== null
            && app(LoopPermissionResolver::class)->can($user, $this->loop, 'chatloop.manage');
    }

    /**
     * TASK-1316 : les tours IA en cours dans cette Boucle, prets a afficher.
     *
     * La REGLE vit dans `LoopAiTurnSignal` — messages persistes pour l'identite
     * et le mode, verrou T1311 pour la vivacite. Ce qui se decide ici est
     * uniquement l'habillage : l'identite « Organization · Mode », la meme que
     * portera la bulle de reponse.
     *
     * @param  Collection<int, LoopMessage>  $messages
     * @return array<int, array{message_id: string, requester_id: string, requester_name: string, ai_mode: string, identity: string}>
     */
    private function pendingAiTurns(Collection $messages): array
    {
        return array_map(
            fn (array $turn): array => $turn + ['identity' => $this->aiIdentity($turn['ai_mode'])],
            LoopAiTurnSignal::pendingTurns($this->loop, $messages),
        );
    }

    private function requestedByNames(Collection $messages): array
    {
        $requesterIds = $messages
            ->where('type', 'ai')
            ->map(fn (LoopMessage $message) => $message->metadata['requested_by'] ?? null)
            ->filter()
            ->unique()
            ->values();

        if ($requesterIds->isEmpty()) {
            return [];
        }

        $names = User::query()
            ->whereIn('id', $requesterIds)
            ->get()
            ->keyBy('id')
            ->map(fn (User $user) => $user->publicDisplayName());

        $map = [];

        foreach ($messages as $message) {
            if ($message->type !== 'ai') {
                continue;
            }

            $requesterId = $message->metadata['requested_by'] ?? null;

            if ($requesterId !== null && $names->has($requesterId)) {
                $map[$message->id] = (string) $names->get($requesterId);
            }
        }

        return $map;
    }
}
