<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessImageVariants;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceImage;
use App\Models\Skill;
use App\Models\Tag;
use App\Models\Transaction;
use App\Services\Ai\AiScenarioFactory;
use App\Services\Ai\Exceptions\SupervisionException;
use App\Services\Ai\SupervisionEconomicScope;
use App\Services\Ai\SupervisionProviderResolver;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiFeatureGate;
use App\Support\Ai\AiRefusedException;
use App\Support\Ai\OrganizationAiSocle;
use App\Support\Entraide\AnnonceSlug;
use App\Support\Entraide\Atelier;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventEmitter;
use App\Support\Images\ImageVariantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Intervention\Image\Laravel\Facades\Image;

class ServiceController extends Controller
{
    /**
     * TASK-1935 P12 — `$service` est le SEGMENT de l'adresse : l'identifiant de la proposition, ou
     * son slug dans l'Organization courante (`AnnonceSlug`, meme mecanisme que les demandes).
     */
    public function show(string $service): View|RedirectResponse
    {
        $organization = currentOrganization();
        $segment = $service;
        $service = AnnonceSlug::resoudre(Service::class, $segment, $organization?->id);

        if (! $organization || ! $service instanceof Service) {
            abort(404);
        }

        // Seul le propriétaire peut voir un service pausé
        if ($service->status !== 'active' && auth()->id() !== $service->user_id) {
            abort(404);
        }

        $service->load(['user', 'category', 'skills.category', 'tags', 'images']);

        if ($service->user?->banned_at !== null) {
            abort(404);
        }

        if ($canonique = AnnonceSlug::redirectionCanonique($service, $segment, 'service')) {
            return $canonique;
        }

        $isFavorited = auth()->check() && auth()->user()->hasFavorited($service->id);
        $isPaused = $service->status === 'paused';

        $ogTitle = $service->title;
        $ogDescription = Str::limit(strip_tags(Str::markdown($service->description, ['html_input' => 'strip', 'allow_unsafe_links' => false])), 160);
        $ogImage = $service->images->first()
            ? $service->images->first()->url
            : null;
        $jsonLd = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $service->title,
            'description' => Str::limit(strip_tags(Str::markdown($service->description, ['html_input' => 'strip', 'allow_unsafe_links' => false])), 160),
            'provider' => [
                '@type' => 'Person',
                'name' => $service->user->publicDisplayName(),
                'url' => route('profile.show', $service->user->profileRouteKey()),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        ViewFacade::share('ogTitle', $ogTitle);
        ViewFacade::share('ogDescription', $ogDescription);
        ViewFacade::share('ogImage', $ogImage);
        ViewFacade::share('jsonLd', $jsonLd);

        // TASK-1754 (§4.2a) — la vue SAIT qu'un echange est deja en cours.
        //
        // Sans cela, la page rendait TOUJOURS le formulaire « Demander cette
        // aide », le POST partait, et la garde serveur renvoyait un toast rouge
        // sans aucun chemin vers la conversation existante. Reproduit en recette
        // le 04/11 : un cul-de-sac.
        $echangeActif = auth()->check()
            ? Transaction::echangeActif(auth()->id(), $service->id, null)
            : null;

        return view('services.show', compact('service', 'isFavorited', 'isPaused', 'ogTitle', 'ogDescription', 'ogImage', 'jsonLd', 'echangeActif'));
    }

    public function orgShow(string $org, string $service): View|RedirectResponse
    {
        return $this->show($service);
    }

    public function create(): View
    {
        $organization = currentOrganization();
        if (! $organization) {
            abort(404);
        }

        $categories = Category::where('organization_id', $organization?->id)->with('skills', 'pointGuidelines')->get();
        $skills = Skill::where('organization_id', $organization?->id)->with('category')->get()->groupBy('category_id');

        return view('services.create', compact('categories', 'skills', 'organization'));
    }

    public function formulate(Request $request): JsonResponse
    {
        // TASK-1291 : meme garde d'appartenance que
        // RequestController::organizationFor() (T1288/T1289). Le tenant
        // economique est l'Organization de l'ACTEUR — jamais celle que la
        // surface courte (Organization par defaut liee par
        // ResolveUrlOrganization) ou l'URL /org/{slug} d'autrui apporte.
        // Refus fail-closed AVANT toute lecture metier et tout provider.
        $organization = currentOrganization();
        $user = $request->user();

        if (! $organization || ! $user || $user->isDeactivated() || $user->organization_id !== $organization->id) {
            abort(404);
        }

        // TASK-1929 correctif 3 (Q7) — « socle coupe » coupe aussi l'aide a la
        // redaction d'une proposition, qui tourne sur la cle de la plateforme.
        // Refus au point d'entree, avant toute lecture metier et tout provider.
        try {
            OrganizationAiSocle::assertOn($organization);
            // TASK-1929 correctif 4 — puis l'interrupteur de la fonction.
            AiFeatureGate::assertAllows($organization, AiFeature::OFFER_FORMULATE);
        } catch (AiRefusedException $e) {
            return $this->formulationRefused($e, $organization);
        }

        $categories = Category::where('organization_id', $organization->id)
            ->select('id', 'name_b2c')
            ->get();

        if ($categories->isEmpty()) {
            return response()->json(['error' => __('ai.service_formulation_no_categories')], 422);
        }

        $pointMin = $organization->servicePointsMin();
        $pointMax = $organization->servicePointsMax();

        $currentTitle = trim($request->input('title', ''));
        $currentDescription = trim($request->input('description', ''));
        $currentCategoryId = $request->input('category_id', '') ?? '';
        $currentDeliveryMode = $request->input('delivery_mode', '') ?? '';
        $currentPointsCost = $request->input('points_cost', '') ?? '';

        if ($currentTitle === '' && $currentDescription === '') {
            return response()->json(['error' => __('ai.service_formulation_intention_required')], 422);
        }

        $categoryList = $categories->map(fn ($c) => "  - {$c->name_b2c} (UUID: {$c->id})")->join("\n");

        $locale = app()->getLocale();
        $langLabel = $locale === 'en' ? 'English' : 'français';

        $promptLines = [
            "Langue de réponse : {$langLabel}.",
            '',
            "--- INTENTION DE L'UTILISATEUR ---",
        ];

        if ($currentTitle !== '' && $currentTitle !== null) {
            $promptLines[] = "Titre saisi : {$currentTitle}";
        }
        if ($currentDescription !== '' && $currentDescription !== null) {
            $promptLines[] = "Description saisie : {$currentDescription}";
        }

        if ($currentTitle === '' && $currentDescription === '') {
            $promptLines[] = '(Aucune intention saisie — propose une suggestion générique basée sur le contexte de la plateforme)';
        }

        $promptLines[] = '';
        $promptLines[] = '--- CATÉGORIES DISPONIBLES (utilise l\'UUID exact) ---';
        $promptLines[] = $categoryList;
        $promptLines[] = '';

        if ($currentCategoryId !== '' && $currentCategoryId !== null) {
            $currentCat = $categories->firstWhere('id', $currentCategoryId);
            $promptLines[] = 'Catégorie actuelle : '.($currentCat ? $currentCat->name_b2c.' (UUID: '.$currentCat->id.')' : $currentCategoryId);
        }

        $promptLines[] = 'Mode de réalisation actuel : '.($currentDeliveryMode !== '' && $currentDeliveryMode !== null ? $currentDeliveryMode : '(non renseigné)');
        $promptLines[] = '';

        $promptLines[] = '--- BORNES DE POINTS ---';
        $promptLines[] = '1 point = 1 minute.';

        if ($pointMin !== null) {
            $promptLines[] = "Minimum : {$pointMin} points.";
        }
        if ($pointMax !== null) {
            $promptLines[] = "Maximum : {$pointMax} points.";
        }
        if ($pointMin === null && $pointMax === null) {
            $promptLines[] = 'Aucune borne spécifique — propose un nombre raisonnable.';
        }

        $promptLines[] = 'Points actuels : '.($currentPointsCost !== '' && $currentPointsCost !== null ? $currentPointsCost : '(non renseigné)');

        $promptContent = implode("\n", $promptLines);

        $providerName = app(SupervisionProviderResolver::class)->defaultProvider();
        if (! $providerName) {
            return response()->json(['error' => __('ai.service_formulation_unavailable')], 503);
        }

        $scenario = app(AiScenarioFactory::class)->resolve('service_offer_master');
        if (! $scenario) {
            return response()->json(['error' => __('ai.service_formulation_unavailable')], 503);
        }

        // TASK-1250 : AUTORITE ECONOMIQUE du chemin herite (gap #13 T1246).
        // Tenant EXPLICITE = l'Organization courante, celle dont les categories
        // et les bornes de points viennent d'etre lues et dans laquelle le
        // service sera cree ; demandeur = le membre connecte, dont le credit
        // IA (T1229) s'applique comme sur le Blog (T1247). Cle plateforme
        // declaree, garde AVANT provider, ledger succes ET echec : tout est
        // porte par `resolveUnderEconomicAuthority()`.
        try {
            $provider = app(SupervisionProviderResolver::class)->resolveUnderEconomicAuthority(
                $providerName,
                new SupervisionEconomicScope(
                    organization: $organization,
                    actor: $user,
                    creditUser: $user,
                    feature: 'service_offer_formulation',
                ),
            );
            $result = $provider->runScenario($scenario, $promptContent);
        } catch (AiRefusedException $e) {
            // Refus economique AVANT tout appel provider : rien n'est parti,
            // rien n'est ecrit.
            return $this->formulationRefused($e, $organization);
        } catch (SupervisionException $e) {
            Log::error('AI formulation failed', [
                'scenario' => 'service_offer_master',
                'error' => $e->getMessage(),
                'organization_id' => $organization->id,
            ]);

            return response()->json(['error' => __('ai.service_formulation_error')], 422);
        } catch (\Throwable $e) {
            Log::error('AI formulation unexpected error', [
                'scenario' => 'service_offer_master',
                'error' => $e->getMessage(),
                'organization_id' => $organization->id,
            ]);

            return response()->json(['error' => __('ai.service_formulation_error')], 500);
        }

        $suggestion = $this->validateAiSuggestion($result, $organization, $categories, $currentTitle, $currentDescription, $currentCategoryId, $currentDeliveryMode, $currentPointsCost, $pointMin, $pointMax);

        return response()->json(['suggestion' => $suggestion]);
    }

    /**
     * Un refus AVANT tout appel provider, en reponse STRUCTUREE : meme contrat
     * JSON que `BlogController` (T1247), 429 `{error, code, offers_url}` —
     * jamais la forme `{suggestion}` d'une reponse IA.
     */
    private function formulationRefused(AiRefusedException $e, Organization $organization): JsonResponse
    {
        return response()->json([
            'error' => $e->getMessage(),
            'code' => $e->refusalCode,
            'offers_url' => $e->offersUrl($organization),
        ], 429);
    }

    private function validateAiSuggestion(
        array $parsed,
        Organization $organization,
        $categories,
        string $currentTitle,
        string $currentDescription,
        string $currentCategoryId,
        string $currentDeliveryMode,
        string $currentPointsCost,
        ?int $pointMin,
        ?int $pointMax,
    ): array {
        $validCategoryIds = $categories->pluck('id')->toArray();

        $title = $parsed['title'] ?? null;
        if (! is_string($title) || mb_strlen($title) < 10 || mb_strlen($title) > 255) {
            $title = $currentTitle;
        }

        $descriptionMarkdown = $parsed['description_markdown'] ?? null;
        if (! is_string($descriptionMarkdown) || mb_strlen(strip_tags($descriptionMarkdown)) < 100) {
            $descriptionMarkdown = $currentDescription;
        } else {
            $descriptionMarkdown = strip_tags($descriptionMarkdown);
            $descriptionMarkdown = $this->normalizeDescriptionMarkdown($descriptionMarkdown);
        }

        $categoryId = $parsed['category_id'] ?? null;
        if (! is_string($categoryId) || ! in_array($categoryId, $validCategoryIds, true)) {
            $categoryId = $currentCategoryId;
        }

        $deliveryMode = $parsed['delivery_mode'] ?? null;
        if (! is_string($deliveryMode) || ! in_array($deliveryMode, ['remote', 'onsite', 'both'], true)) {
            $deliveryMode = $currentDeliveryMode;
        }

        $pointsCost = $parsed['points_cost'] ?? null;
        if (! is_int($pointsCost) && ! ctype_digit((string) $pointsCost)) {
            $pointsCost = $currentPointsCost !== '' ? (int) $currentPointsCost : null;
        } else {
            $pointsCost = (int) $pointsCost;
            if (($pointMin !== null && $pointsCost < $pointMin) || ($pointMax !== null && $pointsCost > $pointMax)) {
                $pointsCost = $currentPointsCost !== '' ? (int) $currentPointsCost : null;
            }
            if ($pointsCost <= 0) {
                $pointsCost = $currentPointsCost !== '' ? (int) $currentPointsCost : null;
            }
        }

        $previewHtml = markdown($descriptionMarkdown);

        return [
            'title' => $title,
            'description_markdown' => $descriptionMarkdown,
            'description_preview_html' => $previewHtml,
            'category_id' => $categoryId,
            'delivery_mode' => $deliveryMode,
            'points_cost' => $pointsCost,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = currentOrganization();
        $user = auth()->user();

        // TASK-1289 : garde d'appartenance a l'Organization resolue avant toute
        // ecriture — meme forme que ProfileController / ReportController. Sur la
        // surface courte l'Organization resolue est celle par defaut, quel que
        // soit l'utilisateur connecte : sans cette garde un membre d'une autre
        // Organization y creait un service.
        if (! $organization || $user->organization_id !== $organization->id) {
            abort(404);
        }

        $data = $request->validate($this->validationRules($organization), [], __('marketplace.validation_attributes'));

        $service = Service::create([
            'user_id' => $user->id,
            'organization_id' => $organization->id,
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
            'delivery_mode' => $data['delivery_mode'],
            'points_cost' => $data['points_cost'],
            'capacity' => $data['capacity'] ?? null,
            'min_participants' => $data['min_participants'] ?? null,
            'status' => 'active',
        ]);

        // TASK-1935 P12 — l'adresse lisible de la proposition, fixee a la creation.
        AnnonceSlug::attribuer($service);

        // TASK-1752 — le Flux apprend la publication.
        //
        // `rescue()` : l'objet EST cree a ce stade. Le geste metier ne doit
        // jamais echouer parce que le Flux a eu un probleme — la personne
        // verrait une erreur pour une publication pourtant enregistree.
        rescue(fn () => app(FeedEventEmitter::class)->emettre(
            FeedEventCatalogue::PROPOSITION_PUBLIEE,
            $service,
            $user,
            $organization,
        ), report: true);

        if (! empty($data['skills'])) {
            $service->skills()->syncWithPivotValues($data['skills'], ['organization_id' => $service->organization_id]);
        }

        if (! empty($data['tags'])) {
            $tagNames = array_slice(array_filter(array_map(fn ($t) => ltrim(trim($t), '#'), explode(',', $data['tags']))), 0, 10);
            $tagIds = [];
            foreach ($tagNames as $name) {
                $slug = Str::slug($name);
                if (! $slug) {
                    continue;
                }
                $tag = Tag::firstOrCreate(['slug' => $slug, 'organization_id' => $service->organization_id], ['name' => $name, 'slug' => $slug]);
                $tagIds[] = $tag->id;
            }
            $service->tags()->syncWithPivotValues($tagIds, ['organization_id' => $service->organization_id]);
        }

        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $index => $file) {
                $filename = time().'_'.$index.'_'.$file->getClientOriginalName();
                $img = Image::decode($file);
                $img->scaleDown(1200, 800);

                Storage::disk('public')->put('services/'.$filename, (string) $img->encode());

                $serviceImage = $service->images()->create([
                    'path' => 'services/'.$filename,
                    'order' => $index,
                    'organization_id' => $service->organization_id,
                ]);

                // TASK-1873 — vignette 400 px et pleine taille 1200 px en WebP.
                // Remplace `GenerateServiceThumbnail`, qui partait sur la queue
                // `default` (en quarantaine, jamais consommee en PROD).
                ProcessImageVariants::forUpload('service_image', $serviceImage->path, $service->organization_id);
            }
        }

        // TASK-1773 — la publication mene a un ECRAN, plus a un message flash
        // sur le tableau de bord. Le but est produit : inviter a partager un
        // autre savoir-faire pendant qu'on y est.
        //
        // PRG, comme avant : c'est une redirection vers une page en GET. Un
        // rafraichissement de cette page ne recree donc rien — la demande le
        // posait comme regle, et c'est la forme qui la tient.
        //
        // Pas de flash `success` ici : l'ecran DIT deja que la proposition est
        // publiee. Deux annonces pour un meme fait, c'est une de trop.
        $confirmationRoute = $organization && Route::has('organization.services.created')
            ? route('organization.services.created', ['organization' => $organization->slug, 'service' => $service->id])
            : route('services.created', ['service' => $service->id]);

        return redirect($confirmationRoute);
    }

