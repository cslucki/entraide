<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * TASK-1931 C4 — l'avatar de l'auteur dans un Push (Android).
 *
 * C'est le TELEPHONE qui charge l'icone d'une notification, sans cookie ni
 * session : la route est donc publique, mais SIGNEE (`signed:relative`, un jour
 * de validite) — l'adresse ne se devine pas et ne vit pas longtemps. Elle est
 * de NOTRE origine, ce que le Service Worker exige avant de la retenir.
 *
 * Rend toujours une image PNG carree de 192 px :
 * - la PHOTO du membre, redimensionnee, quand il en a une ;
 * - sinon ses INITIALES sur le fond violet des avatars de repli (dessinees ici
 *   avec GD : rien ne quitte le serveur) ;
 * - sinon, pour un compte desactive ou une erreur, l'icone de l'application.
 *
 * Elle ne donne rien que les membres ne voient deja : la photo ou les initiales.
 */
class PushAvatarController extends Controller
{
    private const TAILLE = 192;

    public function show(string $membre): Response
    {
        // Le parametre ne s'appelle pas `user` : une liaison implicite ou
        // explicite sur ce nom rendrait 404 pour un compte inconnu, au lieu de
        // l'icone de l'application.
        $compte = User::query()->whereKey($membre)->first(['id', 'first_name', 'name', 'avatar', 'banned_at']);

        if ($compte === null || $compte->banned_at !== null) {
            return $this->iconeDeLApplication();
        }

        $png = $this->photo($compte) ?? $this->initiales($compte);

        return $png === null ? $this->iconeDeLApplication() : $this->png($png);
    }

    private function photo(User $membre): ?string
    {
        if (! is_string($membre->avatar) || $membre->avatar === '') {
            return null;
        }

        try {
            $disque = Storage::disk('public');

            if (! $disque->exists($membre->avatar)) {
                return null;
            }

            $source = @imagecreatefromstring((string) $disque->get($membre->avatar));

            if ($source === false) {
                return null;
            }

            $largeur = imagesx($source);
            $hauteur = imagesy($source);
            $cote = min($largeur, $hauteur);
            $carre = imagecreatetruecolor(self::TAILLE, self::TAILLE);
            imagecopyresampled($carre, $source, 0, 0, intdiv($largeur - $cote, 2), intdiv($hauteur - $cote, 2), self::TAILLE, self::TAILLE, $cote, $cote);

            return $this->encoder($carre);
        } catch (\Throwable) {
            return null;
        }
    }

    private function initiales(User $membre): ?string
    {
        $texte = mb_strtoupper(mb_substr(trim((string) ($membre->first_name ?: $membre->name)), 0, 1));

        $image = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagefilledrectangle($image, 0, 0, self::TAILLE, self::TAILLE, imagecolorallocate($image, 0x63, 0x66, 0xF1));

        if ($texte !== '') {
            $police = $this->police();
            $blanc = imagecolorallocate($image, 255, 255, 255);

            if ($police !== null) {
                $boite = imagettfbbox(96, 0, $police, $texte);
                $x = (int) ((self::TAILLE - ($boite[2] - $boite[0])) / 2 - $boite[0]);
                $y = (int) ((self::TAILLE - ($boite[1] - $boite[7])) / 2 - $boite[7]);
                imagettftext($image, 96, 0, $x, $y, $blanc, $police, $texte);
            } else {
                // Sans police TrueType, la police integree de GD : petite, mais jamais vide.
                imagestring($image, 5, (int) (self::TAILLE / 2 - 4), (int) (self::TAILLE / 2 - 8), $texte, $blanc);
            }
        }

        return $this->encoder($image);
    }

    private function police(): ?string
    {
        foreach ([
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        ] as $chemin) {
            if (is_file($chemin) && function_exists('imagettftext')) {
                return $chemin;
            }
        }

        return null;
    }

    private function encoder(\GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function png(string $contenu): Response
    {
        return response($contenu, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function iconeDeLApplication(): Response
    {
        return $this->png((string) file_get_contents(public_path('brand/icon-192.png')));
    }
}
