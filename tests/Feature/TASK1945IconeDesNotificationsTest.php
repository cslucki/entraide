<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * TASK-1945 C3 — l'icone des notifications dans la barre d'etat Android.
 *
 * Android ne garde que l'opacite de cette icone et la peint en blanc : une
 * image entierement opaque devient un carre blanc. Le badge doit donc etre
 * une silhouette blanche sur fond transparent.
 */
class TASK1945IconeDesNotificationsTest extends TestCase
{
    public function test_le_service_worker_pose_le_badge_de_la_barre_d_etat(): void
    {
        $sw = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("badge: '/brand/notification-badge-96.png',", $sw);
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function silhouettes(): array
    {
        return [
            'badge de la PWA' => ['brand/notification-badge-96.png', 96],
            'source de l\'appli Google Play' => ['brand/notification-monochrome-512.png', 512],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('silhouettes')]
    public function test_la_silhouette_est_blanche_sur_fond_transparent(string $chemin, int $taille): void
    {
        $image = imagecreatefrompng(public_path($chemin));

        $this->assertSame($taille, imagesx($image));
        $this->assertSame($taille, imagesy($image));

        $transparents = 0;
        $visibles = 0;

        for ($x = 0; $x < $taille; $x++) {
            for ($y = 0; $y < $taille; $y++) {
                $pixel = imagecolorat($image, $x, $y);
                $alpha = ($pixel >> 24) & 0x7F;

                if ($alpha === 127) {
                    $transparents++;

                    continue;
                }

                $visibles++;
                $this->assertSame(0xFFFFFF, $pixel & 0xFFFFFF, "pixel non blanc en ($x, $y)");
            }
        }

        // Un carre opaque (le defaut constate) n'a aucun pixel transparent.
        $this->assertGreaterThan(0.5 * $taille * $taille, $transparents, 'le fond doit etre transparent');
        $this->assertGreaterThan(0.1 * $taille * $taille, $visibles, 'la silhouette doit etre visible');
    }

    public function test_le_badge_est_servi(): void
    {
        $this->assertFileExists(public_path('brand/notification-badge-96.png'));
        $this->assertFileExists(public_path('brand/notification-monochrome-512.png'));
    }
}
