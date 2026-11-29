<?php

namespace App\Support\Dossiers;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\Laravel\Facades\Image;

/**
 * TASK-1913 C4 (arbitrage Cyril, 28/11) — une PHOTO deposee dans un Dossier
 * (la galerie de la Boucle) est re-encodee en WebP et reduite a l'envoi, comme
 * les images du Flux, des messages et de ChatLoop. Ce sont les seules images
 * de la plateforme qui partaient telles quelles.
 *
 * - JPEG et PNG seulement : un GIF ou un WebP peut etre anime, un SVG n'est pas
 *   une photo. Les autres fichiers ne sont pas touches.
 * - 2000 px de cote au plus (une galerie s'agrandit a l'ecran), qualite 82.
 * - L'original n'est remplace QUE si le WebP est plus leger ; une image
 *   illisible part telle quelle (jamais de depot refuse pour une compression).
 * - Le nom garde sa base, avec l'extension `.webp` : le fichier telecharge doit
 *   dire ce qu'il contient. Taille et empreinte sont celles du fichier ENVOYE.
 */
final class ImageDeDossierCompressee
{
    public const MIMES = ['image/jpeg', 'image/png'];

    public const COTE_MAX = 2000;

    public const QUALITE = 82;

    public static function appliquer(UploadedFile $fichier): UploadedFile
    {
        if (! in_array($fichier->getMimeType(), self::MIMES, true)) {
            return $fichier;
        }

        try {
            $image = Image::decode($fichier->get());
            $image->scaleDown(self::COTE_MAX, self::COTE_MAX);
            $webp = (string) $image->encode(new WebpEncoder(quality: self::QUALITE));
        } catch (\Throwable $e) {
            Log::info('TASK-1913 photo de Dossier non compressee, originale gardee', ['exception' => $e::class]);

            return $fichier;
        }

        if ($webp === '' || strlen($webp) >= (int) $fichier->getSize()) {
            return $fichier;
        }

        $chemin = tempnam(sys_get_temp_dir(), 'dossier-webp-');
        file_put_contents($chemin, $webp);
        $nom = pathinfo($fichier->getClientOriginalName(), PATHINFO_FILENAME).'.webp';

        return new UploadedFile($chemin, $nom, 'image/webp', null, true);
    }
}
