<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 P13 (demande Cyril, 05/12) — l'image jointe à un commentaire s'agrandit
 * dans la page (aperçu du fil), plus dans un autre onglet.
 * TASK-1935 P20 — toutes les pièces jointes sont des carrés de 96 px (image ou fichier,
 * icône et couleur du type) ; le PDF s'ouvre aussi dans l'aperçu ; un Excel ou un Word
 * se télécharge. Mêmes tuiles pour les pièces jointes de la demande.
 */
class TASK1935P13ImageDeCommentaireEnPopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_image_et_pdf_ouvrent_l_apercu_et_l_excel_se_telecharge(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1935-p13', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $org);

        $auteur = User::factory()->complete()->create(['organization_id' => $org->id]);
        $demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $commentaire = EntraideComment::create([
            'organization_id' => $org->id, 'commentable_type' => $demande->getMorphClass(), 'commentable_id' => $demande->getKey(),
            'user_id' => $auteur->id, 'content' => 'Une photo et un devis.', 'is_approved' => true,
        ]);
        $image = $commentaire->files()->create([
            'organization_id' => $org->id, 'path' => 'entraide-comment-files/photo.png', 'original_name' => 'photo.png', 'mime_type' => 'image/png', 'size' => 100,
        ]);
        $pdf = $commentaire->files()->create([
            'organization_id' => $org->id, 'path' => 'entraide-comment-files/devis.pdf', 'original_name' => 'devis.pdf', 'mime_type' => 'application/pdf', 'size' => 100,
        ]);

        $excel = $commentaire->files()->create([
            'organization_id' => $org->id, 'path' => 'entraide-comment-files/liste.xlsx', 'original_name' => 'liste.xlsx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'size' => 100,
        ]);

        $html = Livewire::actingAs($auteur)->test(EntraideComments::class, ['annonce' => $demande])->html();

        // P13 puis P20 — l'image : une tuile-bouton qui ouvre l'aperçu, plus un lien vers un autre onglet.
        $this->assertMatchesRegularExpression('/<button type="button" class="[^"]*h-24 w-24[^"]*" data-entraide-comment-file="'.$image->id.'"\s+x-on:click="const images = [^"]*apercu = \{ genre: [^"]*image[^"]*photo\.png/', $html);
        // P20 — le PDF s'ouvre lui aussi dans l'aperçu (dans le navigateur).
        $this->assertMatchesRegularExpression('/<button type="button" class="[^"]*h-24 w-24[^"]*" data-entraide-comment-file="'.$pdf->id.'"\s+x-on:click="const images = [^"]*apercu = \{ genre: [^"]*pdf[^"]*devis\.pdf/', $html);
        // P20 — un Excel se télécharge, sur la même tuile de 96 px, avec son type affiché.
        $this->assertMatchesRegularExpression('/<a href="[^"]*liste\.xlsx" download="liste\.xlsx" class="[^"]*h-24 w-24[^"]*" data-entraide-comment-file="'.$excel->id.'"/', $html);
        $this->assertStringContainsString('bg-emerald-700">XLSX</span>', $html);
        $this->assertStringContainsString('bg-red-600">PDF</span>', $html);

        // L'aperçu est dans le fil, son état sur la racine du composant ; l'iframe du PDF n'est créée qu'à l'ouverture.
        $this->assertStringContainsString('data-apercu-piece', $html);
        $this->assertStringContainsString('x-data="{ apercu: null }"', $html);
        $this->assertMatchesRegularExpression('/<template x-if="apercu\?\.genre === \'pdf\'">\s*<iframe/', $html);
        $this->assertStringNotContainsString('target="_blank" rel="noopener" data-entraide-comment-file', $html);

        // P22 — le diaporama : le groupe des tuiles, chaque image portant son adresse et son nom,
        // un clic qui emporte toutes les images du groupe, et les flèches / le compteur de l'aperçu.
        $this->assertStringContainsString('data-entraide-comment-files data-pieces-groupe', $html);
        $this->assertMatchesRegularExpression('/data-piece-genre="image" data-piece-url="[^"]*photo\.png" data-piece-nom="photo\.png"/', $html);
        $this->assertStringContainsString("querySelectorAll('[data-piece-genre=image]')", $html);
        $this->assertStringContainsString('data-apercu-precedente', $html);
        $this->assertStringContainsString('data-apercu-suivante', $html);
        $this->assertStringContainsString('data-apercu-compteur', $html);
        $this->assertStringContainsString('x-on:keydown.arrow-right.window', $html);
    }

    /** P20 — les pièces jointes de la DEMANDE prennent les mêmes tuiles et le même aperçu. */
    public function test_les_pieces_jointes_de_la_demande_ont_les_memes_tuiles(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1935-p20', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $org);
        $auteur = User::factory()->complete()->create(['organization_id' => $org->id]);
        $demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        foreach ([['photo.jpg', 'image/jpeg'], ['devis.pdf', 'application/pdf'], ['cdc.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']] as $i => [$nom, $type]) {
            $demande->attachments()->create(['path' => 'request-attachments/'.$nom, 'original_name' => $nom, 'mime_type' => $type, 'size' => 10, 'order' => $i]);
        }

        $html = $this->actingAs($auteur)->get(route('organization.requests.show', ['organization' => $org->slug, 'request' => $demande->id]))->assertOk()->getContent();

        preg_match('#data-request-attachments>(.*?)data-apercu-piece#s', $html, $bloc);
        $this->assertNotEmpty($bloc);
        $this->assertSame(3, substr_count($bloc[1], 'h-24 w-24'), 'trois carrés de 96 px');
        $this->assertStringContainsString('data-piece-genre="image"', $bloc[1]);
        $this->assertStringContainsString('data-piece-genre="pdf"', $bloc[1]);
        $this->assertStringContainsString('bg-blue-700">DOCX</span>', $bloc[1]);
        $this->assertStringNotContainsString('📄', $html);
    }
}
