<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1950 correctif 9 — « Réglages sur cet appareil » est en tête de la page
 * des réglages des notifications, sous le titre, avant la newsletter, les
 * relances, « Mes Boucles » et les réglages par évènement.
 */
class TASK1950BoutonAppareilEnTeteTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_bouton_de_l_appareil_vient_avant_tous_les_reglages(): void
    {
        $org = Organization::factory()->create(['slug' => 'org-1950c9', 'is_active' => true]);
        $membre = User::factory()->create(['organization_id' => $org->id]);

        $html = $this->actingAs($membre)
            ->get(route('organization.notifications.preferences.edit', ['organization' => $org]))
            ->assertOk()
            ->getContent();

        $bouton = strpos($html, 'data-push-device-link');
        $titre = strpos($html, __('notifications.preferences_title').'</h1>');

        $this->assertNotFalse($bouton);
        $this->assertNotFalse($titre);
        $this->assertGreaterThan($titre, $bouton, 'le bouton reste sous le titre');

        foreach ([
            route('organization.notifications.preferences.newsletter.update', ['organization' => $org]),
            route('organization.notifications.preferences.reminders.update', ['organization' => $org]),
            'data-preference-key=',
        ] as $repere) {
            $position = strpos($html, $repere);
            $this->assertNotFalse($position, $repere);
            $this->assertLessThan($position, $bouton, $repere);
        }
    }
}
