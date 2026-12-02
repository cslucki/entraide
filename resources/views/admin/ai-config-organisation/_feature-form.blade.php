{{-- TASK-1929 correctif 2 — le formulaire d'UNE fonction, sous sa ligne
     (un seul formulaire par reglage, decision Q9). Chaque formulaire poste
     vers l'ecriture existante, avec ses validations ; seule la redirection
     ramene ici. Les crochets `data-*` des anciens ecrans sont gardes a
     l'identique : ce sont eux que les tests mesurent.

     Entrees : $form (string), $featureKey (cle de la fonction), $organization,
     $forms (cf. controleur). --}}
@php
    $_field = 'w-full px-2 py-1.5 text-sm border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500';
    $_check = 'rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500';
    $_submit = 'px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg transition';
@endphp

@switch($form)
    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_PROFILES)
        <form method="POST" action="{{ route('admin.ai-config-organisation.profiles', $organization) }}" class="flex flex-wrap items-center justify-between gap-3" data-ai-profiles-form>
            @csrf
            @method('PUT')
            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                <input type="hidden" name="ai_profiles_enabled" value="0">
                <input type="checkbox" name="ai_profiles_enabled" value="1" @checked($organization->ai_profiles_enabled) data-ai-profiles-toggle class="{{ $_check }}">
                {{ __('admin.ai_profile_toggle_label') }}
            </label>
            <button type="submit" class="{{ $_submit }}">{{ __('admin.save') }}</button>
        </form>
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_BLOG)
        @php $_blog = $forms['blog']; @endphp
        <form method="POST" action="{{ route('admin.ai-config.blog') }}" class="space-y-3" data-ai-config-row="blog:{{ $organization->slug }}">
            @csrf
            <input type="hidden" name="organization_id" value="{{ $organization->id }}">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="generate_enabled" value="1" @checked($_blog->generate_enabled) class="{{ $_check }}">
                    {{ __('admin.ai_blog_generation') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="correct_enabled" value="1" @checked($_blog->correct_enabled) class="{{ $_check }}">
                    {{ __('admin.ai_blog_correction') }}
                </label>
                <div>
                    <label class="mb-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_blog_generate_limit') }}</label>
                    <input type="number" name="generate_limit" value="{{ old('generate_limit', $_blog->generate_limit) }}" min="1" max="100" class="{{ $_field }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('admin.ai_blog_correct_limit') }}</label>
                    <input type="number" name="correct_limit" value="{{ old('correct_limit', $_blog->correct_limit) }}" min="1" max="100" class="{{ $_field }}">
                </div>
            </div>
            <div class="flex justify-end">
                <button type="submit" class="{{ $_submit }}">{{ __('admin.save') }}</button>
            </div>
        </form>
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_SHELL)
        @php
            // Les surfaces viennent du CATALOGUE (TASK-1693 bug AW) ; la case
            // cochee = surface allumee, le serveur enregistre le complement.
            $_refusees = (array) ($organization->ai_shell_disabled_surfaces ?? []);
        @endphp
        <form method="POST" action="{{ route('admin.ai-config.shell') }}" class="space-y-3" x-data
              data-ai-shell-form="{{ $organization->slug }}" data-ai-shell-enabled="{{ ($organization->ai_shell_enabled ?? true) ? '1' : '0' }}">
            @csrf
            <input type="hidden" name="organization_id" value="{{ $organization->id }}">
            <label class="flex items-center gap-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                <input type="hidden" name="ai_shell_enabled" value="0">
                <input type="checkbox" name="ai_shell_enabled" value="1" @checked($organization->ai_shell_enabled ?? true) data-ai-shell-toggle class="{{ $_check }}">
                {{ __('admin.ai_shell_surface_everywhere') }}
            </label>
            <div class="flex flex-wrap gap-x-4 gap-y-2">
                @foreach(array_keys(\App\Support\Ai\AiShellPageContext::SURFACE_ROUTES) as $_surface)
                    <label class="flex items-center gap-1.5 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="surfaces[]" value="{{ $_surface }}" @checked(! in_array($_surface, $_refusees, true))
                               data-ai-shell-surface="{{ $organization->slug }}:{{ $_surface }}" class="{{ $_check }}">
                        {{ __('admin.ai_shell_surface_'.$_surface) }}
                    </label>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs">
                    <button type="button" data-ai-shell-select-all
                            @click="$el.closest('form').querySelectorAll('[data-ai-shell-surface]').forEach(c => c.checked = true)"
                            class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.ai_shell_select_all') }}</button>
                    <span class="mx-1 text-gray-300 dark:text-gray-600">/</span>
                    <button type="button" data-ai-shell-select-none
                            @click="$el.closest('form').querySelectorAll('[data-ai-shell-surface]').forEach(c => c.checked = false)"
                            class="font-semibold text-gray-500 hover:underline dark:text-gray-400">{{ __('admin.ai_shell_select_none') }}</button>
                </span>
                <button type="submit" class="{{ $_submit }}">{{ __('admin.save') }}</button>
            </div>
        </form>
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_GUEST_SHELL)
        {{-- Le partiel de TASK-1500, tel quel : meme endpoint, meme autorite
             economique ; `redirect_to` ramene sur cette ligne. --}}
        @include('admin.partials.guest-shell-policy-row', [
            'org' => $organization,
            'state' => $forms['guestShellState'],
            'redirectTo' => route('admin.ai-config-organisation', $organization).'#guest-shell-'.$organization->slug,
        ])
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_FEATURE)
        {{-- TASK-1929 correctif 4 : l'interrupteur d'une fonction de
             `AiFeature`. Sans reglage IA, rien a couper : la case est
             desactivee et l'ecran le dit, comme pour le rerank. --}}
        @php $_sansReglage = $forms['setting'] === null; @endphp
        <form method="POST" action="{{ route('admin.ai-config-organisation.feature', [$organization, $featureKey]) }}" class="space-y-2" data-ai-feature-form="{{ $featureKey }}">
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm {{ $_sansReglage ? 'text-gray-400 dark:text-gray-500' : 'text-gray-700 dark:text-gray-300' }}">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" @checked(\App\Support\Ai\AiFeatureGate::allowsSetting($forms['setting'], $featureKey)) @disabled($_sansReglage) data-ai-feature-toggle="{{ $featureKey }}" class="{{ $_check }}">
                    {{ __('admin.ai_org_config.feature_toggle_label') }}
                </label>
                <button type="submit" class="{{ $_submit }}" @disabled($_sansReglage)>{{ __('admin.save') }}</button>
            </div>
            @if($_sansReglage)
                <p class="text-xs text-amber-700 dark:text-amber-300" data-ai-feature-requires-socle>{{ __('admin.ai_org_config.feature_requires_socle') }}</p>
            @endif
        </form>
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_SEMANTIC_SEARCH)
        {{-- TASK-1929 correctif 5 (Q5) : la recherche semantique passe en
             base. Plafond plateforme coupe ou aucune ligne de reglage : la
             case est desactivee et l'ecran dit pourquoi. La liste env reste
             lue pendant la transition : l'ecran le signale. --}}
        @php
            $_ragSansReglage = $forms['setting'] === null;
            $_ragBloquee = $_ragSansReglage || ! $forms['semanticSearchPlatformEnabled'];
        @endphp
        <form method="POST" action="{{ route('admin.ai-config-organisation.semantic-search', $organization) }}" class="space-y-2" data-ai-semantic-search-form>
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm {{ $_ragBloquee ? 'text-gray-400 dark:text-gray-500' : 'text-gray-700 dark:text-gray-300' }}">
                    <input type="hidden" name="semantic_search_enabled" value="0">
                    <input type="checkbox" name="semantic_search_enabled" value="1" @checked((bool) ($forms['setting']?->semantic_search_enabled ?? false)) @disabled($_ragBloquee) data-ai-semantic-search-toggle class="{{ $_check }}">
                    {{ __('admin.ai_org_config.semantic_search_toggle_label') }}
                </label>
                <button type="submit" class="{{ $_submit }}" @disabled($_ragBloquee)>{{ __('admin.save') }}</button>
            </div>
            @unless($forms['semanticSearchPlatformEnabled'])
                <p class="text-xs text-amber-700 dark:text-amber-300" data-ai-semantic-search-platform-off>{{ __('admin.ai_org_config.semantic_search_platform_off') }}</p>
            @endunless
            @if($_ragSansReglage)
                <p class="text-xs text-amber-700 dark:text-amber-300" data-ai-semantic-search-requires-socle>{{ __('admin.ai_org_config.feature_requires_socle') }}</p>
            @endif
            @if($forms['semanticSearchListedByEnv'])
                <p class="text-xs text-gray-500 dark:text-gray-400" data-ai-semantic-search-listed-by-env>{{ __('admin.ai_org_config.semantic_search_listed_by_env') }}</p>
            @endif
        </form>
        @break

    @case(\App\Support\Ai\OrganizationAiFeatureMap::FORM_RERANK)
        {{-- TASK-1563 : le rerank ne s'allume pas si la plateforme est
             eteinte (deux verrous en serie) ; sans configuration IA, le
             service refuse. L'ecran le dit plutot que d'accepter un clic sans
             effet. --}}
        <form method="POST" action="{{ route('admin.ai-config-organisation.rerank', $organization) }}" class="space-y-2" data-admin-org-rerank-block>
            @csrf
            @method('PUT')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm {{ $forms['rerankCanBeEnabled'] ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400 dark:text-gray-500' }}">
                    <input type="hidden" name="rerank_enabled" value="0">
                    <input type="checkbox" name="rerank_enabled" value="1" @checked($forms['rerankEnabled']) @disabled(! $forms['rerankCanBeEnabled']) data-admin-org-rerank-toggle class="{{ $_check }}">
                    {{ __('admin.organization_rerank_label') }}
                </label>
                <button type="submit" class="{{ $_submit }}" @disabled(! $forms['rerankCanBeEnabled'])>{{ __('admin.save') }}</button>
            </div>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.organization_rerank_desc') }}</p>
            @unless($forms['rerankCanBeEnabled'])
                <p class="text-xs text-amber-700 dark:text-amber-300" data-admin-org-rerank-no-ai-config>{{ __('admin.organization_rerank_requires_ai_config') }}</p>
            @endunless
            @unless($forms['rerankPlatformEnabled'])
                <p class="text-xs text-amber-700 dark:text-amber-300" data-admin-org-rerank-platform-off>{{ __('admin.organization_rerank_platform_off') }}</p>
            @endunless
            @if($forms['rerankLastChange'])
                <p class="text-xs text-gray-400 dark:text-gray-500">
                    {{ __('admin.ai_rerank_last_change', [
                        'author' => $forms['rerankLastChange']->author?->name ?? __('admin.ai_rerank_unknown_author'),
                        'date' => $forms['rerankLastChange']->created_at->isoFormat('LLL'),
                    ]) }}
                </p>
            @endif
        </form>
        @break
@endswitch
