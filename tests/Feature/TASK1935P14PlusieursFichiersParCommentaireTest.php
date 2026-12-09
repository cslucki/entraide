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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1935 P14 (demande Cyril, 05/12) — un commentaire (ou une réponse) porte
 * PLUSIEURS fichiers, images ou non. Trois boutons : « Photo » (galerie),
 * « Prendre photo » (téléphone), « Fichiers » (système de fichiers).
 */
class TASK1935P14PlusieursFichiersParCommentaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->org = Organization::factory()->create(['slug' => 'org-1935-p14', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
    }

    private function pdf(string $nom): UploadedFile
    {
        return UploadedFile::fake()->create($nom, 50, 'application/pdf');
    }

    public function test_les_trois_boutons_sont_la_avec_leur_selecteur(): void
    {
        $html = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])->html();

        // « Photo » : la galerie, images seules, plusieurs d'un coup.
        $this->assertMatchesRegularExpression('/data-entraide-comment-add="photo">.*?Photo\s*<input type="file" x-on:change="bpEnvoyerUnParUn\(\$event, \$wire, \'pieces\'\)" class="sr-only" accept="image\/\*" multiple>/s', $html);
        // « Prendre photo » : l'appareil photo, téléphone seulement.
        $this->assertMatchesRegularExpression('/<label class="[^"]*md:hidden" data-entraide-comment-add="camera">.*?Prendre photo\s*<input type="file" wire:model="pieces" class="sr-only" accept="image\/\*" capture="environment">/s', $html);
        // « Fichiers » : le système de fichiers, tous les types acceptés.
        $this->assertMatchesRegularExpression('/data-entraide-comment-add="fichiers">.*?Fichiers\s*<input type="file" x-on:change="bpEnvoyerUnParUn\(\$event, \$wire, \'pieces\'\)" class="sr-only" accept="\.jpg,\.jpeg,\.png,\.gif,\.webp,\.pdf,\.doc,\.docx,\.xls,\.xlsx" multiple>/s', $html);
        $this->assertStringNotContainsString('Joindre un fichier', $html);
    }

    public function test_un_commentaire_porte_plusieurs_fichiers_images_ou_non(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Deux photos et un devis.')
            // Chaque sélection S'AJOUTE à la précédente (galerie, puis appareil photo, puis fichiers).
            ->set('pieces', [UploadedFile::fake()->image('a.jpg', 300, 200), UploadedFile::fake()->image('b.png', 300, 200)])
            ->set('pieces', UploadedFile::fake()->image('cliche.jpg', 300, 200))
            ->set('pieces', [$this->pdf('devis.pdf')])
            ->assertCount('pieces', 4)
            ->assertSeeHtml('data-entraide-comment-file-chip')
            ->call('addComment')
            ->assertHasNoErrors()
            ->assertSet('pieces', []);

        $commentaire = EntraideComment::query()->firstOrFail();
        $this->assertSame(['a.jpg', 'b.png', 'cliche.jpg', 'devis.pdf'], $commentaire->files()->orderBy('original_name')->pluck('original_name')->all());
        foreach ($commentaire->files as $fichier) {
            $this->assertSame($this->org->id, $fichier->organization_id);
            Storage::disk('public')->assertExists($fichier->path);
        }
    }

    public function test_au_dela_du_plafond_les_premiers_sont_gardes_et_c_est_dit(): void
    {
        $six = array_map(fn (int $i) => $this->pdf('doc-'.$i.'.pdf'), range(1, EntraideCommentFile::FICHIERS_MAX + 1));

        $composant = Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('pieces', $six)
            ->assertCount('pieces', EntraideCommentFile::FICHIERS_MAX)
            ->assertHasErrors('pieces')
            ->assertSee(EntraideCommentFile::FICHIERS_MAX.' fichiers au plus par commentaire')
            // Liste pleine : les boutons d'ajout sont MASQUÉS, mais restent dans la page (P21 : leur
            // champ de fichier doit pouvoir signaler la fin de l'envoi, sinon « Publier » reste grisé).
            ->assertSeeHtml('<span class="hidden" data-entraide-comment-add-group>')
            ->assertSeeHtml('data-entraide-comment-add="photo"');

        $premier = $composant->get('pieces')[0];
        $composant->call('retirerPiece', 'pieces', $premier->getFilename())
            ->assertCount('pieces', EntraideCommentFile::FICHIERS_MAX - 1)
            ->assertHasNoErrors()
            ->assertDontSeeHtml('<span class="hidden" data-entraide-comment-add-group>');

        // Le fichier retiré est CELUI visé, pas « le premier rang » de la liste qui suit.
        $this->assertNotContains($premier->getClientOriginalName(), array_map(fn ($f) => $f->getClientOriginalName(), $composant->get('pieces')));
    }

    public function test_un_fichier_refuse_est_nomme_et_les_autres_restent(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->set('content', 'Texte.')
            ->set('pieces', [$this->pdf('bon.pdf'), UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->assertCount('pieces', 1)
            ->assertHasErrors('pieces')
            ->assertSee('virus.exe n’a pas été ajouté')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame(['bon.pdf'], EntraideCommentFile::query()->pluck('original_name')->all());
    }

    public function test_une_reponse_porte_plusieurs_fichiers_et_annuler_les_oublie(): void
    {
        $racine = EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $this->aidant->id, 'content' => 'Je peux aider.', 'is_approved' => true,
        ]);

        $composant = Livewire::actingAs($this->auteur)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $racine->id)
            ->set('piecesReponse', [$this->pdf('a.pdf')])
            ->call('cancelReply')
            ->assertSet('piecesReponse', []);

        $composant->call('startReply', $racine->id)
            ->set('reponse', 'Voici les pièces.')
            ->set('piecesReponse', [$this->pdf('cdc.pdf'), UploadedFile::fake()->image('plan.png', 300, 200)])
            ->call('addReply')
            ->assertHasNoErrors()
            ->assertSet('piecesReponse', []);

        $this->assertSame(2, EntraideComment::query()->where('parent_id', $racine->id)->firstOrFail()->files()->count());
    }

    public function test_retirer_ne_vise_que_les_deux_listes_de_fichiers(): void
    {
        Livewire::actingAs($this->aidant)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('retirerPiece', 'content', 'x')
            ->assertStatus(404);
    }
}
