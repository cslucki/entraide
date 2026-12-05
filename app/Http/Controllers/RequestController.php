<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Loop;
use App\Models\LoopHelpRequestRelay;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\RequestAttachment;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ai\ClarifyUserHelpRequestService;
use App\Services\HelpRequestRelayService;
use App\Services\ServiceRequestLifecycle;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiFeatureGate;
use App\Support\Ai\AiRefusedException;
use App\Support\Entraide\AnnonceSlug;
use App\Support\Entraide\EntraidesRealisees;
use App\Support\Entraide\MessageSysteme;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventEmitter;
use App\Support\Loops\HelpRequestHandoff;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RequestController extends Controller
{
    public function __construct(
        private readonly ClarifyUserHelpRequestService $clarifier,
        private readonly HelpRequestRelayService $relais,
        private readonly HelpRequestHandoff $handoff,
    ) {}

    /**
     * TASK-1935 P12 — `$request` est le SEGMENT de l'adresse : l'identifiant de la demande, ou son
     * slug dans l'Organization courante. Plus de liaison implicite par identifiant ici : c'est
     * `AnnonceSlug::resoudre()` qui trouve la demande, et une arrivee par identifiant est
     * redirigee vers l'adresse par slug.
     */
    public function show(string $request): View|RedirectResponse
    {
        $organization = currentOrganization();
        $segment = $request;
        $request = AnnonceSlug::resoudre(ServiceRequest::class, $segment, $organization?->id);

        if (! $organization || ! $request instanceof ServiceRequest) {
            abort(404);
        }

        $request->load(['user', 'category', 'skill', 'attachments']);

        if ($request->user?->banned_at !== null) {
            abort(404);
        }

        if ($canonique = AnnonceSlug::redirectionCanonique($request, $segment, 'request')) {
            return $canonique;
        }

        $ogTitle = $request->title;
        $ogDescription = Str::limit(strip_tags($request->description), 160);
        $ogImage = null;

        // TASK-1754 (§4.2a) — meme defaut cote DEMANDES (« Proposer mon aide »).
        // L'enonce de Cyril ne citait que le cote propositions ; la recette a
        // montre que le cul-de-sac existait identiquement ici.
        $echangeActif = auth()->check()
            ? Transaction::echangeActif(auth()->id(), null, $request->id)
            : null;

        // TASK-1935 P3 (demande Cyril, 05/12) — « tout le monde doit voir la liste des repondants »,
        // comme sur le detail du tableau de bord, et l'aide y garde ses boutons.
        //
        // L'auteur voit TOUTES les propositions (comme sur son tableau de bord). Les autres membres
        // voient les personnes dont l'aide est proposee, en cours ou terminee — pas celles dont la
        // proposition a ete declinee ou annulee : afficher « Proposition declinee » a cote d'un nom,
        // a toute l'Organization, n'aiderait personne. Chacun voit toujours SA propre ligne.
        $moi = auth()->id();
        $repondants = $request->transactions()
            ->with('seller')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Transaction $echange): bool => $moi === $request->user_id
                || $moi === $echange->seller_id
                || in_array($echange->status, ['pending', 'accepted', 'buyer_done', 'completed'], true))
            ->values();

        // TASK-1935 P5 — « Cloturer : les commentaires ont suffi » n'est offert a l'aide que si une
        // AUTRE personne a commente (regle de T1934 C4.e, qui vivait dans le bloc des commentaires).
        $commentairesDAutrui = $moi === $request->user_id
            && $request->status !== 'closed'
            && EntraideComment::query()
                ->where('commentable_type', $request->getMorphClass())
                ->where('commentable_id', $request->getKey())
                ->where('is_approved', true)
                ->where('user_id', '!=', $request->user_id)
                ->exists();

        // TASK-1935 P11 — les Boucles ou la demande est diffusee, avec la regle de l'explorateur :
        // le nom d'une Boucle privee n'est donne qu'a ses membres.
        $bouclesLiees = EntraidesRealisees::boucles(
            (string) $request->organization_id,
            collect([(string) $request->id]),
            collect(),
            auth()->user(),
        )['d:'.$request->id] ?? [];

        return view('requests.show', compact('request', 'ogTitle', 'ogDescription', 'ogImage', 'echangeActif', 'repondants', 'commentairesDAutrui', 'bouclesLiees'));
    }

    public function orgShow(string $org, string $request): View|RedirectResponse
    {
        return $this->show($request);
    }

    public function create(): View
    {
        $user = request()->user();
        $organization = $this->organizationFor($user);

        // TASK-1211 : le brouillon prepare depuis une Boucle (« Qui peut
        // m'aider ? » → « Continuer ma demande ») arrive ici hors session et
        // n'est lu qu'une fois. Il ne remplace jamais une saisie renvoyee par
        // une erreur de validation.
        $draft = $this->handoff->pullDraft($user, $organization);

        // TASK-1553 — la provenance sort du brouillon AVANT `flashInput()`.
        //
        // `flashInput()` verse tout le tableau dans l'ancienne saisie : une cle
        // `provenance` s'y retrouverait sous `old('provenance')`, a cote de
        // champs de formulaire, et repartirait au prochain aller-retour de
        // validation comme si la personne l'avait tapee. Ce n'est pas une
        // saisie : c'est ce sur quoi la proposition se fonde.
        $draftProvenance = null;

        if ($draft !== null) {
            $draftProvenance = is_array($draft['provenance'] ?? null) ? $draft['provenance'] : null;
            unset($draft['provenance']);
        }

        if ($draft !== null && ! request()->session()->hasOldInput()) {
            request()->session()->flashInput($draft);
        }

        // TASK-1749 — la relance d'une demande pourvue.
        //
        // Le pre-remplissage passe par `flashInput()`, exactement comme le
        // brouillon de Boucle ci-dessus : c'est le meme mecanisme, et les
        // champs se retrouvent donc sous `old()` sans que le gabarit ait a
        // connaitre deux sources.
        //
        // Il ne remplace JAMAIS une saisie renvoyee par une erreur de
        // validation (`hasOldInput()`), sans quoi un aller-retour de validation
        // effacerait ce que la personne vient de corriger.
        //
        // L'ECHEANCE N'EST PAS REPRISE, et c'est delibere : celle de la demande
        // d'origine est passee, et `store()` exige `after:today`. La recopier
        // aurait produit un formulaire pre-rempli qui echoue a l'envoi, sur un
        // champ que la personne n'a pas touche.
        //
        // Les pieces jointes ne peuvent pas etre pre-remplies dans un champ
        // `file` — aucun navigateur ne l'autorise. Elles sont copiees a
        // l'ENREGISTREMENT, a partir de `relancer_de`.
        $relance = $this->demandeARelancer(request()->query('relancer'), $user, $organization);

        if ($relance !== null && ! request()->session()->hasOldInput()) {
            request()->session()->flashInput([
                'title' => $relance->title,
                'description' => $relance->description,
                'category_id' => $relance->category_id,
                'skill_id' => $relance->skill_id,
                'delivery_mode' => $relance->delivery_mode,
                'budget_min' => $relance->budget_min,
                'budget_max' => $relance->budget_max,
            ]);
        }

        $categories = Category::where('organization_id', $organization?->id)->with(['pointGuidelines', 'skills'])->get();
        $relayLoops = $this->relayLoopsFor($organization, $user);
        // TASK-1916 C4 — le formulaire dit, Boucle par Boucle, si l'envoi attendra une validation.
        $relayLoopsDirect = $this->relais->idsEnvoiDirect($user, $relayLoops);

        return view('requests.create', compact('categories', 'organization', 'relayLoops', 'relayLoopsDirect', 'draftProvenance', 'relance'));
    }

    /** L'aide IA ne remplit que le titre et la description, sans rien publier. */
    public function formulate(Request $httpRequest): JsonResponse
    {
        $user = $httpRequest->user();
        $organization = $this->organizationFor($user);

        // TASK-1929 correctif 4 — fonction coupee pour cette Organization :
        // refus code avant tout appel, lu comme les autres refus (`error`).
        if (! AiFeatureGate::allows($organization, AiFeature::REQUEST_FORMULATE)) {
            return response()->json([
                'error' => __('ai.refusal_feature_disabled'),
                'code' => AiRefusedException::CODE_FEATURE_DISABLED,
            ], 422);
        }

        $data = $httpRequest->validate([
            'title' => ['nullable', 'string', 'max:255', 'required_without:description'],
            'description' => ['nullable', 'string', 'max:2000', 'required_without:title'],
        ]);

        $title = trim((string) ($data['title'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));
        $intention = implode("\n", array_filter([
            $title !== '' ? 'Titre actuel : '.$title : null,
            $description !== '' ? 'Description actuelle : '.$description : null,
        ]));

        try {
            $result = $this->clarifier->clarifyForOrganization($organization, $user, $intention);
        } catch (DomainException $exception) {
            report($exception);

            return response()->json(['error' => __('ai.request_formulation_unavailable')], 503);
        }

        if ($result->isBlocked()) {
            return response()->json([
                'error' => $result->fallback['reason'] ?? __('ai.request_formulation_error'),
            ], 422);
        }

        if ($result->producer === 'deterministic_fallback') {
            return response()->json(['error' => __('ai.request_formulation_unavailable')], 422);
        }

        $suggestedTitle = $this->nonDestructiveSuggestion($title, $result->title, true);
        $suggestedDescription = $this->nonDestructiveSuggestion(
            $description,
            $result->messageDraft ?: $result->need,
        );
        $suggestedCategory = $result->suggestedCategory;

        $hasImprovement = $this->normalizedSuggestion($suggestedTitle) !== $this->normalizedSuggestion($title)
            || $this->normalizedSuggestion($suggestedDescription) !== $this->normalizedSuggestion($description)
            || $suggestedCategory !== null;

        if (! $hasImprovement) {
            return response()->json(['error' => __('ai.request_formulation_no_improvement')], 422);
        }

        return response()->json([
            'suggestion' => [
                'title' => $suggestedTitle,
                'description' => $suggestedDescription,
                'category_id' => $suggestedCategory['id'] ?? null,
                'category_label' => $suggestedCategory['label'] ?? null,
            ],
        ]);
    }

    public function store(Request $httpRequest): RedirectResponse
    {
        $user = $httpRequest->user();
        $organization = $this->organizationFor($user);

        $data = $httpRequest->validate($this->validationRules($organization, ['deadline' => 'nullable|date|after:today']), [], __('marketplace.validation_attributes'));

        // TASK-1749 — la demande relancee est resolue AVANT toute ecriture.
        //
        // DEFAUT ATTRAPE PAR LE TEST, et il merite d'etre ecrit : la premiere
        // version resolvait la source APRES `ServiceRequest::create()`. Un
        // `relancer_de` refuse levait donc son 404 une fois la demande neuve
        // DEJA ENREGISTREE — rien n'enveloppe ce bloc dans une transaction. La
        // tentative echouait a l'ecran et laissait une demande orpheline
        // publiee.
        //
        // Le champ est cache, donc modifiable : ces conditions sont rejouees
        // ici et pas seulement a l'affichage.
        $relance = $this->demandeARelancer($httpRequest->input('relancer_de'), $user, $organization);

        // TASK-1916 C4 — plusieurs Boucles. `relay_loop_id` (une seule) reste
        // accepte : le brouillon venu d'une Boucle le pose encore.
        $idsBoucles = collect($data['relay_loop_ids'] ?? [])
            ->push($data['relay_loop_id'] ?? null)
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();
        $relayLoops = $this->relayLoopsAmong($idsBoucles, $organization, $user);

        if ($relayLoops->count() !== $idsBoucles->count()) {
            throw ValidationException::withMessages([
                (empty($data['relay_loop_ids']) ? 'relay_loop_id' : 'relay_loop_ids') => __('requests.relay_loop_invalid'),
            ]);
        }

        $serviceRequest = ServiceRequest::create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
            'skill_id' => $data['skill_id'] ?? null,
            'delivery_mode' => $data['delivery_mode'],
            'budget_min' => $data['budget_min'],
            'budget_max' => $data['budget_max'] ?? null,
            'deadline' => $data['deadline'] ?? null,
            'status' => 'open',
        ]);

        // TASK-1935 P12 — l'adresse lisible de la demande, fixee a la creation.
        AnnonceSlug::attribuer($serviceRequest);

        // TASK-1752 — le Flux apprend la publication.
        //
        // `rescue()` : l'objet EST cree a ce stade. Le geste metier ne doit
        // jamais echouer parce que le Flux a eu un probleme — la personne
        // verrait une erreur pour une publication pourtant enregistree.
        rescue(fn () => app(FeedEventEmitter::class)->emettre(
            FeedEventCatalogue::DEMANDE_PUBLIEE,
            $serviceRequest,
            $user,
            $organization,
        ), report: true);

        $this->storeAttachments($httpRequest, $serviceRequest);

        // TASK-1749 — les pieces jointes de la demande relancee.
        //
        // La source est resolue PLUS HAUT, avant toute ecriture : voir la note
        // la-bas. Ici on ne fait que copier.
        //
        // APRES `storeAttachments()` : ce que la personne vient de deposer
        // passe en premier, les reprises suivent.
        if ($relance !== null) {
            $this->copierLesPiecesJointes($relance, $serviceRequest);
        }

        // TASK-1916 C4 — le proprietaire de la Boucle et les administrateurs
        // envoient directement ; les autres attendent sa validation.
        $envoi = $relayLoops->isNotEmpty()
            ? $this->relais->envoyer($serviceRequest, $user, $relayLoops)
            : null;

        // Un seul envoi, parti tout de suite : on ouvre la Boucle, comme avant.
        if ($envoi !== null && $envoi['envoyees']->count() === 1 && $envoi['en_attente']->isEmpty() && $envoi['echecs']->isEmpty()) {
            $envoyee = $envoi['envoyees']->first();

            return redirect()->route('organization.loops.show', [
                'organization' => $organization->slug,
                'loop' => $envoyee['boucle'],
            ])->with('success', __('requests.notification.created_and_relayed'))
                ->with('help_request_message_id', $envoyee['message_id']);
        }

        $redirectRoute = $organization && Route::has('organization.dashboard.requests')
            ? route('organization.dashboard.requests', ['organization' => $organization->slug])
            : route('dashboard.requests');

        $message = __('requests.notification.created');

        if ($envoi !== null && $envoi['envoyees']->isNotEmpty()) {
            $message .= ' '.__('requests.relay_sent_to', ['loops' => $envoi['envoyees']->pluck('boucle.name')->implode(', ')]);
        }

        if ($envoi !== null && $envoi['en_attente']->isNotEmpty()) {
            $message .= ' '.__('requests.relay_pending_for', ['loops' => $envoi['en_attente']->pluck('name')->implode(', ')]);
        }

        $response = redirect($redirectRoute)->with('success', $message);

        return $envoi !== null && $envoi['echecs']->isNotEmpty()
            ? $response->with('warning', __('requests.relay_failed'))
            : $response;
    }

    private function storeAttachments(Request $httpRequest, ServiceRequest $serviceRequest): void
    {
        if (! $httpRequest->hasFile('attachments')) {
            return;
        }
        foreach ($httpRequest->file('attachments') as $index => $file) {
            $path = $file->store('request-attachments', 'public');
            $serviceRequest->attachments()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'order' => $index,
                'organization_id' => $serviceRequest->organization_id,
            ]);
        }
    }

    public function edit(ServiceRequest $request): View
    {
        $organization = currentOrganization();
        if (! $organization || $request->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $request);

        $categories = Category::where('organization_id', $organization->id)->with(['pointGuidelines', 'skills'])->get();
        $request->load(['attachments']);

        // TASK-1935 P2 — relier la demande a des Boucles depuis la modification.
        $user = request()->user();
        $relayLoops = $this->relayLoopsFor($organization, $user);
        $relayLoopsDirect = $this->relais->idsEnvoiDirect($user, $relayLoops);
        [$bouclesDiffusees, $bouclesEnAttente, $bouclesRefusees] = $this->bouclesDejaDemandees($request);

        return view('requests.edit', compact(
            'request', 'categories', 'organization',
            'relayLoops', 'relayLoopsDirect', 'bouclesDiffusees', 'bouclesEnAttente', 'bouclesRefusees',
        ));
    }

    /**
     * TASK-1935 P2 — ou cette demande en est avec les Boucles : celles ou elle est DEJA diffusee
     * (un message `help_request` y porte son identifiant), celles ou l'envoi ATTEND la validation
     * du proprietaire, celles ou il a ete REFUSE. Le formulaire les montre cochees et verrouillees ;
     * `update()` ne les renvoie jamais une seconde fois.
     *
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private function bouclesDejaDemandees(ServiceRequest $demande): array
    {
        $diffusees = LoopMessage::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $demande->organization_id)
            ->where('type', 'help_request')
            ->where('metadata->projection_type', 'service_request')
            ->where('metadata->service_request_id', (string) $demande->id)
            ->pluck('loop_id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $relais = LoopHelpRequestRelay::query()
            ->where('service_request_id', $demande->id)
            ->whereIn('status', [LoopHelpRequestRelay::STATUS_PENDING, LoopHelpRequestRelay::STATUS_REJECTED])
            ->get(['loop_id', 'status']);

        $ids = fn (string $statut): array => $relais->where('status', $statut)
            ->pluck('loop_id')->map(fn ($id) => (string) $id)->unique()->values()->all();

        return [$diffusees, $ids(LoopHelpRequestRelay::STATUS_PENDING), $ids(LoopHelpRequestRelay::STATUS_REJECTED)];
    }

    public function update(Request $httpRequest, ServiceRequest $request): RedirectResponse
    {
        $organization = currentOrganization();
        if (! $organization || $request->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $request);

        $rules = array_merge($this->validationRules($organization, ['deadline' => 'nullable|date']), [
            'delete_attachments' => 'nullable|array',
            'delete_attachments.*' => 'uuid|exists:request_attachments,id',
        ]);

        $data = $httpRequest->validate($rules, [], __('marketplace.validation_attributes'));

        // TASK-1935 P2 — les Boucles cochees, gardees seulement si la personne en est membre
        // active. Verifie AVANT toute ecriture : un champ cache se modifie.
        $user = $httpRequest->user();
        $idsBoucles = collect($data['relay_loop_ids'] ?? [])
            ->push($data['relay_loop_id'] ?? null)
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();
        $relayLoops = $this->relayLoopsAmong($idsBoucles, $organization, $user);

        if ($relayLoops->count() !== $idsBoucles->count()) {
            throw ValidationException::withMessages(['relay_loop_ids' => __('requests.relay_loop_invalid')]);
        }

        // TASK-1935 P1 — on retient si QUELQUE CHOSE a change (texte, temps, pieces jointes) :
        // les aidants ne sont prevenus que d'une vraie modification, pas d'un formulaire
        // renvoye tel quel.
        $modifiee = false;

        if (! empty($data['delete_attachments'])) {
            $attachmentsToDelete = RequestAttachment::whereIn('id', $data['delete_attachments'])
                ->where('service_request_id', $request->id)->get();
            foreach ($attachmentsToDelete as $attachment) {
                Storage::disk('public')->delete($attachment->path);
                $attachment->delete();
                $modifiee = true;
            }
        }

        $request->fill([
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
            'skill_id' => $data['skill_id'] ?? null,
            'delivery_mode' => $data['delivery_mode'],
            'budget_min' => $data['budget_min'],
            'budget_max' => $data['budget_max'] ?? null,
            'deadline' => $data['deadline'] ?? null,
        ]);
        // TASK-1935 P10 — une piece jointe retiree ou ajoutee date aussi la modification
        // (`edited_at`) ; les champs de la demande, eux, sont dates par le modele.
        $piecesChangees = $modifiee || $httpRequest->hasFile('attachments');
        $modifiee = $piecesChangees || $request->isDirty();

        if ($piecesChangees) {
            $request->edited_at = now();
        }

        $request->save();

        $this->storeAttachments($httpRequest, $request);

        if ($modifiee) {
            $this->prevenirLesAidants($request);
        }

        // TASK-1935 P2 (demande Cyril, 05/12) — relier la demande a une ou plusieurs Boucles
        // depuis la modification : elle y est diffusee (message dans la Boucle), SANS email —
        // « juste un push PWA + notification App ». Seules les Boucles NOUVELLES partent : une
        // Boucle ou la demande est deja diffusee, en attente ou refusee n'est jamais renvoyee.
        // Une demande pourvue ne se diffuse plus.
        $envoi = null;
        if ($relayLoops->isNotEmpty() && $request->status !== 'closed') {
            $dejaDemandees = array_merge(...$this->bouclesDejaDemandees($request));
            $nouvelles = $relayLoops->reject(fn (Loop $boucle) => in_array((string) $boucle->id, $dejaDemandees, true))->values();

            if ($nouvelles->isNotEmpty()) {
                $envoi = $this->relais->envoyer($request, $user, $nouvelles, sansEmail: true);
            }
        }

        $redirectRoute = $organization && Route::has('organization.dashboard.requests')
            ? route('organization.dashboard.requests', ['organization' => $organization->slug])
            : route('dashboard.requests');

        $message = __('requests.notification.updated');

        if ($envoi !== null && $envoi['envoyees']->isNotEmpty()) {
            $message .= ' '.__('requests.relay_sent_to', ['loops' => $envoi['envoyees']->pluck('boucle.name')->implode(', ')]);
        }

        if ($envoi !== null && $envoi['en_attente']->isNotEmpty()) {
            $message .= ' '.__('requests.relay_pending_for', ['loops' => $envoi['en_attente']->pluck('name')->implode(', ')]);
        }

        $response = redirect($redirectRoute)->with('success', $message);

        return $envoi !== null && $envoi['echecs']->isNotEmpty()
            ? $response->with('warning', __('requests.edit.relay_failed'))
            : $response;
    }

    /**
     * TASK-1935 P1 (demande Cyril, 05/12) — « s'il modifie, les aidants sont informes en message
     * prive, exemple "Cyril a modifie sa demande" ».
     *
     * Un message SYSTEME est ecrit dans le fil de chaque echange encore vivant sur cette demande
     * (en attente, accepte, termine cote aide) : c'est la que l'aidant lit ce qui le concerne, et
     * le compteur de non-lus le signale. Les echanges refuses, annules ou termines ne sont pas
     * touches : leur histoire est close. Aucun email n'est envoye — un message systeme n'en
     * declenche pas.
     */
    private function prevenirLesAidants(ServiceRequest $demande): void
    {
        $prenom = $demande->user?->publicFirstName() ?? '';

        Transaction::where('request_id', $demande->id)
            ->whereIn('status', ['pending', 'accepted', 'buyer_done'])
            ->get()
            ->each(static fn (Transaction $echange) => MessageSysteme::ecrire($echange, 'demande_modifiee', ['prenom' => $prenom]));
    }

    public function destroy(ServiceRequest $request): RedirectResponse
    {
        $organization = currentOrganization();
        if (! $organization || $request->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('delete', $request);

        // TASK-1916 C2 — « Ma demande est pourvue » : la demande se ferme, et
        // les propositions encore en attente sont declinees avec un message
        // dans leur fil. Les echanges acceptes continuent.
        if ($request->status !== 'closed') {
            app(ServiceRequestLifecycle::class)->markFulfilled($request);
        }

        return back()->with('success', __('requests.notification.closed'));
    }

    /** TASK-1910 C6 — regles de la sous-categorie d'une demande. */
    private function skillRules(Organization $organization): array
    {
        $categoryId = request()->input('category_id');
        $categoryId = is_string($categoryId) && Str::isUuid($categoryId) ? $categoryId : null;

        $categorieEnPropose = $categoryId !== null && Skill::query()
            ->where('category_id', $categoryId)
            ->whereHas('category', fn ($q) => $q->where('organization_id', $organization->id))
            ->exists();

        return [
            'bail',
            Rule::requiredIf($categorieEnPropose),
            'nullable',
            'uuid',
            Rule::exists((new Skill)->getTable(), 'id')->where('category_id', $categoryId ?? ''),
        ];
    }

    private function validationRules(Organization $organization, array $deadlineRule): array
    {
        return [
            'title' => 'required|string|min:10|max:255',
            'description' => 'required|string|min:100',
            'category_id' => [
                'bail',
                'required',
                'uuid',
                Rule::exists((new Category)->getTable(), 'id')
                    ->where(fn ($query) => $query->where('organization_id', $organization->id)),
            ],
            // TASK-1910 C6 — UNE sous-categorie, prise dans la categorie
            // choisie, et obligatoire des que cette categorie en propose.
            'skill_id' => $this->skillRules($organization),
            'delivery_mode' => 'required|in:remote,onsite,both',
            'budget_min' => array_merge(['required', 'integer'], $this->pointLimitRules($organization)),
            'budget_max' => array_merge(['nullable', 'integer', 'gte:budget_min'], $this->pointLimitRules($organization)),
            'deadline' => $deadlineRule['deadline'],
            'attachments' => 'nullable|array|max:5',
            'attachments.*' => 'file|mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx|max:10240',
            'relay_loop_id' => ['bail', 'nullable', 'uuid'],
            'relay_loop_ids' => ['nullable', 'array', 'max:20'],
            'relay_loop_ids.*' => ['bail', 'uuid'],
            // TASK-1749 — jamais une regle `exists` : l'appartenance est
            // verifiee par `demandeARelancer()`, qui borne aussi a l'auteur et
            // au statut. Une regle `exists` ici confirmerait a qui bricole le
            // champ qu'un identifiant existe quelque part.
            'relancer_de' => ['bail', 'nullable', 'uuid'],
        ];
    }

    /**
     * TASK-1749 (demande Cyril, 04/11) — la demande que l'on RELANCE.
     *
     * ## Pourquoi relancer, et pas rouvrir
     *
     * Une demande pourvue ne peut pas etre modifiee : `ServiceRequestPolicy`
     * refuse des qu'une transaction la reference, et c'est juste — editer
     * reecrirait les termes d'un echange deja conclu, qui pointe dessus par
     * `request_id`.
     *
     * Rouvrir la meme ligne aurait fait pointer un echange TERMINE vers une
     * demande OUVERTE : le badge du tableau de bord, l'historique d'echanges et
     * l'ecriture de points auraient dit trois choses differentes du meme objet.
     * On cree donc une demande NEUVE, et l'ancienne reste le registre de ce qui
     * s'est passe.
     *
     * ## Les quatre conditions, et aucune n'est decorative
     *
     * Ce jeton arrive d'une URL ou d'un champ cache : il est a la portee de
     * n'importe qui.
     *
     *  - l'Organization COURANTE, sinon on recopierait le contenu d'un autre
     *    locataire ;
     *  - l'AUTEUR, sinon on recopierait le texte et les PIECES JOINTES de
     *    quelqu'un d'autre — c'est la condition qui compte le plus ici, puisque
     *    les fichiers sont dupliques ;
     *  - le statut `closed`, parce que c'est le seul perimetre demande : une
     *    demande encore ouverte se modifie, elle n'a pas besoin d'etre relancee ;
     *  - l'existence, evidemment.
     *
     * `null` quand le parametre est absent. `abort(404)` quand il est present et
     * ne satisfait pas les conditions : repondre un formulaire vierge laisserait
     * croire que la relance a marche.
     */
    private function demandeARelancer(?string $id, User $user, Organization $organization): ?ServiceRequest
    {
        if ($id === null || $id === '') {
            return null;
        }

        $source = ServiceRequest::query()
            ->whereKey($id)
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('status', 'closed')
            ->first();

        if ($source === null) {
            abort(404);
        }

        return $source;
    }

    /**
     * TASK-1749 — les pieces jointes sont REPRISES (arbitrage Cyril).
     *
     * Le fichier est COPIE sur le disque, et ce n'est pas un detail : la
     * suppression d'une piece jointe efface l'original
     * (`Storage::disk('public')->delete($attachment->path)`, methode `update`).
     * Reutiliser le meme chemin aurait donc rendu la nouvelle demande
     * dependante de l'ancienne — supprimer la piece jointe d'un echange conclu
     * aurait casse l'illustration d'une demande vivante.
     *
     * Une copie qui echoue ne fait pas echouer la relance : la demande neuve
     * existe deja et a ete publiee. On saute le fichier plutot que de laisser
     * une ligne pointer vers un chemin vide.
     */
    private function copierLesPiecesJointes(ServiceRequest $source, ServiceRequest $nouvelle): void
    {
        foreach ($source->attachments()->orderBy('order')->get() as $index => $piece) {
            if (! Storage::disk('public')->exists($piece->path)) {
                continue;
            }

            $copie = 'request-attachments/'.Str::uuid()->toString()
                .($piece->path !== '' && str_contains($piece->path, '.')
                    ? '.'.pathinfo($piece->path, PATHINFO_EXTENSION)
                    : '');

            if (! Storage::disk('public')->copy($piece->path, $copie)) {
                continue;
            }

            $nouvelle->attachments()->create([
                'path' => $copie,
                'original_name' => $piece->original_name,
                'mime_type' => $piece->mime_type,
                'order' => $index,
                'organization_id' => $nouvelle->organization_id,
            ]);
        }
    }

    private function organizationFor(?User $user): Organization
    {
        $organization = currentOrganization();

        if (! $organization || ! $user || $user->isDeactivated() || $user->organization_id !== $organization->id) {
            abort(404);
        }

        return $organization;
    }

    private function relayLoopsFor(Organization $organization, User $user)
    {
        return Loop::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where('status', 'active'))
            // TASK-1553 — « qui va voir cela ? » est la question qu'on se pose
            // avant de publier. Le compte s'obtient par UNE clause sur la
            // requete deja executee : aucune seconde requete, aucun N+1.
            //
            // ACL-safe par construction : ce `whereHas` ne laisse passer que
            // des Boucles dont cette personne est membre ACTIVE. On ne compte
            // jamais les membres d'une Boucle qu'elle ne peut pas voir.
            ->withCount(['members' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get(['id', 'name', 'organization_id']);
    }

    /** Les Boucles demandees, gardees seulement si la personne y est membre active. */
    private function relayLoopsAmong($loopIds, Organization $organization, User $user)
    {
        if ($loopIds->isEmpty()) {
            return collect();
        }

        return Loop::query()
            ->whereIn('id', $loopIds->all())
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where('status', 'active'))
            ->orderBy('name')
            ->get();
    }

    private function nonDestructiveSuggestion(string $current, ?string $candidate, bool $title = false): string
    {
        $candidate = trim((string) $candidate);

        if ($candidate === '') {
            return $current;
        }

        if ($title && in_array($this->normalizedSuggestion($candidate), [
            'demande d’aide',
            "demande d'aide",
            'nouvelle demande',
        ], true)) {
            return $current;
        }

        return $candidate;
    }

    private function normalizedSuggestion(string $value): string
    {
        return mb_strtolower(Str::squish($value));
    }

    private function pointLimitRules(Organization $organization): array
    {
        return array_values(array_filter([
            $organization->servicePointsMin() !== null ? 'min:'.$organization->servicePointsMin() : null,
            $organization->servicePointsMax() !== null ? 'max:'.$organization->servicePointsMax() : null,
        ]));
    }
}
