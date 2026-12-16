<x-admin-layout title="Appli installée">
    {{-- TASK-1950 C11 (demande Cyril, 11/12) — appareils qui utilisent BouclePro en appli. --}}
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Appli installée</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
            Une ligne par appareil : appli Google Play ou site installé depuis le navigateur.
            Après {{ $jours }} jours sans usage, l’appli est probablement désinstallée et les emails de notification reviennent.
        </p>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5" data-app-stats-compteurs>
        @foreach([
            'appareils' => 'Appareils',
            'membres' => 'Membres',
            'actifs' => 'Utilisés depuis moins de '.$jours.' jours',
            'push' => 'Push actif',
        ] as $cle => $libelle)
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-4 py-3" data-app-stat="{{ $cle }}">
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $libelle }}</p>
                <p class="text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $compteurs[$cle] }}</p>
            </div>
        @endforeach
    </div>

    <form method="GET" class="flex flex-wrap gap-3 mb-5" data-app-stats-filtres>
        <select name="organization_id" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">Toutes les Organisations</option>
            @foreach($organisations as $org)
                <option value="{{ $org->id }}" @selected($organisationId === (string) $org->id)>{{ $org->name }}</option>
            @endforeach
        </select>
        <select name="source" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">Toutes les sources</option>
            <option value="play" @selected($source === 'play')>Appli Google Play</option>
            <option value="pwa" @selected($source === 'pwa')>Site installé</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-medium hover:bg-indigo-700">Filtrer</button>
    </form>

    @if($appareils->isEmpty())
        <p class="rounded-xl border border-dashed border-gray-300 dark:border-gray-600 px-4 py-6 text-sm text-gray-500 dark:text-gray-400" data-app-stats-vide>
            Aucun appareil pour ces filtres. Un appareil apparaît ici dès qu’un membre ouvre BouclePro en appli.
        </p>
    @else
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full text-sm" data-app-stats-table>
                <thead class="bg-gray-50 dark:bg-gray-800 text-left text-xs text-gray-500 dark:text-gray-400">
                    <tr>
                        <th class="px-4 py-2">Membre</th>
                        <th class="px-4 py-2">Organisation</th>
                        <th class="px-4 py-2">Source</th>
                        <th class="px-4 py-2">Appareil</th>
                        <th class="px-4 py-2">Première utilisation</th>
                        <th class="px-4 py-2">Dernière utilisation</th>
                        <th class="px-4 py-2">Push</th>
                        <th class="px-4 py-2">État</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700 bg-white dark:bg-gray-900 text-gray-800 dark:text-gray-200">
                    @foreach($appareils as $appareil)
                        <tr data-app-device="{{ $appareil->id }}">
                            <td class="px-4 py-2">{{ trim($appareil->first_name.' '.$appareil->user_name) }}</td>
                            <td class="px-4 py-2">{{ $appareil->organization_name ?? '—' }}</td>
                            <td class="px-4 py-2">{{ $appareil->source === 'play' ? 'Appli Google Play' : 'Site installé' }}</td>
                            <td class="px-4 py-2">{{ $appareil->model ?: ($appareil->platform ?: 'Inconnu') }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $appareil->first_seen_at->format('d/m/Y') }}</td>
                            <td class="px-4 py-2 whitespace-nowrap">{{ $appareil->last_seen_at->format('d/m/Y') }}</td>
                            <td class="px-4 py-2">{{ $appareil->push_subscription_id ? 'Actif' : 'Non' }}</td>
                            <td class="px-4 py-2">
                                @if($appareil->estActif())
                                    <span class="text-emerald-700 dark:text-emerald-400">Utilisée</span>
                                @else
                                    <span class="text-amber-700 dark:text-amber-400">Probablement désinstallée</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $appareils->links() }}</div>
    @endif
</x-admin-layout>
