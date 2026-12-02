<?php

namespace App\Livewire;

use App\Models\AiInteraction;
use App\Models\AiInteractionFeedback;
use App\Models\AiShellMessage;
use App\Models\Category;
use App\Models\Dossier;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Services\Ai\AiShellResponder;
use App\Services\ChatLoop\AiResponseExplanationService;
use App\Support\Ai\AiFabContext;
use App\Support\Ai\AiShellNominativeTurn;
use App\Support\Ai\AiShellPageContext;
use App\Support\Ai\AiShellPinnedContext;
use App\Support\Ai\AiShellThread;
use App\Support\Ai\AiShellTurnCards;
use App\Support\Loops\HelpRequestHandoff;
use DomainException;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/**
 * TASK-1315 — le Shell « BouclePro IA » : la surface conversationnelle qui
 * reste disponible pendant que l'utilisateur navigue.
 *
 * ## Pourquoi un composant monte dans le layout
 *
 * L'application ne fait AUCUNE navigation SPA (`wire:navigate` : 0 occurrence).
 * Chaque page est un rechargement complet, et le composant est donc remonte a
 * chaque page. Ce qui survit n'est pas l'etat du composant : c'est le FIL, en
 * base (`AiShellThread`). Le composant ne fait que le relire.
 *
 * ## Le contexte de page n'accorde aucun droit
 *
 * `$contextKind` / `$contextObjectId` sont `#[Locked]` — Livewire refuse qu'un
 * client les modifie. Mais on ne fait pas reposer une frontiere de tenant sur
 * une signature : `AiShellPageContext` REJOUE la garde de la page a chaque
 * rendu et a chaque action. Un identifiant qui ne passe pas donne un contexte
 * `other` : pas de nom, pas d'URL, pas d'action. C'est la reponse a « et si on
 * forge un identifiant ? » — le Shell ne revele rien parce qu'il ne CONNAIT
 * rien qu'il n'ait revalide.
 *
 * ## Ce composant ne publie jamais
 *
 * La seule action qui touche a une donnee durable est « preparer ma demande » :
 * elle depose un BROUILLON hors session (`HelpRequestHandoff`, T1211) et ouvre
 * le formulaire canonique. C'est un humain qui publie, au bout.
 */
class AiShell extends Component
{
    #[Locked]
    public ?string $organizationId = null;

    #[Locked]
    public ?string $contextKind = null;

    #[Locked]
    public ?string $contextObjectId = null;

    #[Locked]
    public string $routeName = '';

    /**
     * L'identifiant de conversation en cours. `#[Locked]`, et de toute facon
     * RELU en base a chaque montage : le client ne choisit jamais la
     * conversation qu'il lit. C'est ce qui rend le Shell continu d'une page a
     * l'autre sans SPA — meme identifiant, fil relu, contexte recalcule.
     */
    #[Locked]
    public ?string $conversationId = null;

    public string $draft = '';

    public ?string $notice = null;

    public bool $confirmingClear = false;

    /**
     * TASK-1551 — le tour dont le panneau « Pourquoi ? » est ouvert. `null` =
     * fermé. `#[Locked]` : le client ne choisit pas quelle réponse s'explique,
     * et un identifiant forgé ne peut pas remplacer celui que le serveur a
     * validé — même discipline que `judge()`, qui résout toujours le message
     * dans le fil de CETTE personne.
     */
    #[Locked]
    public ?string $whyMessageId = null;

    /**
     * Ce que le serveur a jugé montrable à CE spectateur, et rien d'autre.
     * Voyage dans le snapshot, qui est lisible côté client : aucune donnée
     * refusée n'y entre — les refus y sont des NOMBRES.
     */
    public ?array $whyPanel = null;

