<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Entraide\DateAffichee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 (demande Cyril, 05/12) — les retouches de la page d'une demande d'entraide qui ne
 * tiennent qu'à un libellé ou à un affichage : un test par point (P7 et suivants).
 */
class TASK1935FicheDemandeDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private User $visiteur;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935fd', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');
        Http::preventStrayRequests();
        Http::fake();

        $this->aide = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->visiteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        // Des valeurs ÉCRITES, pas celles de la fabrique : un nom de catégorie d'un seul mot se
        // retrouverait cent fois dans la page, et une description tirée trop courte ferait
        // échouer la validation du formulaire — deux rouges intermittents.
        $this->demande = ServiceRequest::factory()->forUser($this->aide)->create([
            'organization_id' => $this->org->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id, 'name_b2c' => 'Catégorie témoin 1935', 'name_b2b' => 'Catégorie témoin 1935'])->id,
            'status' => 'open', 'budget_min' => 30, 'budget_max' => 60, 'delivery_mode' => 'remote', 'deadline' => null, 'skill_id' => null,
            'title' => 'Une demande témoin pour la fiche',
            'description' => 'Une description suffisamment longue pour passer la règle de validation du formulaire de demande, sans rien dire de plus.',
        ]);
    }

    private function fiche(?User $qui = null): string
    {
        return $this->actingAs($qui ?? $this->visiteur)
            ->get(route('organization.requests.show', ['organization' => $this->org->slug, 'request' => $this->demande]))
            ->assertOk()->getContent();
    }

    /** P7 — la barre du haut porte le nom de la page vers laquelle elle ramène. */
    public function test_p7_la_barre_du_haut_dit_entraide(): void
    {
        $html = $this->fiche();

        $this->assertStringContainsString('data-request-topbar-title>Entraide</span>', $html);
        // Ordinateur ET téléphone (barre mobile du gabarit) : plus de « Demandes d'entraide ».
        $this->assertStringNotContainsString('Demandes d&#039;entraide', $html);
        $this->assertStringNotContainsString("Demandes d'entraide", $html);
    }

    /** P7 (suite) — la page d'une PROPOSITION porte la même barre : « Entraide ». */
    public function test_p7_la_barre_du_haut_d_une_proposition_dit_entraide(): void
    {
        $proposition = Service::factory()->forUser($this->aide)->forCategory(Category::factory()->create(['organization_id' => $this->org->id]))
            ->create(['organization_id' => $this->org->id, 'status' => 'active']);

        $html = $this->actingAs($this->visiteur)
            ->get(route('organization.services.show', ['organization' => $this->org->slug, 'service' => $proposition]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-service-topbar-title>Entraide</span>', $html);
        $this->assertStringNotContainsString('Propositions d&#039;entraide', $html);
        $this->assertStringNotContainsString("Propositions d'entraide", $html);
    }

    /** P8 — un commentaire porte sa date et son heure (de Paris), pas « il y a 2 semaines ». */
    public function test_p8_un_commentaire_affiche_sa_date_et_son_heure(): void
    {
        $commentaire = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->visiteur->id, 'content' => 'Une suggestion.', 'is_approved' => true,
        ]);
        // 23 novembre 2026, 15:45 UTC = 16:45 à Paris (heure d'hiver).
        $commentaire->forceFill(['created_at' => Carbon::parse('2026-11-23 15:45:00', 'UTC')])->saveQuietly();

        Livewire::actingAs($this->aide)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->assertSee('23/11/26 à 16:45')
            ->assertDontSee('il y a');

        // En été le décalage est de deux heures, et l'anglais a son format.
        $this->assertSame('14/07/26 à 10:05', DateAffichee::courte(Carbon::parse('2026-07-14 08:05:00', 'UTC')));
        app()->setLocale('en');
        $this->assertSame('11/23/26 at 4:45 PM', DateAffichee::courte(Carbon::parse('2026-11-23 15:45:00', 'UTC')));
    }

    /** P9 — sous la durée, les points seuls : plus de « de temps partagé ». */
    public function test_p9_la_fiche_ne_dit_plus_de_temps_partage(): void
    {
        $html = $this->fiche();

        $this->assertStringNotContainsString('de temps partagé', $html);
        $this->assertMatchesRegularExpression('#<p class="text-xs text-gray-500">\s*30–60 pts\s*</p>#', $html);
    }

    /** P10 — la fiche date la diffusion, et la dernière modification du CONTENU s'il y en a eu une. */
    public function test_p10_la_fiche_date_la_diffusion_et_la_derniere_modification(): void
    {
        $this->demande->forceFill(['created_at' => Carbon::parse('2026-11-04 09:12:00', 'UTC')])->saveQuietly();

        $html = $this->fiche();
        $this->assertStringContainsString('Publiée le 04/11/26 à 10:12', $html);
        $this->assertStringNotContainsString('data-request-edited', $html, 'jamais modifiée : pas de date de modification');

        // Clôturer puis rouvrir change le statut, pas le contenu : toujours « jamais modifiée ».
        $this->demande->update(['status' => 'closed']);
        $this->demande->update(['status' => 'open']);
        $this->assertNull($this->demande->fresh()->edited_at);

        // L'auteur modifie le texte : la modification est datée, quel que soit le chemin (règle du modèle).
        Carbon::setTestNow(Carbon::parse('2026-12-05 11:25:00', 'UTC'));
        $this->actingAs($this->aide)->put(route('organization.requests.update', [$this->org->slug, $this->demande]), [
            'title' => $this->demande->title,
            'description' => str_repeat('Une description modifiée après coup, assez longue pour la règle. ', 3),
            'category_id' => $this->demande->category_id,
            'delivery_mode' => $this->demande->delivery_mode,
            'budget_min' => 30,
            'budget_max' => 60,
        ])->assertSessionHasNoErrors();
        Carbon::setTestNow();

        $this->assertTrue(Carbon::parse('2026-12-05 11:25:00', 'UTC')->equalTo($this->demande->fresh()->edited_at));
        $html = $this->fiche();
        $this->assertStringContainsString('Publiée le 04/11/26 à 10:12', $html);
        $this->assertStringContainsString('Modifiée le 05/12/26 à 12:25', $html);
    }

    /** P10 — ajouter une pièce jointe, sans toucher au texte, date aussi la modification. */
    public function test_p10_une_piece_jointe_ajoutee_date_la_modification(): void
    {
        Storage::fake('public');

        $this->actingAs($this->aide)->put(route('organization.requests.update', [$this->org->slug, $this->demande]), [
            'title' => $this->demande->title,
            'description' => $this->demande->description,
            'category_id' => $this->demande->category_id,
            'delivery_mode' => $this->demande->delivery_mode,
            'budget_min' => 30,
            'budget_max' => 60,
            'attachments' => [UploadedFile::fake()->image('photo.jpg')],
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($this->demande->fresh()->edited_at);
    }

    /**
     * P11 — sur ordinateur la catégorie figurait deux fois (barre du haut et au-dessus du titre) :
     * elle n'y figure plus qu'une fois, remplacée par les boucles où la demande est diffusée.
     * P16 (demande Cyril, 05/12) — ces boucles sont SOUS le titre, sur téléphone comme sur
     * ordinateur, et plus dans la barre du haut.
     */
    public function test_p16_les_boucles_liees_sont_sous_le_titre_et_la_categorie_une_seule_fois(): void
    {
        $categorie = Category::query()->findOrFail($this->demande->category_id);
        $publique = $this->boucle('Veille collaborative', 'public');
        $privee = $this->boucle('Cercle fermé', 'private');
        foreach ([$publique, $privee] as $boucle) {
            LoopMessage::create([
                'loop_id' => $boucle->id, 'sender_id' => $this->aide->id, 'organization_id' => $this->org->id,
                'body' => 'Demande', 'type' => 'help_request',
                'metadata' => ['projection_type' => 'service_request', 'service_request_id' => $this->demande->id],
            ]);
        }

        // Un membre quelconque : la boucle publique par son nom, la privée sans son nom.
        $html = $this->fiche($this->visiteur);
        $this->assertSame(1, substr_count($html, e($categorie->displayName('transactions'))), 'la catégorie ne figure plus qu\'une fois');
        preg_match('#</h1>\s*(?:\{\{--.*?--\}\}\s*)?<div class="[^"]*" data-request-loops>(.*?)</div>#s', $html, $sousLeTitre);
        $this->assertNotEmpty($sousLeTitre, 'les boucles sont juste sous le titre');
        $this->assertSame(2, substr_count($sousLeTitre[1], 'data-entraide-boucle'));
        $this->assertSame(2, substr_count($html, 'data-entraide-boucle'), 'un seul endroit : ni la barre du haut, ni au-dessus du titre');
        $this->assertStringNotContainsString('md:hidden', $sousLeTitre[1], 'téléphone ET ordinateur');
        $this->assertStringContainsString('<circle cx="12" cy="12" r="8"/>', $sousLeTitre[1], 'l\'icône « Boucle »');
        $this->assertStringContainsString('Veille collaborative', $sousLeTitre[1]);
        $this->assertStringContainsString('Boucle privée', $sousLeTitre[1]);
        $this->assertStringNotContainsString('Cercle fermé', $html, 'le nom d\'une boucle privée n\'est pas donné à qui n\'en est pas membre');

        // L'aidé, membre des deux : les deux noms.
        $pourLAide = $this->fiche($this->aide);
        $this->assertStringContainsString('Cercle fermé', $pourLAide);
    }

    /**
     * P17 (demande Cyril, 05/12) — sur téléphone, le temps passe SOUS le titre, qui prend toute
     * la largeur ; à partir de `sm`, il revient à droite.
     */
    public function test_p17_sur_telephone_le_titre_prend_toute_la_largeur(): void
    {
        $html = $this->fiche();

        $this->assertMatchesRegularExpression('#<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between" data-request-header>\s*<div class="min-w-0 flex-1">#', $html);
        $this->assertStringContainsString('<div class="sm:ml-4 sm:flex-shrink-0 sm:text-right" data-request-time>', $html);
        // Le titre est dans la première colonne, le temps dans la seconde : le titre vient avant.
        $this->assertLessThan(strpos($html, 'data-request-time'), strpos($html, '<h1'));
    }

    public function test_p11_sans_boucle_la_barre_ne_porte_rien(): void
    {
        $html = $this->fiche();

        $this->assertStringNotContainsString('data-request-loops', $html);
        $this->assertStringNotContainsString('data-entraide-boucle', $html);
    }

    /** P4 (suite) — l'administration d'organisation dit « En cours » elle aussi, sans l'ancien statut. */
    public function test_p4_l_administration_d_organisation_dit_en_cours(): void
    {
        $this->org->update(['admin_id' => $this->aide->id]);

        $html = $this->actingAs($this->aide)
            ->get(route('organization.admin.requests', $this->org->slug))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<option value="open"[^>]*>En cours</option>#', $html);
        $this->assertStringNotContainsString('value="in_progress"', $html);
        $this->assertMatchesRegularExpression('#<span class="px-2 py-0\.5 rounded text-xs[^"]*">En cours</span>#', $html);
        $this->assertStringNotContainsString('Ouverte', $html);
    }

    private function boucle(string $nom, string $visibilite): Loop
    {
        $boucle = Loop::factory()->create([
            'organization_id' => $this->org->id, 'created_by' => $this->aide->id, 'status' => 'active', 'name' => $nom, 'visibility' => $visibilite,
        ]);
        LoopMember::create([
            'loop_id' => $boucle->id, 'user_id' => $this->aide->id, 'organization_id' => $this->org->id,
            'role' => 'owner', 'status' => 'active', 'joined_at' => now(),
        ]);

        return $boucle;
    }
}
