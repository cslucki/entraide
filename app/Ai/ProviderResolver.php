<?php

namespace App\Ai;

use App\Ai\Context\DossierRerankOutcome;
use App\Models\AiProviderInvocation;
use App\Models\OrganizationAiSetting;
use App\Services\Dossiers\DossierRerankGate;
use DomainException;
use Illuminate\Support\Facades\Context;
use Laravel\Ai\Ai;

/**
 * Resolution du provider et du modele d'une capability (TASK-1207 / IA P3,
 * TASK-1212 / IA P4-lite).
 *
 * Responsabilite UNIQUE : repondre « quel provider, quel modele, et avec quel
 * credential, pour cette capability, dans ce contexte ? ».
 *
 * P4-lite : la reponse vient de l'ORGANIZATION du contexte
 * (`organization_ai_settings`). Une Organization sans configuration,
 * desactivee ou sans credential n'a pas de provider : DomainException,
 * explicite, AVANT tout appel. Il n'existe aucun repli vers la cle plateforme
 * ou l'environnement — un appel facture a la plateforme pour le compte d'un
 * tenant qui n'a rien configure serait pire qu'un appel qui echoue.
 *
 * Ce que le resolver ne fait toujours PAS :
 * - il n'appelle aucun provider ;
 * - il ne route pas, ne benchmarke pas, ne compare pas les couts ;
 * - il ne fait aucun failover ;
 * - il ne contient aucun prompt ;
 * - il n'ecrit le credential nulle part ailleurs que dans la configuration
 *   d'instance SDK du tenant, en memoire, au moment de l'appel.
 */
final class ProviderResolver
{
    /**
     * TASK-1220 : registre `nom d'instance SDK -> source du credential`,
     * porte par le `Context` Laravel de la requete/du job courant.
     *
     * C'est la PREUVE du credential pour le ledger canonique
     * (`ai_provider_invocations`) : seule `registerInstance()` — la primitive
     * qui pose reellement la cle dans la configuration d'instance — ecrit ici.
     * `organization` quand la cle vient de `organization_ai_settings`, `none`
     * quand le driver est keyless (ollama local). Une instance absente du
     * registre (famille nue `openai`, dont la cle vient de la config
     * plateforme) reste `unknown` : on ne DEDUIT jamais `platform` de la
     * config — TASK-1247 : la primitive plateforme existe desormais pour les
     * appels HTTP herites (`declareLegacyPlatformCredential()`), et c'est
     * elle seule qui pose `platform`.
     */
    public const CREDENTIAL_SOURCES_CONTEXT_KEY = 'ai_provider_credential_sources';

    /**
     * Drivers executes localement, qui n'ont legitimement aucune cle d'API.
     */
    private const KEYLESS_DRIVERS = ['ollama'];

    /**
     * Providers offerts aux Organizations : ceux dont l'application porte une
     * configuration SDK (`ai.providers.*`).
     */
    /**
     * TASK-1929 — les causes d'indisponibilite que `unavailabilityReason()`
     * nomme. Socle coupe (`is_enabled` faux) et socle jamais configure restent
     * distincts : le SuperAdmin ne les corrige pas de la meme facon.
     */
    public const UNAVAILABLE_NOT_CONFIGURED = 'not_configured';

    public const UNAVAILABLE_DISABLED = 'disabled';

    public const UNAVAILABLE_PROVIDER_NOT_ALLOWED = 'provider_not_allowed';

    public const UNAVAILABLE_PROVIDER_NOT_CONFIGURED = 'provider_not_configured';

    public const UNAVAILABLE_NO_CREDENTIAL = 'no_credential';

    /** TASK-1929 — rerank autorise, mais la plateforme n'a ni URL ni modele de rerank. */
    public const RERANK_PLATFORM_CONFIG_MISSING = 'platform_config_missing';

    public const ALLOWED_PROVIDERS = ['openrouter', 'openai', 'ollama'];

    public function __construct(private readonly CapabilityRegistry $capabilities) {}

