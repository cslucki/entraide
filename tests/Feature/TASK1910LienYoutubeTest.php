<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProfileLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1910 C4 — YouTube parmi les « Autres liens » du profil, facultatif,
 * avec son icone sur le profil public.
 */
class TASK1910LienYoutubeTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_est_propose_accepte_et_affiche_avec_son_icone(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1910-c4', 'is_active' => true, 'is_public' => true]);
        $membre = User::factory()->complete()->create(['organization_id' => $org->id, 'email_verified_at' => now()]);
        $visiteur = User::factory()->create(['organization_id' => $org->id]);

        $this->assertContains('youtube', ProfileLinks::clefs());
        $this->assertTrue(ProfileLinks::iconeRemplie('youtube'));
        $this->assertNotSame(ProfileLinks::icone('website'), ProfileLinks::icone('youtube'));

        $this->actingAs($membre)->get(route('organization.profile.edit', $org))
            ->assertOk()
            ->assertSee('value="youtube"', false)
            ->assertSee('YouTube');

        $this->actingAs($membre)->put(route('profile.update'), [
            'first_name' => $membre->first_name,
            'name' => $membre->name,
            'email' => $membre->email,
            'phone' => '+33600000000',
            'city' => 'Lyon',
            'country_code' => 'FR',
            'slogan' => 'Je partage mes videos.',
            'bio' => str_repeat('Une presentation claire et assez longue. ', 4),
            // Facultatif : `youtube.com/@moi` recoit https:// (TASK-1910 C3).
            'profile_links' => [['type' => 'youtube', 'url' => 'youtube.com/@moi']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([['type' => 'youtube', 'url' => 'https://youtube.com/@moi']], $membre->fresh()->liensDeProfil());

        $html = $this->actingAs($visiteur)
            ->get(route('organization.profile.show', ['organization' => $org, 'user' => $membre->fresh()]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-profile-link="youtube"', $html);
        $this->assertStringContainsString('https://youtube.com/@moi', $html);
        $this->assertStringContainsString('M23.498 6.186', $html, "L'icone YouTube doit etre rendue.");
    }

    public function test_un_profil_sans_youtube_n_affiche_pas_l_icone(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1910-c4b', 'is_active' => true, 'is_public' => true]);
        $membre = User::factory()->complete()->create(['organization_id' => $org->id, 'profile_links' => null]);
        $visiteur = User::factory()->create(['organization_id' => $org->id]);

        $html = $this->actingAs($visiteur)
            ->get(route('organization.profile.show', ['organization' => $org, 'user' => $membre]))
            ->assertOk()->getContent();

        $this->assertStringNotContainsString('data-profile-link="youtube"', $html);
    }
}
