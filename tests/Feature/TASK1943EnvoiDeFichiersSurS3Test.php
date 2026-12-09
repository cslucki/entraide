<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\S3DoesntSupportMultipleFileUploads;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1943 (signalement Cyril, 09/12) — envoyer une image dans la Messagerie
 * rendait une erreur 500 en PROD, une image comme quatre.
 *
 * Cause : en PROD, les envois temporaires de Livewire passent par S3, et
 * Livewire refuse alors tout envoi « multiple » (`S3DoesntSupportMultipleFileUploads`).
 * En local et en test le disque est local : l'erreur ne se voyait nulle part.
 *
 * Correctif : les selecteurs restent `multiple`, mais sans `wire:model` ; les
 * fichiers partent UN PAR UN (`resources/js/envoi-un-par-un.js`) et s'ajoutent
 * a la meme liste.
 */
class TASK1943EnvoiDeFichiersSurS3Test extends TestCase
{
    use RefreshDatabase;

    private function composant()
    {
        $org = Organization::factory()->create(['slug' => 'org-1943', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $org);
        $auteur = User::factory()->complete()->create(['organization_id' => $org->id]);
        $aidant = User::factory()->complete()->create(['organization_id' => $org->id]);
        $demande = ServiceRequest::factory()->forUser($auteur)->create([
            'organization_id' => $org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);

        return Livewire::actingAs($aidant)->test(EntraideComments::class, ['annonce' => $demande]);
    }

    /** La configuration de la PROD : envois temporaires sur un disque S3 (identifiants fictifs, rien ne part). */
    private function commeEnProd(): void
    {
        config()->set('filesystems.disks.s3', [
            'driver' => 's3', 'key' => 'cle-de-test', 'secret' => 'secret-de-test',
            'region' => 'eu-west-1', 'bucket' => 'seau-de-test',
        ]);
        config()->set('livewire.temporary_file_upload.disk', 's3');
    }

    private function infos(string $nom): array
    {
        return [['name' => $nom, 'size' => 2048, 'type' => 'image/jpeg']];
    }

    public function test_sur_s3_un_envoi_multiple_est_refuse_c_est_l_erreur_500_de_la_prod(): void
    {
        $composant = $this->composant();
        $this->commeEnProd();

        $this->expectException(S3DoesntSupportMultipleFileUploads::class);

        $composant->call('_startUpload', 'pieces', $this->infos('photo.jpg'), true);
    }

    public function test_sur_s3_un_envoi_unique_est_accepte(): void
    {
        $composant = $this->composant();
        $this->commeEnProd();

        $composant->call('_startUpload', 'pieces', $this->infos('photo.jpg'), false)
            ->assertDispatched('upload:generatedSignedUrlForS3');
    }

    public function test_des_envois_uniques_successifs_s_ajoutent_a_la_liste(): void
    {
        Storage::fake('public');

        $composant = $this->composant()
            ->upload('pieces', [UploadedFile::fake()->image('a.jpg', 200, 100)])
            ->upload('pieces', [UploadedFile::fake()->image('b.jpg', 200, 100)])
            ->upload('pieces', [UploadedFile::fake()->create('devis.pdf', 20, 'application/pdf')]);

        $this->assertCount(3, $composant->get('pieces'), 'Chaque envoi unique s\'ajoute : trois fichiers, pas le dernier seul.');
    }

    /** Garde : aucune vue ne remet `wire:model` sur un champ de fichier `multiple`. */
    public function test_aucun_champ_de_fichier_multiple_ne_porte_wire_model(): void
    {
        $fautifs = [];

        foreach (File::allFiles(resource_path('views')) as $fichier) {
            $contenu = preg_replace('/\{\{--.*?--\}\}/s', '', $fichier->getContents());

            preg_match_all('/<input\b[^>]*>/s', $contenu, $champs);
            foreach ($champs[0] as $champ) {
                if (preg_match('/type="file"/', $champ) && preg_match('/\bwire:model/', $champ) && preg_match('/\smultiple\b/', $champ)) {
                    $fautifs[] = $fichier->getRelativePathname().' : '.preg_replace('/\s+/', ' ', $champ);
                }
            }
        }

        $this->assertSame([], $fautifs, "Erreur 500 en PROD (envois temporaires sur S3) :\n".implode("\n", $fautifs));
    }
}
