{{-- TASK-1929 — « IA par Organization ».
     Correctif 1 : tout etat vient de `OrganizationAiFeatureMap`, qui interroge
     les autorites existantes : cette vue ne decide RIEN, elle affiche. Aucune
     cle : seulement son existence et sa date.
     Correctif 2 : chaque reglage SuperAdmin de l'Organization se modifie ici,
     sous sa ligne (`_feature-form`), un seul formulaire par reglage.
     Les crochets `data-ai-org-config-*` servent aux tests et a la recette. --}}
@php
    $socle = $map['socle'];
    $_statusClasses = [
        'active' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300',
        'off_here' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
        'socle_off' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        'socle_incomplete' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        'platform' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
        'env' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300',
    ];
    $_features = collect($map['groups'])->flatMap(fn ($g) => $g['items']);
    $_money = fn (?float $v) => $v === null ? __('admin.ai_org_config.socle.none') : '$'.number_format($v, 2);
    $_creditMode = $socle['user_credit_mode'] ?? 'platform';
@endphp
<x-admin-layout :title="__('admin.ai_org_config.title').' — '.$organization->name">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.subtitle') }}</p>
            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">{{ __('admin.ai_org_config.edit_notice') }}</p>
        </div>
        <label class="flex flex-col gap-1 text-xs font-medium text-gray-500 dark:text-gray-400">
            {{ __('admin.ai_org_config.organization_label') }}
            <select x-data @change="window.location = $event.target.value" data-ai-org-config-selector
                    class="rounded-lg border-gray-300 py-1.5 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                @foreach($organizations as $_org)
                    <option value="{{ route('admin.ai-config-organisation', $_org) }}" @selected($_org->id === $organization->id)>{{ $_org->name }} — {{ $_org->slug }}</option>
                @endforeach
            </select>
        </label>
    </div>

    {{-- Le succes et l'erreur d'un enregistrement sont affiches par le
         gabarit admin. Restent les erreurs de validation : le retour se fait
         en haut de la page, d'ou une liste ici. --}}
    @if($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/40 dark:text-red-200" role="alert" data-ai-org-config-errors>
            <ul class="list-inside list-disc">
                @foreach($errors->all() as $_error)<li>{{ $_error }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Socle IA de l'Organization --}}
    <section id="socle" class="mb-6 scroll-mt-24 rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800"
             data-ai-org-config-socle data-ai-org-config-socle-available="{{ $socle['available'] ? '1' : '0' }}">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('admin.ai_org_config.socle.title') }}</h2>
            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $socle['available'] ? $_statusClasses['active'] : $_statusClasses['socle_off'] }}">
                {{ $socle['available'] ? __('admin.ai_org_config.socle.available') : __('admin.ai_org_config.socle.unavailable') }}
            </span>
        </div>
        <p class="mt-1 max-w-2xl text-sm text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.lead') }}</p>

        @if($socle['reason_text'])
            <p class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300" data-ai-org-config-socle-reason="{{ $socle['reason'] }}">{{ $socle['reason_text'] }}</p>
        @endif

        <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.state') }}</dt>
                <dd class="font-medium text-gray-900 dark:text-gray-100" data-ai-org-config-socle-enabled="{{ $socle['enabled'] ? '1' : '0' }}">{{ $socle['enabled'] ? __('admin.ai_org_config.socle.enabled') : __('admin.ai_org_config.socle.disabled') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.provider') }}</dt>
                <dd class="font-mono text-gray-900 dark:text-gray-100">{{ $socle['provider'] ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.model') }}</dt>
                <dd class="break-all font-mono text-gray-900 dark:text-gray-100">{{ $socle['model'] ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.key') }}</dt>
                <dd class="text-gray-900 dark:text-gray-100" data-ai-org-config-socle-key="{{ $socle['has_key'] ? 'present' : 'absent' }}">
                    @if($socle['has_key'])
                        {{ $socle['key_updated_at'] ? __('admin.ai_org_config.socle.key_present_since', ['date' => $socle['key_updated_at']->isoFormat('LL')]) : __('admin.ai_org_config.socle.key_present') }}
                    @elseif($socle['available'])
                        {{ __('admin.ai_org_config.socle.key_not_required') }}
                    @else
                        {{ __('admin.ai_org_config.socle.key_absent') }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.credential_mode') }}</dt>
                <dd class="text-gray-900 dark:text-gray-100">{{ __('admin.ai_org_config.socle.credential_mode_'.$socle['credential_mode']) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.budget') }}</dt>
                <dd class="font-mono text-gray-900 dark:text-gray-100">{{ $_money($socle['budget']) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.consumed') }}</dt>
                <dd class="font-mono text-gray-900 dark:text-gray-100">{{ $socle['consumed'] === null ? '—' : '$'.number_format($socle['consumed'], 2) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.socle.user_credit') }} <span class="text-gray-400 dark:text-gray-500">({{ __('admin.ai_org_config.socle.user_credit_hint') }})</span></dt>
                <dd class="text-gray-900 dark:text-gray-100">{{ __('admin.ai_org_config.socle.user_credit_'.$_creditMode, ['count' => (int) $socle['user_credit_monthly_uses']]) }}</dd>
            </div>
        </dl>

        <div class="mt-4 flex flex-wrap gap-x-4 gap-y-1 border-t border-gray-100 pt-3 text-sm dark:border-gray-700">
            <a href="{{ route('organization.admin.ai', ['organization' => $organization->slug]) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.ai_org_config.socle.link_org_ai') }}</a>
            <a href="{{ route('organization.admin.ai-consumption', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.ai_org_config.socle.link_consumption') }}</a>
            <a href="{{ route('organization.admin.ai-map', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.ai_org_config.socle.link_map') }}</a>
        </div>

        {{-- Le socle s'ecrit par `SaveOrganizationAiSocle` (logique extraite
             d'OrgAdminController) ; la cle est ecrite-seule, jamais relue. --}}
        <details class="group mt-4 rounded-lg border border-gray-200 dark:border-gray-700" data-ai-org-config-edit="socle" @if($errors->hasAny(['provider', 'model', 'api_key', 'monthly_budget_usd', 'credential_management_mode'])) open @endif>
            <summary class="flex cursor-pointer select-none list-none items-center gap-2 px-4 py-2.5 text-sm font-medium text-indigo-600 dark:text-indigo-400 [&::-webkit-details-marker]:hidden">
                <svg class="h-3.5 w-3.5 shrink-0 transition group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                {{ __('admin.ai_org_config.edit_socle') }}
            </summary>
            <div class="space-y-6 border-t border-gray-200 p-4 dark:border-gray-700">
                @include('admin.org._ai-credential-mode-form', ['organization' => $organization, 'credentialMode' => $socle['credential_mode']])
                @include('admin.org._ai-credential-form', [
                    'organization' => $organization,
                    'setting' => $forms['setting'],
                    'providers' => $forms['providers'],
                    'defaultModel' => $forms['defaultModel'],
                    'hasKey' => $socle['has_key'],
                    'action' => route('admin.ai-config-organisation.socle', $organization),
                ])
            </div>
        </details>
    </section>

    {{-- Resume : combien de fonctions sont actives, et la legende des etats. --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm" data-ai-org-config-summary>
        <span class="mr-2 font-semibold text-gray-900 dark:text-gray-100">{{ __('admin.ai_org_config.active_count', ['active' => $_features->where('status', 'active')->count(), 'total' => $_features->count()]) }}</span>
        @foreach($_statusClasses as $_status => $_classes)
            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $_classes }}">{{ __('admin.ai_org_config.status.'.$_status) }}</span>
        @endforeach
    </div>

    @foreach($map['groups'] as $_group)
        <section class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800" data-ai-org-config-group="{{ $_group['key'] }}">
            <header class="border-b border-gray-100 px-6 py-3 dark:border-gray-700">
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ $_group['title'] }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $_group['hint'] }}</p>
            </header>
            <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($_group['items'] as $_item)
                    <li id="feature-{{ $_item['key'] }}" class="scroll-mt-24 px-6 py-4" data-ai-org-config-feature="{{ $_item['key'] }}" data-ai-org-config-status="{{ $_item['status'] }}">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 max-w-2xl">
                                <h3 class="font-medium text-gray-900 dark:text-gray-100">{{ $_item['title'] }}</h3>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $_item['desc'] }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center rounded-full border border-gray-200 px-2 py-0.5 text-xs text-gray-600 dark:border-gray-600 dark:text-gray-300" data-ai-org-config-key-kind="{{ $_item['key_kind'] }}">{{ __('admin.ai_org_config.key_kind.'.$_item['key_kind']) }}</span>
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $_statusClasses[$_item['status']] }}">{{ __('admin.ai_org_config.status.'.$_item['status']) }}</span>
                            </div>
                        </div>

                        @if($_item['locks'] !== [])
                            <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-gray-300">
                                @foreach($_item['locks'] as $_lock)
                                    <li class="flex items-start gap-2" data-ai-org-config-lock="{{ $_lock['status'] }}">
                                        <span class="mt-0.5 inline-flex shrink-0 items-center rounded-full px-1.5 text-xs font-medium {{ $_statusClasses[$_lock['status']] }}">{{ __('admin.ai_org_config.status.'.$_lock['status']) }}</span>
                                        <span>{{ $_lock['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @foreach($_item['notes'] as $_note)
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400" data-ai-org-config-note>{{ $_note }}</p>
                        @endforeach

                        @if($_item['details'] !== [])
                            <dl class="mt-2 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                                @foreach($_item['details'] as $_detail)
                                    <div class="flex gap-1.5">
                                        <dt class="text-gray-500 dark:text-gray-400">{{ $_detail['label'] }} :</dt>
                                        <dd class="font-medium text-gray-900 dark:text-gray-100">{{ $_detail['value'] }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif

                        @if($_item['surfaces'] !== [])
                            <div class="mt-2">
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.surfaces') }}</p>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach($_item['surfaces'] as $_surface)
                                        <span @class([
                                            'inline-flex items-center rounded-full px-2 py-0.5 text-xs',
                                            'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300' => $_surface['on'],
                                            'bg-gray-100 text-gray-400 line-through dark:bg-gray-700 dark:text-gray-500' => ! $_surface['on'],
                                        ]) data-ai-org-config-surface="{{ $_surface['key'] }}" data-ai-org-config-surface-on="{{ $_surface['on'] ? '1' : '0' }}">{{ $_surface['label'] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        @if($_item['form'] === \App\Support\Ai\OrganizationAiFeatureMap::FORM_GUEST_SHELL)
                            {{-- Le partiel Shell Welcome est deja repliable. --}}
                            <div class="mt-3" data-ai-org-config-edit="{{ $_item['key'] }}">
                                @include('admin.ai-config-organisation._feature-form', ['form' => $_item['form'], 'featureKey' => $_item['key']])
                            </div>
                        @elseif($_item['form'])
                            <details class="group mt-3 rounded-lg border border-gray-200 dark:border-gray-700" data-ai-org-config-edit="{{ $_item['key'] }}">
                                <summary class="flex cursor-pointer select-none list-none items-center gap-2 px-4 py-2 text-sm font-medium text-indigo-600 dark:text-indigo-400 [&::-webkit-details-marker]:hidden">
                                    <svg class="h-3.5 w-3.5 shrink-0 transition group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                                    {{ __('admin.ai_org_config.edit') }}
                                </summary>
                                <div class="border-t border-gray-200 p-4 dark:border-gray-700">
                                    @include('admin.ai-config-organisation._feature-form', ['form' => $_item['form'], 'featureKey' => $_item['key']])
                                </div>
                            </details>
                        @else
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                                @if($_item['setting'])
                                    {{ __('admin.ai_org_config.setting_prefix') }}
                                    <a href="{{ $_item['setting']['url'] }}" class="text-indigo-600 hover:underline dark:text-indigo-400" data-ai-org-config-setting-link>{{ $_item['setting']['label'] }}</a>
                                @else
                                    {{ __('admin.ai_org_config.no_setting') }}
                                @endif
                            </p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    {{-- Reglages plateforme, en lecture. --}}
    <section class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800" data-ai-org-config-platform-settings>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold text-gray-900 dark:text-gray-100">{{ __('admin.ai_org_config.platform_title') }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.platform_lead') }}</p>
            </div>
            <a href="{{ route('admin.ai-config') }}" class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.ai_org_config.platform_link') }}</a>
        </div>
        <table class="mt-4 w-full text-sm">
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($map['platform'] as $_global)
                    <tr data-ai-org-config-platform="{{ $_global['key'] }}">
                        <td class="py-2 pr-4 text-gray-700 dark:text-gray-300">{{ $_global['label'] }}</td>
                        <td class="py-2 pr-4 font-mono text-xs text-gray-500 dark:text-gray-400">{{ $_global['key'] }}</td>
                        <td class="py-2 text-right font-mono text-gray-900 dark:text-gray-100">{{ $_global['value'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</x-admin-layout>
