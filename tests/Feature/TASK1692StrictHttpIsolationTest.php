<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureOrganizationMember;
use App\Http\Middleware\ResolveOrganization;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

/**
 * TASK-1692 — la frontiere membre appartient au groupe `/org/{organization}`.
 *
 * La suite mesure l'ordre reel du pipeline, les deux sens du refus tenant, le
 * cas email non verifie, l'exemption SuperAdmin sans participation implicite,
 * et le VRAI endpoint Livewire. `Livewire::test()` n'est volontairement jamais
 * utilise : il ne rejoue pas les middlewares persistants.
 */
class TASK1692StrictHttpIsolationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Les destinations internes dont la presence, sur une surface publique,
     * signale que la navigation membre a fuite.
     */
    private const INTERNAL_DESTINATIONS = ['/dashboard', '/loops', '/agenda', '/explorer', '/messages', '/membres', '/blog'];

    private Organization $a;

    private Organization $b;

    private User $memberA;

    private User $memberB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Organization::factory()->create([
            'slug' => 't1692-a',
            'name' => 'Organisation T1692 A',
            'is_active' => true,
            'is_public' => true,
            'created_at' => now()->subDay(),
        ]);
        $this->b = Organization::factory()->create([
            'slug' => 't1692-b',
            'name' => 'Organisation T1692 B',
            'is_active' => true,
            'is_public' => true,
            'created_at' => now(),
        ]);

        $this->memberA = User::factory()->complete()->create([
            'organization_id' => $this->a->id,
            'email_verified_at' => now(),
        ]);
        $this->memberB = User::factory()->complete()->create([
            'organization_id' => $this->b->id,
            'email_verified_at' => now(),
        ]);

        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_a_effective_order_is_auth_then_member_then_verified_before_bindings(): void
    {
        $route = Route::getRoutes()->getByName('organization.dossiers.index');
        $this->assertNotNull($route);

        $middleware = app('router')->gatherRouteMiddleware($route);
        $position = static function (string $class) use ($middleware): int {
            foreach ($middleware as $index => $item) {
                if (str_starts_with($item, $class)) {
                    return $index;
                }
            }

            return -1;
        };

        $auth = $position(\Illuminate\Auth\Middleware\Authenticate::class);
        $member = $position(EnsureOrganizationMember::class);
        $bindings = $position(SubstituteBindings::class);

        foreach (compact('auth', 'member', 'bindings') as $name => $index) {
            $this->assertGreaterThanOrEqual(0, $index, "middleware {$name} absent de la pile effective");
        }

        $this->assertLessThan($member, $auth, 'auth doit agir avant la frontiere membre');
        $this->assertLessThan($bindings, $member, 'aucun binding de modele ne doit preceder la frontiere membre');

        // TASK-1693 bug E — `verified` ne garde PLUS aucune page (decision
        // produit) : il a donc quitte la pile effective de cette route, et l'y
        // chercher mesurerait une absence, pas un ordre.
        //
        // La garantie « la frontiere membre agit AVANT la verification » ne
        // disparait pas pour autant : elle vit dans la PRIORITE declaree, pas
        // dans une route. C'est la qu'on la mesure desormais — et c'est plus
        // juste, puisqu'elle doit tenir pour toute route qui reappliquerait
        // `verified` un jour, pas seulement pour celle-ci.
        $priorite = app('router')->middlewarePriority;
        $rangMembre = array_search(EnsureOrganizationMember::class, $priorite, true);
        $rangVerified = array_search(EnsureEmailIsVerified::class, $priorite, true);

        $this->assertNotFalse($rangMembre, 'la frontiere membre est declaree dans la priorite');
        $this->assertNotFalse($rangVerified, 'la verification est declaree dans la priorite');
        $this->assertLessThan($rangVerified, $rangMembre,
            'la frontiere membre doit rester prioritaire sur la verification : un compte non verifie d\'un AUTRE tenant ne doit pas apprendre que la surface existe via /verify-email');
    }

    public function test_a_framework_priority_keeps_its_existing_relative_order(): void
    {
        $frameworkOrder = [
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            AuthenticatesRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ];

        $effective = array_values(array_intersect(
            app('router')->middlewarePriority,
            $frameworkOrder,
        ));

        $this->assertSame($frameworkOrder, $effective,
            'TASK-1692 ne doit reordonner aucune priorite Laravel preexistante');
    }

    public function test_b_anonymous_member_and_both_cross_tenant_directions_are_distinct(): void
    {
        $urlB = route('organization.blog.index', ['organization' => $this->b->slug]);

        $this->get($urlB)
            ->assertRedirect(route('organization.login', ['organization' => $this->b->slug]));

        $this->forgetOrganization();
        $this->actingAs($this->memberB)->get($urlB)->assertOk();

        $this->forgetOrganization();
        $this->actingAs($this->memberA)->get($urlB)->assertNotFound();

        $this->forgetOrganization();
        $this->actingAs($this->memberB)
            ->get(route('organization.blog.index', ['organization' => $this->a->slug]))
            ->assertNotFound();
    }

    public function test_b_unknown_organization_and_refused_organization_keep_the_no_oracle_status(): void
    {
        $this->actingAs($this->memberA)
            ->get('/org/t1692-inexistante/blog')
            ->assertNotFound();

        $this->forgetOrganization();
        $this->actingAs($this->memberA)
            ->get(route('organization.blog.index', ['organization' => $this->b->slug]))
            ->assertNotFound();
    }

    /**
     * TASK-1693 bug E — la moitie SECURITE de ce test est intacte, la moitie
     * verification a disparu avec la garde.
     *
     * Ce test prouvait deux choses d'un coup : (1) un etranger non verifie est
     * refuse par le TENANT, pas par la verification ; (2) un membre non verifie
     * de B, lui, etait renvoye vers `/verify-email`.
     *
     * Le (2) n'existe plus : plus aucune page n'exige une adresse verifiee
     * (decision produit, 21/10/2026). Le (1) — le seul des deux qui porte une
     * garantie de confidentialite — est CONSERVE et meme RENFORCE : on mesure
     * desormais que le membre legitime de B passe, ce qui prouve que le 404 de
     * l'etranger vient bien de l'appartenance et de rien d'autre. Un refus qui
     * refuserait tout le monde ne prouverait aucune frontiere.
     */
    public function test_c_foreign_unverified_user_is_refused_by_tenancy_not_by_verification(): void
    {
        $unverifiedA = User::factory()->complete()->create([
            'organization_id' => $this->a->id,
            'email_verified_at' => null,
        ]);
        $unverifiedB = User::factory()->complete()->create([
            'organization_id' => $this->b->id,
            'email_verified_at' => null,
        ]);
        $url = route('organization.dossiers.index', ['organization' => $this->b->slug]);

        // LA GARANTIE DE SECURITE, inchangee : l'etranger recoit un 404, jamais
        // une redirection vers /verify-email. Une redirection lui APPRENDRAIT
        // que la surface existe — l'oracle que cette TASK a ferme.
        $this->actingAs($unverifiedA)->get($url)->assertNotFound();

        // TASK-1694 bug C — la seconde moitie CHANGE DE SENS, et c'est voulu.
        //
        // Le membre legitime mais NON VERIFIE passait (la verification ne
        // gardait plus rien depuis TASK-1693 bug E) ; elle est de nouveau
        // obligatoire, il est donc renvoye vers la confirmation. Ce qui
        // compte ici reste la DIFFERENCE entre les deux reponses : 404 pour
        // l'etranger, redirection pour le membre. Deux refus de nature
        // differente, et c'est precisement ce que ce test protege.
        $this->forgetOrganization();
        $this->actingAs($unverifiedB)->get($url)->assertRedirect(route('verification.notice'));
    }

    public function test_d_superadmin_keeps_transverse_access_without_membership_side_effect(): void
    {
        $admin = User::factory()->complete()->create([
            'organization_id' => $this->a->id,
            'email_verified_at' => now(),
            'is_admin' => true,
        ]);
        $before = LoopMember::query()->where('user_id', $admin->id)->count();

        $this->actingAs($admin)
            ->get(route('organization.flux', ['organization' => $this->b->slug]))
            ->assertOk();

        $this->assertSame($before, LoopMember::query()->where('user_id', $admin->id)->count());
        $this->assertSame($this->a->id, $admin->fresh()->organization_id,
            'l inspection transverse ne doit jamais faire participer le SuperAdmin au tenant visite');
    }

    public function test_e_membership_guard_is_persistent_and_blocks_the_real_livewire_endpoint(): void
    {
        $persistent = Livewire::getPersistentMiddleware();
        $this->assertContains(ResolveOrganization::class, $persistent);
        $this->assertContains(EnsureOrganizationMember::class, $persistent);

        $observations = $this->installMembershipProbe();
        $membersBefore = LoopMember::query()->count();
        $snapshot = $this->organizationFeedSnapshot($this->memberB, $this->b);
        $observations->exchangeArray([]);

        $this->livewireUpdate($this->memberB, $snapshot)->assertOk();
        $this->assertSame([
            'user_id' => $this->memberB->id,
            'organization_id' => $this->b->id,
            'path' => 'org/'.$this->b->slug.'/flux',
            'route' => 'organization.flux',
            'route_organization' => $this->b->slug,
        ], $observations[0]);

        // Deux appels MakesHttpRequests partagent le meme conteneur PHPUnit.
        // Le support de test Livewire emet cette frontiere entre ses requetes.
        Livewire::flushState();
        $observations->exchangeArray([]);
        $this->forgetOrganization();
        $this->actingAs($this->memberA);
        $this->assertAuthenticatedAs($this->memberA);

        $response = $this->livewireUpdate($this->memberA, $snapshot);

        $response->assertNotFound();
        $this->assertAuthenticatedAs($this->memberA);
        $this->assertSame([
            'user_id' => $this->memberA->id,
            'organization_id' => $this->b->id,
            'path' => 'org/'.$this->b->slug.'/flux',
            'route' => 'organization.flux',
            'route_organization' => $this->b->slug,
        ], $observations[0]);
        $this->assertStringNotContainsString($this->b->name, $response->getContent());
        $this->assertSame($membersBefore, LoopMember::query()->count(),
            'le rejeu refuse ne doit creer aucune participation inter-tenant');
    }

    /** A est ici le PREMIER POST Livewire du test : aucun cache B precedent. */
    public function test_f_an_isolated_a_update_executes_the_guard_with_a_and_resolves_b(): void
    {
        $observations = $this->installMembershipProbe();
        $snapshot = $this->organizationFeedSnapshot($this->memberB, $this->b);
        $observations->exchangeArray([]);

        $this->forgetOrganization();
        $this->actingAs($this->memberA);
        $this->assertAuthenticatedAs($this->memberA);

        $response = $this->livewireUpdate($this->memberA, $snapshot);

        $response->assertNotFound();
        $this->assertAuthenticatedAs($this->memberA);
        $this->assertCount(1, $observations, 'la garde persistante doit etre executee pour A');
        $this->assertSame([
            'user_id' => $this->memberA->id,
            'organization_id' => $this->b->id,
            'path' => 'org/'.$this->b->slug.'/flux',
            'route' => 'organization.flux',
            'route_organization' => $this->b->slug,
        ], $observations[0]);
    }

    /**
     * TASK-1698 — cet inventaire gagne TROIS entrees, et c'est le bon endroit
     * pour en rendre compte : il est l'autorite structurelle, celle qu'on ne
     * peut pas elargir sans l'ecrire.
     *
     * `flowchart`, `mycelium` et `open-source` ont ete ecrites publiques et
     * DOCUMENTEES publiques (« arbitrage MASTER : la page reste PUBLIQUE »),
     * munies de leur garde propre, mais sans jamais s'extraire du groupe FERME
     * PAR DEFAUT — l'appel `withoutMiddleware(['auth', 'organization.member'])`
     * que portent `home` et `mentions-legales`. Le groupe les a refermees en
     * silence. `git log -L` sur ces lignes ne montre que leurs TASK creatrices,
     * T1604, T1608 et T1613 : **jamais T1692**, arrivee apres et qui a fige
     * l'etat observe.
     *
     * Les trois controleurs ont ete re-mesures avant l'ouverture :
     * `MyceliumController` lit la constitution de la PLATEFORME et les
     * Organizations qui ont choisi de publier ; `OpenSourceController` lit un
     * instantane de depot ; `OrganizationFlowchartController` garde sa garde
     * propre et son graphe consomme `VisibleLoops`, qui ne rend a un invite que
     * la structure, zero Boucle reelle. Aucun des trois ne lit de donnee de
     * tenant.
     *
     * Le nom de ce test reste volontairement inchange : il dit ce que T1692 a
     * decide, et ce qui change ici n'est pas sa decision mais le perimetre
     * d'un accident qu'elle avait pris pour elle.
     */
    public function test_g_only_home_legal_and_the_eight_auth_endpoints_are_public(): void
    {
        $public = [];

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'org/{organization}')) {
                continue;
            }

            $middleware = array_map(
                static fn ($item) => is_string($item) ? str($item)->before(':')->toString() : $item,
                app('router')->gatherRouteMiddleware($route),
            );

            if (in_array(\Illuminate\Auth\Middleware\Authenticate::class, $middleware, true)
                || in_array(EnsureOrganizationMember::class, $middleware, true)) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $public[] = $method.' '.$route->uri();
            }
        }

        sort($public);

        $this->assertSame([
            'GET org/{organization}',
            // TASK-1700 — « A propos » rejoint les surfaces publiques, par la
            // meme mesure que les trois de TASK-1698 : `git log -L` sur sa
            // ligne de route ne montre que T371 et T1450, jamais T1692. Le
            // signe le plus net que la fermeture n'etait pas voulue est que son
            // CTA est « Rejoindre » et que `discovery-bottom-nav` — la barre
            // des pages de DECOUVERTE, montee « que l'on soit connecte ou
            // non » — y mene en premiere position.
            //
            // Sa frontiere n'a pas disparu, elle a change de place : le
            // controleur porte desormais celle de la landing, mot pour mot. Et
            // elle est plus forte qu'avant — `about()` ne regardait pas
            // `is_public`, voir `test_g_bis` ci-dessous.
            'GET org/{organization}/about',
            // TASK-1939 (demande Cyril, 08/12) — presentation de l'application Google Play,
            // montage des mentions legales (contenu global, lien du pied de page et de la newsletter).
            'GET org/{organization}/app',
            // TASK-1898 — pages Google Play, montage des mentions legales.
            'GET org/{organization}/confidentialite',
            'GET org/{organization}/flowchart',
            'GET org/{organization}/forgot-password',
            // TASK-1737 — l'ecran d'installation de l'application, vu depuis
            // cette Organization.
            //
            // Pourquoi il EXISTE : la garde de lien de `TASK1699` / `TASK1700`
            // a refuse que le bandeau d'une surface tenant mene a la route
            // GLOBALE `/installer`. Et elle avait raison au-dela de la
            // doctrine — depuis la landing OFSH, le retour de cet ecran
            // pointait sur `url('/')`, qui redirige vers `/org/main` : on
            // changeait de TENANT en voulant revenir.
            //
            // Pourquoi il est PUBLIC : installer l'application ne demande pas
            // d'etre membre, exactement comme `home` et `about`.
            //
            // Ce qu'il rend : le meme gabarit que la route globale, et AUCUNE
            // lecture de tenant — pas meme son nom. La seule chose qu'il
            // apprend de l'Organization, c'est l'adresse de son accueil, pour
            // y revenir.
            //
            // Sa frontiere est portee par le CONTROLEUR, et ce choix est paye :
            // la premiere version etait une `Route::view()`, qui n'a pas de
            // controleur donc pas de garde, et rendait **200** pour une
            // Organization non publique la ou `/about` rend 302. Rien n'etait
            // divulgue du tenant, mais son EXISTENCE etait confirmee —
            // exactement l'oracle que `test_g_bis` ci-dessous mesure pour
            // `about()`. `OrganizationLandingController::installer()` recopie
            // donc ses deux gardes, et
            // `TASK1737PwaInstallScreenTest::test_the_scoped_screen_is_no_more_open_than_the_about_page`
            // exige que les deux routes rendent le MEME statut.
            'GET org/{organization}/installer',
            'GET org/{organization}/login',
            'GET org/{organization}/mentions-legales',
            'GET org/{organization}/mycelium',
            // TASK-1891 (decision Cyril, 23/11) — desinscription de la newsletter,
            // scopee : lien SIGNE envoye dans chaque lettre, sans connexion. Le
            // compte doit appartenir a cette Organization (404 sinon) ; le GET
            // n'ecrit rien, seuls les deux POST signes agissent.
            'GET org/{organization}/newsletter/desinscription/{compte}',
            'GET org/{organization}/open-source',
            'GET org/{organization}/register',
            // TASK-1925 R3 (decision Cyril, 01/12 : « deux desinscriptions ») —
            // desinscription des relances ciblees, meme frontiere que la
            // newsletter : lien SIGNE, compte de cette Organization (404 sinon),
            // le GET n'ecrit rien.
            'GET org/{organization}/relances/desinscription/{compte}',
            'GET org/{organization}/reset-password/{token}',
            // TASK-1903 — normes Securite des enfants, montage des mentions legales.
            'GET org/{organization}/securite-enfants',
            'GET org/{organization}/suppression-de-compte',
            'POST org/{organization}/forgot-password',
            'POST org/{organization}/login',
            'POST org/{organization}/newsletter/desinscription/{compte}',
            'POST org/{organization}/newsletter/desinscription/{compte}/annuler',
            'POST org/{organization}/register',
            'POST org/{organization}/relances/desinscription/{compte}',
            'POST org/{organization}/relances/desinscription/{compte}/annuler',
            'POST org/{organization}/reset-password',
        ], $public);
    }

    public function test_g_anonymous_requests_only_reach_home_legal_and_authentication(): void
    {
        $login = route('organization.login', $this->b);

        $this->get(route('organization.home', $this->b))->assertOk();
        $this->forgetOrganization();
        $this->get(route('organization.mentions-legales', $this->b))->assertOk();

        $formerlyPublic = [
            route('organization.shell.show', $this->b),
            route('organization.workshop.show', [$this->b, 'atelier-public']),
            route('organization.constitution', $this->b),
            route('organization.bug-reports.index', $this->b),
            route('organization.subscriptions', $this->b),
            route('organization.boucles.index', $this->b),
            route('organization.blog.index', $this->b),
            route('organization.blog.show', [$this->b, 'article-public']),
            route('organization.blog.category', [$this->b, 'categorie-publique']),
            route('organization.blog.tag', [$this->b, 'tag-public']),
            route('organization.agent-ia.profile.chat', [$this->b, $this->memberB]),
        ];

        foreach ($formerlyPublic as $url) {
            $this->forgetOrganization();
            $this->get($url)->assertRedirect($login);
        }

        // TASK-1698 — les trois destinations du pied QUITTENT cette liste, et
        // changent de colonne : elles rendent 200 a un anonyme. Elles n'y
        // etaient pas par decision de T1692 mais par l'effet du groupe ferme
        // par defaut, faute de l'opt-out que leurs TASK creatrices avaient
        // oublie (voir le docblock de `test_g_only_home_legal_…`).
        //
        // La contre-epreuve est ici plutot qu'en negatif : retirer trois
        // lignes d'une liste d'absences ne prouve rien, les voir rendre 200 si.
        foreach ([
            route('organization.flowchart', $this->b),
            route('organization.mycelium', $this->b),
            route('organization.open-source', $this->b),
            // TASK-1700 — « A propos » rejoint la meme colonne, et pour la
            // meme raison.
            route('organization.about', $this->b),
        ] as $url) {
            $this->forgetOrganization();
            $this->get($url)->assertOk();
        }

        $session = '00000000-0000-4000-8000-000000000169';
        $this->forgetOrganization();
        $this->post(route('organization.shell.message', $this->b), ['message' => 'bonjour'])
            ->assertRedirect($login);
        $this->forgetOrganization();
        $this->post(route('organization.workshop.session.interest', [$this->b, 'atelier-public', $session]))
            ->assertRedirect($login);
        $this->forgetOrganization();
        $this->delete(route('organization.workshop.session.interest.withdraw', [$this->b, 'atelier-public', $session]))
            ->assertRedirect($login);
    }

    /**
     * TASK-1700 — rouvrir « A propos » ne la transforme pas en oracle
     * d'existence sur les Organizations PRIVEES.
     *
     * C'est le trou reel qu'il fallait boucher : `about()` ne regardait pas
     * `is_public`. Tant que le groupe exigeait `auth` + `organization.member`,
     * personne ne pouvait l'atteindre sans etre membre et le manque ne se
     * voyait pas. L'opt-out seul aurait servi la page — et le NOM — de toute
     * Organization privee a n'importe qui.
     *
     * La frontiere du controleur est donc mesuree ici, sur les deux axes
     * qu'elle porte : non publique -> login borne, inactive -> 404.
     */
    public function test_g_bis_about_refuses_an_anonymous_visitor_on_a_private_organization(): void
    {
        $this->b->update(['is_public' => false]);
        $this->forgetOrganization();

        $reponse = $this->get(route('organization.about', $this->b));
        $reponse->assertRedirect(route('organization.login', ['organization' => $this->b->slug]));
        $this->assertStringNotContainsString($this->b->name, $reponse->getContent());

        // Et son membre, lui, continue d'y acceder.
        $this->forgetOrganization();
        $this->actingAs($this->memberB)->get(route('organization.about', $this->b))->assertOk();

        // Inactive : 404, et pour tout le monde.
        $this->b->update(['is_public' => true, 'is_active' => false]);
        $this->forgetOrganization();
        $this->get(route('organization.about', $this->b))->assertNotFound();
    }

    public function test_h_the_public_homepage_contains_no_private_tenant_content_or_dead_internal_links(): void
    {
        $privateAvatar = 'avatars/t1692-private-member.png';
        User::factory()->complete()->create([
            'organization_id' => $this->b->id,
            'name' => 'Membre Prive T1692',
            'avatar' => $privateAvatar,
        ]);

        foreach (['bouclepro_hero_v2', 'artscilab_hero', 'bouclepro_default'] as $template) {
            $this->b->update(['homepage_template' => $template]);
            $this->forgetOrganization();

            $response = $this->get(route('organization.home', $this->b))->assertOk();
            $response->assertViewHas('showInternalHomepageContent', false);
            $html = $response->getContent();

            $this->assertStringNotContainsString('Membre Prive T1692', $html);
            $this->assertStringNotContainsString('t1692-private-member.png', $html);
            $this->assertStringNotContainsString('<div class="avatars">', $html);
            $this->assertStringNotContainsString('data-guest-shell', $html);
            // TASK-1698 — Mycelium et le logigramme SORTENT de cette liste
            // d'absences : ce ne sont plus des « liens internes morts », leurs
            // pages sont publiques. Ce que ce test mesure est inchange — aucun
            // contenu prive de tenant, aucun lien qui ne mene nulle part — et
            // c'est precisement pourquoi ces deux-la n'y ont plus leur place :
            // ils menent quelque part, pour tout le monde.
            $this->assertStringContainsString('data-footer-mycelium', $html);
            $this->assertStringNotContainsString('data-bp-mobile-nav', $html);
            // TASK-1693 bug AQ — viser le MARQUEUR du rail, pas sa chaine de
            // classes : `<aside x-data class="hidden md:flex` cassait des qu'un
            // attribut etait ajoute sur la balise, ce qui vient d'arriver.
            // Ce que ces assertions garantissent est INCHANGE.
            $this->assertStringNotContainsString('data-bp-side-nav', $html);

            // TASK-1692, correctif post-CI — cette mesure etait une LISTE
            // D'ABSENCES, et elle etait trop large : elle interdisait tout
            // segment `/org/{slug}/…` sur l'accueil public, confondant « lien
            // interne » et « lien mort ». Un lien qui conduit un anonyme a la
            // connexion bornee a l'Organization n'est pas mort : c'est le
            // tunnel d'entree, et c'est ce que le produit publiait avant
            // TASK-1692. Les supprimer amputait l'affiche publique — la CI l'a
            // prouve sur 29 tests.
            //
            // On mesure donc l'inverse, et c'est plus fort : CHAQUE lien interne
            // reellement present sur l'accueil public doit, pour un anonyme,
            // rendre un REFUS. Jamais 200 — sauf les deux seules surfaces
            // publiques par decision (T1489) —, jamais 5xx.
            $liens = [];
            preg_match_all('#href="(https?://[^"]*/org/'.preg_quote($this->b->slug, '#').'/[^"]*)"#', $html, $m);
            foreach ($m[1] as $lien) {
                $liens[html_entity_decode($lien, ENT_QUOTES)] = true;
            }

            foreach (array_keys($liens) as $lien) {
                $this->forgetOrganization();
                $reponse = $this->get($lien);
                $statut = $reponse->getStatusCode();

                // L'attendu n'est pas une liste en dur mais la PILE REELLE du
                // lien : une surface sans `auth` effectif est joignable en
                // anonyme par construction (l'accueil, les mentions legales et
                // les portes `guest` de connexion/inscription) ; toute autre
                // doit refuser. Deriver l'attendu de la pile evite une liste qui
                // se perimerait au premier ajout de route.
                if ($this->lienExigeAuth($lien)) {
                    $this->assertContains(
                        $statut,
                        [302, 404],
                        "[{$lien}] : porte gardee, elle doit refuser un anonyme (redirection de connexion ou 404), jamais le servir",
                    );
                } else {
                    $this->assertSame(200, $statut, "[{$lien}] : surface publique, elle doit rester servie");
                }
            }

            $this->assertNotEmpty($liens, 'l\'accueil public porte bien des liens internes : sinon cette garde serait vide');

            $this->assertStringContainsString(route('organization.mentions-legales', $this->b), $html);
            $this->assertStringContainsString(route('organization.login', $this->b), $html);
        }

        $this->b->update(['homepage_template' => 'bouclepro_default']);
        $this->forgetOrganization();
        $foreign = $this->actingAs($this->memberA)
            ->get(route('organization.home', $this->b))
            ->assertOk()
            ->assertViewHas('showInternalHomepageContent', false)
            ->getContent();

        $this->assertStringNotContainsString('t1692-private-member.png', $foreign);
        $this->assertStringNotContainsString(route('organization.blog.index', $this->b), $foreign);
        $this->assertStringNotContainsString('data-bp-mobile-nav', $foreign);
        $this->assertStringNotContainsString('data-bp-side-nav', $foreign);
        $this->assertStringNotContainsString('data-mobile-topbar-notifications', $foreign);
        $this->assertStringNotContainsString('data-ai-fab', $foreign);

        $this->forgetOrganization();
        $own = $this->actingAs($this->memberB)
            ->get(route('organization.home', $this->b))
            ->assertOk()
            ->assertViewHas('showInternalHomepageContent', true)
            ->getContent();

        $this->assertStringContainsString(route('organization.blog.index', $this->b), $own);
        $this->assertStringContainsString('data-bp-mobile-nav', $own);
        $this->assertStringContainsString('data-bp-side-nav', $own);
        $this->assertStringContainsString('data-mobile-topbar-notifications', $own);

        $admin = User::factory()->complete()->create([
            'organization_id' => $this->a->id,
            'email_verified_at' => now(),
            'is_admin' => true,
        ]);
        $membersBefore = LoopMember::query()->where('user_id', $admin->id)->count();

        $this->forgetOrganization();
        $adminHomepage = $this->actingAs($admin)
            ->get(route('organization.home', $this->b))
            ->assertOk()
            ->assertViewHas('showInternalHomepageContent', true)
            ->getContent();

        $this->assertStringContainsString('data-bp-mobile-nav', $adminHomepage);
        $this->assertStringContainsString('data-bp-side-nav', $adminHomepage);
        $this->assertSame($membersBefore, LoopMember::query()->where('user_id', $admin->id)->count());
        $this->assertSame($this->a->id, $admin->fresh()->organization_id);
    }

    /**
     * TASK-1700 — « A propos » SORT de cette liste.
     *
     * Ce test mesure qu'une surface MEMBRE est bornee dans les deux sens : son
     * membre l'obtient, un etranger recoit 404. « A propos » n'est plus une
     * surface membre, la question n'a donc plus d'objet pour elle — et la
     * garder ici aurait fige sa fermeture une troisieme fois.
     *
     * Les deux autres restent, et c'est ce qui compte : si l'ouverture avait
     * deborde sur le Blog ou le Shell, ce test rougirait. Il devient la
     * contre-epreuve du perimetre de TASK-1700.
     */
    public function test_i_former_public_features_are_tenant_scoped_in_both_directions(): void
    {
        $surfaces = [
            fn (Organization $organization) => route('organization.blog.index', $organization),
            fn (Organization $organization) => route('organization.shell.show', $organization),
        ];

        foreach ($surfaces as $surface) {
            $this->forgetOrganization();
            $this->actingAs($this->memberB)->get($surface($this->b))->assertOk();

            $this->forgetOrganization();
            $this->actingAs($this->memberA)->get($surface($this->b))->assertNotFound();

            $this->forgetOrganization();
            $this->actingAs($this->memberB)->get($surface($this->a))->assertNotFound();
        }
    }

    public function test_j_the_eight_organization_authentication_endpoints_remain_reachable(): void
    {
        $base = route('organization.home', $this->b);
        $login = $base.'/login';
        $register = $base.'/register';
        $forgot = $base.'/forgot-password';
        $reset = $base.'/reset-password';

        $this->get($login)->assertOk();
        $this->get($register)->assertOk();
        $this->get($forgot)->assertOk();
        $this->get($reset.'/token-t1692')->assertOk();

        $this->from($login)->post($login, [])->assertRedirect($login)->assertSessionHasErrors();
        $this->from($register)->post($register, [])->assertRedirect($register)->assertSessionHasErrors();
        $this->from($forgot)->post($forgot, [])->assertRedirect($forgot)->assertSessionHasErrors();
        $this->from($reset)->post($reset, [])->assertRedirect($reset)->assertSessionHasErrors();
    }

    private function organizationFeedSnapshot(User $member, Organization $organization): string
    {
        $html = $this->actingAs($member)
            ->get(route('organization.flux', ['organization' => $organization->slug]))
            ->assertOk()
            ->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

        foreach ($matches[1] as $candidate) {
            $decoded = html_entity_decode($candidate, ENT_QUOTES);

            if (str_contains($decoded, 'organization-feed')) {
                return $decoded;
            }
        }

        $this->fail('Le vrai snapshot Livewire `organization-feed` est absent.');
    }

    private function livewireUpdate(User $actor, string $snapshot)
    {
        return $this->actingAs($actor)
            ->withHeaders(['X-Livewire' => 'true'])
            ->postJson(app(HandleRequests::class)->getUpdateUri(), ['components' => [[
                'snapshot' => $snapshot,
                'updates' => [],
                'calls' => [],
            ]]]);
    }

    private function installMembershipProbe(): \ArrayObject
    {
        $observations = new \ArrayObject;

        $this->app->bind(EnsureOrganizationMember::class, function () use ($observations) {
            return new class($observations)
            {
                public function __construct(private \ArrayObject $observations) {}

                public function handle($request, $next, ?string $mode = null)
                {
                    $this->observations->append([
                        'user_id' => $request->user()?->id,
                        'organization_id' => currentOrganization()?->id,
                        'path' => $request->path(),
                        'route' => $request->route()?->getName(),
                        'route_organization' => $request->route('organization'),
                    ]);

                    return (new EnsureOrganizationMember)->handle($request, $next, $mode);
                }
            };
        });

        return $observations;
    }

    public function test_legal_pages_render_no_internal_navigation_for_anonymous(): void
    {
        // Global legal page.
        $global = $this->get(route('mentions-legales'))->assertOk()->getContent();
        foreach (self::INTERNAL_DESTINATIONS as $segment) {
            $this->assertStringNotContainsString($segment, $global);
        }
        $this->assertStringNotContainsString('data-bp-mobile-nav', $global);
        $this->assertStringNotContainsString('data-bp-side-nav', $global);

        // Organization-prefixed legal page. The bare segment is too loose here
        // (`/blog` matches nothing else on the page, but `/explorer` would also
        // match the public Open Source explorer), so each destination is
        // checked as the org-scoped path it would really be rendered as.
        $org = $this->get(route('organization.mentions-legales', $this->b))->assertOk()->getContent();
        foreach (self::INTERNAL_DESTINATIONS as $segment) {
            $this->assertStringNotContainsString('/org/'.$this->b->slug.$segment, $org);
        }
        $this->assertStringNotContainsString('data-bp-mobile-nav', $org);
        $this->assertStringNotContainsString('data-bp-side-nav', $org);
    }

    /**
     * TASK-1692 / MICRO-07 — la page legale reste PUBLIQUE, sa navigation
     * devient MEMBRE.
     *
     * `mentions-legales` ne gardait sa navigation que derriere
     * `auth()->check()` : l'authentification seule, qui ne dit rien de
     * l'Organization ECRITE dans l'URL. Mesure avant correctif, un membre de A
     * ouvrant `/org/B/mentions-legales` recevait les 6 destinations internes de
     * B, prefixees de son slug (`dashboard` 1, `loops` 3, `agenda` 3,
     * `membres` 3, `blog` 4, `explorer` 2) et les deux marqueurs de la barre
     * basse. Le refus anonyme, lui, etait deja tenu : c'est pourquoi aucun test
     * ne voyait cette porte.
     *
     * Les deux sens sont mesures dans le MEME test : sans la contre-epreuve du
     * membre legitime, un `show-internal-navigation` cable a `false` rendrait
     * ce test vert en ayant retire la navigation a tout le monde.
     */
    public function test_legal_pages_hide_internal_navigation_from_a_non_member_but_keep_it_for_a_member(): void
    {
        $foreign = $this->actingAs($this->memberA)
            ->get(route('organization.mentions-legales', $this->b))
            ->assertOk()
            ->getContent();

        foreach (self::INTERNAL_DESTINATIONS as $segment) {
            $this->assertStringNotContainsString('/org/'.$this->b->slug.$segment, $foreign);
        }
        $this->assertStringNotContainsString('data-bp-mobile-nav', $foreign);
        $this->assertStringNotContainsString('data-bp-side-nav', $foreign);

        // Contre-epreuve : le membre de B garde sa navigation sur la meme page.
        $own = $this->actingAs($this->memberB->fresh())
            ->get(route('organization.mentions-legales', $this->b))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('/org/'.$this->b->slug.'/dashboard', $own);
        $this->assertStringContainsString('data-bp-mobile-nav', $own);
    }

    private function forgetOrganization(): void
    {
        app()->forgetInstance('current_organization');
    }

    /**
     * Le lien exige-t-il `auth` dans sa pile EFFECTIVE ?
     *
     * `Router::gatherRouteMiddleware()` et non `gatherMiddleware()` : seul le
     * premier soustrait `excludedMiddleware()`, et tout le contrat TASK-1692
     * repose sur des exclusions nominatives posees sur un groupe garde.
     */
    private function lienExigeAuth(string $lien): bool
    {
        $route = app('router')->getRoutes()->match(
            \Illuminate\Http\Request::create($lien, 'GET')
        );

        foreach (app('router')->gatherRouteMiddleware($route) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            $classe = explode(':', $middleware, 2)[0];

            if ($classe === 'auth' || is_a($classe, \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class, true)) {
                return true;
            }
        }

        return false;
    }
}
