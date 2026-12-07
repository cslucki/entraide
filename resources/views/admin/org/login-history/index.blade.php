<x-org-admin-layout title="Historique de connexion" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Historique de connexion</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Connexions réussies des utilisateurs de {{ $organization->name }}</p>
    </div>

    {{-- TASK-1938 C3 (demande Cyril, 07/12) — chaque connexion, ou « Par personne » (classement sur
         7 / 30 / 90 jours), suite de la carte « Qui se connecte le plus (30 jours) ». --}}
    <nav class="mb-5 flex gap-2" data-login-history-tabs>
        <a href="{{ route('organization.admin.stats.login-history', [$organization] + request()->only(['search'])) }}"
           class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $parPersonne ? 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' : 'bg-indigo-600 text-white' }}">Toutes les connexions</a>
        <a href="{{ route('organization.admin.stats.login-history', [$organization] + request()->only(['search']) + ['vue' => 'personnes', 'jours' => $jours]) }}"
           class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $parPersonne ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' }}" data-login-history-tab-people>Par personne</a>
    </nav>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Nom ou email..."
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        @if($parPersonne)
        <input type="hidden" name="vue" value="personnes">
        <select name="jours" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm" data-login-history-days>
            @foreach([7, 30, 90] as $_j)
                <option value="{{ $_j }}" @selected($jours === $_j)>{{ $_j }} derniers jours</option>
            @endforeach
        </select>
        @endif
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">Filtrer</button>
        @if(request()->hasAny(['search', 'sort']))
        <a href="{{ route('organization.admin.stats.login-history', $parPersonne ? [$organization, 'vue' => 'personnes'] : $organization) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">Effacer</a>
        @endif
    </form>

    @if($parPersonne)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden" data-login-history-people>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Utilisateur</th>
                    <th class="px-4 py-3 text-right">Connexions ({{ $jours }} j)</th>
                    <th class="px-4 py-3">Dernière connexion</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($personnes as $ligne)
                @php $membre = $membres->get($ligne->user_id); @endphp
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700" data-login-history-person>
                    <td class="px-4 py-3">
                        @if($membre)
                        <div class="flex items-center gap-3">
                            <img src="{{ $membre->avatar_url }}" class="w-8 h-8 rounded-full flex-shrink-0" alt="">
                            <div class="min-w-0">
                                <a href="{{ route('organization.admin.stats.login-history.user', [$organization, $membre]) }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600 truncate">{{ $membre->fullName }}</a>
                                <p class="text-xs text-gray-500 truncate">{{ $membre->email }}</p>
                            </div>
                        </div>
                        @else
                        <p class="font-medium text-gray-500 dark:text-gray-400 italic">{{ __('admin.login_history_deleted_account') }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ $ligne->logins }}</td>
                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($ligne->derniere)->format('d/m/Y H:i') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="3" class="px-4 py-8 text-center text-sm text-gray-400">Aucune connexion sur cette période.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($personnes->hasPages())
    <div class="mt-4">{{ $personnes->links() }}</div>
    @endif
    @else
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.stats.login-history', array_merge(request()->query(), [$organization, 'sort' => 'user', 'direction' => request('sort') === 'user' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            Utilisateur
                            @if(request('sort') === 'user') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.stats.login-history', array_merge(request()->query(), [$organization, 'sort' => 'ip_address', 'direction' => request('sort') === 'ip_address' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            IP
                            @if(request('sort') === 'ip_address') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Navigateur</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.stats.login-history', array_merge(request()->query(), [$organization, 'sort' => 'created_at', 'direction' => request('sort') === 'created_at' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            Date
                            @if(request('sort') === 'created_at') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($loginLogs as $log)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-3">
                            {{-- TASK-1712 — meme garde que la vue plateforme : le compte
                                peut avoir ete supprime, et `ON DELETE SET NULL` laisse la
                                ligne d'historique derriere lui. Voir le commentaire detaille
                                dans `admin/login-history/index.blade.php`. --}}
                            @if($log->user)
                            <img src="{{ $log->user->avatar_url }}" class="w-8 h-8 rounded-full flex-shrink-0" alt="">
                            <div class="min-w-0">
                                <a href="{{ route('organization.admin.stats.login-history.user', [$organization, $log->user]) }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600 truncate">
                                    {{ $log->user->fullName }}
                                </a>
                                <p class="text-xs text-gray-500 truncate">{{ $log->user->email }}</p>
                                <p class="text-xs text-gray-400 font-mono">{{ $log->user->id }}</p>
                            </div>
                            @else
                            <div class="w-8 h-8 rounded-full flex-shrink-0 bg-gray-200 dark:bg-gray-600 flex items-center justify-center" aria-hidden="true">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            </div>
                            <div class="min-w-0" data-login-history-deleted-account>
                                <p class="font-medium text-gray-500 dark:text-gray-400 italic truncate">{{ __('admin.login_history_deleted_account') }}</p>
                                <p class="text-xs text-gray-400">{{ __('admin.login_history_deleted_account_hint') }}</p>
                            </div>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <span class="text-xs text-gray-600 dark:text-gray-400 font-mono">{{ $log->ip_address ?? '—' }}</span>
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400 max-w-xs truncate" title="{{ $log->user_agent }}">
                        {{ $log->user_agent ? \Illuminate\Support\Str::limit($log->user_agent, 80) : '—' }}
                    </td>
                    <td class="px-4 py-3 text-xs text-gray-400 whitespace-nowrap">
                        {{ $log->created_at?->format('d/m/Y H:i') ?? '—' }}
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="px-4 py-8 text-center text-sm text-gray-400">Aucune connexion enregistrée.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($loginLogs->hasPages())
    <div class="mt-4">{{ $loginLogs->withQueryString()->links() }}</div>
    @endif
    @endif
</x-org-admin-layout>
