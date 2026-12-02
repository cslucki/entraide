{{-- TASK-1928 lot 4 — « Assigner liens URL » : un lien par ligne, toutes
     Organizations. Chaque ligne porte sa propre correction ; le lot passe
     par un apercu (`assign-links-type-preview`). --}}
<x-admin-layout :title="__('admin.assign_links_type.title')">
    <div class="mb-6">
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.subtitle') }}</p>
    </div>

    @if(session('success'))
        <div class="mb-4 p-3 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-lg text-sm text-green-700 dark:text-green-300" data-assign-links-message="success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-300" data-assign-links-message="error">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-300">
            @foreach($errors->all() as $erreur)<p>{{ $erreur }}</p>@endforeach
        </div>
    @endif

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex flex-wrap gap-2 text-sm" aria-label="{{ __('admin.assign_links_type.title') }}">
            <a href="{{ route('admin.outils.assign-links-type') }}" data-assign-links-filter="all"
               @class([
                   'rounded-lg px-3 py-1.5 font-medium',
                   'bg-indigo-600 text-white' => ! $ecartsSeulement,
                   'border border-gray-300 text-gray-700 hover:border-indigo-400 dark:border-gray-600 dark:text-gray-200' => $ecartsSeulement,
               ])
               @if(! $ecartsSeulement) aria-current="page" @endif>{{ __('admin.assign_links_type.filter_all', ['count' => $total]) }}</a>
            <a href="{{ route('admin.outils.assign-links-type', ['ecarts' => 1]) }}" data-assign-links-filter="gaps"
               @class([
                   'rounded-lg px-3 py-1.5 font-medium',
                   'bg-indigo-600 text-white' => $ecartsSeulement,
                   'border border-gray-300 text-gray-700 hover:border-indigo-400 dark:border-gray-600 dark:text-gray-200' => ! $ecartsSeulement,
               ])
               @if($ecartsSeulement) aria-current="page" @endif>{{ __('admin.assign_links_type.filter_gaps', ['count' => $nombreEcarts]) }}</a>
        </nav>

        @if($nombreEcarts > 0)
            <a href="{{ route('admin.outils.assign-links-type.preview') }}" data-assign-links-apply-all
               class="inline-flex min-h-10 items-center rounded-lg bg-indigo-600 px-4 text-sm font-semibold text-white hover:bg-indigo-700">
                {{ __('admin.assign_links_type.apply_all', ['count' => $nombreEcarts]) }}
            </a>
        @endif
    </div>

    @if($lignes->isEmpty())
        <div class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
            {{ $ecartsSeulement ? __('admin.assign_links_type.empty_gaps') : __('admin.assign_links_type.empty') }}
        </div>
    @else
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_member') }}</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_organization') }}</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_url') }}</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_type') }}</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_guess') }}</th>
                        <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_fix') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($lignes as $ligne)
                        <tr data-assign-links-row="{{ $ligne['user']->id }}:{{ $ligne['index'] }}" data-assign-links-gap="{{ $ligne['ecart'] ? '1' : '0' }}">
                            <td class="px-3 py-3 align-top">
                                <a href="{{ route('admin.users.edit', $ligne['user']) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                                    {{ trim($ligne['user']->first_name.' '.$ligne['user']->name) ?: $ligne['user']->email }}
                                </a>
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $ligne['user']->email }}</div>
                            </td>
                            <td class="px-3 py-3 align-top text-gray-700 dark:text-gray-300">{{ $ligne['organisation'] !== '' ? $ligne['organisation'] : '—' }}</td>
                            <td class="px-3 py-3 align-top max-w-xs break-all">
                                @if($ligne['cliquable'])
                                    <a href="{{ $ligne['url'] }}" target="_blank" rel="noopener noreferrer" class="text-gray-700 underline hover:text-indigo-600 dark:text-gray-300">{{ $ligne['url'] }}</a>
                                @else
                                    <span class="text-gray-700 dark:text-gray-300">{{ $ligne['url'] }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 align-top text-gray-700 dark:text-gray-300" data-assign-links-type="{{ $ligne['type'] }}">{{ \App\Support\ProfileLinks::libelle($ligne['type']) }}</td>
                            <td class="px-3 py-3 align-top">
                                @if($ligne['devine'])
                                    <span class="text-gray-700 dark:text-gray-300">{{ \App\Support\ProfileLinks::libelle($ligne['devine']) }}</span>
                                    @if($ligne['ecart'])
                                        <span class="ml-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" data-assign-links-badge>{{ __('admin.assign_links_type.badge_review') }}</span>
                                    @endif
                                @else
                                    <span class="text-xs text-gray-400">{{ __('admin.assign_links_type.no_guess') }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 align-top">
                                <form method="POST" action="{{ route('admin.outils.assign-links-type.update') }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $ligne['user']->id }}">
                                    <input type="hidden" name="index" value="{{ $ligne['index'] }}">
                                    <input type="hidden" name="url" value="{{ $ligne['url'] }}">
                                    <input type="hidden" name="type" value="{{ $ligne['type'] }}">
                                    <select name="nouveau_type" aria-label="{{ __('admin.assign_links_type.col_new') }}"
                                            class="rounded-lg border-gray-300 py-1 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                                        @foreach(\App\Support\ProfileLinks::types() as $clef => $type)
                                            <option value="{{ $clef }}" @selected($clef === ($ligne['devine'] ?? $ligne['type']))>{{ __($type['label']) }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1 text-sm font-medium text-gray-700 hover:border-indigo-400 hover:text-indigo-600 dark:border-gray-600 dark:text-gray-200">
                                        {{ __('admin.assign_links_type.fix_submit') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $lignes->links() }}</div>
    @endif
</x-admin-layout>
