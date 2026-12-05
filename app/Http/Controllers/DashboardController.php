<?php

namespace App\Http\Controllers;

use App\Models\Loop;
use App\Models\LoopMarketplaceLink;
use App\Models\LoopMessage;
use App\Models\MemberAiProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Support\Ai\AiSurfaceGate;
use App\Support\Entraide\AnnonceSlug;
use App\Support\Entraide\FicheAnnonce;
use App\Support\Onboarding\MemberOnboardingSteps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(MemberOnboardingSteps $onboarding): View
    {
        $organization = currentOrganization();

        if (! $organization) {
            abort(404);
        }

        $user = auth()->user();

        $myServices = $user->services()->where('status', 'active')->with('category')->latest()->get();
        // TASK-1693 bug U — « Mes demandes d'aide » taisait les demandes PRISES
        // EN CHARGE.
        //
        // Des qu'une personne propose son aide, la demande passe de `open` a
        // `in_progress` (`TransactionController:106`). La card ne listant que
        // `open`, elle DISPARAISSAIT de la vue de son auteur a la seconde ou
        // elle devenait vivante — c'est-a-dire au moment le plus interessant.
        //
        // Le titre dit « mes demandes », pas « mes demandes que personne n'a
        // encore vues ». On liste donc les etats, et c'est la PASTILLE qui dit
        // lequel.
        //
        // TASK-1749 (demande Cyril, 04/11) — `closed` ENTRE dans la card.
        //
        // T1693 l'en avait tenu dehors au motif que « son auteur l'a ferme
        // deliberement ». Le motif ne tient pas pour le cas principal :
        // `ServiceRequestLifecycle::close()` ferme la demande quand la
        // prestation est TERMINEE. Son auteur ne l'a donc pas fermee — elle a
        // abouti, et c'est le moment ou elle merite le plus d'etre vue. La
        // pastille le dit.
        //
        // L'ORDRE compte, et il n'est plus seulement chronologique. Melangees
        // par date, de vieilles demandes pourvues passeraient devant des
        // demandes ouvertes recentes — et la card se dote d'un ascenseur
        // au-dela de 4 elements, donc les actives sortiraient du champ. Les
        // etats vivants remontent.
        //
        // `orderByDesc('id')` en dernier n'est pas decoratif : deux demandes
        // creees dans la meme seconde ne sont pas departagees par
        // `created_at`, et l'ordre deviendrait celui du tas PostgreSQL — vert
        // en local, rouge en CI sous charge.
        //
        // A noter : la page « Voir tout » (`dashboard.requests`) n'a JAMAIS
        // filtre sur le statut. L'information n'etait donc pas perdue, elle
        // etait absente de l'ecran d'accueil — la card mentait par omission.
        $myRequests = $user->serviceRequests()
            ->whereIn('status', ['open', 'in_progress', 'closed'])
            ->with('category')
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'open' THEN 1 ELSE 2 END")
            ->latest()
            ->orderByDesc('id')
            ->get();

        // TASK-1693 bug T — UNE seule card « Échanges », l'UNION des deux.
        //
        // Le tableau de bord portait deux cards qui se CHEVAUCHAIENT :
        //
        //   « Mes échanges en cours »  buyer_id = moi, statuts pending+accepted+buyer_done
        //   « Échanges en cours »      moi des deux cotes, statuts accepted+buyer_done
        //
        // Un echange dont j'etais acheteur et qui etait `accepted` figurait
        // donc DANS LES DEUX, meme titre, meme lien (constate en recette :
        // « Titre Titre Titre · 20 pts » affiche deux fois). Et comme la
        // premiere se masquait quand elle etait vide, le tableau de bord
        // changeait de FORME selon la personne : deux cards pour qui achete,
        // une seule pour qui vend.
        //
        // Supprimer l'une des deux aurait perdu quelque chose dans les deux
        // sens — la premiere seule montrait les propositions `pending`, la
        // seconde seule ce dont je suis vendeur. L'union ne perd rien, et
        // c'est deja exactement le perimetre de « Messages récents »
        // ci-dessous : la coherence est donc retablie, pas inventee.
        //
        // L'etat de chaque ligne — En attente / Accepté / Terminé (acheteur) —
        // est porte par la PASTILLE, a cote de chaque echange, au lieu d'etre
        // porte par le titre de deux cards qu'il fallait savoir distinguer.
        $exchanges = Transaction::where(function ($q) use ($user) {
            $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id);
        })->notDirectConversation()
            // TASK-1935 C4 : « Entraide en cours » ne montre que de vraies entraides ; les
            // conversations directes restent dans « Messagerie ».
            ->whereIn('status', ['pending', 'accepted', 'buyer_done'])
            ->with(['buyer', 'seller', 'service', 'serviceRequest'])
            ->latest()
            ->get();

        // TASK-1935 C5 — pour chaque demande, la personne avec qui une entraide est ACCEPTEE
        // (ou terminee cote acheteur) : la ligne de la demande le dit, sans requete de plus —
        // `$exchanges` porte deja les deux participants.
        $entraideParDemande = $exchanges
            ->filter(static fn (Transaction $tx): bool => $tx->request_id !== null && in_array($tx->status, ['accepted', 'buyer_done'], true))
            ->mapWithKeys(static fn (Transaction $tx): array => [$tx->request_id => $tx->getOtherParticipant($user)])
            ->all();

        $recentMessages = Transaction::where(function ($q) use ($user) {
            $q->where('buyer_id', $user->id)->orWhere('seller_id', $user->id);
        })->whereIn('status', ['pending', 'accepted', 'buyer_done'])
            ->with(['buyer', 'seller', 'service', 'serviceRequest', 'messages' => fn ($q) => $q->latest('created_at')->limit(1)])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        $aiProfile = app(AiSurfaceGate::class)->memberAgentAvailableFor($organization)
            ? MemberAiProfile::forUser($user)->forOrganization($organization)->first()
            : null;

        $requestCreateUrl = (function () use ($organization): string {
            $orgRoute = 'organization.requests.create';
            if ($organization && Route::has($orgRoute)) {
                return route($orgRoute, ['organization' => $organization->slug]);
            }

            return route('requests.create');
        })();

        $referralCode = $user->referral_code;
        $referralLink = $user->organization?->slug && $user->referral_code
            ? route('organization.register', ['organization' => $user->organization->slug, 'ref' => $user->referral_code])
            : null;
        $sentReferralsCount = $user->sentReferrals()->where('organization_id', $organization->id)->count();
        $activatedReferralsCount = $user->sentReferrals()->where('organization_id', $organization->id)->where('status', 'activated')->count();
        $referralPointsEarned = $user->referralRewards()->sum('points');

        // TASK-1361 : la definition des etapes vit desormais dans un support
        // partage, pour que le Shell reponde « je commence par quoi ? » a
        // partir de la MEME verite que cette page — et pas d'une copie.
        // Les libelles, les CTA et l'affichage restent ici : le support ne
        // porte que des cles et des booleens.
        $stepsDoneByKey = $onboarding->doneFor($user, $organization, $aiProfile);

        $hasPresentation = $stepsDoneByKey[MemberOnboardingSteps::STEP_PRESENTATION];
        $hasServiceRequest = $stepsDoneByKey[MemberOnboardingSteps::STEP_REQUEST];
        $hasService = $stepsDoneByKey[MemberOnboardingSteps::STEP_SERVICE];
        $hasPublishedAiProfile = $stepsDoneByKey[MemberOnboardingSteps::STEP_AI_PROFILE];

        $onboardingRoute = function (string $name, array $parameters = []) use ($organization): string {
            $orgRoute = 'organization.'.$name;
            if ($organization && Route::has($orgRoute)) {
                return route($orgRoute, ['organization' => $organization->slug] + $parameters);
            }

            return route($name, $parameters);
        };

        // TASK-1693 bug AF — l'etape « Creer mon agent IA » tombe aussi quand
        // l'IA de l'Organization est ETEINTE.
        //
        // Elle ne lisait que `ai_profiles_enabled` — le choix PRODUIT — et
        // ignorait « Activer les fonctions IA pour cette organisation ». Une
        // Organization dont l'IA etait eteinte proposait donc une etape
        // d'accueil que le serveur allait refuser.
        $aiProfileDisabled = ! app(AiSurfaceGate::class)
            ->memberAgentAvailableFor($organization);
        $subscriptionsEnabled = $organization->subscriptions_enabled;

        $stepsKeys = ['presentation', 'request', 'service', 'ai_profile'];
        $stepsDone = [$hasPresentation, $hasServiceRequest, $hasService, $hasPublishedAiProfile];
        $stepsCtaUrls = [
            $hasPresentation ? $onboardingRoute('profile.show', ['user' => $user->profileRouteKey()]) : $onboardingRoute('profile.edit'),
            $hasServiceRequest ? $onboardingRoute('dashboard.requests') : $onboardingRoute('requests.create'),
            $hasService ? $onboardingRoute('dashboard.services') : $onboardingRoute('services.create'),
            $aiProfileDisabled
                ? ($subscriptionsEnabled ? $onboardingRoute('subscriptions') : null)
                : $onboardingRoute('agent-ia.wizard'),
        ];

        $onboardingSteps = array_map(function ($key, $done, $ctaUrl) use ($aiProfileDisabled, $subscriptionsEnabled) {
            if ($key === 'ai_profile' && $aiProfileDisabled) {
                return [
                    'key' => $key,
                    'title' => __("dashboard.steps.{$key}.title"),
                    'description' => __("dashboard.steps.{$key}.description"),
                    'status' => 'disabled',
                    'status_label' => $subscriptionsEnabled
                        ? __('dashboard.ai_profile_disabled_subscription')
                        : __('dashboard.ai_profile_disabled_admin'),
                    'cta_label' => $subscriptionsEnabled
                        ? __('dashboard.see_subscriptions')
                        : __('dashboard.contact_admin'),
                    'cta_url' => $ctaUrl,
                ];
            }

            return [
                'key' => $key,
                'title' => __("dashboard.steps.{$key}.title"),
                'description' => __("dashboard.steps.{$key}.description"),
                'status' => $done ? 'done' : 'todo',
                'status_label' => $done ? __('dashboard.done') : __('dashboard.todo'),
                'cta_label' => $done ? __("dashboard.steps.{$key}.cta_done") : __("dashboard.steps.{$key}.cta_todo"),
                'cta_url' => $ctaUrl,
            ];
        }, $stepsKeys, $stepsDone, $stepsCtaUrls);

        // TASK-1693 bug AG — une etape verrouillee qui ne mene NULLE PART
        // disparait.
        //
        // Au bug AF l'etape « Creer mon agent IA » tombait bien sous
        // l'interrupteur, mais elle restait AFFICHEE, cadenassee, avec
        // « Contacter l'administration » pour tout horizon — et elle comptait
        // encore dans la progression, qui annoncait « 2/4 » une cible
        // inatteignable. C'est la poignee sur la porte muree, un cran plus
        // loin.
        //
        // L'etape RESTE quand l'Organization vend des abonnements : son lien
        // mene alors a une offre reelle, et la retirer effacerait le seul
        // chemin qui ouvre la porte. La distinction est donc « ce lien
        // aboutit-il ? », pas « l'etape est-elle disponible ? ».
        //
        // Meme regle que `MemberOnboardingSteps::remainingFor()`, qui ecarte
        // deja cette etape du RESTE A FAIRE.
        $onboardingSteps = array_values(array_filter(
            $onboardingSteps,
            static fn (array $step): bool => $step['status'] !== 'disabled' || $step['cta_url'] !== null,
        ));

        // TASK-1725 (demande Cyril, 29/10) — « si aucune transaction on n'affiche
        // pas la card concernee », et le cas que cette regle ouvre.
        //
        // Les deux booleens sont calcules ICI plutot que dans la vue : la vue
        // devrait sinon reconstruire la condition de l'accueil une seconde fois,
        // et deux copies d'une meme regle finissent par ne plus dire la meme
        // chose. `$onboardingSteps` est deja filtre des etapes verrouillees qui
        // ne menent nulle part (bug AG) — c'est donc bien le MEME total que
        // celui affiche « x/y » dans la card.
        $aucuneDonnee = $myServices->isEmpty()
            && $myRequests->isEmpty()
            && $exchanges->isEmpty()
            && $recentMessages->isEmpty();

        $onboardingTermine = collect($onboardingSteps)
            ->every(static fn (array $etape): bool => $etape['status'] === 'done');

        return view('dashboard', compact(
            'user',
            'myServices', 'myRequests', 'exchanges', 'recentMessages', 'entraideParDemande',
            'referralCode', 'referralLink', 'sentReferralsCount', 'activatedReferralsCount', 'referralPointsEarned',
            'aiProfile', 'onboardingSteps', 'requestCreateUrl',
            'aiProfileDisabled', 'subscriptionsEnabled',
            'aucuneDonnee', 'onboardingTermine',
        ));
    }

    public function requests(): View
    {
        $organization = currentOrganization();

        if (! $organization) {
            abort(404);
        }

        $user = auth()->user();

        $serviceRequests = ServiceRequest::where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->with(['category', 'skill', 'transactions'])
            ->latest()
            ->paginate(20);

        // TASK-1885 C6 — distinguer les demandes posees dans une Boucle de
        // celles qui s'adressent a tout le monde.
        $bouclesParDemande = $this->bouclesDesDemandes($serviceRequests->getCollection()->pluck('id'), (string) $organization->id);

        return view('dashboard.requests', compact('serviceRequests', 'organization', 'bouclesParDemande'));
    }

    /**
     * TASK-1885 C6 (demande Cyril, 22/11) — les Boucles ACTIVES ou chaque
     * demande a ete posee : relayee dans la ChatLoop a la creation (message
     * `help_request`, `metadata.service_request_id`) ou mise en avant dans la
     * Card Demande-Offre (`loop_marketplace_links`). Deux requetes pour la
     * page, tenant explicite.
     *
     * @param  Collection<int, string>  $demandeIds
     * @return array<string, Collection<int, Loop>>
     */
    private function bouclesDesDemandes($demandeIds, string $organizationId): array
    {
        $ids = $demandeIds->map(fn ($id) => (string) $id)->all();

        if ($ids === []) {
            return [];
        }

        $paires = LoopMessage::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('type', 'help_request')
            ->where('metadata->projection_type', 'service_request')
            ->whereIn('metadata->service_request_id', $ids)
            ->get(['loop_id', 'metadata'])
            ->map(fn (LoopMessage $m) => [(string) ($m->metadata['service_request_id'] ?? ''), (string) $m->loop_id])
            ->concat(
                LoopMarketplaceLink::query()
                    ->where('organization_id', $organizationId)
                    ->whereIn('service_request_id', $ids)
                    ->get(['loop_id', 'service_request_id'])
                    ->map(fn (LoopMarketplaceLink $l) => [(string) $l->service_request_id, (string) $l->loop_id])
            );

        if ($paires->isEmpty()) {
            return [];
        }

        $boucles = Loop::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->whereIn('id', $paires->pluck(1)->unique()->all())
            ->get(['id', 'name', 'slug'])
            ->keyBy(fn (Loop $l) => (string) $l->id);

        return $paires
            ->groupBy(0)
            ->map(fn ($lignes) => $lignes->pluck(1)->unique()->map(fn ($loopId) => $boucles[$loopId] ?? null)->filter()->sortBy('name')->values())
            ->filter(fn ($liste) => $liste->isNotEmpty())
            ->all();
    }

    /**
     * TASK-1935 P23 (signale par Cyril, 05/12) — la page de suivi de SA demande s'ouvre aussi
     * par le slug, comme la page publique (P12) ; une arrivee par l'identifiant est redirigee
     * (301) vers le slug. `AnnonceSlug::resoudre()` cherche DANS l'Organization courante.
     */
    public function requestDetail(string $serviceRequest): View|RedirectResponse
    {
        $organization = currentOrganization();
        $segment = $serviceRequest;
        $serviceRequest = AnnonceSlug::resoudre(ServiceRequest::class, $segment, $organization?->id);

        // Garde de RESSOURCE (TASK1483) : l'annonce appartient a l'Organization visitee. `resoudre()` la borne
        // deja ; la garde reste ecrite ici, en double, pour qu'un changement de resolution ne l'efface pas.
        if (! $organization || ! $serviceRequest instanceof ServiceRequest || $serviceRequest->organization_id !== $organization->id) {
            abort(404);
        }

        $user = auth()->user();

        if ($serviceRequest->user_id !== $user->id) {
            abort(403);
        }

        if ($canonique = AnnonceSlug::redirectionCanonique($serviceRequest, $segment, 'serviceRequest')) {
            return $canonique;
        }

        // TASK-1935 P24 (demande Cyril, 05/12) — la page de suivi est la FICHE de la demande, la meme
        // que la page publique (commentaires, pieces jointes en carres, personnes aidantes, boutons en
        // bas). Seule la barre du haut change : elle ramene a « Mes demandes ». `consume.org` retire
        // `organization` de la route : la vue recoit le slug de l'Organization pour ses liens.
        $surOrganisation = str_starts_with((string) request()->route()?->getName(), 'organization.');

        return view('requests.show', FicheAnnonce::demande($serviceRequest) + [
            'ficheOrgSlug' => $surOrganisation ? $organization->slug : null,
            'ficheRetour' => [
                'href' => $surOrganisation ? route('organization.dashboard.requests', ['organization' => $organization->slug]) : route('dashboard.requests'),
                'libelle' => __('dashboard.my_requests_page_title'),
            ],
        ]);
    }

    public function services(): View
    {
        $organization = currentOrganization();

        if (! $organization) {
            abort(404);
        }

        $user = auth()->user();

        $services = Service::where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->with(['category', 'skills', 'transactions'])
            ->latest()
            ->paginate(20);

        return view('dashboard.services', compact('services', 'organization'));
    }

    /** TASK-1935 P23 — meme regle pour la page de suivi de SA proposition. */
    public function serviceDetail(string $service): View|RedirectResponse
    {
        $organization = currentOrganization();
        $segment = $service;
        $service = AnnonceSlug::resoudre(Service::class, $segment, $organization?->id);

        // Garde de RESSOURCE (TASK1483) : l'annonce appartient a l'Organization visitee. `resoudre()` la borne
        // deja ; la garde reste ecrite ici, en double, pour qu'un changement de resolution ne l'efface pas.
        if (! $organization || ! $service instanceof Service || $service->organization_id !== $organization->id) {
            abort(404);
        }

        $user = auth()->user();

        if ($service->user_id !== $user->id) {
            abort(403);
        }

        if ($canonique = AnnonceSlug::redirectionCanonique($service, $segment, 'service')) {
            return $canonique;
        }

        // TASK-1935 P24 — la page de suivi est la FICHE de la proposition (meme regle que les demandes).
        $surOrganisation = str_starts_with((string) request()->route()?->getName(), 'organization.');

        return view('services.show', FicheAnnonce::proposition($service) + [
            'ficheOrgSlug' => $surOrganisation ? $organization->slug : null,
            'ficheRetour' => [
                'href' => $surOrganisation ? route('organization.dashboard.services', ['organization' => $organization->slug]) : route('dashboard.services'),
                'libelle' => __('dashboard.my_services_page_title'),
            ],
        ]);
    }
}
