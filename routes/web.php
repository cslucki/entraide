<?php

use App\Http\Controllers\Admin\AdminAccountCloneController;
use App\Http\Controllers\Admin\AdminAiBenchmarkController;
use App\Http\Controllers\Admin\AdminAiConfigController;
use App\Http\Controllers\Admin\AdminAiConstitutionController;
use App\Http\Controllers\Admin\AdminAiInteractionController;
use App\Http\Controllers\Admin\AdminAiMonetizationController;
use App\Http\Controllers\Admin\AdminAiOrganizationConfigController;
use App\Http\Controllers\Admin\AdminAiOrganizationsController;
use App\Http\Controllers\Admin\AdminAiPromptController;
use App\Http\Controllers\Admin\AdminAiQualityController;
use App\Http\Controllers\Admin\AdminAiReviewQueueController;
use App\Http\Controllers\Admin\AdminAiSupervisionController;
use App\Http\Controllers\Admin\AdminAiTurnController;
use App\Http\Controllers\Admin\AdminAiUsageController;
use App\Http\Controllers\Admin\AdminAssignDataController;
use App\Http\Controllers\Admin\AdminAssignLinksTypeController;
use App\Http\Controllers\Admin\AdminBlogController;
use App\Http\Controllers\Admin\AdminBlogTodoController;
use App\Http\Controllers\Admin\AdminBugReportController;
use App\Http\Controllers\Admin\AdminCategoryController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminCrmController;
use App\Http\Controllers\Admin\AdminCrmOverviewController;
use App\Http\Controllers\Admin\AdminDataIntegrityController;
use App\Http\Controllers\Admin\AdminDossierCleanupController;
use App\Http\Controllers\Admin\AdminDrivesController;
use App\Http\Controllers\Admin\AdminEmailBulkSendingController;
use App\Http\Controllers\Admin\AdminEmailController;
use App\Http\Controllers\Admin\AdminEmailHeadersController;
use App\Http\Controllers\Admin\AdminEmailLogsController;
use App\Http\Controllers\Admin\AdminEmailTemplatesController;
use App\Http\Controllers\Admin\AdminFeedController;
use App\Http\Controllers\Admin\AdminGuestShellController;
use App\Http\Controllers\Admin\AdminIaDesignLabController;
use App\Http\Controllers\Admin\AdminIaUsageByUserController;
use App\Http\Controllers\Admin\AdminImageManualStepController;
use App\Http\Controllers\Admin\AdminLoopController;
use App\Http\Controllers\Admin\AdminLoopEventController;
use App\Http\Controllers\Admin\AdminLoopPermissionController;
use App\Http\Controllers\Admin\AdminLoopPluginController;
use App\Http\Controllers\Admin\AdminLoopTypeController;
use App\Http\Controllers\Admin\AdminMemberAiProfileController;
use App\Http\Controllers\Admin\AdminMessageController;
use App\Http\Controllers\Admin\AdminMyPushDevicesController;
use App\Http\Controllers\Admin\AdminNewsletterController;
use App\Http\Controllers\Admin\AdminNotificationCockpitController;
use App\Http\Controllers\Admin\AdminNotificationController;
use App\Http\Controllers\Admin\AdminNotificationInspectorController;
use App\Http\Controllers\Admin\AdminOrganizationController;
use App\Http\Controllers\Admin\AdminOrganizationRequestController;
use App\Http\Controllers\Admin\AdminOutilsController;
use App\Http\Controllers\Admin\AdminReferralController;
use App\Http\Controllers\Admin\AdminRelancesController;
use App\Http\Controllers\Admin\AdminRoadmapController;
use App\Http\Controllers\Admin\AdminRootDestinationController;
use App\Http\Controllers\Admin\AdminRssImportController;
use App\Http\Controllers\Admin\AdminScenarioManagerController;
use App\Http\Controllers\Admin\AdminScenarioPackController;
use App\Http\Controllers\Admin\AdminScenarioPersonaController;
use App\Http\Controllers\Admin\AdminShortcutController;
use App\Http\Controllers\Admin\AdminSurveyController;
use App\Http\Controllers\Admin\AdminSystemEmailTemplatesController;
use App\Http\Controllers\Admin\AdminSystemNotificationTemplatesController;
use App\Http\Controllers\Admin\AdminTagController;
use App\Http\Controllers\Admin\AdminTestNotificationController;
use App\Http\Controllers\Admin\AdminThemeController;
use App\Http\Controllers\Admin\AdminTranslationController;
use App\Http\Controllers\Admin\AdminUsageReferenceController;
use App\Http\Controllers\Admin\AdminUserBulkCreationController;
use App\Http\Controllers\Admin\AdminWorkshopController;
use App\Http\Controllers\Admin\OrgAcquisitionController;
use App\Http\Controllers\Admin\OrgAdminController;
use App\Http\Controllers\Admin\OrgCrmController;
use App\Http\Controllers\Admin\OrgCrmTemplateController;
use App\Http\Controllers\Admin\OrgEmailBulkSendingController;
use App\Http\Controllers\Admin\OrgEmailLogsController;
use App\Http\Controllers\Admin\OrgNewsletterController;
use App\Http\Controllers\Admin\OrgRelancesController;
use App\Http\Controllers\Admin\OrgWorkshopController;
use App\Http\Controllers\Admin\OrgWorkshopRegistrantsController;
use App\Http\Controllers\Admin\OrgWorkshopSessionController;
use App\Http\Controllers\AgentIaController;
use App\Http\Controllers\AiAgentLoopController;
use App\Http\Controllers\AndroidAssetLinksController;
use App\Http\Controllers\Auth\AccountLinkController;
use App\Http\Controllers\Auth\AccountSwitchController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\LinkedAccountSwitchController;
use App\Http\Controllers\Auth\MyOrganizationsController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BlogAnnotationController;
use App\Http\Controllers\BlogAnnotationReplyController;
use App\Http\Controllers\BlogCoAuthorController;
use App\Http\Controllers\BlogCommentController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BlogDossierApiController;
use App\Http\Controllers\BlogExplorerController;
use App\Http\Controllers\BlogInvitationController;
use App\Http\Controllers\BlogPostFileController;
use App\Http\Controllers\BlogPostLoopController;
use App\Http\Controllers\BlogSnapshotController;
use App\Http\Controllers\BlogTodoController;
use App\Http\Controllers\BugReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DossierAnswerController;
use App\Http\Controllers\DossierArticleController;
use App\Http\Controllers\DossierController;
use App\Http\Controllers\DossierFileController;
use App\Http\Controllers\DossierFileShareController;
use App\Http\Controllers\DossierInsightsController;
use App\Http\Controllers\DossierMemberController;
use App\Http\Controllers\DossierSemanticSearchController;
use App\Http\Controllers\DossierSeriesController;
use App\Http\Controllers\ExplorerController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\GuestShellController;
use App\Http\Controllers\HelpRequestRelayController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvitationPasswordController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoopArticlesController;
use App\Http\Controllers\LoopCatchUpController;
use App\Http\Controllers\LoopController;
use App\Http\Controllers\LoopDossierArticleController;
use App\Http\Controllers\LoopEventAgendaController;
use App\Http\Controllers\LoopInvitationController;
use App\Http\Controllers\LoopPluginController;
use App\Http\Controllers\LoopToolsController;
use App\Http\Controllers\LoopWatchExportController;
use App\Http\Controllers\MemberAiProfileConversationsController;
use App\Http\Controllers\MemberAiProfileInteractionController;
use App\Http\Controllers\MentionController;
use App\Http\Controllers\MessageAttachmentController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MyceliumController;
use App\Http\Controllers\NewsletterSubscriptionController;
use App\Http\Controllers\NotificationCenterController;
use App\Http\Controllers\NotificationDeviceController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\OpenSourceController;
use App\Http\Controllers\OrganizationFlowchartController;
use App\Http\Controllers\OrganizationInvitationController;
use App\Http\Controllers\OrganizationLandingController;
use App\Http\Controllers\OrganizationRequestController;
use App\Http\Controllers\PointController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileExchangesController;
use App\Http\Controllers\PushAvatarController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\AppDeviceController;
use App\Http\Controllers\Admin\AdminAppStatsController;
use App\Http\Controllers\PwaDiagnosticController;
use App\Http\Controllers\PwaManifestController;
use App\Http\Controllers\RelanceSubscriptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SharedDossierFileController;
use App\Http\Controllers\ShareTargetController;
use App\Http\Controllers\ShortcutController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\UserAiUsageController;
use App\Http\Controllers\WorkshopInterestController;
use App\Http\Controllers\WorkshopPageController;
use App\Http\Controllers\WorkshopRegistrationController;
use App\Http\Middleware\EnsureOrganizationAiSocle;
use App\Http\Middleware\OrgAdminMiddleware;
use App\Livewire\Admin\ImageOptimizer;
use App\Livewire\Admin\QueueConsole;
use App\Livewire\Admin\RssArticleFiche;
use App\Livewire\Admin\RssEditorialHistory;
use App\Livewire\Admin\RssSourceArticles;
use App\Livewire\Admin\RssSources;
use App\Livewire\BoundedMemberAgent;
use App\Livewire\CreateFeedPost;
use App\Livewire\EditFeedPost;
use App\Livewire\MyFeedPosts;
use App\Livewire\OrganizationFeed;
use App\Livewire\ViewFeedPost;
use App\Models\MemberAiProfile;
use App\Support\Ai\AiFeature;
use App\Support\Email\RelancesCiblees;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Support\Facades\Route;

// Auth routes (loaded early so they take priority over {community} prefix)
require __DIR__.'/auth.php';

// Public routes
Route::get('/', [HomeController::class, 'index'])->name('home');

// TASK-1349 — la gouvernance IA, publique par conception. Aucune
// authentification : ce sont des principes, pas des donnees d'exploitation.
Route::get('/mycelium', [MyceliumController::class, 'index'])->name('mycelium');
// TASK-1447 — OrganizationShortcut : /s/{code} → 302 vers une destination canonique de l'Organization (Growth V2 §5).
Route::get('/s/{code}', ShortcutController::class)->middleware('throttle:60,1')->where('code', '[a-z0-9\\-]{3,32}')->name('shortcut');
Route::get('/launchpals', fn () => redirect()->to(route('organization.home', ['organization' => 'launchpals'], false), 301))
    ->name('public.launchpals');
// TASK-1941 — meme raccourci pour OFSH : bouclepro.com/ofsh -> /org/ofsh.
Route::get('/ofsh', fn () => redirect()->to(route('organization.home', ['organization' => 'ofsh'], false), 301))
    ->name('public.ofsh');
