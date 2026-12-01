{{-- TASK-1928 lot 4 — l'apercu du lot : la liste EXACTE de ce que l'ecriture
     changera. Rien n'est ecrit ici ; l'ecriture part apres une case cochee,
     et revérifie chaque lien sous verrou. --}}
<x-admin-layout :title="__('admin.assign_links_type.preview_title')">
    <div class="mb-4">
        <a href="{{ route('admin.outils.assign-links-type') }}" class="text-sm text-indigo-600 dark:text-indigo-400 underline">{{ __('admin.assign_links_type.back') }}</a>
    </div>

    @if($errors->any())
        <div class="mb-4 p-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-lg text-sm text-red-700 dark:text-red-300">
            @foreach($errors->all() as $erreur)<p>{{ $erreur }}</p>@endforeach
        </div>
    @endif

    @if($changements->isEmpty())
        <div class="rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400" data-assign-links-preview-empty>
            {{ __('admin.assign_links_type.preview_empty') }}
        </div>
    @else
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            <p class="font-semibold">{{ __('admin.assign_links_type.preview_count', ['count' => $changements->count()]) }}</p>
            <p class="mt-1">{{ __('admin.assign_links_type.preview_lead') }}</p>
        </div>

        <div class="mb-6 bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_member') }}</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_organization') }}</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_url') }}</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_type') }}</th>
                        <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('admin.assign_links_type.col_new') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($changements as $ligne)
                        <tr data-assign-links-change="{{ $ligne['user']->id }}:{{ $ligne['index'] }}">
                            <td class="px-3 py-2 align-top text-gray-900 dark:text-gray-100">
                                {{ trim($ligne['user']->first_name.' '.$ligne['user']->name) ?: $ligne['user']->email }}
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $ligne['user']->email }}</div>
                            </td>
                            <td class="px-3 py-2 align-top text-gray-700 dark:text-gray-300">{{ $ligne['organisation'] !== '' ? $ligne['organisation'] : '—' }}</td>
                            <td class="px-3 py-2 align-top max-w-xs break-all text-gray-700 dark:text-gray-300">{{ $ligne['url'] }}</td>
                            <td class="px-3 py-2 align-top text-gray-700 dark:text-gray-300">{{ \App\Support\ProfileLinks::libelle($ligne['type']) }}</td>
                            <td class="px-3 py-2 align-top font-semibold text-gray-900 dark:text-gray-100">{{ \App\Support\ProfileLinks::libelle($ligne['devine']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('admin.outils.assign-links-type.apply') }}" x-data="{ confirme: false }">
            @csrf
            <input type="hidden" name="changements" value="{{ json_encode($charge) }}">

            <label class="mb-4 flex items-center gap-2 text-sm font-semibold text-gray-800 dark:text-gray-200">
                <input type="checkbox" name="confirm" value="1" x-model="confirme" class="rounded border-gray-300 dark:border-gray-600">
                {{ __('admin.assign_links_type.preview_confirm') }}
            </label>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" :disabled="! confirme" data-assign-links-apply
                        class="inline-flex min-h-11 items-center rounded-lg bg-indigo-600 px-5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed">
                    {{ __('admin.assign_links_type.preview_submit') }}
                </button>
                <a href="{{ route('admin.outils.assign-links-type') }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-5 text-sm font-semibold text-gray-700 dark:border-gray-600 dark:text-gray-200">{{ __('admin.assign_links_type.back') }}</a>
            </div>
        </form>
    @endif
</x-admin-layout>
