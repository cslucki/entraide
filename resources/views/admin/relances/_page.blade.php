{{-- TASK-1925 (demande Cyril, 01/12) — « Relances », sur le modele de la page
     Newsletter : la relance (l'etape qui manque), les organisations, les
     destinataires et les ecartes, puis l'email reel en apercu.

     R4 — la meme page sert l'admin d'organisation (`$organisation`) : ni
     choix d'organisation (ses seuls membres), ni « Templates systeme » (ses
     propres textes, `$creations`). Les adresses arrivent par `$urls`. --}}
@php
    $carte = 'rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800';
    $organisation ??= null;
    $creations ??= collect();
@endphp

<div class="grid gap-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]" data-admin-relances
     x-data="{
        relance: @js(\App\Support\Email\RelancesCiblees::SANS_ENTRAIDE),
        scope: @js($organisation ? 'selection' : 'all'),
        ids: @js($organisation ? [$organisation->id] : []),
        locale: 'fr',
        onglet: 'apercu',
        liens: @js($liensModeles),
        creations: @js($creations),
        listes: @js($listes),
        demandes: false,
        propositions: false,
        exclues: [],
        confirmer: false,
        rendu: null, chargement: false, erreur: null, minuteur: null,
        planifier() { clearTimeout(this.minuteur); this.minuteur = setTimeout(() => this.apercu(), 350); },
        async apercu() {
            if (this.scope === 'selection' && this.ids.length === 0) { this.rendu = null; this.erreur = @js(__('relances.select_at_least_one')); return; }
            this.chargement = true; this.erreur = null; this.confirmer = false;
            try {
                const r = await fetch(@js($urls['preview']), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ public: this.relance, scope: this.scope, organization_ids: this.ids, locale: this.locale, show_requests: this.demandes, show_offers: this.propositions, excluded_loop_ids: this.exclues }),
                });
                if (!r.ok) { this.erreur = @js(__('relances.preview_error')) + ' (' + r.status + ')'; return; }
                this.rendu = await r.json();
            } catch (e) { this.erreur = @js(__('relances.preview_error')); } finally { this.chargement = false; }
        },
        ecartes() {
            if (!this.rendu) { return ''; }
            const libelles = @js(__('relances.excluded'));
            const parts = Object.entries(this.rendu.excluded).filter(([, n]) => n > 0).map(([cle, n]) => n + ' ' + libelles[cle]);
            return parts.length ? @js(__('relances.excluded_intro')) + ' ' + parts.join(', ') + '.' : @js(__('relances.excluded_none'));
        },
     }"
     x-init="apercu(); $watch('relance', () => apercu()); $watch('scope', () => planifier()); $watch('ids', () => planifier()); $watch('locale', () => apercu()); $watch('demandes', () => apercu()); $watch('propositions', () => apercu()); $watch('exclues', () => planifier())">

    <div class="space-y-5" data-admin-relances-form>
        <fieldset class="{{ $carte }} space-y-4">
            <legend class="sr-only">{{ __('relances.public_legend') }}</legend>
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('relances.public_legend') }}</span>
            @foreach($groupes as $groupe => $publics)
                <div class="space-y-2" data-admin-relances-group="{{ $groupe }}">
                    <p class="text-xs font-semibold text-gray-500 dark:text-gray-400">{{ __('relances.groups.'.$groupe) }}</p>
                    @foreach($publics as $public)
                        <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="radio" name="public" value="{{ $public }}" x-model="relance" class="mt-0.5 text-indigo-600" data-admin-relances-public="{{ $public }}">
                            <span>
                                <span class="font-medium">{{ __('relances.publics.'.$public) }}</span>
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('relances.publics_help.'.$public) }}</span>
                            </span>
                        </label>

                        @if($public === \App\Support\Email\RelancesCiblees::SANS_BOUCLE)
                            {{-- TASK-1925 C2 (demande Cyril, 01/12) — exclure des Boucles de l'email.
                                 Replie par defaut ; les Boucles des organisations visees seulement. --}}
                            <div x-show="relance === @js($public)" x-cloak x-data="{ ouvert: false }"
                                 class="ml-6 rounded-lg border border-gray-200 dark:border-gray-700" data-admin-relances-loop-exclusions>
                                <button type="button" x-on:click="ouvert = ! ouvert" :aria-expanded="ouvert.toString()"
                                        class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm text-gray-700 dark:text-gray-200"
                                        data-admin-relances-loop-exclusions-toggle>
                                    <span>
                                        {{ __('relances.exclude_loops') }}
                                        <span x-show="exclues.length > 0" x-text="'(' + exclues.length + ')'" class="font-semibold text-indigo-600 dark:text-indigo-300"></span>
                                    </span>
                                    <svg class="h-4 w-4 shrink-0 text-gray-400 transition-transform" :class="ouvert && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" />
                                    </svg>
                                </button>
                                <div x-show="ouvert" x-cloak class="max-h-64 space-y-3 overflow-y-auto border-t border-gray-100 px-3 py-2 dark:border-gray-700">
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('relances.exclude_loops_help') }}</p>
                                    @foreach($bouclesParOrganisation as $groupeBoucles)
                                        <div x-show="scope === 'all' || ids.includes(@js($groupeBoucles['organisation']->id))" class="space-y-1"
                                             data-admin-relances-loop-group="{{ $groupeBoucles['organisation']->id }}">
                                            @unless($organisation)
                                                <p class="text-xs font-semibold text-gray-500 dark:text-gray-400">{{ $groupeBoucles['organisation']->name }}</p>
                                            @endunless
                                            @foreach($groupeBoucles['boucles'] as $boucle)
                                                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                                                    <input type="checkbox" value="{{ $boucle->id }}" x-model="exclues" class="rounded text-indigo-600" data-admin-relances-exclude-loop="{{ $boucle->id }}">
                                                    <span class="min-w-0 truncate">{{ $boucle->name }}</span>
                                                    @if($boucle->access_mode === \App\Models\Loop::ACCESS_INVITATION)
                                                        <span class="shrink-0 text-xs text-gray-400">{{ __('relances.loop_by_invitation') }}</span>
                                                    @endif
                                                </label>
                                            @endforeach
                                        </div>
                                    @endforeach
                                    <p x-show="scope === 'selection' && ! @js($bouclesParOrganisation->map(fn ($g) => $g['organisation']->id)->all()).some(id => ids.includes(id))"
                                       class="text-xs text-gray-500 dark:text-gray-400">{{ __('relances.exclude_loops_none') }}</p>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endforeach

            {{-- TASK-1925 C1 (demande Cyril, 01/12) — montrer, ou non, les demandes
                 ou propositions en cours : décoché, un email simple. --}}
            <div x-show="listes[relance] && (listes[relance].demande_aide || listes[relance].proposition_aide)" x-cloak
                 class="space-y-2 border-t border-gray-100 pt-4 dark:border-gray-700" data-admin-relances-options>
                <label x-show="listes[relance] && listes[relance].demande_aide" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="checkbox" x-model="demandes" class="rounded text-indigo-600" data-admin-relances-show-requests> {{ __('relances.show_requests') }}
                </label>
                <label x-show="listes[relance] && listes[relance].proposition_aide" class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="checkbox" x-model="propositions" class="rounded text-indigo-600" data-admin-relances-show-offers> {{ __('relances.show_offers') }}
                </label>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('relances.show_lists_help') }}</p>
            </div>
        </fieldset>

        <fieldset class="{{ $carte }} space-y-3">
            <legend class="sr-only">{{ __('relances.recipients_legend') }}</legend>
            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('relances.recipients_legend') }}</span>
            @if($organisation)
                <p class="text-sm text-gray-600 dark:text-gray-300" data-org-relances-scope>{{ __('relances.org_scope', ['organization' => $organisation->name]) }}</p>
            @else
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="radio" name="scope" value="all" x-model="scope" class="text-indigo-600"> {{ __('relances.scope_all') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                    <input type="radio" name="scope" value="selection" x-model="scope" class="text-indigo-600"> {{ __('relances.scope_selection') }}
                </label>
                <div x-show="scope === 'selection'" x-cloak class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-gray-100 p-3 dark:border-gray-700">
                    @foreach($organizations as $org)
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                            <input type="checkbox" value="{{ $org->id }}" x-model="ids" class="rounded text-indigo-600" :disabled="scope !== 'selection'">
                            {{ $org->name }}
                        </label>
                    @endforeach
                </div>
            @endif
            <p class="text-sm text-gray-700 dark:text-gray-200" data-admin-relances-recipients>
                <template x-if="rendu"><span><strong x-text="rendu.recipients"></strong> {{ __('relances.recipients_count') }}</span></template>
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400" x-text="ecartes()" data-admin-relances-excluded></p>
        </fieldset>

        {{-- TASK-1925 R2 — l'envoi. Les champs suivent les choix ci-dessus ; une
             confirmation en ligne (pas de boite de dialogue) rappelle le nombre. --}}
        <form method="POST" action="{{ $urls['store'] }}" class="{{ $carte }} space-y-3" data-admin-relances-send>
            @csrf
            <input type="hidden" name="public" :value="relance">
            @unless($organisation)
                <input type="hidden" name="scope" :value="scope">
                <template x-for="id in ids" :key="id"><input type="hidden" name="organization_ids[]" :value="id"></template>
            @endunless
            <input type="hidden" name="show_requests" :value="demandes && listes[relance] && listes[relance].demande_aide ? 1 : 0">
            <input type="hidden" name="show_offers" :value="propositions && listes[relance] && listes[relance].proposition_aide ? 1 : 0">
            <template x-for="id in exclues" :key="id"><input type="hidden" name="excluded_loop_ids[]" :value="id"></template>

            <span class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('relances.send_legend') }}</span>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('relances.send_help') }}</p>
            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="button" x-show="! confirmer" x-on:click="confirmer = true"
                        :disabled="! rendu || chargement || rendu.recipients === 0"
                        class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                        data-admin-relances-send-button>{{ __('relances.send') }}</button>
                <template x-if="confirmer && rendu">
                    <div class="flex w-full flex-wrap items-center justify-end gap-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200" data-admin-relances-confirm>
                        <span class="mr-auto" x-text="@js(__('relances.send_confirm')).replace(':n', rendu.recipients)"></span>
                        <button type="button" x-on:click="confirmer = false" class="rounded-lg border border-amber-300 px-3 py-1.5 font-medium hover:bg-amber-100 dark:border-amber-700 dark:hover:bg-amber-900/40">{{ __('relances.send_cancel') }}</button>
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-700" data-admin-relances-confirm-button>{{ __('relances.send_confirm_button') }}</button>
                    </div>
                </template>
            </div>
        </form>
    </div>

    <section class="{{ $carte }} min-w-0" data-admin-relances-preview>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm dark:border-gray-700" role="tablist">
                @foreach(['apercu' => __('admin.html_preview_tab_render'), 'simple' => __('admin.html_preview_tab_simple'), 'full' => __('admin.html_preview_tab_full')] as $cleOnglet => $libelleOnglet)
                    <button type="button" role="tab" x-on:click="onglet = '{{ $cleOnglet }}'" :aria-selected="onglet === '{{ $cleOnglet }}'"
                            :class="onglet === '{{ $cleOnglet }}' ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300'" class="rounded-md px-3 py-1" data-email-tab="{{ $cleOnglet }}">{{ $libelleOnglet }}</button>
                @endforeach
            </div>
            <div class="flex items-center gap-3 text-sm">
                <a x-show="liens[relance] && liens[relance][locale]" :href="liens[relance] ? liens[relance][locale] : '#'"
                   class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                   data-admin-relances-edit-template>{{ __('relances.edit_template') }}</a>
                @if($organisation)
                    {{-- R4 — pas encore de texte propre pour cette relance : en faire une copie. --}}
                    <form x-show="! (liens[relance] && liens[relance][locale]) && creations[relance]" x-cloak method="POST" :action="creations[relance]" data-org-relances-template-create>
                        @csrf
                        <input type="hidden" name="locale" :value="locale">
                        <button type="submit" class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">{{ __('relances.customize_template') }}</button>
                    </form>
                @endif
                <select x-model="locale" class="rounded-lg border-gray-300 py-1 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100" aria-label="{{ __('relances.language_label') }}">
                    <option value="fr">{{ __('relances.language_fr') }}</option>
                    <option value="en">{{ __('relances.language_en') }}</option>
                </select>
                <span x-show="chargement" class="text-xs text-gray-500">{{ __('relances.updating') }}</span>
            </div>
        </div>

        <p x-show="erreur" x-text="erreur" class="text-sm text-red-600"></p>

        <template x-if="rendu && rendu.html">
            <div>
                <p class="mb-2 text-sm text-gray-700 dark:text-gray-200">
                    <span class="text-gray-500">{{ __('relances.preview_subject') }}</span> <strong x-text="rendu.subject" data-admin-relances-subject></strong>
                    <span class="text-xs text-gray-500" x-text="'— ' + @js(__('relances.preview_example_for')) + ' ' + rendu.organization"></span>
                </p>
                <iframe x-show="onglet === 'apercu'" :srcdoc="rendu.html" title="{{ __('relances.preview_frame_title') }}" sandbox=""
                        style="height: max(70vh, 900px)" data-admin-relances-preview-frame
                        class="w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700"></iframe>
                <pre x-show="onglet === 'simple'" x-text="rendu.simple" style="height: max(70vh, 900px)" data-email-code-simple
                     class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
                <pre x-show="onglet === 'full'" x-text="rendu.html" style="height: max(70vh, 900px)" data-email-code-full
                     class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
            </div>
        </template>
    </section>
</div>

{{-- R4 — les textes propres de l'organisation. --}}
@includeWhen($organisation, 'admin.org.relances._modeles')

{{-- TASK-1925 R2 — les dernieres relances. --}}
@if($historique->isNotEmpty())
    <section class="mt-8 {{ $carte }}" data-admin-relances-history>
        <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('relances.history_title') }}</h2>
        <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700">
            @foreach($historique as $envoi)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <a href="{{ $urls['show']($envoi) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">
                        {{ $envoi->created_at->timezone('Europe/Paris')->format('d/m/Y H:i') }}
                        — {{ __('relances.publics.'.$envoi->member_filter) }}
                        @unless($organisation)
                            — {{ $envoi->organizations->isEmpty() ? __('relances.history_all_orgs') : $envoi->organizations->pluck('name')->join(', ') }}
                        @endunless
                    </a>
                    <span class="text-gray-500">{{ __('relances.history_sent', ['sent' => $envoi->sent_count, 'total' => $envoi->total_recipients]) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