    /**
     * TASK-1773 — L'ECRAN DE CONFIRMATION D'UNE PROPOSITION.
     *
     * Trois gardes, dans cet ordre :
     *
     * 1. l'Organization courante est celle de la proposition — meme forme que
     *    `edit()` et `show()`, sinon la page d'une autre Organization serait
     *    lisible depuis la surface courte ;
     * 2. **la proposition est bien celle du demandeur.** Sans cette garde, un
     *    membre pourrait lire « votre proposition est publiee » devant la
     *    proposition d'autrui — et le bouton « voir mes propositions » ne
     *    montrerait rien de ce qu'il vient de lire ;
     * 3. une proposition supprimee n'a pas d'ecran de felicitations.
     *
     * Le STATUT REEL est passe a la vue : la demande exige que le texte de
     * confirmation corresponde a l'etat de publication. Aujourd'hui une
     * creation vaut `active` (ecrit en dur dans `store()`), mais c'est la vue
     * qui le lit, pas une promesse ecrite une fois pour toutes.
     */
    public function created(Service $service): View
    {
        $organization = currentOrganization();

        if (! $organization || $service->organization_id !== $organization->id) {
            abort(404);
        }

        if ($service->user_id !== auth()->id()) {
            abort(404);
        }

        if ($service->status === 'deleted') {
            abort(404);
        }

        return view('services.created', [
            'service' => $service,
            'organization' => $organization,
            'estPubliee' => $service->status === 'active',
        ]);
    }

