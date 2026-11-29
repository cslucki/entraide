<x-admin-layout :title="__('admin.loop_events_title')">
    {{-- TASK-1913 C10 — les Evenements de Boucle de TOUTES les Organizations.
         La liste reste legere : modifier, annuler et gerer les participants se
         font sur la page de l'Evenement (« Gerer »). --}}

    <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
        <div>
            <label for="organization_id" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('admin.loop_events_filter_organization') }}</label>
            <select name="organization_id" id="organization_id" data-marqueur="filtre-organisation"
                    onchange="this.form.loop_id.value = ''; this.form.submit()"
                    class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ __('admin.loop_events_all_organizations') }}</option>
                @foreach($organizations as $org)
                    <option value="{{ $org->id }}" @selected($organizationId === $org->id)>{{ $org->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="loop_id" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('admin.loop_events_filter_loop') }}</label>
            <select name="loop_id" id="loop_id" data-marqueur="filtre-boucle" onchange="this.form.submit()"
                    class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ __('admin.loop_events_all_loops') }}</option>
                @foreach($loops as $boucle)
                    <option value="{{ $boucle->id }}" @selected($loopId === $boucle->id)>{{ $boucle->name }}</option>
                @endforeach
            </select>
        </div>
        <a href="{{ route('admin.loop-events') }}" class="px-4 py-2 text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">{{ __('admin.loop_events_clear') }}</a>
    </form>

    <p class="mb-3 text-sm text-gray-500 dark:text-gray-400" data-marqueur="compte-evenements">
        {{ trans_choice('admin.loop_events_count', $events->total(), ['count' => $events->total()]) }}
    </p>

    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 bg-white dark:bg-gray-800">
            <thead class="bg-gray-50 dark:bg-gray-900/40">
                <tr class="text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                    <th class="px-4 py-3">{{ __('admin.loop_events_col_event') }}</th>
                    <th class="px-4 py-3">{{ __('admin.loop_events_col_date') }}</th>
                    <th class="px-4 py-3">{{ __('admin.loop_events_col_loop') }}</th>
                    <th class="px-4 py-3">{{ __('admin.loop_events_col_answers') }}</th>
                    <th class="px-4 py-3">{{ __('admin.loop_events_col_actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @forelse($events as $event)
                    @php $_reponses = $event->going_count + $event->maybe_count + $event->not_going_count; @endphp
                    <tr data-evenement="{{ $event->id }}" class="align-top {{ $event->isCancelled() ? 'opacity-60' : '' }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.loop-events.show', $event->id) }}" class="text-sm font-medium text-gray-900 hover:text-indigo-600 dark:text-gray-100">{{ $event->title }}</a>
                            <p class="mt-1 flex flex-wrap gap-x-2 text-xs text-gray-500 dark:text-gray-400">
                                @if($event->isCancelled())
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 font-semibold text-red-700 dark:bg-red-900/40 dark:text-red-300" data-marqueur="evenement-statut">{{ __('events.status_cancelled') }}</span>
                                @elseif($event->isPast())
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300" data-marqueur="evenement-statut">{{ __('admin.loop_events_status_past') }}</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300" data-marqueur="evenement-statut">{{ __('admin.loop_events_status_scheduled') }}</span>
                                @endif
                                <span>{{ __('events.format_'.$event->format) }}</span>
                                <span>· {{ $event->isOrganizationWide() ? __('events.agenda_create_visibility_organization') : __('events.agenda_create_visibility_loop') }}</span>
                            </p>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300 whitespace-nowrap">
                            {{ $event->startsAtLocal()->format('d/m/Y H:i') }}
                            <span class="block text-xs text-gray-400">{{ $event->timezone }}</span>
                        </td>
                        <td class="px-4 py-3 text-sm text-gray-600 dark:text-gray-300">
                            {{ $event->loop?->name ?? '—' }}
                            <span class="block text-xs text-gray-400">{{ $event->loop?->organization?->name ?? '—' }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap" data-marqueur="evenement-reponses">
                            {{ __('events.going_short') }} {{ $event->going_count }} · {{ __('events.maybe_short') }} {{ $event->maybe_count }} · {{ __('events.not_going_short') }} {{ $event->not_going_count }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <a href="{{ route('admin.loop-events.show', $event->id) }}" class="mr-3 text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400" data-marqueur="evenement-gerer">{{ __('admin.loop_events_manage') }}</a>
                            <form method="POST" action="{{ route('admin.loop-events.destroy', $event->id) }}" class="inline"
                                  onsubmit="return confirm(@js(trans_choice('admin.loop_events_delete_confirm', $_reponses, ['count' => $_reponses])))">
                                @csrf @method('DELETE')
                                <button class="text-xs font-medium text-red-600 hover:underline" data-marqueur="evenement-supprimer">{{ __('admin.loop_events_delete') }}</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" data-marqueur="evenements-vide" class="px-4 py-8 text-center text-sm text-gray-400">{{ __('admin.loop_events_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($events->hasPages())
        <div class="mt-4">{{ $events->links() }}</div>
    @endif
</x-admin-layout>
