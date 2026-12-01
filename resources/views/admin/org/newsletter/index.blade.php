{{-- TASK-1924 L5 (demande Cyril, 01/12) — la newsletter de l'Organization,
     avec SON modele : meme formulaire et meme apercu que /admin/newsletter,
     sans choix d'organisation, en FR/EN. --}}
@php
    $champ = 'w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100';
    $carte = 'rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800';
    $slug = $organization->slug;
    $cle = fn (string $type) => new \Illuminate\Support\HtmlString(isset($cles[$type])
        ? '<span class="mt-1 block text-xs text-gray-500" data-org-newsletter-key="'.e($type).'">'.e(__('org_email.newsletter_key')).' : <code>'.e($cles[$type]).'</code></span>'
        : '<span class="mt-1 block text-xs text-amber-700" data-org-newsletter-key="'.e($type).'">'.e(__('org_email.newsletter_key_missing')).'</span>');
    $editions = $propres->mapWithKeys(fn ($modele, $langue) => [$langue => route('organization.admin.newsletter.template.edit', ['organization' => $slug, 'locale' => $langue])]);
@endphp
<x-org-admin-layout :title="__('org_email.newsletter_title')" :organization="$organization">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('org_email.newsletter_title') }}</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('org_email.newsletter_intro', ['organization' => $organization->name]) }}</p>
    </div>

    @foreach(['success' => 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200', 'error' => 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200'] as $flash => $couleur)
        @if(session($flash))
            <div class="mb-5 rounded-xl p-4 text-sm {{ $couleur }}" data-org-newsletter-flash="{{ $flash }}">{{ session($flash) }}</div>
        @endif
    @endforeach

    <section class="{{ $carte }} mb-6" data-org-newsletter-template>
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('org_email.newsletter_template') }}</h2>
        @if($propres->isEmpty())
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ __('org_email.newsletter_template_common') }}</p>
            <form method="POST" action="{{ route('organization.admin.newsletter.template.create', ['organization' => $slug]) }}" class="mt-3">
                @csrf
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700" data-org-newsletter-template-create>{{ __('org_email.newsletter_template_create') }}</button>
            </form>
        @else
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300" data-org-newsletter-template-own>{{ __('org_email.newsletter_template_own') }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($propres as $langue => $modele)
                    <a href="{{ $editions[$langue] }}" class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700" data-org-newsletter-template-edit="{{ $langue }}">
                        {{ __('org_email.newsletter_template_edit', ['language' => __('org_email.language_'.$langue)]) }}
                        @unless($modele->enabled)
                            <span class="ml-1 text-xs text-amber-700">({{ __('org_email.newsletter_template_disabled') }})</span>
                        @endunless
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]" data-org-newsletter
         x-data="{
            subject: @js(old('subject', $gabarit?->subject ?? '')),
            demandes: @js((int) old('demand_count', 3)),
            propositions: @js((int) old('offer_count', 3)),
            billets: @js((int) old('blog_count', 3)),
            evenements: @js((int) old('event_count', 3)),
            arrivants: @js((int) old('newcomer_count', 6)),
            periode: @js((string) old('newcomer_since', \App\Models\BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER)),
            locale: @js(app()->getLocale() === 'en' ? 'en' : 'fr'),
            onglet: 'apercu',
            rendu: null, chargement: false, erreur: null, minuteur: null,
            planifier() { clearTimeout(this.minuteur); this.minuteur = setTimeout(() => this.apercu(), 350); },
            async apercu() {
                this.chargement = true; this.erreur = null;
                try {
                    const r = await fetch(@js(route('organization.admin.newsletter.preview', ['organization' => $slug])), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                        body: JSON.stringify({ subject: this.subject, demand_count: this.demandes, offer_count: this.propositions, blog_count: this.billets, event_count: this.evenements, newcomer_count: this.arrivants, newcomer_since: this.periode, locale: this.locale }),
                    });
                    if (!r.ok) { this.erreur = @js(__('org_email.newsletter_preview_error')) + ' (' + r.status + ')'; return; }
                    this.rendu = await r.json();
                } catch (e) { this.erreur = @js(__('org_email.newsletter_preview_error')); } finally { this.chargement = false; }
            },
         }"
         x-init="apercu(); $watch('subject', () => planifier()); $watch('demandes', () => planifier()); $watch('propositions', () => planifier()); $watch('billets', () => planifier()); $watch('evenements', () => planifier()); $watch('arrivants', () => planifier()); $watch('periode', () => planifier()); $watch('locale', () => apercu())">

        <form method="POST" action="{{ route('organization.admin.newsletter.store', ['organization' => $slug]) }}" class="space-y-5" data-org-newsletter-form>
            @csrf

            <div class="{{ $carte }} space-y-4">
                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_subject') }}</span>
                    <input type="text" name="subject" x-model="subject" maxlength="255" class="{{ $champ }}">
                    <span class="mt-1 block text-xs text-gray-500" data-org-newsletter-key="subject">{{ __('org_email.newsletter_keys') }} : <code>@{{ organization_name }}</code>, <code>@{{ newsletter_date }}</code></span>
                </label>

                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_events') }}</span>
                    <input type="number" name="event_count" x-model.number="evenements" min="0" max="10" class="{{ $champ }}">
                    {{ $cle('evenements') }}
                </label>

                <div class="space-y-3">
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_newcomers') }}</span>
                        <input type="number" name="newcomer_count" x-model.number="arrivants" min="0" max="10" class="{{ $champ }}">
                        {{ $cle('nouveaux_arrivants') }}
                    </label>
                    <fieldset class="text-sm" :disabled="arrivants === 0" :class="arrivants === 0 && 'opacity-50'">
                        <legend class="mb-1 font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_newcomers_since') }}</legend>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach([\App\Models\BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER => __('org_email.newsletter_since_last'), '7' => __('org_email.newsletter_since_days', ['days' => 7]), '14' => __('org_email.newsletter_since_days', ['days' => 14]), '30' => __('org_email.newsletter_since_days', ['days' => 30])] as $valeur => $libelle)
                                <label class="flex items-center gap-2 text-gray-700 dark:text-gray-200">
                                    <input type="radio" name="newcomer_since" value="{{ $valeur }}" x-model="periode" class="text-indigo-600"> {{ $libelle }}
                                </label>
                            @endforeach
                        </div>
                        <span class="mt-1 block text-xs text-gray-500">{{ __('org_email.newsletter_since_help') }}</span>
                    </fieldset>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_requests') }}</span>
                        <input type="number" name="demand_count" x-model.number="demandes" min="0" max="10" class="{{ $champ }}">
                        {{ $cle('demande_aide') }}
                    </label>
                    <label class="block text-sm">
                        <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_offers') }}</span>
                        <input type="number" name="offer_count" x-model.number="propositions" min="0" max="10" class="{{ $champ }}">
                        {{ $cle('proposition_aide') }}
                    </label>
                </div>

                <label class="block text-sm">
                    <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_posts') }}</span>
                    <input type="number" name="blog_count" x-model.number="billets" min="0" max="10" class="{{ $champ }}">
                    {{ $cle('billets_blog') }}
                </label>
            </div>

            <div class="{{ $carte }} space-y-2">
                <span class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_recipients') }}</span>
                <p class="text-sm text-gray-700 dark:text-gray-200" data-org-newsletter-recipients>
                    <template x-if="rendu"><span x-text="@js(__('org_email.newsletter_recipients_count', ['count' => '__N__'])).replace('__N__', rendu.recipients)"></span></template>
                </p>
                <p class="text-xs text-gray-500">{{ __('org_email.newsletter_recipients_help') }}</p>
            </div>

            @if($dernier)
                <label class="flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-200" data-org-newsletter-repeat>
                    <input type="checkbox" name="confirm_repeat" value="1" class="mt-0.5 rounded text-amber-600">
                    <span>
                        {{ __('org_email.newsletter_repeat', ['date' => $dernier->created_at->timezone('Europe/Paris')->format('d/m/Y H:i'), 'sent' => $dernier->sent_count, 'total' => $dernier->total_recipients]) }}
                        <span class="mt-1 block">{{ __('org_email.newsletter_repeat_confirm') }}</span>
                    </span>
                </label>
            @endif

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                        :disabled="!rendu || rendu.recipients === 0" data-org-newsletter-submit>
                    {{ __('org_email.newsletter_send') }}
                </button>
            </div>
        </form>

        <section class="{{ $carte }} min-w-0" data-org-newsletter-preview>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div class="inline-flex rounded-lg border border-gray-200 p-0.5 text-sm dark:border-gray-700" role="tablist">
                    @foreach(['apercu' => __('admin.html_preview_tab_render'), 'simple' => __('admin.html_preview_tab_simple'), 'full' => __('admin.html_preview_tab_full')] as $cleOnglet => $libelleOnglet)
                        <button type="button" role="tab" x-on:click="onglet = '{{ $cleOnglet }}'" :aria-selected="onglet === '{{ $cleOnglet }}'"
                                :class="onglet === '{{ $cleOnglet }}' ? 'bg-indigo-600 text-white' : 'text-gray-600 dark:text-gray-300'" class="rounded-md px-3 py-1" data-email-tab="{{ $cleOnglet }}">{{ $libelleOnglet }}</button>
                    @endforeach
                </div>
                <div class="flex items-center gap-3 text-sm">
                    @if($editions->isNotEmpty())
                        <a href="{{ $editions['fr'] ?? $editions->first() }}" :href="@js($editions->all())[locale] ?? @js($editions->first())"
                           class="inline-flex items-center rounded-lg border border-gray-300 px-3 py-1 font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                           x-text="@js(collect(\App\Http\Controllers\Admin\OrgNewsletterController::LANGUES)->mapWithKeys(fn ($l) => [$l => __('org_email.newsletter_template_edit', ['language' => __('org_email.language_'.$l)])])->all())[locale]"
                           data-org-newsletter-edit-template>{{ __('org_email.newsletter_template_edit', ['language' => __('org_email.language_fr')]) }}</a>
                    @endif
                    <select x-model="locale" class="rounded-lg border-gray-300 py-1 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100" aria-label="{{ __('org_email.newsletter_language') }}">
                        <option value="fr">{{ __('org_email.language_fr') }}</option>
                        <option value="en">{{ __('org_email.language_en') }}</option>
                    </select>
                    <span x-show="chargement" class="text-xs text-gray-500">{{ __('org_email.newsletter_updating') }}</span>
                </div>
            </div>

            <p x-show="erreur" x-text="erreur" class="text-sm text-red-600"></p>

            <template x-if="rendu && rendu.html">
                <div>
                    <p class="mb-2 text-sm text-gray-700 dark:text-gray-200">
                        <span class="text-gray-500">{{ __('org_email.newsletter_preview_subject') }}</span> <strong x-text="rendu.subject"></strong>
                        <span x-show="rendu.newcomers_since" class="text-xs text-gray-500" x-text="'— ' + @js(__('org_email.newsletter_newcomers_from')) + ' ' + rendu.newcomers_since"></span>
                    </p>
                    <iframe x-show="onglet === 'apercu'" :srcdoc="rendu.html" title="{{ __('org_email.newsletter_preview_frame') }}" sandbox=""
                            style="height: max(70vh, 1100px)" data-org-newsletter-preview-frame
                            class="w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700"></iframe>
                    <pre x-show="onglet === 'simple'" x-text="rendu.simple" style="height: max(70vh, 1100px)" data-email-code-simple
                         class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
                    <pre x-show="onglet === 'full'" x-text="rendu.html" style="height: max(70vh, 1100px)" data-email-code-full
                         class="overflow-auto whitespace-pre-wrap break-all rounded-lg bg-gray-900 p-4 text-xs text-gray-100"></pre>
                </div>
            </template>
        </section>
    </div>

    @if($historique->isNotEmpty())
        <section class="mt-8 {{ $carte }}" data-org-newsletter-history>
            <h2 class="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('org_email.newsletter_history') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm dark:divide-gray-700">
                @foreach($historique as $envoi)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('organization.admin.newsletter.show', ['organization' => $slug, 'send' => $envoi->id]) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">
                            {{ $envoi->created_at->timezone('Europe/Paris')->format('d/m/Y H:i') }}@if($envoi->creator) — {{ $envoi->creator->full_name }}@endif
                        </a>
                        <span class="text-gray-500">{{ __('org_email.newsletter_history_line', ['sent' => $envoi->sent_count, 'total' => $envoi->total_recipients]) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-org-admin-layout>