    public function edit(Service $service): View
    {
        $organization = currentOrganization();
        if (! $organization || $service->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $service);
        $categories = Category::where('organization_id', $organization->id)->with('skills', 'pointGuidelines')->get();
        $skills = Skill::where('organization_id', $organization->id)->with('category')->get()->groupBy('category_id');
        $service->load(['skills', 'tags', 'category']);

        return view('services.edit', compact('service', 'categories', 'skills', 'organization'));
    }

    public function update(Request $request, Service $service): RedirectResponse
    {
        $organization = currentOrganization();
        if (! $organization || $service->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $service);

        $data = $request->validate(array_merge($this->validationRules($organization), [
            'status' => 'required|in:active,paused',
            'delete_images' => 'nullable|array',
            'delete_images.*' => 'uuid|exists:service_images,id',
        ]), [], __('marketplace.validation_attributes'));

        $service->update([
            'title' => $data['title'],
            'description' => $data['description'],
            'category_id' => $data['category_id'],
            'delivery_mode' => $data['delivery_mode'],
            'points_cost' => $data['points_cost'],
            // TASK-1788 correctif 01 — on CONSERVE la valeur enregistree quand le
            // champ est absent, au lieu de la remettre a `null`.
            //
            // Le formulaire d'edition n'affiche plus l'option « atelier » : il
            // n'envoie donc plus `capacity` ni `min_participants`. Avec l'ancien
            // `?? null`, le premier enregistrement d'un atelier EXISTANT — meme
            // pour n'en corriger que le titre — l'aurait silencieusement
            // retransforme en aide individuelle, sans que rien ne l'annonce a
            // l'ecran ni ne le signale dans un journal.
            //
            // Un ecran qui ne MONTRE plus un reglage ne doit pas l'EFFACER : il
            // cesse de le gerer, c'est tout. `store()` garde `?? null` et c'est
            // juste — une annonce qui nait sans capacite est individuelle.
            'capacity' => $data['capacity'] ?? $service->capacity,
            'min_participants' => $data['min_participants'] ?? $service->min_participants,
            'status' => $data['status'],
        ]);

        $service->skills()->syncWithPivotValues($data['skills'] ?? [], ['organization_id' => $service->organization_id]);

        if (isset($data['tags'])) {
            $tagNames = array_slice(array_filter(array_map(fn ($t) => ltrim(trim($t), '#'), explode(',', $data['tags']))), 0, 10);
            $tagIds = [];
            foreach ($tagNames as $name) {
                $slug = Str::slug($name);
                if (! $slug) {
                    continue;
                }
                $tag = Tag::firstOrCreate(['slug' => $slug, 'organization_id' => $service->organization_id], ['name' => $name, 'slug' => $slug]);
                $tagIds[] = $tag->id;
            }
            $service->tags()->syncWithPivotValues($tagIds, ['organization_id' => $service->organization_id]);
        }

        if (! empty($data['delete_images'])) {
            $imagesToDelete = ServiceImage::whereIn('id', $data['delete_images'])->where('service_id', $service->id)->get();
            foreach ($imagesToDelete as $img) {
                Storage::disk('public')->delete($img->path);
                app(ImageVariantService::class)->forget($img->path);
                $img->delete();
            }
        }

        if ($request->hasFile('images')) {
            $currentCount = $service->images()->count();
            foreach ($request->file('images') as $index => $file) {
                if ($currentCount + $index >= 5) {
                    break;
                }

                $filename = time().'_'.$index.'_'.$file->getClientOriginalName();
                $img = Image::decode($file);
                $img->scaleDown(1200, 800);

                Storage::disk('public')->put('services/'.$filename, (string) $img->encode());

                $serviceImage = $service->images()->create([
                    'path' => 'services/'.$filename,
                    'order' => $currentCount + $index,
                    'organization_id' => $service->organization_id,
                ]);

                // TASK-1873 — vignette 400 px et pleine taille 1200 px en WebP.
                // Remplace `GenerateServiceThumbnail`, qui partait sur la queue
                // `default` (en quarantaine, jamais consommee en PROD).
                ProcessImageVariants::forUpload('service_image', $serviceImage->path, $service->organization_id);
            }
        }

        return redirect()->route('dashboard')->with('success', __('services.notification.updated'));
    }