    public function mount(): void
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return;
        }

        // Meme regle que `AiFabContext` : sur une route non prefixee,
        // l'Organization courante est celle par defaut de la plateforme — le
        // fil, lui, doit rester celui de l'utilisateur.
        $organization = $user->organization ?? currentOrganization();

        if (! $organization instanceof Organization) {
            return;
        }

        $this->organizationId = (string) $organization->id;

        $context = app(AiShellPageContext::class)->forRequest(request(), $user, $organization);

        $this->routeName = (string) ($context['route'] ?? '');
        $this->contextKind = (string) ($context['kind'] ?? AiShellPageContext::KIND_OTHER);
        $this->contextObjectId = is_array($context['object'] ?? null)
            ? (string) $context['object']['id']
            : null;

        $this->conversationId = app(AiShellThread::class)->currentConversationId($organization, $user);
    }

    /** Un tour de conversation. Le moteur reste celui de la clarification. */
    public function send(AiShellResponder $responder): void
    {
        $this->notice = null;
        $this->confirmingClear = false;

        // Vide AVANT tout travail : un second clic ne renvoie pas la meme
        // question (Livewire serialise les requetes d'un composant, donc les
        // deux appels ne se chevauchent pas et le verrou ne les verrait pas).
        $prompt = trim($this->draft);
        $this->draft = '';

        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null || $prompt === '') {
            return;
        }

        // TASK-1929 correctif 3 (V2) — un panneau deja ouvert ne prolonge pas
        // un reglage coupe depuis : l'assistant de l'Organization et la page
        // ou il s'est ouvert sont relus a chaque tour, sur une Organization
        // relue en base (`actor()`). Memes regles qu'a l'affichage
        // (`AiFabContext`). Le brouillon est rendu au membre.
        if (! ($organization->ai_shell_enabled ?? true)
            || app(AiFabContext::class)->isSurfaceRefusedOnRoute($this->routeName, $organization)) {
            $this->draft = $prompt;
            $this->notice = __('ai.shell_switched_off_notice');

            return;
        }

        if ($this->creditRefusal() !== null) {
            // Le refus reel vit dans `AiEconomicGuard`, atteint par la
            // clarification. Ici on evite seulement un aller-retour inutile.
            $this->notice = $this->creditRefusal();

            return;
        }

        try {
            // TASK-1326 : le contexte epingle est re-resolu ICI, dans la
            // requete du tour — c'est la revalidation « a chaque usage ». Ce
            // qui ne passe plus n'est ni injecte ni conserve.
            $turn = $responder->respond(
                $organization,
                $user,
                $prompt,
                $this->pageContext(),
                $this->conversationId,
                app(AiShellPinnedContext::class)->resolved($organization, $user),
            );

            // La conversation reellement inscrite fait foi — le composant s'y
            // aligne, il ne la decide pas.
            $this->conversationId = (string) $turn['trigger']->conversation_id;
        } catch (RuntimeException $exception) {
            // Message DEJA destine au membre et traduit — `AiTurnLock` leve
            // `ai.shell_turn_in_progress`. Il passe inchange.
            $this->draft = $prompt;
            $this->notice = $exception->getMessage();
        } catch (DomainException $exception) {
            // TASK-1685 — un diagnostic d'exploitation n'est pas une phrase de
            // produit. Les DomainException de ce chemin viennent de
            // `ProviderResolver` (configuration IA de l'Organization absente,
            // desactivee, provider hors allowlist, credential vide) ; leurs
            // messages sont en anglais et portent l'UUID de l'Organization.
            // Mesure : un membre pouvait les lire tels quels dans le bandeau.
            //
            // Le cas « IA desactivee » n'atteint plus ce bandeau, puisque le
            // Shell ne se monte plus du tout (`AiFabContext`). Les autres
            // refus du resolveur, eux, restent atteignables : ce chemin devait
            // donc etre couvert, pas seulement contourne.
            //
            // Le message reel n'est PAS perdu : il part au journal, ou il sert
            // a qui exploite la plateforme.
            report($exception);
            $this->draft = $prompt;
            $this->notice = __('ai.shell_unavailable_notice');
        }

        // Confort d'affichage uniquement : ramener le fil sur le dernier tour.
        $this->dispatch('ai-shell-updated');
    }

    public function askForClear(): void
    {
        $this->confirmingClear = true;
        $this->notice = null;
    }

    public function cancelClear(): void
    {
        $this->confirmingClear = false;
    }

    public function clearThread(AiShellThread $thread): void
    {
        [$user, $organization] = $this->actor();

        $this->confirmingClear = false;

        if ($user === null || $organization === null) {
            return;
        }

        // On efface la conversation que la BASE designe comme courante, jamais
        // un identifiant venu du client.
        $thread->clear($organization, $user, $thread->currentConversationId($organization, $user));

        // Effacer, c'est ouvrir une conversation neuve — pas continuer la
        // precedente sans ses messages.
        $this->conversationId = $thread->currentConversationId($organization, $user);
        $this->notice = null;
    }

    /**
     * « Preparer ma demande » : depose un brouillon et ouvre le formulaire
     * canonique. AUCUNE publication — exactement le trajet de « Continuer ma
     * demande » (T1211), y compris la revalidation de la categorie et de la
     * Boucle de relais contre cette Organization.
     *
     * TASK-1325 : la LoopCard d'un tour transmet l'identifiant de SON message
     * — le brouillon vient de CE tour, pas du dernier. L'identifiant est
     * revalide par le scope `forThread` : celui d'un autre utilisateur, d'une
     * autre Organization ou d'un message inexistant ne resout rien.
     */
    public function prepareRequest(HelpRequestHandoff $handoff, ?string $messageId = null)
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return null;
        }

        $answer = $messageId !== null
            ? AiShellMessage::query()
                ->forThread((string) $organization->id, (string) $user->id)
                ->whereKey($messageId)
                ->where('role', AiShellMessage::ROLE_ASSISTANT)
                ->first()
            : $this->lastAnswer();

        if (! $answer instanceof AiShellMessage) {
            return null;
        }

        $metadata = is_array($answer->metadata) ? $answer->metadata : [];
        $status = $metadata['status'] ?? null;

        // TASK-1552 — un tour NERVOUS SYSTEM debouche, lui aussi.
        //
        // Le verrou historique etait `status === ANSWERED`, et il coupait tout
        // le Nervous System : People, reference, documentaire — tous sortent en
        // `NON_INTERACTION` par construction, tous AVANT `generate()`. « Qui
        // peut m'aider ? » n'avait donc aucune suite possible.
        //
        // L'ouverture est DECLARATIVE et BORNEE PAR PRODUCTEUR, jamais
        // permissive : un tour non-interaction n'est recevable que s'il vient
        // d'une branche Nervous System autorisee a declarer
        // (`AiShellResponder::CARD_PRODUCERS`) ET qu'il a lui-meme ECRIT une
        // Boucle de relais. `BLOCKED` et `UNAVAILABLE` restent refuses — aucune
        // reponse n'a eu lieu, il n'y a rien a preparer. Une reponse
        // conversationnelle non plus : son producteur n'est pas dans la liste.
        $declares = $status === AiShellResponder::STATUS_NON_INTERACTION
            && in_array($metadata['producer'] ?? null, AiShellResponder::CARD_PRODUCERS, true)
            && is_string($metadata['suggested_loop_id'] ?? null)
            && $metadata['suggested_loop_id'] !== '';

        if ($status !== AiShellResponder::STATUS_ANSWERED && ! $declares) {
            return null;
        }

        // TASK-1350 : une OFFRE ne se prepare jamais en demande. Le bouton
        // n'est pas rendu pour un tour d'offre (la LoopCard porte alors
        // « Proposer de l'aide »), mais un `messageId` vient du client : la
        // garde est donc rejouee ici, comme celle du statut juste au-dessus.
        // L'absence de la cle vaut « demande » — les tours anterieurs a
        // TASK-1350 gardent exactement leur comportement.
        if (($metadata['intent'] ?? null) === AiShellTurnCards::INTENT_OFFER) {
            return null;
        }

        $categoryId = $metadata['suggested_category']['id'] ?? null;
        $category = $categoryId !== null
            ? Category::query()->whereKey($categoryId)->where('organization_id', $organization->id)->first(['id'])
            : null;

        $relayLoop = $this->suggestedLoop($answer);

        // TASK-1552 — la DECLARATION est de la metadata ; l'AUTORITE est
        // `suggestedLoop()`, qui rejoue la garde de la page. Pour un tour
        // Nervous System, toute l'affordance repose sur cette Boucle : si elle
        // ne resout plus — adhesion retiree, Boucle archivee, tenant different
        // — le tour n'a plus rien a proposer, et preparer une demande sans
        // relais serait offrir un geste que le tour n'a jamais porte.
        //
        // La verification vit ICI, apres la resolution, et pas dans la garde
        // de statut plus haut : une garde qui ferait confiance a la metadata
        // seule rendrait l'ACL dependante de l'ORDRE DES APPELS — la classe de
        // defaut que la remediation de T1549 a fermee.
        if ($status !== AiShellResponder::STATUS_ANSWERED && $relayLoop === null) {
            return null;
        }

        // TASK-1552 — LE point ou le brouillon peut mentir, et ou il ne ment pas.
        //
        // Sur un tour REPONDU, `message_draft` est le texte que la
        // clarification a redige A LA PREMIERE PERSONNE pour cette personne :
        // c'est sa demande, formulee avec elle. Le comportement est inchange.
        //
        // Un tour Nervous System n'en a pas. Retomber sur `$answer->content`
        // sement le brouillon avec la REPONSE DE L'IA — « voici trois
        // personnes qui pourraient aider… ». La personne arriverait sur le
        // formulaire avec une demande qu'elle n'a jamais ecrite, redigee par la
        // machine, a sa place.
        //
        // La source honnete est a un `reply_to_id` de distance : le message
        // humain qui a declenche le tour. C'est SA phrase. Et le TITRE reste
        // vide — un tour NS n'en produit aucun, en fabriquer un serait la meme
        // faute en plus petit. La categorie aussi : rien n'est devine.
        $description = trim((string) ($metadata['message_draft'] ?? ''));

        if ($description === '') {
            $description = $status === AiShellResponder::STATUS_ANSWERED
                ? (string) $answer->content
                : trim((string) $answer->replyTo?->content);
        }

        $handoff->storeDraft($user, $organization, [
            'title' => (string) ($metadata['title'] ?? ''),
            'description' => $description,
            'relay_loop_id' => $relayLoop?->id,
            'category_id' => $category?->id,
            // TASK-1553 — sur quoi cette proposition se fonde, porte JUSQU'AU
            // formulaire. Sans elle, la personne devait decider d'envoyer
            // quelque chose sans savoir d'ou cela venait.
            //
            // Rien n'est reconstruit : le fait vient d'une resolution SERVEUR
            // qui vient d'avoir lieu (`suggestedLoop()` a rejoue la garde de
            // page), et la formulation vient de la carte du tour, ecrite avant
            // tout aplatissement en prose. Aucune lecture de texte genere.
            'provenance' => $this->draftProvenance($answer, $relayLoop),
        ]);

        return redirect()->to($this->requestsCreateUrl($organization));
    }

    /**
     * TASK-1326 — epingler un objet au contexte du Shell. Le couple (kind, id)
     * vient du client — comme le `messageId` de `prepareRequest` — et il est
     * REVALIDE par la garde de la page de l'objet au moment du geste : un
     * identifiant forge ne peut epingler qu'un objet que l'utilisateur peut
     * deja voir dans SA Organization. Epingler n'accorde rien : chaque usage
     * du pin rejoue la meme garde.
     */
    /**
     * TASK-1486 — « Cette reponse vous a-t-elle aide ? »
     *
     * ## Ce qui existait, et ce qui manquait
     *
     * `ai_interaction_feedbacks` est en place depuis TASK-1256 : deux verdicts
     * — `helpful` / `improve` —, un commentaire libre, un ancrage tenant en FK
     * CASCADE, et une politique de retention deja declaree dans
     * `UserDataLifecycleRegistry`. Rien de tout cela n'est cree ici.
     *
     * Ce qui manquait etait le BRANCHEMENT. Mesure du 2026-09-09 : 281
     * interactions IA, dix fonctions, **une seule** instrumentee — le blog
     * explorer, 26 interactions, et zero verdict jamais recueilli. Le Shell,
     * qui pese 87 interactions a lui seul, n'avait aucun moyen de dire si sa
     * reponse avait servi a quelque chose.
     *
     * ## Les quatre gardes, et pourquoi chacune
     *
     * `$messageId` vient du CLIENT. Chaque garde est donc rejouee ici, comme
     * dans `prepareRequest()` :
     *
     *  1. le message appartient a CE fil — `forThread()` scope d'abord par
     *     (organization_id, user_id) ;
     *  2. c'est une REPONSE, et une reponse effectivement REPONDUE : les
     *     statuts degrades n'ont produit aucun appel provider, donc aucune
     *     trace a juger ;
     *  3. la trace pointee appartient a CETTE Organization **et a CET
     *     utilisateur**. Cette seconde condition est la plus importante du
     *     lot : sans elle, un membre pourrait poster l'identifiant d'une trace
     *     d'un collegue et decouvrir, par la reponse, qu'elle existe. Un
     *     verdict ne se donne que sur SA propre reponse ;
     *  4. le verdict est l'une des deux valeurs admises par le modele.
     *
     * ## Ce que ce geste n'est pas
     *
     * Ni une notation d'utilisateur, ni une lecture de conversation, ni un
     * consentement d'entrainement — le modele de TASK-1256 le dit deja : aucun
     * champ export / training / consent n'existe sur cette table, par
     * construction. C'est un humain qui juge UNE reponse qu'il a lui-meme
     * provoquee.
     *
     * `updateOrCreate` sur (interaction, utilisateur) : un avis se change,
     * il ne s'empile pas.
     */
    public function judge(string $messageId, string $verdict): void
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return;
        }

        if (! in_array($verdict, AiInteractionFeedback::VERDICTS, true)) {
            return;
        }

        $answer = AiShellMessage::query()
            ->forThread((string) $organization->id, (string) $user->id)
            ->whereKey($messageId)
            ->where('role', AiShellMessage::ROLE_ASSISTANT)
            ->first();

        if (! $answer instanceof AiShellMessage) {
            return;
        }

        $metadata = is_array($answer->metadata) ? $answer->metadata : [];

        if (($metadata['status'] ?? null) !== AiShellResponder::STATUS_ANSWERED) {
            return;
        }

        $interactionId = $metadata['ai_interaction_id'] ?? null;

        if (! is_string($interactionId) || $interactionId === '') {
            return;
        }

        // La trace doit etre celle de CE tenant ET de CET utilisateur.
        $interaction = AiInteraction::query()
            ->whereKey($interactionId)
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $interaction instanceof AiInteraction) {
            return;
        }

        AiInteractionFeedback::query()->updateOrCreate(
            ['ai_interaction_id' => $interaction->id, 'user_id' => $user->id],
            ['organization_id' => $interaction->organization_id, 'verdict' => $verdict],
        );
    }

    /**
     * TASK-1551 — « Pourquoi cette réponse ? » sur un tour du Shell.
     *
     * Ce composant ne décide RIEN : il résout le tour dans le fil de cette
     * personne (exactement comme {@see self::judge()}), puis demande au lecteur
     * standard ce qui est montrable. Ouvrir n'écrit rien, nulle part — ni
     * mémoire, ni verdict, ni trace.
     *
     * ## La garde porte sur la TRACE, jamais sur le statut
     *
     * Piège mesuré au Gate SPEC : `judge()` exige `STATUS_ANSWERED`, or les
     * QUATRE branches du Shell qui écrivent `metadata['sources']` sortent en
     * `STATUS_NON_INTERACTION`. Reprendre cette garde ici aurait livré une
     * fonctionnalité morte — verte en test sur un tour fabriqué, sans effet sur
     * un seul tour réel. Ce qui rend une réponse explicable, c'est qu'elle
     * porte une trace exploitable, pas son statut.
     *
     * ## Le Shell explique, il n'écrit pas
     *
     * Aucun formulaire de correction n'existe ici, et ce n'est pas une règle de
     * vue : `ClaimProvenanceReader::provenance()` reçoit `null` comme Boucle
     * courante et rend donc `can_correct = false` par construction. Corriger se
     * fait dans la Boucle source, par le chemin standard de T1549 — le panneau
     * y conduit, il ne le double pas.
     */
    public function showWhy(string $messageId, AiResponseExplanationService $explanations): void
    {
        $this->closeWhy();

        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return;
        }

        $answer = AiShellMessage::query()
            ->forThread((string) $organization->id, (string) $user->id)
            ->whereKey($messageId)
            ->where('role', AiShellMessage::ROLE_ASSISTANT)
            ->first();

        if (! $answer instanceof AiShellMessage) {
            return;
        }

        $metadata = is_array($answer->metadata) ? $answer->metadata : [];
        $interactionId = $metadata['ai_interaction_id'] ?? null;

        if (! is_string($interactionId) || $interactionId === '') {
            return;
        }

        // La trace doit être celle de CE tenant ET de CETTE personne — la même
        // exigence que `judge()`, et pour la même raison.
        $interaction = AiInteraction::query()
            ->whereKey($interactionId)
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $interaction instanceof AiInteraction) {
            return;
        }

        $imeta = is_array($interaction->metadata) ? $interaction->metadata : [];
        $publicSources = is_array($metadata['sources'] ?? null) ? array_values($metadata['sources']) : [];

        // `$currentLoop = null` : le Shell n'est dans aucune conversation.
        $cite = $explanations->citedProvenance(
            $organization,
            null,
            $user,
            $publicSources,
            is_array($imeta['retrieval'] ?? null) ? $imeta['retrieval'] : null,
        );

        $memory = $cite['memory'];
        $documents = $cite['documents'];

        $rien = ($memory === null || ($memory['entries'] === [] && $memory['denied_count'] === 0))
            && ($documents === null || ($documents['entries'] === [] && $documents['masked_count'] === 0))
            && $cite['unreachable_count'] === 0;

        if ($rien) {
            // Rien de prouvable sur ce tour. On n'ouvre pas un panneau vide :
            // il laisserait croire que BouclePro a répondu sans rien, alors
            // qu'on ne sait simplement rien en dire.
            return;
        }

        $this->whyMessageId = (string) $answer->id;
        $this->whyPanel = [
            'memory' => $memory === null ? null : [
                'entries' => array_map($this->withLoopUrl(...), $memory['entries']),
                'denied_count' => $memory['denied_count'],
            ],
            'documents' => $documents,
            'unreachable_count' => $cite['unreachable_count'],
        ];
    }

    public function closeWhy(): void
    {
        $this->whyMessageId = null;
        $this->whyPanel = null;
    }

    /**
     * L'ADRESSE de la Boucle de portée, ajoutée à une entrée mémoire.
     *
     * Le lecteur standard ne rend `source_loop_id` que pour une Boucle qu'il a
     * lui-même jugée lisible par ce spectateur ; la charger ici ne rouvre donc
     * aucun droit. La contrainte de tenant est reposée quand même : une
     * autorité ne se croit pas sur parole quand la vérifier coûte une clause.
     *
     * `workspaceUrl()` est le constructeur canonique du dépôt — il résout
     * l'Organization de la Boucle ELLE-MÊME, jamais celle de la requête
     * courante.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function withLoopUrl(array $entry): array
    {
        $loopId = $entry['source_loop_id'] ?? null;
        $entry['loop_url'] = null;

        if (! is_string($loopId) || $loopId === '') {
            return $entry;
        }

        $loop = Loop::query()
            ->whereKey($loopId)
            ->where('organization_id', $this->organizationId)
            ->first();

        $entry['loop_url'] = $loop?->workspaceUrl();

        return $entry;
    }

    public function pin(AiShellPinnedContext $pins, string $kind, string $objectId): void
    {
        $this->notice = null;
        $this->confirmingClear = false;

        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return;
        }

        $status = $pins->pin($organization, $user, $kind, $objectId);

        if ($status === AiShellPinnedContext::PIN_LIMIT_REACHED) {
            $this->notice = __('ai.shell_pin_limit_reached', ['max' => $pins->limit()]);
        }
    }

    /**
     * Retirer un pin — retrancher une entree de sa propre session, rien
     * d'autre. Une valeur forgee ne retire rien ou retire un pin : inoffensif.
     */
    public function unpin(AiShellPinnedContext $pins, string $kind, string $objectId): void
    {
        $this->notice = null;

        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return;
        }

        $pins->unpin($organization, $kind, $objectId);
    }

    public function render(): View
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null || ! $this->enabled()) {
            return view('livewire.ai-shell', ['shell' => null]);
        }

        $thread = app(AiShellThread::class);

        // La conversation lue est celle que la BASE porte, pas celle que le
        // client annonce : `conversation_id` regroupe, il n'ouvre rien. Sur un
        // fil VIDE il n'y a rien a imposer — on garde alors l'identifiant deja
        // affiche, sinon chaque rendu en fabriquerait un nouveau.
        $conversationId = $thread->persistedConversationId($organization, $user)
            ?? $this->conversationId
            ?? $thread->currentConversationId($organization, $user);
        $this->conversationId = $conversationId;

        $messages = $thread->messages($organization, $user, $conversationId);
        $context = $this->pageContext();

        // TASK-1326 : les pins re-resolus MAINTENANT — la liste affichee est
        // celle qui serait injectee au prochain tour, et ce qui ne passe plus
        // sa garde vient d'etre retire de la session. L'utilisateur voit
        // exactement ce qui est epingle.
        $pinnedContext = app(AiShellPinnedContext::class);
        $pins = $pinnedContext->resolved($organization, $user);

        $object = is_array($context['object'] ?? null) ? $context['object'] : null;
        $pinnable = $object !== null
            && in_array($object['type'] ?? null, AiShellPinnedContext::KINDS, true)
            && ! collect($pins)->contains(
                fn (array $pin): bool => $pin['kind'] === ($object['type'] ?? null) && $pin['id'] === (string) $object['id'],
            );

        // TASK-1325 : les cartes de chaque tour, re-resolues et re-autorisees
        // MAINTENANT — une carte dont l'objet ne passe plus sa garde n'existe
        // plus. Une instance unique par rendu : son memo d'eligibilite tient
        // le cout constant.
        $turnCards = app(AiShellTurnCards::class);
        // TASK-1486 — le verdict DEJA donne par cette personne sur chacune de
        // ces reponses, en UNE requete.
        //
        // Il est relu en base a chaque rendu, jamais garde cote client : un
        // avis qui survivrait a son retrait, ou qui s'afficherait pour
        // quelqu'un d'autre, serait pire que pas d'avis du tout. Le scope part
        // de l'utilisateur — on ne lit jamais le verdict d'un tiers.
        $judgeableIds = $messages
            ->map(fn (AiShellMessage $m): ?string => is_array($m->metadata) ? ($m->metadata['ai_interaction_id'] ?? null) : null)
            ->filter(fn ($id): bool => is_string($id) && $id !== '')
            ->values()
            ->all();

        // Aucun tour jugeable dans ce fil : aucune requete. Ce n'est pas une
        // micro-optimisation gratuite — c'est le cas de TOUS les fils ecrits
        // avant cette tranche, et ils ne doivent rien couter de plus qu'avant.
        $verdicts = $judgeableIds === []
            ? []
            : AiInteractionFeedback::query()
                ->where('user_id', $user->id)
                ->where('organization_id', $organization->id)
                ->whereIn('ai_interaction_id', $judgeableIds)
                ->pluck('verdict', 'ai_interaction_id')
                ->all();

        $cards = [];
        // TASK-1546 (audit) — le texte NOMINATIF, revalide MAINTENANT.
        //
        // Les cartes ne suffisaient pas, et pas par oubli : `forDisplay()` ne
        // rend des cartes que sur un tour `STATUS_ANSWERED`, or les tours
        // People/Self sont `STATUS_NON_INTERACTION`. Leurs cartes n'atteignent
        // jamais l'ecran — seul le texte l'atteint, et c'est lui qui portait
        // les noms d'un ensemble eligible calcule a un autre moment.
        //
        // Une seule instance par rendu, comme pour les cartes : les tours qui
        // ne nomment personne rendent leur contenu sans aucune requete.
        $nominative = app(AiShellNominativeTurn::class);
        $bodies = [];

        foreach ($messages as $message) {
            $displayable = $turnCards->forDisplay($organization, $user, $message);

            if ($displayable !== []) {
                $cards[(string) $message->id] = $displayable;
            }

            $body = $nominative->displayContent($organization, $user, $message);

            if ($body !== (string) $message->content) {
                $bodies[(string) $message->id] = $body;
            }
        }

        // TASK-1469 : « ou suis-je ? », resolu par la MEME autorite que le FAB.
        // Un contexte reconstitue depuis une requete Livewire n'a pas de route
        // de page : le repli `unknown` ne dit rien de faux.
        $surface = (string) ($context['surface'] ?? AiShellPageContext::SURFACE_UNKNOWN);

        // Une seule lecture du contexte FAB par rendu : `fab()` appelle
        // `AiFabContext::forRequest()`, et l'appeler quatre fois recalculerait
        // quatre fois le credit.
        $fab = $this->fab();

        return view('livewire.ai-shell', [
            'shell' => [
                'context' => $context,
                'surface' => $surface,
                // TASK-1484 : `usage_reference` ne fait PLUS partie du rendu.
                //
                // TASK-1477 le calculait ici pour l'afficher en bloc. Mesure
                // faite, c'etait son seul consommateur cote membre — le texte
                // etait recite a l'ecran et n'atteignait jamais le modele. Il
                // est desormais lu dans `AiShellResponder::situated()`, au
                // moment du tour, et il ANCRE la reponse.
                //
                // Le laisser ici couterait une resolution de reference a
                // CHAQUE rendu du composant — donc a chaque navigation — pour
                // une valeur que plus personne ne lit.
                'here' => $this->hereLabel($context),
                'conversation_id' => $conversationId,
                'messages' => $messages,
                'cards' => $cards,
                // TASK-1546 (audit) : contenu revalide, par identifiant de
                // message. Absent = le contenu stocke est encore exact.
                'bodies' => $bodies,
                // TASK-1486 : `ai_interaction_id` => verdict, pour CETTE
                // personne uniquement.
                'verdicts' => $verdicts,
                'pins' => $pins,
                'pinnable' => $pinnable
                    ? ['kind' => (string) $object['type'], 'id' => (string) $object['id'], 'label' => (string) $object['label']]
                    : null,
                'pin_limit' => $pinnedContext->limit(),
                'actions' => $this->actions($context),
                'refusal' => $fab['refusal_message'] ?? null,
                'offers_url' => $fab['offers_url'] ?? null,
                // TASK-1478 — le credit descend ici. Il vivait dans le panneau
                // du FAB, qui etait l'etape intermediaire que ce lot supprime :
                // le laisser la-bas l'aurait rendu invisible.
                //
                // Aucune seconde lecture : ces trois entrees viennent du MEME
                // tableau `$fab` que le refus et le lien d'offres, calcule une
                // fois par rendu. `AiFabContext` reste la seule autorite du
                // credit, et ce panneau n'en montre que ce qu'elle a produit.
                'credit' => $fab['credit'] ?? null,
                'credit_label' => $fab['credit_label'] ?? null,
                'credit_tone' => $fab['credit_tone'] ?? 'ok',
                'usage_url' => $fab['usage_url'] ?? null,
                // TASK-1350 (P0) : le nom de l'Organization DEJA resolue par
                // `actor()` pour ce rendu — aucun resolver de plus, aucune
                // requete de plus. Il n'est qu'affiche, sous le choix humain :
                // il n'accorde rien et ne franchit aucune frontiere de tenant.
                'organization_name' => (string) $organization->name,
                // TASK-1350 : le parcours canonique « Proposer de l'aide »,
                // tenant-aware, construit par la meme cascade que
                // `requestsCreateUrl()`. Un lien n'accorde rien : le controleur
                // cible rejoue sa garde au clic.
                'offer_help_url' => $this->servicesCreateUrl($organization),
                'max_input_chars' => (int) config('ai.shell.max_input_chars', 2000),
            ],
        ]);
    }

    /**
     * Les actions natives du Shell restantes. TASK-1325 : « ouvrir la Boucle
     * suggeree » et « preparer ma demande » ne vivent plus en bas de fil —
     * elles appartiennent a la LoopCard de CHAQUE tour ({@see AiShellTurnCards}),
     * ou elles restent revalidees de la meme facon. Ne subsiste ici que
     * l'action liee au CONTEXTE de page, pas a un tour.
     *
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>>
     */
    private function actions(array $context): array
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return [];
        }

        $objectId = (string) ($context['object']['id'] ?? '');
        $fab = app(AiFabContext::class);

        // TASK-1363 — le Shell tend les actions que la page autorise DEJA.
        //
        // Il n'en offrait qu'UNE : `loopActions()` etait appele, puis trois
        // actions sur quatre etaient jetees par un `firstWhere()`. Le Shell
        // nommait donc des possibilites — depuis T1359, il les enonce meme en
        // toutes lettres — sans jamais les tendre.
        //
        // AUCUNE garde n'est ecrite ici, et c'est le point central :
        // `AiFabContext` reste l'UNIQUE autorite des actions. Il rend `[]`
        // pour un non-membre, pour une Boucle non ecrivable, pour un Dossier
        // que la personne ne peut pas voir. Recopier ou assouplir ces regles
        // creerait une seconde politique — exactement ce que la maison
        // interdit depuis T1315.
        $available = match ($context['kind'] ?? null) {
            AiShellPageContext::KIND_LOOP => ($loop = Loop::query()->find($objectId)) instanceof Loop
                ? $fab->loopActions($loop, $user)
                : [],
            AiShellPageContext::KIND_DOSSIER => ($dossier = Dossier::query()->find($objectId)) instanceof Dossier
                ? $fab->dossierActions($dossier, $user)
                : [],
            default => [],
        };

        $actions = [];

        foreach ($available as $action) {
            // Une action sans evenement n'est pas rendue : le Shell ne
            // fabrique jamais une destination, il relaie celle que l'autorite
            // a produite.
            if (($action['kind'] ?? null) !== 'event' || ! is_string($action['event'] ?? null)) {
                continue;
            }

            $actions[] = [
                'key' => 'shell_'.$action['key'],
                'kind' => 'event',
                'label' => $action['label'],
                'event' => $action['event'],
                // `detail` porte le parametre de l'action — le Resume nomme la
                // Card a ouvrir. La vue l'ecrasait par `{}` : le bouton
                // partait, et n'ouvrait rien.
                'detail' => is_array($action['detail'] ?? null) ? $action['detail'] : null,
            ];
        }

        return $actions;
    }

    /**
     * La Boucle suggeree par un tour, RE-RESOLUE sous la garde de la page.
     * L'identifiant seul est stocke ; s'il ne passe plus, il n'existe plus.
     */
    /**
     * TASK-1553 — les fondements de la proposition, tels que le SERVEUR peut
     * les prouver, et rien de plus.
     *
     * Deux niveaux, et la distinction est le sujet (motif T1321) :
     *
     *  - `verified` : un FAIT etabli par une requete serveur. Ici l'adhesion
     *    active a la Boucle de relais — et elle vient d'etre reverifiee par
     *    `suggestedLoop()`, qui rejoue la garde de page. Sans Boucle resolue,
     *    aucun fait : le tableau reste vide plutot que d'affirmer.
     *  - `ai_wording` : la FORMULATION du modele, `verified: false`, jamais une
     *    preuve. Elle est lue sur la carte de Boucle du tour — une structure
     *    ecrite AVANT `situated()`, donc avant tout aplatissement en prose. Un
     *    tour Nervous System n'en a aucune, et on n'en invente pas.
     *
     * @return array<string, mixed>
     */
    private function draftProvenance(AiShellMessage $answer, ?Loop $relayLoop): array
    {
        $metadata = is_array($answer->metadata) ? $answer->metadata : [];
        $wording = null;

        foreach ((array) ($metadata['cards'] ?? []) as $card) {
            if (! is_array($card) || ($card['type'] ?? null) !== AiShellTurnCards::TYPE_LOOP) {
                continue;
            }

            $texte = trim((string) ($card['ai_wording'] ?? ''));
            $wording = $texte === '' ? null : ['text' => $texte, 'verified' => false];

            break;
        }

        return [
            'origin' => 'shell',
            'verified' => $relayLoop === null
                ? []
                : [['type' => 'active_membership', 'loop_id' => (string) $relayLoop->id]],
            'ai_wording' => $wording,
        ];
    }

    private function suggestedLoop(AiShellMessage $answer): ?Loop
    {
        $loopId = is_array($answer->metadata) ? ($answer->metadata['suggested_loop_id'] ?? null) : null;

        if (! is_string($loopId) || $loopId === '') {
            return null;
        }

        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return null;
        }

        $resolved = app(AiShellPageContext::class)->resolve(
            $user,
            $organization,
            AiShellPageContext::KIND_LOOP,
            $loopId,
        );

        return is_array($resolved['object'] ?? null)
            ? Loop::query()->find($resolved['object']['id'])
            : null;
    }

    private function lastAnswer(): ?AiShellMessage
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return null;
        }

        $thread = app(AiShellThread::class);
        $last = $thread->messages($organization, $user, $thread->currentConversationId($organization, $user), 1)->last();

        return $last instanceof AiShellMessage && $last->role === AiShellMessage::ROLE_ASSISTANT ? $last : null;
    }

    /** @return array<string, mixed> */
    /**
     * TASK-1365 — le LIEU tel qu'on l'affiche sous le composer, ou une chaine
     * vide.
     *
     * Le libelle vient tel quel de `AiShellPageContext`, l'autorite de T1359 :
     * cette methode ne resout rien, elle n'ecrit aucune regle de route, et ne
     * lit ni URL, ni chemin, ni identifiant.
     *
     * Elle ne fait qu'une chose, et c'est la seule qui manquait : **fermer la
     * liste**. Hors des quatre lieux gouvernes, `label()` retombe sur le nom de
     * l'Organization — ce qui presenterait un TENANT comme un LIEU. C'est
     * exactement le defaut fail-open corrige dans `hereLines()` en T1359, et il
     * ne doit pas reapparaitre trois lignes plus bas dans un pied de page.
     *
     * Rien afficher vaut mieux que fabriquer un contexte.
     *
     * @param  array<string, mixed>  $context
     */
    private function hereLabel(array $context): string
    {
        $allowed = in_array($context['kind'] ?? null, [
            AiShellPageContext::KIND_LOOP,
            AiShellPageContext::KIND_DOSSIER,
            AiShellPageContext::KIND_ARTICLE,
            AiShellPageContext::KIND_DASHBOARD,
        ], true);

        return $allowed ? trim((string) ($context['label'] ?? '')) : '';
    }

    private function pageContext(): array
    {
        [$user, $organization] = $this->actor();

        if ($user === null || $organization === null) {
            return [];
        }

        return app(AiShellPageContext::class)->resolve(
            $user,
            $organization,
            $this->contextKind,
            $this->contextObjectId,
            $this->routeName,
        );
    }

    /** @return array{0: ?User, 1: ?Organization} */
    private function actor(): array
    {
        $user = auth()->user();

        if (! $user instanceof User || $this->organizationId === null) {
            return [null, null];
        }

        $organization = Organization::query()->find($this->organizationId);

        // Le fil est celui de l'utilisateur dans SON Organization : si le
        // couple ne tient plus, il n'y a pas de fil a montrer.
        if (! $organization instanceof Organization) {
            return [null, null];
        }

        $own = $user->organization ?? currentOrganization();

        if (! $own instanceof Organization || (string) $own->id !== (string) $organization->id) {
            return [null, null];
        }

        return [$user, $organization];
    }

    private function creditRefusal(): ?string
    {
        return $this->fab()['refusal_message'] ?? null;
    }

    /** @return array<string, mixed> */
    private function fab(): array
    {
        $user = auth()->user();

        return $user instanceof User
            ? (app(AiFabContext::class)->forRequest(request(), $user) ?? [])
            : [];
    }

    private function enabled(): bool
    {
        return (bool) config('ai.shell.enabled', true) && (bool) config('ai.fab.enabled', true);
    }

    private function requestsCreateUrl(Organization $organization): string
    {
        if (RouteFacade::has('organization.requests.create')) {
            return route('organization.requests.create', ['organization' => $organization->slug]);
        }

        return route('requests.create');
    }

    /** TASK-1350 — meme cascade, pour « Proposer de l'aide ». */
    private function servicesCreateUrl(Organization $organization): ?string
    {
        if (RouteFacade::has('organization.services.create')) {
            return route('organization.services.create', ['organization' => $organization->slug]);
        }

        return RouteFacade::has('services.create') ? route('services.create') : null;
    }
}
