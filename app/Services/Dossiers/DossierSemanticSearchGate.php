<?php

namespace App\Services\Dossiers;

use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use Illuminate\Support\Str;

/**
 * La recherche semantique des Dossiers (RAG) est-elle ouverte pour cette
 * Organization ? Toutes les surfaces (indexation, recherche, reponse,
 * assistant, FAB, ecrans d'administration) posent la question ICI.
 *
 * TASK-1929 correctif 5 (decision Q5) :
 * - `DOSSIER_SEMANTIC_SEARCH_ENABLED` reste le plafond de la plateforme ;
 * - ouverte = liste de l'environnement (`_ORGANIZATION_IDS` / `_SLUGS`) OU
 *   `organization_ai_settings.semantic_search_enabled`, reglee sur la page
 *   « IA par Organization ». La liste env est une TRANSITION : elle sera
 *   retiree dans une TASK suivante, une fois ses valeurs PROD posees en base.
 */
class DossierSemanticSearchGate
{
    public function isEnabledFor(string $organizationId): bool
    {
        if (! $this->platformEnabled()) {
            return false;
        }

        return $this->listedByEnvironment($organizationId) || $this->enabledInDatabase($organizationId);
    }

    /** Le plafond de la plateforme (`DOSSIER_SEMANTIC_SEARCH_ENABLED`). */
    public function platformEnabled(): bool
    {
        return (bool) config('ai.dossiers.semantic_search.enabled', false);
    }

    /**
     * L'Organization figure dans la liste de l'environnement (transition).
     * Ne lit pas le plafond : la page le dit a part.
     */
    public function listedByEnvironment(string $organizationId): bool
    {
        $organizationId = $this->normalize($organizationId);

        if ($organizationId === '') {
            return false;
        }

        foreach ($this->configuredOrganizationIds() as $allowedId) {
            if ($organizationId === $allowedId) {
                return true;
            }
        }

        $slugs = $this->configuredOrganizationSlugs();

        return $slugs !== [] && Organization::query()
            ->whereKey($organizationId)
            ->whereIn('slug', $slugs)
            ->exists();
    }

    /**
     * La case de la page « IA par Organization ». `organization_id` est une
     * colonne `uuid` : un identifiant qui n'en est pas un (« org-1 ») ne peut
     * pas avoir ete ouvert en base, et PostgreSQL refuserait la requete
     * (SQLite l'accepte, d'ou le rouge vu en CI seulement).
     */
    private function enabledInDatabase(string $organizationId): bool
    {
        $organizationId = trim($organizationId);

        return Str::isUuid($organizationId) && OrganizationAiSetting::query()
            ->where('organization_id', $organizationId)
            ->where('semantic_search_enabled', true)
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    private function configuredOrganizationIds(): array
    {
        $ids = config('ai.dossiers.semantic_search.organization_ids', []);

        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (mixed $id): string => $this->normalize((string) $id), $ids),
            fn (string $id): bool => $id !== ''
        ));
    }

    /**
     * @return array<int, string>
     */
    private function configuredOrganizationSlugs(): array
    {
        $slugs = config('ai.dossiers.semantic_search.organization_slugs', []);

        if (is_string($slugs)) {
            $slugs = explode(',', $slugs);
        }

        if (! is_array($slugs)) {
            return [];
        }

        return array_values(array_filter(
            array_map(fn (mixed $slug): string => $this->normalize((string) $slug), $slugs),
            fn (string $slug): bool => $slug !== ''
        ));
    }

    private function normalize(string $organizationId): string
    {
        return mb_strtolower(trim($organizationId));
    }
}
