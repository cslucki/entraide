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
 * TASK-1935 (demande Cyril, 05/12) — l'image jointe à un commentaire s'agrandit
 * dans la page (pop-up du fil), plus dans un autre onglet. Un autre fichier
 * (PDF…) s'ouvre toujours à part.
 */
class TASK1935P13ImageDeCommentaireEnPopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_l_image_ouvre_le_popup_et_le_pdf_garde_son_lien(): void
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

        $html = Livewire::actingAs($auteur)->test(EntraideComments::class, ['annonce' => $demande])->html();

        // L'image : un bouton qui ouvre le pop-up, plus un lien vers un autre onglet.
        $this->assertMatchesRegularExpression('/<button type="button" data-entraide-comment-file="'.$image->id.'" data-entraide-comment-image\s+x-on:click="imageUrl = [^"]*photo\.png[^"]*; imageAlt = [^"]*; imageOpen = true"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<a [^>]*data-entraide-comment-file="'.$image->id.'"/', $html);

        // Le pop-up est dans le fil, et son état sur la racine du composant.
        $this->assertStringContainsString('data-entraide-comment-lightbox', $html);
        $this->assertStringContainsString('imageOpen: false', $html);

        // Le PDF garde son lien.
        $this->assertMatchesRegularExpression('/<a href="[^"]*devis\.pdf" target="_blank" rel="noopener" data-entraide-comment-file="'.$pdf->id.'"/', $html);
    }
}
