<x-admin-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                {{ __('admin.system_notification_edit_title', ['slug' => $template->slug]) }}
            </h2>
            <a href="{{ route('admin.system-notification-templates', ['locale' => $template->locale]) }}"
               class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">
                {{ __('admin.system_notification_back') }}
            </a>
        </div>
    </x-slot>

    @php
        $contextes = __('admin.system_notification_contexts');
        $variantes = __('admin.system_notification_variants');
        $connu = \App\Support\Notifications\NotificationPushTemplates::has($template->slug);
        $cle = $connu ? \App\Support\Notifications\NotificationPushTemplates::cleDuCatalogue($template->slug) : $template->slug;
        // Afficher une variable entre doubles accolades sans que Blade ne la prenne pour un echo.
        $enAccolades = fn (string $variable): string => str_repeat('{', 2).' '.$variable.' '.str_repeat('}', 2);
    @endphp

    <div class="py-6" data-system-notification-edit>
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @foreach(['success' => 'bg-green-50 text-green-800 border-green-200', 'info' => 'bg-blue-50 text-blue-800 border-blue-200'] as $cleFlash => $classes)
                @if(session($cleFlash))
                    <div class="rounded-md border px-4 py-3 text-sm {{ $classes }}" role="status">{{ session($cleFlash) }}</div>
                @endif
            @endforeach

            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg">
                <div class="p-6 space-y-6">
                    <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-500 dark:text-gray-400">
                        <div>
                            <dt class="inline">{{ __('admin.organization') }} :</dt>
                            <dd class="inline font-semibold text-gray-800 dark:text-gray-200">{{ $template->organization?->name ?? __('admin.global') }}</dd>
                        </div>
                        <div>
                            <dt class="inline">{{ __('admin.locale') }} :</dt>
                            <dd class="inline font-semibold text-gray-800 dark:text-gray-200">{{ strtoupper((string) $template->locale) }}</dd>
                        </div>
                        <div>
                            <dt class="inline">{{ __('admin.system_notification_column_context') }} :</dt>
                            <dd class="inline font-semibold text-gray-800 dark:text-gray-200">
                                {{ $contextes[\App\Support\Notifications\NotificationPushTemplates::contexte($template->slug)] ?? '' }}
                                · {{ $variantes[$template->slug] ?? __('notifications.keys.'.str_replace('.', '_', $cle)) }}
                            </dd>
                        </div>
                    </dl>

                    @unless($pushOuvert)
                        <p class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-200" data-system-notification-push-closed>
                            <strong>{{ __('admin.system_notification_push_closed') }}.</strong>
                            {{ __('admin.system_notification_push_closed_hint') }}
                        </p>
                    @endunless

                    <div class="grid gap-6 md:grid-cols-3">
                        <form method="POST" action="{{ route('admin.system-notification-templates.update', $template) }}" class="space-y-5 md:col-span-2">
                            @csrf
                            @method('PUT')

                            <div>
                                <label for="title" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.system_notification_field_title') }}</label>
                                <input type="text" name="title" id="title" required maxlength="120"
                                       value="{{ old('title', $template->title) }}"
                                       class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('title') border-red-500 @enderror">
                                @error('title')
                                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="body" class="block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.system_notification_field_body') }}</label>
                                <textarea name="body" id="body" rows="2" required maxlength="200"
                                          class="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 @error('body') border-red-500 @enderror">{{ old('body', $template->body) }}</textarea>
                                @error('body')
                                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="text-xs text-gray-500 dark:text-gray-400 space-y-1">
                                <p>
                                    {{ __('admin.system_notification_variables') }}
                                    @foreach($variablesPermises as $variable)
                                        <code class="rounded bg-indigo-50 px-1 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300" data-system-notification-variable="{{ $variable }}">{{ $enAccolades($variable) }}</code>
                                    @endforeach
                                </p>
                                <p>{{ __('admin.system_notification_variables_hint') }}</p>
                            </div>

                            <div>
                                <input type="hidden" name="enabled" value="0">
                                <label class="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $template->enabled))
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    {{ __('admin.system_notification_field_enabled') }}
                                </label>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.system_notification_enabled_hint') }}</p>
                            </div>

                            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                                {{ __('admin.system_notification_save') }}
                            </button>
                        </form>

                        <aside class="space-y-4">
                            {{-- Rendu « telephone » : les variables remplacees par des
                                 valeurs d'exemple, a chaque frappe. Rien n'est envoye. --}}
                            <div>
                                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('admin.system_notification_preview') }}</p>
                                <div class="mt-2 rounded-2xl bg-slate-200 p-3 dark:bg-gray-900">
                                    <div class="flex items-start gap-3 rounded-2xl bg-white p-3 shadow-sm dark:bg-gray-800">
                                        <img src="/brand/icon-192.png" alt="" class="h-9 w-9 shrink-0 rounded-full">
                                        <div class="min-w-0">
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.system_notification_app_line') }}</p>
                                            <p class="truncate text-sm font-semibold text-gray-900 dark:text-gray-100" data-apercu-titre></p>
                                            <p class="text-sm text-gray-600 dark:text-gray-300 line-clamp-2" data-apercu-corps></p>
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.system_notification_preview_hint') }}</p>
                            </div>

                            @if($texteParDefaut)
                                <div class="text-sm" data-system-notification-default>
                                    <p class="font-medium text-gray-700 dark:text-gray-300">{{ __('admin.system_notification_default_text') }}</p>
                                    <p class="mt-1 font-mono text-xs text-gray-600 dark:text-gray-400">{{ $texteParDefaut['title'] }}<br>{{ $texteParDefaut['body'] }}</p>
                                </div>
                            @endif

                            @if($repli)
                                <div class="text-sm" data-system-notification-fallback>
                                    <p class="font-medium text-gray-700 dark:text-gray-300">{{ __('admin.system_notification_fallback') }}</p>
                                    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">{{ $repli['title'] }}<br>{{ $repli['body'] }}</p>
                                </div>
                            @endif
                        </aside>
                    </div>
                </div>
            </div>

            @if($template->organization_id === null && $organizations->isNotEmpty())
                <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6" data-system-notification-customize>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('admin.system_notification_customize_title') }}</h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.system_notification_customize_hint') }}</p>
                    <form method="POST" action="{{ route('admin.system-notification-templates.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="slug" value="{{ $template->slug }}">
                        <input type="hidden" name="locale" value="{{ $template->locale }}">
                        <div>
                            <label for="customize_organization_id" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.organization') }}</label>
                            <select name="organization_id" id="customize_organization_id" required
                                    class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                @foreach($organizations as $org)
                                    <option value="{{ $org->id }}">{{ $org->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="px-4 py-2 border border-indigo-600 text-indigo-700 text-sm rounded-md hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-900/30">
                            {{ __('admin.system_notification_customize_button') }}
                        </button>
                    </form>
                </div>
            @endif
        </div>
    </div>

    <script>
        (function () {
            // Seulement les variables PERMISES : une variable refusee reste
            // visible telle quelle dans l'apercu, comme elle le serait a l'envoi.
            var exemples = @json(array_intersect_key($exemples, array_flip($variablesPermises)));
            var titre = document.getElementById('title');
            var corps = document.getElementById('body');
            var apercuTitre = document.querySelector('[data-apercu-titre]');
            var apercuCorps = document.querySelector('[data-apercu-corps]');

            var remplir = function (texte) {
                return texte.replace(/\{\{\s*([A-Za-z_]+)\s*\}\}/g, function (tout, nom) {
                    return Object.prototype.hasOwnProperty.call(exemples, nom) ? exemples[nom] : tout;
                });
            };

            var rendre = function () {
                apercuTitre.textContent = remplir(titre.value);
                apercuCorps.textContent = remplir(corps.value);
            };

            titre.addEventListener('input', rendre);
            corps.addEventListener('input', rendre);
            rendre();
        })();
    </script>
</x-admin-layout>
