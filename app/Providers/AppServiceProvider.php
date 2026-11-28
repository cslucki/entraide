<?php

namespace App\Providers;

use App\Ai\CapabilityRegistry;
use App\Ai\Context\ContextBuilder;
use App\Ai\PromptRepository;
use App\Ai\ProviderResolver;
use App\Events\LoopMessageCreated;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\EnsureOrganizationMember;
use App\Http\Middleware\ResolveOrganization;
use App\Jobs\GenerateAiAgentResponse;
use App\Models\AiConfig;
use App\Models\BlogPost;
use App\Models\BugReport;
use App\Models\Dossier;
use App\Models\DossierFile;
use App\Models\EmailLog;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\OrganizationRequest;
use App\Models\ProfileAgentConversation;
use App\Models\Report;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\TranslationOverride;
use App\Models\User;
use App\Observers\BlogPostObserver;
use App\Observers\DossierFileObserver;
use App\Observers\DossierObserver;
use App\Observers\TranslationOverrideObserver;
use App\Policies\FeedPostPolicy;
use App\Policies\LoopPolicy;
use App\Policies\MessagePolicy;
use App\Policies\ProfileAgentConversationPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\ServicePolicy;
use App\Policies\ServiceRequestPolicy;
use App\Policies\TransactionPolicy;
use App\Scenarios\BoundedMemberScenario;
use App\Services\Ai\AiProviderInvocationLedger;
use App\Services\Ai\AiScenarioFactory;
use App\Services\Ai\ClarifyUserHelpRequestService;
use App\Services\Ai\Contracts\AiProvider;
use App\Services\Ai\Contracts\SupervisionProvider;
use App\Services\Ai\FakeAIProvider;
use App\Services\Ai\Logging\AiBenchmarkLogger;
use App\Services\Ai\LoopPluginAiModels;
use App\Services\Ai\Persistence\AdminAiInteractionPersistence;
use App\Services\Ai\Providers\LoggingSupervisionProvider;
use App\Services\Ai\Providers\OllamaSupervisionProvider;
use App\Services\Ai\Providers\OpenAiSupervisionProvider;
use App\Services\Ai\Providers\OpenRouterSupervisionProvider;
use App\Services\Ai\Scenarios\ClarifyHelpRequestScenario;
use App\Services\Ai\Scenarios\ServiceOfferMasterScenario;
use App\Services\Ai\Scenarios\SupervisionContentScenario;
use App\Services\Ai\SupervisionProviderResolver;
use App\Services\LoopTypeSettingsService;
use App\Services\ReferralCodeGenerator;
use App\Services\RewardDispatcher;
use App\Services\Users\SiblingAccountsPanel;
use App\Services\UserSlugService;
use App\Support\Ai\AiEconomicGuard;
use App\Support\Ai\AiFabContext;
use App\Support\Ai\AiSurfaceGate;
use App\Support\Ai\Pricing\DynamicPricingSource;
use App\Support\Images\ImageVariantResolver;
use App\Support\Loops\LoopTypeRegistry;
use App\Support\Ops\ArtisanDatabaseGuard;
use App\Support\Ops\DestructiveDatabaseGuard;
use App\Support\Ops\ExternalEgressGuard;
use App\Support\Push\SuperAdminPushAccessPolicy;
use App\Support\ScopedReadCache;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReferralCodeGenerator::class);
        $this->app->singleton(RewardDispatcher::class);
        $this->app->singleton(SupervisionProviderResolver::class);
        $this->app->singleton(AdminAiInteractionPersistence::class);

        // TASK-1873 — `scoped` : la carte des variantes est relue au plus une
        // fois par requete (ou par job), jamais gardee d'un job a l'autre par
        // un worker longue duree.
        $this->app->scoped(ImageVariantResolver::class);
        // TASK-1879 — `scoped` : le memo des plugins actifs d'une Boucle vit le
        // temps d'une requete, et chaque ecriture de plugin le vide.
        $this->app->scoped(\App\Services\Loops\LoopPluginActivation::class);

        // TASK-1617 — la source de tarif RESOLUE A L'APPEL pour les modeles
        // gratuits d'OpenRouter.
        //
        // `bind`, PAS `singleton`, et surtout : AUCUNE lecture ici. Le
        // conteneur enregistre une fabrique ; rien n'est instancie, aucune
        // requete n'est faite, tant qu'`AiPricingCatalog` ne pose pas une
        // question — c'est-a-dire jamais pendant `artisan migrate`,
        // `config:cache` ou un demarrage avec la base injoignable.
        //
        // C'est precisement pour cela que ce n'est pas un ServiceProvider qui
        // fusionnerait la configuration au boot : `config:cache` figerait la
        // fusion dans un fichier, et une preuve de gratuite perimee serait
        // servie indefiniment.
        $this->app->bind(DynamicPricingSource::class,
            LoopPluginAiModels::class);

        // Singleton for its per-request memo: card presets are asked for on
        // every workspace render, and a fresh instance per resolution would
        // query loop_type_settings each time.
        $this->app->singleton(LoopTypeSettingsService::class);

        // Meme raison, depuis que le catalogue de types ne vient plus seulement
        // du fichier de configuration : `exists()` et `definition()` sont sur
        // des chemins chauds, et les vues resolvent le registre a chaque appel.
        // Sans singleton, le memo du catalogue serait recree — donc inutile.
        $this->app->singleton(LoopTypeRegistry::class);
        // TASK-1231 : contexte du FAB « BouclePro IA » — memo par requete HTTP
        // (une lecture du credit par requete), jamais partage entre requetes.
        $this->app->scoped(AiFabContext::class);
        // TASK-1813 correctif 01 — `AiSurfaceGate` portait DEJA le bon memo,
        // clef par `organizationId` (`AiSurfaceGate::availableFor()`), mais
        // n'etait lie a RIEN : chaque `app()` et chaque `@inject` de Blade
        // fabriquait une instance NEUVE, au memo vide. La porte est injectee
        // par `@inject` dans plusieurs vues rendues au cours de la MEME
        // requete (barres de navigation, topbar mobile, rail lateral,
        // editeur de blog, creation de demande), plus `DashboardController`,
        // `LoopCardRegistry` et `MemberOnboardingSteps`.
        //
        // Aucun chemin de gabarit n'est cite litteralement ici : la suite
        // TASK1698NavigationFurnitureTenantTest verifie qu'un gabarit mort
        // n'est reference nulle part, et comptait ce commentaire comme une
        // reference. Un nom de fichier dans un commentaire est une reference
        // comme une autre pour qui lit le depot avec grep.
        //
        // Mesure avant : 2 instances sur `/boucles`, 4 sur `/dashboard`, et
        // `organization_ai_settings` lu 3 fois par page — 9 fois sur
        // l'espace de travail d'une Boucle.
        //
        // `scoped` et surtout PAS `singleton` : un `singleton` garderait un
        // verdict perime pendant toute la vie d'un `queue:work`.
        //
        // ATTENTION — correctif 05, mesure a l'appui : `scoped` ne garantit
        // PAS a lui seul qu'un verdict meurt avec la requete. Dans cette
        // version du framework, `forgetScopedInstances()` n'est appele que par
        // `QueueServiceProvider` ; le noyau HTTP ne l'appelle JAMAIS. Deux
        // requetes HTTP successives dans un meme conteneur de test rendent la
        // meme instance, et le verdict y restait perime apres extinction de
        // l'IA d'une Organization.
        //
        // En PROD l'ecart est masque par la mort du processus PHP-FPM
        // (`usesOctane: false`) — un accident d'hebergement, pas un contrat.
        // C'est donc `AiSurfaceGate` lui-meme qui oublie son memo quand la
        // requete change (`oublierSiNouvelleRequete()`). La liaison `scoped`
        // reste utile : elle partage l'instance entre toutes les surfaces
        // d'une MEME requete, ce qui est tout l'objet du correctif 01.
        //
        // Ce qui est memoise ici est une porte d'AFFICHAGE, jamais une
        // autorite : `ProviderResolver` n'est ni lie, ni memoise, et
        // `resolve()` — qui depense — relit a chaque appel.
        $this->app->scoped(AiSurfaceGate::class);
        // TASK-1734 : panneau « Mes organisations » — memo par requete (le
        // menu avatar vit sur plusieurs surfaces rendues dans la meme
        // requete), jamais partage entre requetes ni entre utilisateurs.
        $this->app->scoped(SiblingAccountsPanel::class);
        // TASK-1778 : memoire de lecture du fan-out de notifications — la
        // Boucle, l'Organization et sa langue sont les MEMES pour les 100
        // destinataires d'une demande d'aide, et etaient relues pour chacun
        // (600 requetes mesurees pour trois lignes).
        //
        // `scoped` et surtout PAS `singleton` : le conteneur vide les
        // instances `scoped` entre deux jobs de file d'attente. Un `singleton`
        // aurait garde une ligne perimee pendant toute la vie d'un
        // `queue:work`.
        //
        // TASK-1813 correctif 05 — cette ligne disait AUSSI « entre deux
        // requetes HTTP ». C'est inexact : seul `QueueServiceProvider` appelle
        // `forgetScopedInstances()`. L'usage de T1778 reste SUR, parce qu'il
        // vit dans des jobs, et que le worker, lui, vide bien. Le docblock de
        // `ScopedReadCache` porte la meme inexactitude ; la corriger sort du
        // perimetre de T1813 et releve d'une TASK dediee.
        //
        // Le gabarit d'email, lui, n'y entre PAS : c'est du contenu
        // administrable, et la raison du renoncement est ecrite dans
        // `SystemEmailTemplateResolver::resolve()`.
        $this->app->scoped(ScopedReadCache::class);
        $this->app->bind(AiProvider::class, function ($app) {
            return new ClarifyUserHelpRequestService(
                $app->make(FakeAIProvider::class),
                $app->make(CapabilityRegistry::class),
                $app->make(PromptRepository::class),
                $app->make(ProviderResolver::class),
                $app->make(ContextBuilder::class),
                $app->make(AiEconomicGuard::class),
                $app->make(AiProviderInvocationLedger::class),
            );
        });

        $this->app->singleton(SupervisionProvider::class, function ($app) {
            $config = $app['config']->get('ai.openai');

            // TASK-1132 : les tarifs ne sont plus injectés ici. Les défauts
            // `?? 0.15` / `?? 0.60` dupliquaient config/ai.php et masquaient
            // l'absence de tarif. Le provider interroge désormais le catalogue
            // versionné (config/ai_pricing.php).
            $inner = new OpenAiSupervisionProvider(
                apiKey: (string) ($config['api_key'] ?? ''),
                baseUrl: (string) ($config['base_url'] ?? 'https://api.openai.com/v1'),
                model: (string) ($config['model'] ?? ''),
                maxOutputTokens: (int) ($config['max_output_tokens'] ?? 900),
                timeout: (int) ($config['timeout'] ?? 15),
            );

            return new LoggingSupervisionProvider(
                $inner,
                $app->make(AiBenchmarkLogger::class),
                $app->make(AdminAiInteractionPersistence::class),
                'openai',
            );
        });

        $this->app->singleton(OllamaSupervisionProvider::class, function ($app) {
            $config = $app['config']->get('ai.ollama');

            return new OllamaSupervisionProvider(
                baseUrl: (string) ($config['base_url'] ?? ''),
                model: (string) ($config['model'] ?? 'llama3.2'),
                timeout: (int) ($config['timeout'] ?? 30),
            );
        });

        $this->app->singleton(OpenRouterSupervisionProvider::class, function ($app) {
            $config = $app['config']->get('ai.openrouter');

            return new OpenRouterSupervisionProvider(
                apiKey: (string) ($config['api_key'] ?? ''),
                baseUrl: (string) ($config['base_url'] ?? 'https://openrouter.ai/api/v1'),
                model: (string) ($config['model'] ?? ''),
                maxOutputTokens: (int) ($config['max_output_tokens'] ?? 900),
                timeout: (int) ($config['timeout'] ?? 30),
                siteName: (string) ($config['site_name'] ?? ''),
                siteUrl: (string) ($config['site_url'] ?? ''),
            );
        });

        $this->app->singleton(AiScenarioFactory::class, function ($app) {
            $factory = new AiScenarioFactory;
            $factory->register(new SupervisionContentScenario);
            $factory->register(new ClarifyHelpRequestScenario);
            $factory->register(new ServiceOfferMasterScenario);
            $factory->register(new BoundedMemberScenario);

            return $factory;
        });
    }

    protected function resolveOrganizationFromRequest(): ?Organization
    {
        try {
            $request = request();
            if ($request && $request->segment(1) === 'org' && $request->segment(2)) {
                return Organization::where('slug', $request->segment(2))->first();
            }
        } catch (\Exception $e) {
            //
        }

        return null;
    }

    public function boot(): void
    {
        // TASK-1367 — refuser une ecriture quand l'environnement annonce
        // contredit la base reellement visee. Ne s'arme QUE sur contradiction :
        // sans elle, ce garde n'existe pas.
        ArtisanDatabaseGuard::arm($this->app);

        // TASK-1722 — et la DESTRUCTION de masse, quel que soit
        // l'environnement. Le garde ci-dessus ne s'arme que sur une
        // CONTRADICTION d'environnement ; l'incident du 28/10 n'en portait
        // aucune (`php artisan test --env=testing` resout APP_ENV a `local`).
        // Celui-ci regarde la CIBLE, que personne ne peut faire mentir.
        DestructiveDatabaseGuard::arm($this->app);

        // TASK-1724 — et rien ne SORT d'un jumeau de PRODUCTION : ni appel
        // HTTP, ni courriel. Arme sur la BASE visee, jamais sur `APP_ENV`.
        // Couvre donc le web, la CLI, l'ordonnanceur et les workers, qui
        // bootent tous ce fournisseur.
        ExternalEgressGuard::arm($this->app);

        Paginator::useTailwind();

        Livewire::addPersistentMiddleware(ResolveOrganization::class);
        // TASK-1692 — Livewire reconstruit la route de la page d'origine sur
        // chaque mise a jour. La resolution du tenant et son controle
        // d'appartenance doivent donc etre rejoues ensemble : sans cette
        // declaration, `POST /livewire/update` garderait le tenant mais
        // sauterait la frontiere membre posee sur `/org/{organization}`.
        Livewire::addPersistentMiddleware(EnsureOrganizationMember::class);
        // TASK-1790 (correctif post-merge) — meme defaut, cote SuperAdmin.
        // Les composants plein-ecran `App\Livewire\Admin\*` vivent derriere
        // le groupe de route `['auth', 'admin']`, donc le CHARGEMENT de la
        // page est bien garde. Mais sans cette declaration, `AdminMiddleware`
        // n'est PAS dans la liste blanche interne de Livewire
        // (`PersistentMiddleware::$persistentMiddleware`) : `POST
        // /livewire/update` rejoue `Authenticate` (deja present) mais PAS le
        // controle `is_admin`. Une session dont le droit est revoque APRES le
        // premier rendu pouvait donc continuer d'agir sur un composant
        // SuperAdmin deja monte.
        Livewire::addPersistentMiddleware(AdminMiddleware::class);

        try {
            $dbProvider = AiConfig::get('default_provider');
            if ($dbProvider) {
                config(['ai.default_provider' => $dbProvider]);
            }
            $dbModel = AiConfig::get('default_model');
            if ($dbModel) {
                config(['ai.default_model' => $dbModel]);
            }
        } catch (\Exception) {
            // ai_configs table may not exist yet (migrations pending)
        }

        TranslationOverride::observe(TranslationOverrideObserver::class);
        BlogPost::observe(BlogPostObserver::class);
        Dossier::observe(DossierObserver::class);
        DossierFile::observe(DossierFileObserver::class);

        Event::listen(
            LoopMessageCreated::class,
            function (LoopMessageCreated $event) {
                $loop = Loop::with('memberAiProfile')
                    ->where('id', $event->loopId)
                    ->first();

                if (! $loop?->isAiAgent()) {
                    return;
                }

                $message = LoopMessage::find($event->id);

                if (! $message) {
                    return;
                }

                // Une projection de ServiceRequest est une annonce metier, pas
                // une question adressee a l'agent. Les help_request historiques
                // non lies conservent leur comportement : la garde est bornee
                // aux deux marqueurs explicites de TASK-1211.
                if ($message->isServiceRequestProjection()) {
                    return;
                }

                // TASK-1548 : une correction de memoire est adressee a la
                // MEMOIRE, pas a l'agent. Elle reste visible dans la Boucle —
                // c'est la preuve de la correction — mais y repondre ferait
                // parler l'agent sur un message qui ne lui demandait rien, et
                // facturerait le tenant pour une correction.
                if ($message->isClaimCorrection()) {
                    return;
                }

                // TASK-1879 — une annonce de Veille est un reperage, pas une
                // question : l'agent IA n'y repond pas. La Veille est humaine
                // par decision MASTER (aucune analyse IA).
                if (in_array($message->type, ['watch_item', 'journal_entry'], true)) {
                    return;
                }

                // TASK-1910 C1 (arbitrage Cyril) — un message TRANSFERE ne pose
                // pas de question a l'agent : pas de reponse, donc pas de depense.
                if ($message->isForwarded()) {
                    return;
                }

                // TASK-1251 : aucune garde economique ICI, volontairement — le
                // dispatch peut etre retarde et le budget changer entre-temps.
                // La garde s'applique DANS le job, juste avant l'appel provider.
                //
                // TASK-1815 — `afterCommit()`, et ce n'est PAS decoratif sous `sync`.
                //
                // `LoopMessageService::sendUserMessage()` emet `LoopMessageCreated`
                // DEPUIS l'interieur de son `DB::transaction()`. Sans cette
                // bride, `dispatch()` executait le job SEANCE TENANTE, dans la
                // transaction encore ouverte : mesure du 13/11,
                // `transactionLevel = 2` au demarrage du job. L'appel au
                // fournisseur d'IA ET l'insertion de la reponse de l'agent se
                // faisaient donc transaction ouverte — et cette insertion
                // reemettait l'evenement, d'ou un SECOND job, lui aussi dans la
                // transaction.
                //
                // Contre-intuitif mais verifie dans le framework : le pilote
                // `sync` HONORE `afterCommit`. `SyncQueue::push()` teste
                // `shouldDispatchAfterCommit()` et, s'il y a une transaction
                // vivante, enregistre l'execution comme callback de commit au
                // lieu de la lancer. Le comportement hors transaction est
                // inchange : le job part immediatement, comme avant.
                //
                // Rien d'autre ne bouge : ni la file, ni le pilote, ni les
                // autres notifications. La garde economique reste DANS le job,
                // donc evaluee au moment de l'execution — apres le commit, ce
                // qui la rend plus juste, pas moins.
                dispatch(new GenerateAiAgentResponse($loop, $message))->afterCommit();
            },
        );

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // TASK-1856 — incident PROD 1.855 : `reviews.store` partageait le
        // compteur BRUT `throttle:5,1` avec sept autres routes
        // (`reports.*`, `bug-reports.store`, `loops.store`, `loops.join-
        // requests.store`, `loops.ai`, `loops.knowledge.ask`,
        // `dossiers.insights`) — la cle de `ThrottleRequests::
        // resolveRequestSignature()` ne porte que l'identifiant de
        // l'utilisateur, jamais le nom de la route. Un limiteur NOMME
        // isole automatiquement son compteur : `ThrottleRequests::
        // handleRequestUsingNamedLimiter()` hache `$limiterName.$limit->key`,
        // le nom du limiteur fait donc PARTIE de la cle (verifie dans le
        // vendor). Meme limite EXACTE qu'avant (5/60s par utilisateur) —
        // seule l'isolation change.
        RateLimiter::for('reviews', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('api-auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        // TASK-1227 : le bac a sable de la doctrine emet un appel IA REEL et
        // facture (credential de l'Organization) : quelques essais par minute
        // et par utilisateur suffisent a une recette, jamais a une rafale.
        RateLimiter::for('ai-doctrine-sandbox', function (Request $request) {
            return Limit::perMinute((int) config('ai.doctrine.sandbox_per_minute', 6))
                ->by('ai-doctrine-sandbox:'.($request->user()?->id ?: $request->ip()));
        });

        // TASK-1385 — `LoginListener` N'EST PLUS enregistre ici, et il ne doit
        // pas l'etre.
        //
        // Laravel decouvre automatiquement les ecouteurs de `app/Listeners` :
        // toute methode dont le nom commence par `handle` — ou `__invoke` — est
        // abonnee a l'evenement TYPE dans sa signature. L'inscription explicite
        // qui vivait a cet endroit l'abonnait donc une SECONDE fois, et chaque
        // connexion ecrivait deux lignes dans `login_logs`.
        //
        // La preuve d'execution est `php artisan event:list`, qui montre les
        // abonnements REELLEMENT enregistres. C'est elle qui fait autorite, pas
        // la lecture de ce fichier.
        //
        // Mesure sur la base de developpement avant correction : 6490 lignes
        // pour 3220 evenements distincts. Le journal d'audit des connexions
        // etait double depuis toujours.
        //
        // Le meme piege venait de mordre en T1384 sur `email_logs`. Si une
        // future tranche croit cet ecouteur « oublie » et le rajoute ici, le
        // test d'abonnement unique de T1385 rougira avant qu'une seule ligne
        // soit ecrite.

        // TASK-1384 — l'ECHEC de ces memes envois est trace par
        // `App\Listeners\RecordFailedLegacyNotification`, sur
        // `NotificationFailed`.
        //
        // Il n'est PAS enregistre ici, et c'est deliberе : Laravel decouvre
        // automatiquement les ecouteurs de `app/Listeners` par le type de leur
        // argument. Une ligne `Event::listen()` de plus l'abonnerait une SECONDE
        // fois — mesure faite, deux lignes ecrites pour un seul echec.
        //
        // Les deux ecouteurs ecrivent dans `email_logs` et doivent accepter
        // exactement les memes envois : canal `mail`, notification de
        // l'application, destinataire `User`. Le succes filtre en clair
        // ci-dessous ; l'echec filtre dans sa classe, ou la sanitisation du code
        // d'erreur avait besoin d'un vrai domicile. Les deux jeux de filtres
        // sont mesures, precisement parce qu'ils vivent a deux endroits.
        Event::listen(
            NotificationSent::class,
            function (NotificationSent $event) {
                if ($event->channel !== 'mail') {
                    return;
                }

                if (! str_starts_with($event->notification::class, 'App\\Notifications\\')) {
                    return;
                }

                $notifiable = $event->notifiable;

                if (! $notifiable instanceof User) {
                    return;
                }

                try {
                    $message = $event->notification->toMail($notifiable);

                    EmailLog::create([
                        'template_id' => null,
                        'user_id' => $notifiable->id,
                        'organization_id' => $notifiable->organization_id,
                        'to_email' => $notifiable->email,
                        'subject' => $message->subject,
                        'status' => 'sent',
                        'data' => [
                            'source' => class_basename($event->notification),
                        ],
                    ]);
                } catch (\Throwable) {
                    // Listener must not break the request.
                }
            },
        );

        Gate::policy(FeedPost::class, FeedPostPolicy::class);
        Gate::policy(Loop::class, LoopPolicy::class);
        Gate::policy(ProfileAgentConversation::class, ProfileAgentConversationPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(ServiceRequest::class, ServiceRequestPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);

        // Message policy is keyed on Transaction since messages live in a transaction context
        Gate::define('view-transaction', [MessagePolicy::class, 'view']);
        Gate::define('store-message', [MessagePolicy::class, 'store']);
        Gate::define('create-review', [ReviewPolicy::class, 'create']);

        // TASK-1821 — la console GLOBALE « Appareils Push » lit et peut
        // retirer les abonnements de N'IMPORTE QUEL compte : `is_admin`
        // seul (qui ouvre deja tout /admin, y compris a des comptes de
        // demonstration) n'est plus suffisant pour celle-ci.
        Gate::define('superadmin-push-all-devices', [SuperAdminPushAccessPolicy::class, 'estAutorise']);

        // TASK-1905 (D3) — signalements « Securite des enfants » : superadmin strict.
        Gate::define('manage-child-safety-reports', [\App\Support\Reports\ChildSafetyReportAccessPolicy::class, 'estAutorise']);

        View::composer('layouts.admin', function ($view) {
            $view->with('pendingReportsCount', Report::where('status', 'pending')->count());
            $view->with('pendingBugReportsCount', BugReport::where('status', 'pending')
                ->when(! Gate::allows('manage-child-safety-reports'), fn ($query) => $query->visibleByOrganizationAdmin())
                ->count());
            // TASK-1904 — compteur DISTINCT des signalements « Securite des enfants » en attente.
            // TASK-1905 (D3) — compte seulement pour qui peut les lire.
            $view->with('pendingChildSafetyReportsCount', Gate::allows('manage-child-safety-reports')
                ? BugReport::where('status', 'pending')->where('category', BugReport::CHILD_SAFETY)->count()
                : 0);
            $view->with('pendingOrganizationRequestsCount', OrganizationRequest::where('status', 'pending')->count());
        });

        Route::bind('loop', function (string $value, $route = null) {
            // L'Organization se lit sur **la route en cours de resolution**, et
            // non sur `request()`.
            //
            // La difference n'est visible que sur une requete Livewire. Livero
            // rejoue les middlewares persistants de la page d'origine en
            // reconstruisant sa route ; mais `request()` reste, lui, le
            // `POST /livewire/update`, qui ne porte aucun parametre
            // `organization`. Le slug tombait donc dans la branche « pas
            // d'Organization » et repondait 404, tandis qu'un UUID passait
            // outre — d'ou une Boucle qui marchait par UUID et cassait toutes
            // ses interactions par slug.
            //
            // Le repli sur `request()` reste pour les appels qui n'ont pas de
            // route, et le filtre par `organization_id` est inchange : rien
            // n'est ouvert, c'est seulement la bonne source qui est lue.
            $orgSlug = $route->parameter('organization');

            // `ResolveOrganization` vient de resoudre la meme Organization
            // dans ce pipeline et l'a laissee dans le conteneur. La relire
            // coutait une requete de plus a chaque mise a jour Livewire, pour
            // le meme resultat.
            $org = null;

            if ($orgSlug) {
                $courante = currentOrganization();

                $org = ($courante && $courante->slug === $orgSlug)
                    ? $courante
                    : Organization::findBySlug($orgSlug);

                if (! $org) {
                    abort(404);
                }
            }

            if (Str::isUuid($value)) {
                $query = Loop::query();

                // Sans Organization dans la route — les chemins hors `/org/` —
                // l'UUID n'est pas filtre ici : ce sont les controleurs qui
                // verifient le tenant en aval. Avec une Organization, le filtre
                // s'applique, et c'est le **seul** garde-fou sur le chemin
                // Livewire, ou aucun controleur ne tourne.
                if ($org) {
                    $query->where('organization_id', $org->id);
                }

                return $query->findOrFail($value);
            }

            // Un slug n'a de sens que dans une Organization : le meme peut
            // exister dans plusieurs.
            if (! $org) {
                abort(404);
            }

            return Loop::where('slug', $value)
                ->where('organization_id', $org->id)
                ->firstOrFail();
        });

        /**
         * TASK-1693 bug Z — un `{user}` se resout par SLUG ou par identifiant.
         *
         * Cette liaison gouverne les 36 routes qui prennent un `{user}` : c'est
         * donc ici, et nulle part ailleurs, que l'adresse lisible doit etre
         * comprise. L'identifiant reste prioritaire, ce qui laisse les 30
         * routes d'administration rigoureusement inchangees.
         *
         * Elle ferme au passage un defaut LATENT : `where('id', $value)` sur un
         * texte qui n'est pas un UUID fait lever `SQLSTATE 22P02` a PostgreSQL
         * — un 500, pas un 404 — la ou SQLite l'accepte sans broncher. N'importe
         * quelle URL `{user}` malformee le declenchait, sur n'importe laquelle
         * de ces 36 routes.
         */
        Route::bind('user', function (string $value): User {
            $org = app()->bound('current_organization') ? app('current_organization') : null;

            [$user] = app(UserSlugService::class)->resoudre($value, $org?->id);

            if ($user === null) {
                abort(404);
            }

            return $user;
        });

        View::share('T', config('terms'));

        View::composer('*', function ($view) {
            static $settings;
            if (! isset($settings)) {
                try {
                    $org = app()->bound('current_organization') ? app('current_organization') : null;
                    if (! $org) {
                        $org = $this->resolveOrganizationFromRequest();
                    }
                    if ($org) {
                        $settings = [
                            'currentOrganization' => $org,
                            'brandOrganizationName' => $org->name,
                            'platformName' => $org->platform_name ?: config('app.name'),
                            'platformTagline' => $org->platform_tagline ?: 'Échangez vos talents',
                            'globalColorMode' => $org->global_color_mode ?: 'dark',
                            'brandLogoUrl' => $org->logo_url ?: asset('brand/bouclepro-symbol-64.png'),
                        ];
                    } else {
                        $userOrganizationName = auth()->user()?->organization?->name;
                        $defaultOrg = Organization::where('is_default', true)->first();
                        $settings = [
                            'currentOrganization' => $defaultOrg,
                            'brandOrganizationName' => $userOrganizationName ?: $defaultOrg?->name ?: config('app.name'),
                            'platformName' => $defaultOrg?->platform_name ?: config('app.name'),
                            'platformTagline' => $defaultOrg?->platform_tagline ?: 'Échangez vos talents',
                            'globalColorMode' => $defaultOrg?->global_color_mode ?: 'dark',
                            'brandLogoUrl' => $defaultOrg?->logo_url ?: asset('brand/bouclepro-symbol-64.png'),
                        ];
                    }
                } catch (\Exception) {
                    $settings = [
                        'currentOrganization' => null,
                        'brandOrganizationName' => null,
                        'platformName' => config('app.name'),
                        'platformTagline' => 'Échangez vos talents',
                        'globalColorMode' => 'dark',
                        'brandLogoUrl' => asset('brand/bouclepro-symbol-64.png'),
                    ];
                }
            }
            $view->with($settings);
        });
    }
}
