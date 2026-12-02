<?php

namespace App\Support\Ai;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use InvalidArgumentException;

/**
 * TASK-1929 correctif 4 — LE point de verification d'une fonction IA coupee
 * pour une Organization (`organization_ai_settings.disabled_ai_features`).
 *
 * Appele au point d'entree serveur de chaque fonction (refus
 * `AiRefusedException::featureDisabled()`, avant tout appel et toute trace)
 * ET par l'interface pour masquer le bouton. Un interrupteur qui ne cache
 * qu'un bouton serait un faux reglage (cahier, §4).
 *
 * Ne dit rien du socle : `OrganizationAiSocle` et `ProviderResolver` restent
 * les autorites du socle et de la cle. Pas de ligne de reglage = rien n'est
 * coupe ici.
 */
final class AiFeatureGate
{
    public static function allows(Organization|string|null $organization, string $feature): bool
    {
        $organizationId = $organization instanceof Organization ? (string) $organization->id : (string) $organization;

        if ($organizationId === '') {
            self::known($feature);

            return true;
        }

        return self::allowsSetting(
            OrganizationAiSetting::query()->where('organization_id', $organizationId)->first(['id', 'disabled_ai_features']),
            $feature,
        );
    }

    /** La meme regle, sur une ligne deja chargee (page « IA par Organization »). */
    public static function allowsSetting(?OrganizationAiSetting $setting, string $feature): bool
    {
        self::known($feature);

        return ! in_array($feature, (array) ($setting?->disabled_ai_features ?? []), true);
    }

    public static function assertAllows(Organization|string|null $organization, string $feature): void
    {
        if (! self::allows($organization, $feature)) {
            throw AiRefusedException::featureDisabled();
        }
    }

    private static function known(string $feature): void
    {
        if (! in_array($feature, AiFeature::ALL, true)) {
            throw new InvalidArgumentException("Unknown AI feature [{$feature}].");
        }
    }
}
