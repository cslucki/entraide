<?php

namespace App\Support\Ai;

use App\Ai\Context\DossierRerankOutcome;
use App\Ai\ProviderResolver;
use App\Models\AiConfig;
use App\Models\BlogAiConfig;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Services\Ai\AiRerankSettings;
use App\Services\Ai\DTO\AiConsumptionFilters;
use App\Services\Ai\OrganizationAiEconomicUsage;
use App\Services\Ai\SupervisionProviderResolver;
use App\Services\Dossiers\DossierSemanticSearchGate;
use App\Services\GuestShell\GuestShellPolicyService;
use App\Services\Loops\LoopPluginAvailabilityService;
use App\Support\GuestShell\GuestShellDiagnosis;
use App\Support\GuestShell\GuestShellState;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1929 correctif 1 — la carte des fonctions IA d'UNE Organization, pour
 * la page SuperAdmin « IA par Organization ».
 *
 * Comme `NervousSystemMap`, ce n'est PAS une autorite : chaque etat est
 * DEMANDE a l'autorite qui decide deja (ProviderResolver, AiRerankSettings,
 * GuestShellPolicyService, DossierSemanticSearchGate,
 * LoopPluginAvailabilityService, BlogAiConfig, colonnes de l'Organization,
 * configuration d'environnement). Aucune regle n'est recopiee ici ni dans la
 * vue (une regle recopiee finit par diverger).
 *
 * Lecture seule : aucune ligne creee (`BlogAiConfig::readForOrganization`,
 * `GuestShellPolicyService::state` en `firstOrNew`), aucune instance SDK
 * enregistree (`rerankingUnavailabilityReason`), aucune cle rendue — seulement
 * son existence et sa date.
 *
 * Etat d'une fonction = le PREMIER verrou qui s'applique, dans l'ordre :
 * plateforme ou environnement (valent pour toutes les Organizations), socle
 * de l'Organization, reglage propre a la fonction. Tous les verrous presents
 * sont listes, pas seulement le premier.
 */
