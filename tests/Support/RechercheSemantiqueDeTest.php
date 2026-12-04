<?php

namespace Tests\Support;

use App\Models\Organization;
use App\Services\Dossiers\DossierSemanticSearchGate;

/**
 * TASK-1933 — porte de la recherche semantique (RAG) pour les tests.
 *
 * Depuis le retrait de la liste de l'environnement, une Organization ne
 * s'ouvre qu'en base (`organization_ai_settings.semantic_search_enabled`).
 * Les ~95 tests qui n'ont besoin QUE d'un RAG ouvert l'ouvrent ici, en memoire,
 * par `TestCase::ouvreLaRechercheSemantique()` : pas de ligne en base, donc pas
 * de collision avec la ligne `organization_ai_settings` (unique par
 * Organization) que ces tests creent eux-memes. Le plafond de la plateforme
 * reste celui de la configuration, et le chemin « case en base » du vrai gate
 * est mesure par `TASK1929RechercheSemantiqueEnBaseTest`.
 */
class RechercheSemantiqueDeTest extends DossierSemanticSearchGate
{
    /** @var array<string, true> */
    private array $ouvertes = [];

    public function ouvre(Organization|string $organization): void
    {
        $id = $organization instanceof Organization ? (string) $organization->id : $organization;

        $this->ouvertes[mb_strtolower(trim($id))] = true;
    }

    public function isEnabledFor(string $organizationId): bool
    {
        if (! $this->platformEnabled()) {
            return false;
        }

        return isset($this->ouvertes[mb_strtolower(trim($organizationId))]) || parent::isEnabledFor($organizationId);
    }
}
