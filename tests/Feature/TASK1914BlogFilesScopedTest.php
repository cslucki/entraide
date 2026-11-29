<?php

namespace Tests\Feature;

use App\Jobs\ExtractBlogPostFileText;
use App\Models\BlogPost;
use App\Models\BlogPostFile;
use App\Models\Category;
use App\Models\Organization;
use App\Models\User;
use App\Services\Dossiers\Extractors\PdfTextExtractor;
use App\Support\Files\DisqueSousJacent;
use Illuminate\Foundation\CloudBootstrapper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use League\Flysystem\PathTraversalDetected;
use Tests\TestCase;

/**
 * TASK-1914 — `blog_files` est un disque `scoped` sur `message_files`,
 * prefixe `blog-files/`.
 *
 * Aucun test ici ne remplace `blog_files` par `Storage::fake()` : le faux disque
 * masquerait justement la chaine `blog_files` -> `message_files` que la TASK
 * corrige. Les deux configurations sont exercees :
 *
 * - parent LOCAL : `message_files` pointe une racine jetable ; on lit les
 *   fichiers sur le vrai systeme de fichiers ;
 * - parent S3 tel que Laravel Cloud l'injecte : `LARAVEL_CLOUD_DISK_CONFIG`
 *   rejoue par `CloudBootstrapper::configureDisks()`, le code meme de la PROD.
 *   Les URL signees se calculent sans reseau ; aucune ecriture S3 n'est tentee.
 */
class TASK1914BlogFilesScopedTest extends TestCase
{
    use RefreshDatabase;

    private const PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

    private string $racine;

    private Organization $org;

    private User $auteur;

    private User $membre;

    private User $etranger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->racine = storage_path('framework/testing/disks/t1914-message-files');
        File::deleteDirectory($this->racine);
        config(['filesystems.disks.message_files.root' => $this->racine]);
        Storage::forgetDisk(['message_files', 'blog_files']);

        $this->org = Organization::factory()->create(['is_public' => false, 'slug' => 't1914-privee', 'is_active' => true]);
        $autre = Organization::factory()->create(['is_public' => true, 'slug' => 't1914-autre', 'is_active' => true, 'is_default' => true]);

