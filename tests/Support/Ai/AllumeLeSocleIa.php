<?php

namespace Tests\Support\Ai;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;

/**
 * TASK-1929 correctif 3 (decision Q7) — « socle coupe » coupe tout : les
 * fonctions sur cle plateforme (agent du profil, Blog, aide a la redaction
 * d'une proposition) et les pages IA de l'admin d'Organization. Une
 * Organization sans reglage IA a un socle coupe.
 *
 * Un test qui exerce ces chemins SANS parler du socle declare ici que le socle
 * de ses Organizations est allume. Seul l'interrupteur est pose : ni cle ni
 * provider propres, donc les fonctions sur cle de l'Organization restent
 * indisponibles, comme avant. Une ligne existante garde son provider, sa cle
 * et son budget.
 */
trait AllumeLeSocleIa
{
    protected function allumerLeSocleIa(Organization|string ...$organizations): void
    {
        foreach ($organizations as $organization) {
            $setting = OrganizationAiSetting::query()->firstOrNew([
                'organization_id' => $organization instanceof Organization ? $organization->id : $organization,
            ]);

            if (! $setting->exists) {
                $setting->provider = 'openrouter';
                $setting->model = 'socle/test';
                $setting->monthly_budget_usd = null;
            }

            $setting->is_enabled = true;
            $setting->save();
        }
    }

    /**
     * Le reglage IA complet d'un test (valeurs de la fabrique + les siennes),
     * pose sur la ligne du socle si elle existe deja : `organization_id` est
     * unique. Meme resultat qu'un `OrganizationAiSetting::factory()->create()`.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function reglerLeSocleIa(Organization|string $organization, array $attributes = []): OrganizationAiSetting
    {
        $organizationId = $organization instanceof Organization ? $organization->id : $organization;

        $setting = OrganizationAiSetting::query()->firstOrNew(['organization_id' => $organizationId]);
        $setting->forceFill(OrganizationAiSetting::factory()->raw([...$attributes, 'organization_id' => $organizationId]));
        $setting->save();

        return $setting;
    }
}
