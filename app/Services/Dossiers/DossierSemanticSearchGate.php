<?php

namespace App\Services\Dossiers;

use App\Models\OrganizationAiSetting;
use Illuminate\Support\Str;

/**
 * La recherche semantique des Dossiers (RAG) est-elle ouverte pour cette
 * Organization ? Toutes les surfaces (indexation, recherche, reponse,
 * assistant, FAB, ecrans d'administration) posent la question ICI.
 *
 * TASK-1929 correctif 5 (decision Q5), TASK-1933 :
 * - `DOSSIER_SEMANTIC_SEARCH_ENABLED` reste le plafond de la plateforme ;
 * - ouverte = `organization_ai_settings.semantic_search_enabled`, reglee sur
 *   la page « IA par Organization ». La liste de l'environnement
 *   (`_ORGANIZATION_IDS` / `_SLUGS`), lue pendant la transition, est retiree.
 */
class DossierSemanticSearchGate
{
    public function isEnabledFor(string $organizationId): bool
    {
        if (! $this->platformEnabled()) {
            return false;
        }

        return $this->enabledInDatabase($organizationId);
    }

    /** Le plafond de la plateforme (`DOSSIER_SEMANTIC_SEARCH_ENABLED`). */
    public function platformEnabled(): bool
    {
        return (bool) config('ai.dossiers.semantic_search.enabled', false);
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
}
