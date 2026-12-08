<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * TASK-1941 (demande Cyril, 08/12) — `bouclepro.com/demo` rendait 403 en PROD :
 * TASK-1935 avait versionne un dossier `public/demo/` (avatars QA). nginx sert
 * `public/` AVANT Laravel : un dossier sans index du meme nom qu'une route courte
 * masque la route (301 vers `/demo/`, puis 403). Le kernel HTTP des tests ne voit
 * pas nginx : cette garde verifie donc le disque.
 */
class TASK1941RedirectionsPubliquesTest extends TestCase
{
    public function test_aucun_fichier_ni_dossier_de_public_ne_masque_une_route_courte(): void
    {
        foreach (['demo', 'launchpals', 'ofsh'] as $chemin) {
            $this->assertFileDoesNotExist(public_path($chemin), "public/{$chemin} masquerait la route /{$chemin} derriere nginx");
        }
    }

    public function test_ofsh_redirige_en_permanence_vers_son_organization(): void
    {
        $response = $this->get('/ofsh');

        $response->assertStatus(301);
        $this->assertSame('/org/ofsh', parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertSame('/ofsh', route('public.ofsh', absolute: false));
    }
}
