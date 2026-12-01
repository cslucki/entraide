<x-org-admin-layout :title="__('navigation.org_admin_loops')" :organization="$organization">
    {{-- TASK-1725 (demande Cyril, 29/10) — « on ne peut pas creer de boucle
         depuis /org/{org}/admin/loops ». Il n'y avait pas seulement aucun
         bouton : la ROUTE n'existait pas. Le voici, avec elle.

         Pose dans l'en-tete, a droite du titre, et non au-dessus du tableau :
         c'est l'action principale de cet ecran, pas un filtre. --}}
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('navigation.org_admin_loops') }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('navigation.org_admin_manage_loops') }}</p>
        </div>
        <a href="{{ route('organization.admin.loops.create', ['organization' => $organization->slug]) }}"
           data-marqueur="creer-boucle"
           class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-indigo-700">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
            </svg>
            {{ __('admin.org_admin_loop_create_cta') }}
        </a>
    </div>

    <form method="GET" class="mb-5 flex flex-wrap gap-3">
        <input type="text" name="search" value="{{ request('search') }}" placeholder="{{ __('navigation.org_admin_search_loop') }}"
            class="flex-1 min-w-48 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
        @if($typeOptions->count() > 1)
            <select name="type" data-marqueur="filtre-type" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ __('admin.org_loops_all_types') }}</option>
                @foreach($typeOptions as $valeur => $libelle)
                    <option value="{{ $valeur }}" @selected($selectedType === $valeur)>{{ $libelle }}</option>
                @endforeach
            </select>
        @endif
        <select name="status" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
            <option value="">{{ __('navigation.org_admin_loops_all') }}</option>
            <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>{{ __('navigation.org_admin_loops_active') }}</option>
            <option value="archived" {{ request('status') === 'archived' ? 'selected' : '' }}>{{ __('navigation.org_admin_loops_archived') }}</option>
        </select>
        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm hover:bg-indigo-700">{{ __('navigation.org_admin_filter') }}</button>
        @if(request()->hasAny(['search', 'status', 'type']))
        <a href="{{ route('organization.admin.loops', $organization) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-sm text-gray-600 dark:text-gray-400">{{ __('navigation.org_admin_clear') }}</a>
        @endif
    </form>

    {{-- TASK-1913 C5 — comme `/admin/loops` : le total de l'Organization et la
         carte des demandes d'adhesion (bornee a l'Organization, liens vers SES
         routes). --}}
    <p class="mb-3 text-xs text-gray-500 dark:text-gray-400" data-marqueur="total-boucles">
        {{ trans_choice('admin.org_loops_total', $totalLoops, ['count' => $totalLoops]) }}
    </p>
    <x-admin.demandes-adhesion :demandes="$demandesDAdhesion" :organization-id="$organization->id" :organisation-admin="$organization" class="mb-6" />

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
        <x-admin-table>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_name') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_type') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_status') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_visibility') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_creator') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_date') }}</th>
                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('navigation.org_admin_table_actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($loops as $boucle)
                <tr class="{{ $boucle->isArchived() ? 'opacity-50' : '' }}">
                    <td data-label="{{ __('navigation.org_admin_table_name') }}" data-title class="px-4 py-3">
                        <p class="font-medium text-gray-900 dark:text-gray-100">{{ $boucle->name }}</p>
                        <p class="text-xs text-gray-500">{{ $boucle->slug }}</p>
                        @if(($demandesParBoucle[$boucle->id] ?? 0) > 0)
                            <p class="mt-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200" data-marqueur="demandes-par-boucle">
                                {{ trans_choice('admin.org_loops_pending_requests', $demandesParBoucle[$boucle->id], ['count' => $demandesParBoucle[$boucle->id]]) }}
                            </p>
                        @endif
                        <p class="mt-1 flex flex-wrap items-center gap-x-2 text-[10px] text-gray-400">
                            <span>{{ $boucle->active_members_count }} membre{{ $boucle->active_members_count !== 1 ? 's' : '' }}</span>
                            <span>· {{ $boucle->invitations_count }} {{ mb_strtolower(__('loops.invitations_sent_count')) }}@if($boucle->pending_invitations_count) ({{ $boucle->pending_invitations_count }} en attente)@endif</span>
                            <span class="cursor-help" title="{{ $boucle->cards->where('enabled', true)->map->label()->implode(', ') ?: '—' }}">
                                · {{ $boucle->cards->where('enabled', true)->count() }} {{ mb_strtolower(__('loops.cards_linked')) }}
                            </span>
                        </p>
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_type') }}" class="px-4 py-3 text-xs text-gray-600 dark:text-gray-400">
                        {{ app(\App\Support\Loops\LoopTypeRegistry::class)->label($boucle->type, $organization) }}
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_status') }}" class="px-4 py-3">
                        @php
                            $sc = $boucle->isActive() ? 'bg-green-100 dark:bg-green-900/40 text-green-700 dark:text-green-300'
                                : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400';
                        @endphp
                        <span class="px-2 py-0.5 rounded text-xs {{ $sc }}">{{ __("navigation.org_admin_loops_label_{$boucle->status}") }}</span>
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_visibility') }}" class="px-4 py-3 text-xs text-gray-600 dark:text-gray-400 capitalize">{{ $boucle->visibility }}</td>
                    <td data-label="{{ __('navigation.org_admin_table_creator') }}" class="px-4 py-3">
                        @if($boucle->creator)
                        <a href="{{ route('profile.show', $boucle->creator->profileRouteKey()) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline text-xs">{{ $boucle->creator->full_name }}</a>
                        @else
                        <span class="text-xs text-gray-400">—</span>
                        @endif
                    </td>
                    <td data-label="{{ __('navigation.org_admin_table_date') }}" class="px-4 py-3 text-xs text-gray-500">{{ $boucle->created_at->format('d/m/Y') }}</td>
                    <td data-label="{{ __('navigation.org_admin_table_actions') }}" data-actions class="px-4 py-3">
                        {{-- TASK-1926 C6 — des boutons, plus des liens soulignes ;
                             « Archiver » n'avait aucune couleur de texte : illisible
                             en mode sombre. --}}
                        <div class="flex flex-wrap items-center gap-2">
                            <x-admin.bouton-action icone="modifier" :href="route('organization.admin.loops.edit', ['organization' => $organization->slug, 'loop' => $boucle->id])">Modifier</x-admin.bouton-action>
                            {{-- TASK-1913 C5 — les outils (Cards) de la Boucle, en un clic. --}}
                            <x-admin.bouton-action icone="outils" data-marqueur="outils-boucle" :href="route('organization.admin.loops.configure', ['organization' => $organization->slug, 'loop' => $boucle->id])">{{ __('admin.org_loops_tools') }}</x-admin.bouton-action>
                            {{-- The workspace requires an active membership, with no
                                 administrator bypass: offered to a non-member it only
                                 produced a 404. --}}
                            @can('viewWorkspace', $boucle)
                                <x-admin.bouton-action variante="neutre" icone="ouvrir" :href="$boucle->workspaceUrl()">Workspace</x-admin.bouton-action>
                            @endcan
                            <form method="POST" action="{{ route('organization.admin.loops.toggle-active', [$organization, $boucle]) }}" class="inline">
                                @csrf
                                @method('PATCH')
                                <x-admin.bouton-action variante="neutre" :icone="$boucle->isActive() ? 'archiver' : 'reactiver'" onclick="return confirm('{{ $boucle->isActive() ? __('navigation.org_admin_confirm_archive') : __('navigation.org_admin_confirm_reactivate') }}')">
                                    {{ $boucle->isActive() ? __('navigation.org_admin_archive_loop') : __('navigation.org_admin_reactivate_loop') }}
                                </x-admin.bouton-action>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td data-empty colspan="7" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('navigation.org_admin_no_loops') }}</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </x-admin-table>
    </div>

    @if($loops->hasPages())
    <div class="mt-4">{{ $loops->withQueryString()->links() }}</div>
    @endif
</x-org-admin-layout>
