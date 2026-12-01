<?php

namespace App\Support\Ai;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use DomainException;

/**
 * TASK-1929 correctif 3 — l'interrupteur du socle IA d'une Organization
 * (`organization_ai_settings.is_enabled`) est-il allume ?
 *
 * Decision Q7 de Cyril : « socle coupe » coupe TOUT, y compris les fonctions
 * qui tournent sur la cle de la plateforme (agent du profil, Blog, aide a la
 * redaction d'une proposition). Jusqu'ici, sur ces fonctions, seul le bouton
 * disparaissait (`AiSurfaceGate`) : l'appel serveur passait.
 *
 * Seul l'interrupteur compte, pas `isUsable()` : ces fonctions n'ont besoin
 * ni du provider ni de la cle de l'Organization. Les fonctions sur cle de
 * l'Organization, elles, sont deja refusees par `ProviderResolver::resolve()`,
 * qui exige le socle complet.
 *
 * Une Organization sans ligne de reglage n'a pas de socle : il est coupe.
 */
final class OrganizationAiSocle
{
    public static function isOn(Organization|string|null $organization): bool
    {
        $organizationId = self::idOf($organization);

        if ($organizationId === '') {
            return false;
        }

        return OrganizationAiSetting::query()
            ->where('organization_id', $organizationId)
            ->value('is_enabled') === true;
    }

    /**
     * Refus AVANT tout appel, avec le code et le message que rendent deja
     * les fonctions sur cle de l'Organization quand le socle est coupe.
     *
     * @throws AiRefusedException
     */
    public static function assertOn(Organization|string|null $organization): void
    {
        if (! self::isOn($organization)) {
            throw AiRefusedException::notConfigured(
                new DomainException('AI socle is switched off for Organization ['.self::idOf($organization).'].')
            );
        }
    }

    private static function idOf(Organization|string|null $organization): string
    {
        return trim((string) ($organization instanceof Organization ? $organization->id : $organization));
    }
}