    public function resolve(string $capability, ContexteIa $contexte): ResolvedModel
    {
        // Default deny : une capability inconnue n'a pas de provider.
        $this->capabilities->get($capability);

        if ($contexte->capability !== $capability) {
            throw new DomainException(
                "AI context capability [{$contexte->capability}] does not match requested capability [{$capability}]."
            );
        }

        $config = $this->tenantConfiguration($contexte->organizationId);

        if ($config['failure'] !== null) {
            throw new DomainException($config['failure']);
        }

        $instance = self::instanceName($contexte->organizationId, $config['provider']);

        $this->registerInstance($instance, $config['base'], $config['key']);

        return new ResolvedModel($config['provider'], $config['model'], $instance);
    }

    /**
     * TASK-1685 : l'IA est-elle EFFECTIVEMENT disponible pour cette Organization ?
     *
     * Repond EXACTEMENT a la question « `resolve()` aboutirait-il ? », et
     * s'arrete la : aucun appel, aucun credential pose, aucune instance SDK
     * enregistree. Elle existe pour que les surfaces membre (Shell, FAB,
     * raccourcis IA du ChatLoop) cessent de proposer un geste que le serveur
     * refusera — le defaut constate en recette, ou le Shell s'affichait sur une
     * Organization dont `is_enabled` etait faux.
     *
     * Elle ne porte AUCUNE regle propre : les conditions vivent dans
     * `tenantConfiguration()`, le meme code que `resolve()` consulte. Ecrire ici
     * une seconde liste de predicats, meme fidele au depart, aurait fini par
     * diverger de la garde qui refuse reellement — et une surface visible dont
     * la garde dit l'inverse est precisement le defaut qu'on corrige.
     *
     * ## Ce que cette methode ne mesure PAS
     *
     * La SANTE du fournisseur. Le resolveur ne contacte aucun provider, ne
     * benchmarke rien et ne fait aucun failover (voir le docblock de classe) :
     * il lit de la CONFIGURATION. Une panne OpenRouter, un 429, un timeout ou
     * un budget consomme ne rendent donc jamais `false` ici. « Indisponible
     * aujourd'hui » et « pas configure » restent deux choses distinctes, et
     * seule la seconde ferme la surface : masquer le Shell a chaque hoquet du
     * fournisseur serait une regression, pas une garde.
     *
     * Le credit utilisateur et le budget d'Organization ne sont pas lus non
     * plus — ils ont leur propre autorite (`AiEconomicGuard`), qui refuse en
     * nommant son motif.
     */
    public function isAvailableFor(string $organizationId): bool
    {
        return $this->tenantConfiguration($organizationId)['failure'] === null;
    }

    /**
     * TASK-1929 — la RAISON pour laquelle `isAvailableFor()` rend `false`, en
     * code stable (constantes `UNAVAILABLE_*`), ou null quand l'Organization a
     * un provider. Meme `tenantConfiguration()`, donc meme liste de conditions
     * que `resolve()` : la page SuperAdmin « IA par Organization » NOMME la
     * cause sans recopier une seule regle (une seconde autorite divergerait).
     */
    public function unavailabilityReason(string $organizationId): ?string
    {
        return $this->tenantConfiguration($organizationId)['reason'];
    }

