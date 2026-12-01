<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * TASK-1928 lot 4 (decisions D5-D7 de Cyril, 01/12) — l'outil SuperAdmin
 * `/admin/outils/assign-links-type` : liste des « Autres liens » de toutes
 * les Organizations, correction lien par lien, lot apres apercu.
 */
class TASK1928OutilAssignLinksTypeTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $superAdmin;

    private User $alice;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['slug' => 'org-1928-a', 'name' => 'Alpha 1928', 'is_active' => true, 'is_default' => true]);
        $this->orgB = Organization::factory()->create(['slug' => 'org-1928-b', 'name' => 'Beta 1928', 'is_active' => true]);
        app()->instance('current_organization', $this->orgA);

        $this->superAdmin = User::factory()->create(['organization_id' => $this->orgA->id, 'is_admin' => true, 'email_verified_at' => now()]);

        // Alice (Alpha) : un Instagram range en « Site web » (ecart), un vrai
        // site, un LinkedIn range en « Application » (aucune suggestion, D7).
        $this->alice = User::factory()->create(['organization_id' => $this->orgA->id, 'first_name' => 'Alice', 'name' => 'Martin', 'profile_links' => [
            ['type' => 'website', 'url' => 'https://www.instagram.com/alice'],
            ['type' => 'website', 'url' => 'https://alice.fr'],
            ['type' => 'app', 'url' => 'https://www.linkedin.com/in/alice'],
        ]]);

        // Bruno (Beta, autre Organization) : un Linktree range en « Blog ».
        $this->bruno = User::factory()->create(['organization_id' => $this->orgB->id, 'first_name' => 'Bruno', 'name' => 'Durand', 'profile_links' => [
            ['type' => 'tiktok', 'url' => 'https://www.tiktok.com/@bruno'],
            ['type' => 'blog', 'url' => 'https://linktr.ee/bruno'],
        ]]);
    }

    public function test_l_outil_est_reserve_au_superadmin_et_present_dans_le_rail(): void
    {
        $this->get(route('admin.outils.assign-links-type'))->assertRedirect();

        $membre = User::factory()->create(['organization_id' => $this->orgA->id, 'email_verified_at' => now()]);
        $this->actingAs($membre)->get(route('admin.outils.assign-links-type'))->assertForbidden();
        $this->actingAs($membre)->get(route('admin.outils.assign-links-type.preview'))->assertForbidden();
        $this->actingAs($membre)->post(route('admin.outils.assign-links-type.update'), [])->assertForbidden();
        $this->actingAs($membre)->post(route('admin.outils.assign-links-type.apply'), [])->assertForbidden();

        $html = $this->actingAs($this->superAdmin)->get(route('admin.outils.assign-links-type'))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('admin.outils.assign-links-type').'"', $html, 'Entree du rail « Outils ».');
        $this->assertStringContainsString(__('admin.assign_links_type.nav_label'), $html);
    }

    public function test_la_liste_montre_tous_les_liens_de_toutes_les_organizations_et_signale_les_ecarts(): void
    {
        $html = $this->actingAs($this->superAdmin)->get(route('admin.outils.assign-links-type'))->assertOk()->getContent();

        $this->assertSame(5, substr_count($html, 'data-assign-links-row='));
        $this->assertSame(2, substr_count($html, 'data-assign-links-badge'), 'Instagram en « Site web » et Linktree en « Blog ».');
        $this->assertStringContainsString('data-assign-links-row="'.$this->alice->id.':0" data-assign-links-gap="1"', $html);
        $this->assertStringContainsString('data-assign-links-row="'.$this->bruno->id.':1" data-assign-links-gap="1"', $html);
        $this->assertStringContainsString('data-assign-links-row="'.$this->alice->id.':2" data-assign-links-gap="0"', $html, 'LinkedIn : aucune suggestion (D7).');
        $this->assertStringContainsString('Alpha 1928', $html);
        $this->assertStringContainsString('Beta 1928', $html);
        $this->assertStringContainsString('href="https://linktr.ee/bruno" target="_blank" rel="noopener noreferrer"', $html);
        $this->assertStringContainsString(route('admin.users.edit', $this->bruno), $html);

        $ecarts = $this->actingAs($this->superAdmin)->get(route('admin.outils.assign-links-type', ['ecarts' => 1]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($ecarts, 'data-assign-links-row='));
    }

    public function test_une_adresse_hors_http_n_est_pas_rendue_en_lien(): void
    {
        User::factory()->create(['organization_id' => $this->orgA->id, 'profile_links' => [
            ['type' => 'website', 'url' => 'javascript:alert(1)'],
        ]]);

        $html = $this->actingAs($this->superAdmin)->get(route('admin.outils.assign-links-type'))->assertOk()->getContent();

        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('javascript:alert(1)', $html);
    }

    public function test_la_correction_unitaire_ne_change_que_le_type(): void
    {
        Log::spy();

        $this->actingAs($this->superAdmin)
            ->from(route('admin.outils.assign-links-type'))
            ->post(route('admin.outils.assign-links-type.update'), [
                'user_id' => $this->alice->id,
                'index' => 2,
                'url' => 'https://www.linkedin.com/in/alice',
                'type' => 'app',
                'nouveau_type' => 'website',
            ])
            ->assertRedirect(route('admin.outils.assign-links-type'))
            ->assertSessionHas('success');

        $this->assertSame([
            ['type' => 'website', 'url' => 'https://www.instagram.com/alice'],
            ['type' => 'website', 'url' => 'https://alice.fr'],
            ['type' => 'website', 'url' => 'https://www.linkedin.com/in/alice'],
        ], $this->alice->fresh()->liensDeProfil());

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $contexte = []) => $message === 'assign-links-type: correction'
            && $contexte['admin_id'] === $this->superAdmin->id
            && $contexte['user_id'] === $this->alice->id
            && $contexte['nouveau_type'] === 'website')->once();
    }

    public function test_la_correction_est_refusee_si_le_lien_a_change(): void
    {
        $avant = $this->alice->fresh()->liensDeProfil();

        foreach ([
            ['index' => 0, 'url' => 'https://www.instagram.com/autre', 'type' => 'website'],
            ['index' => 0, 'url' => 'https://www.instagram.com/alice', 'type' => 'blog'],
            ['index' => 5, 'url' => 'https://www.instagram.com/alice', 'type' => 'website'],
        ] as $attendu) {
            $this->actingAs($this->superAdmin)
                ->from(route('admin.outils.assign-links-type'))
                ->post(route('admin.outils.assign-links-type.update'), $attendu + [
                    'user_id' => $this->alice->id,
                    'nouveau_type' => 'instagram',
                ])
                ->assertRedirect(route('admin.outils.assign-links-type'))
                ->assertSessionHas('error', __('admin.assign_links_type.changed'));
        }

        $this->assertSame($avant, $this->alice->fresh()->liensDeProfil());

        $this->actingAs($this->superAdmin)->post(route('admin.outils.assign-links-type.update'), [
            'user_id' => $this->alice->id, 'index' => 0, 'url' => 'https://www.instagram.com/alice', 'type' => 'website', 'nouveau_type' => 'myspace',
        ])->assertSessionHasErrors('nouveau_type');
    }

    public function test_l_apercu_liste_les_changements_sans_rien_ecrire(): void
    {
        $alice = $this->alice->fresh()->profile_links;
        $bruno = $this->bruno->fresh()->profile_links;

        $html = $this->actingAs($this->superAdmin)->get(route('admin.outils.assign-links-type.preview'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-assign-links-change='));
        $this->assertStringContainsString('data-assign-links-change="'.$this->alice->id.':0"', $html);
        $this->assertStringContainsString('data-assign-links-change="'.$this->bruno->id.':1"', $html);
        $this->assertSame($alice, $this->alice->fresh()->profile_links);
        $this->assertSame($bruno, $this->bruno->fresh()->profile_links);
    }

    public function test_le_lot_applique_les_suggestions_et_garde_ordre_et_adresses(): void
    {
        Log::spy();

        $this->actingAs($this->superAdmin)->post(route('admin.outils.assign-links-type.apply'), [
            'confirm' => '1',
            'changements' => json_encode($this->chargeDeLApercu()),
        ])->assertRedirect(route('admin.outils.assign-links-type'))
            ->assertSessionHas('success', __('admin.assign_links_type.applied', ['count' => 2]));

        $this->assertSame([
            ['type' => 'instagram', 'url' => 'https://www.instagram.com/alice'],
            ['type' => 'website', 'url' => 'https://alice.fr'],
            ['type' => 'app', 'url' => 'https://www.linkedin.com/in/alice'],
        ], $this->alice->fresh()->liensDeProfil());
        $this->assertSame([
            ['type' => 'tiktok', 'url' => 'https://www.tiktok.com/@bruno'],
            ['type' => 'linktree', 'url' => 'https://linktr.ee/bruno'],
        ], $this->bruno->fresh()->liensDeProfil());

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $contexte = []) => $message === 'assign-links-type: lot'
            && $contexte['admin_id'] === $this->superAdmin->id
            && $contexte['liens_corriges'] === 2
            && $contexte['liens_ignores'] === 0
            && count($contexte['user_ids']) === 2)->once();
    }

    public function test_le_lot_ignore_et_compte_un_lien_modifie_depuis_l_apercu(): void
    {
        $charge = $this->chargeDeLApercu();

        // Bruno modifie son profil entre l'apercu et la confirmation.
        $this->bruno->forceFill(['profile_links' => [
            ['type' => 'tiktok', 'url' => 'https://www.tiktok.com/@bruno'],
            ['type' => 'blog', 'url' => 'https://linktr.ee/bruno-nouveau'],
        ]])->save();

        $this->actingAs($this->superAdmin)->post(route('admin.outils.assign-links-type.apply'), [
            'confirm' => '1',
            'changements' => json_encode($charge),
        ])->assertRedirect(route('admin.outils.assign-links-type'))
            ->assertSessionHas('error', __('admin.assign_links_type.applied', ['count' => 1]).' '.__('admin.assign_links_type.skipped', ['count' => 1]));

        $this->assertSame('instagram', $this->alice->fresh()->liensDeProfil()[0]['type']);
        $this->assertSame(['type' => 'blog', 'url' => 'https://linktr.ee/bruno-nouveau'], $this->bruno->fresh()->liensDeProfil()[1]);
    }

    public function test_le_lot_exige_la_confirmation_et_refuse_un_type_force(): void
    {
        $avant = $this->alice->fresh()->profile_links;

        $this->actingAs($this->superAdmin)->post(route('admin.outils.assign-links-type.apply'), [
            'changements' => json_encode($this->chargeDeLApercu()),
        ])->assertSessionHasErrors('confirm');

        // Une ligne forgee dont le « nouveau » type n'est pas la suggestion
        // de l'adresse est ignoree.
        $this->actingAs($this->superAdmin)->post(route('admin.outils.assign-links-type.apply'), [
            'confirm' => '1',
            'changements' => json_encode([[
                'user_id' => $this->alice->id, 'index' => 1, 'url' => 'https://alice.fr', 'type' => 'website', 'nouveau' => 'tiktok',
            ]]),
        ])->assertSessionHas('error');

        $this->assertSame($avant, $this->alice->fresh()->profile_links);
    }

    /** @return list<array<string, mixed>> */
    private function chargeDeLApercu(): array
    {
        return [
            ['user_id' => $this->alice->id, 'index' => 0, 'url' => 'https://www.instagram.com/alice', 'type' => 'website', 'nouveau' => 'instagram'],
            ['user_id' => $this->bruno->id, 'index' => 1, 'url' => 'https://linktr.ee/bruno', 'type' => 'blog', 'nouveau' => 'linktree'],
        ];
    }
}
