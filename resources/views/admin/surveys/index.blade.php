<x-admin-layout :title="__('admin.surveys_title')">
    {{-- TASK-1913 C9 — les Sondages de TOUTES les Organizations : voir (resultats
         deplies), corriger, clore ou rouvrir, supprimer. Arbitrages Cyril (28/11) :
         le texte se corrige toujours ; options et mode seulement sans aucune voix ;
         la suppression emporte les voix, et la confirmation en donne le nombre. --}}

    @if(session('success'))
        <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300" data-marqueur="sondage-erreur">
            {{ session('error') }}
        </div>
    @endif

    {{-- Filtres : Organization puis Boucle. Choisir l'Organization recharge la
         page (idiome TASK-1913 C8) : le menu des Boucles ne propose que les siennes. --}}
    <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
        <div>
            <label for="organization_id" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('admin.surveys_filter_organization') }}</label>
            <select name="organization_id" id="organization_id" data-marqueur="filtre-organisation"
                    onchange="this.form.loop_id.value = ''; this.form.submit()"
                    class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ __('admin.surveys_all_organizations') }}</option>
                @foreach($organizations as $org)
                    <option value="{{ $org->id }}" @selected($organizationId === $org->id)>{{ $org->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="loop_id" class="block text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('admin.surveys_filter_loop') }}</label>
            <select name="loop_id" id="loop_id" data-marqueur="filtre-boucle"
                    onchange="this.form.submit()"
                    class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm">
                <option value="">{{ __('admin.surveys_all_loops') }}</option>
                @foreach($loops as $boucle)
                    <option value="{{ $boucle->id }}" @selected($loopId === $boucle->id)>{{ $boucle->name }}</option>
                @endforeach
            </select>
        </div>
        <a href="{{ route('admin.surveys') }}" class="px-4 py-2 text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">{{ __('admin.surveys_clear') }}</a>
    </form>

    <p class="mb-3 text-sm text-gray-500 dark:text-gray-400" data-marqueur="compte-sondages">
        {{ trans_choice('admin.surveys_count', $polls->total(), ['count' => $polls->total()]) }}
    </p>

    <div class="space-y-4">
        @forelse($polls as $poll)
            @php
                $_options = $options[$poll->id] ?? collect();
                $_votants = (int) $poll->votes_count;
                $_verrouille = $_votants > 0;
            @endphp
            <article data-sondage="{{ $poll->id }}" class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $poll->question }}</h2>
                        @if($poll->description)
                            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ $poll->description }}</p>
                        @endif
                        <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <span class="rounded-full px-2 py-0.5 font-semibold {{ $poll->isOpen() ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}" data-marqueur="sondage-statut">
                                {{ $poll->isOpen() ? __('polls.status_open') : __('polls.status_closed') }}
                            </span>
                            <span>{{ $poll->allowsMultiple() ? __('polls.type_multiple') : __('polls.type_single') }}</span>
                            <span>· {{ trans_choice('admin.surveys_voters', $_votants, ['count' => $_votants]) }}</span>
                            <span>·
                                @if($poll->loop)
                                    <a href="{{ route('admin.loops.edit', $poll->loop) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $poll->loop->name }}</a>
                                @else — @endif
                            </span>
                            <span>· {{ $poll->loop?->organization?->name ?? '—' }}</span>
                            <span>· {{ $poll->creator?->publicDisplayName() ?? __('polls.unknown_author') }}</span>
                            <span>· {{ $poll->created_at?->format('d/m/Y') }}</span>
                        </p>
                    </div>

                    <div class="flex shrink-0 items-center gap-3">
                        <form method="POST" action="{{ route($poll->isOpen() ? 'admin.surveys.close' : 'admin.surveys.reopen', $poll->id) }}">
                            @csrf @method('PATCH')
                            <button class="text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400" data-marqueur="{{ $poll->isOpen() ? 'sondage-clore' : 'sondage-rouvrir' }}">
                                {{ $poll->isOpen() ? __('admin.surveys_close') : __('admin.surveys_reopen') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.surveys.destroy', $poll->id) }}"
                              onsubmit="return confirm(@js(trans_choice('admin.surveys_delete_confirm', $_votants, ['count' => $_votants])))">
                            @csrf @method('DELETE')
                            <button class="text-xs font-medium text-red-600 hover:underline" data-marqueur="sondage-supprimer">{{ __('admin.surveys_delete') }}</button>
                        </form>
                    </div>
                </div>

                {{-- Resultats deplies. Pourcentages rapportes aux VOTANTS (comme la
                     Card) : en choix multiple, leur somme peut depasser 100 %. --}}
                <ul class="mt-4 space-y-2" data-marqueur="sondage-resultats">
                    @foreach($_options as $option)
                        @php
                            $_n = (int) ($voix[$option->id] ?? 0);
                            $_pct = $_votants > 0 ? (int) round($_n * 100 / $_votants) : 0;
                        @endphp
                        <li>
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="text-gray-800 dark:text-gray-100">{{ $option->label }}</span>
                                <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('polls.result_line', ['votes' => $_n, 'percentage' => $_pct]) }}</span>
                            </div>
                            <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-gray-700">
                                <div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ $_pct }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <details class="mt-4 group">
                    <summary class="cursor-pointer text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-400" data-marqueur="sondage-modifier">{{ __('admin.surveys_edit') }}</summary>
                    <form method="POST" action="{{ route('admin.surveys.update', $poll->id) }}" class="mt-3 space-y-3">
                        @csrf @method('PUT')
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('polls.question') }}</label>
                            <input type="text" name="question" value="{{ $poll->question }}" maxlength="500" required
                                   class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('polls.description') }}</label>
                            <textarea name="description" rows="2" maxlength="2000"
                                      class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">{{ $poll->description }}</textarea>
                        </div>
                        @if($_verrouille)
                            <p class="text-xs text-amber-700 dark:text-amber-300" data-marqueur="sondage-options-verrouillees">
                                {{ trans_choice('admin.surveys_options_locked', $_votants, ['count' => $_votants]) }}
                            </p>
                        @else
                            <div>
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">{{ __('polls.selection_type') }}</label>
                                <select name="selection_type" class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">
                                    <option value="{{ \App\Models\LoopPoll::TYPE_SINGLE }}" @selected(! $poll->allowsMultiple())>{{ __('polls.type_single') }}</option>
                                    <option value="{{ \App\Models\LoopPoll::TYPE_MULTIPLE }}" @selected($poll->allowsMultiple())>{{ __('polls.type_multiple') }}</option>
                                </select>
                            </div>
                            <div class="space-y-2" data-marqueur="sondage-options">
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('polls.options') }}</label>
                                @for($i = 0; $i < min(\App\Models\LoopPoll::MAX_OPTIONS, $_options->count() + 2); $i++)
                                    <input type="text" name="options[]" value="{{ $_options[$i]->label ?? '' }}" maxlength="255"
                                           placeholder="{{ __('polls.option_placeholder', ['number' => $i + 1]) }}"
                                           class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">
                                @endfor
                            </div>
                        @endif
                        <button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700" data-marqueur="sondage-enregistrer">{{ __('polls.save') }}</button>
                    </form>
                </details>
            </article>
        @empty
            <p data-marqueur="sondages-vide" class="rounded-xl border border-gray-200 bg-white px-4 py-8 text-center text-sm text-gray-400 dark:border-gray-700 dark:bg-gray-800">{{ __('admin.surveys_empty') }}</p>
        @endforelse
    </div>

    @if($polls->hasPages())
        <div class="mt-4">{{ $polls->links() }}</div>
    @endif
</x-admin-layout>