    /**
     * La configuration IA EFFECTIVE d'une Organization — ou la RAISON du refus.
     *
     * TASK-1685 : extrait tel quel du corps de `resolve()`, sans qu'un predicat
     * change d'un mot, pour que `resolve()` (qui refuse) et `isAvailableFor()`
     * (qui decide d'une visibilite) lisent la MEME liste de conditions. Le
     * contrat T1212 est conserve : une Organization sans configuration,
     * desactivee, dont le provider n'est pas offert aux Organizations, ou sans
     * credential alors que son driver en exige un, n'a pas de provider.
     *
     * `failure` non nul = le message de la DomainException que `resolve()` leve.
     * `key` vaut null pour un driver keyless (ollama local) : c'est une absence
     * LEGITIME, pas un refus.
     *
     * `reason` (TASK-1929) : le meme refus en code stable (`UNAVAILABLE_*`),
     * lu par `unavailabilityReason()`. Il ne change aucun predicat.
     *
     * @return array{failure: string, reason: string, provider: null, model: null, base: null, key: null}|array{failure: null, reason: null, provider: string, model: string, base: array<string, mixed>, key: ?string}
     */
    private function tenantConfiguration(string $organizationId): array
    {
        $refuse = static fn (string $message, string $reason): array => [
            'failure' => $message,
            'reason' => $reason,
            'provider' => null,
            'model' => null,
            'base' => null,
            'key' => null,
        ];

        $setting = OrganizationAiSetting::query()
            ->where('organization_id', $organizationId)
            ->first();

        if ($setting === null || ! $setting->isUsable()) {
            return $refuse(
                "AI is not configured for Organization [{$organizationId}]: no enabled provider/model.",
                $setting !== null && ! $setting->is_enabled ? self::UNAVAILABLE_DISABLED : self::UNAVAILABLE_NOT_CONFIGURED,
            );
        }

        $provider = trim((string) $setting->provider);
        $model = trim((string) $setting->model);

        if (! in_array($provider, self::ALLOWED_PROVIDERS, true)) {
            return $refuse("AI provider [{$provider}] is not available to Organizations.", self::UNAVAILABLE_PROVIDER_NOT_ALLOWED);
        }

        $base = config('ai.providers.'.$provider);

        if (! is_array($base) || $base === []) {
            return $refuse("AI provider [{$provider}] has no [ai.providers.{$provider}] configuration.", self::UNAVAILABLE_PROVIDER_NOT_CONFIGURED);
        }

        $driver = is_string($base['driver'] ?? null) ? trim($base['driver']) : '';

        if ($driver === '') {
            return $refuse("AI provider [{$provider}] has no driver configured.", self::UNAVAILABLE_PROVIDER_NOT_CONFIGURED);
        }

        if (in_array($driver, self::KEYLESS_DRIVERS, true)) {
            return ['failure' => null, 'reason' => null, 'provider' => $provider, 'model' => $model, 'base' => $base, 'key' => null];
        }

        $key = trim((string) $setting->api_key);

        if ($key === '') {
            return $refuse("AI provider [{$provider}] has no credential configured for Organization [{$organizationId}].", self::UNAVAILABLE_NO_CREDENTIAL);
        }

        return ['failure' => null, 'reason' => null, 'provider' => $provider, 'model' => $model, 'base' => $base, 'key' => $key];
    }

    /**
     * TASK-1214 : instance SDK d'embedding pour l'INGESTION d'une Organization.
     *
     * La famille/modele d'embedding est l'identite de l'index (partagee par
     * l'ingestion et la requete via `ai.default_for_embeddings`) : on ne la
     * derive PAS du provider de chat du tenant. Seul le CREDENTIAL devient
     * celui de l'Organization.
     *
     * Retourne le nom d'instance a passer a `DossierChunkEmbeddingService::embed`
     * quand l'Organization peut produire des embeddings, ou `null` quand elle ne
     * le peut pas — auquel cas l'appelant ne doit PLUS jamais retomber sur la
     * cle plateforme (doctrine P4 : aucun fallback silencieux). Un `null`
     * signifie « pas d'embedding tenant disponible », jamais « utilise la
     * plateforme ».
     *
     * `null` est renvoye quand : aucune configuration IA utilisable ; le
     * provider du tenant n'appartient pas a la famille d'embedding de l'index
     * (une cle d'une autre famille ne peut pas signer cet index) ; ou aucun
     * credential alors que le driver en exige un. Une erreur de configuration
     * plateforme (famille d'embedding sans `ai.providers.*`) reste une
     * DomainException : c'est un defaut d'exploitation, pas une Organization.
     */
    public function resolveEmbeddingInstance(string $organizationId): ?string
    {
        [$family, $base, $driver] = $this->embeddingFamilyConfig();

        $instance = self::instanceName($organizationId, $family);

        // Driver local sans cle (ollama) : aucune configuration tenant requise.
        if (in_array($driver, self::KEYLESS_DRIVERS, true)) {
            $this->registerInstance($instance, $base, null);

            return $instance;
        }

        $key = $this->tenantEmbeddingKey($organizationId, $family);

        if ($key === null) {
            return null;
        }

        $this->registerInstance($instance, $base, $key);

        return $instance;
    }