// TASK-1951 — tutoriel d'installation Android des beta-testeurs : public, hors Organization, non indexe.
Route::view('/tuto', 'tuto.index')->name('public.tuto');
Route::get('/demo', function () {
    $url = config('services.bouclepro_demo.url', 'https://lastprod.com/bouclepro-prototype/');
    $locale = request()->query('lang');

    if (in_array($locale, config('services.bouclepro_demo.supported_locales', []), true)) {
        $url .= (str_contains($url, '?') ? '&' : '?').'lang='.$locale;
    }

    return redirect()->away($url, 302);
})->name('public.demo');
Route::post('/locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');
// TASK-1479 (P0 privacy) — l'annuaire et les echanges sont des surfaces
// INTERNES d'Organization. Mesure faite : elles etaient servies en HTTP 200 a
// un visiteur ANONYME, sur des Organizations privees comprises, avec noms,
// villes, biographies et affiliations. `auth` ferme l'acces anonyme,
// `organization.member` ferme le cross-tenant authentifie — les deux sont
// necessaires, et un sabotage le prouve.
// TASK-1931 C4 — l'avatar de l'auteur dans un Push : charge par le telephone, sans session ; SIGNEE.
Route::get('/push/avatar/{membre}', [PushAvatarController::class, 'show'])->middleware(['signed:relative', 'throttle:120,1'])->whereUuid('membre')->name('push.avatar');
// TASK-1883 — desinscription de la newsletter : lien SIGNE, sans connexion.
Route::get('/newsletter/desinscription/{compte}', [NewsletterSubscriptionController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe');
Route::post('/newsletter/desinscription/{compte}', [NewsletterSubscriptionController::class, 'destroy'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe.confirm');
Route::post('/newsletter/desinscription/{compte}/annuler', [NewsletterSubscriptionController::class, 'resubscribe'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe.undo');
// TASK-1925 R3 — desinscription des relances ciblees, meme circuit (lien SIGNE, sans connexion).
Route::get('/relances/desinscription/{compte}', [RelanceSubscriptionController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe');
Route::post('/relances/desinscription/{compte}', [RelanceSubscriptionController::class, 'destroy'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe.confirm');
Route::post('/relances/desinscription/{compte}/annuler', [RelanceSubscriptionController::class, 'resubscribe'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe.undo');
Route::get('/explorer', [ExplorerController::class, 'index'])->middleware(['auth', 'organization.member'])->name('explorer');
Route::view('/about', 'about')->name('about');

// TASK-1737 — l'ecran d'installation, atteignable DIRECTEMENT.
//
// C'est la destination du bandeau non bloquant, le repli des plateformes qui
// n'ont pas d'invite native (iOS, Firefox), et l'URL que la recette ouvre sur
// un telephone reel.
//
// UN SEUL SEGMENT, et ce n'est pas un detail. `ResolveUrlOrganization`
// interprete `/{slug}/{feature}` comme une route de partenaire et rend 404
// quand le slug n'en designe aucun : `/installer/android` serait un piege. Un
// segment unique traverse la pile sans liage d'Organization — verifie le
// 31/10/2026 — et un invite y arrive sans authentification.
//
// Publique a dessein : on n'oblige personne a se connecter pour apprendre
// comment installer une application.
Route::view('/installer', 'pwa.install')->name('pwa.install');
Route::get('/membres', [HomeController::class, 'members'])->middleware(['auth', 'organization.member'])->name('members.index');
Route::get('/echanges', [HomeController::class, 'exchanges'])->middleware(['auth', 'organization.member'])->name('exchanges.index');
Route::redirect('/partners', '/partenaires');
Route::get('/partenaires', [HomeController::class, 'partners'])->name('partenaires.index');
Route::get('/partenaires/demande', [OrganizationRequestController::class, 'create'])->name('partenaires.request.create');
Route::post('/partenaires/demande', [OrganizationRequestController::class, 'store'])->name('partenaires.request.store');
Route::get('/boucles', [HomeController::class, 'boucles'])->name('boucles.index');

// TASK-1738 — partage d'un lien externe vers une Boucle (Web Share Target).
//
// Trois routes GLOBALES, jamais prefixees par `/org/{organization}` : la
// cible `share_target` du manifest est une URL FIXE — la feuille de partage
// d'Android ne connait aucun slug de tenant. Le tenant est celui de la
// personne connectee, revalide au POST.
//
// `partage.recevoir` est PUBLIQUE, et c'est voulu : derriere `auth`, le
// middleware redirigerait vers la connexion AVANT ce controleur, et les
// parametres du partage seraient perdus. Elle ne fait que LIRE et RANGER en
// session, puis repond 303 vers une URL nue — aucun GET n'ecrit de message
// (CDC 4.6). Les deux routes suivantes exigent une session ; l'intention
// survit a la connexion parce que `regenerate()` CONSERVE le contenu.
//
// PIEGE pour qui ajoutera un sous-chemin ici : `ResolveUrlOrganization`
// lit `/{slug}/{feature}` comme une route de PARTENAIRE des que le second
// segment appartient a `$defaultOrganizationRoutes`. `choisir` et `publier`
// n'y sont pas, donc ces deux routes passent ; `/partage/loops` ou
// `/partage/blog`, en revanche, seraient resolues comme le partenaire
// « partage » et rendraient un 404 incomprehensible.
Route::get('/partage', [ShareTargetController::class, 'receive'])->middleware('throttle:60,1')->name('partage.recevoir');
Route::get('/partage/choisir', [ShareTargetController::class, 'show'])->middleware('auth')->name('partage.choisir');
Route::post('/partage/publier', [ShareTargetController::class, 'publish'])->middleware(['auth', 'throttle:20,1'])->name('partage.publier');
Route::redirect('/boucles/creer', '/partenaires/demande');

// Blog — public (routes fixes avant le wildcard)
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/categorie/{slug}', [BlogController::class, 'byCategory'])->name('blog.category');
Route::get('/blog/tag/{slug}', [BlogController::class, 'byTag'])->name('blog.tag');

// Blog — authentifié (chemins fixes AVANT le wildcard /blog/{slug})
//
// TASK-1693 bug E — `verified` RETIRE, decision produit de Cyril : « il n'y a
// aucune raison de verifier l'email a ce stade. Si on doit le faire ce sera
// lors du processus d'inscription. Mais non pas sur une page X ou Y, cela n'a
// aucun sens. »
//
// Ce que la garde produisait : quelqu'un qui n'avait jamais recu — ou jamais
// vu — son email de confirmation etait renvoye vers `/verify-email` en
// essayant de relire SES PROPRES brouillons. Une page de contenu personnel
// n'est pas le bon endroit pour reclamer une preuve de possession d'adresse.
//
// Ce qui ne change PAS : `auth` reste, donc rien ne s'ouvre a un anonyme. Les
// routes `verification.*` et l'interface `MustVerifyEmail` du modele restent
// en place — l'email de confirmation part toujours a l'inscription, il ne
// BLOQUE simplement plus la lecture et l'ecriture. Les regles METIER qui
// exigent une adresse verifiee pour un engagement (inscription a un atelier,
// `WorkshopRegistrationService:158`) sont intouchees : ce sont des gestes, pas
// des pages.
Route::middleware('auth')->group(function () {
    Route::get('/blog/rediger/nouveau', [BlogController::class, 'create'])->middleware('profile.complete')->name('blog.create');
    Route::get('/blog/mes-articles', [BlogController::class, 'myPosts'])->name('blog.my-posts');
    Route::post('/blog', [BlogController::class, 'store'])->middleware('profile.complete')->name('blog.store');
    Route::get('/blog/rediger/{post:slug}/modifier', [BlogController::class, 'edit'])->name('blog.edit');
    Route::put('/blog/{post:slug}', [BlogController::class, 'update'])->name('blog.update');
    Route::patch('/blog/{post:slug}/publier', [BlogController::class, 'publish'])->name('blog.publish');
    Route::delete('/blog/{post:slug}', [BlogController::class, 'destroy'])->name('blog.destroy');
    Route::post('/blog/{post:slug}/commentaires', [BlogCommentController::class, 'store'])->name('blog.comment.store');
    Route::delete('/commentaires/{comment}', [BlogCommentController::class, 'destroy'])->name('blog.comment.destroy');

    // TASK-1942 C6 — le point d'accès unique des menus de mention (contexte chiffré).
    // UN seul segment : `/x/membres` serait lu comme « slug partenaire + fonctionnalité »
    // par `ResolveUrlOrganization` (404).
    Route::post('/mentions-membres', MentionController::class)->middleware('throttle:120,1')->name('mentions.membres');

    // Blog editor AJAX endpoints
    Route::post('/blog/upload-image', [BlogController::class, 'uploadImage'])->name('blog.upload-image');
    // TASK-1907 — depot d'un fichier PRIVE d'article (PDF, audio).
    Route::post('/blog/fichiers', [BlogPostFileController::class, 'store'])->middleware('throttle:10,1')->name('blog.files.store');
    Route::post('/blog/ai-generate', [BlogController::class, 'aiGenerate'])->name('blog.ai-generate');
    Route::post('/blog/ai-correct', [BlogController::class, 'aiCorrect'])->name('blog.ai-correct');
    Route::post('/blog/ai-method-selection', [BlogController::class, 'aiMethodSelection'])->name('blog.ai-method-selection');
    Route::post('/blog/ai-remaining', [BlogController::class, 'aiRemaining'])->name('blog.ai-remaining');
    Route::post('/blog/creer-brouillon', [BlogController::class, 'createDraft'])->middleware('profile.complete')->name('blog.create-draft');

    // Blog annotation endpoints (root)
    Route::get('/blog/{post:slug}/annotations', [BlogAnnotationController::class, 'index'])->name('blog.annotations.index');
    Route::post('/blog/{post:slug}/annotations', [BlogAnnotationController::class, 'store'])->name('blog.annotations.store');
    Route::put('/blog/{post:slug}/annotations/{annotation}', [BlogAnnotationController::class, 'update'])->name('blog.annotations.update');
    Route::delete('/blog/{post:slug}/annotations/{annotation}', [BlogAnnotationController::class, 'destroy'])->name('blog.annotations.destroy');
    Route::patch('/blog/{post:slug}/annotations/{annotation}/resolve', [BlogAnnotationController::class, 'resolve'])->name('blog.annotations.resolve');

    // Blog annotation reply endpoints (root)
    Route::get('/blog/{post:slug}/annotations/{annotation}/replies', [BlogAnnotationReplyController::class, 'index'])->name('blog.annotations.replies.index');
    Route::post('/blog/{post:slug}/annotations/{annotation}/replies', [BlogAnnotationReplyController::class, 'store'])->name('blog.annotations.replies.store');
    Route::put('/blog/{post:slug}/annotations/{annotation}/replies/{reply}', [BlogAnnotationReplyController::class, 'update'])->name('blog.annotations.replies.update');
    Route::delete('/blog/{post:slug}/annotations/{annotation}/replies/{reply}', [BlogAnnotationReplyController::class, 'destroy'])->name('blog.annotations.replies.destroy');

    Route::put('/blog/{post:slug}/content', [BlogController::class, 'saveContent'])->name('blog.save-content');

    // Blog snapshot endpoints
    Route::post('/blog/{post:slug}/snapshots', [BlogSnapshotController::class, 'store'])->name('blog.snapshots.store');
    Route::get('/blog/{post:slug}/snapshots', [BlogSnapshotController::class, 'index'])->name('blog.snapshots.index');
    Route::post('/blog/{post:slug}/snapshots/{snapshot}/restore', [BlogSnapshotController::class, 'restore'])->name('blog.snapshots.restore');

    // Blog loop endpoints
    Route::post('/blog/{post:slug}/loops', [BlogPostLoopController::class, 'store'])->name('blog.loops.store');
    Route::delete('/blog/{post:slug}/loops/{loop}', [BlogPostLoopController::class, 'destroy'])->name('blog.loops.destroy');
    Route::get('/blog/{post:slug}/loop-messages', [BlogPostLoopController::class, 'messages'])->name('blog.loops.messages');
    Route::post('/blog/{post:slug}/loops/{loop}/messages', [BlogPostLoopController::class, 'storeMessage'])->name('blog.loops.messages.store');

    // Blog co-author endpoints
    Route::get('/blog/{post:slug}/co-authors', [BlogCoAuthorController::class, 'index'])->name('blog.co-authors.index');
    Route::post('/blog/{post:slug}/co-authors', [BlogCoAuthorController::class, 'store'])->name('blog.co-authors.store');
    Route::delete('/blog/{post:slug}/co-authors/{user}', [BlogCoAuthorController::class, 'destroy'])->name('blog.co-authors.destroy');
    Route::get('/blog/{post:slug}/co-authors/search', [BlogCoAuthorController::class, 'search'])->name('blog.co-authors.search');

    // Blog todo endpoints
    Route::get('/blog/{post:slug}/todos', [BlogTodoController::class, 'index'])->name('blog.todos.index');
    Route::post('/blog/{post:slug}/todos', [BlogTodoController::class, 'store'])->name('blog.todos.store');
    Route::put('/blog/{post:slug}/todos/{todo}', [BlogTodoController::class, 'update'])->name('blog.todos.update');
    Route::delete('/blog/{post:slug}/todos/{todo}', [BlogTodoController::class, 'destroy'])->name('blog.todos.destroy');
    Route::post('/blog/{post:slug}/todos/{todo}/threads', [BlogTodoController::class, 'threadStore'])->name('blog.todos.threads.store');
    Route::delete('/blog/{post:slug}/todos/{todo}/threads/{thread}', [BlogTodoController::class, 'threadDestroy'])->name('blog.todos.threads.destroy');

    // Blog Explorer endpoints
    Route::post('/blog/{post:slug}/explorer/chat', [BlogExplorerController::class, 'chat'])->name('blog.explorer.chat');
    Route::post('/blog/{post:slug}/explorer/note', [BlogExplorerController::class, 'generateNote'])->name('blog.explorer.note.generate');
    // TASK-1256 : feedback humain sur une reponse Explorer (Utile / A ameliorer)
    Route::post('/blog/{post:slug}/explorer/feedback', [BlogExplorerController::class, 'storeFeedback'])->name('blog.explorer.feedback.store');
    Route::get('/blog/{post:slug}/explorer/notes', [BlogExplorerController::class, 'indexNotes'])->name('blog.explorer.notes.index');
    Route::post('/blog/{post:slug}/explorer/notes', [BlogExplorerController::class, 'storeNote'])->name('blog.explorer.notes.store');
    Route::put('/blog/{post:slug}/explorer/notes/{note}', [BlogExplorerController::class, 'updateNote'])->name('blog.explorer.notes.update');
    Route::delete('/blog/{post:slug}/explorer/notes/{note}', [BlogExplorerController::class, 'destroyNote'])->name('blog.explorer.notes.destroy');

    // Blog plan endpoint
    Route::patch('/blog/{post:slug}/plan', [BlogController::class, 'updatePlan'])->name('blog.plan.update');

    // Blog dossier classification endpoints
    // TASK-1629 : `blog.dossiers.store` (creation rapide depuis la carte
    // Dossier de l'editeur) supprimee — classer un article reste possible,
    // fabriquer le dossier ne l'est plus.
    Route::get('/blog/dossiers', [BlogDossierApiController::class, 'listDossiers'])->name('blog.dossiers.index');
    Route::get('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'currentDossier'])->name('blog.dossier.current');
    Route::post('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'attach'])->name('blog.dossier.attach');
    Route::delete('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'detach'])->name('blog.dossier.detach');

    // Blog invitation endpoints
    Route::get('/blog/{post:slug}/invitations', [BlogInvitationController::class, 'index'])->name('blog.invite.index');
    Route::post('/blog/{post:slug}/invite', [BlogInvitationController::class, 'store'])->name('blog.invite.store')->middleware('throttle:10,1');
});

// Blog — wildcard slug EN DERNIER
// TASK-1907 — lecture d'un fichier prive d'article : memes droits que l'article.
Route::get('/blog/fichiers/{file}', [BlogPostFileController::class, 'show'])->name('blog.files.show')->whereUuid('file');
Route::get('/blog/{post:slug}', [BlogController::class, 'show'])->name('blog.show');

// Blog invitation public routes (no auth required)
Route::get('/blog-invitations/{token}', [BlogInvitationController::class, 'show'])->name('blog.invite.show');
Route::post('/blog-invitations/{token}/accept', [BlogInvitationController::class, 'accept'])->name('blog.invite.accept');
// POST, not a link: it parks the token in the session before handing over to
// login or registration, where the acceptance actually happens (TASK-1078).
Route::post('/blog-invitations/{token}/prepare', [BlogInvitationController::class, 'prepare'])->middleware('throttle:20,1')->name('blog.invite.prepare');

// Loop invitation public routes (no auth required). The GET is strictly
// read-only; `prepare` is a POST because it writes the token to the session
// before handing over to login or registration, where the acceptance actually
// happens. Accepting never rides on a GET.
Route::get('/loop-invitations/{token}', [LoopInvitationController::class, 'show'])->name('loop-invitations.show');
Route::post('/loop-invitations/{token}/prepare', [LoopInvitationController::class, 'prepare'])->middleware('throttle:20,1')->name('loop-invitations.prepare');

// TASK-1659 — flat and public, same shape as loop-invitations above: the
// token is already globally unique and the landing page needs no auth. GET
// is read-only; accept() is the only route that mutates (creates the
// account, verifies the e-mail, logs in).
Route::get('/organization-invitations/{token}', [OrganizationInvitationController::class, 'show'])->name('organization-invitations.show');
Route::post('/organization-invitations/{token}/accept', [OrganizationInvitationController::class, 'accept'])->middleware('throttle:10,1')->name('organization-invitations.accept');

// TASK-1659 — deuxieme etape : le compte vient d'etre cree et connecte, la
// personne pose son mot de passe avant d'atteindre son Organization.
// EnsureInvitationPasswordIsSet (groupe web) y renvoie tant que c'est du.
Route::middleware('auth')->group(function () {
    Route::get('/invitation/mot-de-passe', [InvitationPasswordController::class, 'create'])->name('invitation.password.create');
    Route::post('/invitation/mot-de-passe', [InvitationPasswordController::class, 'store'])->name('invitation.password.store');
});

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
// TASK-1805 — le manifest PWA, desormais SERVI par Laravel (et non plus un
// fichier statique de `public/`) pour que `name`/`short_name` varient par
// environnement. Voir `PwaManifestController` pour le pourquoi complet.
Route::get('/site.webmanifest', PwaManifestController::class)->name('pwa.manifest');
// TASK-1895 — Digital Asset Links de l'application Android (TWA). HORS du
// groupe `web` : le verificateur Google exige un 200 direct, sans redirection,
// et n'a que faire d'une session. Voir `AndroidAssetLinksController`.
Route::get('/.well-known/assetlinks.json', AndroidAssetLinksController::class)
    ->withoutMiddleware('web')
    ->name('android.assetlinks');
// TASK-1488 (P0 privacy) — /search etait un CONTOURNEMENT vivant du correctif
// deja merge par TASK-1479. Mesure : un anonyme obtenait 200 avec le nom
// complet, la ville et la note de membres d'une Organization privee — les
// memes champs pour lesquels /membres a ete ferme —, plus les titres des
// Services et des Demandes, et des liens vers des fiches de profil desormais
// fermees. Plus grave que les fiches : aucun UUID n'est necessaire, la donnee
// est DECOUVRABLE par simple mot-cle.
Route::get('/search', [SearchController::class, 'index'])->middleware(['auth', 'organization.member'])->name('search');
Route::view('/aide', 'help')->name('help');
Route::view('/mentions-legales', 'mentions-legales')->name('mentions-legales');
// TASK-1898 / TASK-1903 — URL publiques declarees a Google Play (politique de
// confidentialite, suppression de compte, normes Securite des enfants). Depuis
// TASK-1903, elles servent le CENTRE INSTITUTIONNEL unique (`mentions-legales`)
// en « mode cible » : 200 direct, rubrique visee en premier et en <h1>.
// Aucune redirection : un fragment `#…` n'atteint jamais le serveur ni le robot.
Route::view('/confidentialite', 'mentions-legales', ['focus' => 'confidentialite'])->name('confidentialite');
Route::view('/suppression-de-compte', 'mentions-legales', ['focus' => 'suppression-compte'])->name('suppression-de-compte');
Route::view('/securite-enfants', 'mentions-legales', ['focus' => 'securite-enfants'])->name('securite-enfants');
// TASK-1904 — « Signalement » : page CONFIDENTIELLE (invite = invitation a se
// connecter, aucune liste ; membre = ses seuls signalements). L'ancienne adresse
// `/bugs` redirige, sans jamais rendre de liste.
Route::get('/report', [BugReportController::class, 'index'])->name('bug-reports.index');
Route::permanentRedirect('/bugs', '/report')->name('bug-reports.legacy');

// TASK-1612 — Open Source Explorer.
//
// `/open-source/repository` sert l'instantane du depot public ; il est
// throttle parce qu'il est anonyme et qu'un cache froid lui coute une salve
// de 14 appels sortants. `/open-source/github` est la SORTIE : elle existe
// pour que l'URL du depot n'apparaisse jamais dans un `href` — ni dans le
// HTML, ni au survol. Les deux sont publiques : le drawer vit dans le pied
// de page, visible d'un visiteur anonyme.
Route::get('/open-source', [OpenSourceController::class, 'page'])->name('open-source.page');
Route::get('/open-source/repository', [OpenSourceController::class, 'repository'])
    ->middleware('throttle:30,1')
    ->name('open-source.repository');
Route::get('/open-source/github', [OpenSourceController::class, 'github'])->name('open-source.github');

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/requests', [DashboardController::class, 'requests'])->name('dashboard.requests');
    Route::get('/dashboard/requests/{serviceRequest}', [DashboardController::class, 'requestDetail'])->name('dashboard.requests.detail');
    Route::get('/dashboard/services', [DashboardController::class, 'services'])->name('dashboard.services');
    Route::get('/dashboard/services/{service}', [DashboardController::class, 'serviceDetail'])->name('dashboard.services.detail');
    Route::get('/flux', OrganizationFeed::class)->name('flux');
    Route::get('/flux/creer', CreateFeedPost::class)->middleware('profile.complete')->name('flux.create');
    Route::get('/flux/mes-annonces', MyFeedPosts::class)->name('flux.my');
    Route::get('/flux/modifier/{feedPost}', EditFeedPost::class)->name('flux.edit');
    Route::get('/flux/{feedPost}', ViewFeedPost::class)->name('flux.show')->whereUuid('feedPost');

    // Services
    Route::middleware('profile.complete')->group(function () {
        Route::get('/services/create', [ServiceController::class, 'create'])->name('services.create');
        Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
        Route::post('/services/ai-formulate', [ServiceController::class, 'formulate'])->name('services.ai-formulate');
        // TASK-1773 — l'ecran de confirmation. Une page en GET, et non un
        // simple message flash : elle survit au rafraichissement sans rien
        // recreer, et c'est la condition posee par la demande.
        Route::get('/services/{service}/publiee', [ServiceController::class, 'created'])->name('services.created')->whereUuid('service');
    });
    Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->name('services.edit');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
    Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->name('services.destroy');
    // TASK-1935 P25 — desactiver / reactiver sa proposition (active <-> paused).
    Route::patch('/services/{service}/statut', [ServiceController::class, 'changerStatut'])->name('services.status');

    // Requests (demandes)
    Route::middleware('profile.complete')->group(function () {
        Route::get('/requests/create', [RequestController::class, 'create'])->name('requests.create');
        Route::post('/requests', [RequestController::class, 'store'])->name('requests.store');
        Route::post('/requests/ai-formulate', [RequestController::class, 'formulate'])->name('requests.ai-formulate');
    });
    Route::get('/requests/{request}/edit', [RequestController::class, 'edit'])->name('requests.edit');
    Route::put('/requests/{request}', [RequestController::class, 'update'])->name('requests.update');
    Route::delete('/requests/{request}', [RequestController::class, 'destroy'])->name('requests.destroy');

    // Transactions
    Route::get('/transactions/export', [TransactionController::class, 'exportCsv'])->name('transactions.export');
    Route::post('/transactions', [TransactionController::class, 'store'])->middleware('throttle:10,1')->name('transactions.store');
    Route::patch('/transactions/{transaction}/approve', [TransactionController::class, 'approve'])->name('transactions.approve');
    Route::patch('/transactions/{transaction}/refuse', [TransactionController::class, 'refuse'])->name('transactions.refuse');
    Route::patch('/transactions/{transaction}/resume', [TransactionController::class, 'resume'])->name('transactions.resume');
    Route::patch('/transactions/{transaction}/adjust', [TransactionController::class, 'adjust'])->name('transactions.adjust');
    Route::patch('/transactions/{transaction}/cancel', [TransactionController::class, 'cancel'])->name('transactions.cancel');
    Route::patch('/transactions/{transaction}/complete', [TransactionController::class, 'complete'])->name('transactions.complete');
    Route::patch('/transactions/{transaction}/confirm', [TransactionController::class, 'confirm'])->name('transactions.confirm');
    Route::patch('/transactions/{transaction}/contest', [TransactionController::class, 'contest'])->name('transactions.contest');

    // Reviews — TASK-1809 §2 : UNE seule route, `store` recoit rating et
    // commentaire dans la meme requete. `skip`/`defer`/`comment`/
    // `comment.skip` (ecrans separes, « Plus tard », renoncement explicite)
    // sont retirees avec le parcours visible qui les appelait.
    // TASK-1856 — limiteur NOMME dedie (`throttle:reviews`, AppServiceProvider),
    // isole du compteur brut `5,1` partage par sept autres routes. Meme
    // limite (5/60s par utilisateur).
    Route::post('/transactions/{transaction}/review', [ReviewController::class, 'store'])->middleware('throttle:reviews')->name('reviews.store');
    // TASK-1809 (correctif Cyril) — partage dans le Flux desormais
    // AUTOMATIQUE a l'evaluation, route `share-in-feed` retiree.

    // Messages
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/with/{user}', [MessageController::class, 'showWithUser'])->name('messages.with');
    // TASK-1847 — meme motif que `notifications.unread-count` (TASK-1843) :
    // segment STATIQUE, DOIT etre declare avant `/messages/{transaction}`,
    // sinon « unread-count » serait capture comme un identifiant d'echange.
    Route::get('/messages/unread-count', [MessageController::class, 'unreadCount'])->middleware('throttle:60,1')->name('messages.unread-count');
    // TASK-1704 — la piece jointe d'une conversation. Elle DOIT etre declaree
    // avant `/messages/{transaction}`, sinon « pieces » serait capture comme
    // un identifiant d'echange.
    Route::get('/messages/{transaction}/pieces/{message}', [MessageAttachmentController::class, 'download'])->name('messages.attachments.download');
    Route::get('/messages/{transaction}/pieces/{message}/apercu', [MessageAttachmentController::class, 'preview'])->name('messages.attachments.preview');
    Route::get('/messages/{transaction}', [MessageController::class, 'show'])->name('messages.show');

    // Points history
    Route::get('/points', [PointController::class, 'index'])->name('points.index');
    Route::post('/points/invitation', [PointController::class, 'sendInvitation'])->middleware('throttle:10,1')->name('points.invitation.send');
    Route::get('/invitations', [InvitationController::class, 'index'])->name('invitations.index');

    // Favorites
    Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
    Route::post('/favorites/{service}/toggle', [FavoriteController::class, 'toggle'])->middleware('throttle:30,1')->name('favorites.toggle');

    // TASK-1373 — Centre de notifications. La route RACINE doit exister meme
    // quand une version org-scopee est disponible : le helper d'URL du rail
    // retombe sur `route('notifications.index')` des qu'il n'y a pas de slug, et
    // une route absente y leverait une RouteNotFoundException sur TOUTE page.
    // Regime `auth` seul, comme Favoris, Points et Invitations.
    Route::get('/notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationCenterController::class, 'readAll'])->middleware('throttle:30,1')->name('notifications.read-all');
    Route::get('/notifications/preferences', [NotificationPreferenceController::class, 'edit'])->name('notifications.preferences.edit');
    Route::post('/notifications/preferences', [NotificationPreferenceController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.update');
    // TASK-1883 — case « Newsletter hebdomadaire » des preferences.
    Route::post('/notifications/preferences/newsletter', [NewsletterSubscriptionController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.newsletter.update');
    // TASK-1925 R3 — case « Relances » des preferences.
    Route::post('/notifications/preferences/relances', [RelanceSubscriptionController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.reminders.update');
    // TASK-1950 C11 — redemander les emails meme avec l'appli active.
    Route::post('/notifications/preferences/appli', [AppDeviceController::class, 'updatePreference'])->middleware('throttle:30,1')->name('notifications.preferences.appli.update');
    Route::post('/notifications/preferences/loops', [NotificationPreferenceController::class, 'updateLoopPreferences'])->middleware('throttle:30,1')->name('notifications.preferences.loops.update');
    // TASK-1877 — « Notifications sur cet appareil », sur sa PROPRE page.
    // Declarees AVANT les routes `{notification}` par precaution d'ordre.
    // Le test Web Push reel est borne a 3 essais par minute : chaque essai
    // sort vers le fournisseur Push, et rien ne justifie davantage.
    Route::get('/notifications/appareil', [NotificationDeviceController::class, 'edit'])->name('notifications.device.edit');
    Route::post('/notifications/appareil/test', [NotificationDeviceController::class, 'test'])->middleware('throttle:3,1')->name('notifications.device.test');
    // TASK-1878 — console de diagnostic PWA (lecture seule, aucune ecriture).
    Route::get('/diagnostic-pwa', [PwaDiagnosticController::class, 'show'])->name('pwa.diagnostic');
    Route::get('/diagnostic-pwa/verification-partage', [PwaDiagnosticController::class, 'verificationPartage'])->middleware('throttle:20,1')->name('pwa.diagnostic.partage');
    Route::post('/notifications/{notification}/read', [NotificationCenterController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
    Route::post('/notifications/{notification}/unread', [NotificationCenterController::class, 'markUnread'])->middleware('throttle:60,1')->name('notifications.unread');
    Route::post('/notifications/{notification}/open', [NotificationCenterController::class, 'open'])->middleware('throttle:60,1')->name('notifications.open');

    // TASK-1843 — source de verite HTTP du badge temps reel. Appelee par
    // `notifications-badge-realtime.js` a chaque evenement Reverb recu,
    // JAMAIS lue depuis le payload WebSocket (qui ne porte aucun compte,
    // voir `MemberNotificationCreated`). Chemin UNIQUE (pas de duplicate
    // org-slug) : un `fetch()` JS cible un chemin absolu, pas une route
    // nommee, et `NotificationCenterController::acteur()` resout deja
    // l'Organization du MEMBRE avant celle par defaut de la plateforme,
    // quel que soit le prefixe de la page qui l'appelle.
    Route::get('/notifications/unread-count', [NotificationCenterController::class, 'unreadCount'])->middleware('throttle:60,1')->name('notifications.unread-count');

    // TASK-1739 — abonnements Web Push, un par APPAREIL.
    //
    // Regime `auth` seul, comme Favoris, Points et les preferences de
    // notification juste au-dessus : un abonnement est une donnee de PERSONNE,
    // pas de tenant. La table ne porte d'ailleurs aucun `organization_id`.
    //
    // Elles rendent du JSON : seul le navigateur connait l'`endpoint` que le
    // fournisseur Push lui a remis, donc c'est un geste cote client qui les
    // appelle, jamais une navigation.
    //
    // `subscribe` est appele AUSSI pour reconfirmer un abonnement existant —
    // `pushsubscriptionchange` n'etant pas pris en charge partout, le client
    // reconcilie a la connexion et a chaque reouverture (CDC 5.4). D'ou un
    // throttle large : c'est une operation idempotente et frequente.
    Route::get('/notifications/push', [PushSubscriptionController::class, 'show'])->name('notifications.push.show');
    Route::post('/notifications/push', [PushSubscriptionController::class, 'store'])->middleware('throttle:60,1')->name('notifications.push.store');
    Route::delete('/notifications/push', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:60,1')->name('notifications.push.destroy');

    // TASK-1950 correctif 11 — « cet appareil sert en appli » (appli Google
    // Play ou site installe). Chemin UNIQUE, comme `unread-count` : un
    // `fetch()` JS vise un chemin absolu.
    Route::post('/appli/signal', [AppDeviceController::class, 'store'])->middleware('throttle:20,1')->name('appli.signal');

    // Reports
    Route::post('/reports/service/{service}', [ReportController::class, 'storeService'])->middleware('throttle:5,1')->name('reports.service');
    Route::post('/reports/request/{serviceRequest}', [ReportController::class, 'storeRequest'])->middleware('throttle:5,1')->name('reports.request');
    Route::post('/reports/user/{user}', [ReportController::class, 'storeUser'])->middleware('throttle:5,1')->name('reports.user');
    Route::post('/report', [BugReportController::class, 'store'])->middleware('throttle:5,1')->name('bug-reports.store');

    // TASK-1730 (A5a) — passer a SON autre compte, dans une autre Organization.
    //
    // Routes GLOBALES et non prefixees par `/org/{organization}`, delibere :
    // le geste consiste precisement a QUITTER le tenant courant. Les declarer
    // sous un prefixe de tenant aurait fait dependre la sortie de l'endroit
    // d'ou l'on part.
    //
    // Elles vivent dans le groupe `auth`, donc sous les gardes habituelles du
    // groupe `web` : un compte non verifie ou en attente d'approbation ne les
    // atteint pas. C'est une limite ASSUMEE et documentee dans la fiche —
    // se deconnecter puis se reconnecter reste ouvert a ces comptes, `logout`
    // etant explicitement autorise par les deux gardes.
    Route::get('/switch-account', [AccountSwitchController::class, 'create'])->name('account.switch');
    Route::post('/switch-account', [AccountSwitchController::class, 'store'])->name('account.switch.store');

    // TASK-1731 (A5b) — liens explicites entre comptes, et bascule par lien.
    //
    // Memes routes GLOBALES que la bascule de A5a, et pour la meme raison : le
    // geste traverse les tenants, il ne peut pas vivre sous le prefixe de l'un
    // d'eux.
    Route::get('/linked-accounts', [AccountLinkController::class, 'index'])->name('account.links');
    Route::post('/linked-accounts', [AccountLinkController::class, 'store'])->name('account.links.store');
    Route::delete('/linked-accounts/{accountLink}', [AccountLinkController::class, 'destroy'])->name('account.links.destroy');
    Route::post('/linked-accounts/{accountLink}/switch', [LinkedAccountSwitchController::class, 'store'])->name('account.links.switch');

    // TASK-1734 — « Mes organisations » : bascule en un clic par lien, et
    // premiere association par la preuve de la boite.
    //
    // Routes GLOBALES comme celles de A5a/A5b, memes raisons. Le parametre
    // s'appelle `org` et PAS `organization`, et ce n'est pas un gout : le
    // middleware global `ResolveOrganization` resout tout parametre de route
    // nomme `organization` comme LE tenant courant — 404 si le slug est
    // inconnu, et contexte de tenant pointe sur la CIBLE sinon. Ici le slug
    // est une simple donnee d'entree : la resolution passe par le panneau de
    // la personne (`SiblingAccountsPanel`), jamais par une recherche
    // generale — un slug etranger rend le meme refus qu'un slug inexistant.
    // Le GET de confirmation ne consomme pas le jeton (scanners de boite) ;
    // seul le POST du bouton consomme.
    Route::post('/my-organizations/{org}/switch', [MyOrganizationsController::class, 'store'])->name('my-organizations.switch');
    Route::get('/my-organizations/sent', [MyOrganizationsController::class, 'sent'])->name('my-organizations.sent');
    Route::get('/my-organizations/confirm/{token}', [MyOrganizationsController::class, 'confirm'])
        ->where('token', '[0-9a-f]{64}')->name('my-organizations.confirm');
    Route::post('/my-organizations/confirm/{token}', [MyOrganizationsController::class, 'finalize'])
        ->where('token', '[0-9a-f]{64}')->name('my-organizations.confirm.store');

    // Profile
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    // TASK-1824 — « Securite du compte » : mot de passe, acces/comptes lies,
    // fermeture. Jumelle de `profile.edit`, meme forme nue + prefixee par
    // l'Organization (voir plus bas), pour les memes raisons.
    Route::get('/profile/secu', [ProfileController::class, 'security'])->name('profile.security');
    // TASK-1223 : « Mes usages IA » — transparence du ledger canonique,
    // scope strict user courant + Organization courante.
    Route::get('/profile/ai-usage', [UserAiUsageController::class, 'index'])->name('profile.ai-usage');
    // TASK-1229 : « Voir les offres » — page d'information (aucun paiement).
    Route::get('/profile/ai-usage/offers', [UserAiUsageController::class, 'offers'])->name('profile.ai-offers');
    // TASK-1910 C3 — Precognition : le navigateur fait verifier les regles AVANT l'envoi.
    Route::put('/profile', [ProfileController::class, 'update'])->middleware(HandlePrecognitiveRequests::class)->name('profile.update');
    // TASK-1749 — changer sa photo sans traverser le formulaire complet.
    // Declaree ici ET dans la forme prefixee par l'Organization, comme ses
    // voisines : la fenetre s'ouvre depuis le profil public, qui existe sous
    // les deux formes.
    Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
    Route::patch('/profile/availability', [ProfileController::class, 'toggleAvailability'])->name('profile.availability');
    // TASK-1716 — `profile.destroy` a DISPARU, ici et dans la forme prefixee
    // par l'Organization. Elle appelait `$user->delete()` nu, ce qui levait un
    // 500 pour TOUT compte inscrit (FK RESTRICT sur `point_ledger` depuis
    // TASK-1635). La fermeture volontaire la remplace : `account.close`, route
    // GLOBALE et unique, declaree dans `routes/auth.php` — l'action n'a aucune
    // raison d'etre scopee par Organization, on ne ferme pas un compte « dans
    // une Organization », on le ferme.

    // Member AI Profile wizard
    Route::middleware('ai-profiles.enabled')->group(function () {
        Route::get('/agent-ia', [AgentIaController::class, 'index'])->name('agent-ia.index');
        Route::get('/agent-ia/edit', [AgentIaController::class, 'wizard'])->name('agent-ia.wizard');
        Route::get('/agent-ia/setup', [AgentIaController::class, 'setup'])->name('agent-ia.setup');
        Route::get('/agent-ia/test', [AgentIaController::class, 'test'])->name('agent-ia.test');
        Route::get('/agent-ia/echanges', [MemberAiProfileInteractionController::class, 'index'])->name('agent-ia.interactions');
        Route::get('/agent-ia/echanges/conversations', [MemberAiProfileConversationsController::class, 'index'])->name('agent-ia.conversations');
        Route::get('/agent-ia/echanges/conversations/{conversation}', [MemberAiProfileConversationsController::class, 'show'])->name('agent-ia.conversations.show');

        Route::delete('/agent-ia/profile', function () {
            MemberAiProfile::where('user_id', auth()->id())->delete();

            return response()->json(['ok' => true]);
        })->name('agent-ia.profile.reset');

        // Bounded member AI agent
        Route::get('/agent-ia/member/{user}', BoundedMemberAgent::class)
            ->name('agent-ia.member.presentation');
    });

    // Loops
    Route::middleware('loops.enabled')->group(function () {
        // `no_store` (TASK-1277) : le catalogue porte l'etat des demandes
        // d'adhesion (« Demande en attente »). Servi `no-cache`, le bouton
        // Precedent du navigateur rejoue la reponse en cache sans la revalider
        // et affiche une carte perimee ; `no-store` force la requete.
        Route::get('/loops', [LoopController::class, 'index'])->middleware('cache.headers:no_store')->name('loops.index');
        // TASK-1801 correctif 05 — avant `/loops/{loop}` : un segment litteral
        // ne doit jamais tomber derriere la capture d'un identifiant de Boucle.
        Route::get('/loops/derniers-messages', [LoopController::class, 'latestMessages'])->name('loops.latest-messages');
        // TASK-1885 C9 — recherche dans mes Boucles ; segment litteral avant `{loop}`.
        Route::get('/loops/recherche', [LoopController::class, 'search'])->middleware('throttle:60,1')->name('loops.search');
        Route::get('/loops/create', [LoopController::class, 'create'])->name('loops.create');
        // TASK-1827 — meme garde-fou qu'au-dessus : un segment litteral avant
        // le wildcard `{loop}`.
        Route::get('/loops/articles', [LoopArticlesController::class, 'index'])->name('loops.articles');
        Route::post('/loops', [LoopController::class, 'store'])->middleware('throttle:5,1')->name('loops.store');
        Route::get('/loops/{loop}', [LoopController::class, 'show'])->name('loops.show');
        // TASK-1865 — apercu d'une Boucle (fragment HTML) pour le tiroir de la
        // grille et les volets de la liste. `no_store` : il porte l'etat
        // d'adhesion, comme le catalogue (TASK-1277).
        Route::get('/loops/{loop}/apercu', [LoopController::class, 'preview'])->middleware('cache.headers:no_store')->name('loops.preview');
        // L'agenda de l'Organization : il agrege ce qui a ete organise dans les
        // Boucles. Declare avant /loops/{loop} n'est pas necessaire — le segment
        // differe — mais reste groupe avec elles.
        //
        // TASK-1656 — il n'est plus en LECTURE SEULE : repondre a une invitation
        // s'y fait. Organiser reste dans la Boucle ; repondre n'est pas
        // organiser, et `LoopEventService::canRespondTo()` autorisait deja tout
        // membre actif de l'Organization a repondre a un evenement remonte,
        // sans appartenance a la Boucle. Aucune interface ne l'offrait : c'est
        // la dette `ORG_WIDE_EVENT_HAS_NO_RSVP_SURFACE_FOR_NON_MEMBERS` de T1655.
        Route::get('/agenda', [LoopEventAgendaController::class, 'index'])->name('events.agenda');
        // TASK-1706 — organiser depuis l'agenda. Declare AVANT la route de
        // reponse : « nouveau » ne doit pas etre lu comme un identifiant.
        Route::get('/agenda/nouveau', [LoopEventAgendaController::class, 'create'])->name('events.agenda.create');
        Route::post('/agenda', [LoopEventAgendaController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('events.agenda.store');
        Route::post('/agenda/{event}/repondre', [LoopEventAgendaController::class, 'respond'])
            ->whereUuid('event')
            ->name('events.agenda.respond');
        Route::get('/loops/{loop}/edit', [LoopController::class, 'edit'])->name('loops.edit');
        Route::put('/loops/{loop}', [LoopController::class, 'update'])->name('loops.update');
        Route::post('/loops/{loop}/join', [LoopController::class, 'join'])->middleware('profile.complete')->name('loops.join');
        Route::post('/loops/{loop}/leave', [LoopController::class, 'leave'])->name('loops.leave');
        // Archivage par le proprietaire (TASK-1086). Distinct de loops.update :
        // celle-ci refuse une Boucle archivee, ce qui rendrait la reactivation
        // inaccessible a la seule personne censee pouvoir la demander.
        Route::post('/loops/{loop}/archive', [LoopController::class, 'archive'])->name('loops.archive');
        Route::post('/loops/{loop}/reactivate', [LoopController::class, 'reactivate'])->name('loops.reactivate');
        Route::post('/loops/{loop}/join-requests', [LoopController::class, 'storeJoinRequest'])->middleware(['throttle:5,1', 'profile.complete'])->name('loops.join-requests.store');
        Route::get('/loops/{loop}/invite', [LoopController::class, 'invite'])->name('loops.invite');
        Route::post('/loops/{loop}/invite/members', [LoopController::class, 'storeMembers'])->middleware('throttle:10,1')->name('loops.invite.members');
        // Flat route (not nested under /loops/{loop}/...): a join request id is
        // already globally unique, and the dual path-based/org-prefixed union-typed
        // $loopOrOrganization/$loop controller pattern used everywhere else in this
        // controller only reserves the first two positional route slots — a third
        // nested {joinRequest} segment breaks that resolution. The Loop is resolved
        // from the request's own relation instead of a route segment.
        // Flat, like the join-request routes above and for the same reason: a
        // membership id is globally unique, and the union-typed
        // $loopOrOrganization/$loop signature only reserves two positional
        // slots — a third nested segment raises a TypeError (TASK-1075).
        Route::put('/loop-members/{member}/role', [LoopController::class, 'updateMemberRole'])->name('loops.members.role');
        Route::delete('/join-requests/{joinRequest}', [LoopController::class, 'cancelJoinRequest'])->name('loop-join-requests.cancel');
        Route::post('/join-requests/{joinRequest}/accept', [LoopController::class, 'acceptJoinRequest'])->name('loop-join-requests.accept');
        Route::post('/join-requests/{joinRequest}/reject', [LoopController::class, 'rejectJoinRequest'])->name('loop-join-requests.reject');
        // Targeted e-mail invitations (TASK-1077). Sending and revoking need the
        // Loop, so they keep the nested shape; the recipient-facing routes are
        // flat and public — see the group below.
        Route::post('/loops/{loop}/invitations', [LoopInvitationController::class, 'store'])->middleware('throttle:10,1')->name('loops.invitations.store');
        Route::post('/loop-invitations/{invitation}/revoke', [LoopInvitationController::class, 'revoke'])->name('loop-invitations.revoke');
        Route::post('/loop-invitations/{token}/accept', [LoopInvitationController::class, 'accept'])->middleware('throttle:10,1')->name('loop-invitations.accept');
        Route::post('/loops/{loop}/members', [LoopController::class, 'addMember'])->name('loops.members.add');
        Route::post('/loops/{loop}/messages', [LoopController::class, 'storeMessage'])->name('loops.messages.store');
        Route::post('/loops/{loop}/ask-ai', [LoopController::class, 'askAi'])->middleware('throttle:5,1')->name('loops.ai');
        Route::post('/loops/{loop}/help-request/analyze', [LoopController::class, 'analyzeHelpIntention'])->name('loops.help-request.analyze');
        Route::post('/loops/{loop}/help-request/continue', [LoopController::class, 'prepareHelpRequest'])->name('loops.help-request.continue');
        // TASK-1213 : reponse documentaire sourcee (RAG V1), read-only, JSON.
        Route::post('/loops/{loop}/knowledge', [LoopController::class, 'knowledge'])->middleware('throttle:5,1')->name('loops.knowledge.ask');
    });
});

// TASK-1488 (P0 privacy) — la fiche d'un Service et celle d'une Demande
// rejoignent la frontiere posee par TASK-1479. Mesure faite au HEAD 497d934b,
// sans aucun cookie, sur une Organization `is_public = false` : ces deux routes
// rendaient 200 avec le NOM REEL de la personne, le titre et le contenu metier.
// Le commentaire « Public ... used by Explorer » qui les couvrait ne suffisait
// pas : l'Explorer lui-meme est member-only depuis TASK-1479, et « Public »
// designe le tenant resolu, pas le lecteur autorise (docs/05, « Public != global »).
// TASK-1935 P12 — plus de `whereUuid` : le segment est l'identifiant OU le slug de l'annonce
// (`AnnonceSlug`). `/services/create` et `/requests/create` sont declarees plus haut : elles priment.
Route::get('/services/{service}', [ServiceController::class, 'show'])->middleware(['auth', 'organization.member'])->name('services.show');
Route::get('/requests/{request}', [RequestController::class, 'show'])->middleware(['auth', 'organization.member'])->name('requests.show');
// TASK-1479 (P0 privacy, extension arbitree par MASTER) — « profil public »
// veut dire visible des AUTRES MEMBRES de l'Organization, pas ouvert au Web
// anonyme. Mesure : sur une Organization is_public = false, cette page rendait
// 200 a un anonyme avec nom, ville, biographie, disponibilite et points.
// Fermer l'annuaire en laissant chaque fiche accessible serait un demi-correctif.
// TASK-1910 C5 — le detail du bilan d'entraide (echanges termines).
Route::get('/profile/{user}/echanges', ProfileExchangesController::class)->middleware(['auth', 'organization.member'])->name('profile.exchanges');
Route::get('/profile/{user}', [ProfileController::class, 'show'])->middleware(['auth', 'organization.member'])->name('profile.show');
Route::middleware('ai-profiles.enabled')->group(function () {
    Route::get('/profile/{user}/agent-ia', [ProfileController::class, 'aiAgentChat'])->name('agent-ia.profile.chat');
    Route::post('/profile/{user}/agent-ia/discuter', [AiAgentLoopController::class, 'startConversation'])->name('agent-ia.conversation.start');
});

// Abonnements (TASK-354 corrective)
Route::get('/abonnements', [SubscriptionController::class, 'index'])->name('subscriptions');

// Admin routes
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

    // TASK-1348/1349 — le MYCELIUM : nom public de la Constitution IA de la
    // PLATEFORME. Zone admin GLOBALE : la garde est `is_admin` (attribut), pas
    // l'appartenance a une Organization. Aucun administrateur d'organisation
    // n'atteint ces routes.
    Route::get('/mycelium', [AdminAiConstitutionController::class, 'index'])->name('mycelium');
    Route::put('/mycelium', [AdminAiConstitutionController::class, 'update'])->name('mycelium.update');
    Route::delete('/mycelium', [AdminAiConstitutionController::class, 'withdraw'])->name('mycelium.withdraw');

    // L'ancienne URL de TASK-1348 ne devient PAS une seconde autorite : elle
    // redirige. Un alias qui rendrait la meme vue creerait deux chemins
    // vivants pour un seul ecran, et c'est ainsi que deux logiques finissent
    // par diverger.
    Route::get('/ai-constitution', fn () => redirect()->route('admin.mycelium'))->name('ai-constitution');
    Route::get('/themes', [AdminThemeController::class, 'index'])->name('themes');
    Route::get('/themes/create', [AdminThemeController::class, 'create'])->name('themes.create');
    Route::post('/themes', [AdminThemeController::class, 'store'])->name('themes.store');
    Route::get('/themes/{theme}/edit', [AdminThemeController::class, 'edit'])->name('themes.edit');
    Route::put('/themes/{theme}', [AdminThemeController::class, 'update'])->name('themes.update');
    Route::delete('/themes/{theme}', [AdminThemeController::class, 'destroy'])->name('themes.destroy');

    // Users
    Route::get('/users', [AdminController::class, 'users'])->name('users');
    // TASK-1935 correctif 3 — avant toute route `/users/{user}` : `export` n'est pas un identifiant.
    Route::get('/users/export', [AdminController::class, 'exportUsers'])->name('users.export');
    Route::get('/users/create', [AdminController::class, 'createUser'])->name('users.create');
    Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
    Route::get('/users/{user}/edit', [AdminController::class, 'editUser'])->name('users.edit');
    Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
    // TASK-1705 — poser la photo d'un compte depuis la LISTE, sans passer par
    // le formulaire complet de la page Modifier.
    Route::post('/users/{user}/avatar', [AdminController::class, 'updateUserAvatar'])->name('users.avatar.update');
    Route::patch('/users/{user}/toggle-availability', [AdminController::class, 'toggleUserAvailability'])->name('users.toggle-availability');
    Route::patch('/users/{user}/toggle-admin', [AdminController::class, 'toggleUserAdmin'])->name('users.toggle-admin');
    // TASK-1718 volet 2 — la Roadmap de toutes les Organizations.
    //
    // Dans le groupe `/admin`, donc derriere `is_admin` comme les vingt autres
    // ecrans plateforme. Aucun nouveau modele : `LoopRoadmapItem` est lu tel
    // quel, et le scope de tenant est leve EXPLICITEMENT dans le controleur.
    Route::get('/roadmap', [AdminRoadmapController::class, 'index'])->name('roadmap');
    Route::put('/roadmap/{item}', [AdminRoadmapController::class, 'update'])->name('roadmap.update');
    Route::delete('/roadmap/{item}', [AdminRoadmapController::class, 'destroy'])->name('roadmap.destroy');
    // TASK-1913 C9 — les Sondages de toutes les Organizations (voir, corriger,
    // clore/rouvrir, supprimer). Meme garde `is_admin` que la Roadmap.
    Route::get('/surveys', [AdminSurveyController::class, 'index'])->name('surveys');
    Route::put('/surveys/{poll}', [AdminSurveyController::class, 'update'])->name('surveys.update')->whereUuid('poll');
    Route::patch('/surveys/{poll}/close', [AdminSurveyController::class, 'close'])->name('surveys.close')->whereUuid('poll');
    Route::patch('/surveys/{poll}/reopen', [AdminSurveyController::class, 'reopen'])->name('surveys.reopen')->whereUuid('poll');
    Route::delete('/surveys/{poll}', [AdminSurveyController::class, 'destroy'])->name('surveys.destroy')->whereUuid('poll');
    // TASK-1913 C10 — les Evenements de Boucle de toutes les Organizations :
    // voir, modifier, annuler, supprimer, gerer les participants.
    Route::get('/loop-events', [AdminLoopEventController::class, 'index'])->name('loop-events');
    Route::get('/loop-events/{event}', [AdminLoopEventController::class, 'show'])->name('loop-events.show')->whereUuid('event');
    Route::put('/loop-events/{event}', [AdminLoopEventController::class, 'update'])->name('loop-events.update')->whereUuid('event');
    Route::patch('/loop-events/{event}/cancel', [AdminLoopEventController::class, 'cancel'])->name('loop-events.cancel')->whereUuid('event');
    Route::delete('/loop-events/{event}', [AdminLoopEventController::class, 'destroy'])->name('loop-events.destroy')->whereUuid('event');
    Route::post('/loop-events/{event}/participants', [AdminLoopEventController::class, 'addParticipants'])->name('loop-events.participants.add')->whereUuid('event');
    Route::put('/loop-events/{event}/participants/{participant}', [AdminLoopEventController::class, 'updateParticipant'])->name('loop-events.participants.update')->whereUuid('event')->whereUuid('participant');
    Route::delete('/loop-events/{event}/participants/{participant}', [AdminLoopEventController::class, 'removeParticipant'])->name('loop-events.participants.remove')->whereUuid('event')->whereUuid('participant');

    // TASK-1752 — le Flux, toutes Organizations. Meme groupe `['auth','admin']`
    // que la Roadmap : surface PLATEFORME, jamais un administrateur d'Org.
    // TASK-1788 correctif 11 — la gestion des notifications.
    //
    // `/notifications/{notification}` apres les routes nommees : aucune
    // collision ici, les deux chemins fixes (`/notifications` et
    // `/notifications/{id}/lecture`) ne se recouvrent pas.
    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications');
    Route::get('/notifications/{notification}', [AdminNotificationController::class, 'show'])->name('notifications.show');
    Route::put('/notifications/{notification}/lecture', [AdminNotificationController::class, 'toggleRead'])->name('notifications.read');
    Route::delete('/notifications/{notification}', [AdminNotificationController::class, 'destroy'])->name('notifications.destroy');

    Route::get('/flux', [AdminFeedController::class, 'index'])->name('feed');
    Route::put('/flux/{post}', [AdminFeedController::class, 'update'])->name('feed.update');
    Route::delete('/flux/{post}', [AdminFeedController::class, 'destroy'])->name('feed.destroy');
    Route::put('/flux/commentaire/{comment}', [AdminFeedController::class, 'basculerCommentaire'])->name('feed.comment.toggle');
    // TASK-1788 correctif 10 — la gestion des commentaires du Flux.
    //
    // `/flux/commentaires` AVANT `/flux/{post}` n'est pas necessaire ici : les
    // deux routes de liste sont en GET sur des chemins distincts et aucune ne
    // capture l'autre. En revanche les deux routes d'ecriture ci-dessous sont
    // prefixees par `/flux/commentaire/`, comme la bascule existante : un
    // identifiant de commentaire ne peut donc jamais etre pris pour un
    // identifiant d'annonce.
    Route::get('/flux/commentaires', [AdminFeedController::class, 'commentaires'])->name('feed.comments');
    Route::put('/flux/commentaire/{comment}/contenu', [AdminFeedController::class, 'modifierCommentaire'])->name('feed.comment.update');
    Route::delete('/flux/commentaire/{comment}', [AdminFeedController::class, 'supprimerCommentaire'])->name('feed.comment.destroy');
    Route::post('/flux/reprendre-historique', [AdminFeedController::class, 'reprendreHistorique'])->name('feed.replay');
    Route::post('/flux/evenements-automatiques', [AdminFeedController::class, 'basculerEvenementsAutomatiques'])->name('feed.auto-events');

    Route::patch('/users/{user}/ban', [AdminController::class, 'banUser'])->name('users.ban');
    Route::patch('/users/{user}/unban', [AdminController::class, 'unbanUser'])->name('users.unban');
    // TASK-1716 — la reouverture d'un compte ferme par son proprietaire.
    //
    // Une route a part, et non un drapeau sur `unban` : l'audit des chemins de
    // reactivation a montre que le geste aveugle etait exactement le probleme.
    // Deux routes, deux libelles, deux confirmations — l'administrateur sait
    // laquelle des deux decisions il prend.
    Route::patch('/users/{user}/reopen', [AdminController::class, 'reopenUser'])->name('users.reopen');
    // TASK-1716 — la seconde moitie du canal d'effacement : une demande recue
    // APRES la fermeture (par email, par courrier) devient tracable. La
    // personne, elle, est deconnectee et ne peut plus rien deposer par le
    // produit. Cette route n'efface rien — elle enregistre, ou retire, une
    // DEMANDE.
    Route::patch('/users/{user}/erasure-request', [AdminController::class, 'recordErasureRequest'])->name('users.erasure-request');
    Route::post('/users/{user}/adjust-points', [AdminController::class, 'adjustPoints'])->name('users.adjust-points');
    // TASK-1693 bug B — valider MANUELLEMENT la verification d'email d'un
    // compte. Geste de DEPANNAGE : il contourne une preuve de possession
    // d'adresse, et reste donc dans ce groupe `['auth','admin']`, dont la pile
    // effective est `AdminMiddleware` — le SuperAdmin PLATEFORME, jamais un
    // admin d'Organization.
    Route::post('/users/{user}/verify-email', [AdminController::class, 'verifyUserEmail'])->name('users.verify-email');
    // TASK-1714 volet 2 — VALIDER LE COMPTE. A ne pas confondre avec le geste
    // ci-dessus : « Valider l'email » atteste d'une ADRESSE, celui-ci atteste
    // d'une PERSONNE. Une Organization qui exige l'approbation veut
    // explicitement les deux, et dans cet ordre.
    //
    // Meme groupe, donc meme autorite : SuperAdmin plateforme (arbitrage
    // MASTER A1). Un admin d'Organization ne valide pas ses membres.
    Route::post('/users/{user}/approve', [AdminController::class, 'approveUserAccount'])->name('users.approve');
    // TASK-1694 bug J : RENVOYER le lien de confirmation. Distinct du geste
    // ci-dessus — celui-la CONTOURNE la preuve de possession, celui-ci la
    // redemande. Meme groupe, donc meme autorite : SuperAdmin plateforme.
    Route::post('/users/{user}/resend-verification', [AdminController::class, 'resendUserVerification'])->name('users.resend-verification');
    // TASK-1694 bug L — envoyer UN gabarit de l'Emailer a CETTE personne.
    Route::post('/users/{user}/send-email', [AdminController::class, 'sendEmailToUser'])->name('users.send-email');
    Route::post('/users/{user}/password', [AdminController::class, 'changePassword'])->name('users.password');
    Route::post('/users/{user}/send-password-reset', [AdminController::class, 'sendPasswordResetLink'])->name('users.send-password-reset');
    Route::post('/users/{user}/login-as', [AdminController::class, 'loginAsUser'])->name('users.login-as');
    Route::get('/users/{user}/delete-preview', [AdminController::class, 'deletePreview'])->name('users.delete-preview');
    Route::post('/users/{user}/delete', [AdminController::class, 'deleteUser'])->name('users.delete');
    // TASK-1640 — ce que la modal de la liste demande au serveur, et rien de plus.
    //
    // En GET, en lecture seule, pour UN SEUL compte : celui sur lequel l'admin
    // vient de cliquer. La route de simulation juste au-dessus n'a pas ete
    // detournee pour cet usage — elle est en POST, elle EXIGE la recopie du nom
    // (que cette TASK supprime), et elle calcule `registry->preview()`, soit les
    // 134 entrees du registre la ou la modal n'a besoin que du `precheck()`.
    // TASK-1668 — la suppression d'un compte devient une PAGE.
    // Meme URI que le POST existant : seule la methode change.
    Route::get('/users/{user}/delete', [AdminController::class, 'userDeletePage'])->name('users.delete-page');
    Route::get('/users/{user}/delete-precheck', [AdminController::class, 'userDeletePrecheck'])->name('users.delete-precheck');
    // TASK-1640 — la fiche complete d'un membre, pour le pop-up de la liste.
    // Lecture seule, un seul compte, des COMPTAGES et jamais le contenu lui-meme.
    Route::get('/users/{user}/profile-summary', [AdminController::class, 'userProfileSummary'])->name('users.profile-summary');
    // TASK-1636 — la suppression REELLE, et elle seule. La route de simulation
    // reste une simulation : la detourner aurait transforme un clic d'analyse
    // deja dans les habitudes en destruction definitive. SuperAdmin uniquement ;
    // aucun equivalent OrgAdmin n'existe.
    Route::delete('/users/{user}/destroy', [AdminController::class, 'destroyUser'])->name('users.destroy');

    // TASK-1659 — "Creation de comptes en masse". Outil SuperAdmin dedie,
    // distinct de users.create ci-dessus (qui saisit un mot de passe en
    // clair choisi par l'admin) : ici, une invitation par e-mail, jamais de
    // mot de passe transmis. /users/bulk-create est un segment statique a 2
    // niveaux, donc jamais capture par un /users/{user}/... a 3 niveaux.
    Route::get('/users/bulk-create', [AdminUserBulkCreationController::class, 'index'])->name('users.bulk-create');
    Route::post('/users/bulk-create/invitations', [AdminUserBulkCreationController::class, 'store'])->name('users.bulk-create.invitations.store');
    Route::get('/users/bulk-create/invitations/{invitation}', [AdminUserBulkCreationController::class, 'show'])->name('users.bulk-create.invitations.show');
    Route::post('/users/bulk-create/invitations/{invitation}/resend', [AdminUserBulkCreationController::class, 'resend'])->name('users.bulk-create.invitations.resend');
    Route::post('/users/bulk-create/invitations/{invitation}/revoke', [AdminUserBulkCreationController::class, 'revoke'])->name('users.bulk-create.invitations.revoke');
    // TASK-1917 C1 — supprimer definitivement une invitation, quel que soit son etat.
    Route::delete('/users/bulk-create/invitations/{invitation}', [AdminUserBulkCreationController::class, 'destroy'])->name('users.bulk-create.invitations.destroy');

    // Services
    Route::get('/services', [AdminController::class, 'services'])->name('services');
    Route::get('/services/{service}/edit', [AdminController::class, 'editService'])->name('services.edit');
    Route::put('/services/{service}', [AdminController::class, 'updateService'])->name('services.update');
    Route::delete('/services/{id}/force', [AdminController::class, 'forceDeleteService'])->name('services.force-delete');
    Route::patch('/services/{id}/restore', [AdminController::class, 'restoreService'])->name('services.restore');

    // Grand livre des points — TASK-1667.
    // Lecture seule : un historique comptable ne se supprime pas, c'est
    // d'ailleurs la raison pour laquelle il BLOQUE la suppression d'un compte.
    Route::get('/points', [AdminController::class, 'points'])->name('points');

    // Transactions
    Route::get('/transactions', [AdminController::class, 'transactions'])->name('transactions');
    Route::delete('/transactions/{transactionId}', [AdminController::class, 'destroyTransaction'])->name('transactions.destroy');

    // Evaluations (TASK-1808 §2) — cockpit SuperAdmin.
    Route::get('/reviews', [AdminController::class, 'reviews'])->name('reviews');
    Route::get('/reviews/{review}/history', [AdminController::class, 'reviewHistory'])->name('reviews.history');
    Route::patch('/reviews/{review}', [AdminController::class, 'updateReview'])->name('reviews.update');
    Route::post('/reviews/{review}/hide', [AdminController::class, 'hideReview'])->name('reviews.hide');
    Route::post('/reviews/{review}/unhide', [AdminController::class, 'unhideReview'])->name('reviews.unhide');
    Route::delete('/reviews/{review}', [AdminController::class, 'destroyReview'])->name('reviews.destroy');
    Route::post('/reviews/{review}/restore', [AdminController::class, 'restoreReview'])->name('reviews.restore');

    // Requests
    Route::get('/requests', [AdminController::class, 'requests'])->name('requests');
    // TASK-1916 C4 — envois de demandes d'aide dans les Boucles, en attente de validation.
    Route::get('/requests-moderation', [HelpRequestRelayController::class, 'adminIndex'])->name('requests-moderation');
    Route::post('/requests-moderation/{relay}/approve', [HelpRequestRelayController::class, 'adminApprove'])->name('requests-moderation.approve');
    Route::post('/requests-moderation/{relay}/reject', [HelpRequestRelayController::class, 'adminReject'])->name('requests-moderation.reject');
    Route::get('/requests/{serviceRequest}/edit', [AdminController::class, 'editRequest'])->name('requests.edit');
    Route::put('/requests/{serviceRequest}', [AdminController::class, 'updateRequest'])->name('requests.update');
    Route::patch('/requests/{serviceRequest}/close', [AdminController::class, 'closeRequest'])->name('requests.close');
    Route::delete('/requests/{requestId}', [AdminController::class, 'destroyRequest'])->name('requests.destroy');

    // Categories & Skills
    Route::get('/categories', [AdminCategoryController::class, 'index'])->name('categories');
    Route::get('/categories/create', [AdminCategoryController::class, 'create'])->name('categories.create');
    Route::post('/categories', [AdminCategoryController::class, 'store'])->name('categories.store');
    Route::get('/categories/{category}/edit', [AdminCategoryController::class, 'edit'])->name('categories.edit');
    Route::put('/categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
    Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');
    Route::post('/categories/{category}/skills', [AdminCategoryController::class, 'storeSkill'])->name('categories.skills.store');
    Route::delete('/skills/{skill}', [AdminCategoryController::class, 'destroySkill'])->name('skills.destroy');

    // Organizations
    Route::get('/organizations', [AdminOrganizationController::class, 'index'])->name('organizations');
    // TASK-1425 (CRM-15) : « Relations » cote plateforme, agregats par Organization, lecture seule.
    Route::get('/relations', [AdminCrmOverviewController::class, 'index'])->name('crm.overview');
    // TASK-1427 : decision Cyril — le SuperAdmin voit TOUT (contacts, echeances, faits de toutes les Organizations).
    Route::get('/relations/aujourdhui', [AdminCrmOverviewController::class, 'today'])->name('crm.overview.today');
    Route::get('/relations/faits', [AdminCrmOverviewController::class, 'facts'])->name('crm.overview.facts');
    // TASK-1431 (CRM CORE FIX B) : le SuperAdmin ADMINISTRE les Relations de chaque Organization —
    // Organization explicite dans l'URL, memes services metier, SoftDelete/restore plateforme.
    Route::post('/relations/{organization}/contacts', [AdminCrmController::class, 'storeContact'])->name('crm.contacts.store');
    Route::get('/relations/{organization}/contacts/{contact}', [AdminCrmController::class, 'show'])->name('crm.contacts.show');
    Route::put('/relations/{organization}/contacts/{contact}', [AdminCrmController::class, 'updateContact'])->name('crm.contacts.update');
    Route::delete('/relations/{organization}/contacts/{contact}', [AdminCrmController::class, 'destroy'])->name('crm.contacts.destroy');
    Route::post('/relations/{organization}/contacts/{contact}/restore', [AdminCrmController::class, 'restore'])->name('crm.contacts.restore');
    Route::post('/relations/{organization}/contacts/{contact}/status', [AdminCrmController::class, 'changeStatus'])->name('crm.contacts.status');
    Route::post('/relations/{organization}/contacts/{contact}/notes', [AdminCrmController::class, 'storeNote'])->name('crm.contacts.notes.store');
    Route::post('/relations/{organization}/contacts/{contact}/next-action', [AdminCrmController::class, 'planNextAction'])->name('crm.contacts.next-action.plan');
    Route::post('/relations/{organization}/contacts/{contact}/next-action/complete', [AdminCrmController::class, 'completeNextAction'])->name('crm.contacts.next-action.complete');
    Route::post('/relations/{organization}/contacts/{contact}/policy', [AdminCrmController::class, 'changePolicy'])->name('crm.contacts.policy');
    Route::get('/relations/{organization}/contacts/{contact}/email', [AdminCrmController::class, 'pickEmailTemplate'])->name('crm.contacts.email.pick');
    Route::get('/relations/{organization}/contacts/{contact}/email/{template}', [AdminCrmController::class, 'previewEmail'])->name('crm.contacts.email.preview');
    Route::post('/relations/{organization}/contacts/{contact}/email/{template}', [AdminCrmController::class, 'sendEmail'])->name('crm.contacts.email.send');
    Route::get('/relations/{organization}/contacts/{contact}/emails/{log}', [AdminCrmController::class, 'showEmail'])->name('crm.contacts.emails.show');
    // TASK-1753 — « Ajouter au suivi » et « Saisir une note » depuis /admin/users.
    //
    // `crm.members.follow` repare un OUBLI de TASK-1431 : des 14 actions portees
    // cote plateforme, celle-ci seule etait restee sans route alors que
    // `AdminCrmController::followMember()` existait deja par heritage. Elle etait
    // publique, testee, et INATTEIGNABLE.
    //
    // L'Organization reste DANS l'URL, en miroir exact de la route org
    // (`organization.admin.crm.members.follow`) : `CrmContact` n'a AUCUN scope
    // global, c'est l'URL qui porte la frontiere de locataire et le controleur
    // qui la verifie (`abort_unless(…, 404)` — jamais 403, rien a reveler).
    Route::post('/relations/{organization}/users/{user}/follow', [AdminCrmController::class, 'followMember'])->name('crm.members.follow');
    // Note sur un MEMBRE (et non sur un Contact deja existant) : decision N1 de
    // Cyril au §11 du CDC — un seul geste, la note ajoute la personne au suivi si
    // besoin. Distincte de `crm.contacts.notes.store`, qui exige un CrmContact.
    Route::post('/relations/{organization}/users/{user}/notes', [AdminCrmController::class, 'storeMemberNote'])->name('crm.members.notes.store');
    Route::get('/organizations/create', [AdminOrganizationController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [AdminOrganizationController::class, 'store'])->name('organizations.store');
    Route::get('/organizations/{organization}/edit', [AdminOrganizationController::class, 'edit'])->name('organizations.edit');
    // TASK-1881 — membres autorises a se connecter (outil temporaire de migration).
    Route::get('/organizations/{organization}/authorized-members', [AdminOrganizationController::class, 'authorizedMembers'])->name('organizations.authorized-members');
    Route::put('/organizations/{organization}/authorized-members', [AdminOrganizationController::class, 'updateAuthorizedMembers'])->name('organizations.authorized-members.update');
    Route::put('/organizations/{organization}', [AdminOrganizationController::class, 'update'])->name('organizations.update');
    Route::post('/organizations/{organization}/toggle-active', [AdminOrganizationController::class, 'toggleActive'])->name('organizations.toggle-active');
    Route::delete('/organizations/{organization}', [AdminOrganizationController::class, 'destroy'])->name('organizations.destroy');
    Route::get('/organizations/{organization}/homepage', [AdminOrganizationController::class, 'homepage'])->name('organizations.homepage');
    Route::put('/organizations/{organization}/homepage', [AdminOrganizationController::class, 'updateHomepage'])->name('organizations.homepage.update');
    Route::get('/homepages', [AdminOrganizationController::class, 'homepages'])->name('homepages');
    // TASK-1506 — ce que sert la RACINE (`/`) : accueil, Shell Welcome, blog,
    // annuaire ou boucles. Aucun nom de domaine n'entre dans ce choix.
    Route::get('/homepage', [AdminRootDestinationController::class, 'edit'])->name('homepage');

    // TASK-1514 — les fichiers de TOUTES les Organizations, avec filtre.
    // L'ecriture porte l'Organization DANS l'URL : `DossierFile` n'a aucun
    // scope global, le binding accepterait sinon un fichier d'un autre tenant.
    Route::get('/drives', [AdminDrivesController::class, 'index'])->name('drives');
    Route::post('/drives/{organization}/{file}/reindex', [AdminDrivesController::class, 'reindex'])
        ->middleware('throttle:20,1')
        ->name('drives.reindex');
    // TASK-1515 — lire les extraits indexes d'un fichier, et supprimer un
    // fichier. Meme regle de perimetre que la reindexation : l'Organization
    // est DANS l'URL et le controleur la compare, faute de scope global sur
    // `DossierFile`. La suppression est en DELETE, jamais en GET : aucune
    // destruction ne doit etre atteignable par une simple navigation.
    Route::get('/drives/{organization}/{file}/chunks', [AdminDrivesController::class, 'chunks'])
        ->middleware('throttle:60,1')
        ->name('drives.chunks');
    Route::delete('/drives/{organization}/{file}', [AdminDrivesController::class, 'destroy'])
        ->middleware('throttle:20,1')
        ->name('drives.destroy');
    Route::put('/homepage', [AdminRootDestinationController::class, 'update'])->name('homepage.update');
    Route::get('/organization-requests', [AdminOrganizationRequestController::class, 'index'])->name('organization-requests');

    // Messages moderation
    Route::get('/messages', [AdminMessageController::class, 'index'])->name('messages');
    Route::get('/messages/{message}', [AdminMessageController::class, 'show'])->name('messages.show');
    // TASK-1668 — suppression GROUPEE. Declaree AVANT la route unitaire :
    // sinon `/messages/bulk` serait capture par `/messages/{message}`.
    Route::delete('/messages/bulk', [AdminMessageController::class, 'bulkDestroy'])->name('messages.bulk-destroy');
    Route::delete('/messages/{message}', [AdminMessageController::class, 'destroy'])->name('messages.destroy');
    Route::delete('/loop-messages/{loopMessage}', [AdminMessageController::class, 'destroyLoopMessage'])->name('loop-messages.destroy');
    // TASK-1693 bug Q — l'ecran ne savait que supprimer. Corriger le CORPS
    // d'un message est le geste de moderation manquant, et chaque edition
    // inscrit son decideur (`edited_by`) : voir AdminMessageController::edit().
    Route::get('/messages/{message}/edit', [AdminMessageController::class, 'edit'])->name('messages.edit');
    Route::put('/messages/{message}', [AdminMessageController::class, 'update'])->name('messages.update');
    // TASK-1693 bug R — le detail d'un message de ChatLoop. `messages.show` ne
    // connaissait que les echanges, et l'onglet ChatLoop est celui par DEFAUT :
    // le lien demande n'aurait existe que pour une minorite de lignes.
    Route::get('/loop-messages/{loopMessage}', [AdminMessageController::class, 'showLoopMessage'])->name('loop-messages.show');
    Route::get('/loop-messages/{loopMessage}/edit', [AdminMessageController::class, 'editLoopMessage'])->name('loop-messages.edit');
    Route::put('/loop-messages/{loopMessage}', [AdminMessageController::class, 'updateLoopMessage'])->name('loop-messages.update');

    // Reports
    Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
    Route::patch('/reports/{report}/dismiss', [AdminController::class, 'dismissReport'])->name('reports.dismiss');
    Route::patch('/reports/{report}/review', [AdminController::class, 'reviewReport'])->name('reports.review');

    // Bug reports
    Route::get('/bugs-reports', [AdminBugReportController::class, 'index'])->name('bug-reports');
    Route::patch('/bugs-reports/{bugReport}/fix', [AdminBugReportController::class, 'fix'])->name('bug-reports.fix');
    Route::patch('/bugs-reports/{bugReport}/dismiss', [AdminBugReportController::class, 'dismiss'])->name('bug-reports.dismiss');
    Route::delete('/bugs-reports/{bugReport}', [AdminBugReportController::class, 'destroy'])->name('bug-reports.destroy');

    // Referral invitations
    Route::get('/referrals', [AdminReferralController::class, 'index'])->name('referrals');

    // Translations
    Route::get('/translations', [AdminTranslationController::class, 'index'])->name('translations');
    Route::get('/translations/overrides/create', [AdminTranslationController::class, 'createOverride'])->name('translations.overrides.create');
    Route::post('/translations/overrides', [AdminTranslationController::class, 'store'])->name('translations.overrides.store');
    Route::get('/translations/overrides/{translationOverride}/edit', [AdminTranslationController::class, 'editOverride'])->name('translations.overrides.edit');
    Route::put('/translations/overrides/{translationOverride}', [AdminTranslationController::class, 'updateOverride'])->name('translations.overrides.update');
    Route::patch('/translations/overrides/{translationOverride}/deactivate', [AdminTranslationController::class, 'deactivateOverride'])->name('translations.overrides.deactivate');
    Route::post('/translations/reset', [AdminTranslationController::class, 'resetOverride'])->name('translations.overrides.reset');

    Route::get('/email-test', [AdminEmailController::class, 'index'])->name('email-test');
    Route::post('/email-test', [AdminEmailController::class, 'send'])->name('email-test.send');

    // Email templates
    Route::get('/email-templates', [AdminEmailTemplatesController::class, 'index'])->name('email-templates');
    Route::get('/email-templates/create', [AdminEmailTemplatesController::class, 'create'])->name('email-templates.create');
    Route::post('/email-templates', [AdminEmailTemplatesController::class, 'store'])->name('email-templates.store');
    Route::get('/email-templates/{emailTemplate}', [AdminEmailTemplatesController::class, 'show'])->name('email-templates.show');
    Route::get('/email-templates/{emailTemplate}/edit', [AdminEmailTemplatesController::class, 'edit'])->name('email-templates.edit');
    Route::put('/email-templates/{emailTemplate}', [AdminEmailTemplatesController::class, 'update'])->name('email-templates.update');
    Route::delete('/email-templates/{emailTemplate}', [AdminEmailTemplatesController::class, 'destroy'])->name('email-templates.destroy');
    Route::post('/email-templates/preview', [AdminEmailTemplatesController::class, 'preview'])->name('email-templates.preview');

    // Emailer send
    Route::get('/email-templates/{emailTemplate}/send', [AdminEmailTemplatesController::class, 'sendForm'])->name('email-templates.send');
    Route::get('/email-templates/{emailTemplate}/send/confirm', [AdminEmailTemplatesController::class, 'sendConfirm'])->name('email-templates.send.confirm');
    Route::post('/email-templates/{emailTemplate}/send', [AdminEmailTemplatesController::class, 'sendExecute'])->name('email-templates.send.execute');

    // Email bulk sending (TASK-1803) — cibler toutes les Organizations ou une
    // seule, tous les membres ou ceux sans presentation, contenu libre (brut
    // ou HTML) ou un modele existant. Le contrôleur verifie lui-meme
    // `is_admin` : le groupe admin ne suffit pas, meme idiome que les routes
    // `loop-types`/`loop-plugins`/`loop-permissions` ci-dessous.
    Route::get('/email-bulksending', [AdminEmailBulkSendingController::class, 'index'])->name('email-bulksending');
    Route::post('/email-bulksending/preview', [AdminEmailBulkSendingController::class, 'preview'])->name('email-bulksending.preview');
    Route::post('/email-bulksending', [AdminEmailBulkSendingController::class, 'store'])->name('email-bulksending.store');
    Route::get('/email-bulksending/{bulkEmailSend}', [AdminEmailBulkSendingController::class, 'show'])->name('email-bulksending.show');
    Route::post('/email-bulksending/{bulkEmailSend}/batch', [AdminEmailBulkSendingController::class, 'sendBatch'])->name('email-bulksending.batch');
    // TASK-1883 — newsletter des demandes et propositions d'aide (envoi manuel).
    // TASK-1937 — en-tete HTML des emails, par Organization (posee en haut de la newsletter sur demande).
    Route::get('/email-headers', [AdminEmailHeadersController::class, 'index'])->name('email-headers');
    Route::get('/email-headers/{organisation}/edit', [AdminEmailHeadersController::class, 'edit'])->name('email-headers.edit');
    Route::put('/email-headers/{organisation}', [AdminEmailHeadersController::class, 'update'])->name('email-headers.update');
    Route::get('/newsletter', [AdminNewsletterController::class, 'index'])->name('newsletter');
    Route::post('/newsletter/apercu', [AdminNewsletterController::class, 'preview'])->name('newsletter.preview');
    Route::post('/newsletter', [AdminNewsletterController::class, 'store'])->name('newsletter.store');
    // TASK-1937 — « Test sur un email donne » : la newsletter de l'apercu, tout de suite, a quelques adresses.
    Route::post('/newsletter/test', [AdminNewsletterController::class, 'test'])->middleware('throttle:10,1')->name('newsletter.test');
    Route::get('/newsletter/{send}', [AdminNewsletterController::class, 'show'])->whereUuid('send')->name('newsletter.show');
    Route::post('/newsletter/{send}/lot', [AdminNewsletterController::class, 'batch'])->whereUuid('send')->name('newsletter.batch');
    Route::get('/newsletter/{send}/progression', [AdminNewsletterController::class, 'progress'])->whereUuid('send')->name('newsletter.progress');
    // TASK-1925 (demande Cyril, 01/12) — relances ciblees, page soeur de la newsletter.
    Route::get('/relances', [AdminRelancesController::class, 'index'])->name('relances');
    Route::post('/relances/apercu', [AdminRelancesController::class, 'preview'])->name('relances.preview');
    // TASK-1925 R2 — envoi et suivi, sur le circuit de la newsletter.
    Route::post('/relances', [AdminRelancesController::class, 'store'])->name('relances.store');
    Route::get('/relances/{send}', [AdminRelancesController::class, 'show'])->whereUuid('send')->name('relances.show');
    Route::post('/relances/{send}/lot', [AdminRelancesController::class, 'batch'])->whereUuid('send')->name('relances.batch');
    Route::get('/relances/{send}/progression', [AdminRelancesController::class, 'progress'])->whereUuid('send')->name('relances.progress');

    // Email logs
    // TASK-1380 — supervision des notifications. Il COMPTE, il ne lit pas :
    // aucun destinataire, aucun corps de message, aucune adresse. La garde est
    // le groupe ['auth','admin'] ci-dessus — `is_admin` est un attribut de
    // plateforme, pas une appartenance a une Organization.
    Route::get('/notifications-cockpit', [AdminNotificationCockpitController::class, 'index'])->name('notifications-cockpit');

    Route::get('/email-logs', [AdminEmailLogsController::class, 'index'])->name('email-logs');
    Route::get('/email-logs/{emailLog}', [AdminEmailLogsController::class, 'show'])->name('email-logs.show');

    // System email templates (notifications overrides)
    // Loop permission matrix — global settings by type x role x permission.
    // Never per-Loop: there is no loop_id anywhere in this flow (TASK-1079).
    Route::get('/loop-permissions', [AdminLoopPermissionController::class, 'index'])->name('loop-permissions');
    Route::put('/loop-permissions', [AdminLoopPermissionController::class, 'update'])->name('loop-permissions.update');
    Route::delete('/loop-permissions', [AdminLoopPermissionController::class, 'reset'])->name('loop-permissions.reset');

    // Composition des types de Boucles (super-admin). Le contrôleur refuse
    // lui-même tout non super-admin : le groupe admin ne suffit pas.
    Route::get('/loop-types', [AdminLoopTypeController::class, 'index'])->name('loop-types');
    Route::post('/loop-types', [AdminLoopTypeController::class, 'store'])->name('loop-types.store');
    // Avant `{type}` : sans cela, « custom » serait avale comme une cle de type.
    Route::delete('/loop-types/custom/{customLoopType}', [AdminLoopTypeController::class, 'destroy'])->name('loop-types.destroy');
    Route::put('/loop-types/{type}', [AdminLoopTypeController::class, 'update'])->name('loop-types.update');
    Route::delete('/loop-types/{type}', [AdminLoopTypeController::class, 'reset'])->name('loop-types.reset');
    // TASK-1614 — ou chaque plugin de Boucle est DISPONIBLE, Organization par
    // Organization. Surface PLATEFORME : le controleur verifie lui-meme
    // `is_admin`, le groupe admin ne suffit pas. Elle ne sert aucune donnee
    // metier d'une Organization — seulement son nom et son identifiant.
    Route::get('/loop-plugins', [AdminLoopPluginController::class, 'index'])->name('loop-plugins');
    // TASK-1879 — l'ecran d'UN plugin, par son slug d'administration
    // (`pour-contre`, `veille`). Le slug est confronte au catalogue par le
    // controleur : un slug inconnu rend 404. Les routes d'ecriture gardent la
    // CLE technique, inchangees.
    Route::get('/loop-plugins/{slug}', [AdminLoopPluginController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->name('loop-plugins.show');
    Route::put('/loop-plugins/{plugin}', [AdminLoopPluginController::class, 'update'])->name('loop-plugins.update');
    // TASK-1617 — la configuration IA PLATEFORME du plugin : quel modele
    // OpenRouter sert quel assistant. `refresh` est le SEUL chemin de cette
    // TASK qui sort sur le reseau, et il part d'un geste explicite.
    Route::put('/loop-plugins/{plugin}/models', [AdminLoopPluginController::class, 'updateModel'])->name('loop-plugins.models.update');
    Route::post('/loop-plugins/{plugin}/models/refresh', [AdminLoopPluginController::class, 'refreshModels'])
        ->middleware('throttle:10,1')->name('loop-plugins.models.refresh');

    Route::get('/system-email-templates', [AdminSystemEmailTemplatesController::class, 'index'])->name('system-email-templates');
    // TASK-1894 — tous les gabarits globaux d'une langue sur une page (lecture seule).
    Route::get('/system-email-templates/view-all', [AdminSystemEmailTemplatesController::class, 'viewAll'])->name('system-email-templates.view-all');
    // TASK-1681 — creer UNE personnalisation (surcharge DESACTIVEE par
    // defaut, pre-remplie du catalogue canonique). Jamais de seed global.
    Route::post('/system-email-templates', [AdminSystemEmailTemplatesController::class, 'store'])->name('system-email-templates.store');
    Route::get('/system-email-templates/{systemEmailTemplate}/edit', [AdminSystemEmailTemplatesController::class, 'edit'])->name('system-email-templates.edit');
    Route::put('/system-email-templates/{systemEmailTemplate}', [AdminSystemEmailTemplatesController::class, 'update'])->name('system-email-templates.update');
    // TASK-1809 (micro-sequence C) — apercu fidele : rendu REEL (theme +
    // interpolation de variables de demonstration), jamais un envoi.
    Route::post('/system-email-templates/{systemEmailTemplate}/preview', [AdminSystemEmailTemplatesController::class, 'preview'])->name('system-email-templates.preview');

    // TASK-1921 — « Template notification système » : les textes des Push.
    Route::get('/system-notification-templates', [AdminSystemNotificationTemplatesController::class, 'index'])->name('system-notification-templates');
    Route::get('/system-notification-templates/view-all', [AdminSystemNotificationTemplatesController::class, 'viewAll'])->name('system-notification-templates.view-all');
    Route::post('/system-notification-templates', [AdminSystemNotificationTemplatesController::class, 'store'])->name('system-notification-templates.store');
    Route::get('/system-notification-templates/{systemNotificationTemplate}/edit', [AdminSystemNotificationTemplatesController::class, 'edit'])->name('system-notification-templates.edit');
    Route::put('/system-notification-templates/{systemNotificationTemplate}', [AdminSystemNotificationTemplatesController::class, 'update'])->name('system-notification-templates.update');

    // IA Design Lab (test interne)
    Route::get('/ia-design-lab', [AdminIaDesignLabController::class, 'index'])->name('ia-design-lab');
    Route::post('/ia-design-lab', [AdminIaDesignLabController::class, 'test'])->name('ia-design-lab.test');

    // Centre de supervision IA (T078.1) — appel réel OpenAI gpt-4o-mini
    Route::get('/ai-supervision', [AdminAiSupervisionController::class, 'index'])->name('ai-supervision');
    // TASK-1438 (SW-10) : observabilite plateforme du Shell Welcome — lecture seule, jamais un contenu de conversation.
    Route::get('/shell-welcome', [AdminGuestShellController::class, 'index'])->name('guest-shell');
    // TASK-1439 : UsageReference V1 — plateforme-only, brouillon -> publication humaine -> retrait (V3 §9).
    Route::get('/usage-references', [AdminUsageReferenceController::class, 'index'])->name('usage-references');
    Route::get('/usage-references/create', [AdminUsageReferenceController::class, 'create'])->name('usage-references.create');
    Route::post('/usage-references', [AdminUsageReferenceController::class, 'store'])->name('usage-references.store');
    // TASK-1480 : LIRE une reference — le geste qui manquait. `edit` etait la
    // seule vue du texte et rend 404 sur une version publiee : on ne pouvait
    // donc pas relire ce qui etait en ligne. Declaree APRES `/create` pour que
    // le segment litteral ne soit pas capture comme un identifiant.
    Route::get('/usage-references/{usageReference}', [AdminUsageReferenceController::class, 'show'])->name('usage-references.show');
    Route::get('/usage-references/{usageReference}/edit', [AdminUsageReferenceController::class, 'edit'])->name('usage-references.edit');
    Route::put('/usage-references/{usageReference}', [AdminUsageReferenceController::class, 'update'])->name('usage-references.update');
    Route::post('/usage-references/{usageReference}/publish', [AdminUsageReferenceController::class, 'publish'])->name('usage-references.publish');
    Route::delete('/usage-references/{usageReference}', [AdminUsageReferenceController::class, 'retire'])->name('usage-references.retire');
    // TASK-1447 : OrganizationShortcut, SuperAdmin-managed V1.
    Route::get('/shortcuts', [AdminShortcutController::class, 'index'])->name('shortcuts');
    Route::post('/shortcuts', [AdminShortcutController::class, 'store'])->name('shortcuts.store');
    Route::patch('/shortcuts/{shortcut}/toggle', [AdminShortcutController::class, 'toggle'])->name('shortcuts.toggle');
    // TASK-1456 : SuperAdmin Workshops — cockpit transversal LECTURE SEULE (V3 §14, MASTER Q81).
    Route::get('/workshops', [AdminWorkshopController::class, 'index'])->name('workshops');
    Route::post('/ai-supervision', [AdminAiSupervisionController::class, 'analyze'])->name('ai-supervision.analyze');

    // Historique des interactions IA (TASK-249)
    Route::get('/ai-interactions', [AdminAiInteractionController::class, 'index'])->name('ai-interactions');
    Route::get('/ai-interactions/{interaction}', [AdminAiInteractionController::class, 'show'])->name('ai-interactions.show');

    // TASK-1581 — Inspector UI V0 : la vue lecteur d'un tour IA (CDC-02 T1-E).
    // Read-only : aucune route POST, aucun bouton RUN.
    Route::get('/ai-turns', [AdminAiTurnController::class, 'index'])->name('ai-turns');
    // TASK-1585 — Tester une requete : le GET ne fait que rendre le formulaire
    // (selections dependantes, tenant) ; le POST execute UN vrai tour par
    // AiTurnExecutor (publish:false) puis redirige vers sa fiche.
    Route::get('/ai-turns/test', [AdminAiTurnController::class, 'testForm'])->name('ai-turns.test');
    Route::post('/ai-turns/test', [AdminAiTurnController::class, 'runTest'])->middleware('throttle:10,1')->name('ai-turns.test.run');
    Route::get('/ai-turns/{interaction}', [AdminAiTurnController::class, 'show'])->name('ai-turns.show');
    Route::get('/ai-shell-turns/{shellMessage}', [AdminAiTurnController::class, 'showShell'])->name('ai-turns.shell');

    // Admin AI prompts registry (TASK-252)
    Route::get('/ai-prompts', [AdminAiPromptController::class, 'index'])->name('ai-prompts');
    Route::get('/ai-prompts/create', [AdminAiPromptController::class, 'create'])->name('ai-prompts.create');
    Route::post('/ai-prompts', [AdminAiPromptController::class, 'store'])->name('ai-prompts.store');
    Route::get('/ai-prompts/{prompt}', [AdminAiPromptController::class, 'show'])->name('ai-prompts.show');
    Route::get('/ai-prompts/{prompt}/edit', [AdminAiPromptController::class, 'edit'])->name('ai-prompts.edit');
    Route::put('/ai-prompts/{prompt}', [AdminAiPromptController::class, 'update'])->name('ai-prompts.update');
    Route::delete('/ai-prompts/{prompt}', [AdminAiPromptController::class, 'destroy'])->name('ai-prompts.destroy');

    // Admin AI costs & benchmark dashboard (TASK-253)
    Route::get('/ai-benchmark', [AdminAiBenchmarkController::class, 'index'])->name('ai-benchmark');

    // File de modération IA (TASK-255)
    Route::get('/ai-review-queue', [AdminAiReviewQueueController::class, 'index'])->name('ai-review-queue');
    Route::patch('/ai-review-queue/{interaction}', [AdminAiReviewQueueController::class, 'update'])->name('ai-review-queue.update');

    // Agents profil IA
    Route::get('/member-ai-profiles', [AdminMemberAiProfileController::class, 'index'])->name('member-ai-profiles');
    Route::get('/member-ai-profiles/{memberAiProfile}/edit', [AdminMemberAiProfileController::class, 'edit'])->name('member-ai-profiles.edit');
    Route::put('/member-ai-profiles/{memberAiProfile}', [AdminMemberAiProfileController::class, 'update'])->name('member-ai-profiles.update');
    Route::post('/member-ai-profiles/{memberAiProfile}/test-llm', [AdminMemberAiProfileController::class, 'testLlm'])->name('member-ai-profiles.test-llm');
    Route::patch('/member-ai-profiles/{memberAiProfile}/publish', [AdminMemberAiProfileController::class, 'publish'])->name('member-ai-profiles.publish');
    Route::patch('/member-ai-profiles/{memberAiProfile}/disable', [AdminMemberAiProfileController::class, 'disable'])->name('member-ai-profiles.disable');

    // Réglages IA (TASK-258)
    Route::get('/ai-config', [AdminAiConfigController::class, 'index'])->name('ai-config');
    Route::post('/ai-config', [AdminAiConfigController::class, 'update'])->name('ai-config.update');
    Route::post('/ai-config/blog', [AdminAiConfigController::class, 'updateBlogConfig'])->name('ai-config.blog');
    // TASK-1693 bug AS : `ai-config/profile` RETIREE. « Agents profil IA » se
    // regle sur l'ecran IA de l'Organization (organization.admin.ai.profiles.update),
    // aupres de l'interrupteur et du credential. Deux ecrivains pour une meme
    // colonne finissent par diverger.
    // TASK-1693 bug AU : l'assistant « BouclePro IA » par Organization.
    // Arbitrage de Cyril : la case vit ICI, sur l'administration plateforme,
    // et non sur l'ecran de l'Organization — contrairement a « Agents profil
    // IA » (bug AS). C'est sa demande explicite.
    Route::post('/ai-config/shell', [AdminAiConfigController::class, 'updateShellConfig'])->name('ai-config.shell');
    // TASK-1429 (SW-1) : politique Shell Welcome par Organization (SuperAdmin).
    Route::post('/ai-config/guest-shell', [AdminAiConfigController::class, 'updateGuestShellConfig'])->name('ai-config.guest-shell');
    // TASK-1929 correctif 2 (decision Q10) : la page est supprimee, la
    // politique Shell Welcome se regle sur « IA par Organization ». Le nom de
    // route reste, en redirection permanente, pour les anciens liens.
    Route::permanentRedirect('/shell-welcome-config', '/admin/ai-organizations')->name('shell-welcome-config');

    // Scenario packs (TASK-1240/TASK-1241) : un seul couple (pack, Organization)
    // a la fois, jamais d'action globale non bornee.
    Route::get('/scenario-packs', [AdminScenarioPackController::class, 'index'])->name('scenario-packs');
    Route::post('/scenario-packs/load', [AdminScenarioPackController::class, 'load'])->name('scenario-packs.load');
    Route::post('/scenario-packs/reset', [AdminScenarioPackController::class, 'reset'])->name('scenario-packs.reset');
    Route::post('/scenario-packs/delete', [AdminScenarioPackController::class, 'delete'])->name('scenario-packs.delete');

    // IA Usage dashboard (TASK-306 Lot 3)
    Route::get('/ia-usage', [AdminAiUsageController::class, 'index'])->name('ia-usage');
    Route::get('/ia-usage/{interaction}', [AdminAiUsageController::class, 'show'])->name('ia-usage.show');
    Route::get('/ia-usage/admin/{interaction}', [AdminAiUsageController::class, 'showAdmin'])->name('ia-usage.show-admin');

    // IA Usage by user (TASK-306)
    Route::get('/ia-usage-by-user', [AdminIaUsageByUserController::class, 'index'])->name('ia-usage-by-user');
    // TASK-1223 : cockpit IA/RAG plateforme — metadonnees par Organization,
    // jamais un contenu tenant ni une cle.
    Route::get('/ai-organizations', [AdminAiOrganizationsController::class, 'index'])->name('ai-organizations');
    // TASK-1929 : « IA par Organization » — toutes les fonctions IA d'UNE
    // Organization et leur etat calcule. Sans slug : selecteur (decision Q1).
    Route::get('/ai-config-organisation/{organization?}', [AdminAiOrganizationConfigController::class, 'show'])->name('ai-config-organisation');
    // TASK-1929 correctif 2 : les reglages SuperAdmin d'une Organization se
    // posent ici (decisions Q3 revisee et Q9). Blog, assistant et Shell
    // Welcome gardent leurs POST `ai-config.*`, appeles depuis cette page.
    Route::put('/ai-config-organisation/{organization}/socle', [AdminAiOrganizationConfigController::class, 'updateSocle'])->name('ai-config-organisation.socle');
    Route::put('/ai-config-organisation/{organization}/credential-mode', [AdminAiOrganizationConfigController::class, 'updateCredentialMode'])->name('ai-config-organisation.credential-mode');
    Route::put('/ai-config-organisation/{organization}/profiles', [AdminAiOrganizationConfigController::class, 'updateProfiles'])->name('ai-config-organisation.profiles');
    Route::put('/ai-config-organisation/{organization}/rerank', [AdminAiOrganizationConfigController::class, 'updateRerank'])->name('ai-config-organisation.rerank');
    // TASK-1929 correctif 4 : un interrupteur par fonction de `AiFeature`.
    Route::put('/ai-config-organisation/{organization}/features/{feature}', [AdminAiOrganizationConfigController::class, 'updateFeature'])
        ->whereIn('feature', AiFeature::ALL)
        ->name('ai-config-organisation.feature');
    // TASK-1929 correctif 5 : la recherche semantique (RAG) passe en base.
    Route::put('/ai-config-organisation/{organization}/semantic-search', [AdminAiOrganizationConfigController::class, 'updateSemanticSearch'])->name('ai-config-organisation.semantic-search');
    // TASK-1487 (AI Quality Q2) : la MEME lecture, agregee plateforme, avec un
    // filtre Organization. Aucune conversation, aucune cle, aucun secret.
    Route::get('/ai-quality', [AdminAiQualityController::class, 'index'])->name('ai-quality');
    // TASK-1229 : « Monetisation IA » — credit IA par utilisateur (plateforme) :
    // IA gratuite, quota mensuel en utilisations, seuil d'alerte, offre.
    Route::get('/ai-monetization', [AdminAiMonetizationController::class, 'index'])->name('ai-monetization');
    Route::post('/ai-monetization', [AdminAiMonetizationController::class, 'update'])->name('ai-monetization.update');

    // Blog moderation
    Route::get('/blog', [AdminBlogController::class, 'index'])->name('blog');
    Route::get('/todo', [AdminBlogTodoController::class, 'index'])->name('todo');
    Route::patch('/todo/{todo}', [AdminBlogTodoController::class, 'update'])->name('todo.update');
    Route::delete('/todo/{todo}', [AdminBlogTodoController::class, 'destroy'])->name('todo.destroy');
    Route::get('/blog/{post}/edit', [AdminBlogController::class, 'edit'])->name('blog.edit');
    Route::put('/blog/{post}', [AdminBlogController::class, 'update'])->name('blog.update');
    Route::patch('/blog/{post}/status', [AdminBlogController::class, 'updateStatus'])->name('blog.status');
    Route::post('/blog/preview-markdown', [AdminBlogController::class, 'previewMarkdown'])->name('blog.preview-markdown');
    Route::delete('/blog/{post}', [AdminBlogController::class, 'destroy'])->name('blog.destroy');

    // Tags
    Route::get('/tags', [AdminTagController::class, 'index'])->name('tags');
    Route::get('/tags/{tag}/edit', [AdminTagController::class, 'edit'])->name('tags.edit');
    Route::put('/tags/{tag}', [AdminTagController::class, 'update'])->name('tags.update');
    Route::delete('/tags/{tag}', [AdminTagController::class, 'destroy'])->name('tags.destroy');

    // Loops Center
    Route::get('/loops', [AdminLoopController::class, 'index'])->name('loops');
    Route::get('/loops/create', [AdminLoopController::class, 'create'])->name('loops.create');
    Route::post('/loops', [AdminLoopController::class, 'store'])->name('loops.store');
    Route::get('/loops/{loop}', [AdminLoopController::class, 'show'])->name('loops.show');
    Route::get('/loops/{loop}/edit', [AdminLoopController::class, 'edit'])->name('loops.edit');
    Route::put('/loops/{loop}', [AdminLoopController::class, 'update'])->name('loops.update');
    Route::post('/loops/{loop}/members', [AdminLoopController::class, 'addMember'])->name('loops.members.add');
    // TASK-1693 bug M — decider une demande d'adhesion depuis la fiche admin.
    //
    // Les routes globales `loop-join-requests.accept|reject` existent, mais
    // renvoient toujours vers la Boucle : depuis l'administration cela ejecte
    // le SuperAdmin de son ecran. Ces deux-la delegent au MEME service, avec la
    // meme autorisation, et reviennent sur la fiche. La Boucle figure dans
    // l'URL pour que le controleur puisse verifier que la demande lui
    // appartient vraiment.
    Route::post('/loops/{loop}/join-requests/{joinRequest}/accept', [AdminLoopController::class, 'acceptJoinRequest'])->name('loops.join-requests.accept');
    // TASK-1913 C2 — accepter en une fois plusieurs demandes d'une meme personne (un seul email).
    Route::post('/loops/join-requests/accept-selection', [AdminLoopController::class, 'acceptJoinRequestsSelection'])->name('loops.join-requests.accept-selection');
    Route::post('/loops/{loop}/join-requests/{joinRequest}/reject', [AdminLoopController::class, 'rejectJoinRequest'])->name('loops.join-requests.reject');
    Route::put('/loops/{loop}/members/{member}/role', [AdminLoopController::class, 'updateMemberRole'])->name('loops.members.role');
    // TASK-1693 bug O — transferer la propriete : designer qui reprend, et le
    // sortant redescend. Une seule transaction cote service.
    Route::put('/loops/{loop}/members/{member}/transfer-ownership', [AdminLoopController::class, 'transferOwnership'])->name('loops.members.transfer-ownership');
    Route::delete('/loops/{loop}/members/{member}', [AdminLoopController::class, 'removeMember'])->name('loops.members.remove');
    Route::get('/loops/{loop}/files', [AdminLoopController::class, 'files'])->name('loops.files');
    Route::put('/loops/{loop}/type', [AdminLoopController::class, 'updateType'])->name('loops.type.update');
    // Composition locale des Cards (TASK-1083). Le controleur verifie
    // loops.manage_cards ; la permission existait depuis TASK-1079 sans aucun
    // consommateur.
    Route::put('/loops/{loop}/cards', [AdminLoopController::class, 'updateCards'])->name('loops.cards.update');
    Route::post('/loops/{loop}/archive', [AdminLoopController::class, 'archive'])->name('loops.archive');
    Route::post('/loops/{loop}/restore', [AdminLoopController::class, 'restore'])->name('loops.restore');
    // Le configurateur de presets (TASK-1090). Etend l'ecran de composition de
    // TASK-1083 ; il ne le remplace pas.
    Route::get('/loops/{loop}/configure', [AdminLoopController::class, 'configure'])->name('loops.configure');
    Route::post('/loops/{loop}/compose', [AdminLoopController::class, 'composeCards'])->name('loops.compose');
    Route::post('/loops/{loop}/preset', [AdminLoopController::class, 'applyPreset'])->name('loops.preset.apply');

    // TASK-1616 — les PLUGINS d'une Boucle, a cote des Cards mais jamais
    // confondus avec elles. Le controleur est partage avec la surface
    // `/org` : `adminScope` ne change QUE la portee (un SuperAdmin agit hors
    // de son Organization), jamais l'autorisation — celle-ci est
    // `loop_plugins.configure`, plus le gate de disponibilite Organization.
    Route::put('/loops/{loop}/plugins/{plugin}', [LoopPluginController::class, 'update'])
        ->defaults('adminScope', true)->name('loops.plugins.update');
    Route::get('/loops/{loop}/plugins/{plugin}/configurer', [LoopPluginController::class, 'configure'])
        ->defaults('adminScope', true)->name('loops.plugins.configure');
    Route::put('/loops/{loop}/plugins/{plugin}/configurer', [LoopPluginController::class, 'saveConfiguration'])
        ->defaults('adminScope', true)->name('loops.plugins.configure.update');
    Route::delete('/loops/{loop}', [AdminLoopController::class, 'destroy'])->name('loops.destroy');

    // Outils
    // TASK-1631 — assign-data reconstruit sur `DatasetRegistry`. Le detail a
    // une route CANONIQUE par dataset (`{dataset}`) : les compteurs du
    // tableau sont desormais de vrais liens, pas un `window.open` fabrique en
    // JavaScript — ce qui les rend testables cote serveur. Les deux etapes
    // qui engagent quelque chose (preview, assign) sont en POST.
    // TASK-1785 — l'import d'articles depuis un flux RSS WordPress.
    //
    // Dans le groupe `['auth', 'admin']` : `AdminMiddleware` exige `is_admin`
    // et rend 403 sinon, en LECTURE comme en ECRITURE.
    //
    // `charger` et `importer` sont en POST et portent donc le jeton CSRF. Un
    // `charger` en GET aurait permis de declencher une requete sortante depuis
    // un lien — une porte SSRF ouverte par la methode elle-meme.
    Route::get('/outils/import-rss', [AdminRssImportController::class, 'index'])->name('outils.import-rss');
    Route::post('/outils/import-rss/charger', [AdminRssImportController::class, 'charger'])
        ->middleware('throttle:10,1')
        ->name('outils.import-rss.charger');
    Route::post('/outils/import-rss/importer', [AdminRssImportController::class, 'importer'])
        ->middleware('throttle:20,1')
        ->name('outils.import-rss.importer');
    // Le parametre s'appelle `organizationId`, et NON `organization` : ce
    // dernier nom est RESERVE par `ResolveUrlOrganization`, qui le lit comme un
    // slug de tenant et rend 404 quand il n'en est pas un. Mesure du 08/11 — la
    // route matchait (verifie au routeur) mais le pipeline rendait 404, et le
    // selecteur de Boucle restait vide a l'ecran sans la moindre erreur.
    Route::get('/outils/import-rss/boucles/{organizationId}', [AdminRssImportController::class, 'boucles'])
        ->name('outils.import-rss.boucles');

    // TASK-1873 — console d'optimisation des images, `/admin/images`.
    // Composant Livewire pleine page. SuperAdmin : groupe `admin` (`is_admin`,
    // 403 sinon), `AdminMiddleware` persistant pour les requetes Livewire, et
    // garde `boot()` dans le composant. « Optimiser » enregistre un lot et le
    // MET EN FILE : aucune conversion dans la requete.
    Route::get('/images', ImageOptimizer::class)->name('images');

    // TASK-1909 — console « Files d'attente » : supervision du worker planifie
    // `queue:work database` (AGENTS.md section 16). Composant Livewire pleine
    // page, SuperAdmin (groupe `admin` + garde `boot()`), meme modele que
    // `/admin/images`.
    Route::get('/outils/files-attente', QueueConsole::class)->name('outils.files-attente');

    // TASK-1875 — lot MANUEL : UNE image par requete, enchainees par le
    // navigateur du SuperAdmin (PROD sans worker). CSRF du groupe `web`,
    // `auth` + `admin` du groupe, debit borne a une requete par seconde.
    Route::post('/images/manual/{batch}/step', AdminImageManualStepController::class)
        ->middleware('throttle:60,1')
        ->name('images.manual.step');

    // TASK-1790 — le parcours individuel : source -> articles -> fiche.
    //
    // Trois composants Livewire plein-ecran, meme motif que `OrganizationFeed`/
    // `MyFeedPosts` ailleurs dans ce depot (`Route::get(chemin, Composant::class)`).
    // L'ecran en lot ci-dessus reste intact et inchange : ce sont deux parcours
    // qui coexistent, pas une refonte.
    Route::get('/outils/import-rss/sources', RssSources::class)->name('outils.import-rss.sources');
    Route::get('/outils/import-rss/sources/{rssSource}', RssSourceArticles::class)
        ->name('outils.import-rss.sources.show');
    Route::get('/outils/import-rss/articles/{rssSourceArticle}', RssArticleFiche::class)
        ->name('outils.import-rss.articles.show');
    // TASK-1792 — l'historique editorial, toutes sources, toutes Organizations.
    Route::get('/outils/import-rss/historique', RssEditorialHistory::class)
        ->name('outils.import-rss.historique');

    Route::get('/outils/assign-data', [AdminAssignDataController::class, 'index'])->name('outils.assign-data');
    Route::get('/outils/assign-data/{dataset}', [AdminAssignDataController::class, 'detail'])->name('outils.assign-data.detail');
    Route::post('/outils/assign-data/preview', [AdminAssignDataController::class, 'preview'])->name('outils.assign-data.preview');
    Route::post('/outils/assign-data/assign', [AdminAssignDataController::class, 'assign'])->name('outils.assign-data.assign');
    // TASK-1928 — « Assigner liens URL » : le type des « Autres liens » des
    // profils, toutes Organizations. L'apercu du lot est un GET : il n'ecrit
    // rien, et un refus de validation a l'ecriture peut y revenir.
    Route::get('/outils/assign-links-type', [AdminAssignLinksTypeController::class, 'index'])->name('outils.assign-links-type');
    Route::post('/outils/assign-links-type/update', [AdminAssignLinksTypeController::class, 'update'])->name('outils.assign-links-type.update');
    Route::get('/outils/assign-links-type/preview', [AdminAssignLinksTypeController::class, 'preview'])->name('outils.assign-links-type.preview');
    Route::post('/outils/assign-links-type/apply', [AdminAssignLinksTypeController::class, 'apply'])->name('outils.assign-links-type.apply');
    // TASK-1740 — diagnostiquer le Push et s'envoyer une notification de test.
    //
    // Dans le groupe `admin`, donc reserve a l'administration. L'outil
    // n'envoie qu'aux appareils de la personne qui CLIQUE : on ne peut tester
    // que sur un telephone qu'on tient dans la main, jamais reveiller celui de
    // quelqu'un d'autre — garde structurelle demandee par MASTER, et non une
    // liste d'autorisation a tenir a jour.
    Route::get('/outils/test-notification', [AdminTestNotificationController::class, 'index'])->name('outils.test-notification');
    Route::post('/outils/test-notification', [AdminTestNotificationController::class, 'send'])->middleware('throttle:10,1')->name('outils.test-notification.send');

    // TASK-1745 (recette Cyril, 03/11) — retirer UN appareil du serveur, pour
    // pouvoir rejouer le parcours d'abonnement. Outil de recette : le
    // controleur refuse hors `local`, en plus de la politique des comptes de
    // recette. La garde est dans le CONTROLEUR, pas dans la declaration de
    // route : un 404 y est rendu hors `local`.
    Route::post('/outils/test-notification/oublier', [AdminTestNotificationController::class, 'forget'])
        ->middleware('throttle:10,1')
        ->name('outils.test-notification.forget');

    // TASK-1744 (demande Cyril, 02/11) — LIRE les notifications emises et en
    // rejouer une. Distinct du cockpit T1380, qui COMPTE et ne nomme
    // personne : voir le docblock du controleur pour pourquoi l'un n'absorbe
    // pas l'autre.
    //
    // Le rejeu est limite en frequence comme l'outil de test : il declenche
    // un envoi reel vers un appareil.
    Route::get('/outils/notifications', [AdminNotificationInspectorController::class, 'index'])->name('outils.notifications');
    Route::post('/outils/notifications/{notification}/rejouer', [AdminNotificationInspectorController::class, 'replay'])
        ->middleware('throttle:10,1')
        ->name('outils.notifications.replay');

    // TASK-1820 puis TASK-1821 — « Appareils Push ».
    //
    // T1820 bornait cet ecran au compte CONNECTE. L'arbitrage T1821 l'ouvre a
    // TOUS les abonnements, tous comptes confondus : c'etait le besoin reel
    // (un abonnement cree sous un autre compte, via tunnel, restait invisible
    // sans que ce soit un defaut).
    //
    // L'URL ne change pas — decision produit : un seul ecran, pas deux. En
    // revanche la garde se DURCIT, parce que l'ecran lit et peut retirer les
    // donnees d'autrui : `can:superadmin-push-all-devices` s'ajoute a
    // `['auth','admin']` et exclut, HORS local, tout compte de demonstration
    // (`.test`) meme porteur de `is_admin=true`.
    Route::middleware('can:superadmin-push-all-devices')->group(function () {
        Route::get('/outils/mes-appareils-push', [AdminMyPushDevicesController::class, 'index'])->name('outils.my-push-devices');
        Route::delete('/outils/mes-appareils-push/{subscription}', [AdminMyPushDevicesController::class, 'destroy'])
            ->middleware('throttle:10,1')
            ->name('outils.my-push-devices.destroy');
    });
    // TASK-1882 — clonage d'un compte (et de ses billets) vers une autre Organization.
    Route::get('/outils/clonage-de-comptes', [AdminAccountCloneController::class, 'index'])->name('outils.clonage-de-comptes');
    Route::post('/outils/clonage-de-comptes', [AdminAccountCloneController::class, 'store'])->name('outils.clonage-de-comptes.store');
    Route::get('/outils/fix-categories', [AdminOutilsController::class, 'fixCategories'])->name('outils.fix-categories');
    Route::post('/outils/fix-categories', [AdminOutilsController::class, 'doFixCategories'])->name('outils.fix-categories.do');

    // TASK-1630 — « Nettoyage des Dossiers » : diagnostiquer et purger les
    // arborescences legacy. Trois temps, et les deux qui engagent quelque
    // chose sont en POST : la previsualisation porte une selection et ne doit
    // pas etre rejouable depuis un historique, la purge est irreversible.
    // TASK-1632 — cockpit « Integrite des donnees ». DEUX routes, toutes
    // deux en GET : cet outil ne mute rien. Rattacher se fait dans
    // assign-data, purger dans le nettoyage des Dossiers.
    Route::get('/outils/integrite-donnees', [AdminDataIntegrityController::class, 'index'])->name('outils.integrite');
    Route::get('/outils/integrite-donnees/{check}', [AdminDataIntegrityController::class, 'detail'])->name('outils.integrite.detail');

    Route::get('/outils/dossiers', [AdminDossierCleanupController::class, 'index'])->name('outils.dossiers');
    Route::post('/outils/dossiers/preview', [AdminDossierCleanupController::class, 'preview'])->name('outils.dossiers.preview');
    Route::post('/outils/dossiers/purge', [AdminDossierCleanupController::class, 'purge'])->name('outils.dossiers.purge');

    // TASK-1646, T1648, T1649 puis T1650 — Scenario Manager.
    //
    // La bibliotheque et le Preview LISENT, et un test le prouve encore. Ce
    // qui a change en T1649, c'est qu'il existe desormais des routes qui
    // ECRIVENT : elles sont listees une par une, et le test verifie que
    // l'ensemble des routes mutantes est EXACTEMENT celui-la. T1650 en ajoute
    // quatre — approbation, chargement, reinitialisation, retrait — et porte
    // le total a neuf. La Capture arrive plus tard.
    //
    // `nouveau` est declaree avant `{version}` par lisibilite ; la contrainte
    // `whereUuid` suffirait a les distinguer.
    Route::get('/outils/scenarios', [AdminScenarioManagerController::class, 'index'])->name('outils.scenarios');
    // Comprendre un scenario AVANT qu'une Organization n'existe (CDC 11.1) ne
    // doit rien ecrire : le Preview lit le document, il ne le charge pas.
    // `whereUuid` dit au ROUTEUR ce que le modele sait deja : `HasUuids`
    // refuse une valeur non-UUID dans `resolveRouteBindingQuery()` et leve un
    // `ModelNotFoundException` AVANT toute requete SQL. Mesure faite dans les
    // deux moteurs : sans cette contrainte, `/scenarios/pas-un-uuid` rend
    // deja 404, pas le SQLSTATE 22P02 qu'une colonne `uuid` native donnerait
    // a un binding non garde. La contrainte est donc une redondance ASSUMEE —
    // elle rend le refus lisible a l'endroit ou l'URL est declaree, et elle
    // tiendrait encore si le modele perdait `HasUuids`.
    Route::get('/outils/scenarios/nouveau', [AdminScenarioManagerController::class, 'create'])->name('outils.scenarios.create');
    Route::post('/outils/scenarios', [AdminScenarioManagerController::class, 'store'])->name('outils.scenarios.store');
    Route::get('/outils/scenarios/{version}', [AdminScenarioManagerController::class, 'show'])
        ->whereUuid('version')
        ->name('outils.scenarios.show');
    Route::get('/outils/scenarios/{version}/editer', [AdminScenarioManagerController::class, 'edit'])
        ->whereUuid('version')
        ->name('outils.scenarios.edit');
    Route::get('/outils/scenarios/{version}/export', [AdminScenarioManagerController::class, 'export'])
        ->whereUuid('version')
        ->name('outils.scenarios.export');
    Route::put('/outils/scenarios/{version}', [AdminScenarioManagerController::class, 'update'])
        ->whereUuid('version')
        ->name('outils.scenarios.update');
    Route::post('/outils/scenarios/{version}/dupliquer', [AdminScenarioManagerController::class, 'duplicate'])
        ->whereUuid('version')
        ->name('outils.scenarios.duplicate');
    Route::post('/outils/scenarios/{version}/valider', [AdminScenarioManagerController::class, 'validateDocument'])
        ->whereUuid('version')
        ->name('outils.scenarios.validate');
    Route::delete('/outils/scenarios/{version}', [AdminScenarioManagerController::class, 'destroy'])
        ->whereUuid('version')
        ->name('outils.scenarios.destroy');

    // TASK-1650 — le cycle de vie. `approuver` est l'ETAPE HUMAINE du CDC 12.2,
    // seule porte vers un Load ; `retirer` detruit une sandbox et non la
    // definition, ce qui en fait un geste distinct de `destroy` (CDC 14.3).
    // TASK-1651 — l'editeur VISUEL borne : General, Personnes, Boucles,
    // Membres. Neuf gestes, tous passant par le meme chemin d'ecriture du
    // controleur, donc par `ScenarioVersionWriter` puis par le Validator
    // complet. Le mode JSON de T1649 reste disponible et edite le MEME
    // document.
    Route::get('/outils/scenarios/{version}/visuel', [AdminScenarioManagerController::class, 'visual'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual');
    Route::put('/outils/scenarios/{version}/visuel/general', [AdminScenarioManagerController::class, 'updateGeneral'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.general');
    Route::post('/outils/scenarios/{version}/visuel/personnes', [AdminScenarioManagerController::class, 'storePerson'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.person.store');
    Route::put('/outils/scenarios/{version}/visuel/personnes/{cle}', [AdminScenarioManagerController::class, 'updatePerson'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.person.update');
    Route::delete('/outils/scenarios/{version}/visuel/personnes/{cle}', [AdminScenarioManagerController::class, 'destroyPerson'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.person.destroy');
    Route::post('/outils/scenarios/{version}/visuel/boucles', [AdminScenarioManagerController::class, 'storeLoop'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.loop.store');
    Route::put('/outils/scenarios/{version}/visuel/boucles/{cle}', [AdminScenarioManagerController::class, 'updateLoop'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.loop.update');
    Route::delete('/outils/scenarios/{version}/visuel/boucles/{cle}', [AdminScenarioManagerController::class, 'destroyLoop'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.loop.destroy');
    Route::put('/outils/scenarios/{version}/visuel/membres', [AdminScenarioManagerController::class, 'updateMembership'])
        ->whereUuid('version')
        ->name('outils.scenarios.visual.membership');

    Route::get('/outils/scenarios/{version}/approbation', [AdminScenarioManagerController::class, 'approval'])
        ->whereUuid('version')
        ->name('outils.scenarios.approval');
    Route::post('/outils/scenarios/{version}/approuver', [AdminScenarioManagerController::class, 'approve'])
        ->whereUuid('version')
        ->name('outils.scenarios.approve');
    Route::post('/outils/scenarios/{version}/charger', [AdminScenarioManagerController::class, 'load'])
        ->whereUuid('version')
        ->name('outils.scenarios.load');
    Route::post('/outils/scenarios/{version}/reinitialiser', [AdminScenarioManagerController::class, 'reset'])
        ->whereUuid('version')
        ->name('outils.scenarios.reset');
    Route::post('/outils/scenarios/{version}/retirer', [AdminScenarioManagerController::class, 'removeSandbox'])
        ->whereUuid('version')
        ->name('outils.scenarios.remove');

    // TASK-1653 — capturer l'etat actuel d'une sandbox.
    //
    // DEUX routes, et la separation est le contrat : le GET ouvre l'ecran et
    // n'ecrit rien ; le POST cree la version, et seulement sur un geste humain
    // explicite. Une seule route qui ferait les deux transformerait « ouvrir
    // pour comprendre » en « creer sans avoir lu ».
    Route::get('/outils/scenarios/{version}/capturer', [AdminScenarioManagerController::class, 'capturePreview'])
        ->whereUuid('version')
        ->name('outils.scenarios.capture');
    Route::post('/outils/scenarios/{version}/capturer', [AdminScenarioManagerController::class, 'captureStore'])
        ->whereUuid('version')
        ->name('outils.scenarios.capture.store');

    // TASK-1654 — « Voir en tant que persona ». La SORTIE est declaree hors de
    // ce groupe : pendant le mode, `Auth::user()` est le persona, et
    // `AdminMiddleware` enfermerait l'operateur dans le mode.
    Route::get('/outils/scenarios/{version}/personas', [AdminScenarioPersonaController::class, 'index'])
        ->whereUuid('version')
        ->name('outils.scenarios.personas');
    Route::post('/outils/scenarios/{version}/personas', [AdminScenarioPersonaController::class, 'enter'])
        ->whereUuid('version')
        ->name('outils.scenarios.personas.enter');

    // Stats
    Route::get('/stats/login-history', [AdminController::class, 'loginHistory'])->name('stats.login-history');
    Route::get('/stats/login-history/user/{user}', [AdminController::class, 'loginHistoryUser'])->name('stats.login-history.user');
    // TASK-1950 C11 — appareils qui utilisent BouclePro en appli.
    Route::get('/stats/app', [AdminAppStatsController::class, 'index'])->name('stats.app');
});

Route::get('/admin/back-to-admin', [AdminController::class, 'backToAdmin'])
    ->middleware('auth')
    ->name('admin.back-to-admin');

// TASK-1654 — quitter le mode persona. POST + CSRF : c'est une bascule
// d'identite, pas une navigation. Hors du groupe `admin` pour la meme raison
// que `back-to-admin` ci-dessus — pendant le mode, le compte connecte N'EST PAS
// administrateur, et le middleware `admin` rendrait la sortie inatteignable.
// L'autorisation ne vient donc pas du privilege courant mais de l'existence
// d'un mode persona valide, que le service revalide.
Route::post('/admin/outils/scenarios/persona/sortir', [AdminScenarioPersonaController::class, 'exit'])
    ->middleware('auth')
    ->name('admin.outils.scenarios.personas.exit');

// Organization route constraint
$organizationConstraint = '(?!login|register|admin|api|sitemap|search|explorer|profile|password|membres|echanges|partenaires|partners|boucles|loops)[a-z0-9][a-z0-9\-]*';

// Organization-prefixed routes (/org/{organization}/...) — en parallèle des routes legacy /{community}
Route::prefix('/org/{organization}')
    // TASK-1749 — `organization.maintenance` est pose JUSTE APRES `organization`,
    // qui resout le tenant, et AVANT `auth` : une Organization fermee doit le
    // dire aussi a un visiteur anonyme, pas l'envoyer d'abord se connecter.
    //
    // Il reste donc actif sur `organization.home`, la vitrine publique, qui
    // retire `auth` et `organization.member` mais garde ces deux-la.
    //
    // `/org/{slug}/login` n'est PAS dans ce groupe (il vit avec les routes
    // d'invites) : il reste joignable, sans quoi un SuperAdmin non connecte ne
    // pourrait pas s'authentifier pour venir voir.
    ->middleware(['web', 'organization', 'organization.maintenance', 'auth', 'organization.member'])
    ->where(['organization' => $organizationConstraint])
    ->name('organization.')
    ->group(function () {
        Route::get('/', [OrganizationLandingController::class, '__invoke'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('home');
        // TASK-1891 (Cyril, 23/11) — desinscription de la newsletter SCOPEE a
        // l'organisation du membre. Lien SIGNE, sans connexion (comme
        // `/newsletter/desinscription/{compte}`, garde pour les lettres deja
        // parties) ; le compte doit appartenir a cette organisation.
        Route::get('/newsletter/desinscription/{compte}', [NewsletterSubscriptionController::class, 'show'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe');
        Route::post('/newsletter/desinscription/{compte}', [NewsletterSubscriptionController::class, 'destroy'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe.confirm');
        Route::post('/newsletter/desinscription/{compte}/annuler', [NewsletterSubscriptionController::class, 'resubscribe'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('newsletter.unsubscribe.undo');
        // TASK-1925 R3 — desinscription des relances, scopee a l'organisation du membre.
        Route::get('/relances/desinscription/{compte}', [RelanceSubscriptionController::class, 'show'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe');
        Route::post('/relances/desinscription/{compte}', [RelanceSubscriptionController::class, 'destroy'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe.confirm');
        Route::post('/relances/desinscription/{compte}/annuler', [RelanceSubscriptionController::class, 'resubscribe'])->withoutMiddleware(['auth', 'organization.member'])->middleware(['signed', 'throttle:30,1'])->whereUuid('compte')->name('relances.unsubscribe.undo');
        // TASK-1442 — SW-8a : la surface publique du Shell Welcome (lecture pure + premier geste). Distincte du Shell membre.
        Route::get('/shell', [GuestShellController::class, 'show'])->middleware('throttle:60,1')->name('shell.show');
        Route::post('/shell/message', [GuestShellController::class, 'message'])->middleware('throttle:30,1')->name('shell.message');
        // TASK-1700 — l'opt-out qui manquait a « A propos », exactement comme
        // aux trois routes de TASK-1698.
        //
        // Le groupe `/org/{organization}` est FERME PAR DEFAUT : une route
        // publique doit s'en extraire. `git log -L` sur cette ligne ne montre
        // que T371 (28/06, « org-scoped about page ») et T1450 : **jamais
        // T1692**, dont le middleware de groupe l'a refermee collateralement.
        // T1489 l'avait consigne noir sur blanc — « aucune n'a recu de decision
        // INDIVIDUELLE ».
        //
        // Le signe le plus net que la fermeture n'etait pas voulue : le CTA de
        // cette page est « Rejoindre », et `discovery-bottom-nav` — la barre
        // basse des pages de DECOUVERTE, montee « que l'on soit connecte ou
        // non » — y mene en premiere position. Deux dispositifs destines a
        // quelqu'un qui ne connait pas encore le produit, derriere un mur de
        // connexion.
        //
        // La frontiere d'acces n'est pas perdue pour autant : elle passe dans
        // le controleur, ou `OrganizationFlowchartController` a deja mis la
        // sienne — Organization inactive -> 404, Organization non publique et
        // visiteur anonyme -> login borne. Elle y est MEILLEURE qu'avant, car
        // `about()` ne regardait pas `is_public` du tout.
        Route::get('/about', [OrganizationLandingController::class, 'about'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('about');

        // TASK-1737 — l'ecran d'installation, VU DEPUIS UNE ORGANIZATION.
        //
        // Le meme gabarit que la route globale `/installer`, mais atteint sans
        // quitter le prefixe du tenant. La CI de TASK-1737 a rougi exactement
        // la-dessus : `TASK1699OfshHomepageThemeTest` et `TASK1700AboutOfshTest`
        // gardent qu'AUCUN lien d'une surface Organization-scoped ne mene a une
        // route globale, et le bandeau d'installation en servait une.
        //
        // Ce n'etait pas qu'une doctrine. Depuis la landing OFSH, « Installer »
        // menait au `/installer` global, dont le retour pointait sur `url('/')`
        // — qui redirige vers `/org/main`. La personne changeait de TENANT en
        // voulant simplement revenir. Meme classe que les neuf liens de T1697.
        //
        // Publique, donc elle s'extrait du groupe comme `home` et `about` :
        // installer l'application ne demande pas d'etre membre.
        // Un CONTROLEUR, pas une `Route::view()` : celle-ci n'a aucune garde,
        // et rendait 200 pour une Organization non publique dont `/about`
        // rend 302 — l'ecran ne divulguait rien du tenant, mais confirmait son
        // existence. `installer()` recopie les deux gardes de `about()`, et un
        // test exige que les deux routes rendent le meme statut.
        Route::get('/installer', [OrganizationLandingController::class, 'installer'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('pwa.install');
        // TASK-1450 — Workshop domain foundation : la page PUBLIQUE d'un atelier publie de CETTE Organization (404 sinon). Pas de Shell ici.
        Route::get('/ateliers/{workshop}', [WorkshopPageController::class, 'show'])->name('workshop.show')->where('workshop', '[a-z0-9][a-z0-9\-]{2,79}');
        // TASK-1452 (B4-B) : « je choisis cette session » — geste Guest (interet != inscription), throttle anti-rafale.
        Route::post('/ateliers/{workshop}/sessions/{session}/interest', [WorkshopInterestController::class, 'select'])->middleware('throttle:30,1')->name('workshop.session.interest')->where('workshop', '[a-z0-9][a-z0-9\-]{2,79}')->whereUuid('session');
        Route::delete('/ateliers/{workshop}/sessions/{session}/interest', [WorkshopInterestController::class, 'withdraw'])->middleware('throttle:30,1')->name('workshop.session.interest.withdraw')->where('workshop', '[a-z0-9][a-z0-9\-]{2,79}')->whereUuid('session');
        // TASK-1453 : « je confirme ma participation » — geste MEMBRE (auth) ; l'email verifie et la meme Organization sont exiges par le controller.
        Route::post('/ateliers/{workshop}/sessions/{session}/register', [WorkshopRegistrationController::class, 'register'])->middleware(['auth', 'throttle:30,1'])->name('workshop.session.register')->where('workshop', '[a-z0-9][a-z0-9\-]{2,79}')->whereUuid('session');
        Route::delete('/ateliers/{workshop}/sessions/{session}/register', [WorkshopRegistrationController::class, 'cancel'])->middleware(['auth', 'throttle:30,1'])->name('workshop.session.register.cancel')->where('workshop', '[a-z0-9][a-z0-9\-]{2,79}')->whereUuid('session');
        // TASK-1349 — publique UNIQUEMENT sur opt-in explicite. Sans opt-in,
        // ou sans version active, la route rend 404 : publiquement, la
        // ressource n'existe pas.
        Route::get('/constitution', [MyceliumController::class, 'organization'])->name('constitution');
        // TASK-1904 — point d'entree unique des signalements de l'organisation.
        // L'ancienne adresse redirige DANS ce groupe (meme garde membre : aucun
        // oracle d'existence, aucune liste).
        Route::get('/report', [BugReportController::class, 'index'])->name('bug-reports.index');
        Route::permanentRedirect('/bugs', '/org/{organization}/report')->name('bug-reports.legacy');

        // TASK-1608 — la carte interactive de l'Organization.
        //
        // PUBLIQUE, comme la landing et pour la meme raison : elle explique le
        // produit et sert de porte d'entree graphique. Elle n'ouvre aucune
        // divulgation pour autant — `FlowchartGraph` consomme `VisibleLoops`,
        // qui exige un `User` du tenant visite. Un invite recoit le graphe
        // structurel et ZERO Boucle reelle.
        //
        // Pas de route globale `/flowchart` : le mandat la reserve a une
        // necessite demontree, et il n'y en a pas — une carte hors
        // Organization n'aurait ni charte, ni Boucles, ni sens.

        // TASK-1698 — l'opt-out qui MANQUAIT depuis l'origine.
        //
        // Le groupe `/org/{organization}` est FERME PAR DEFAUT
        // (`auth` + `organization.member`) : une route publique doit s'en
        // extraire, comme le font `home` et `mentions-legales`. Les trois
        // routes ci-dessous ont ete ecrites publiques, DOCUMENTEES publiques
        // et munies de leur garde propre — mais sans cette ligne. Le groupe
        // les a refermees en silence.
        //
        // Mesure : les lignes concernees n'ont jamais ete touchees que par
        // leurs TASK creatrices (T1604, T1608, T1613). T1692 est arrive
        // apres, a constate la fermeture, et a ecrit un test qui l'epingle
        // comme une decision — « ses deux destinations de pied ne le sont
        // plus ». C'etait un accident, pas un arbitrage.
        Route::get('/flowchart', OrganizationFlowchartController::class)
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('flowchart');

        // TASK-1602 — les mentions legales servies DANS le contexte de
        // l'Organization : MEME vue, donc contenu unique, jamais duplique.
        // Seuls la marque, la charte et la navigation changent, parce que le
        // groupe `/org/{organization}` lie deja l'Organization courante.
        // Mesure avant correctif : en invite, `/mentions-legales` depuis
        // `launchpals` rendait 7 occurrences « BouclePro » et 0 « LaunchPals ».
        Route::view('/mentions-legales', 'mentions-legales')
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('mentions-legales');

        // TASK-1898 / TASK-1903 — confidentialite, suppression de compte et
        // securite des enfants servies DANS le contexte de l'Organization :
        // MEME vue (centre institutionnel) en mode cible, contenu unique.
        Route::view('/confidentialite', 'mentions-legales', ['focus' => 'confidentialite'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('confidentialite');
        Route::view('/suppression-de-compte', 'mentions-legales', ['focus' => 'suppression-compte'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('suppression-de-compte');
        Route::view('/securite-enfants', 'mentions-legales', ['focus' => 'securite-enfants'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('securite-enfants');

        // TASK-1939 (demande Cyril, 08/12) — presentation de l'application Android (Google Play),
        // publique comme les pages legales : lien de la newsletter google_play_info et du pied de page.
        Route::view('/app', 'app-google-play')
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('app');

        // TASK-1613 — l'explorateur Open Source servi DANS le contexte de
        // l'Organization, exactement comme les mentions legales ci-dessus :
        // MEME controleur, MEME vue, MEME instantane. Rien n'est duplique.
        //
        // Le contenu ne depend d'aucun tenant — c'est le depot du produit —
        // mais l'URL, elle, doit rester coherente avec la page d'ou l'on
        // vient : un visiteur de `/org/launchpals` ne doit pas etre ejecte
        // a la racine du site pour lire cette page. La route globale
        // subsiste pour les surfaces qui n'EXPRIMENT pas d'Organization
        // (`/login`, `/about`), et `organizationScopedUrl()` choisit entre
        // les deux — jamais un tenant devine par defaut (borne TASK-1602).
        Route::get('/open-source', [OpenSourceController::class, 'page'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('open-source');

        // TASK-1604 — Mycelium servi DANS le contexte de l'Organization.
        //
        // MEME controleur, MEME vue, MEMES donnees : `MyceliumController@index`
        // lit la Constitution plateforme et la liste des Organizations qui ont
        // choisi de publier. Rien n'est duplique, et le PERIMETRE DES DONNEES ne
        // bouge pas — un test compare explicitement les deux surfaces.
        //
        // Ce qui change est l'enveloppe : URL, navigation et charte, parce que le
        // groupe `/org/{organization}` lie deja l'Organization courante et que
        // `x-app-layout` s'y conforme.
        //
        // Mesure avant correctif : `/mycelium` en invite depuis `launchpals`
        // rendait 0 occurrence « LaunchPals » et 0 lien `/org/launchpals` ;
        // `/org/launchpals/mycelium` rendait 404.
        //
        // A ne pas confondre avec `/org/{organization}/constitution`, qui publie
        // la Constitution de CETTE Organization et reste 404 tant que personne ne
        // l'a explicitement rendue publique.
        Route::get('/mycelium', [MyceliumController::class, 'index'])
            ->withoutMiddleware(['auth', 'organization.member'])
            ->name('mycelium');

        // TASK-1749 — les portes d'AUTHENTIFICATION sortent de la garde de
        // maintenance, et c'est necessaire.
        //
        // Sans cette exemption, une Organization en maintenance rendait 503 sur
        // sa propre page de connexion : un SuperAdmin non connecte ne pouvait
        // plus s'authentifier pour venir voir ce qui s'y passe. Mesure du 04/11,
        // trouvee en eprouvant le correctif — j'avais cru a tort que ce
        // sous-groupe vivait hors du groupe prefixe.
        //
        // Un membre ordinaire peut donc s'y connecter aussi. Il rencontrera la
        // page de maintenance a la premiere surface qu'il demandera, ce qui dit
        // la meme chose au bon moment.
        Route::middleware('guest')
            ->withoutMiddleware(['auth', 'organization.member', 'organization.maintenance'])
            ->group(function () {
                Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
                Route::post('/login', [AuthenticatedSessionController::class, 'store']);
                Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
                Route::post('/register', [RegisteredUserController::class, 'store']);
                Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
                Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
                Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
                Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
            });

        Route::get('/abonnements', [SubscriptionController::class, 'orgIndex'])->name('subscriptions');

        // Boucles landing (guest-friendly, org-scoped explanation page)
        Route::get('/boucles', [HomeController::class, 'boucles'])->name('boucles.index');

        Route::middleware('auth')->group(function () {
            // TASK-1483 (P1 tenant) — le tableau de bord d'une Organization
            // repondait 200 a un membre d'une AUTRE Organization. Rien du
            // tenant vise n'y fuyait : la page ne montre que les donnees du
            // visiteur. Le defaut est ailleurs — elle les montrait sous
            // l'identite, le theme et le `header_javascript` d'un tenant dont
            // il n'est pas membre, en laissant croire qu'il y avait sa place.
            //
            // `explain` plutot que le 404 par defaut : la personne est
            // connectee et a tape ce slug elle-meme. Voir
            // `EnsureOrganizationMember`.
            // TASK-1829 — `organization.member.explain` (classe INDEPENDANTE),
            // plus `organization.member:explain` (meme classe, parametree) :
            // voir le docblock d'EnsureOrganizationMemberExplained.
            Route::middleware('organization.member.explain')
                ->withoutMiddleware(['organization.member'])
                ->group(function () {
                    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
                    Route::get('/dashboard/requests', [DashboardController::class, 'requests'])->name('dashboard.requests');
                    Route::get('/dashboard/requests/{serviceRequest}', [DashboardController::class, 'requestDetail'])->name('dashboard.requests.detail')->middleware('consume.org');
                    Route::get('/dashboard/services', [DashboardController::class, 'services'])->name('dashboard.services');
                    Route::get('/dashboard/services/{service}', [DashboardController::class, 'serviceDetail'])->name('dashboard.services.detail')->middleware('consume.org');
                });
            Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

            Route::middleware('profile.complete')->group(function () {
                Route::get('/services/create', [ServiceController::class, 'create'])->name('services.create');
                Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
                Route::post('/services/ai-formulate', [ServiceController::class, 'formulate'])->name('services.ai-formulate');
                Route::get('/services/{service}/publiee', [ServiceController::class, 'created'])->middleware('consume.org')->name('services.created')->whereUuid('service');
            });
            Route::get('/services/{service}/edit', [ServiceController::class, 'edit'])->middleware('consume.org')->name('services.edit');
            Route::put('/services/{service}', [ServiceController::class, 'update'])->middleware('consume.org')->name('services.update');
            Route::delete('/services/{service}', [ServiceController::class, 'destroy'])->middleware('consume.org')->name('services.destroy');
            Route::patch('/services/{service}/statut', [ServiceController::class, 'changerStatut'])->middleware('consume.org')->name('services.status');

            Route::middleware('profile.complete')->group(function () {
                Route::get('/requests/create', [RequestController::class, 'create'])->name('requests.create');
                Route::post('/requests', [RequestController::class, 'store'])->name('requests.store');
                Route::post('/requests/ai-formulate', [RequestController::class, 'formulate'])->name('requests.ai-formulate');
            });
            Route::get('/requests/{request}/edit', [RequestController::class, 'edit'])->middleware('consume.org')->name('requests.edit');
            Route::put('/requests/{request}', [RequestController::class, 'update'])->middleware('consume.org')->name('requests.update');
            Route::delete('/requests/{request}', [RequestController::class, 'destroy'])->middleware('consume.org')->name('requests.destroy');

            Route::get('/transactions/export', [TransactionController::class, 'exportCsv'])->name('transactions.export');
            Route::post('/transactions', [TransactionController::class, 'orgStore'])->middleware('throttle:10,1')->name('transactions.store');
            Route::patch('/transactions/{transaction}/approve', [TransactionController::class, 'orgApprove'])->name('transactions.approve');
            Route::patch('/transactions/{transaction}/refuse', [TransactionController::class, 'orgRefuse'])->name('transactions.refuse');
            Route::patch('/transactions/{transaction}/resume', [TransactionController::class, 'orgResume'])->name('transactions.resume');
            Route::patch('/transactions/{transaction}/adjust', [TransactionController::class, 'orgAdjust'])->name('transactions.adjust');
            Route::patch('/transactions/{transaction}/cancel', [TransactionController::class, 'orgCancel'])->name('transactions.cancel');
            Route::patch('/transactions/{transaction}/complete', [TransactionController::class, 'orgComplete'])->name('transactions.complete');
            Route::patch('/transactions/{transaction}/confirm', [TransactionController::class, 'orgConfirm'])->name('transactions.confirm');
            Route::patch('/transactions/{transaction}/contest', [TransactionController::class, 'orgContest'])->name('transactions.contest');

            // TASK-1856 — meme limiteur NOMME que la route globale ci-dessus.
            Route::post('/transactions/{transaction}/review', [ReviewController::class, 'store'])->middleware('throttle:reviews')->middleware('consume.org')->name('reviews.store');

            Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
            // TASK-1693 bug AA — « Ecrire a cette personne », sur la surface de
            // l'Organization.
            //
            // Cette route n'existait QUE sans prefixe. Or `ResolveUrlOrganization`
            // est dans le groupe `web` global et lie l'Organization PAR DEFAUT
            // sur une URL non prefixee ; la redirection canonique, elle, ne
            // s'applique qu'aux URL d'UN SEUL segment (middleware:256), donc pas
            // a `/messages/with/{user}`. La garde inter-tenant de T1289 refusait
            // alors — a juste titre — et renvoyait vers la liste des messages.
            // D'ou « on arrive bien sur la Messagerie, mais on ne peut pas
            // ecrire ». Le defaut n'etait pas la garde, c'etait le LIEN.
            Route::get('/messages/with/{user}', [MessageController::class, 'orgShowWithUser'])->name('messages.with');
            // TASK-1704 — meme raison d'ordre que sur la surface courte.
            Route::get('/messages/{transaction}/pieces/{message}', [MessageAttachmentController::class, 'orgDownload'])->name('messages.attachments.download');
            Route::get('/messages/{transaction}/pieces/{message}/apercu', [MessageAttachmentController::class, 'orgPreview'])->name('messages.attachments.preview');
            Route::get('/messages/{transaction}', [MessageController::class, 'orgShow'])->name('messages.show');

            Route::get('/points', [PointController::class, 'index'])->name('points.index');
            Route::post('/points/invitation', [PointController::class, 'sendInvitation'])->middleware('throttle:10,1')->middleware('consume.org')->name('points.invitation.send');
            Route::get('/invitations', [InvitationController::class, 'index'])->name('invitations.index');

            Route::get('/favorites', [FavoriteController::class, 'index'])->name('favorites.index');
            Route::post('/favorites/{service}/toggle', [FavoriteController::class, 'toggle'])->middleware('throttle:30,1')->middleware('consume.org')->name('favorites.toggle');

            Route::get('/notifications', [NotificationCenterController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/read-all', [NotificationCenterController::class, 'readAll'])->middleware('throttle:30,1')->name('notifications.read-all');
            Route::get('/notifications/preferences', [NotificationPreferenceController::class, 'edit'])->name('notifications.preferences.edit');
            Route::post('/notifications/preferences', [NotificationPreferenceController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.update');
            Route::post('/notifications/preferences/newsletter', [NewsletterSubscriptionController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.newsletter.update');
            // TASK-1925 R3 — case « Relances » des preferences.
            Route::post('/notifications/preferences/relances', [RelanceSubscriptionController::class, 'update'])->middleware('throttle:30,1')->name('notifications.preferences.reminders.update');
            // TASK-1950 C11 — redemander les emails meme avec l'appli active.
            Route::post('/notifications/preferences/appli', [AppDeviceController::class, 'updatePreference'])->middleware('throttle:30,1')->name('notifications.preferences.appli.update');
            Route::post('/notifications/preferences/loops', [NotificationPreferenceController::class, 'updateLoopPreferences'])->middleware('throttle:30,1')->name('notifications.preferences.loops.update');
            // TASK-1877 — meme page « cet appareil », forme Organization.
            Route::get('/notifications/appareil', [NotificationDeviceController::class, 'edit'])->name('notifications.device.edit');
            Route::post('/notifications/appareil/test', [NotificationDeviceController::class, 'test'])->middleware('throttle:3,1')->name('notifications.device.test');
            Route::get('/diagnostic-pwa', [PwaDiagnosticController::class, 'show'])->name('pwa.diagnostic');
            Route::get('/diagnostic-pwa/verification-partage', [PwaDiagnosticController::class, 'verificationPartage'])->middleware('throttle:20,1')->name('pwa.diagnostic.partage');
            Route::post('/notifications/{notification}/read', [NotificationCenterController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
            Route::post('/notifications/{notification}/unread', [NotificationCenterController::class, 'markUnread'])->middleware('throttle:60,1')->name('notifications.unread');
            Route::post('/notifications/{notification}/open', [NotificationCenterController::class, 'open'])->middleware('throttle:60,1')->name('notifications.open');

            // TASK-1739 — meme trio que la forme globale ci-dessus. Declaree
            // ici parce que l'ecran de preferences existe sous les deux
            // formes : sans cela, le bloc « cet appareil » appellerait une
            // route absente depuis une page prefixee par l'Organization.
            Route::get('/notifications/push', [PushSubscriptionController::class, 'show'])->name('notifications.push.show');
            Route::post('/notifications/push', [PushSubscriptionController::class, 'store'])->middleware('throttle:60,1')->name('notifications.push.store');
            Route::delete('/notifications/push', [PushSubscriptionController::class, 'destroy'])->middleware('throttle:60,1')->name('notifications.push.destroy');

            Route::post('/reports/service/{service}', [ReportController::class, 'orgStoreService'])->middleware('throttle:5,1')->name('reports.service');
            Route::post('/reports/request/{serviceRequest}', [ReportController::class, 'orgStoreRequest'])->middleware('throttle:5,1')->name('reports.request');
            Route::post('/reports/user/{user}', [ReportController::class, 'orgStoreUser'])->middleware('throttle:5,1')->name('reports.user');
            Route::post('/report', [BugReportController::class, 'store'])->middleware('throttle:5,1')->name('bug-reports.store');

            Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
            // TASK-1824 — jumelle prefixee de `profile.security`. Voir la
            // note sur la forme nue.
            Route::get('/profile/secu', [ProfileController::class, 'security'])->name('profile.security');
            // TASK-1223 : « Mes usages IA » — transparence du ledger canonique,
            // scope strict user courant + Organization courante.
            Route::get('/profile/ai-usage', [UserAiUsageController::class, 'index'])->name('profile.ai-usage');
            Route::get('/profile/ai-usage/offers', [UserAiUsageController::class, 'offers'])->name('profile.ai-offers');
            Route::put('/profile', [ProfileController::class, 'update'])->middleware(HandlePrecognitiveRequests::class)->name('profile.update');
            // TASK-1749 — jumelle prefixee de `profile.avatar`. Voir la note
            // sur la forme nue.
            Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar');
            Route::patch('/profile/availability', [ProfileController::class, 'toggleAvailability'])->name('profile.availability');
            // TASK-1716 — voir la note sur la forme nue, ligne ~446 : cette
            // declaration est remplacee par la route globale `account.close`
            // de `routes/auth.php`.

            // Member AI Profile wizard
            Route::middleware('ai-profiles.enabled')->group(function () {
                Route::get('/agent-ia', [AgentIaController::class, 'index'])->name('agent-ia.index');
                Route::get('/agent-ia/edit', [AgentIaController::class, 'wizard'])->name('agent-ia.wizard');
                Route::get('/agent-ia/setup', [AgentIaController::class, 'setup'])->name('agent-ia.setup');
                Route::get('/agent-ia/test', [AgentIaController::class, 'test'])->name('agent-ia.test');
                Route::get('/agent-ia/echanges', [MemberAiProfileInteractionController::class, 'index'])->name('agent-ia.interactions');
                Route::get('/agent-ia/echanges/conversations', [MemberAiProfileConversationsController::class, 'index'])->middleware('consume.org')->name('agent-ia.conversations');
                Route::get('/agent-ia/echanges/conversations/{conversation}', [MemberAiProfileConversationsController::class, 'show'])->middleware('consume.org')->name('agent-ia.conversations.show');
            });

            Route::middleware('loops.enabled')->group(function () {
                // `no_store` : voir la route courte `loops.index` (TASK-1277).
                Route::get('/loops', [LoopController::class, 'index'])->middleware('cache.headers:no_store')->name('loops.index');
                // TASK-1801 correctif 05 — avant `/loops/{loop}` : un segment
                // litteral ne doit jamais tomber derriere la capture d'un
                // identifiant de Boucle.
                Route::get('/loops/derniers-messages', [LoopController::class, 'latestMessages'])->name('loops.latest-messages');
                // TASK-1885 C9 — recherche dans mes Boucles ; segment litteral avant `{loop}`.
                Route::get('/loops/recherche', [LoopController::class, 'search'])->middleware('throttle:60,1')->name('loops.search');
                Route::get('/loops/create', [LoopController::class, 'create'])->name('loops.create');
                // TASK-1827 — meme garde-fou : un segment litteral avant le
                // wildcard `{loop}`. Nom final : `organization.loops.articles`.
                Route::get('/loops/articles', [LoopArticlesController::class, 'index'])->name('loops.articles');
                Route::post('/loops', [LoopController::class, 'store'])->middleware('throttle:5,1')->name('loops.store');
                Route::get('/loops/{loop}', [LoopController::class, 'show'])->name('loops.show');
                // TASK-1865 — voir la route courte `loops.preview`.
                // TASK-1879 — export de la Veille (CSV, Excel, tableau imprimable/PDF).
                Route::get('/loops/{loop}/veille/export/{format}', LoopWatchExportController::class)
                    ->where('format', 'csv|xlsx|imprimer')
                    ->middleware(['throttle:20,1', 'cache.headers:no_store'])
                    ->name('loops.watch.export');
                Route::get('/loops/{loop}/apercu', [LoopController::class, 'preview'])->middleware('cache.headers:no_store')->name('loops.preview');
                // L'agenda de l'Organization. Voir la note sur la route courte :
                // depuis TASK-1656 il porte le geste de REPONSE a une invitation.
                Route::get('/agenda', [LoopEventAgendaController::class, 'index'])->name('events.agenda');
                // TASK-1706 — organiser depuis l'agenda. Declare AVANT la route de
                // reponse : « nouveau » ne doit pas etre lu comme un identifiant.
                Route::get('/agenda/nouveau', [LoopEventAgendaController::class, 'create'])->name('events.agenda.create');
                Route::post('/agenda', [LoopEventAgendaController::class, 'store'])
                    ->middleware('throttle:20,1')
                    ->name('events.agenda.store');
                Route::post('/agenda/{event}/repondre', [LoopEventAgendaController::class, 'respond'])
                    ->whereUuid('event')
                    ->name('events.agenda.respond');
                Route::get('/loops/{loop}/edit', [LoopController::class, 'edit'])->name('loops.edit');
                Route::put('/loops/{loop}', [LoopController::class, 'update'])->name('loops.update');
                Route::post('/loops/{loop}/join', [LoopController::class, 'join'])->middleware('profile.complete')->name('loops.join');
                Route::post('/loops/{loop}/leave', [LoopController::class, 'leave'])->name('loops.leave');
                // Archivage par le proprietaire (TASK-1086). Distinct de loops.update :
                // celle-ci refuse une Boucle archivee, ce qui rendrait la reactivation
                // inaccessible a la seule personne censee pouvoir la demander.
                Route::post('/loops/{loop}/archive', [LoopController::class, 'archive'])->name('loops.archive');
                Route::post('/loops/{loop}/reactivate', [LoopController::class, 'reactivate'])->name('loops.reactivate');
                Route::post('/loops/{loop}/join-requests', [LoopController::class, 'storeJoinRequest'])->middleware(['throttle:5,1', 'profile.complete'])->name('loops.join-requests.store');
                // TASK-1680 — versions org-scopees d'accepter/refuser une
                // demande : le panneau du cockpit admin (/admin/loops/{loop})
                // doit porter l'Organization de la Boucle dans l'URL, la ou
                // les routes courtes la resolvent du HOST — poster depuis la
                // plateforme y rendrait 404 sur la garde d'objet. Aucune
                // route GET : les demandes s'AFFICHENT dans le workspace et
                // dans le cockpit admin, jamais sur une page dediee.
                Route::post('/join-requests/{joinRequest}/accept', [LoopController::class, 'acceptJoinRequest'])->name('loop-join-requests.accept');
                Route::post('/join-requests/{joinRequest}/reject', [LoopController::class, 'rejectJoinRequest'])->name('loop-join-requests.reject');
                // TASK-1916 C4 — le proprietaire de la Boucle (ou l'admin d'Organization)
                // valide ou refuse l'envoi d'une demande d'aide dans la Boucle.
                Route::post('/help-relays/{relay}/approve', [HelpRequestRelayController::class, 'approve'])->name('help-relays.approve');
                Route::post('/help-relays/{relay}/reject', [HelpRequestRelayController::class, 'reject'])->name('help-relays.reject');
                Route::get('/loops/{loop}/invite', [LoopController::class, 'invite'])->name('loops.invite');
                Route::post('/loops/{loop}/invite/members', [LoopController::class, 'storeMembers'])->middleware('throttle:10,1')->name('loops.invite.members');
                Route::post('/loops/{loop}/invitations', [LoopInvitationController::class, 'store'])->middleware('throttle:10,1')->name('loops.invitations.store');
                Route::post('/loops/{loop}/members', [LoopController::class, 'addMember'])->name('loops.members.add');
                Route::post('/loops/{loop}/messages', [LoopController::class, 'storeMessage'])->name('loops.messages.store');
                Route::post('/loops/{loop}/ask-ai', [LoopController::class, 'askAi'])->middleware('throttle:5,1')->name('loops.ai');
                Route::post('/loops/{loop}/help-request/analyze', [LoopController::class, 'analyzeHelpIntention'])->name('loops.help-request.analyze');
                Route::post('/loops/{loop}/help-request/continue', [LoopController::class, 'prepareHelpRequest'])->name('loops.help-request.continue');
                Route::post('/loops/{loop}/knowledge', [LoopController::class, 'knowledge'])->middleware('throttle:5,1')->name('loops.knowledge.ask');
                // « Ecrire un article » depuis la Card Dossiers : un brouillon
                // lie d'un coup au Dossier racine ET a la Boucle, puis
                // l'editeur Blog existant. Contexte Organization seulement,
                // comme tout le systeme documentaire.
                Route::post('/loops/{loop}/dossier/articles', [LoopDossierArticleController::class, 'store'])->middleware('throttle:10,1')->name('loops.dossier.articles.store');
                // « Personnaliser ma Boucle » — l'ecran du proprietaire. Meme
                // service que l'administration (LoopPresetConfigurator), donc
                // memes gardes ; seul le langage change. Contexte Organization
                // seulement : la Boucle appartient a un tenant.
                Route::get('/loops/{loop}/outils', [LoopToolsController::class, 'index'])->name('loops.tools');
                // TASK-1476 — « Rattrape-moi depuis… » : lecture pure, periode explicite.
                // L'acces est celui de l'espace de travail (LoopPolicy::viewWorkspace),
                // demande dans le controleur : aucune seconde autorite ici.
                Route::get('/loops/{loop}/rattrapage', LoopCatchUpController::class)->name('loops.catch-up');
                Route::post('/loops/{loop}/outils', [LoopToolsController::class, 'update'])->middleware('throttle:30,1')->name('loops.tools.update');

                // TASK-1616 — le meme controleur que la surface `/admin`, et
                // c'est le point : une seule porte a garder. Ici la portee
                // exige que l'Organization courante soit celle de la Boucle.
                Route::put('/loops/{loop}/plugins/{plugin}', [LoopPluginController::class, 'update'])
                    ->defaults('adminScope', false)->middleware('throttle:30,1')->name('loops.plugins.update');
                Route::get('/loops/{loop}/plugins/{plugin}/configurer', [LoopPluginController::class, 'configure'])
                    ->defaults('adminScope', false)->name('loops.plugins.configure');
                Route::put('/loops/{loop}/plugins/{plugin}/configurer', [LoopPluginController::class, 'saveConfiguration'])
                    ->defaults('adminScope', false)->middleware('throttle:30,1')->name('loops.plugins.configure.update');
            });

            // TASK-1693 bug E — `verified` RETIRE de ce groupe (dossiers + blog
            // prefixe + likes), meme decision produit que pour le blog global
            // plus haut : la verification d'email ne garde plus de PAGE.
            //
            // Le groupe lui-meme est conserve, et ce n'est pas de la timidite :
            // il porte ses propres commentaires d'arbitrage (TASK-1629 sur les
            // routes `dossiers.create`/`store` supprimees), et ses 132 lignes
            // restent une unite de lecture. Seule la garde disparait.
            //
            // `auth` + `organization.member` continuent de s'appliquer depuis le
            // groupe `/org/{organization}` (TASK-1692) : la frontiere de tenant
            // est INTOUCHEE, seule l'exigence de verification tombe.
            Route::group([], function () {
                Route::post('/likes/toggle', [LikeController::class, 'toggle'])->name('likes.toggle');

                // Dossiers (org-scoped, private foundation)
                //
                // TASK-1629 — BouclePro n'est pas un Drive : l'utilisateur ne
                // batit plus d'arborescence. `dossiers.create` (formulaire) et
                // `dossiers.store` (racine ET sous-dossier `parent_id`) sont
                // SUPPRIMEES, pas neutralisees : elles n'avaient aucun appelant
                // interne, un POST direct rend donc 404 et non 403 — il n'y a
                // plus d'endpoint a proteger. Le provisioning automatique des
                // racines (`LoopRootDocumentService`, `PersonalDocumentsRoot`)
                // n'a jamais traverse ces routes et reste intact.
                Route::get('/dossiers', [DossierController::class, 'index'])->name('dossiers.index');
                // TASK-1695 geste C — lire un fichier qu'on vous a PARTAGE.
                //
                // Declarees AVANT `/dossiers/{dossier}` : « partages » n'est
                // jamais un identifiant de Dossier. Meme idiome que
                // `/relations/modeles` devant `/relations/{contact}`
                // (TASK-1420), et meme raison — l'ordre dit l'intention, il ne
                // se repose pas sur le hasard d'un format d'identifiant.
                //
                // Le Dossier n'apparait PAS dans ces URL : c'est la decision de
                // conception de la TASK. Le destinataire n'emprunte jamais
                // l'URL du Dossier d'autrui.
                // TASK-1695 geste D — partager un fichier, et retirer ce partage.
                //
                // Imbriquees sous le Dossier, a dessein, et c'est l'INVERSE du
                // geste C : partager est un acte de GESTION, reserve a qui gere
                // deja le fichier. Celui-la passe donc par le chemin du
                // Dossier ; seule la LECTURE par le destinataire a besoin d'un
                // chemin a part.
                Route::get('/dossiers/{dossier}/files/{file}/shares', [DossierFileShareController::class, 'index'])->name('dossiers.files.shares.index');
                Route::get('/dossiers/{dossier}/files/{file}/shares/search', [DossierFileShareController::class, 'search'])->name('dossiers.files.shares.search');
                Route::post('/dossiers/{dossier}/files/{file}/shares', [DossierFileShareController::class, 'store'])->name('dossiers.files.shares.store');
                Route::delete('/dossiers/{dossier}/files/{file}/shares/{share}', [DossierFileShareController::class, 'destroy'])->name('dossiers.files.shares.destroy');
                // TASK-1695 (5a) — partager avec une BOUCLE : meme fenetre,
                // meme controleur, une table a part. Le segment litteral
                // `loops` vit a une profondeur differente de `{share}` : aucun
                // des deux ne peut avaler l'autre.
                Route::post('/dossiers/{dossier}/files/{file}/shares/loops', [DossierFileShareController::class, 'storeLoop'])->name('dossiers.files.shares.loops.store');
                Route::delete('/dossiers/{dossier}/files/{file}/shares/loops/{share}', [DossierFileShareController::class, 'destroyLoop'])->name('dossiers.files.shares.loops.destroy');

                Route::get('/dossiers/partages/{file}', [SharedDossierFileController::class, 'show'])->name('dossiers.shared.show');
                Route::get('/dossiers/partages/{file}/apercu', [SharedDossierFileController::class, 'preview'])->name('dossiers.shared.preview');
                // TASK-1695 (point 2 de Cyril) — retirer SES partages depuis
                // « Partages », sans repasser par le Dossier. La route est
                // bornee au fichier, parce que c'est tout ce que cet ecran
                // connait : il n'affiche pas le Dossier porteur, et le
                // destinataire n'y a aucun droit.
                Route::delete('/dossiers/partages/{file}/retirer', [SharedDossierFileController::class, 'stop'])->name('dossiers.shared.stop');

                Route::get('/dossiers/{dossier}', [DossierController::class, 'show'])->name('dossiers.show');
                Route::get('/dossiers/{dossier}/semantic-search', DossierSemanticSearchController::class)->name('dossiers.semantic-search');
                Route::post('/dossiers/{dossier}/insights', DossierInsightsController::class)->middleware('throttle:5,1')->name('dossiers.insights');
                // TASK-1516 — « Interroger ce Dossier » : question libre,
                // reponse sourcee. POST parce qu'une question est une donnee
                // d'entree et un appel provider facture, jamais une URL a
                // partager ou a rejouer par un cache.
                Route::post('/dossiers/{dossier}/answer', DossierAnswerController::class)->middleware('throttle:10,1')->name('dossiers.answer');
                Route::post('/dossiers/{dossier}/articles', [DossierArticleController::class, 'store'])->name('dossiers.articles.store');
                Route::post('/dossiers/{dossier}/articles/create-and-attach', [DossierArticleController::class, 'createAndAttach'])->name('dossiers.articles.create-and-attach');
                Route::patch('/dossiers/{dossier}/articles/{post}/move', [DossierArticleController::class, 'move'])->name('dossiers.articles.move');
                Route::delete('/dossiers/{dossier}/articles/{post}', [DossierArticleController::class, 'destroy'])->name('dossiers.articles.destroy');
                Route::patch('/dossiers/{dossier}/articles/reorder', [DossierArticleController::class, 'reorder'])->name('dossiers.articles.reorder');
                Route::get('/dossiers/{dossier}/articles/search', [DossierArticleController::class, 'search'])->name('dossiers.articles.search');
                // TASK-1695 — DESACTIVE sur decision de Cyril (24/10).
                //
                // Le partage d'un Dossier avec des membres nominatifs : la
                // creation de Dossiers avait ete retiree il y a plus d'un mois
                // (Dossiers n'est pas un Drive), mais le PARTAGE de ceux qui
                // existaient deja etait reste atteignable — et sa recherche de
                // membres rendait l'adresse email de chaque personne proposee.
                //
                // La porte est d'abord fermee a l'AUTORITE
                // (`DossierPolicy::manageMembers`, voir son docblock) ; ces
                // routes sont commentees EN PLUS, pour qu'une URL tapee a la
                // main rende 404 et non 403. Une porte absente n'annonce rien.
                //
                // Aucun `route()` ne visait ces noms (verifie le 24/10) : les
                // commenter ne casse aucun rendu. `DossierMemberController`
                // n'est pas touche — intact, simplement inatteignable.
                //
                // Pour reactiver : decommenter ces cinq lignes ET le corps de
                // `manageMembers`.
                //
                // Route::get('/dossiers/{dossier}/members', [DossierMemberController::class, 'index'])->name('dossiers.members.index');
                // Route::post('/dossiers/{dossier}/members', [DossierMemberController::class, 'store'])->name('dossiers.members.store');
                // Route::patch('/dossiers/{dossier}/members/{member}', [DossierMemberController::class, 'update'])->name('dossiers.members.update');
                // Route::delete('/dossiers/{dossier}/members/{member}', [DossierMemberController::class, 'destroy'])->name('dossiers.members.destroy');
                // Route::get('/dossiers/{dossier}/members/search', [DossierMemberController::class, 'search'])->name('dossiers.members.search');
                Route::get('/dossiers/{dossier}/series', [DossierSeriesController::class, 'show'])->name('dossiers.series.show');
                Route::post('/dossiers/{dossier}/series', [DossierSeriesController::class, 'store'])->name('dossiers.series.store');
                Route::patch('/dossiers/{dossier}/series', [DossierSeriesController::class, 'update'])->name('dossiers.series.update');
                Route::delete('/dossiers/{dossier}/series', [DossierSeriesController::class, 'destroy'])->name('dossiers.series.destroy');
                Route::post('/dossiers/{dossier}/series/annexes', [DossierSeriesController::class, 'addAnnex'])->name('dossiers.series.annexes.store');
                Route::delete('/dossiers/{dossier}/series/annexes/{item}', [DossierSeriesController::class, 'removeAnnex'])->name('dossiers.series.annexes.destroy');
                Route::patch('/dossiers/{dossier}/series/annexes/reorder', [DossierSeriesController::class, 'reorderAnnexes'])->name('dossiers.series.annexes.reorder');
                Route::get('/dossiers/{dossier}/edit', [DossierController::class, 'edit'])->name('dossiers.edit');
                Route::patch('/dossiers/{dossier}', [DossierController::class, 'update'])->name('dossiers.update');
                Route::patch('/dossiers/{dossier}/unshare', [DossierController::class, 'unshare'])->name('dossiers.unshare');
                Route::delete('/dossiers/{dossier}', [DossierController::class, 'destroy'])->name('dossiers.destroy');
                Route::get('/dossiers/{dossier}/files', [DossierFileController::class, 'index'])->name('dossiers.files.index');
                Route::post('/dossiers/{dossier}/files', [DossierFileController::class, 'store'])->name('dossiers.files.store');
                Route::get('/dossiers/{dossier}/files/{file}', [DossierFileController::class, 'show'])->name('dossiers.files.show');
                Route::get('/dossiers/{dossier}/files/{file}/preview', [DossierFileController::class, 'preview'])->name('dossiers.files.preview');
                Route::delete('/dossiers/{dossier}/files/{file}', [DossierFileController::class, 'destroy'])->name('dossiers.files.destroy');
                Route::patch('/dossiers/{dossier}/files/{file}/move', [DossierFileController::class, 'move'])->name('dossiers.files.move');
                Route::patch('/dossiers/{dossier}/files/{file}/rename', [DossierFileController::class, 'rename'])->name('dossiers.files.rename');
                Route::get('/dossiers/{dossier}/files/{file}/markdown', [DossierFileController::class, 'markdown'])->name('dossiers.files.markdown');
                Route::patch('/dossiers/{dossier}/files/{file}/markdown', [DossierFileController::class, 'updateMarkdown'])->name('dossiers.files.markdown.update');

                // Blog (org-scoped)
                Route::get('/blog/rediger/nouveau', [BlogController::class, 'orgCreate'])->middleware('profile.complete')->name('blog.create');
                Route::get('/blog/mes-articles', [BlogController::class, 'orgMyPosts'])->name('blog.my-posts');
                Route::post('/blog', [BlogController::class, 'orgStore'])->middleware('profile.complete')->name('blog.store');
                Route::get('/blog/rediger/{post:slug}/modifier', [BlogController::class, 'orgEdit'])->name('blog.edit');
                Route::put('/blog/{post:slug}', [BlogController::class, 'orgUpdate'])->name('blog.update');
                Route::patch('/blog/{post:slug}/publier', [BlogController::class, 'orgPublish'])->name('blog.publish');
                Route::delete('/blog/{post:slug}', [BlogController::class, 'orgDestroy'])->name('blog.destroy');
                Route::post('/blog/{post:slug}/commentaires', [BlogCommentController::class, 'orgStore'])->name('blog.comment.store');
                Route::delete('/commentaires/{comment}', [BlogCommentController::class, 'orgDestroy'])->name('blog.comment.destroy');
                Route::post('/blog/upload-image', [BlogController::class, 'orgUploadImage'])->name('blog.upload-image');
                Route::post('/blog/fichiers', [BlogPostFileController::class, 'orgStore'])->middleware('throttle:10,1')->name('blog.files.store');
                Route::post('/blog/ai-generate', [BlogController::class, 'orgAiGenerate'])->name('blog.ai-generate');
                Route::post('/blog/ai-correct', [BlogController::class, 'orgAiCorrect'])->name('blog.ai-correct');
                Route::post('/blog/ai-method-selection', [BlogController::class, 'orgAiMethodSelection'])->name('blog.ai-method-selection');
                Route::post('/blog/ai-remaining', [BlogController::class, 'orgAiRemaining'])->name('blog.ai-remaining');
                Route::post('/blog/creer-brouillon', [BlogController::class, 'orgCreateDraft'])->middleware('profile.complete')->name('blog.create-draft');

                // Blog annotation endpoints (org-scoped)
                Route::get('/blog/{post:slug}/annotations', [BlogAnnotationController::class, 'orgIndex'])->name('blog.annotations.index');
                Route::post('/blog/{post:slug}/annotations', [BlogAnnotationController::class, 'orgStore'])->name('blog.annotations.store');
                Route::put('/blog/{post:slug}/annotations/{annotation}', [BlogAnnotationController::class, 'orgUpdate'])->name('blog.annotations.update');
                Route::delete('/blog/{post:slug}/annotations/{annotation}', [BlogAnnotationController::class, 'orgDestroy'])->name('blog.annotations.destroy');
                Route::patch('/blog/{post:slug}/annotations/{annotation}/resolve', [BlogAnnotationController::class, 'orgResolve'])->name('blog.annotations.resolve');

                // Blog annotation reply endpoints (org-scoped)
                Route::get('/blog/{post:slug}/annotations/{annotation}/replies', [BlogAnnotationReplyController::class, 'orgIndex'])->name('blog.annotations.replies.index');
                Route::post('/blog/{post:slug}/annotations/{annotation}/replies', [BlogAnnotationReplyController::class, 'orgStore'])->name('blog.annotations.replies.store');
                Route::put('/blog/{post:slug}/annotations/{annotation}/replies/{reply}', [BlogAnnotationReplyController::class, 'orgUpdate'])->name('blog.annotations.replies.update');
                Route::delete('/blog/{post:slug}/annotations/{annotation}/replies/{reply}', [BlogAnnotationReplyController::class, 'orgDestroy'])->name('blog.annotations.replies.destroy');

                Route::put('/blog/{post:slug}/content', [BlogController::class, 'orgSaveContent'])->name('blog.save-content');

                // Blog snapshot endpoints (org-scoped)
                Route::post('/blog/{post:slug}/snapshots', [BlogSnapshotController::class, 'orgStore'])->name('blog.snapshots.store');
                Route::get('/blog/{post:slug}/snapshots', [BlogSnapshotController::class, 'orgIndex'])->name('blog.snapshots.index');
                Route::post('/blog/{post:slug}/snapshots/{snapshot}/restore', [BlogSnapshotController::class, 'orgRestore'])->name('blog.snapshots.restore');

                // Blog loop endpoints (org-scoped)
                Route::post('/blog/{post:slug}/loops', [BlogPostLoopController::class, 'orgStore'])->name('blog.loops.store');
                Route::delete('/blog/{post:slug}/loops/{loop}', [BlogPostLoopController::class, 'orgDestroy'])->name('blog.loops.destroy');
                Route::get('/blog/{post:slug}/loop-messages', [BlogPostLoopController::class, 'orgMessages'])->name('blog.loops.messages');
                Route::post('/blog/{post:slug}/loops/{loop}/messages', [BlogPostLoopController::class, 'orgStoreMessage'])->name('blog.loops.messages.store');

                // Blog co-author endpoints (org-scoped)
                Route::get('/blog/{post:slug}/co-authors', [BlogCoAuthorController::class, 'orgIndex'])->name('blog.co-authors.index');
                Route::post('/blog/{post:slug}/co-authors', [BlogCoAuthorController::class, 'orgStore'])->name('blog.co-authors.store');
                Route::delete('/blog/{post:slug}/co-authors/{user}', [BlogCoAuthorController::class, 'orgDestroy'])->name('blog.co-authors.destroy');
                Route::get('/blog/{post:slug}/co-authors/search', [BlogCoAuthorController::class, 'orgSearch'])->name('blog.co-authors.search');

                // Blog todo endpoints (org-scoped)
                Route::get('/blog/{post:slug}/todos', [BlogTodoController::class, 'orgIndex'])->name('blog.todos.index');
                Route::post('/blog/{post:slug}/todos', [BlogTodoController::class, 'orgStore'])->name('blog.todos.store');
                Route::put('/blog/{post:slug}/todos/{todo}', [BlogTodoController::class, 'orgUpdate'])->name('blog.todos.update');
                Route::delete('/blog/{post:slug}/todos/{todo}', [BlogTodoController::class, 'orgDestroy'])->name('blog.todos.destroy');
                Route::post('/blog/{post:slug}/todos/{todo}/threads', [BlogTodoController::class, 'orgThreadStore'])->name('blog.todos.threads.store');
                Route::delete('/blog/{post:slug}/todos/{todo}/threads/{thread}', [BlogTodoController::class, 'orgThreadDestroy'])->name('blog.todos.threads.destroy');

                // Blog Explorer endpoints (org-scoped)
                Route::post('/blog/{post:slug}/explorer/chat', [BlogExplorerController::class, 'orgChat'])->name('blog.explorer.chat');
                Route::post('/blog/{post:slug}/explorer/note', [BlogExplorerController::class, 'orgGenerateNote'])->name('blog.explorer.note.generate');
                Route::post('/blog/{post:slug}/explorer/feedback', [BlogExplorerController::class, 'orgStoreFeedback'])->name('blog.explorer.feedback.store');
                Route::get('/blog/{post:slug}/explorer/notes', [BlogExplorerController::class, 'orgIndexNotes'])->name('blog.explorer.notes.index');
                Route::post('/blog/{post:slug}/explorer/notes', [BlogExplorerController::class, 'orgStoreNote'])->name('blog.explorer.notes.store');
                Route::put('/blog/{post:slug}/explorer/notes/{note}', [BlogExplorerController::class, 'orgUpdateNote'])->name('blog.explorer.notes.update');
                Route::delete('/blog/{post:slug}/explorer/notes/{note}', [BlogExplorerController::class, 'orgDestroyNote'])->name('blog.explorer.notes.destroy');

                // Blog plan endpoint (org-scoped)
                Route::patch('/blog/{post:slug}/plan', [BlogController::class, 'orgUpdatePlan'])->name('blog.plan.update');

                // Blog dossier classification endpoints (org-scoped)
                Route::get('/blog/dossiers', [BlogDossierApiController::class, 'orgListDossiers'])->name('blog.dossiers.index');
                Route::get('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'orgCurrentDossier'])->name('blog.dossier.current');
                Route::post('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'orgAttach'])->name('blog.dossier.attach');
                Route::delete('/blog/{post:slug}/dossier', [BlogDossierApiController::class, 'orgDetach'])->name('blog.dossier.detach');

                // Blog invitation endpoints (org-scoped)
                Route::get('/blog/{post:slug}/invitations', [BlogInvitationController::class, 'orgIndex'])->name('blog.invite.index');
                Route::post('/blog/{post:slug}/invite', [BlogInvitationController::class, 'orgStore'])->name('blog.invite.store')->middleware('throttle:10,1');
            });

            Route::get('/flux', OrganizationFeed::class)->name('flux');
            Route::get('/flux/creer', CreateFeedPost::class)->middleware('profile.complete')->name('flux.create');
            Route::get('/flux/mes-annonces', MyFeedPosts::class)->name('flux.my');
            Route::get('/flux/modifier/{feedPost}', EditFeedPost::class)->name('flux.edit');
            Route::get('/flux/{feedPost}', ViewFeedPost::class)->name('flux.show')->whereUuid('feedPost');

        });

        // TASK-1488 (P0 privacy) — ce bloc s'annoncait « Public organization-scoped
        // detail routes used by Explorer ». Les trois membres de la phrase sont
        // faux depuis TASK-1479 : l'Explorer est member-only, la fiche de profil
        // juste en dessous porte deja la garde, et « Public » n'a jamais voulu
        // dire « ouvert au Web anonyme ».
        //
        // Mesure : `orgShow()` delegue a `show()`, qui ne verifiait que la
        // coherence de tenant — donc l'Organization que l'URL designe. Resultat,
        // un membre de l'Organization B obtenait 200 sur la fiche d'un Service de
        // l'Organization A. Les deux gardes sont necessaires et un sabotage le
        // prouve : `auth` seul laisserait ce cross-tenant AUTHENTIFIE ouvert.
        // TASK-1935 P12 — identifiant OU slug (`AnnonceSlug`) : plus de `whereUuid`.
        Route::get('/services/{service}', [ServiceController::class, 'orgShow'])->middleware(['auth', 'organization.member'])->name('services.show');
        Route::get('/requests/{request}', [RequestController::class, 'orgShow'])->middleware(['auth', 'organization.member'])->name('requests.show');
        // TASK-1693 bug Z — le segment accepte un SLUG ou un identifiant.
        //
        // `whereUuid('user')` faisait rendre 404 a « marie-dupont » AVANT meme
        // d'atteindre le controleur. La contrainte servait a proteger les
        // routes voisines du meme espace (`/profile/edit`, `/profile/ai-usage`,
        // `/profile/availability`) — mais elles sont declarees PLUS HAUT dans
        // ce groupe et gagnent deja la resolution. Le motif reste borne a un
        // seul segment, et `UserSlugService::RESERVES` refuse ces mots a la
        // saisie : on ne peut donc pas fabriquer une adresse morte.
        //
        // La sous-route `agent-ia` juste en dessous GARDE son `whereUuid` :
        // elle resout par liaison implicite sur l'identifiant.
        // TASK-1910 C5 — le detail du bilan d'entraide (echanges termines).
        Route::get('/profile/{user}/echanges', ProfileExchangesController::class)->middleware(['auth', 'organization.member'])->name('profile.exchanges')->where('user', '[A-Za-z0-9][A-Za-z0-9-]*');
        Route::get('/profile/{user}', [ProfileController::class, 'show'])->middleware(['auth', 'organization.member'])->name('profile.show')->where('user', '[A-Za-z0-9][A-Za-z0-9-]*');
        Route::middleware('ai-profiles.enabled')->group(function () {
            Route::get('/profile/{user}/agent-ia', [ProfileController::class, 'aiAgentChat'])->middleware('consume.org')->name('agent-ia.profile.chat')->whereUuid('user');
        });

        // TASK-1479 (P0 privacy) — l'annuaire et les echanges sont des surfaces
        // INTERNES d'Organization. Mesure faite : elles etaient servies en HTTP 200 a
        // un visiteur ANONYME, sur des Organizations privees comprises, avec noms,
        // villes, biographies et affiliations. `auth` ferme l'acces anonyme,
        // `organization.member` ferme le cross-tenant authentifie — les deux sont
        // necessaires, et un sabotage le prouve.
        Route::get('/explorer', [ExplorerController::class, 'index'])->middleware(['auth', 'organization.member'])->name('explorer');
        Route::get('/membres', [HomeController::class, 'members'])->middleware(['auth', 'organization.member'])->name('members.index');
        Route::get('/echanges', [HomeController::class, 'exchanges'])->middleware(['auth', 'organization.member'])->name('exchanges.index');

        // Organization admin dashboard (org-scoped)
        Route::middleware(['auth', OrgAdminMiddleware::class])
            ->prefix('admin')
            ->name('admin.')
            ->group(function () {
                Route::get('/', [OrgAdminController::class, 'dashboard'])->name('dashboard');
                // TASK-1513 — la supervision des fichiers d'une Organization.
                // Elle vit dans la CONSOLE et non sous `/org/{org}/drives` : la
                // page liste le NOM de tous les fichiers de tous les Dossiers,
                // prives compris. Hors console, elle tomberait sous
                // `organization.member` et tout membre y verrait les titres des
                // documents prives des autres — une fuite.
                Route::get('/drives', [OrgAdminController::class, 'drives'])->name('drives');
                Route::post('/drives/{file}/reindex', [OrgAdminController::class, 'reindexDriveFile'])
                    ->middleware('throttle:20,1')
                    ->name('drives.reindex');

                // Exchanges
                Route::get('/services', [OrgAdminController::class, 'services'])->name('services');
                Route::get('/requests', [OrgAdminController::class, 'requests'])->name('requests');
                Route::patch('/requests/{serviceRequest}/close', [OrgAdminController::class, 'closeRequest'])->name('requests.close');
                // TASK-1916 C4 — envois de demandes d'aide dans les Boucles, a valider.
                Route::get('/requests-moderation', [HelpRequestRelayController::class, 'orgIndex'])->name('requests-moderation');
                Route::get('/transactions', [OrgAdminController::class, 'transactions'])->name('transactions');

                // Content
                Route::get('/blog', [OrgAdminController::class, 'blog'])->name('blog');
                Route::patch('/blog/{blogPost}/publish', [OrgAdminController::class, 'publishBlogPost'])->name('blog.publish');
                Route::get('/categories', [OrgAdminController::class, 'categories'])->name('categories');
                Route::get('/categories/create', [OrgAdminController::class, 'createCategory'])->name('categories.create');
                Route::post('/categories', [OrgAdminController::class, 'storeCategory'])->name('categories.store');
                Route::get('/categories/{category}/edit', [OrgAdminController::class, 'editCategory'])->name('categories.edit');
                Route::put('/categories/{category}', [OrgAdminController::class, 'updateCategory'])->name('categories.update');
                Route::delete('/categories/{category}', [OrgAdminController::class, 'destroyCategory'])->name('categories.destroy');
                Route::post('/categories/{category}/skills', [OrgAdminController::class, 'storeCategorySkill'])->name('categories.skills.store');
                Route::delete('/skills/{skill}', [OrgAdminController::class, 'destroyCategorySkill'])->name('skills.destroy');

                // Community
                Route::get('/loops', [OrgAdminController::class, 'loops'])->name('loops');
                // TASK-1725 (demande Cyril, 29/10) — l'admin d'Organization cree ses
                // propres Boucles. Ces deux routes n'existaient tout simplement
                // PAS : la surface portait `loops`, `loops.edit` et
                // `loops.update`, mais aucun chemin de creation.
                //
                // Posees AVANT `/loops/{loop}/...` : `create` est un segment
                // litteral, et une route parametree declaree d'abord le
                // capturerait comme identifiant de Boucle.
                Route::get('/loops/create', [OrgAdminController::class, 'createLoop'])->name('loops.create');
                Route::post('/loops', [OrgAdminController::class, 'storeLoop'])->name('loops.store');
                Route::get('/loops/{loop}/edit', [OrgAdminController::class, 'editLoop'])->name('loops.edit');
                Route::put('/loops/{loop}', [OrgAdminController::class, 'updateLoop'])->name('loops.update');
                Route::put('/loops/{loop}/cards', [OrgAdminController::class, 'updateLoopCards'])->name('loops.cards.update');
                Route::patch('/loops/{loop}/toggle-active', [OrgAdminController::class, 'toggleLoopActive'])->name('loops.toggle-active');
                // Le configurateur, cote Organization (TASK-1090). Meme service
                // et meme vue que l'ecran plateforme.
                Route::get('/loops/{loop}/configure', [OrgAdminController::class, 'configureLoop'])->name('loops.configure');
                Route::post('/loops/{loop}/compose', [OrgAdminController::class, 'composeLoopCards'])->name('loops.compose');
                Route::post('/loops/{loop}/preset', [OrgAdminController::class, 'applyLoopPreset'])->name('loops.preset.apply');
                Route::patch('/composition-policy', [OrgAdminController::class, 'updateCompositionPolicy'])->name('composition-policy.update');
                Route::post('/loops/{loop}/members', [OrgAdminController::class, 'addLoopMember'])->name('loops.members.add');
                Route::put('/loops/{loop}/members/{member}/role', [OrgAdminController::class, 'updateLoopMemberRole'])->name('loops.members.role');
                // TASK-1693 bug O — meme geste que sur l'ecran global : l'admin
                // d'Organization bute sur le MEME invariant.
                Route::put('/loops/{loop}/members/{member}/transfer-ownership', [OrgAdminController::class, 'transferLoopOwnership'])->name('loops.members.transfer-ownership');
                Route::delete('/loops/{loop}/members/{member}', [OrgAdminController::class, 'removeLoopMember'])->name('loops.members.remove');
                // TASK-1913 C5 — les demandes d'adhesion de l'Organization, depuis sa
                // page Boucles : accepter, refuser, accepter en une fois (un email).
                Route::post('/loops/join-requests/accept-selection', [OrgAdminController::class, 'acceptLoopJoinRequestsSelection'])->name('loops.join-requests.accept-selection');
                Route::post('/loops/{loop}/join-requests/{joinRequest}/accept', [OrgAdminController::class, 'acceptLoopJoinRequest'])->name('loops.join-requests.accept');
                Route::post('/loops/{loop}/join-requests/{joinRequest}/reject', [OrgAdminController::class, 'rejectLoopJoinRequest'])->name('loops.join-requests.reject');
                Route::get('/messages', [OrgAdminController::class, 'messages'])->name('messages');
                // TASK-1924 L3 — les emails envoyes de l'Organization. {emailLog}
                // est resolu DANS l'Organization par le controller (404 ailleurs).
                Route::get('/email-logs', [OrgEmailLogsController::class, 'index'])->name('email-logs');
                Route::get('/email-logs/{emailLog}', [OrgEmailLogsController::class, 'show'])->name('email-logs.show');
                // TASK-1924 L5 — la newsletter de l'Organization, avec SON modele.
                // {send} est resolu DANS l'Organization (404 ailleurs).
                Route::get('/newsletter', [OrgNewsletterController::class, 'index'])->name('newsletter');
                Route::post('/newsletter/apercu', [OrgNewsletterController::class, 'preview'])->name('newsletter.preview');
                Route::post('/newsletter', [OrgNewsletterController::class, 'store'])->name('newsletter.store');
                Route::post('/newsletter/modele', [OrgNewsletterController::class, 'createTemplate'])->name('newsletter.template.create');
                Route::get('/newsletter/modele/{locale}', [OrgNewsletterController::class, 'editTemplate'])->whereIn('locale', OrgNewsletterController::LANGUES)->name('newsletter.template.edit');
                Route::put('/newsletter/modele/{locale}', [OrgNewsletterController::class, 'updateTemplate'])->whereIn('locale', OrgNewsletterController::LANGUES)->name('newsletter.template.update');
                Route::get('/newsletter/{send}', [OrgNewsletterController::class, 'show'])->whereUuid('send')->name('newsletter.show');
                Route::post('/newsletter/{send}/lot', [OrgNewsletterController::class, 'batch'])->whereUuid('send')->name('newsletter.batch');
                Route::get('/newsletter/{send}/progression', [OrgNewsletterController::class, 'progress'])->whereUuid('send')->name('newsletter.progress');
                // TASK-1925 R4 — les relances de l'Organization, avec SES textes.
                // {send} est resolu DANS l'Organization (404 ailleurs).
                Route::get('/relances', [OrgRelancesController::class, 'index'])->name('relances');
                Route::post('/relances/apercu', [OrgRelancesController::class, 'preview'])->name('relances.preview');
                Route::post('/relances', [OrgRelancesController::class, 'store'])->name('relances.store');
                Route::post('/relances/modele/{public}', [OrgRelancesController::class, 'createTemplate'])->whereIn('public', array_keys(RelancesCiblees::MODELES))->name('relances.template.create');
                Route::get('/relances/modele/{public}/{locale}', [OrgRelancesController::class, 'editTemplate'])->whereIn('public', array_keys(RelancesCiblees::MODELES))->whereIn('locale', OrgRelancesController::LANGUES)->name('relances.template.edit');
                Route::put('/relances/modele/{public}/{locale}', [OrgRelancesController::class, 'updateTemplate'])->whereIn('public', array_keys(RelancesCiblees::MODELES))->whereIn('locale', OrgRelancesController::LANGUES)->name('relances.template.update');
                Route::get('/relances/{send}', [OrgRelancesController::class, 'show'])->whereUuid('send')->name('relances.show');
                Route::post('/relances/{send}/lot', [OrgRelancesController::class, 'batch'])->whereUuid('send')->name('relances.batch');
                Route::get('/relances/{send}/progression', [OrgRelancesController::class, 'progress'])->whereUuid('send')->name('relances.progress');
                // TASK-1924 L4 — « Envoi emails » de l'Organization, vers ses seuls
                // membres. {bulkEmailSend} est resolu DANS l'Organization (404 ailleurs).
                Route::get('/email-bulksending', [OrgEmailBulkSendingController::class, 'index'])->name('email-bulksending');
                Route::post('/email-bulksending/preview', [OrgEmailBulkSendingController::class, 'preview'])->name('email-bulksending.preview');
                Route::post('/email-bulksending', [OrgEmailBulkSendingController::class, 'store'])->name('email-bulksending.store');
                Route::get('/email-bulksending/{bulkEmailSend}', [OrgEmailBulkSendingController::class, 'show'])->name('email-bulksending.show');
                Route::post('/email-bulksending/{bulkEmailSend}/batch', [OrgEmailBulkSendingController::class, 'sendBatch'])->name('email-bulksending.batch');
                Route::get('/users', [OrgAdminController::class, 'users'])->name('users');
                Route::patch('/users/{user}/toggle-ban', [OrgAdminController::class, 'toggleUserBan'])->name('users.toggle-ban');
                // TASK-1938 C8 — « Se connecter sous » un membre de CETTE Organization.
                Route::post('/users/{user}/login-as', [OrgAdminController::class, 'loginAsUser'])->middleware('throttle:20,1')->name('users.login-as');
                Route::get('/users/{user}/delete-preview', [OrgAdminController::class, 'deletePreview'])->name('users.delete-preview');
                Route::post('/users/{user}/delete', [OrgAdminController::class, 'deleteUser'])->name('users.delete');

                // TASK-1416 (CRM-4) : « Relations », le Mini-CRM de l'Organization.
                // {contact} est resolu DANS l'Organization par le controller (404
                // pour un Contact d'ailleurs), jamais par un binding global.
                // TASK-1424 (CRM-14) : « Aujourd'hui » est la page d'entree de Relations ; la
                // liste des Contacts vit sous /relations/contacts, son nom de route est inchange.
                Route::get('/relations', [OrgCrmController::class, 'today'])->name('crm.today');
                Route::get('/relations/contacts', [OrgCrmController::class, 'contacts'])->name('crm.contacts');
                Route::post('/relations/contacts', [OrgCrmController::class, 'storeContact'])->name('crm.contacts.store');
                // TASK-1446 : AcquisitionJourney foundation — {journey} est resolu DANS l'Organization par le controller (404 ailleurs).
                Route::get('/acquisition', [OrgAcquisitionController::class, 'index'])->name('acquisition');
                Route::get('/acquisition/create', [OrgAcquisitionController::class, 'create'])->name('acquisition.create');
                Route::post('/acquisition', [OrgAcquisitionController::class, 'store'])->name('acquisition.store');
                Route::get('/acquisition/{journey}/edit', [OrgAcquisitionController::class, 'edit'])->name('acquisition.edit')->whereUuid('journey');
                Route::put('/acquisition/{journey}', [OrgAcquisitionController::class, 'update'])->name('acquisition.update')->whereUuid('journey');
                Route::post('/acquisition/{journey}/publish', [OrgAcquisitionController::class, 'publish'])->name('acquisition.publish')->whereUuid('journey');
                Route::delete('/acquisition/{journey}', [OrgAcquisitionController::class, 'retire'])->name('acquisition.retire')->whereUuid('journey');
                // TASK-1450 : Workshop domain foundation — {workshop} est resolu DANS l'Organization par le controller (404 ailleurs).
                Route::get('/ateliers', [OrgWorkshopController::class, 'index'])->name('workshops');
                Route::get('/ateliers/create', [OrgWorkshopController::class, 'create'])->name('workshops.create');
                Route::post('/ateliers', [OrgWorkshopController::class, 'store'])->name('workshops.store');
                Route::get('/ateliers/{workshop}/edit', [OrgWorkshopController::class, 'edit'])->name('workshops.edit')->whereUuid('workshop');
                Route::put('/ateliers/{workshop}', [OrgWorkshopController::class, 'update'])->name('workshops.update')->whereUuid('workshop');
                Route::post('/ateliers/{workshop}/publish', [OrgWorkshopController::class, 'publish'])->name('workshops.publish')->whereUuid('workshop');
                Route::delete('/ateliers/{workshop}', [OrgWorkshopController::class, 'retire'])->name('workshops.retire')->whereUuid('workshop');
                // TASK-1451 (B4-A) : les sessions d'un atelier — {workshop} dans l'Organization, {session} dans le Workshop.
                Route::get('/ateliers/{workshop}/sessions', [OrgWorkshopSessionController::class, 'index'])->name('workshops.sessions')->whereUuid('workshop');
                Route::get('/ateliers/{workshop}/sessions/create', [OrgWorkshopSessionController::class, 'create'])->name('workshops.sessions.create')->whereUuid('workshop');
                Route::post('/ateliers/{workshop}/sessions', [OrgWorkshopSessionController::class, 'store'])->name('workshops.sessions.store')->whereUuid('workshop');
                Route::get('/ateliers/{workshop}/sessions/{session}/edit', [OrgWorkshopSessionController::class, 'edit'])->name('workshops.sessions.edit')->whereUuid('workshop')->whereUuid('session');
                Route::put('/ateliers/{workshop}/sessions/{session}', [OrgWorkshopSessionController::class, 'update'])->name('workshops.sessions.update')->whereUuid('workshop')->whereUuid('session');
                Route::post('/ateliers/{workshop}/sessions/{session}/publish', [OrgWorkshopSessionController::class, 'publish'])->name('workshops.sessions.publish')->whereUuid('workshop')->whereUuid('session');
                Route::delete('/ateliers/{workshop}/sessions/{session}', [OrgWorkshopSessionController::class, 'cancel'])->name('workshops.sessions.cancel')->whereUuid('workshop')->whereUuid('session');
                // TASK-1455 : inscrits & interets d'un atelier — LECTURE SEULE (V3 §13, MASTER Q81).
                Route::get('/ateliers/{workshop}/inscrits', [OrgWorkshopRegistrantsController::class, 'show'])->name('workshops.registrants')->whereUuid('workshop');
                // TASK-1419 (CRM-4b) : gestion du pipeline. Declare AVANT /relations/{contact}
                // pour que « statuts » ne soit jamais pris pour un id de Contact.
                Route::get('/relations/statuts', [OrgCrmController::class, 'statuses'])->name('crm.statuses');
                Route::post('/relations/statuts', [OrgCrmController::class, 'storeStatus'])->name('crm.statuses.store');
                Route::put('/relations/statuts/{status}', [OrgCrmController::class, 'updateStatus'])->name('crm.statuses.update');
                Route::post('/relations/statuts/{status}/move', [OrgCrmController::class, 'moveStatus'])->name('crm.statuses.move');
                Route::post('/relations/statuts/{status}/toggle', [OrgCrmController::class, 'toggleStatus'])->name('crm.statuses.toggle');
                Route::post('/relations/statuts/{status}/default', [OrgCrmController::class, 'defaultStatus'])->name('crm.statuses.default');
                // TASK-1420 (CRM-7a) : modeles d'email de l'Organization. Declare AVANT
                // /relations/{contact} : « modeles » n'est jamais un id de Contact.
                Route::get('/relations/modeles', [OrgCrmTemplateController::class, 'index'])->name('crm.templates');
                Route::get('/relations/modeles/nouveau', [OrgCrmTemplateController::class, 'create'])->name('crm.templates.create');
                Route::post('/relations/modeles', [OrgCrmTemplateController::class, 'store'])->name('crm.templates.store');
                Route::get('/relations/modeles/{template}/modifier', [OrgCrmTemplateController::class, 'edit'])->name('crm.templates.edit');
                Route::put('/relations/modeles/{template}', [OrgCrmTemplateController::class, 'update'])->name('crm.templates.update');
                Route::get('/relations/modeles/{template}/apercu', [OrgCrmTemplateController::class, 'preview'])->name('crm.templates.preview');
                // TASK-1417 (CRM-5) : la fiche Contact et l'edition tracee de ses coordonnees.
                Route::get('/relations/{contact}', [OrgCrmController::class, 'show'])->name('crm.contacts.show');
                Route::put('/relations/{contact}', [OrgCrmController::class, 'updateContact'])->name('crm.contacts.update');
                Route::post('/relations/{contact}/status', [OrgCrmController::class, 'changeStatus'])->name('crm.contacts.status');
                Route::post('/relations/{contact}/notes', [OrgCrmController::class, 'storeNote'])->name('crm.contacts.notes.store');
                // TASK-1418 (CRM-6) : la prochaine action — planifier, marquer faite.
                Route::post('/relations/{contact}/next-action', [OrgCrmController::class, 'planNextAction'])->name('crm.contacts.next-action.plan');
                Route::post('/relations/{contact}/next-action/complete', [OrgCrmController::class, 'completeNextAction'])->name('crm.contacts.next-action.complete');
                // TASK-1421 (CRM-7b) : envoyer un modele d'email a un Contact — choisir,
                // confirmer (jeton one-shot), envoyer. L'humain declenche tout.
                Route::get('/relations/{contact}/email', [OrgCrmController::class, 'pickEmailTemplate'])->name('crm.contacts.email.pick');
                Route::get('/relations/{contact}/email/{template}', [OrgCrmController::class, 'previewEmail'])->name('crm.contacts.email.preview');
                Route::post('/relations/{contact}/email/{template}', [OrgCrmController::class, 'sendEmail'])->name('crm.contacts.email.send');
                // TASK-1426 (CRM-8) : relire l'email reellement envoye/tente (lecture seule, 404 hors tenant/Contact).
                Route::get('/relations/{contact}/emails/{log}', [OrgCrmController::class, 'showEmail'])->name('crm.contacts.emails.show');
                // TASK-1422 (CRM-13) : contactabilite, decidee explicitement avec une raison.
                Route::post('/relations/{contact}/policy', [OrgCrmController::class, 'changePolicy'])->name('crm.contacts.policy');
                Route::post('/users/{user}/follow', [OrgCrmController::class, 'followMember'])->name('crm.members.follow');

                // Administration
                Route::get('/reports', [OrgAdminController::class, 'reports'])->name('reports');
                Route::patch('/bug-reports/{bugReport}/resolve', [OrgAdminController::class, 'resolveBugReport'])->name('reports.resolve');
                Route::get('/invitations', [OrgAdminController::class, 'invitations'])->name('invitations');
                Route::get('/translations', [OrgAdminController::class, 'translations'])->name('translations');
                Route::post('/translations', [OrgAdminController::class, 'storeOverride'])->name('translations.store');
                Route::patch('/translations/{translationOverride}/deactivate', [OrgAdminController::class, 'deactivateOverride'])->name('translations.deactivate');
                Route::post('/translations/reset', [OrgAdminController::class, 'resetOverride'])->name('translations.reset');

                // Identity / Branding
                Route::get('/identity', [OrgAdminController::class, 'identity'])->name('identity');
                Route::post('/identity', [OrgAdminController::class, 'updateIdentity'])->name('identity.update');

                // TASK-1929 correctif 3 : les pages IA suivent le socle (404 a l'admin
                // d'Organization quand il est coupe ; le SuperAdmin passe).
                Route::middleware(EnsureOrganizationAiSocle::class)->group(function () {
                    // TASK-1212 : configuration IA du tenant (provider, modele, credential, budget)
                    Route::get('/ai', [OrgAdminController::class, 'ai'])->name('ai');
                    Route::put('/ai', [OrgAdminController::class, 'updateAi'])->name('ai.update');
                    // TASK-1229 : override d'Organization du credit IA par utilisateur
                    // (reglage plateforme / valeur propre / illimite), trace.
                    Route::put('/ai/user-credit', [OrgAdminController::class, 'updateAiUserCredit'])->name('ai.user-credit.update');
                    // TASK-1929 correctif 2 : le mode de cle (TASK-1306) et l'agent
                    // du profil (TASK-1693) se reglent sur la page SuperAdmin
                    // « IA par Organization » (admin.ai-config-organisation.*).
                });

                // Design
                Route::get('/homepage', [OrgAdminController::class, 'homepage'])->name('homepage');
                Route::put('/homepage', [OrgAdminController::class, 'updateHomepage'])->name('homepage.update');

                // Themes
                Route::get('/themes', [OrgAdminController::class, 'themes'])->name('themes');
                Route::get('/themes/create', [OrgAdminController::class, 'themesCreate'])->name('themes.create');
                Route::post('/themes', [OrgAdminController::class, 'themesStore'])->name('themes.store');
                Route::get('/themes/{theme}/edit', [OrgAdminController::class, 'themesEdit'])->name('themes.edit');
                Route::put('/themes/{theme}', [OrgAdminController::class, 'themesUpdate'])->name('themes.update');
                Route::delete('/themes/{theme}', [OrgAdminController::class, 'themesDestroy'])->name('themes.destroy');
                Route::post('/themes/{theme}/assign', [OrgAdminController::class, 'themesAssign'])->name('themes.assign');

                // TASK-1929 correctif 3 : meme garde que l'ecran « Intelligence artificielle ».
                Route::middleware(EnsureOrganizationAiSocle::class)->group(function () {
                    // AI
                    // TASK-1223 : hub « IA & connaissances » — l'etat du systeme
                    // IA de l'Organization en une page, liens vers les consoles.
                    Route::get('/ai-cockpit', [OrgAdminController::class, 'aiCockpit'])->name('ai-cockpit');
                    // TASK-1227 : « Comportement IA » — Constitution (lecture
                    // seule), doctrine de l'Organization (versionnee), couverture
                    // du systeme nerveux, bac a sable reel « tester sans publier ».
                    // TASK-1481 — le PLAN de la gouvernance IA : une page READ ONLY
                    // qui nomme chaque autorite, son niveau, si cet Admin peut la
                    // changer, et l'ecran qui la gouverne. Aucune ecriture, aucune
                    // autorite nouvelle — un plan de situation.
                    Route::get('/ai-map', [OrgAdminController::class, 'aiMap'])->name('ai-map');
                    Route::get('/ai-behavior', [OrgAdminController::class, 'aiBehavior'])->name('ai-behavior');
                    Route::put('/ai-behavior/doctrine', [OrgAdminController::class, 'updateAiDoctrine'])->name('ai-behavior.doctrine.update');
                    Route::delete('/ai-behavior/doctrine', [OrgAdminController::class, 'withdrawAiDoctrine'])->name('ai-behavior.doctrine.withdraw');
                    // TASK-1348 — Constitution de CETTE Organization. L'Organization
                    // vient du route model binding : la cible reste explicite meme
                    // pour un Super Admin, qui ne peut ecrire que sur celle qu'il a
                    // ouverte.
                    Route::put('/ai-behavior/constitution', [OrgAdminController::class, 'updateAiConstitution'])->name('ai-behavior.constitution.update');
                    Route::delete('/ai-behavior/constitution', [OrgAdminController::class, 'withdrawAiConstitution'])->name('ai-behavior.constitution.withdraw');
                    // TASK-1349 — page DEDIEE a la Constitution de l'organisation.
                    // Elle partage l'autorite d'ecriture ci-dessus : seul l'ecran
                    // change, jamais la logique de versionnement.
                    Route::get('/constitution', [OrgAdminController::class, 'aiConstitution'])->name('constitution');
                    Route::put('/constitution/publication', [OrgAdminController::class, 'updateAiConstitutionPublication'])->name('constitution.publication');
                    Route::post('/ai-behavior/sandbox', [OrgAdminController::class, 'sandboxAiDoctrine'])->middleware('throttle:ai-doctrine-sandbox')->name('ai-behavior.sandbox');
                    // TASK-1533 — AI Context Inspector V0 : voir la plomberie
                    // reelle pendant qu'elle fonctionne. Meme surface pour l'Admin
                    // Organization et le SuperAdmin (OrgAdminMiddleware), jamais un
                    // second ecran plateforme. Meme limiteur que le bac a sable :
                    // une question posee ici est un VRAI appel IA.
                    Route::get('/ai-context-inspector', [OrgAdminController::class, 'aiContextInspector'])->name('ai-context-inspector');
                    Route::post('/ai-context-inspector', [OrgAdminController::class, 'runAiContextInspector'])->middleware('throttle:ai-doctrine-sandbox')->name('ai-context-inspector.run');
                    Route::get('/ai-supervision', [OrgAdminController::class, 'aiSupervision'])->name('ai-supervision');
                    Route::get('/member-ai-profiles', [OrgAdminController::class, 'memberAiProfiles'])->name('member-ai-profiles');
                    Route::get('/ai-interactions', [OrgAdminController::class, 'aiInteractions'])->name('ai-interactions');
                    // TASK-1217 : console RAG read-only — ce que l'IA connait des
                    // Dossiers de cette Organization, et si l'index est sain.
                    Route::get('/ai-knowledge', [OrgAdminController::class, 'aiKnowledge'])->name('ai-knowledge');
                    // TASK-1226 : fragment de rafraichissement de l'Observatoire
                    // (polling leger, read-only, meme middleware que la page).
                    Route::get('/ai-knowledge/live', [OrgAdminController::class, 'aiKnowledgeLive'])->middleware('throttle:120,1')->name('ai-knowledge.live');
                    // TASK-1307 : inspecter les extraits REELLEMENT indexes d'une
                    // source (metadonnees + contenu des chunks, jamais le vecteur
                    // embedding) — read-only, 0 appel provider.
                    Route::get('/ai-knowledge/sources/{type}/{source}', [OrgAdminController::class, 'aiKnowledgeSourceChunks'])
                        ->whereIn('type', ['article', 'file'])
                        ->name('ai-knowledge.source');
                    // TASK-1307 : recherche documentaire BRUTE (pgvector, sans
                    // generation LLM) depuis la console — diagnostic deterministe
                    // du retrieval reel, borne a un embedding de requete par appel.
                    Route::get('/ai-knowledge/search', [OrgAdminController::class, 'aiKnowledgeSearch'])
                        ->middleware('throttle:20,1')
                        ->name('ai-knowledge.search');
                    // TASK-1219 : console de consommation IA read-only — ce que la
                    // garde economique compte deja pour cette Organization.
                    Route::get('/ai-consumption', [OrgAdminController::class, 'aiConsumption'])->name('ai-consumption');
                    // TASK-1487 (AI Quality Q2) : « Qualite IA » — la console
                    // SŒUR de la consommation. L'une dit COMBIEN, l'autre dit si
                    // l'on SAIT que ca aide. Read-only, borne a cette
                    // Organization, jamais une conversation.
                    Route::get('/ai-quality', [OrgAdminController::class, 'aiQuality'])->name('ai-quality');
                });

                // Stats
                Route::get('/stats/login-history', [OrgAdminController::class, 'loginHistory'])->name('stats.login-history');
                Route::get('/stats/login-history/user/{user}', [OrgAdminController::class, 'loginHistoryUser'])->name('stats.login-history.user');

                // System email templates (org-scoped)
                Route::get('/system-email-templates', [OrgAdminController::class, 'systemEmailTemplates'])->name('system-email-templates');
                // TASK-1694 bug AB — cloner un gabarit Global vers cette Organization.
                // Declaree AVANT /{systemEmailTemplate}/edit pour rester lisible a
                // cote d'elle ; les chemins ne se recouvrent pas.
                Route::post('/system-email-templates/{systemEmailTemplate}/adapter', [OrgAdminController::class, 'adaptSystemEmailTemplate'])->name('system-email-templates.adapt');
                Route::get('/system-email-templates/{systemEmailTemplate}/edit', [OrgAdminController::class, 'editSystemEmailTemplate'])->name('system-email-templates.edit');
                Route::put('/system-email-templates/{systemEmailTemplate}', [OrgAdminController::class, 'updateSystemEmailTemplate'])->name('system-email-templates.update');
            });

        // Blog (org-scoped, en parallèle des routes /blog root)
        Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
        Route::get('/blog/categorie/{slug}', [BlogController::class, 'orgByCategory'])->name('blog.category');
        Route::get('/blog/tag/{slug}', [BlogController::class, 'orgByTag'])->name('blog.tag');
        Route::get('/blog/fichiers/{file}', [BlogPostFileController::class, 'orgShow'])->name('blog.files.show')->whereUuid('file');
        Route::get('/blog/{post:slug}', [BlogController::class, 'orgShow'])->name('blog.show');
    });
