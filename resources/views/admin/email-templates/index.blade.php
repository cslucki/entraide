<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Templates d'emails
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg overflow-hidden">
                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">
                        Liste des templates
                    </h3>
                    <a href="{{ route('admin.email-templates.create') }}"
                       class="inline-flex items-center px-4 py-2 bg-indigo-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                        Créer un template
                    </a>
                </div>

                <div class="p-4 sm:p-6">
                    <form method="GET" class="mb-6">
                        <div class="flex flex-wrap gap-2">
                            <input type="text" name="search" value="{{ $search }}"
                                   placeholder="Rechercher par nom ou slug..."
                                   class="flex-1 min-w-[12rem] rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">

                            {{-- TASK-1694 bug AC — « toutes les organisations » est le
                                 DEFAUT, et « Global » une valeur du filtre : son absence
                                 veut dire « toutes », ce qui ne permettait pas de
                                 demander « seulement les Global ». --}}
                            <select name="organization_id"
                                    class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    data-emailer-scope-filter>
                                <option value="">{{ __('admin.all_organizations') }}</option>
                                <option value="{{ \App\Http\Controllers\Admin\AdminEmailTemplatesController::CIBLE_GLOBALE }}"
                                        @selected($currentScope === \App\Http\Controllers\Admin\AdminEmailTemplatesController::CIBLE_GLOBALE)>
                                    {{ __('admin.emailer_scope_global') }}
                                </option>
                                @foreach($organizations as $_org)
                                    <option value="{{ $_org->id }}" @selected($currentScope === $_org->id)>{{ $_org->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit"
                                    class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600">
                                Rechercher
                            </button>
                            @if($search || $currentScope !== '')
                                <a href="{{ route('admin.email-templates') }}"
                                   class="px-4 py-2 text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">
                                    Effacer
                                </a>
                            @endif
                        </div>
                    </form>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                <tr>
                                    {{-- TASK-1694 bug AC — la colonne vient AVANT le nom :
                                         deux lignes au meme nom pouvaient venir de deux
                                         Organizations, et rien ne les distinguait. --}}
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        {{ __('admin.organization') }}
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        Nom
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        Slug
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        Sujet
                                    </th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        Envois
                                    </th>
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($templates as $template)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            @if($template->organization)
                                                <a href="{{ route('admin.organizations.edit', $template->organization) }}"
                                                   class="font-mono text-indigo-600 dark:text-indigo-400 hover:underline"
                                                   data-emailer-row-scope="{{ $template->organization->slug }}">{{ $template->organization->slug }}</a>
                                            @else
                                                <span class="text-gray-400 italic" data-emailer-row-scope="global">{{ __('admin.global') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">
                                            {{-- TASK-1926 (Cyril, 01/12) — le nom mene a l'email en WYSIWYG. --}}
                                            <a href="{{ route('admin.email-templates.show', $template) }}"
                                               class="text-indigo-600 hover:underline dark:text-indigo-400" data-email-template-name-link>{{ $template->name }}</a>
                                            @if($template->locale)
                                                <span class="ml-1 inline-block rounded bg-gray-200 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ strtoupper($template->locale) }}</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 font-mono">
                                            {{ $template->slug }}
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300 max-w-xs truncate">
                                            {{ $template->subject }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                            {{ $template->logs_count ?? 0 }}
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <a href="{{ route('admin.email-templates.show', $template) }}"
                                               class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300 mr-3">
                                                Voir
                                            </a>
                                            <a href="{{ route('admin.email-templates.edit', $template) }}"
                                               class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300 mr-3">
                                                Modifier
                                            </a>
                                            <form method="POST" action="{{ route('admin.email-templates.destroy', $template) }}"
                                                  class="inline-block"
                                                  onsubmit="return confirm('Êtes-vous sûr de vouloir supprimer ce template ?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300">
                                                    Supprimer
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            Aucun template trouvé.
                                            <a href="{{ route('admin.email-templates.create') }}"
                                               class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                Créer le premier
                                            </a>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{ $templates->links() }}
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