    /**
     * TASK-1560 : instance SDK de RERANK d'une Organization, ou `null`.
     *
     * Meme doctrine que `resolveEmbeddingInstance()`, et pour la meme raison :
     * `null` signifie « cette Organization n'a pas de credential capable de
     * reranker », JAMAIS « prends la cle plateforme ». Un tenant sans cle ne
     * finance pas d'appel, et le chemin documentaire retombe sur l'ordre dense
     * existant.
     *
     * Le rerank passe par la gateway Cohere de `laravel/ai`, dont l'URL est
     * configurable, pointee sur OpenRouter : la cle du tenant est une cle
     * OpenRouter, le modele (`cohere/rerank-v3.5`) est celui que le Bench a
     * valide. C'est pourquoi la famille exigee est `openrouter` et aucune
     * autre — une cle OpenAI ou un Ollama local ne sait pas reranker, et on ne
     * comble pas l'ecart en silence.
     *
     * L'instance porte un nom DISTINCT (`org:{id}:rerank`) de l'instance de
     * generation : meme credential, mais driver et URL differents, et deux
     * configurations d'instance ne peuvent pas cohabiter sous un meme nom.
     */
    /**
     * TASK-1565 : `$reason` rend NOMMEE la cause d'un `null`.
     *
     * Ces quatre branches rendaient toutes le meme `null`, et la trace ne
     * pouvait donc pas distinguer un pilote eteint d'un tenant sans cle. Le
     * parametre est optionnel et passe par reference : aucun appelant existant
     * ne change, et surtout la DECISION reste prise ici, une seule fois. La
     * recopier ailleurs pour la nommer aurait cree une seconde autorite, qui
     * aurait diverge au premier correctif applique d'un seul cote.
     */
    public function resolveRerankingInstance(string $organizationId, ?string &$reason = null): ?string
    {
        ['reason' => $reason, 'key' => $key] = $this->rerankingCredential($organizationId);

        if ($reason !== null) {
            return null;
        }

        [$url, $model] = $this->rerankingEndpoint();

        if ($url === '' || $model === '') {
            throw new DomainException('AI reranking is enabled but has no [ai.knowledge.rerank.url] / [ai.knowledge.rerank.model] configuration.');
        }

        $instance = self::instanceName($organizationId, 'rerank');

        $this->registerInstance($instance, [
            'driver' => 'cohere',
            'url' => $url,
            'models' => ['reranking' => ['default' => $model]],
        ], $key);

        return $instance;
    }

    /**
     * TASK-1929 — le MEME verdict que `resolveRerankingInstance()`, en lecture
     * pure : aucune instance SDK enregistree, aucune configuration d'execution
     * touchee, aucune exception. Rend la raison `DossierRerankOutcome::REASON_*`
     * du refus, `RERANK_PLATFORM_CONFIG_MISSING` quand seule la configuration
     * plateforme (URL, modele) manque, ou null quand cette Organization
     * rerankerait. Pour un ecran, jamais pour un appel.
     */
    public function rerankingUnavailabilityReason(string $organizationId): ?string
    {
        $reason = $this->rerankingCredential($organizationId)['reason'];

        if ($reason !== null) {
            return $reason;
        }

        [$url, $model] = $this->rerankingEndpoint();

        return $url === '' || $model === '' ? self::RERANK_PLATFORM_CONFIG_MISSING : null;
    }

