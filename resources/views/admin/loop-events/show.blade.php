@php
    $_champ = 'w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm';
    $_fuseaux = collect(\App\Models\LoopEvent::TIMEZONES)->push($event->timezone)->filter()->unique()->values();
    $_reponses = [
        \App\Models\LoopEventResponse::GOING => __('events.going_short'),
        \App\Models\LoopEventResponse::MAYBE => __('events.maybe_short'),
        \App\Models\LoopEventResponse::NOT_GOING => __('events.not_going_short'),
    ];
    $_annule = $event->isCancelled();
@endphp
<x-admin-layout :title="$event->title">
    {{-- TASK-1913 C10 — un Evenement de Boucle, pour le SuperAdmin : le modifier,
         l'annuler, le supprimer, et gerer ses participants. Modifier ou annuler
         s'annonce dans la Boucle comme si l'animateur le faisait. --}}
    <a href="{{ route('admin.loop-events', array_filter(['organization_id' => $event->organization_id])) }}" class="mb-4 inline-block text-sm text-indigo-600 hover:underline dark:text-indigo-400">← {{ __('admin.loop_events_back') }}</a>


    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-sm text-gray-500 dark:text-gray-400">
                @if($event->loop)
                    <a href="{{ route('admin.loops.edit', $event->loop) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $event->loop->name }}</a>
                @endif
                · {{ $event->loop?->organization?->name ?? '—' }}
                · {{ $event->creator?->publicDisplayName() ?? '—' }}
            </p>
            <p class="mt-1 text-sm font-semibold {{ $_annule ? 'text-red-600' : 'text-gray-800 dark:text-gray-100' }}" data-marqueur="evenement-statut">
                {{ $_annule ? __('events.status_cancelled') : ($event->isPast() ? __('admin.loop_events_status_past') : __('admin.loop_events_status_scheduled')) }}
                · {{ $event->startsAtLocal()->format('d/m/Y H:i') }} ({{ $event->timezone }})
            </p>
        </div>
        <div class="flex items-center gap-4">
            @unless($_annule)
                <form method="POST" action="{{ route('admin.loop-events.cancel', $event->id) }}"
                      onsubmit="return confirm(@js(__('admin.loop_events_cancel_confirm')))">
                    @csrf @method('PATCH')
                    <button class="text-sm font-semibold text-amber-700 hover:underline dark:text-amber-300" data-marqueur="evenement-annuler">{{ __('admin.loop_events_cancel') }}</button>
                </form>
            @endunless
            <form method="POST" action="{{ route('admin.loop-events.destroy', $event->id) }}"
                  onsubmit="return confirm(@js(trans_choice('admin.loop_events_delete_confirm', $responses->count(), ['count' => $responses->count()])))">
                @csrf @method('DELETE')
                <button class="text-sm font-semibold text-red-600 hover:underline" data-marqueur="evenement-supprimer">{{ __('admin.loop_events_delete') }}</button>
            </form>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Modifier --}}
        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('admin.loop_events_edit') }}</h2>
            @if($_annule)
                <p class="text-sm text-gray-500" data-marqueur="evenement-annule-non-modifiable">{{ __('events.error_cancelled') }}</p>
            @else
                <form method="POST" action="{{ route('admin.loop-events.update', $event->id) }}" class="space-y-3" data-marqueur="evenement-formulaire">
                    @csrf @method('PUT')
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('admin.loop_events_field_title') }}</label>
                        <input type="text" name="title" value="{{ old('title', $event->title) }}" maxlength="255" required class="{{ $_champ }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.description') }}</label>
                        <textarea name="description" rows="3" class="{{ $_champ }}">{{ old('description', $event->description) }}</textarea>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.starts_at') }}</label>
                            <input type="datetime-local" name="starts_at" value="{{ old('starts_at', $event->startsAtLocal()->format('Y-m-d\TH:i')) }}" required class="{{ $_champ }}">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.ends_at') }}</label>
                            <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $event->endsAtLocal()?->format('Y-m-d\TH:i')) }}" class="{{ $_champ }}">
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.timezone') }}</label>
                            <select name="timezone" class="{{ $_champ }}">
                                @foreach($_fuseaux as $fuseau)
                                    <option value="{{ $fuseau }}" @selected(old('timezone', $event->timezone) === $fuseau)>{{ $fuseau }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('admin.loop_events_field_format') }}</label>
                            <select name="format" class="{{ $_champ }}">
                                @foreach(\App\Models\LoopEvent::FORMATS as $format)
                                    <option value="{{ $format }}" @selected(old('format', $event->format) === $format)>{{ __('events.format_'.$format) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('admin.loop_events_field_visibility') }}</label>
                            <select name="visibility" class="{{ $_champ }}">
                                <option value="{{ \App\Models\LoopEvent::VISIBILITY_LOOP }}" @selected(old('visibility', $event->visibility) === \App\Models\LoopEvent::VISIBILITY_LOOP)>{{ __('events.agenda_create_visibility_loop') }}</option>
                                <option value="{{ \App\Models\LoopEvent::VISIBILITY_ORGANIZATION }}" @selected(old('visibility', $event->visibility) === \App\Models\LoopEvent::VISIBILITY_ORGANIZATION)>{{ __('events.agenda_create_visibility_organization') }}</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.location') }}</label>
                        <input type="text" name="location" value="{{ old('location', $event->location) }}" maxlength="255" class="{{ $_champ }}">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('events.meeting_url') }}</label>
                        <input type="url" name="meeting_url" value="{{ old('meeting_url', $event->meeting_url) }}" class="{{ $_champ }}">
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.loop_events_announce_hint') }}</p>
                    <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700" data-marqueur="evenement-enregistrer">{{ __('events.save') }}</button>
                </form>
            @endif
        </section>

        {{-- Participants --}}
        <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
            <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                {{ __('admin.loop_events_participants') }} ({{ $responses->count() }})
            </h2>

            <ul class="divide-y divide-gray-100 dark:divide-gray-700" data-marqueur="evenement-participants">
                @forelse($responses as $reponse)
                    <li class="flex flex-wrap items-center gap-2 py-2" data-participant="{{ $reponse->user_id }}">
                        <span class="min-w-0 flex-1 text-sm text-gray-800 dark:text-gray-100">
                            {{ $reponse->user?->publicDisplayName() ?? '—' }}
                            <span class="block truncate text-xs text-gray-400">{{ $reponse->user?->email }}</span>
                        </span>
                        @unless($_annule)
                            <form method="POST" action="{{ route('admin.loop-events.participants.update', [$event->id, $reponse->user_id]) }}">
                                @csrf @method('PUT')
                                <select name="response" onchange="this.form.submit()" class="px-2 py-1 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-xs" data-marqueur="participant-reponse">
                                    @foreach($_reponses as $valeur => $libelle)
                                        <option value="{{ $valeur }}" @selected($reponse->response === $valeur)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </form>
                        @else
                            <span class="text-xs text-gray-500">{{ $_reponses[$reponse->response] ?? $reponse->response }}</span>
                        @endunless
                        <form method="POST" action="{{ route('admin.loop-events.participants.remove', [$event->id, $reponse->user_id]) }}">
                            @csrf @method('DELETE')
                            <button class="text-xs text-red-600 hover:underline" data-marqueur="participant-retirer">{{ __('admin.loop_events_participant_remove') }}</button>
                        </form>
                    </li>
                @empty
                    <li class="py-2 text-sm text-gray-400" data-marqueur="participants-vide">{{ __('admin.loop_events_no_participants') }}</li>
                @endforelse
            </ul>

            @unless($_annule)
                <form method="POST" action="{{ route('admin.loop-events.participants.add', $event->id) }}" class="mt-5 space-y-2 border-t border-gray-100 pt-4 dark:border-gray-700" data-marqueur="participants-ajouter">
                    @csrf
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">
                        {{ $event->isOrganizationWide() ? __('admin.loop_events_add_hint_organization') : __('admin.loop_events_add_hint_loop') }}
                        ({{ $candidates->count() }})
                    </label>
                    @if($candidates->isEmpty())
                        <p class="text-sm text-gray-400" data-marqueur="candidats-vide">{{ __('admin.loop_events_no_candidates') }}</p>
                    @else
                        <select name="user_ids[]" multiple size="{{ min(8, max(3, $candidates->count())) }}" required class="{{ $_champ }}" data-marqueur="candidats">
                            @foreach($candidates as $candidat)
                                <option value="{{ $candidat->id }}">{{ $candidat->publicDisplayName() }} — {{ $candidat->email }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-400">{{ __('admin.loop_events_multi_hint') }}</p>
                        <div class="flex items-center gap-2">
                            <select name="response" class="px-2 py-1.5 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">
                                @foreach($_reponses as $valeur => $libelle)
                                    <option value="{{ $valeur }}">{{ $libelle }}</option>
                                @endforeach
                            </select>
                            <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700" data-marqueur="participants-ajouter-bouton">{{ __('admin.loop_events_add') }}</button>
                        </div>
                    @endif
                </form>
            @endunless
        </section>
    </div>
</x-admin-layout>
