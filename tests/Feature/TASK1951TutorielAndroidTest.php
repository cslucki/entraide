<?php

namespace Tests\Feature;

use App\Models\BugReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1951 (demande Cyril, 16/12) — `/tuto`, tutoriel d'installation Android des beta-testeurs :
 * public, hors Organization, non indexe, avec les deux liens Google Play (distincts) et des liens
 * d'aide globaux.
 */
class TASK1951TutorielAndroidTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_page_est_publique_globale_et_non_indexee(): void
    {
        $reponse = $this->get('/tuto')->assertOk();

        $reponse->assertSee('Installer BouclePro sur Android')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('/org/', false);
        $this->assertFalse(app()->bound('current_organization'));
    }

    public function test_les_liens_google_play_et_d_aide_sont_exacts(): void
    {
        $this->assertSame('https://play.google.com/apps/testing/com.bouclepro.app', config('android.beta_optin_url'));

        $this->get('/tuto')
            ->assertSee('href="'.e(config('android.beta_optin_url')).'" data-tuto-rejoindre', false)
            ->assertSee('href="'.e(config('android.play_store_url')).'" data-tuto-telecharger', false)
            ->assertSee('href="'.e(url('/forgot-password')).'"', false)
            ->assertSee('href="'.e(url('/login')).'"', false)
            ->assertSee('href="'.e(url('/report?category='.BugReport::GOOGLE_PLAY_APP)).'"', false);
    }

    public function test_les_captures_citees_existent(): void
    {
        preg_match_all('#img/tuto/([a-z]+\.webp)#', (string) $this->get('/tuto')->getContent(), $trouvees);
        $images = array_unique($trouvees[1]);

        $this->assertCount(6, $images);
        foreach ($images as $image) {
            $this->assertFileExists(public_path('img/tuto/'.$image));
        }
    }
}