    /**
     * TASK-1929 — les quatre conditions du rerank, extraites telles quelles de
     * `resolveRerankingInstance()` pour que la resolution et la lecture pure
     * consultent la MEME liste (T1565 : une seule decision).
     *
     * @return array{reason: string, key: null}|array{reason: null, key: string}
     */
    private function rerankingCredential(string $organizationId): array
    {
        // TASK-1562 : ce n'est plus l'environnement qui decide seul, c'est la
        // porte — drapeau maitre PUIS allowlist par Organization. Le defaut
        // reste ferme : sans allowlist, personne ne reranke.
        if (! app(DossierRerankGate::class)->isEnabledFor($organizationId)) {
            return ['reason' => DossierRerankOutcome::REASON_GATE_CLOSED, 'key' => null];
        }

        $setting = OrganizationAiSetting::query()
            ->where('organization_id', $organizationId)
            ->first();

        if ($setting === null || ! $setting->isUsable()) {
            return ['reason' => DossierRerankOutcome::REASON_ORGANIZATION_SETTING_MISSING_OR_UNUSABLE, 'key' => null];
        }

        // Seule la famille OpenRouter route un rerank Cohere avec la cle du
        // tenant. Aucun repli plateforme, aucune substitution de famille.
        if (trim((string) $setting->provider) !== 'openrouter') {
            return ['reason' => DossierRerankOutcome::REASON_NO_CREDENTIAL, 'key' => null];
        }

        $key = trim((string) $setting->api_key);

        if ($key === '') {
            return ['reason' => DossierRerankOutcome::REASON_NO_CREDENTIAL, 'key' => null];
        }

        return ['reason' => null, 'key' => $key];
    }

    /** @return array{0: string, 1: string} URL et modele de rerank de la plateforme (chaines vides si absents). */
    private function rerankingEndpoint(): array
    {
        return [
            trim((string) config('ai.knowledge.rerank.url', '')),
            trim((string) config('ai.knowledge.rerank.model', '')),
        ];
    }

    /**
     * TASK-1226 : la MEME decision que `resolveEmbeddingInstance()` — cette
     * Organization peut-elle produire des embeddings pour l'index courant ? —
     * mais en lecture pure : aucune instance SDK enregistree, aucun credential
     * copie dans la configuration d'execution. C'est la forme a utiliser depuis
     * un ecran ou un poll qui n'a besoin que du VERDICT, jamais de l'instance.
     * Meme exceptions plateforme (DomainException) que la resolution.
     */
    public function hasEmbeddingCredential(string $organizationId): bool
    {
        [$family, , $driver] = $this->embeddingFamilyConfig();

        if (in_array($driver, self::KEYLESS_DRIVERS, true)) {
            return true;
        }

        return $this->tenantEmbeddingKey($organizationId, $family) !== null;
    }

    /**
     * La famille d'embedding de l'index et sa configuration plateforme, ou une
     * DomainException si la plateforme est mal configuree — un defaut
     * d'exploitation, jamais imputable a une Organization.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: string} [famille, config de base, driver]
     */
    private function embeddingFamilyConfig(): array
    {
        $family = trim((string) config('ai.default_for_embeddings', 'openai'));

        if ($family === '') {
            throw new DomainException('No embedding provider family is configured (ai.default_for_embeddings).');
        }

        $base = config('ai.providers.'.$family);

        if (! is_array($base) || $base === []) {
            throw new DomainException("Embedding provider family [{$family}] has no [ai.providers.{$family}] configuration.");
        }

        $driver = is_string($base['driver'] ?? null) ? trim($base['driver']) : '';

        if ($driver === '') {
            throw new DomainException("Embedding provider family [{$family}] has no driver configured.");
        }

        return [$family, $base, $driver];
    }

    /**
     * Le credential de l'Organization capable de signer l'index, ou null :
     * pas de configuration IA utilisable, famille du tenant differente de la
     * famille de l'index (une cle d'une autre famille ne peut pas signer cet
     * index), ou cle vide. Aucun repli plateforme, jamais.
     */
    private function tenantEmbeddingKey(string $organizationId, string $family): ?string
    {
        $setting = OrganizationAiSetting::query()
            ->where('organization_id', $organizationId)
            ->first();

        // Pas de configuration IA utilisable = pas de nouvel embedding. Aucun
        // repli plateforme.
        if ($setting === null || ! $setting->isUsable()) {
            return null;
        }

        // La cle du tenant vaut pour SA famille. Si sa famille ne coincide pas
        // avec celle de l'index, elle ne peut pas signer cet index — et on ne
        // bascule pas sur la plateforme pour combler l'ecart.
        if (trim((string) $setting->provider) !== $family) {
            return null;
        }

        $key = trim((string) $setting->api_key);

        return $key === '' ? null : $key;
    }

