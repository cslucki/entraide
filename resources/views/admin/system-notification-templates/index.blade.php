<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('admin.system_notification_title') }}
        </h2>
    </x-slot>

    {{-- TASK-1921 — les textes des notifications Push, sur le squelette de
         « Template email système » : compteurs, filtres Organisation et
         Locale (FR par defaut), « Tout voir ». --}}
    @php
        $surligner = function (string $texte): string {
            return preg_replace_callback(
                '/\{\{\s*([A-Za-z_]+)\s*\}\}/',
                fn (array $m): string => '<span class="rounded bg-indigo-50 px-1 font-mono text-[11px] text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">'.e($m[1]).'</span>',
                e($texte),
            );
        };
        $contextes = __('admin.system_notification_contexts');
        $variantes = __('admin.system_notification_variants');
    @endphp

    <div class="py-6" data-system-notification-index>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg overflow-hidden">
                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <p class="text-sm text-gray-500 dark:text-gray-400 max-w-3xl">
                            {{ __('admin.system_notification_desc') }}
                        </p>

                        {{-- Toujours en FRANCAIS, quel que soit le filtre de la liste
                             (demande de Cyril, 30/11) : la page porte son propre
                             selecteur Français / English. --}}
                        <a href="{{ route('admin.system-notification-templates.view-all', ['locale' => \App\Http\Controllers\Admin\AdminSystemNotificationTemplatesController::LOCALE_PAR_DEFAUT]) }}"
                           data-system-notification-view-all-link
                           class="shrink-0 inline-flex items-center rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                            {{ __('admin.system_notification_view_all') }}
                        </a>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs" data-system-notification-counters>
                        <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-1 font-medium text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200"
                              data-system-notification-count-shown="{{ $compteurs['affiches'] }}">
                            {{ trans_choice('admin.system_notification_count_shown', $compteurs['affiches'], ['count' => $compteurs['affiches']]) }}
                        </span>

                        @if($compteurs['affiches'] !== $compteurs['total'])
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                  data-system-notification-count-total="{{ $compteurs['total'] }}">
                                {{ __('admin.system_notification_count_total', ['count' => $compteurs['total']]) }}
                            </span>
                        @endif

                        <span class="text-gray-500 dark:text-gray-400"
                              data-system-notification-count-breakdown="{{ $compteurs['globaux'] }}/{{ $compteurs['tenants'] }}">
                            {{ __('admin.system_notification_count_breakdown', ['globaux' => $compteurs['globaux'], 'tenants' => $compteurs['tenants']]) }}
                        </span>
                    </div>
                </div>

                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700">
                    <form method="GET" class="flex flex-wrap gap-4 items-end">
                        <div>
                            <label for="filtre_organisation" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.organization') }}</label>
                            <select name="organization_id" id="filtre_organisation" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                <option value="">{{ __('admin.all_organizations') }}</option>
                                <option value="{{ \App\Http\Controllers\Admin\AdminSystemNotificationTemplatesController::FILTRE_GLOBAL }}"
                                        @selected(request('organization_id') === \App\Http\Controllers\Admin\AdminSystemNotificationTemplatesController::FILTRE_GLOBAL)>
                                    {{ __('admin.system_notification_only_global') }}
                                </option>
                                @foreach($organizations as $org)
                                    <option value="{{ $org->id }}" @selected(request('organization_id') == $org->id)>{{ $org->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="filtre_locale" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.locale') }}</label>
                            {{-- `@selected` lit la langue RETENUE, pas la requete
                                 (TASK-1795 correctif 10). --}}
                            <select name="locale" id="filtre_locale" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                <option value="" @selected($localeSelectionnee === '')>{{ __('admin.all_locales') }}</option>
                                <option value="fr" @selected($localeSelectionnee === 'fr')>FR</option>
                                <option value="en" @selected($localeSelectionnee === 'en')>EN</option>
                            </select>
                        </div>
                        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                            {{ __('admin.filter') }}
                        </button>
                        @if(request('organization_id') || $localeSelectionnee !== \App\Http\Controllers\Admin\AdminSystemNotificationTemplatesController::LOCALE_PAR_DEFAUT)
                            <a href="{{ route('admin.system-notification-templates') }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 text-sm rounded-md hover:bg-gray-50 dark:hover:bg-gray-700">
                                {{ __('admin.clear') }}
                            </a>
                        @endif
                    </form>
                </div>

                <div class="p-4 sm:p-6">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider hidden md:table-cell">{{ __('admin.organization') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.system_notification_column_content') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.slug') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider hidden md:table-cell">{{ __('admin.system_notification_column_context') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($templates as $template)
                                    @php
                                        $connu = \App\Support\Notifications\NotificationPushTemplates::has($template->slug);
                                        $cle = $connu ? \App\Support\Notifications\NotificationPushTemplates::cleDuCatalogue($template->slug) : $template->slug;
                                        $quand = __('notifications.keys.'.str_replace('.', '_', $cle));
                                    @endphp
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50 align-top" data-system-notification-row="{{ $template->slug }}">
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm text-gray-700 dark:text-gray-300 hidden md:table-cell">
                                            @if($template->organization)
                                                <a href="{{ route('admin.organizations.edit', $template->organization) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                    {{ $template->organization->name }}
                                                </a>
                                            @else
                                                <span class="text-gray-400 italic">{{ __('admin.global') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 text-sm max-w-md">
                                            @if($localeSelectionnee === '')
                                                <span class="mr-1.5 inline-flex items-center rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-mono font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                                      data-template-locale="{{ $template->locale }}">{{ strtoupper((string) $template->locale) }}</span>
                                            @endif
                                            <span class="font-semibold text-gray-900 dark:text-gray-100" data-system-notification-title>{!! $surligner((string) $template->title) !!}</span>
                                            <span class="block text-gray-500 dark:text-gray-400" data-system-notification-body>{!! $surligner((string) $template->body) !!}</span>
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm font-mono">
                                            <a href="{{ route('admin.system-notification-templates.edit', $template) }}"
                                               data-system-notification-edit-link
                                               class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                {{ $template->slug }}
                                            </a>
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 text-sm hidden md:table-cell">
                                            <span class="font-medium text-gray-800 dark:text-gray-200" data-system-notification-context>
                                                {{ $contextes[\App\Support\Notifications\NotificationPushTemplates::contexte($template->slug)] ?? '' }}
                                            </span>
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $variantes[$template->slug] ?? $quand }}</span>
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm">
                                            @if($template->enabled)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                    {{ __('admin.active') }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300">
                                                    {{ __('admin.inactive') }}
                                                </span>
                                            @endif
                                            @if($connu && ! \App\Support\Notifications\NotificationPushTemplates::pushOuvert($template->slug))
                                                <span class="mt-1 block w-fit rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                                                      title="{{ __('admin.system_notification_push_closed_hint') }}"
                                                      data-system-notification-push-closed>
                                                    {{ __('admin.system_notification_push_closed') }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-3 sm:px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            {{ __('admin.system_notification_empty') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
