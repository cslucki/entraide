<x-org-admin-layout :title="__('navigation.org_admin_users')" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('navigation.org_admin_users') }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('navigation.org_admin_manage_users') }}</p>
    </div>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('navigation.org_admin_search_user') }}"
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        <select name="status" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">{{ __('navigation.org_admin_all_statuses') }}</option>
            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>{{ __('navigation.org_admin_user_status_active') }}</option>
            <option value="banned" {{ request('status') === 'banned' ? 'selected' : '' }}>{{ __('navigation.org_admin_user_status_banned') }}</option>
            <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>{{ __('navigation.org_admin_user_status_inactive') }}</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">{{ __('navigation.org_admin_filter') }}</button>
        @if(request()->hasAny(['search', 'status']))
        <a href="{{ route('organization.admin.users', $organization) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">{{ __('navigation.org_admin_clear') }}</a>
        @endif
    </form>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <x-admin-table>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'name', 'direction' => request('sort') === 'name' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_name') }}
                            @if(request('sort') === 'name') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'email', 'direction' => request('sort') === 'email' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_email') }}
                            @if(request('sort') === 'email') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'is_admin', 'direction' => request('sort') === 'is_admin' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_role') }}
                            @if(request('sort') === 'is_admin') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'points_balance', 'direction' => request('sort') === 'points_balance' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_points') }}
                            @if(request('sort') === 'points_balance') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'status', 'direction' => request('sort') === 'status' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_status') }}
                            @if(request('sort') === 'status') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        <a href="{{ route('organization.admin.users', array_merge(request()->query(), [$organization, 'sort' => 'created_at', 'direction' => request('sort') === 'created_at' && request('direction') === 'asc' ? 'desc' : 'asc'])) }}" class="hover:text-indigo-600 dark:hover:text-indigo-400">
                            {{ __('navigation.org_admin_table_joined') }}
                            @if(request('sort') === 'created_at') <span>{{ request('direction') === 'asc' ? '↑' : '↓' }}</span>@endif
                        </a>
                    </th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($users as $user)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 {{ $user->banned_at ? 'opacity-50' : '' }}">
                    <td data-label="{{ __('navigation.org_admin_table_name') }}" data-title class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <img src="{{ $user->avatar_url }}" class="w-7 h-7 rounded-full" alt="">
                            <span class="font-medium text-gray-900 dark:text-gray-100">{{ $user->fullName }}</span>
                        </div>
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_email') }}" class="px-4 py-3 text-xs text-gray-500">{{ $user->email }}</td>
                    <td data-label="{{ __('navigation.org_admin_table_role') }}" class="px-4 py-3">
                        <span class="px-2 py-0.5 rounded text-xs {{ $user->is_admin ? 'bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-300' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400' }}">
                            {{ $user->is_admin ? __('navigation.org_admin_role_admin') : __('navigation.org_admin_role_member') }}
                        </span>
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_points') }}" class="px-4 py-3 text-xs text-gray-500">{{ $user->points_balance ?? 0 }}</td>
                    <td data-label="{{ __('navigation.org_admin_table_status') }}" class="px-4 py-3">
                        {{-- TASK-1716 — un compte ferme par son proprietaire n'est pas
                             « banni ». L'ecran d'Organization le dit aussi, sinon
                             l'administrateur de tenant lit une sanction la ou il y a
                             une decision personnelle. --}}
                        @if($user->estFermeVolontairement())
                        <span class="px-2 py-0.5 rounded text-xs bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300"
                              title="{{ __('admin.users_closed_title') }}"
                              data-user-status-closed="{{ $user->id }}">{{ __('admin.users_closed_status') }}</span>
                        @elseif($user->banned_at)
                        <span class="px-2 py-0.5 rounded text-xs bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-300">{{ __('navigation.org_admin_user_status_banned') }}</span>
                        @else
                        <span class="px-2 py-0.5 rounded text-xs bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300">{{ __('navigation.org_admin_user_status_active') }}</span>
                        @endif
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_joined') }}" class="px-4 py-3 text-xs text-gray-500">{{ $user->created_at?->format('d/m/Y') ?? '—' }}</td>
                    <td data-label="{{ __('navigation.org_admin_table_actions') }}" data-actions class="px-4 py-3">
                        {{-- TASK-1416 (CRM-4) : un membre n'entre dans Relations que par decision explicite. --}}
                        <form method="POST" action="{{ route('organization.admin.crm.members.follow', [$organization, $user]) }}" class="inline">
                            @csrf
                            <button type="submit" data-crm-follow="{{ $user->id }}"
                                class="px-2 py-1 text-xs rounded border border-indigo-300 dark:border-indigo-700 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 mr-1">{{ __('crm.follow_member') }}</button>
                        </form>
                        {{-- TASK-1716 — le bouton disparait sur un compte ferme par son
                             proprietaire. C'etait un TOGGLE aveugle
                             (`banned_at ? null : now()`) : il s'affichait « Debannir »
                             et rouvrait le compte. Arbitrer une fermeture volontaire
                             n'est pas une prerogative de tenant — seul le SuperAdmin
                             dispose de « Reouvrir le compte ». Le controleur refuse
                             aussi, cote serveur. --}}
                        {{-- TASK-1938 C8 — « Se connecter sous », seulement si la regle du serveur le permet. --}}
                        @if(\App\Http\Controllers\Admin\OrgAdminController::refusConnexionSous($organization, $user, auth()->user()) === null)
                        <form method="POST" action="{{ route('organization.admin.users.login-as', [$organization, $user]) }}" class="inline">
                            @csrf
                            <button type="submit" data-org-login-as="{{ $user->id }}"
                                class="px-2 py-1 text-xs rounded border border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30 mr-1">{{ __('admin.login_as_action') }}</button>
                        </form>
                        @endif
                        @if(!$user->is_admin && !$user->estFermeVolontairement())
                        <form method="POST" action="{{ route('organization.admin.users.toggle-ban', [$organization, $user]) }}" class="inline">
                            @csrf
                            @method('PATCH')
                            <button type="submit" onclick="return confirm('{{ $user->banned_at ? __('navigation.org_admin_confirm_unban') : __('navigation.org_admin_confirm_ban') }}')"
                                class="px-2 py-1 text-xs rounded border {{ $user->banned_at ? 'border-green-300 dark:border-green-700 text-green-700 dark:text-green-300 hover:bg-green-50 dark:hover:bg-green-900/30' : 'border-red-300 dark:border-red-700 text-red-700 dark:text-red-300 hover:bg-red-50 dark:hover:bg-red-900/30' }}">
                                {{ $user->banned_at ? __('navigation.org_admin_unban_user') : __('navigation.org_admin_ban_user') }}
                            </button>
                        </form>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td data-empty colspan="7" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('navigation.org_admin_no_users') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </x-admin-table>
    </div>

    @if($users->hasPages())
    <div class="mt-4">{{ $users->withQueryString()->links() }}</div>
    @endif
</x-org-admin-layout>
