<?php

namespace App\Actions\Ai;

use App\Ai\ProviderResolver;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use Illuminate\Validation\Rule;

/**
 * TASK-1929 correctif 2 — LA logique d'ecriture du socle IA d'une Organization
 * (provider, modele, cle, budget, interrupteur) et du mode de gestion de la
 * cle. Extraite telle quelle de `OrgAdminController::updateAi()` et
 * `updateAiCredentialMode()` (TASK-1212 / TASK-1306), pour deux appelants :
 *
 * - la page SuperAdmin « IA par Organization » ecrit le socle et le mode
 *   (`saveSocle`, `saveCredentialMode`) ;
 * - l'ecran IA de l'Organization n'ecrit plus que SA PROPRE cle, et seulement
 *   en mode `organization_managed` (`saveKey`, decision Q3 revisee).
 *
 * Les gardes d'acces restent aux controleurs ; cette action ne decide que de
 * la facon d'ecrire. La cle est ecrite-seule : vide = conserver, case cochee =
 * effacer, jamais relue.
 */
final class SaveOrganizationAiSocle
{
    /** @return array<string, mixed> */
    public static function socleRules(): array
    {
        return [
            'provider' => ['required', Rule::in(ProviderResolver::ALLOWED_PROVIDERS)],
            'model' => ['required', 'string', 'max:150'],
            'monthly_budget_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'is_enabled' => ['nullable', 'boolean'],
            ...self::keyRules(),
        ];
    }

    /** @return array<string, mixed> */
    public static function keyRules(): array
    {
        return [
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function credentialModeRules(): array
    {
        return [
            'credential_management_mode' => ['required', Rule::in(OrganizationAiSetting::CREDENTIAL_MODES)],
        ];
    }

    /** Le modele propose quand l'Organization n'en a aucun. */
    public static function defaultModel(): string
    {
        return (string) (config('ai.default_model') ?: config('ai.openrouter.model', 'openai/gpt-4o-mini'));
    }

    /** @param  array<string, mixed>  $data  donnees validees par `socleRules()` */
    public function saveSocle(Organization $organization, array $data): OrganizationAiSetting
    {
        $setting = OrganizationAiSetting::query()->firstOrNew(['organization_id' => $organization->id]);
        $setting->provider = $data['provider'];
        $setting->model = trim($data['model']);
        $budget = $data['monthly_budget_usd'] ?? null;
        $setting->monthly_budget_usd = $budget !== null && $budget !== '' ? (float) $budget : null;
        $setting->is_enabled = filter_var($data['is_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->applyKey($setting, $data);
        $setting->save();

        return $setting;
    }

    /**
     * La cle seule. La ligne existe toujours en `organization_managed` (le
     * mode y est stocke) ; a defaut, elle est creee comme par le mode de cle.
     *
     * @param  array<string, mixed>  $data  donnees validees par `keyRules()`
     */
    public function saveKey(Organization $organization, array $data): OrganizationAiSetting
    {
        $setting = OrganizationAiSetting::query()->where('organization_id', $organization->id)->first()
            ?? $this->newSetting($organization);

        $this->applyKey($setting, $data);
        $setting->save();

        return $setting;
    }

    public function saveCredentialMode(Organization $organization, string $mode): OrganizationAiSetting
    {
        $setting = OrganizationAiSetting::query()->where('organization_id', $organization->id)->first()
            ?? $this->newSetting($organization);

        $setting->credential_management_mode = $mode;
        $setting->save();

        return $setting;
    }

    /** @param  array<string, mixed>  $data */
    private function applyKey(OrganizationAiSetting $setting, array $data): void
    {
        if (filter_var($data['clear_api_key'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $setting->api_key = null;
            $setting->api_key_updated_at = null;
        } elseif (trim((string) ($data['api_key'] ?? '')) !== '') {
            $setting->api_key = trim($data['api_key']);
            $setting->api_key_updated_at = now();
        }
    }

    /**
     * Valeurs provider/modele de repli (colonnes NOT NULL) ; `is_enabled`
     * reste faux tant qu'aucun socle n'est pose (TASK-1306).
     */
    private function newSetting(Organization $organization): OrganizationAiSetting
    {
        return new OrganizationAiSetting([
            'organization_id' => $organization->id,
            'provider' => 'openrouter',
            'model' => self::defaultModel(),
            'is_enabled' => false,
        ]);
    }
}
