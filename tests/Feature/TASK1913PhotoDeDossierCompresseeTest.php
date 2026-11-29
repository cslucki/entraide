<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\DossierFile;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1913 C4 — une photo JPEG/PNG deposee dans un Dossier (galerie de la
 * Boucle) part en WebP reduit (2000 px max) ; un autre fichier est intact.
 */
class TASK1913PhotoDeDossierCompresseeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private Dossier $racine;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('dossier_files');
        $this->organization = Organization::factory()->create();
        $this->owner = User::factory()->create(['organization_id' => $this->organization->id]);
        app()->instance('current_organization', $this->organization);

        $loop = (new LoopService)->createLoop($this->owner, 'Boucle galerie', type: 'project');
        $this->racine = Dossier::query()->where('loop_id', $loop->id)->firstOrFail();
    }

    private function deposer(UploadedFile $fichier): DossierFile
    {
        $this->actingAs($this->owner)->post(route('organization.dossiers.files.store', [
            'organization' => $this->organization->slug, 'dossier' => $this->racine->id,
        ]), ['files' => [$fichier]])->assertSuccessful();

        return $this->racine->files()->latest('created_at')->firstOrFail();
    }

    public function test_une_photo_jpeg_part_en_webp_reduit(): void
    {
        // Bruit : un JPEG de 3000x2000 qui pese vraiment.
        $image = imagecreatetruecolor(3000, 2000);
        for ($i = 0; $i < 30000; $i++) {
            imagesetpixel($image, random_int(0, 2999), random_int(0, 1999), random_int(0, 0xFFFFFF));
        }
        $chemin = tempnam(sys_get_temp_dir(), 't1913').'.jpg';
        imagejpeg($image, $chemin, 95);
        $taille = filesize($chemin);

        $fichier = $this->deposer(new UploadedFile($chemin, 'vacances.jpg', null, null, true));

        $this->assertSame('image/webp', $fichier->mime_type);
        $this->assertSame('vacances.webp', $fichier->original_name);
        $this->assertLessThan($taille, $fichier->size_bytes);
        $contenu = Storage::disk('dossier_files')->get($fichier->path);
        $this->assertSame($fichier->size_bytes, strlen($contenu));
        $this->assertSame(hash('sha256', $contenu), $fichier->checksum_sha256);
        [$largeur, $hauteur] = getimagesizefromstring($contenu);
        $this->assertSame([2000, 1333], [$largeur, $hauteur]);
    }

    public function test_un_document_n_est_pas_touche(): void
    {
        $fichier = $this->deposer(UploadedFile::fake()->createWithContent('notes.txt', "Compte rendu\n"));

        $this->assertSame('notes.txt', $fichier->original_name);
        $this->assertSame('text/plain', $fichier->mime_type);
    }
}
