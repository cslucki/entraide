<?php

namespace App\Support\Ai;

use App\Ai\ProviderResolver;
use App\Models\Organization;

/**
 * TASK-1693 bug AF — « l'IA est-elle utilisable ici ? », pour les ECRANS.
 *
 * ## Le defaut
 *
 * Une Organization dont le SuperAdmin a decoche « Activer les fonctions IA »
 * continuait de se voir offrir : l'etape « Creer mon agent IA » du tableau de
 * bord, l'aide a reformuler sur Proposer et Demander de l'aide, la generation
 * d'article, la carte « Questionner un passage » et « Generer la synthese »
 * d'un Dossier.
 *
 * Le serveur, lui, REFUSAIT deja : `ProviderResolver` leve avant tout appel.
 * Aucune capacite ne fuyait — c'etaient des poignees posees sur une porte
 * muree. Mais une poignee qui ne mene nulle part est un defaut a part entiere
 * (meme famille que le bug K, ou « Rejoindre » menait a un 403).
 *
 * ## Pourquoi ce service, et pas un drapeau lu dans chaque vue
 *
 * `ProviderResolver::isAvailableFor()` repond « `resolve()` aboutirait-il ? »
 * en lisant la MEME liste de conditions que la garde qui refuse — pas une
 * copie. Lire `is_enabled` a la main laisserait visibles les surfaces d'une
 * Organization activee mais SANS credential : le premier geste echouerait,
 * soit le meme defaut deplace d'un cran. C'est le raisonnement deja tenu par
 * `AiFabContext` (TASK-1685) pour le FAB et le Shell ; ce service l'etend aux
 * ecrans que cette passe-la n'avait pas couverts.
 *
 * La memoisation par identifiant d'Organization evite de rejouer la meme
 * question a chaque appel d'une page qui l'interroge plusieurs fois.
 */
class AiSurfaceGate
{
    /** @var array<string, bool> */
    private array $memo = [];

    /** @var array<string, bool> TASK-1929 correctif 4 : « org|fonction » => permise. */
    private array $featureMemo = [];

    /**
     * La requete a laquelle `$memo` appartient — par REFERENCE, pas par identifiant.
     *
     * `spl_object_id()` a ete essaye, puis retire : PHP reattribue l'identifiant
     * d'un objet detruit. Deux requetes successives pouvaient donc porter le
     * MEME identifiant, et le memo de la premiere aurait ete servi a la
     * seconde — exactement la peremption que cette garde existe pour fermer.
     *
     * `WeakReference` et non une reference forte : le portier ne doit pas
     * maintenir en vie la requete precedente. Quand elle est collectee,
     * `get()` rend `null`, ce qui differe de toute requete courante et
     * declenche l'oubli — le sens sur.
     */
    private ?\WeakReference $requeteMemo = null;

    public function __construct(private readonly ProviderResolver $resolver) {}

    /** L'IA est-elle utilisable pour cette Organization ? */
    public function availableFor(?string $organizationId): bool
    {
        if ($organizationId === null || $organizationId === '') {
            return false;
        }

        $this->oublierSiNouvelleRequete();

        return $this->memo[$organizationId] ??= $this->resolver->isAvailableFor($organizationId);
    }

    /**
     * TASK-1813 correctif 05 — le memo meurt avec la requete, pour de vrai.
     *
     * `scoped()` ne suffit PAS a le garantir : dans cette version du
     * framework, `forgetScopedInstances()` n'est appele que par
     * `QueueServiceProvider`. Le noyau HTTP ne l'appelle jamais. En PROD la
     * mort du processus PHP-FPM masque l'ecart (`usesOctane: false`), mais le
     * contrat n'etait tenu que par cet accident d'hebergement.
     *
     * Mesure qui a motive cette garde : deux requetes HTTP successives dans un
     * meme conteneur de test rendaient la MEME instance, et le verdict restait
     * `true` apres extinction de l'IA de l'Organization entre les deux.
     *
     * Le prix est nul : a l'interieur d'une requete, l'objet `Request` reste
     * le meme, donc le memo sert exactement comme avant.
     */
    private function oublierSiNouvelleRequete(): void
    {
        $requete = app()->bound('request') ? app('request') : null;

        // Comparaison d'IDENTITE (`!==` sur des objets), et non d'identifiant.
        if ($this->requeteMemo?->get() !== $requete) {
            $this->memo = [];
            $this->featureMemo = [];
            $this->requeteMemo = $requete !== null ? \WeakReference::create($requete) : null;
        }
    }

    /** La meme question, pour l'Organization de la requete courante. */
    public function availableHere(): bool
    {
        return $this->availableFor($this->organizationCourante()?->id);
    }

    /**
     * Les AGENTS DE PROFIL demandent DEUX conditions.
     *
     * Le reglage « Agents profil IA par organisation » (`ai_profiles_enabled`,
     * pose depuis `/admin/ai-config`) est un choix PRODUIT, distinct de la
     * disponibilite technique. Les deux doivent etre vrais : un agent de
     * profil autorise sur une Organization dont l'IA est eteinte ne pourrait
     * rien produire.
     */
    /**
     * TASK-1929 correctif 4 — l'IA est disponible ici ET cette fonction n'est
     * pas coupee pour l'Organization. La coupure est demandee a
     * `AiFeatureGate`, la meme autorite que le point d'entree serveur : le
     * bouton disparait exactement quand l'appel serait refuse.
     */
    public function featureAvailableFor(?string $organizationId, string $feature): bool
    {
        if (! $this->availableFor($organizationId)) {
            return false;
        }

        return $this->featureMemo[$organizationId.'|'.$feature] ??= AiFeatureGate::allows($organizationId, $feature);
    }

    public function featureAvailableHere(string $feature): bool
    {
        return $this->featureAvailableFor($this->organizationCourante()?->id, $feature);
    }

    public function memberAgentAvailableFor(?Organization $organization): bool
    {
        if ($organization === null) {
            return false;
        }

        return $organization->ai_profiles_enabled && $this->availableFor($organization->id);
    }

    public function memberAgentAvailableHere(): bool
    {
        return $this->memberAgentAvailableFor($this->organizationCourante());
    }

    private function organizationCourante(): ?Organization
    {
        $organization = function_exists('currentOrganization') ? currentOrganization() : null;

        return $organization instanceof Organization ? $organization : null;
    }
}
