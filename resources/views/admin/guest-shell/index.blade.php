<x-admin-layout :title="__('admin.guest_shell_observability_title')">
    {{-- TASK-1438 — SW-10 : observabilite plateforme du Shell Welcome (Shell Welcome V3 §17). Jamais un contenu de conversation. --}}
    @php
        $cost = static fn (?float $value): string => $value === null ? '—' : '$'.number_format($value, 4);
    @endphp
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('admin.guest_shell_observability_title') }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('admin.guest_shell_observability_hint') }}</p>
        </div>
        <form method="GET" action="{{ route('admin.guest-shell') }}" class="flex flex-wrap items-end gap-2 text-sm" data-guest-shell-filters>
            <label class="block"><span class="block text-xs text-gray-500 dark:text-gray-400 mb-1">{{ __('ai.consumption_console_from') }}</span><input type="date" name="from" value="{{ $filters->from->format('Y-m-d') }}" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100"></label>
            <label class="block"><span class="block text-xs text-gray-500 dark:text-gray-400 mb-1">{{ __('ai.consumption_console_to') }}</span><input type="date" name="to" value="{{ $filters->to->subSecond()->format('Y-m-d') }}" class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100"></label>
            <button type="submit" class="px-4 py-1.5 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700">{{ __('ai.consumption_console_filter') }}</button>
            <a href="#guest-shell-settings" class="px-3 py-1.5 text-indigo-600 dark:text-indigo-400 hover:underline">{{ __('admin.guest_shell_observability_policies') }}</a>
        </form>
    </div>

    <section class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3 mb-6" data-guest-shell-totals>
        @foreach([
            'known_cost_usd' => $cost($totals['known_cost_usd']),
            'cost_unknown' => $totals['cost_unknown'],
            'invocations' => $totals['invocations'],
            'failed' => $totals['failed'],
            'visitors' => $totals['visitors'],
            'conversations' => $totals['conversations'],
            'visitor_messages' => $totals['visitor_messages'],
            'accounts_claimed' => $totals['accounts_claimed'],
            'organizations_active' => $totals['organizations_active'].' / '.$totals['organizations_enabled'],
        ] as $key => $value)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4" data-guest-shell-total="{{ $key }}" data-guest-shell-value="{{ is_numeric($totals[$key] ?? null) ? $totals[$key] : '' }}">
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.guest_shell_metric_'.$key) }}</div>
            <div class="text-2xl font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ $value }}</div>
        </div>
        @endforeach
    </section>
    <p class="text-xs text-gray-500 dark:text-gray-400 mb-4" data-guest-shell-period>{{ __('ai.economy_period_label', ['from' => $filters->from->format('d/m/Y'), 'to' => $filters->to->subSecond()->format('d/m/Y')]) }} — {{ __('admin.guest_shell_units_hint') }}</p>

    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr>
                    @foreach(['organization', 'state', 'visitors', 'conversations', 'visitor_messages', 'invocations', 'failed', 'known_cost_usd', 'cost_unknown', 'cost_per_conversation', 'accounts_claimed'] as $col)
                    <th class="px-3 py-3 text-left text-xs font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide whitespace-nowrap">{{ __('admin.guest_shell_col_'.$col) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($organizations as $row)
                @php
                    $u = $row['usage'];
                    $st = strtolower($row['state']);
                    // TASK-1470 : le MEME diagnostic que /admin/ai-config, par la meme
                    // autorite de presentation. Ce cockpit disait la cause sans jamais
                    // dire le geste.
                    $diag = \App\Support\GuestShell\GuestShellDiagnosis::fromStatusAndReasons($row['state'], $row['reasons']);
                @endphp
                <tr data-guest-shell-org="{{ $row['organization']->slug }}" data-guest-shell-state="{{ $st }}">
                    <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900 dark:text-gray-100">{{ $row['organization']->name }}</td>
                    <td class="px-3 py-2 whitespace-nowrap">
                        <span class="px-2 py-0.5 rounded text-xs font-semibold {{ \App\Support\GuestShell\GuestShellDiagnosis::badgeClasses($diag['tone']) }}" data-guest-shell-diag="{{ $diag['key'] }}">{{ $diag['label'] }}</span>
                        @if($diag['cause'] !== null)<div class="text-[11px] text-gray-500 dark:text-gray-400 mt-0.5" data-guest-shell-diag-cause>{{ $diag['cause'] }}</div>@endif
                        @if($diag['action'] !== null)<div class="text-[11px] font-medium text-gray-800 dark:text-gray-200 mt-0.5" data-guest-shell-diag-action>&rarr; {{ $diag['action'] }}</div>@endif
                        @if($diag['technical'] !== null)<div class="text-[11px] font-mono text-gray-400 mt-0.5" data-guest-shell-diag-technical>{{ __('admin.guest_shell_diag_technical') }} {{ $diag['technical'] }}</div>@endif
                    </td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="visitors">{{ $u['visitors'] }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="conversations">{{ $u['conversations'] }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="visitor_messages">{{ $u['visitor_messages'] }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="invocations">{{ $u['invocations'] }} <span class="text-xs text-gray-400">({{ $u['success'] }} ✓)</span></td>
                    <td class="px-3 py-2 tabular-nums {{ $u['failed'] > 0 ? 'text-red-600 dark:text-red-400 font-semibold' : '' }}" data-guest-shell-cell="failed">{{ $u['failed'] }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="known_cost_usd">{{ $cost($u['known_cost_usd']) }}</td>
                    <td class="px-3 py-2 tabular-nums {{ $u['cost_unknown'] > 0 ? 'text-amber-600 dark:text-amber-400 font-semibold' : '' }}" data-guest-shell-cell="cost_unknown">{{ $u['cost_unknown'] }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="cost_per_conversation">{{ $cost($row['cost_per_conversation']) }}</td>
                    <td class="px-3 py-2 tabular-nums" data-guest-shell-cell="accounts_claimed">{{ $u['accounts_claimed'] }}</td>
                </tr>
                @empty
                <tr><td colspan="11" class="px-3 py-6 text-center text-sm text-gray-500" data-guest-shell-empty>{{ __('admin.guest_shell_observability_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- TASK-1500 — regler depuis le cockpit. TASK-1929 correctif 2 : le
         reglage vit sur « IA par Organization » ; ce cockpit garde le RESUME
         (repris de la page `shell-welcome-config`, supprimee) et un renvoi par
         Organization. --}}
    <section id="guest-shell-settings" class="mt-8 scroll-mt-24" data-guest-shell-settings>
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ __('admin.guest_shell_config') }}</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('admin.guest_shell_config_hint') }}</p>
            </div>
        </div>
        @if(session('success'))
            <div class="mb-3 rounded-lg border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-3 py-2 text-sm text-emerald-800 dark:text-emerald-200" data-guest-shell-saved>{{ session('success') }}</div>
        @endif
        {{-- TASK-1929 correctif 2 (decision Q9) : un seul formulaire par reglage.
             La politique Shell Welcome se regle sur « IA par Organization » ;
             ce cockpit garde la lecture et renvoie a la page de chaque
             Organization. --}}
        @php
            // TASK-1474 : le RESUME. Aucune logique economique nouvelle — on
            // compte les diagnostics que `GuestShellDiagnosis` produit deja,
            // Organization par Organization. Le plafond plateforme est lu par
            // l'autorite qui le detient, jamais reinterprete ici.
            $_diagnoses = collect($organizations)->mapWithKeys(fn ($row) => [$row['organization']->id => \App\Support\GuestShell\GuestShellDiagnosis::for($guestShellStates[$row['organization']->id])]);
            $_summary = [
                'ready' => $_diagnoses->where('tone', \App\Support\GuestShell\GuestShellDiagnosis::TONE_READY)->count(),
                'disabled' => $_diagnoses->where('tone', \App\Support\GuestShell\GuestShellDiagnosis::TONE_NEUTRAL)->count(),
                'action' => $_diagnoses->where('tone', \App\Support\GuestShell\GuestShellDiagnosis::TONE_ACTION)->count(),
                'budget' => $_diagnoses->where('tone', \App\Support\GuestShell\GuestShellDiagnosis::TONE_BUDGET)->count(),
            ];
            $_platformCeiling = \App\Services\GuestShell\GuestShellPolicyService::platformCeilingUsd();
            // La teinte dit le SENS d'un chiffre, et seulement quand il est non nul.
            $_tileTone = [
                'ready' => $_summary['ready'] > 0 ? 'border-emerald-200 dark:border-emerald-500/30 bg-emerald-50/60 dark:bg-emerald-500/5' : '',
                'action' => $_summary['action'] > 0 ? 'border-amber-300 dark:border-amber-500/40 bg-amber-50/70 dark:bg-amber-500/5' : '',
                'budget' => $_summary['budget'] > 0 ? 'border-rose-200 dark:border-rose-500/30 bg-rose-50/60 dark:bg-rose-500/5' : '',
                'disabled' => '',
            ];
        @endphp
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-4" data-guest-shell-summary>
            @foreach($_summary as $_key => $_count)
                <div class="rounded-xl border border-gray-200 dark:border-gray-700 px-4 py-3 {{ $_tileTone[$_key] }}" data-guest-shell-summary-item="{{ $_key }}" data-guest-shell-summary-value="{{ $_count }}">
                    <div class="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('admin.guest_shell_summary_'.$_key) }}</div>
                    <div class="mt-1 text-2xl font-bold tabular-nums leading-none text-gray-900 dark:text-gray-100">{{ $_count }}</div>
                </div>
            @endforeach
            <div class="rounded-xl border px-4 py-3 {{ $_platformCeiling === null ? 'border-amber-300 dark:border-amber-500/40 bg-amber-50/70 dark:bg-amber-500/5' : 'border-gray-200 dark:border-gray-700' }}" data-guest-shell-summary-item="platform_ceiling" data-guest-shell-summary-value="{{ $_platformCeiling === null ? 'unset' : 'set' }}">
                <div class="text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('admin.guest_shell_summary_platform_ceiling') }}</div>
                <div class="mt-1 text-base font-semibold tabular-nums leading-tight {{ $_platformCeiling === null ? 'text-amber-700 dark:text-amber-300' : 'text-gray-900 dark:text-gray-100' }}">{{ $_platformCeiling === null ? __('admin.guest_shell_summary_ceiling_unset') : number_format($_platformCeiling, 2).' USD' }}</div>
            </div>
        </div>
        <ul class="flex flex-wrap gap-2">
            @foreach($organizations as $row)
                @php $_diag = $_diagnoses[$row['organization']->id]; @endphp
                <li>
                    <a href="{{ route('admin.ai-config-organisation', $row['organization']) }}#guest-shell-{{ $row['organization']->slug }}" data-guest-shell-configure-link="{{ $row['organization']->slug }}"
                       class="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:border-indigo-400 hover:text-indigo-600 dark:border-gray-700 dark:text-gray-200">
                        {{ $row['organization']->name }}
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ \App\Support\GuestShell\GuestShellDiagnosis::badgeClasses($_diag['tone']) }}" data-guest-shell-diag="{{ $_diag['key'] }}">{{ $_diag['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
</x-admin-layout>