        $this->auteur = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => false]);
        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => false]);
        $this->etranger = User::factory()->create(['organization_id' => $autre->id, 'is_admin' => false]);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['LARAVEL_CLOUD_DISK_CONFIG']);
        File::deleteDirectory($this->racine);

        parent::tearDown();
    }

    private function deposer(UploadedFile $fichier): TestResponse
    {
        return $this->actingAs($this->auteur)->postJson(route('organization.blog.files.store', [$this->org]), ['file' => $fichier]);
    }

    private function mp3(string $nom = 'Episode.mp3'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 64));
    }

    private function article(string $contenu): BlogPost
    {
        return BlogPost::create([
            'user_id' => $this->auteur->id,
            'organization_id' => $this->org->id,
            'category_id' => Category::factory()->create(['organization_id' => $this->org->id])->id,
            'title' => 'Article T1914 '.uniqid(),
            'content' => $contenu,
            'status' => 'published',
            'published_at' => now()->subMinute(),
        ]);
    }

    private function marqueur(string $type, string $id): string
    {
        return '<p>Avant</p><figure data-bp-file="'.$type.'" data-bp-file-id="'.$id.'"></figure>';
    }

    private function physique(string $chemin): string
    {
        return $this->racine.'/blog-files/'.$chemin;
    }

    /** Laravel Cloud attache `message_files` a un bucket : la PROD, rejouee. */
    private function simulerLaravelCloud(): void
    {
        $_SERVER['LARAVEL_CLOUD_DISK_CONFIG'] = json_encode([[
            'disk' => 'message_files',
            'access_key_id' => 'AKIAT1914TEST',
            'access_key_secret' => 'secret-t1914-test',
            'bucket' => 'bp-t1914',
            'url' => 'https://bp-t1914.invalid',
            'endpoint' => 'https://s3.t1914.invalid',
            'region' => 'auto',
        ]]);
        CloudBootstrapper::configureDisks($this->app);
        Storage::forgetDisk(['message_files', 'blog_files']);
    }

    public function test_en_local_le_fichier_est_ecrit_sous_le_prefixe_du_disque_de_messagerie(): void
    {
        $this->assertSame('scoped', config('filesystems.disks.blog_files.driver'));
        $this->assertSame('local', DisqueSousJacent::driver('blog_files'));
        $this->assertTrue(DisqueSousJacent::estLocal('blog_files'));

        $pdf = BlogPostFile::findOrFail($this->deposer(UploadedFile::fake()->createWithContent('Guide.pdf', self::PDF))->assertCreated()->json('id'));
        $audio = BlogPostFile::findOrFail($this->deposer($this->mp3())->assertCreated()->json('id'));

        foreach ([$pdf, $audio] as $fichier) {
            // En base : chemin RELATIF, sans prefixe.
            $this->assertMatchesRegularExpression('#^'.$this->org->id.'/[0-9a-f-]{36}\.(pdf|mp3)$#', $fichier->path);
            $this->assertSame(BlogPostFile::DISK, $fichier->disk);
            // Sur le disque : sous `blog-files/` de la racine de messagerie.
            $this->assertFileExists($this->physique($fichier->path));
            $this->assertSame($this->physique($fichier->path), Storage::disk('blog_files')->path($fichier->path));
            $this->assertTrue(Storage::disk('message_files')->exists('blog-files/'.$fichier->path));
        }

        // Rien n'est ecrit hors du prefixe.
        foreach (Storage::disk('message_files')->allFiles() as $chemin) {
            $this->assertStringStartsWith('blog-files/', $chemin);
        }
        $this->assertDirectoryDoesNotExist(storage_path('app/private/blog-files/'.$this->org->id));
    }

    public function test_en_local_lecture_droits_et_extraction_passent_par_le_chemin_reel(): void
    {
        $id = $this->deposer(UploadedFile::fake()->createWithContent('Guide.pdf', self::PDF))->json('id');
        $fichier = BlogPostFile::findOrFail($id);

        // Avant rattachement : le seul deposant.
        $this->actingAs($this->membre)->get(route('organization.blog.files.show', [$this->org, $id]))->assertNotFound();

        $this->article($this->marqueur('pdf', $id));

        $this->actingAs($this->membre)->get(route('organization.blog.files.show', [$this->org, $id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->etranger)->get(route('organization.blog.files.show', [$this->org, $id]))->assertNotFound();

        // L'extraction lit le fichier par son chemin ABSOLU (disque local).
        $extracteur = new class extends PdfTextExtractor
        {
            public ?string $chemin = null;

            public function extract(string $absolutePath): ?string
            {
                $this->chemin = $absolutePath;

                return is_file($absolutePath) ? 'texte-t1914' : null;
            }
        };
        $this->app->instance(PdfTextExtractor::class, $extracteur);

        dispatch_sync(new ExtractBlogPostFileText($id));

        $this->assertSame($this->physique($fichier->path), $extracteur->chemin);
        $this->assertSame('texte-t1914', $fichier->fresh()->extracted_text);
    }

    public function test_suppression_et_purge_effacent_le_fichier_sous_le_prefixe(): void
    {
        $rattache = BlogPostFile::findOrFail($this->deposer(UploadedFile::fake()->createWithContent('A.pdf', self::PDF))->json('id'));
        $orphelin = BlogPostFile::findOrFail($this->deposer($this->mp3('B.mp3'))->json('id'));
        $post = $this->article($this->marqueur('pdf', $rattache->id));

        $post->forceDelete();
        $this->assertFileDoesNotExist($this->physique($rattache->path));

        BlogPostFile::whereKey($orphelin->id)->update(['created_at' => now()->subDays(8)]);
        $this->artisan('blog:purge-orphan-files')->assertSuccessful();
        $this->assertNull(BlogPostFile::find($orphelin->id));
        $this->assertFileDoesNotExist($this->physique($orphelin->path));
    }

    public function test_les_pieces_de_messagerie_restent_hors_de_portee_du_disque_des_articles(): void
    {
        $message = $this->org->id.'/'.Str::uuid().'/'.Str::uuid();
        Storage::disk('message_files')->put($message, 'piece de messagerie');
        $article = BlogPostFile::findOrFail($this->deposer(UploadedFile::fake()->createWithContent('A.pdf', self::PDF))->json('id'));

        $this->assertFalse(Storage::disk('blog_files')->exists($message));
        $this->assertSame([$article->path], Storage::disk('blog_files')->allFiles());

        // Remonter d'un cran hors du prefixe est refuse par Flysystem.
        try {
            $lu = Storage::disk('blog_files')->get('../'.$message);
        } catch (PathTraversalDetected) {
            $lu = null;
        }
        $this->assertNull($lu);

        // Et la piece de messagerie est intacte.
        $this->assertSame('piece de messagerie', Storage::disk('message_files')->get($message));
    }

    public function test_sur_laravel_cloud_le_disque_herite_du_bucket_injecte_et_signe_sous_le_prefixe(): void
    {
        $this->simulerLaravelCloud();

        $this->assertSame('s3', config('filesystems.disks.message_files.driver'));
        $this->assertSame('scoped', config('filesystems.disks.blog_files.driver'));
        $this->assertSame('s3', DisqueSousJacent::driver('blog_files'));
        $this->assertFalse(DisqueSousJacent::estLocal('blog_files'));

        $chemin = $this->org->id.'/'.Str::uuid().'.mp3';
        $url = Storage::disk('blog_files')->temporaryUrl($chemin, now()->addMinutes(5));
        $this->assertStringContainsString('bp-t1914', $url);
        $this->assertStringContainsString('/blog-files/'.$chemin.'?', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);

        // Le disque de messagerie, lui, n'a pas de prefixe.
        $piece = $this->org->id.'/'.Str::uuid().'/'.Str::uuid();
        $this->assertStringNotContainsString('blog-files', Storage::disk('message_files')->temporaryUrl($piece, now()->addMinutes(5)));

        // La route gardee : URL signee pour un membre, 404 pour un etranger.
        $fichier = new BlogPostFile;
        $fichier->forceFill([
            'organization_id' => $this->org->id,
            'user_id' => $this->auteur->id,
            'kind' => BlogPostFile::KIND_AUDIO,
            'disk' => BlogPostFile::DISK,
            'path' => $chemin,
            'original_name' => 'Episode.mp3',
            'mime' => 'audio/mpeg',
            'size' => 1024,
        ])->save();
        $post = $this->article($this->marqueur('audio', $fichier->id));
        $fichier->forceFill(['blog_post_id' => $post->id])->save();

        $redirection = $this->actingAs($this->membre)->get(route('organization.blog.files.show', [$this->org, $fichier->id]));
        $redirection->assertRedirect();
        $cible = (string) $redirection->headers->get('Location');
        $this->assertStringContainsString('/blog-files/'.$chemin.'?', $cible);
        $this->assertStringContainsString('X-Amz-Signature=', $cible);
        parse_str((string) parse_url($cible, PHP_URL_QUERY), $parametres);
        $this->assertLessThanOrEqual(1800, (int) $parametres['X-Amz-Expires']);

        $this->actingAs($this->etranger)->get(route('organization.blog.files.show', [$this->org, $fichier->id]))->assertNotFound();
    }
}
