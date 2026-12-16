<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\EntraideCommentFile;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1950 C12 (correctif « 11 » de Cyril, 11/12) — en modification d'un
 * commentaire, les fichiers déjà joints ont la MÊME tuile carrée que le
 * commentaire publié et que l'envoi (ex. Excel : feuille verte et nom).
 */
class TASK1950TuilesEnModificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_fichiers_gardes_ont_la_tuile_carree_du_commentaire_publie(): void
    {
        Storage::fake('public');
        $org = Organization::factory()->create(['slug' => 'org-1950-c12', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $org);
        $auteur = User::factory()->complete()->create(['organization_id' => $org->id]);
        $aidant = User::factory()->complete()->create(['organization_id' => $org->id]);
        $demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
        $commentaire = EntraideComment::create([
            'organization_id' => $org->id, 'commentable_type' => $demande->getMorphClass(), 'commentable_id' => $demande->getKey(),
            'user_id' => $aidant->id, 'content' => 'Un tableau et une photo.', 'is_approved' => true,
        ]);
        foreach ([['budget.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], ['photo.png', 'image/png']] as [$nom, $type]) {
            $chemin = EntraideCommentFile::DOSSIER.'/'.Str::uuid().'-'.$nom;
            Storage::disk('public')->put($chemin, 'contenu');
            $commentaire->files()->create(['organization_id' => $org->id, 'path' => $chemin, 'original_name' => $nom, 'mime_type' => $type, 'size' => 7]);
        }

        $html = Livewire::actingAs($aidant)->test(EntraideComments::class, ['annonce' => $demande])
            ->call('startEdit', $commentaire->id)
            ->html();

        $bloc = substr($html, strpos($html, 'data-entraide-comment-edit-files'));
        $bloc = substr($bloc, 0, strpos($bloc, 'data-entraide-comment-pieces'));

        $this->assertStringContainsString('data-piece-genre="excel"', $bloc);
        $this->assertStringContainsString('budget.xlsx', $bloc);
        $this->assertStringContainsString('data-piece-genre="image"', $bloc);
        $this->assertStringContainsString('h-24 w-24', $bloc, 'le carré de 96 px');
        $this->assertSame(2, substr_count($bloc, 'data-entraide-comment-edit-file-remove='));
    }
}
