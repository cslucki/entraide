<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Entraide\AnnonceSlug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 P12 (demande Cyril, 05/12) — des adresses lisibles pour les demandes et les
 * propositions : slug tiré du titre à la création, stable, unique par organisation ; les anciennes
 * annonces sont rattrapées par la migration ; une adresse par identifiant redirige vers le slug.
 */
class TASK1935P12SlugsDesAnnoncesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private Category $categorie;

    private const DESCRIPTION = 'Une description suffisamment longue pour passer la règle de validation du formulaire, sans rien dire de plus que nécessaire.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p12', 'is_active' => true, 'is_public' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();

        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
    }

    private function publierUneDemande(string $titre): ServiceRequest
    {
        $this->actingAs($this->membre)->post(route('organization.requests.store', $this->org->slug), [
            'title' => $titre, 'description' => self::DESCRIPTION, 'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote', 'budget_min' => 30,
        ])->assertSessionHasNoErrors();

        return ServiceRequest::query()->where('title', $titre)->latest('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function publierUneProposition(string $titre): Service
    {
        $this->actingAs($this->membre)->post(route('organization.services.store', $this->org->slug), [
            'title' => $titre, 'description' => self::DESCRIPTION, 'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote', 'points_cost' => 30,
        ])->assertSessionHasNoErrors();

        return Service::query()->where('title', $titre)->latest('created_at')->orderByDesc('id')->firstOrFail();
    }

    private function urlDemande(string $segment, array $requete = []): string
    {
        return route('organization.requests.show', array_merge(['organization' => $this->org->slug, 'request' => $segment], $requete));
    }

    private function urlProposition(string $segment): string
    {
        return route('organization.services.show', ['organization' => $this->org->slug, 'service' => $segment]);
    }

    public function test_une_demande_recoit_son_slug_a_la_creation_et_les_homonymes_sont_suffixes(): void
    {
        $premiere = $this->publierUneDemande('Témoignages pour la newsletter OFSH');
        $seconde = $this->publierUneDemande('Témoignages pour la newsletter OFSH');

        $this->assertSame('temoignages-pour-la-newsletter-ofsh', $premiere->slug);
        $this->assertSame('temoignages-pour-la-newsletter-ofsh-2', $seconde->slug);
        $this->assertSame($premiere->slug, $premiere->publicRouteKey());
    }

    public function test_la_page_s_ouvre_par_le_slug_et_l_identifiant_y_redirige(): void
    {
        $demande = $this->publierUneDemande('Besoin de relecture pour un dossier');

        $this->actingAs($this->membre)->get($this->urlDemande($demande->slug))
            ->assertOk()->assertSee('Besoin de relecture pour un dossier');

        // L'ancienne adresse (emails, notifications déjà envoyés) mène à la nouvelle, chaîne de requête comprise.
        $this->actingAs($this->membre)->get($this->urlDemande($demande->id, ['commentaire' => 'abc']))
            ->assertStatus(301)
            ->assertRedirect($this->urlDemande($demande->slug, ['commentaire' => 'abc']));

        // Un slug inconnu : 404, pas une autre demande.
        $this->actingAs($this->membre)->get($this->urlDemande('un-slug-qui-n-existe-pas'))->assertNotFound();
    }

    public function test_le_slug_ne_suit_pas_le_titre(): void
    {
        $demande = $this->publierUneDemande('Besoin de relecture pour un dossier');

        $this->actingAs($this->membre)->put(route('organization.requests.update', [$this->org->slug, $demande]), [
            'title' => 'Un tout autre titre après modification', 'description' => self::DESCRIPTION,
            'category_id' => $this->categorie->id, 'delivery_mode' => 'remote', 'budget_min' => 30,
        ])->assertSessionHasNoErrors();

        $demande->refresh();
        $this->assertSame('Un tout autre titre après modification', $demande->title);
        $this->assertSame('besoin-de-relecture-pour-un-dossier', $demande->slug, 'un lien partagé reste bon');
        $this->actingAs($this->membre)->get($this->urlDemande($demande->slug))->assertOk();
    }

    public function test_une_annonce_sans_slug_garde_son_adresse_par_identifiant_sans_redirection(): void
    {
        // Créée hors du formulaire (fabrique, jeu de démonstration) : pas de slug, comportement d'avant.
        $demande = ServiceRequest::factory()->forUser($this->membre)->create([
            'organization_id' => $this->org->id, 'category_id' => $this->categorie->id, 'status' => 'open',
        ]);

        $this->assertNull($demande->slug);
        $this->assertSame((string) $demande->id, $demande->publicRouteKey());
        $this->actingAs($this->membre)->get($this->urlDemande($demande->id))->assertOk();
    }

    public function test_le_meme_slug_vit_dans_deux_organisations_sans_se_melanger(): void
    {
        $demande = $this->publierUneDemande('Besoin de relecture pour un dossier');

        $autreOrg = Organization::factory()->create(['slug' => 'autre-1935p12', 'is_active' => true, 'is_public' => true]);
        $ailleurs = ServiceRequest::factory()->create([
            'organization_id' => $autreOrg->id, 'user_id' => User::factory()->complete()->create(['organization_id' => $autreOrg->id])->id,
            'category_id' => Category::factory()->create(['organization_id' => $autreOrg->id])->id, 'status' => 'open',
            'title' => 'Besoin de relecture pour un dossier',
        ]);

        // Le même titre donne le même slug ailleurs : l'unicité est PAR organisation.
        $this->assertSame($demande->slug, AnnonceSlug::attribuer($ailleurs));

        // Et dans mon organisation, ce slug désigne MA demande.
        $this->assertTrue($demande->is(AnnonceSlug::resoudre(ServiceRequest::class, $demande->slug, $this->org->id)));
        $this->assertTrue($ailleurs->is(AnnonceSlug::resoudre(ServiceRequest::class, $demande->slug, $autreOrg->id)));
        // L'identifiant d'une demande d'une AUTRE organisation ne s'ouvre pas ici.
        $this->actingAs($this->membre)->get($this->urlDemande($ailleurs->id))->assertNotFound();
    }

    public function test_une_proposition_a_le_meme_mecanisme(): void
    {
        $proposition = $this->publierUneProposition('Atelier de prise en main de Qualiopi');

        $this->assertSame('atelier-de-prise-en-main-de-qualiopi', $proposition->slug);
        $this->actingAs($this->membre)->get($this->urlProposition($proposition->slug))
            ->assertOk()->assertSee('Atelier de prise en main de Qualiopi');
        $this->actingAs($this->membre)->get($this->urlProposition($proposition->id))
            ->assertStatus(301)->assertRedirect($this->urlProposition($proposition->slug));

        // Une demande et une proposition peuvent porter le même slug : ce sont deux adresses.
        $demande = $this->publierUneDemande('Atelier de prise en main de Qualiopi');
        $this->assertSame($proposition->slug, $demande->slug);
    }

    public function test_les_formulaires_de_creation_ne_sont_pas_pris_pour_des_slugs(): void
    {
        $this->actingAs($this->membre)->get(route('organization.requests.create', $this->org->slug))
            ->assertOk()->assertSee('name="title"', false);
        $this->actingAs($this->membre)->get(route('organization.services.create', $this->org->slug))
            ->assertOk()->assertSee('name="title"', false);

        // Un titre qui donnerait un segment réservé, ou rien, reçoit un slug qui ne heurte aucune route.
        $this->assertSame('demande-create', AnnonceSlug::depuisLeTitre('Create', 'demande'));
        $this->assertSame('proposition', AnnonceSlug::depuisLeTitre('🎁🎁🎁', 'proposition'));
        $this->assertSame('demande-01a1a77c-9bcf-71a8-a349-9bfec26f29bc', AnnonceSlug::depuisLeTitre('01a1a77c-9bcf-71a8-a349-9bfec26f29bc', 'demande'));
        // Un titre trop long est coupé au dernier mot ENTIER, jamais au milieu d'un mot.
        $long = 'Besoin d’un programme d’entraînement simple pour s’améliorer au foot ou garder la forme';
        $this->assertSame('besoin-dun-programme-dentrainement-simple-pour-sameliorer-au-foot-ou-garder-la', AnnonceSlug::depuisLeTitre($long, 'demande'));
        $this->assertLessThanOrEqual(AnnonceSlug::MAX, strlen(AnnonceSlug::depuisLeTitre(str_repeat('Un titre très long ', 20), 'demande')));
        $this->assertSame(str_repeat('a', AnnonceSlug::MAX), AnnonceSlug::depuisLeTitre(str_repeat('a', 120), 'demande'), 'un seul mot interminable est coupé net');
    }

    public function test_la_migration_rattrape_les_annonces_deja_publiees(): void
    {
        // Trois demandes anciennes sans slug, dont deux homonymes, plus une proposition et une
        // demande qui a DÉJÀ son slug.
        $ancienne = fn (string $titre, string $date) => ServiceRequest::factory()->forUser($this->membre)->create([
            'organization_id' => $this->org->id, 'category_id' => $this->categorie->id, 'status' => 'open',
            'title' => $titre, 'created_at' => $date,
        ]);
        $longue = $ancienne('Besoin d’un programme d’entraînement simple pour s’améliorer au foot ou garder la forme', '2026-09-30 10:00:00');
        $a = $ancienne('Financement d’une formation', '2026-10-01 10:00:00');
        $b = $ancienne('Financement d’une formation', '2026-10-02 10:00:00');
        $c = $ancienne('Create', '2026-10-03 10:00:00');
        $dejaNommee = $ancienne('Peu importe le titre', '2026-10-04 10:00:00');
        $dejaNommee->forceFill(['slug' => 'financement-dune-formation-2'])->saveQuietly();
        $proposition = Service::factory()->forUser($this->membre)->forCategory($this->categorie)
            ->create(['organization_id' => $this->org->id, 'status' => 'active', 'title' => 'Relecture de dossiers']);
        $avant = DB::table('service_requests')->where('id', $a->id)->value('updated_at');

        (require database_path('migrations/2026_12_05_120000_add_slug_to_service_requests_and_services.php'))->up();

        // Même règle que le service, dans l'ordre de publication ; un slug déjà pris est sauté.
        $this->assertSame(AnnonceSlug::depuisLeTitre('Financement d’une formation', 'demande'), $a->fresh()->slug);
        $this->assertSame('financement-dune-formation', $a->fresh()->slug);
        $this->assertSame(AnnonceSlug::depuisLeTitre($longue->title, 'demande'), $longue->fresh()->slug, 'la migration coupe comme le service');
        $this->assertSame('financement-dune-formation-3', $b->fresh()->slug);
        $this->assertSame('demande-create', $c->fresh()->slug);
        $this->assertSame('financement-dune-formation-2', $dejaNommee->fresh()->slug, 'un slug existant ne change pas');
        $this->assertSame('relecture-de-dossiers', $proposition->fresh()->slug);
        $this->assertSame($avant, DB::table('service_requests')->where('id', $a->id)->value('updated_at'), 'donner une adresse ne modifie pas l\'annonce');

        // Rejouable : un second passage ne change rien.
        (require database_path('migrations/2026_12_05_120000_add_slug_to_service_requests_and_services.php'))->up();
        $this->assertSame('financement-dune-formation-3', $b->fresh()->slug);

        // Et l'annonce rattrapée s'ouvre par son slug.
        $this->actingAs($this->membre)->get($this->urlDemande('financement-dune-formation'))->assertOk();
    }

    /**
     * P23 (signalé par Cyril, 05/12) — les pages de SUIVI du tableau de bord (« Mes demandes »,
     * « Mes propositions ») s'ouvrent par le slug ; l'identifiant y redirige (301, chaîne de
     * requête conservée) ; les listes pointent directement sur le slug. `consume.org` retire
     * `organization` des paramètres : la redirection le reprend des segments d'origine.
     */
    public function test_p23_les_pages_de_suivi_du_tableau_de_bord_passent_par_le_slug(): void
    {
        $demande = $this->publierUneDemande('Besoin d un coup de main sur Excel');
        $proposition = $this->publierUneProposition('Je relis vos CV');

        $suiviDemande = fn (string $segment, array $q = []) => route('organization.dashboard.requests.detail', array_merge(['organization' => $this->org->slug, 'serviceRequest' => $segment], $q));
        $suiviProposition = fn (string $segment) => route('organization.dashboard.services.detail', ['organization' => $this->org->slug, 'service' => $segment]);

        $this->actingAs($this->membre)->get($suiviDemande($demande->id, ['onglet' => 'x']))
            ->assertStatus(301)->assertRedirect($suiviDemande($demande->slug, ['onglet' => 'x']));
        $this->actingAs($this->membre)->get($suiviDemande($demande->slug))->assertOk()->assertSee('Besoin d un coup de main sur Excel');
        $this->actingAs($this->membre)->get($suiviProposition($proposition->id))
            ->assertStatus(301)->assertRedirect($suiviProposition($proposition->slug));
        $this->actingAs($this->membre)->get($suiviProposition($proposition->slug))->assertOk()->assertSee('Je relis vos CV');

        // Les listes du tableau de bord pointent directement sur le slug.
        $this->actingAs($this->membre)->get(route('organization.dashboard.requests', $this->org->slug))
            ->assertOk()->assertSee($suiviDemande($demande->slug), false);
        $this->actingAs($this->membre)->get(route('organization.dashboard.services', $this->org->slug))
            ->assertOk()->assertSee($suiviProposition($proposition->slug), false);

        // Slug inconnu : 404 ; la demande d'un autre : 403 (inchangé).
        $this->actingAs($this->membre)->get($suiviDemande('inconnue'))->assertNotFound();
        $autre = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->actingAs($autre)->get($suiviDemande($demande->slug))->assertForbidden();
    }
}
