<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('admin.system_notification_view_all_title') }}
        </h2>
    </x-slot>

    @php
        $contextes = __('admin.system_notification_contexts');
        $variantes = __('admin.system_notification_variants');
        $parContexte = $modeles->groupBy(fn (array $item): string => \App\Support\Notifications\NotificationPushTemplates::contexte($item['modele']->slug));
    @endphp

    {{-- TASK-1921 — tous les modeles Global d'une langue, rendus comme sur un
         telephone avec des valeurs d'exemple. Lecture seule. --}}
    <div class="py-6" data-system-notification-view-all data-locale="{{ $locale }}">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('admin.system_notification_view_all_intro') }}</p>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-system-notification-view-all-count="{{ $modeles->count() }}">
                        {{ trans_choice('admin.system_notification_view_all_count', $modeles->count(), ['count' => $modeles->count()]) }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <nav class="inline-flex rounded-lg border border-gray-300 dark:border-gray-600 overflow-hidden text-sm" aria-label="{{ __('admin.locale') }}">
                        @foreach(['fr' => 'Français', 'en' => 'English'] as $code => $libelle)
                            <a href="{{ route('admin.system-notification-templates.view-all', ['locale' => $code]) }}"
                               data-system-notification-view-all-locale="{{ $code }}"
                               @if($code === $locale) aria-current="page" @endif
                               class="px-3 py-1.5 {{ $code === $locale ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                                {{ $libelle }}
                            </a>
                        @endforeach
                    </nav>

                    <a href="{{ route('admin.system-notification-templates', ['locale' => $locale]) }}"
                       class="text-sm text-indigo-600 hover:underline dark:text-indigo-400">
                        {{ __('admin.system_notification_back') }}
                    </a>
                </div>
            </div>

            @if($modeles->isEmpty())
                <p class="py-16 text-center text-sm text-gray-500 dark:text-gray-400" data-system-notification-view-all-empty>
                    {{ __('admin.system_notification_view_all_empty') }}
                </p>
            @endif

            @foreach($parContexte as $contexte => $items)
                <section class="space-y-3" data-system-notification-view-all-context="{{ $contexte }}">
                    <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-300">{{ $contextes[$contexte] ?? $contexte }}</h3>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($items as $item)
                            @php
                                $modele = $item['modele'];
                                $cle = \App\Support\Notifications\NotificationPushTemplates::has($modele->slug)
                                    ? \App\Support\Notifications\NotificationPushTemplates::cleDuCatalogue($modele->slug)
                                    : $modele->slug;
                            @endphp
                            <article class="flex flex-col rounded-2xl bg-slate-200 p-3 dark:bg-gray-900" data-system-notification-view-all-item="{{ $modele->slug }}">
                                <p class="px-1 text-xs text-gray-600 dark:text-gray-400">{{ $variantes[$modele->slug] ?? __('notifications.keys.'.str_replace('.', '_', $cle)) }}</p>

                                <div class="mt-2 flex items-start gap-3 rounded-2xl bg-white p-3 shadow-sm dark:bg-gray-800">
                                    <img src="/brand/icon-192.png" alt="" class="h-9 w-9 shrink-0 rounded-full" loading="lazy">
                                    <div class="min-w-0">
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.system_notification_app_line') }}</p>
                                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100" data-system-notification-view-all-title>{{ $item['title'] }}</p>
                                        <p class="text-sm text-gray-600 dark:text-gray-300" data-system-notification-view-all-body>{{ $item['body'] }}</p>
                                    </div>
                                </div>

                                <p class="mt-2 px-1 text-[11px] text-gray-500 dark:text-gray-400">
                                    {{ __('admin.system_notification_fallback') }} : {{ $item['repli']['title'] }} — {{ $item['repli']['body'] }}
                                </p>

                                <div class="mt-auto flex flex-wrap items-center gap-2 px-1 pt-2 text-xs">
                                    <a href="{{ route('admin.system-notification-templates.edit', $modele) }}" class="font-mono text-indigo-600 hover:underline dark:text-indigo-400">{{ $modele->slug }}</a>
                                    {{-- Envoyer CE texte sur un appareil, par l'outil de test
                                         existant : memes gardes (comptes de recette, appareils
                                         crees sur cet environnement, trace). --}}
                                    <a href="{{ route('admin.outils.test-notification', ['title' => mb_substr($item['title'], 0, 80), 'body' => mb_substr($item['body'], 0, 160)]) }}"
                                       data-system-notification-send-test
                                       class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('admin.system_notification_send_test') }}</a>
                                    @unless($modele->enabled)
                                        <span class="rounded bg-gray-100 px-1.5 py-0.5 font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-300">{{ __('admin.inactive') }}</span>
                                    @endunless
                                    @unless($item['pushOuvert'])
                                        <span class="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800" title="{{ __('admin.system_notification_push_closed_hint') }}">{{ __('admin.system_notification_push_closed') }}</span>
                                    @endunless
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </div>
</x-admin-layout>