    public function destroy(Service $service): RedirectResponse
    {
        $organization = currentOrganization();
        if (! $organization || $service->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('delete', $service);

        if ($service->hasActiveTransaction()) {
            return redirect()->route('dashboard')->with('error', __('services.notification.delete_blocked'));
        }

        $service->update(['status' => 'deleted']);
        $service->delete();

        return redirect()->route('dashboard')->with('success', __('services.notification.deleted'));
    }

    private function validationRules(Organization $organization): array
    {
        return [
            'title' => 'required|string|min:10|max:255',
            'description' => 'required|string|min:100',
            'category_id' => 'required|uuid|exists:categories,id',
            'delivery_mode' => 'required|in:remote,onsite,both',
            'points_cost' => array_merge(['required', 'integer'], $this->pointLimitRules($organization)),
            // TASK-1756 §6.3 — la capacite d'un ATELIER. `null` = individuel,
            // le comportement historique. La borne est une regle PRODUIT, donc
            // elle vit ici et dans `Atelier`, pas dans une contrainte CHECK
            // qu'il faudrait migrer le jour ou Cyril voudra des ateliers de dix.
            'capacity' => ['nullable', 'integer', 'min:'.Atelier::CAPACITE_MIN, 'max:'.Atelier::CAPACITE_MAX],
            // Le PLANCHER de repartition (option C). `lte:capacity` : declarer
            // « a partir de 8 » sur un atelier de 6 rendrait le prix maximum
            // inatteignable. `Atelier::plancher()` le borne aussi a la lecture,
            // parce qu'une donnee ancienne ou importee ne passe pas par ici.
            'min_participants' => ['nullable', 'integer', 'min:1', 'lte:capacity'],
            'skills' => 'nullable|array',
            'skills.*' => 'uuid|exists:skills,id',
            'tags' => 'nullable|string',
            'images' => 'nullable|array|max:5',
            'images.*' => 'image|max:2048',
        ];
    }

    private function pointLimitRules(Organization $organization): array
    {
        return array_values(array_filter([
            $organization->servicePointsMin() !== null ? 'min:'.$organization->servicePointsMin() : null,
            $organization->servicePointsMax() !== null ? 'max:'.$organization->servicePointsMax() : null,
        ]));
    }

    private function normalizeDescriptionMarkdown(string $md): string
    {
        $md = str_replace(["\r\n", "\r"], "\n", $md);

        // Guard: if text already has reasonable line breaks, leave it alone
        if (substr_count($md, "\n") >= 3) {
            return $md;
        }

        // Fix fused period+dash: "etc.).- text" or "work.- text"
        $md = preg_replace('/([.!?)])(\s*)-(\s)/u', "$1\n\n- $3", $md);

        // Fix colon followed by dash without line break: "inclut :- text"
        $md = preg_replace('/:\s*-(\s)/u', ":\n\n- $1", $md);

        // Fix fused capital letter after period (French "etc.À" → "etc.\n\nÀ")
        $md = preg_replace('/\.(?!\s)([A-ZÀ-ÿ])/u', ".\n\n$1", $md);

        // Fix inline ## headings without preceding double newline
        $md = preg_replace('/([^\n])\s*##\s+/', "$1\n\n## ", $md);

        // Normalize: ensure single newlines within list items only
        // Ensure each top-level "- " starts on its own line
        $md = preg_replace('/([^\n])\s*-\s/', "$1\n- ", $md);

        $md = preg_replace('/\n{3,}/', "\n\n", $md);

        return trim($md);
    }
}
