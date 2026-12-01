<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1926 C5 (demande Cyril, 01/12) — le proprietaire de l'Organization
 * modifie les articles du blog depuis `/org/{slug}/admin/blog`, « pour
 * l'integralite des elements, notamment photo de couverture » ; et les lignes
 * de la liste restent lisibles au survol en mode sombre.
 */
class TASK1926BlogProprietaireOrganisationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $proprietaire;

    private User $auteur;

    private BlogPost $article;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');

        $this->org = Organization::factory()->create(['slug' => 'org-1926-c5', 'is_active' => true, 'locale' => 'fr']);
        $this->proprietaire = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $this->org->update(['admin_id' => $this->proprietaire->id]);
        $this->auteur = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);

        $this->article = BlogPost::create([
            'organization_id' => $this->org->id, 'user_id' => $this->auteur->id,
            'title' => 'Article de l auteur', 'slug' => 'article-de-l-auteur',
            'content' => '<p>Texte.</p>', 'status' => 'draft',
        ]);

        app()->instance('current_organization', $this->org);
    }

    private function modifier(User $qui, array $donnees = [])
    {
        return $this->actingAs($qui)->put(route('organization.blog.update', ['organization' => $this->org->slug, 'post' => $this->article->slug]), $donnees + [
            'title' => 'Titre revu par la proprietaire',
            'summary' => 'Resume revu.',
            'content' => '<p>Contenu revu.</p>',
            'status' => 'published',
            'image' => UploadedFile::fake()->image('couverture.jpg', 1200, 630),
        ]);
    }

    public function test_la_liste_propose_modifier_et_reste_lisible_en_mode_sombre(): void
    {
        $html = $this->actingAs($this->proprietaire)
            ->get(route('organization.admin.blog', ['organization' => $this->org->slug]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-blog-edit="'.$this->article->id.'"', $html);
        $this->assertStringContainsString('href="'.route('organization.blog.edit', ['organization' => $this->org->slug, 'post' => $this->article->slug]).'"', $html);
        $this->assertStringNotContainsString('gray-750', $html, 'Classe inexistante : le survol devenait blanc en mode sombre.');
        $this->assertStringContainsString('dark:hover:bg-gray-700/50', $html);
    }

    public function test_la_proprietaire_ouvre_l_editeur_et_modifie_tout_couverture_comprise(): void
    {
        $this->actingAs($this->proprietaire)
            ->get(route('organization.blog.edit', ['organization' => $this->org->slug, 'post' => $this->article->slug]))
            ->assertOk();

        $this->modifier($this->proprietaire)->assertRedirect()->assertSessionHasNoErrors();

        $article = $this->article->fresh();
        $this->assertSame('Titre revu par la proprietaire', $article->title);
        $this->assertSame('Resume revu.', $article->summary);
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->image, 'La couverture doit etre enregistree.');
        Storage::disk('public')->assertExists($article->image);
        $this->assertSame($this->auteur->id, $article->user_id, 'L\'auteur reste l\'auteur.');
    }

    public function test_un_membre_qui_n_est_ni_auteur_ni_proprietaire_ne_modifie_pas(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);

        $this->actingAs($membre)
            ->get(route('organization.blog.edit', ['organization' => $this->org->slug, 'post' => $this->article->slug]))
            ->assertForbidden();
        $this->modifier($membre)->assertForbidden();
        $this->assertSame('Article de l auteur', $this->article->fresh()->title);
    }

    public function test_le_proprietaire_d_une_autre_organisation_ne_modifie_pas(): void
    {
        $autre = Organization::factory()->create(['slug' => 'autre-1926-c5', 'is_active' => true]);
        $autreProprietaire = User::factory()->create(['organization_id' => $autre->id]);
        $autre->update(['admin_id' => $autreProprietaire->id]);

        // Refuse des l'entree : il n'est pas membre de cette Organization.
        $this->modifier($autreProprietaire)->assertNotFound();
        $this->assertSame('Article de l auteur', $this->article->fresh()->title);
    }

    public function test_la_proprietaire_ne_supprime_pas_pour_autant(): void
    {
        $this->assertFalse($this->proprietaire->can('delete', $this->article));
        $this->assertTrue($this->proprietaire->can('update', $this->article));
    }
}