final class OrganizationAiFeatureMap
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_OFF_HERE = 'off_here';

    public const STATUS_SOCLE_OFF = 'socle_off';

    /**
     * TASK-1929 correctif 6 : interrupteur du socle ALLUME, mais socle
     * inutilisable (cle absente, provider ou modele manquant, provider
     * refuse). Distinct de « coupe » : il manque un reglage, pas une decision.
     */
    public const STATUS_SOCLE_INCOMPLETE = 'socle_incomplete';

    public const STATUS_PLATFORM = 'platform';

    public const STATUS_ENV = 'env';

    public const KEY_ORGANIZATION = 'org';

    public const KEY_PLATFORM = 'platform';

    /**
     * TASK-1929 correctif 2 : le reglage de ces fonctions se fait SUR la page
     * (un formulaire par reglage, decision Q9) ; la vue choisit le partiel.
     */
    public const FORM_PROFILES = 'profiles';

    public const FORM_BLOG = 'blog';

    public const FORM_SHELL = 'shell';

    public const FORM_GUEST_SHELL = 'guest_shell';

    public const FORM_RERANK = 'rerank';

    /**
     * TASK-1929 correctif 4 : l'interrupteur d'une fonction de `AiFeature`
     * (liste de refus `disabled_ai_features`, lue par `AiFeatureGate`).
     */
    public const FORM_FEATURE = 'feature';

    /** TASK-1929 correctif 5 : la case RAG (`semantic_search_enabled`). */
    public const FORM_SEMANTIC_SEARCH = 'semantic_search';

    /** Plugin de Boucle « Pour / Contre » (config/loop_plugins.php). */
    private const PLUGIN_MULTI_AI = 'multi_ai_assistants';

    public function __construct(
        private readonly ProviderResolver $providers,
        private readonly AiRerankSettings $rerank,
        private readonly GuestShellPolicyService $guestShell,
        private readonly DossierSemanticSearchGate $semanticSearch,
        private readonly LoopPluginAvailabilityService $loopPlugins,
        private readonly OrganizationAiEconomicUsage $usage,
        private readonly SupervisionProviderResolver $supervision,
    ) {}

    /**
     * @return array{socle: array<string, mixed>, groups: list<array<string, mixed>>, platform: list<array<string, mixed>>}
     */
    public function forOrganization(Organization $organization): array
    {
        $socle = $this->socle($organization);
        $blog = BlogAiConfig::readForOrganization((string) $organization->id);
        $clarifyEnv = (bool) config('ai.clarify.enabled', false);
        $chatloopEnv = (bool) config('ai.chatloop.enabled', true);
        $rag = $this->ragState($organization, $socle);

        return [
            'socle' => $socle,
            'groups' => [
                $this->group('profiles', [
                    $this->profileAgent($organization, $socle),
                ]),
                $this->group('writing', [
                    $this->blogFeature('blog_generate', (bool) $blog->generate_enabled, (int) $blog->generate_limit, $socle),
                    $this->blogFeature('blog_correct', (bool) $blog->correct_enabled, (int) $blog->correct_limit, $socle),
                    $this->feature('blog_explorer', self::KEY_PLATFORM, [
                        ...$this->socleLocks($socle, self::KEY_PLATFORM),
                        ...$this->offHere($socle, AiFeature::BLOG_EXPLORER),
                    ], form: self::FORM_FEATURE),
                    $this->feature('request_formulate', self::KEY_ORGANIZATION, [
                        ...$this->envLock('AI_CLARIFY_ENABLED', $clarifyEnv),
                        ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
                        ...$this->offHere($socle, AiFeature::REQUEST_FORMULATE),
                    ], form: self::FORM_FEATURE),
                    $this->offerFormulate($socle),
                ]),
                $this->group('assistant', [
                    $this->clarification($clarifyEnv, $socle),
                    $this->shell($organization, $socle),
                    $this->guestShellFeature($organization, $socle),
                ]),
                $this->group('loops', [
                    $this->feature('loop_ai', self::KEY_ORGANIZATION, [
                        ...$this->envLock('CHATLOOP_AI_ENABLED', $chatloopEnv),
                        ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
                        ...$this->offHere($socle, AiFeature::LOOP_AI),
                    ], form: self::FORM_FEATURE),
                    $this->multiAi($organization, $socle),
                    $this->feature('loop_memory', self::KEY_ORGANIZATION, [
                        ...((bool) config('knowledge.derive_due_scheduled_enabled', false)
                            ? []
                            : [$this->lock(self::STATUS_ENV, __('admin.ai_org_config.reason.memory_env'))]),
                        ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
                        ...$this->offHere($socle, AiFeature::LOOP_MEMORY),
                    ], form: self::FORM_FEATURE),
                ]),
                $this->group('dossiers', [
                    $this->feature('dossier_ask', self::KEY_ORGANIZATION, [
                        ...$this->envLock('CHATLOOP_AI_ENABLED', $chatloopEnv),
                        ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
                        ...$this->offHere($socle, AiFeature::DOSSIER_ASK),
                    ], notes: $rag['active'] ? [] : [__('admin.ai_org_config.note.dossier_ask_without_rag')], form: self::FORM_FEATURE),
                    $rag['item'],
                    $this->rerankFeature($organization, $socle),
                ]),
            ],
            'platform' => $this->platform(),
        ];
    }

    /** @return array<string, mixed> */
    private function socle(Organization $organization): array
    {
        $organizationId = (string) $organization->id;
        /** @var OrganizationAiSetting|null $setting */
        $setting = OrganizationAiSetting::query()->where('organization_id', $organizationId)->first();
        $reason = $this->providers->unavailabilityReason($organizationId);
        $period = AiConsumptionFilters::currentMonth();
        $consumed = $this->usage->summary($organizationId, $period->from, $period->to)['total_known_cost_usd'] ?? null;

        return [
            'configured' => $setting !== null,
            'enabled' => (bool) ($setting?->is_enabled ?? false),
            'provider' => $setting?->provider,
            'model' => $setting?->model,
            // L'existence de la cle et sa date : jamais sa valeur.
            'has_key' => $setting?->hasCredential() ?? false,
            'key_updated_at' => $setting?->api_key_updated_at,
            'credential_mode' => OrganizationAiSetting::effectiveCredentialMode($setting),
            'budget' => $setting?->monthly_budget_usd !== null ? (float) $setting->monthly_budget_usd : null,
            'consumed' => $consumed !== null ? (float) $consumed : null,
            'user_credit_mode' => $setting?->user_credit_mode,
            'user_credit_monthly_uses' => $setting?->user_credit_monthly_uses,
            'available' => $reason === null,
            'reason' => $reason,
            'reason_text' => $reason === null ? null : __('admin.ai_org_config.socle_reason.'.$reason, ['provider' => (string) $setting?->provider]),
            // TASK-1929 correctif 4 : les fonctions coupees ICI, demandees a
            // l'autorite sur la ligne deja chargee.
            'refused_features' => array_values(array_filter(
                AiFeature::ALL,
                static fn (string $feature): bool => ! AiFeatureGate::allowsSetting($setting, $feature),
            )),
        ];
    }

    /**
     * TASK-1929 correctif 4 — la fonction est coupee pour cette Organization
     * (`AiFeatureGate`). Dernier verrou : plateforme, environnement et socle
     * passent avant.
     *
     * @param  array<string, mixed>  $socle
     * @return list<array{status: string, text: string}>
     */
    private function offHere(array $socle, string $feature): array
    {
        return in_array($feature, $socle['refused_features'], true)
            ? [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.feature_off'))]
            : [];
    }

    /**
     * Le socle coupe ou incomplet. Sur cle de l'Organization, l'appel est
     * refuse par `ProviderResolver::resolve()`. Sur cle plateforme, l'appel
     * est refuse quand l'interrupteur est coupe (`OrganizationAiSocle`,
     * TASK-1929 correctif 3, Q7). Interrupteur allume mais socle incomplet
     * (pas de cle, provider refuse) : seul le bouton est masque
     * (`AiSurfaceGate`), l'appel reste permis. La page le dit.
     *
     * @param  array<string, mixed>  $socle
     * @return list<array{status: string, text: string}>
     */
    private function socleLocks(array $socle, string $keyKind): array
    {
        if ($socle['available']) {
            return [];
        }

        $text = $socle['reason_text'];

        if ($keyKind === self::KEY_PLATFORM && $socle['enabled']) {
            $text .= ' '.__('admin.ai_org_config.reason.platform_key_socle_incomplete');
        }

        return [$this->lock($this->socleStatus($socle), $text)];
    }

    /**
     * Le socle bloque : coupe (pas de ligne, interrupteur eteint, comme
     * `OrganizationAiSocle::isOn()`) ou incomplet (interrupteur allume).
     *
     * @param  array<string, mixed>  $socle
     */
    private function socleStatus(array $socle): string
    {
        return $socle['enabled'] ? self::STATUS_SOCLE_INCOMPLETE : self::STATUS_SOCLE_OFF;
    }

    /** @return list<array{status: string, text: string}> */
    private function envLock(string $variable, bool $value): array
    {
        return $value ? [] : [$this->lock(self::STATUS_ENV, __('admin.ai_org_config.reason.env_false', ['variable' => $variable]))];
    }

    /** @param  array<string, mixed>  $socle */
    private function profileAgent(Organization $organization, array $socle): array
    {
        return $this->feature('profile_agent', self::KEY_PLATFORM, [
            ...$this->socleLocks($socle, self::KEY_PLATFORM),
            ...((bool) $organization->ai_profiles_enabled
                ? []
                : [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.profiles_off'))]),
        ], form: self::FORM_PROFILES);
    }

    /** @param  array<string, mixed>  $socle */
    private function blogFeature(string $key, bool $enabled, int $limit, array $socle): array
    {
        return $this->feature($key, self::KEY_PLATFORM, [
            ...$this->socleLocks($socle, self::KEY_PLATFORM),
            ...($enabled ? [] : [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.'.$key.'_off'))]),
        ],
            // Un seul formulaire Blog (decision Q9) : il vit sous « Rediger un
            // article » ; la correction y renvoie.
            setting: $key === 'blog_generate' ? null : $this->setting('#feature-blog_generate', 'blog_form'),
            details: [
                ['label' => __('admin.ai_org_config.detail.limit_per_article'), 'value' => (string) $limit],
            ],
            form: $key === 'blog_generate' ? self::FORM_BLOG : null);
    }

    /** @param  array<string, mixed>  $socle */
    private function offerFormulate(array $socle): array
    {
        $platformProvider = $this->supervision->defaultProvider();

        return $this->feature('offer_formulate', self::KEY_PLATFORM, [
            ...($platformProvider
                ? []
                : [$this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.no_platform_provider'))]),
            ...$this->socleLocks($socle, self::KEY_PLATFORM),
            ...$this->offHere($socle, AiFeature::OFFER_FORMULATE),
        ], form: self::FORM_FEATURE);
    }

    /** @param  array<string, mixed>  $socle */
    private function clarification(bool $clarifyEnv, array $socle): array
    {
        return $this->feature('clarify', self::KEY_ORGANIZATION, [
            ...((bool) AiConfig::get('clarification_enabled')
                ? []
                : [$this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.clarification_platform_off'))]),
            ...$this->envLock('AI_CLARIFY_ENABLED', $clarifyEnv),
            ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
            ...$this->offHere($socle, AiFeature::CLARIFY),
        ], form: self::FORM_FEATURE);
    }

    /** @param  array<string, mixed>  $socle */
    private function shell(Organization $organization, array $socle): array
    {
        $refused = (array) ($organization->ai_shell_disabled_surfaces ?? []);
        $surfaces = [];

        foreach (array_keys(AiShellPageContext::SURFACE_ROUTES) as $surface) {
            $surfaces[] = [
                'key' => $surface,
                'label' => __('admin.ai_shell_surface_'.$surface),
                'on' => ! in_array($surface, $refused, true),
            ];
        }

        return $this->feature('shell', self::KEY_ORGANIZATION, [
            ...$this->envLock('AI_FAB_ENABLED', (bool) config('ai.fab.enabled', true)),
            ...$this->envLock('AI_SHELL_ENABLED', (bool) config('ai.shell.enabled', true)),
            ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
            ...(($organization->ai_shell_enabled ?? true)
                ? []
                : [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.shell_off'))]),
        ], surfaces: $surfaces, form: self::FORM_SHELL);
    }

    /** @param  array<string, mixed>  $socle */
    private function guestShellFeature(Organization $organization, array $socle): array
    {
        // L'autorite rend le PREMIER verdict qui s'applique ; son diagnostic
        // fournit le libelle et la cause (meme texte que l'ecran Shell Welcome).
        $state = $this->guestShell->state($organization);
        $policy = $state->policy;
        $diagnosis = GuestShellDiagnosis::for($state);
        $text = trim($diagnosis['label'].' '.($diagnosis['cause'] ?? ''));

        $status = match (true) {
            $state->isActive() => null,
            $state->status === GuestShellState::NO_CREDENTIAL => $this->socleStatus($socle),
            in_array('platform_ceiling_unset', $state->reasons, true) => self::STATUS_ENV,
            in_array('platform_ceiling_reached', $state->reasons, true),
            in_array('process_budget_reached', $state->reasons, true) => self::STATUS_PLATFORM,
            default => self::STATUS_OFF_HERE,
        };

        return $this->feature('guest_shell', self::KEY_ORGANIZATION, $status === null ? [] : [$this->lock($status, $text)],
            details: [
                ['label' => __('admin.ai_org_config.detail.guest_max_messages'), 'value' => (string) $policy->max_messages],
                ['label' => __('admin.ai_org_config.detail.guest_retention_days'), 'value' => (string) $policy->retention_days],
                ['label' => __('admin.ai_org_config.detail.guest_monthly_budget'), 'value' => '$'.number_format($this->guestShell->effectiveMonthlyBudgetUsd($policy), 2)],
            ],
            form: self::FORM_GUEST_SHELL);
    }

    /** @param  array<string, mixed>  $socle */
    private function multiAi(Organization $organization, array $socle): array
    {
        return $this->feature('multi_ai', self::KEY_ORGANIZATION, [
            ...$this->socleLocks($socle, self::KEY_ORGANIZATION),
            ...($this->loopPlugins->isAvailable(self::PLUGIN_MULTI_AI, $organization)
                ? []
                : [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.multi_ai_off'))]),
        ], setting: $this->setting(route('admin.loop-plugins'), 'loop_plugins'));
    }

    /**
     * @param  array<string, mixed>  $socle
     * @return array{active: bool, item: array<string, mixed>}
     */
    private function ragState(Organization $organization, array $socle): array
    {
        $organizationId = (string) $organization->id;
        $locks = [];

        if (! (bool) config('ai.dossiers.semantic_search.enabled', false)) {
            $locks[] = $this->lock(self::STATUS_ENV, __('admin.ai_org_config.reason.env_false', ['variable' => 'DOSSIER_SEMANTIC_SEARCH_ENABLED']));
        } elseif (! $this->semanticSearch->isEnabledFor($organizationId)) {
            // TASK-1929 correctif 5 : la case de cette page, et non plus la
            // liste de l'environnement, decide (la liste reste lue en
            // transition : la page le signale).
            $locks[] = $this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.rag_off_here'));
        }

        $locks = [...$locks, ...$this->socleLocks($socle, self::KEY_ORGANIZATION)];

        if ($socle['available']) {
            try {
                if (! $this->providers->hasEmbeddingCredential($organizationId)) {
                    $locks[] = $this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.rag_embedding_mismatch', [
                        'provider' => (string) config('ai.default_for_embeddings'),
                    ]));
                }
            } catch (DomainException) {
                $locks[] = $this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.rag_embedding_platform'));
            }
        }

        $stats = DB::table('dossier_chunks')
            ->where('organization_id', $organizationId)
            ->selectRaw('COUNT(DISTINCT blog_post_id) as article_sources')
            ->selectRaw('COUNT(DISTINCT dossier_file_id) as file_sources')
            ->selectRaw('MAX(indexed_at) as last_indexed_at')
            ->first();

        $item = $this->feature('rag', self::KEY_ORGANIZATION, $locks, details: [
            ['label' => __('admin.ai_org_config.detail.rag_articles'), 'value' => (string) (int) ($stats->article_sources ?? 0)],
            ['label' => __('admin.ai_org_config.detail.rag_files'), 'value' => (string) (int) ($stats->file_sources ?? 0)],
            ['label' => __('admin.ai_org_config.detail.rag_last_indexed'), 'value' => $stats?->last_indexed_at !== null ? (string) $stats->last_indexed_at : '—'],
        ], setting: $this->setting(route('organization.admin.ai-knowledge', ['organization' => $organization->slug]), 'knowledge'), form: self::FORM_SEMANTIC_SEARCH);

        return ['active' => $locks === [], 'item' => $item];
    }

    /** @param  array<string, mixed>  $socle */
    private function rerankFeature(Organization $organization, array $socle): array
    {
        $reason = $this->providers->rerankingUnavailabilityReason((string) $organization->id);

        // La porte (`DossierRerankGate`) = verrou plateforme ET autorisation de
        // l'Organization : ses deux composantes nomment laquelle est fermee.
        $locks = match ($reason) {
            null => [],
            DossierRerankOutcome::REASON_GATE_CLOSED => $this->rerank->platformEnabled()
                ? [$this->lock(self::STATUS_OFF_HERE, __('admin.ai_org_config.reason.rerank_off'))]
                : [$this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.rerank_platform_off'))],
            DossierRerankOutcome::REASON_ORGANIZATION_SETTING_MISSING_OR_UNUSABLE => [$this->lock($this->socleStatus($socle), __('admin.ai_org_config.reason.rerank_socle'))],
            DossierRerankOutcome::REASON_NO_CREDENTIAL => [$this->lock($this->socleStatus($socle), __('admin.ai_org_config.reason.rerank_no_credential'))],
            ProviderResolver::RERANK_PLATFORM_CONFIG_MISSING => [$this->lock(self::STATUS_PLATFORM, __('admin.ai_org_config.reason.rerank_config_missing'))],
            default => [$this->lock(self::STATUS_PLATFORM, $reason)],
        };

        return $this->feature('rerank', self::KEY_ORGANIZATION, $locks, form: self::FORM_RERANK);
    }

    /**
     * Les reglages plateforme qui pesent sur cette Organization, en lecture.
     *
     * @return list<array{label: string, key: string, value: string}>
     */
    private function platform(): array
    {
        $flag = static fn (mixed $value): string => $value ? 'true' : 'false';

        return [
            ['label' => __('admin.ai_org_config.platform.default_provider'), 'key' => 'default_provider', 'value' => (string) ($this->supervision->defaultProvider() ?? '—')],
            ['label' => __('admin.ai_org_config.platform.clarification'), 'key' => 'clarification_enabled', 'value' => $flag((bool) AiConfig::get('clarification_enabled'))],
            ['label' => __('admin.ai_org_config.platform.rerank'), 'key' => 'rerank_enabled', 'value' => $flag($this->rerank->platformEnabled())],
            ['label' => __('admin.ai_org_config.platform.fab'), 'key' => 'AI_FAB_ENABLED', 'value' => $flag(config('ai.fab.enabled', true))],
            ['label' => __('admin.ai_org_config.platform.shell'), 'key' => 'AI_SHELL_ENABLED', 'value' => $flag(config('ai.shell.enabled', true))],
            ['label' => __('admin.ai_org_config.platform.clarify'), 'key' => 'AI_CLARIFY_ENABLED', 'value' => $flag(config('ai.clarify.enabled', false))],
            ['label' => __('admin.ai_org_config.platform.chatloop'), 'key' => 'CHATLOOP_AI_ENABLED', 'value' => $flag(config('ai.chatloop.enabled', true))],
            ['label' => __('admin.ai_org_config.platform.semantic_search'), 'key' => 'DOSSIER_SEMANTIC_SEARCH_ENABLED', 'value' => $flag(config('ai.dossiers.semantic_search.enabled', false))],
            ['label' => __('admin.ai_org_config.platform.embeddings'), 'key' => 'AI_EMBEDDING_PROVIDER', 'value' => (string) (config('ai.default_for_embeddings') ?? '—')],
            ['label' => __('admin.ai_org_config.platform.guest_ceiling'), 'key' => 'AI_GUEST_SHELL_PLATFORM_CEILING_USD', 'value' => GuestShellPolicyService::platformCeilingUsd() !== null ? '$'.number_format((float) GuestShellPolicyService::platformCeilingUsd(), 2) : '—'],
            ['label' => __('admin.ai_org_config.platform.derive_scheduled'), 'key' => 'KNOWLEDGE_DERIVE_DUE_SCHEDULED_ENABLED', 'value' => $flag(config('knowledge.derive_due_scheduled_enabled', false))],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function group(string $key, array $items): array
    {
        return [
            'key' => $key,
            'title' => __('admin.ai_org_config.groups.'.$key.'.title'),
            'hint' => __('admin.ai_org_config.groups.'.$key.'.hint'),
            'items' => $items,
        ];
    }

    /**
     * @param  list<array{status: string, text: string}>  $locks
     * @param  list<string>  $notes
     * @param  list<array{label: string, value: string}>  $details
     * @param  list<array{key: string, label: string, on: bool}>  $surfaces
     * @return array<string, mixed>
     */
    private function feature(string $key, string $keyKind, array $locks, ?array $setting = null, array $details = [], array $notes = [], array $surfaces = [], ?string $form = null): array
    {
        return [
            'key' => $key,
            'title' => __('admin.ai_org_config.features.'.$key.'.title'),
            'desc' => __('admin.ai_org_config.features.'.$key.'.desc'),
            'key_kind' => $keyKind,
            'status' => $locks[0]['status'] ?? self::STATUS_ACTIVE,
            'locks' => $locks,
            'notes' => $notes,
            'details' => $details,
            'surfaces' => $surfaces,
            'setting' => $setting,
            'form' => $form,
        ];
    }

    /** @return array{status: string, text: string} */
    private function lock(string $status, string $text): array
    {
        return ['status' => $status, 'text' => $text];
    }

    /** @return array{url: string, label: string} */
    private function setting(string $url, string $label): array
    {
        return ['url' => $url, 'label' => __('admin.ai_org_config.setting.'.$label)];
    }
}
