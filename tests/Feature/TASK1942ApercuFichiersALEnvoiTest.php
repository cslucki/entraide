<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 S (demande Cyril, 09/12) — un fichier joint a un commentaire a,
 * des l'envoi, la meme tuile carree qu'une fois le commentaire publie
 * (`x-entraide.piece-jointe`) : feuille coloree avec le type et le nom, ou
 * vignette pour une image. Le partiel est commun aux commentaires d'article,
 * de demande et de proposition.
 */
class TASK1942ApercuFichiersALEnvoiTest extends TestCase
{
    use RefreshDatabase;

    private function composant()
    {
        Storage::fake('public');
        $org = Organization::factory()->create(['slug' => 'org-1942-s', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $org);
        $auteur = User::factory()->complete()->create(['organization_id' => $org->id]);
        $aidant = User::factory()->complete()->create(['organization_id' => $org->id]);
        $demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);

        return Livewire::actingAs($aidant)->test(EntraideComments::class, ['annonce' => $demande]);
    }

    public function test_un_tableur_a_sa_tuile_carree_des_l_envoi(): void
    {
        $html = $this->composant()
            ->set('pieces', [UploadedFile::fake()->create('budget-2027.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')])
            ->html();

        $this->assertMatchesRegularExpression('/data-entraide-comment-file-chip>(?:\s|<!--.*?-->)*<span class="[^"]*h-24 w-24[^"]*"\s+title="budget-2027\.xlsx" data-piece-genre="excel">/s', $html);
        $this->assertStringContainsString('>XLSX</span>', $html);
        $this->assertStringContainsString('budget-2027.xlsx</span>', $html);
        // Non publie : ni lien de telechargement ni ouverture de l'apercu.
        $this->assertStringNotContainsString('download="budget-2027.xlsx"', $html);
        $this->assertStringContainsString("retirerPiece('pieces',", $html);
    }

    public function test_une_image_a_sa_vignette_et_un_pdf_sa_feuille_rouge(): void
    {
        $html = $this->composant()
            ->set('pieces', [UploadedFile::fake()->image('photo.jpg', 300, 200), UploadedFile::fake()->create('devis.pdf', 30, 'application/pdf')])
            ->html();

        $this->assertMatchesRegularExpression('/title="photo\.jpg" data-piece-genre="image">(?:\s|<!--.*?-->)*<img src="[^"]+" alt="photo\.jpg"/s', $html);
        $this->assertMatchesRegularExpression('/title="devis\.pdf" data-piece-genre="pdf">/', $html);
        $this->assertStringNotContainsString('x-on:click="const images', $html, 'Rien ne s ouvre avant publication.');
    }
}