    /**
     * Nom de l'instance SDK d'un tenant : deterministe, sans secret dedans.
     */
    public static function instanceName(string $organizationId, string $provider): string
    {
        return 'org:'.$organizationId.':'.$provider;
    }

    /**
     * L'instance SDK du tenant = configuration de base du provider (driver,
     * URL, modeles) avec LE credential de l'Organization a la place de celui
     * de l'environnement. `forgetInstance` d'abord : un worker longue duree ne
     * doit jamais reutiliser une instance construite avec une ancienne cle.
     *
     * @param  array<string, mixed>  $base
     */
    private function registerInstance(string $instance, array $base, ?string $key): void
    {
        $config = $base;
        unset($config['key']);

        if ($key !== null) {
            $config['key'] = $key;
        }

        config()->set('ai.providers.'.$instance, $config);
        Ai::forgetInstance($instance);

        // TASK-1220 : la preuve du credential, posee au seul endroit qui sait.
        // Les cles de CE resolver viennent exclusivement de
        // `organization_ai_settings` ; un driver keyless n'en a aucune.
        $sources = Context::get(self::CREDENTIAL_SOURCES_CONTEXT_KEY, []);
        $sources[$instance] = $key !== null
            ? AiProviderInvocation::CREDENTIAL_ORGANIZATION
            : AiProviderInvocation::CREDENTIAL_NONE;
        Context::add(self::CREDENTIAL_SOURCES_CONTEXT_KEY, $sources);
    }

    /**
     * TASK-1247 : preuve du credential PLATEFORME d'un appel HTTP herite
     * (BlogAiService), hors SDK. C'est la « primitive plateforme » annoncee
     * par TASK-1220 : elle se DECLARE elle-meme, au seul endroit qui lit
     * reellement la cle depuis la configuration plateforme
     * (`config('ai.openai'|'ai.openrouter')`), juste avant l'appel — jamais
     * deduite d'un nom de provider ou d'une absence de configuration tenant.
     *
     * Aucune configuration SDK n'est touchee : le nom retourne
     * (`legacy:platform:{provider}`) n'est qu'une cle du registre de preuve,
     * a passer comme `instance` du `ResolvedModel` du ledger. `none` pour un
     * driver local sans cle (ollama), comme pour les instances tenant.
     */
    public static function declareLegacyPlatformCredential(string $provider, bool $keyless = false): string
    {
        $instance = 'legacy:platform:'.trim($provider);

        $sources = Context::get(self::CREDENTIAL_SOURCES_CONTEXT_KEY, []);
        $sources = is_array($sources) ? $sources : [];
        $sources[$instance] = $keyless
            ? AiProviderInvocation::CREDENTIAL_NONE
            : AiProviderInvocation::CREDENTIAL_PLATFORM;
        Context::add(self::CREDENTIAL_SOURCES_CONTEXT_KEY, $sources);

        return $instance;
    }

    /**
     * Source PROUVEE du credential d'une instance SDK, pour le ledger
     * canonique. `unknown` pour toute instance que ce resolver n'a pas
     * enregistree pendant la requete/le job courant.
     */
    public static function credentialSourceFor(?string $instance): string
    {
        if ($instance === null || $instance === '') {
            return AiProviderInvocation::CREDENTIAL_UNKNOWN;
        }

        $sources = Context::get(self::CREDENTIAL_SOURCES_CONTEXT_KEY, []);
        $source = is_array($sources) ? ($sources[$instance] ?? null) : null;

        return is_string($source) ? $source : AiProviderInvocation::CREDENTIAL_UNKNOWN;
    }
}
