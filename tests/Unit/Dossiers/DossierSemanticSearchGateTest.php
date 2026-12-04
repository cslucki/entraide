<?php

namespace Tests\Unit\Dossiers;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Services\Dossiers\DossierSemanticSearchGate;
use Tests\TestCase;

/**
 * TASK-1933 — la porte ne connait plus que le plafond de la plateforme et la
 * case `organization_ai_settings.semantic_search_enabled`. La liste de
 * l'environnement n'est plus lue.
 */
class DossierSemanticSearchGateTest extends TestCase
{
    public function test_it_is_disabled_when_global_flag_is_false_even_if_the_box_is_ticked(): void
    {
        $organization = $this->organizationWithBox(true);
        config()->set('ai.dossiers.semantic_search.enabled', false);

        $this->assertFalse($this->gate()->isEnabledFor((string) $organization->id));
    }

    public function test_it_is_disabled_without_a_setting_row(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);
        $organization = Organization::factory()->create();

        $this->assertFalse($this->gate()->isEnabledFor((string) $organization->id));
    }

    public function test_it_is_disabled_when_the_box_is_unticked(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);
        $organization = $this->organizationWithBox(false);

        $this->assertFalse($this->gate()->isEnabledFor((string) $organization->id));
    }

    public function test_it_is_enabled_when_the_box_is_ticked(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);
        $organization = $this->organizationWithBox(true);

        $this->assertTrue($this->gate()->isEnabledFor((string) $organization->id));
    }

    public function test_it_does_not_enable_another_organization(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);
        $this->organizationWithBox(true);
        $other = Organization::factory()->create();

        $this->assertFalse($this->gate()->isEnabledFor((string) $other->id));
    }

    public function test_the_environment_list_no_longer_opens_anything(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);
        $organization = Organization::factory()->create(['slug' => 'artscilab-demo']);
        config()->set('ai.dossiers.semantic_search.organization_ids', [(string) $organization->id]);
        config()->set('ai.dossiers.semantic_search.organization_slugs', ['artscilab-demo']);

        $this->assertFalse($this->gate()->isEnabledFor((string) $organization->id));
    }

    public function test_an_identifier_that_is_not_a_uuid_is_closed_without_querying(): void
    {
        config()->set('ai.dossiers.semantic_search.enabled', true);

        $this->assertFalse($this->gate()->isEnabledFor('org-1'));
        $this->assertFalse($this->gate()->isEnabledFor(''));
    }

    private function organizationWithBox(bool $ticked): Organization
    {
        $organization = Organization::factory()->create();
        OrganizationAiSetting::factory()->create([
            'organization_id' => $organization->id,
            'semantic_search_enabled' => $ticked,
        ]);

        return $organization;
    }

    private function gate(): DossierSemanticSearchGate
    {
        return new DossierSemanticSearchGate;
    }
}
