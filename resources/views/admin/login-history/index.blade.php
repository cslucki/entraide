<x-admin-layout title="Historique de connexion">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Historique de connexion</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Connexions réussies des utilisateurs</p>
    </div>

    {{-- TASK-1938 C2 (demande Cyril, 07/12) — deux lectures du meme journal : chaque connexion, ou
         « Par personne » (classement sur 7 / 30 / 90 jours), suite de la carte « Qui se connecte le
         plus (30 jours) » du tableau de bord. --}}
    <nav class="mb-5 flex gap-2" data-login-history-tabs>
        <a href="{{ route('admin.stats.login-history', request()->only(['search', 'organization_id', 'device'])) }}"
           class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $parPersonne ? 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' : 'bg-indigo-600 text-white' }}">Toutes les connexions</a>
        <a href="{{ route('admin.stats.login-history', request()->only(['search', 'organization_id', 'device']) + ['vue' => 'personnes', 'jours' => $jours]) }}"
           class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $parPersonne ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' }}" data-login-history-tab-people>Par personne</a>
    </nav>

    {{-- TASK-1812 correctif 10 (demande de Cyril) — des compteurs par type
         d'appareil, nombre ET pourcentage : desktop, smartphone Android,
         smartphone iOS, tablette, autre.

         Calcules sur la recherche et l'Organisation deja filtrees, mais
         JAMAIS sur le filtre d'appareil lui-meme (voir
         `AdminController::statistiquesAppareils()`) : afficher cette
         repartition alors qu'on a deja choisi « Smartphone » rendrait
         toujours 100 %, un chiffre vrai par construction et donc muet.

         Absent du DOM si le journal filtre est vide : une rangee de
         pourcentages a 0 % partout n'apprend rien. --}}
    @if(!empty($deviceStats))
    <div class="mb-5">
        <h2 class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 mb-2">{{ __('admin.device_stats_title') }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3" data-login-device-stats>
            {{-- TASK-1939 point 1 — chaque compteur filtre la liste sur son appareil, en gardant
                 recherche, Organisation et vue ; le compteur actif est cerne. --}}
            @foreach($deviceStats as $stat)
            <a href="{{ route('admin.stats.login-history', request()->only(['search', 'organization_id', 'vue', 'jours']) + ['device' => $stat['cle']]) }}"
               class="relative overflow-hidden rounded-xl border bg-white dark:bg-gray-800 px-4 py-3 shadow-sm transition hover:border-indigo-400 hover:shadow {{ $currentDevice === $stat['cle'] ? 'border-indigo-500 ring-2 ring-indigo-500/40' : 'border-gray-200 dark:border-gray-700' }}"
               @if($currentDevice === $stat['cle']) aria-current="true" @endif
               data-login-device-stat="{{ $stat['cle'] }}">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400 truncate mb-1">{{ $stat['libelle'] }}</p>
                <p class="text-2xl font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ number_format($stat['total'], 0, ',', ' ') }}</p>
                <p class="text-xs text-gray-400 dark:text-gray-500 tabular-nums">{{ number_format($stat['pourcentage'], 1, ',', ' ') }} %</p>
            </a>
            @endforeach
        </div>
    </div>
    @endif

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="Nom ou email..."
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        <select name="organization_id" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">Toutes les organisations</option>
            @foreach($organizations as $org)
            <option value="{{ $org->id }}" {{ request('organization_id') == $org->id ? 'selected' : '' }}>
                {{ $org->name }}
            </option>
            @endforeach
        </select>
        {{-- TASK-1694 bug AK — le menu de filtre par appareil.
             Quatre choix et non deux : les donnees reelles portent des
             connexions `curl` et `Symfony`, que ranger dans « ordinateur »
             serait faux. --}}
        <select name="device" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm"
                data-login-device-filter>
            <option value="">{{ __('admin.device_all') }}</option>
            @foreach($deviceKinds as $_kind)
                <option value="{{ $_kind->value }}" @selected($currentDevice === $_kind->value)>{{ __($_kind->labelKey()) }}</option>
                {{-- TASK-1939 point 1 — le detail Android / iOS des compteurs, choisissable ici aussi. --}}
                @if($_kind === \App\Support\Devices\DeviceKind::Phone)
                    @foreach(['phone_android', 'phone_ios'] as $_cle)
                        <option value="{{ $_cle }}" @selected($currentDevice === $_cle)>— {{ __('admin.device_stat_'.$_cle) }}</option>
                    @endforeach
                @endif
            @endforeach
        </select>
        @if($parPersonne)
        <input type="hidden" name="vue" value="personnes">
        <select name="jours" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm" data-login-history-days>
            @foreach([7, 30, 90] as $_j)
                <option value="{{ $_j }}" @selected($jours === $_j)>{{ $_j }} derniers jours</option>
            @endforeach
        </select>
        @endif
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">Filtrer</button>
        @if(request()->hasAny(['search', 'organization_id', 'sort', 'device']))
        <a href="{{ route('admin.stats.login-history', $parPersonne ? ['vue' => 'personnes'] : []) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-700">Effacer</a>
        @endif
    </form>

    @if($parPersonne)
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden" data-login-history-people>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700 text-left text-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                <tr>
                    <th class="px-4 py-3">Utilisateur</th>
                    <th class="px-4 py-3">Organisation</th>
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
                                <a href="{{ route('admin.stats.login-history.user', $membre) }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600 truncate">{{ $membre->fullName }}</a>
                                <p class="text-xs text-gray-500 truncate">{{ $membre->email }}</p>
                            </div>
                        </div>
                        @else
                        <p class="font-medium text-gray-500 dark:text-gray-400 italic">{{ __('admin.login_history_deleted_account') }}</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $membre?->organization?->name ?? '—' }}</td>
                    <td class="px-4 py-3 text-right font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ $ligne->logins }}</td>
                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($ligne->derniere)->format('d/m/Y H:i') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" class="px-4 py-8 text-center text-sm text-gray-400">Aucune connexion sur cette période.</td>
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
                        <a href="{{ route('admin.stats.login-history', array_merge(request()->query(), ['sort' => 'user', 'direction' => request('sort') === 'user' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            Utilisateur
                            @if(request('sort') === 'user') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('admin.stats.login-history', array_merge(request()->query(), ['sort' => 'organization_id', 'direction' => request('sort') === 'organization_id' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            Organisation
                            @if(request('sort') === 'organization_id') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('admin.stats.login-history', array_merge(request()->query(), ['sort' => 'ip_address', 'direction' => request('sort') === 'ip_address' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            IP
                            @if(request('sort') === 'ip_address') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    {{-- TASK-1694 bug AK — la categorie AVANT la chaine brute : elle se lit
                         d'un coup d'oeil, et la chaine reste la pour qui veut verifier. --}}
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('admin.device_column') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Navigateur</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('admin.stats.login-history', array_merge(request()->query(), ['sort' => 'created_at', 'direction' => request('sort') === 'created_at' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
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
                            {{-- TASK-1712 — le compte peut avoir ete SUPPRIME.

                                `login_logs.user_id` est nullable et sa cle etrangere est en
                                `ON DELETE SET NULL` (migration du 24/09) : l'historique de
                                connexion survit deliberement au compte, c'est une trace. Ces
                                quatre lectures n'avaient aucune garde, et la PROD rendait 500
                                des la page 1 — son deuxieme enregistrement le plus recent est
                                orphelin. Le defaut etait identique en DEV, simplement repousse
                                en page 4 par l'ordre des donnees.

                                La ligne est CONSERVEE, pas masquee : un historique dont on
                                retire des lignes n'est plus un historique. L'IP, la date et
                                l'appareil restent lisibles, et l'identifiant brut permet de
                                relier l'evenement a une suppression. --}}
                            @if($log->user)
                            <img src="{{ $log->user->avatar_url }}" class="w-8 h-8 rounded-full flex-shrink-0" alt="">
                            <div class="min-w-0">
                                <a href="{{ route('admin.stats.login-history.user', $log->user) }}" class="font-medium text-gray-900 dark:text-gray-100 hover:text-indigo-600 truncate">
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
                    {{-- TASK-1694 bug AL — le SLUG plutot que le nom.
                         Demande de Cyril : « ainsi on gagne de la place ». Le nom
                         complet poussait les colonnes voisines, et la colonne
                         « Appareil » du bug AK vient d'en ajouter une.

                         Le nom reste accessible en INFOBULLE : un slug est court
                         mais pas toujours parlant, et le perdre entierement
                         obligerait a aller le chercher ailleurs. --}}
                    <td class="px-4 py-3">
                        @if($log->organization)
                        <span class="text-xs font-mono text-indigo-600 dark:text-indigo-400"
                              title="{{ $log->organization->name }}"
                              data-login-organization="{{ $log->organization->slug }}">{{ $log->organization->slug }}</span>
                        @else
                        <span class="text-xs text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="text-xs text-gray-600 dark:text-gray-400 font-mono">{{ $log->ip_address ?? '—' }}</span>
                    </td>
                    @php($_device = \App\Support\Devices\DeviceKind::fromUserAgent($log->user_agent))
                    <td class="px-4 py-3 whitespace-nowrap text-xs">
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-medium {{ match($_device) {
                                \App\Support\Devices\DeviceKind::Phone => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
                                \App\Support\Devices\DeviceKind::Tablet => 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
                                \App\Support\Devices\DeviceKind::Desktop => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200',
                                default => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                            } }}"
                              data-login-device="{{ $_device->value }}">
                            {{ __($_device->labelKey()) }}
                        </span>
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
                    <td colspan="6" class="px-4 py-8 text-center text-sm text-gray-400">Aucune connexion enregistrée.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($loginLogs->hasPages())
    <div class="mt-4">{{ $loginLogs->withQueryString()->links() }}</div>
    @endif
    @endif
</x-admin-layout>
