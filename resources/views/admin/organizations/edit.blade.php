<x-admin-layout title="Éditer l'organisation">
    <div class="max-w-2xl">
        <div class="mb-4 flex items-center justify-between">
            {{-- TASK-1881 (demande Cyril, 22/11) — en haut de la page. --}}
            <a href="{{ route('admin.organizations.authorized-members', $organization) }}" data-admin-org-authorized-members-link
               class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-600 px-3 py-1.5 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 dark:border-indigo-400 dark:text-indigo-400 dark:hover:bg-indigo-950">
                Membres autorisés à se connecter
            </a>
            <a href="{{ route('admin.organizations.homepage', $organization) }}" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">
                Page d'accueil &nearr;
            </a>
        </div>

        {{--
            TASK-1305 : résumé lecture seule de l'IA de cette Organization,
            générique pour toute Organization (main incluse), jamais la clé.
            Pas de champ, pas de <form> : la seule surface d'écriture reste
            organization.admin.ai (OrgAdminController::ai/updateAi).
        --}}
        @php
            $aiReady = $aiSetting !== null && $aiSetting->isUsable();
        @endphp
        <div class="mb-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4" data-admin-org-ai-block>
            <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">{{ __('admin.organization_ai') }}</h2>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                <div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.organization_ai_status') }}</div>
                    <div class="font-medium {{ $aiReady ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400' }}" data-admin-org-ai-ready="{{ $aiReady ? '1' : '0' }}">
                        {{ $aiReady ? __('admin.organization_ai_summary_ready') : __('admin.organization_ai_summary_not_ready') }}
                    </div>
                </div>
                <div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.organization_ai_provider') }}</div>
                    <div class="font-mono text-gray-900 dark:text-gray-100">{{ $aiSetting?->provider ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.organization_ai_model') }}</div>
                    <div class="font-mono text-gray-900 dark:text-gray-100">{{ $aiSetting?->model ?? '—' }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.organization_ai_monthly_budget') }}</div>
                    <div class="font-mono text-gray-900 dark:text-gray-100">{{ $aiSetting?->monthly_budget_usd !== null ? '$'.number_format((float) $aiSetting->monthly_budget_usd, 2) : '—' }}</div>
                </div>
            </div>

            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs pt-3 border-t border-gray-100 dark:border-gray-700">
                {{-- TASK-1929 : la page SuperAdmin qui rassemble toutes les fonctions IA de cette Organization. --}}
                <a href="{{ route('admin.ai-config-organisation', $organization) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 font-medium" data-admin-org-ai-link="ai-config-organisation">{{ __('admin.ai_org_config.link') }}</a>
                <a href="{{ route('organization.admin.ai', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 font-medium" data-admin-org-ai-link="ai">{{ __('ai.platform_configure') }}</a>
                <a href="{{ route('organization.admin.ai-cockpit', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300" data-admin-org-ai-link="ai-cockpit">{{ __('navigation.org_admin_ai_cockpit') }}</a>
                <a href="{{ route('organization.admin.ai-behavior', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300" data-admin-org-ai-link="ai-behavior">{{ __('navigation.org_admin_ai_behavior') }}</a>
                <a href="{{ route('organization.admin.ai-knowledge', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300" data-admin-org-ai-link="ai-knowledge">{{ __('navigation.org_admin_ai_knowledge') }}</a>
                <a href="{{ route('organization.admin.ai-consumption', ['organization' => $organization->slug]) }}" class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300" data-admin-org-ai-link="ai-consumption">{{ __('navigation.org_admin_ai_consumption') }}</a>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.organizations.update', $organization) }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            {{-- TASK-1563 — l'autorisation de reranker, pour CETTE Organization.
                 Placee ici, dans le formulaire, juste sous le resume IA en
                 lecture seule : c'est la qu'on la cherche. Le bloc au-dessus
                 n'est pas un formulaire, et cette case doit etre soumise avec
                 le reste.

                 Le rerank ne s'allumera PAS pour autant si la plateforme est
                 eteinte : les deux verrous sont en serie, et l'ecran le dit
                 plutot que de laisser croire a une activation. --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-3" data-admin-org-rerank-block>
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">{{ __('admin.organization_rerank_title') }}</h2>

                <label class="flex items-center gap-2 text-sm {{ $rerankCanBeEnabled ? 'text-gray-700 dark:text-gray-300' : 'text-gray-400 dark:text-gray-500' }}">
                    <input type="checkbox" name="rerank_enabled" value="1" @checked($rerankEnabled) @disabled(! $rerankCanBeEnabled) class="rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50" data-admin-org-rerank-toggle>
                    {{ __('admin.organization_rerank_label') }}
                </label>
                <p class="text-xs text-gray-400 dark:text-gray-500 ml-6">{{ __('admin.organization_rerank_desc') }}</p>

                {{-- TASK-1563 : sans configuration IA, cette Organization n'a
                     aucun credential — elle ne rerankerait pas meme autorisee.
                     On le DIT, plutot que d'accepter un clic sans effet. --}}
                @unless($rerankCanBeEnabled)
                    <p class="text-xs text-amber-700 dark:text-amber-300 ml-6" data-admin-org-rerank-no-ai-config>
                        {{ __('admin.organization_rerank_requires_ai_config') }}
                    </p>
                @endunless

                @unless($rerankPlatformEnabled)
                    <p class="text-xs text-amber-700 dark:text-amber-300 ml-6" data-admin-org-rerank-platform-off>
                        {{ __('admin.organization_rerank_platform_off') }}
                    </p>
                @endunless

                @if($rerankLastChange)
                    <p class="text-xs text-gray-400 dark:text-gray-500 ml-6">
                        {{ __('admin.ai_rerank_last_change', [
                            'author' => $rerankLastChange->author?->name ?? __('admin.ai_rerank_unknown_author'),
                            'date' => $rerankLastChange->created_at->isoFormat('LLL'),
                        ]) }}
                    </p>
                @endif
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Informations</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nom <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name', $organization->name) }}" required
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('name') border-red-500 @enderror">
                    @error('name')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Slug</label>
                    <input type="text" name="slug" value="{{ old('slug', $organization->slug) }}"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm font-mono @error('slug') border-red-500 @enderror">
                    @error('slug')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                    <textarea name="description" rows="2"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('description') border-red-500 @enderror">{{ old('description', $organization->description) }}</textarea>
                    @error('description')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Page d'accueil</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Titre hero</label>
                    <input type="text" name="hero_title" value="{{ old('hero_title', $organization->hero_title) }}"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('hero_title') border-red-500 @enderror">
                    @error('hero_title')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Description hero</label>
                    <textarea name="hero_description" rows="2"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('hero_description') border-red-500 @enderror">{{ old('hero_description', $organization->hero_description) }}</textarea>
                    @error('hero_description')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Couleur d'accent</label>
                    <div class="flex items-center gap-3">
                        <input type="color" id="accent_color_picker" value="{{ old('accent_color', $organization->accent_color) }}"
                            class="w-10 h-10 rounded border border-gray-300 dark:border-gray-600 cursor-pointer">
                        <input type="text" name="accent_color" id="accent_color_text" value="{{ old('accent_color', $organization->accent_color) }}"
                            class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm font-mono @error('accent_color') border-red-500 @enderror">
                    </div>
                    @error('accent_color')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Couleur du dégradé hero</label>
                    <div class="flex flex-wrap gap-2 mb-2">
                        @php $gradientSwatches = ['#0B4DFF', '#1237C9', '#8A2CFF', '#7DFF00', '#FFC700', '#F3FAF4', '#E8EDF5', '#1C1C1E', '#667085', '#9AA3B0', '#DDE3F0']; @endphp
                        @foreach($gradientSwatches as $swatch)
                        <button type="button" onclick="document.getElementById('hero_gradient_start').value='{{ $swatch }}'; document.getElementById('hero_gradient_picker').value='{{ $swatch }}';"
                            class="w-8 h-8 rounded-full border-2 border-gray-300 dark:border-gray-600 hover:scale-110 transition-transform"
                            style="background-color: {{ $swatch }};"
                            title="{{ $swatch }}"></button>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-3">
                        <input type="color" id="hero_gradient_picker"
                            class="w-10 h-10 rounded border border-gray-300 dark:border-gray-600 cursor-pointer">
                        <input type="text" name="hero_gradient_start" id="hero_gradient_start" value="{{ old('hero_gradient_start', $organization->hero_gradient_start) }}"
                            class="flex-1 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm font-mono @error('hero_gradient_start') border-red-500 @enderror"
                            placeholder="#0B4DFF">
                    </div>
                    @error('hero_gradient_start')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-400 mt-1">La couleur de fin du dégradé est calculée automatiquement. Laissez vide pour utiliser la couleur d'accent.</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Points de bienvenue</label>
                    <input type="number" name="welcome_points" value="{{ old('welcome_points', $organization->welcome_points) }}" min="0" max="10000"
                        class="w-32 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('welcome_points') border-red-500 @enderror">
                    @error('welcome_points')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Points min par service</label>
                        <input type="number" name="service_points_min" value="{{ old('service_points_min', $organization->service_points_min) }}" min="0" max="100000" placeholder="Aucune"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('service_points_min') border-red-500 @enderror">
                        @error('service_points_min')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Points max par service</label>
                        <input type="number" name="service_points_max" value="{{ old('service_points_max', $organization->service_points_max) }}" min="0" max="100000" placeholder="Aucune"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('service_points_max') border-red-500 @enderror">
                        @error('service_points_max')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Identité de la plateforme</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Nom de la plateforme <span class="text-red-500">*</span></label>
                    <input type="text" name="platform_name" value="{{ old('platform_name', $organization->platform_name) }}"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('platform_name') border-red-500 @enderror"
                        required maxlength="100">
                    @error('platform_name')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Tagline</label>
                    <input type="text" name="platform_tagline" value="{{ old('platform_tagline', $organization->platform_tagline) }}"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('platform_tagline') border-red-500 @enderror"
                        maxlength="255">
                    @error('platform_tagline')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.organization_logo') }}</label>
                    @if($organization->logo_url)
                    <div class="mb-3">
                        <img src="{{ $organization->logo_url }}" alt="{{ $organization->name }}" class="h-16 w-16 rounded-xl object-cover border border-gray-200 dark:border-gray-600">
                    </div>
                    @endif
                    <input type="file" name="logo" accept="image/png,image/jpg,image/jpeg,image/webp"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-indigo-50 dark:file:bg-indigo-900/30 file:text-indigo-700 dark:file:text-indigo-300 @error('logo') border-red-500 @enderror">
                    @error('logo')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    @if($organization->logo_path)
                    <label class="flex items-center gap-2 mt-2 cursor-pointer">
                        <input type="checkbox" name="remove_logo" value="1" class="w-4 h-4 text-red-600 rounded border-gray-300 focus:ring-red-500">
                        <span class="text-xs text-red-600 dark:text-red-400 font-medium">{{ __('admin.organization_remove_logo') }}</span>
                    </label>
                    @endif
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('admin.organization_logo_hint') }}</p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Apparence</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Mode couleur du site</label>
                    <div class="grid grid-cols-2 gap-4">
                        <label class="relative cursor-pointer">
                            <input type="radio" name="global_color_mode" value="dark"
                                   class="sr-only peer"
                                   {{ old('global_color_mode', $organization->global_color_mode) === 'dark' ? 'checked' : '' }}>
                            <div class="flex flex-col items-center gap-3 p-4 rounded-xl border-2 border-gray-300 dark:border-gray-600 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 dark:peer-checked:bg-indigo-950/30 transition">
                                <div class="w-full h-16 rounded-lg bg-gray-900 border border-gray-700 overflow-hidden flex flex-col">
                                    <div class="h-3 bg-gray-800 border-b border-gray-700 flex items-center px-2 gap-1">
                                        <div class="w-8 h-1.5 bg-indigo-500 rounded-full"></div>
                                    </div>
                                    <div class="flex-1 p-1.5 flex flex-col gap-1">
                                        <div class="h-1.5 bg-gray-700 rounded w-3/4"></div>
                                        <div class="h-1.5 bg-gray-700 rounded w-1/2"></div>
                                    </div>
                                </div>
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Dark</p>
                                <div class="w-4 h-4 rounded-full border-2 border-gray-400 peer-checked:border-indigo-500 flex items-center justify-center">
                                    <div class="w-2 h-2 rounded-full {{ old('global_color_mode', $organization->global_color_mode) === 'dark' ? 'bg-indigo-500' : '' }}"></div>
                                </div>
                            </div>
                        </label>
                        <label class="relative cursor-pointer">
                            <input type="radio" name="global_color_mode" value="light"
                                   class="sr-only peer"
                                   {{ old('global_color_mode', $organization->global_color_mode) === 'light' ? 'checked' : '' }}>
                            <div class="flex flex-col items-center gap-3 p-4 rounded-xl border-2 border-gray-300 dark:border-gray-600 peer-checked:border-indigo-500 peer-checked:bg-indigo-50 dark:peer-checked:bg-indigo-950/30 transition">
                                <div class="w-full h-16 rounded-lg bg-white border border-gray-200 overflow-hidden flex flex-col">
                                    <div class="h-3 bg-gray-50 border-b border-gray-200 flex items-center px-2 gap-1">
                                        <div class="w-8 h-1.5 bg-indigo-500 rounded-full"></div>
                                    </div>
                                    <div class="flex-1 p-1.5 flex flex-col gap-1">
                                        <div class="h-1.5 bg-gray-200 rounded w-3/4"></div>
                                        <div class="h-1.5 bg-gray-200 rounded w-1/2"></div>
                                    </div>
                                </div>
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-200">Light</p>
                                <div class="w-4 h-4 rounded-full border-2 border-gray-400 peer-checked:border-indigo-500 flex items-center justify-center">
                                    <div class="w-2 h-2 rounded-full {{ old('global_color_mode', $organization->global_color_mode) === 'light' ? 'bg-indigo-500' : '' }}"></div>
                                </div>
                            </div>
                        </label>
                    </div>
                    @error('global_color_mode')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="border-t border-gray-100 dark:border-gray-700 pt-4 mt-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">Thème visuel</label>
                    <select name="theme_id" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="">— Par défaut de la plateforme —</option>
                        @foreach(\App\Models\Theme::all() as $t)
                            <option value="{{ $t->id }}" {{ old('theme_id', $organization->theme_id) == $t->id ? 'selected' : '' }}>
                                {{ $t->label }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Thème appliqué aux membres de cette organisation. Laissez sur "Par défaut" pour utiliser le thème global.</p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Configuration</h2>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="is_default" value="0">
                        <input type="checkbox" name="is_default" value="1"
                            {{ old('is_default', $organization->is_default) ? 'checked' : '' }}
                            class="w-4 h-4 text-purple-600 rounded border-gray-300 focus:ring-purple-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Organisation par défaut</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Une seule organisation peut être définie par défaut. Les nouveaux utilisateurs sont automatiquement rattachés à celle-ci.</p>
                        </div>
                    </label>
                </div>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="is_public" value="1"
                            {{ old('is_public', $organization->is_public) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Visible sans connexion</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">La page d'accueil et l'explorateur sont accessibles aux visiteurs (vitrine). Les actions nécessitent toujours un compte.</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1787 — place JUSTE SOUS « Visible sans connexion », et
                     c'est deliberé : les deux reglages se confondent facilement,
                     et les voir cote a cote est ce qui montre qu'ils sont
                     distincts. Une Organization peut rester visible et refuser
                     les inscriptions — c'est precisement le cas de `main`.

                     Champ cache `value="0"` avant la case : une case decochee
                     n'envoie RIEN, et la colonne est NOT NULL. Meme forme que
                     `requires_account_approval` juste en dessous. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="registration_disabled" value="0">
                        <input type="checkbox" name="registration_disabled" value="1"
                            data-marqueur="reglage-inscriptions-fermees"
                            {{ old('registration_disabled', $organization->registration_disabled) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_registration_disabled') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_registration_disabled_hint') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1714 volet 2 — dans « Configuration », juste apres
                     « Visible sans connexion ».

                     Deux emplacements ont ete essayes avant celui-ci, et les
                     deux etaient mauvais :

                     - « Appartenance » d'abord, au motif que c'etait « la meme
                       question : qui entre ». Faux : cette section configure un
                       champ de PROFIL libre. La case s'y retrouvait a 91 % d'une
                       page de 4957 px, et Cyril ne la trouvait pas ;
                     - puis une carte dediee en tete. Visible, mais une carte
                       entiere pour une seule case prend de la place pour rien
                       (retour Cyril).

                     Ici elle est a sa place : « Visible sans connexion » dit qui
                     peut REGARDER, celle-ci dit qui peut ENTRER. Meme carte,
                     meme nature, aucune place perdue. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="requires_account_approval" value="0">
                        <input type="checkbox" name="requires_account_approval" value="1"
                            data-marqueur="reglage-approbation"
                            {{ old('requires_account_approval', $organization->requires_account_approval) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_requires_account_approval') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_requires_account_approval_hint') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1725 (demande Cyril, 29/10) — « site multilingue ».

                     Emplacement choisi par Cyril : la carte « Configuration », avec
                     les autres bascules de l'Organization, et non la carte
                     « Langue ». J'avais propose celle-la — elle porte « Langue
                     d'affichage » et c'est le meme sujet — mais le reglage est de la
                     meme NATURE que ses voisins ici : une fonction qu'on ouvre ou
                     qu'on ferme pour ce locataire.

                     Decoche, le selecteur FR/EN disparait des HUIT emplacements qui
                     le portaient : les trois gabarits de homepage en version bureau
                     ET menu mobile, le rail de gauche, et la barre mobile. Cyril a
                     demande explicitement les deux versions : un reglage nomme
                     « site multilingue » qui ne vaudrait que sur certaines tailles
                     d'ecran serait un piege a recette.

                     L'interface d'ADMINISTRATION garde son selecteur : un
                     administrateur doit pouvoir relire ses textes dans les deux
                     langues, meme sur un site qui n'en publie qu'une. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="multilingual_enabled" value="0">
                        <input type="checkbox" name="multilingual_enabled" value="1"
                            data-marqueur="reglage-multilingue"
                            {{ old('multilingual_enabled', $organization->multilingual_enabled) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_multilingual_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_multilingual_hint') }}</p>
                        </div>
                    </label>
                </div>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="loops_enabled" value="0">
                        <input type="checkbox" name="loops_enabled" value="1"
                            {{ old('loops_enabled', $organization->loops_enabled ?? true) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Boucles activées</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Quand désactivé, le lien Boucles est masqué et les routes sont bloquées pour cette organisation.</p>
                        </div>
                    </label>
                </div>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="members_can_create_loops" value="0">
                        <input type="checkbox" name="members_can_create_loops" value="1"
                            {{ old('members_can_create_loops', $organization->members_can_create_loops ?? true) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.members_can_create_loops_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.members_can_create_loops_desc') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1872 correctif 07 — « Autoriser les proprietaires de
                     Boucle a modifier les outils » (demande Cyril, 21/11).

                     La colonne existe depuis T1090 et gouverne deja
                     `LoopPresetConfigurator::canConfigure()`. Ce qui manquait
                     n'etait ni une permission ni une regle : c'etait CETTE
                     case. L'endpoint d'ecriture existait meme deja, sans
                     qu'aucune vue ne poste dessus.

                     Reglage LARGE, valable pour toutes les Boucles de
                     l'Organization. Le reglage FIN vit sur chaque Boucle
                     (`/admin/loops/{id}/edit`), et il PRIME sur celui-ci dans
                     les deux sens — c'est ce qui permet d'ouvrir largement
                     puis d'excepter un cas, ou l'inverse. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="loop_composition_policy" value="locked">
                        <input type="checkbox" name="loop_composition_policy" value="owner_allowed"
                            data-marqueur="case-composition-proprietaire"
                            {{ old('loop_composition_policy', $organization->loop_composition_policy) === 'owner_allowed' ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.loop_owners_may_compose_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.loop_owners_may_compose_desc') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1762 point 2 — « On peut renseigner sa structure ».
                     DECOCHEE par defaut, demande explicite de Cyril : « ce sera a
                     moi, via le superadmin de cocher la case ». Le champ est donc
                     invisible partout tant qu'une Organization ne l'a pas voulu.

                     Le `hidden value="0"` qui precede n'est pas une decoration :
                     une case decochee n'est PAS envoyee par le navigateur, et sans
                     lui on ne pourrait jamais la decocher. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="structure_enabled" value="0">
                        <input type="checkbox" name="structure_enabled" value="1"
                            {{ old('structure_enabled', $organization->structure_enabled) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500"
                            data-admin-org-structure-enabled>
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_structure_enabled_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_structure_enabled_desc') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1694 bug AE — la disponibilite des membres.
                     COCHEE par defaut (migration), a l'inverse de la case voisine :
                     celle du bug R retirait une capacite, celle-ci gouverne une
                     fonctionnalite qui existe et fonctionne. Un defaut a « non »
                     l'aurait retiree en silence de toutes les Organizations. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="availability_enabled" value="0">
                        <input type="checkbox" name="availability_enabled" value="1"
                            {{ old('availability_enabled', $organization->availability_enabled ?? true) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500"
                            data-admin-org-availability-enabled>
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_availability_enabled_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_availability_enabled_desc') }}</p>
                        </div>
                    </label>
                </div>

                {{-- TASK-1694 bug R — « Possibilite modifier emails types ».
                     Decochee par defaut (migration) : la capacite est retiree et
                     rendue au cas par cas. Masquer l'entree de menu ne garde rien —
                     le refus est au serveur, dans `OrgAdminController`. --}}
                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="system_emails_editable" value="0">
                        <input type="checkbox" name="system_emails_editable" value="1"
                            {{ old('system_emails_editable', $organization->system_emails_editable ?? false) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500"
                            data-admin-org-system-emails-editable>
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_system_emails_editable_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_system_emails_editable_desc') }}</p>
                        </div>
                    </label>
                </div>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="subscriptions_enabled" value="0">
                        <input type="checkbox" name="subscriptions_enabled" value="1"
                            {{ old('subscriptions_enabled', $organization->subscriptions_enabled ?? false) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.subscriptions_toggle_label') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.subscriptions_toggle_desc') }}</p>
                        </div>
                    </label>
                </div>

                 <div>
                     <label class="flex items-center gap-3 cursor-pointer">
                         <input type="hidden" name="maintenance_mode" value="0">
                         <input type="checkbox" name="maintenance_mode" value="1"
                             {{ old('maintenance_mode', $organization->maintenance_mode) ? 'checked' : '' }}
                             class="w-4 h-4 text-amber-600 rounded border-gray-300 focus:ring-amber-500">
                         <div>
                             <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Mode maintenance</span>
                             <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Quand activé, seuls les admins peuvent accéder à la plateforme de cette organisation.</p>
                         </div>
                     </label>
                 </div>

                 <div class="pt-2">
                     <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Mode des boucles</span>
                     <div class="mt-2 space-y-2">
                         <label class="flex items-center gap-3 cursor-pointer">
                             <input type="radio" name="loop_mode" value="multi"
                                 {{ old('loop_mode', $organization->loop_mode ?? 'multi') === 'multi' ? 'checked' : '' }}
                                 class="w-4 h-4 text-indigo-600 border-gray-300 focus:ring-indigo-500">
                             <div>
                                 <span class="text-sm text-gray-700 dark:text-gray-300">Multi-boucles</span>
                                 <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Plusieurs boucles accessibles aux membres.</p>
                             </div>
                         </label>
                         <label class="flex items-center gap-3 cursor-pointer">
                             <input type="radio" name="loop_mode" value="mono"
                                 {{ old('loop_mode', $organization->loop_mode ?? 'multi') === 'mono' ? 'checked' : '' }}
                                 class="w-4 h-4 text-indigo-600 border-gray-300 focus:ring-indigo-500">
                             <div>
                                 <span class="text-sm text-gray-700 dark:text-gray-300">Mono-boucle</span>
                                 <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Une seule boucle principale accessible à tous les membres.</p>
                             </div>
                         </label>
                     </div>
                 </div>

                 <div>
                     <label class="block">
                         <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Boucle principale</span>
                         <select name="primary_loop_id"
                             class="mt-1 block w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                             <option value="">— Aucune —</option>
                              @foreach ($loops as $availableLoop)
                                  <option value="{{ $availableLoop->id }}"
                                      {{ old('primary_loop_id', $organization->primary_loop_id) === $availableLoop->id ? 'selected' : '' }}>
                                      {{ $availableLoop->name }}
                                  </option>
                              @endforeach
                         </select>
                         <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Boucle accessible par défaut à tous les membres de l'organisation.</p>
                     </label>
                 </div>
              </div>

           </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Publication des annonces</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Qui peut publier des annonces dans le Flux de cette organisation ?</p>
                <div class="space-y-2">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="radio" name="feed_post_publish_mode" value="admin"
                            {{ old('feed_post_publish_mode', $organization->feed_post_publish_mode ?? 'admin') === 'admin' ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 focus:ring-indigo-500">
                        <div>
                            <span class="text-sm text-gray-700 dark:text-gray-300">Administrateurs uniquement</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Seuls les administrateurs de l'organisation peuvent publier.</p>
                        </div>
                    </label>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="radio" name="feed_post_publish_mode" value="members"
                            {{ old('feed_post_publish_mode', $organization->feed_post_publish_mode ?? 'admin') === 'members' ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 focus:ring-indigo-500">
                        <div>
                            <span class="text-sm text-gray-700 dark:text-gray-300">Tous les membres</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Tous les membres de l'organisation peuvent publier des annonces.</p>
                        </div>
                    </label>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Nommage des catégories</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Choisir le style de nommage affiché pour les catégories selon le contexte.</p>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Blog</label>
                    <select name="blog_naming"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="b2b" {{ old('blog_naming', $organization->blog_naming ?? 'b2b') === 'b2b' ? 'selected' : '' }}>B2B (entreprises)</option>
                        <option value="b2c" {{ old('blog_naming', $organization->blog_naming ?? 'b2b') === 'b2c' ? 'selected' : '' }}>B2C (membres)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Transactions</label>
                    <select name="transactions_naming"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="b2c" {{ old('transactions_naming', $organization->transactions_naming ?? 'b2c') === 'b2c' ? 'selected' : '' }}>B2C (membres)</option>
                        <option value="b2b" {{ old('transactions_naming', $organization->transactions_naming ?? 'b2c') === 'b2b' ? 'selected' : '' }}>B2B (entreprises)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Boucles</label>
                    <select name="loops_naming"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="b2c" {{ old('loops_naming', $organization->loops_naming ?? 'b2c') === 'b2c' ? 'selected' : '' }}>B2C (membres)</option>
                        <option value="b2b" {{ old('loops_naming', $organization->loops_naming ?? 'b2c') === 'b2b' ? 'selected' : '' }}>B2B (entreprises)</option>
                    </select>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Langue</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">La langue sélectionnée s'applique à l'interface pour tous les membres de cette organisation.</p>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Langue d'affichage</label>
                    <select name="locale"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="fr" {{ old('locale', $organization->locale ?? 'fr') === 'fr' ? 'selected' : '' }}>Français</option>
                        <option value="en" {{ old('locale', $organization->locale ?? 'fr') === 'en' ? 'selected' : '' }}>English</option>
                    </select>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Les membres verront l'interface dans cette langue. Ils peuvent toujours utiliser les URLs publiques.</p>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">{{ __('admin.org_country_section') }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.org_country_section_hint') }}</p>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_default_country') }}</label>
                        <select name="default_country_code"
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('default_country_code') border-red-500 @enderror">
                            <option value="">{{ __('admin.org_country_placeholder') }}</option>
                            @foreach($countries as $country)
                            <option value="{{ $country->code }}" {{ old('default_country_code', $organization->default_country_code) === $country->code ? 'selected' : '' }}>
                                {{ $country->getLocalizedName(app()->getLocale()) }}
                            </option>
                            @endforeach
                        </select>
                        @error('default_country_code')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_priority_countries') }}</label>
                        <select name="priority_country_codes[]" multiple
                                class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm min-h-[120px] @error('priority_country_codes') border-red-500 @enderror">
                            @foreach($countries as $country)
                            <option value="{{ $country->code }}"
                                {{ in_array($country->code, old('priority_country_codes', $priorityCountryCodes)) ? 'selected' : '' }}>
                                {{ $country->getLocalizedName(app()->getLocale()) }}
                            </option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ __('admin.org_priority_countries_hint') }}</p>
                        @error('priority_country_codes')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                        @error('priority_country_codes.*')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="border-t border-gray-100 dark:border-gray-700 pt-4">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="show_country" value="0">
                        <input type="checkbox" name="show_country" value="1"
                            {{ old('show_country', $organization->show_country ?? true) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_show_country') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_show_country_hint') }}</p>
                        </div>
                    </label>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">{{ __('admin.org_membership_section') }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.org_membership_section_hint') }}</p>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="hidden" name="membership_enabled" value="0">
                        <input type="checkbox" name="membership_enabled" value="1"
                            {{ old('membership_enabled', $organization->membership_enabled) ? 'checked' : '' }}
                            class="w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div>
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.org_membership_enabled') }}</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.org_membership_enabled_hint') }}</p>
                        </div>
                    </label>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_membership_label_fr') }}</label>
                        <input type="text" name="membership_label_fr" value="{{ old('membership_label_fr', $organization->membership_label_fr) }}" maxlength="255"
                               class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('membership_label_fr') border-red-500 @enderror"
                               placeholder="ex: Situé en France ?">
                        @error('membership_label_fr')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_membership_label_en') }}</label>
                        <input type="text" name="membership_label_en" value="{{ old('membership_label_en', $organization->membership_label_en) }}" maxlength="255"
                               class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm @error('membership_label_en') border-red-500 @enderror"
                               placeholder="e.g. Based in France?">
                        @error('membership_label_en')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Administration</h2>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Responsable</label>
                    <select name="admin_id"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm">
                        <option value="">— Aucun —</option>
                        @foreach($admins as $a)
                            <option value="{{ $a->id }}" {{ old('admin_id', $organization->admin_id) == $a->id ? 'selected' : '' }}>{{ $a->name }} ({{ $a->email }})</option>
                        @endforeach
                    </select>
                    @error('admin_id')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-300 uppercase tracking-wide">Intégration</h2>

                <div x-data="{ show: {{ old('header_javascript_enabled', $organization->header_javascript_enabled) ? 'true' : 'false' }} }">
                    <input type="hidden" name="header_javascript_enabled" value="0">
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="header_javascript_enabled" value="1" x-model="show"
                            {{ old('header_javascript_enabled', $organization->header_javascript_enabled) ? 'checked' : '' }}
                            class="mt-0.5 w-4 h-4 text-indigo-600 border-gray-300 rounded focus:ring-indigo-500">
                        <div class="flex-1">
                            <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Injecter du JavaScript dans le &lt;head&gt;</span>
                            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">À utiliser avec précaution (Google Analytics, scripts de tracking...).</p>
                        </div>
                    </label>
                    <textarea x-show="show" name="header_javascript" rows="6" placeholder="{{ '// Exemple : Google Analytics
<script async src=\"https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX\"><\/script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag(\"js\", new Date());
  gtag(\"config\", \"G-XXXXXXXXXX\");
<\/script>' }}"
                        class="mt-3 w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-gray-900 text-green-400 font-mono text-sm @error('header_javascript') border-red-500 @enderror">{{ old('header_javascript', $organization->header_javascript) }}</textarea>
                    @error('header_javascript')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="px-5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg transition">
                    Enregistrer
                </button>
                <a href="{{ route('admin.organizations') }}" class="px-5 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 text-sm font-medium rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                    Annuler
                </a>
            </div>
        </form>
    </div>

    @push('scripts')
    <script>
        document.getElementById('accent_color_picker').addEventListener('input', function(e) {
            document.getElementById('accent_color_text').value = e.target.value;
        });
        document.getElementById('accent_color_text').addEventListener('input', function(e) {
            document.getElementById('accent_color_picker').value = e.target.value;
        });

        document.getElementById('hero_gradient_picker').addEventListener('input', function(e) {
            document.getElementById('hero_gradient_start').value = e.target.value;
        });
        document.getElementById('hero_gradient_start').addEventListener('input', function(e) {
            document.getElementById('hero_gradient_picker').value = e.target.value;
        });
    </script>
    @endpush
</x-admin-layout>
