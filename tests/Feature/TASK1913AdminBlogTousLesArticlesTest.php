<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1913 C7 — `/admin/blog` liste par defaut les articles de TOUTES les
 * Organizations, et l'apercu s'ouvre dans l'Organization de l'article.
 */
class TASK1913AdminBlogTousLesArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tous_les_articles_par_defaut_et_un_apercu_dans_leur_organisation(): void
    {
        $defaut = Organization::factory()->create(['slug' => 'defaut-1913-c7', 'is_active' => true, 'is_default' => true]);
        $autre = Organization::factory()->create(['slug' => 'autre-1913-c7', 'is_active' => true, 'is_public' => false]);
        app()->instance('current_organization', $defaut);
        $superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $defaut->id]);
        $auteur = User::factory()->create(['organization_id' => $autre->id]);

        $ici = BlogPost::create(['organization_id' => $defaut->id, 'user_id' => $superAdmin->id, 'title' => 'Article ici C7', 'content' => '<p>Ici.</p>', 'status' => 'published', 'published_at' => now()]);
        $ailleurs = BlogPost::create(['organization_id' => $autre->id, 'user_id' => $auteur->id, 'title' => 'Brouillon ailleurs C7', 'content' => '<p>Ailleurs.</p>', 'status' => 'draft']);

        $html = $this->actingAs($superAdmin)->get(route('admin.blog'))->assertOk()->getContent();

        $this->assertStringContainsString('Article ici C7', $html);
        $this->assertStringContainsString('Brouillon ailleurs C7', $html);
        $apercu = route('organization.blog.show', ['organization' => $autre->slug, 'post' => $ailleurs->fresh()->slug]);
        $this->assertStringContainsString('href="'.$apercu.'"', $html);
        $this->assertStringNotContainsString('href="'.route('blog.show', $ailleurs->fresh()).'"', $html);

        // Le filtre par Organization reste disponible.
        $filtre = $this->actingAs($superAdmin)->get(route('admin.blog', ['organization_id' => $defaut->id]))->getContent();
        $this->assertStringNotContainsString('Brouillon ailleurs C7', $filtre);

        // L'apercu s'ouvre (brouillon d'une Organization privee, lu par le SuperAdmin).
        app()->forgetInstance('current_organization');
        $this->actingAs($superAdmin)->get($apercu)->assertOk()->assertSee('Brouillon ailleurs C7');
    }
}
