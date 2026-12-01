<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\ProfileLinks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1928 lot 1 (decisions D1-D2 de Cyril, 01/12) — TikTok, Calendly et
 * Linktree parmi les « Autres liens » du profil, dans l'ordre decide, avec
 * leur logo de marque plein sur le profil public.
 */
class TASK1928LiensTiktokCalendlyLinktreeTest extends TestCase
{
    use RefreshDatabase;

    /** Debut du trace simple-icons de chaque logo. */
    private const TRACES = [
        'tiktok' => 'M12.525.02c1.31-.02',
        'calendly' => 'M19.655 14.262c.281',
        'linktree' => 'm13.73635 5.85251',
    ];

    public function test_l_ordre_du_menu_suit_la_decision_d1_et_instagram_reste_le_defaut(): void
    {
        $this->assertSame(
            ['instagram', 'twitter', 'facebook', 'youtube', 'tiktok', 'website', 'blog', 'app', 'calendly', 'linktree'],
            ProfileLinks::clefs(),
        );
        $this->assertSame('instagram', ProfileLinks::clefs()[0]);
    }

    public function test_les_trois_types_sont_des_logos_pleins_distincts_et_traduits(): void
    {
        foreach (self::TRACES as $type => $debut) {
            $this->assertTrue(ProfileLinks::iconeRemplie($type), "{$type} doit etre un logo plein (D2).");
            $this->assertStringContainsString($debut, ProfileLinks::icone($type));
            $this->assertNotSame(ProfileLinks::icone('website'), ProfileLinks::icone($type), "{$type} ne doit pas retomber sur le globe.");

            foreach (['fr', 'en'] as $langue) {
                $this->assertNotSame("profile.link_type_{$type}", __("profile.link_type_{$type}", [], $langue));
            }
        }

        $this->assertSame('TikTok', ProfileLinks::libelle('tiktok'));
        $this->assertSame('Calendly', ProfileLinks::libelle('calendly'));
        $this->assertSame('Linktree', ProfileLinks::libelle('linktree'));
    }

    public function test_les_trois_types_sont_proposes_acceptes_et_affiches_avec_leur_logo(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1928-l1', 'is_active' => true, 'is_public' => true]);
        $membre = User::factory()->complete()->create(['organization_id' => $org->id, 'email_verified_at' => now()]);
        $visiteur = User::factory()->create(['organization_id' => $org->id]);

        $edition = $this->actingAs($membre)->get(route('organization.profile.edit', $org))->assertOk();
        foreach (['tiktok' => 'TikTok', 'calendly' => 'Calendly', 'linktree' => 'Linktree'] as $type => $libelle) {
            $edition->assertSee('value="'.$type.'"', false)->assertSee($libelle);
        }

        $this->actingAs($membre)->put(route('profile.update'), [
            'first_name' => $membre->first_name,
            'name' => $membre->name,
            'email' => $membre->email,
            'phone' => '+33600000000',
            'city' => 'Lyon',
            'country_code' => 'FR',
            'slogan' => 'Je partage mes liens.',
            'bio' => str_repeat('Une presentation claire et assez longue. ', 4),
            'profile_links' => [
                ['type' => 'tiktok', 'url' => 'tiktok.com/@moi'],
                ['type' => 'calendly', 'url' => 'https://calendly.com/moi/30min'],
                ['type' => 'linktree', 'url' => 'https://linktr.ee/moi'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            ['type' => 'tiktok', 'url' => 'https://tiktok.com/@moi'],
            ['type' => 'calendly', 'url' => 'https://calendly.com/moi/30min'],
            ['type' => 'linktree', 'url' => 'https://linktr.ee/moi'],
        ], $membre->fresh()->liensDeProfil());

        $html = $this->actingAs($visiteur)
            ->get(route('organization.profile.show', ['organization' => $org, 'user' => $membre->fresh()]))
            ->assertOk()->getContent();

        foreach (self::TRACES as $type => $debut) {
            $position = strpos($html, 'data-profile-link="'.$type.'"');
            $this->assertNotFalse($position, "La pastille {$type} doit etre rendue.");

            // La pastille porte SON logo, rendu plein.
            $pastille = substr($html, $position, 4000);
            $this->assertStringContainsString('fill="currentColor"', $pastille);
            $this->assertStringContainsString($debut, $pastille, "Le logo {$type} doit etre rendu.");
        }
    }
}
