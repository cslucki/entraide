@inject('_aiGate', 'App\\Support\\Ai\\AiSurfaceGate')
@php
    $requestTerm = app()->getLocale() === 'en' ? __('marketplace.request_term') : ($T['request'] ?? __('marketplace.request_term'));
    $_reqOrgSlug = request()->route('organization');
    $_reqStoreAction = $_reqOrgSlug && Route::has('organization.requests.store') ? route('organization.requests.store', ['organization' => $_reqOrgSlug]) : route('requests.store');
    $_reqAiFormulateAction = $_reqOrgSlug && Route::has('organization.requests.ai-formulate') ? route('organization.requests.ai-formulate', ['organization' => $_reqOrgSlug]) : route('requests.ai-formulate');
    $pointMin = $organization->servicePointsMin();
    $pointMax = $organization->servicePointsMax();
    $pointHelpContext = ['organization' => $organization->name, 'min' => $pointMin, 'max' => $pointMax];
@endphp

{{-- TASK-1749 — `back` fait rendre la barre du haut standard a la place de
     l'en-tete d'origine. Le retour va au tableau de bord, scope sur
     l'Organization par `organizationScopedUrl()`. --}}
<x-page :heading="__('marketplace.request_create_heading', ['request' => $requestTerm])" width="3xl"
        :back="organizationScopedUrl('dashboard', 'organization.dashboard')"
        :back-label="__('dashboard.back_to_dashboard')">

        <!-- Note pédagogique -->
        <div class="mb-6 flex gap-3 bg-green-50 dark:bg-green-900/30 rounded-xl p-4 text-sm text-green-700 dark:text-green-300">
            <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <div>
                <p class="font-semibold mb-1">{{ __('marketplace.request_intro_title', ['request' => $requestTerm]) }}</p>
                <p class="opacity-80">{{ __('marketplace.request_intro_body') }}</p>
            </div>
        </div>

        {{-- TASK-1693 bug AF — meme garde que sur Proposer de l'aide : l'aide
             a reformuler ne s'offre que si l'IA est utilisable ici. --}}
        {{-- TASK-1929 correctif 4 : et la fonction n'est pas coupee ici. --}}
        @if($_aiGate->featureAvailableHere(\App\Support\Ai\AiFeature::REQUEST_FORMULATE))
        <div data-ai-formulate-block x-data="{
            loading: false,
            suggestion: null,
            error: null,
            canFormulate: false,
            errorMessageFallback: '',
            init() {
                this.errorMessageFallback = this.$el.dataset.errorMessage || '';
                this.refreshCanFormulate();
                document.addEventListener('input', (event) => {
                    if ((event.target.name === 'title' || event.target.name === 'description') && event.target.closest('form[data-marketplace-validation]')) {
                        this.refreshCanFormulate();
                    }
                });
            },
            refreshCanFormulate() {
                const form = document.querySelector('form[data-marketplace-validation]');
                const title = form?.querySelector('[name=\'title\']')?.value?.trim() || '';
                const description = form?.querySelector('[name=\'description\']')?.value?.trim() || '';
                this.canFormulate = title !== '' || description !== '';
            },
            async formulate() {
                this.loading = true;
                this.error = null;
                this.suggestion = null;
                try {
                    const form = document.querySelector('form[data-marketplace-validation]');
                    const payload = new FormData();
                    payload.append('title', form.querySelector('[name=\'title\']')?.value || '');
                    payload.append('description', form.querySelector('[name=\'description\']')?.value || '');
                    const token = document.querySelector('meta[name=\'csrf-token\']')?.getAttribute('content') || '';
                    const response = await fetch('{{ $_reqAiFormulateAction }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
                        body: payload
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        this.error = data.error || this.errorMessageFallback;
                        return;
                    }
                    this.suggestion = data.suggestion;
                } catch (exception) {
                    this.error = this.errorMessageFallback;
                } finally {
                    this.loading = false;
                }
            },
            applySuggestion() {
                if (!this.suggestion) return;
                const form = document.querySelector('form[data-marketplace-validation]');
                const title = form.querySelector('[name=\'title\']');
                const description = form.querySelector('[name=\'description\']');
                const category = form.querySelector('[name=\'category_id\']');
                if (title && this.suggestion.title) {
                    title.value = this.suggestion.title;
                    title.dispatchEvent(new Event('input', { bubbles: true }));
                }
                /* TASK-1818 — la description doit passer par TipTap, pas par le textarea
                   cache. Depuis T1773 le composant d'edition Markdown rend un editeur
                   TipTap et relegue le champ soumis a un textarea cache : ecrire
                   directement dans ce dernier remplissait l'envoi sans rien changer a
                   l'ecran. L'auteur voyait son texte d'origine et postait la
                   suggestion — les deux divergeaient en silence.

                   On reprend le contrat deja utilise par le formulaire d'offre d'aide :
                   l'evenement set-content ecrit DANS l'editeur, dont le onUpdate
                   reecrit le textarea. emitUpdate vaut true par defaut en TipTap 3, la
                   synchronisation est donc acquise, et une saisie manuelle posterieure
                   la maintient.

                   Le repli direct reste indispensable : TipTap peut ne pas s'etre
                   initialise (echec du module, page encore en cours de montage).
                   L'attribut temoin est pose a la toute fin de l'initialisation, il
                   atteste donc un editeur reellement pret, pas seulement present.

                   ATTENTION — ce bloc vit DANS un attribut HTML entre guillemets
                   doubles : aucun guillemet double ici, il refermerait l'attribut et
                   casserait toute la page.

                   Le contrat JSON ne bouge pas : toujours suggestion.description. */
                if (this.suggestion.description) {
                    const editeur = document.querySelector('textarea[name=\'description\'][data-tiptap-target]');
                    if (editeur && editeur.hasAttribute('data-tiptap-initialized')) {
                        document.dispatchEvent(new CustomEvent('bp:markdown-editor:set-content', {
                            detail: { name: 'description', markdown: this.suggestion.description }
                        }));
                    } else if (description) {
                        description.value = this.suggestion.description;
                        description.dispatchEvent(new Event('input', { bubbles: true }));
                    }
                }
                if (category && this.suggestion.category_id && Array.from(category.options).some((option) => option.value === this.suggestion.category_id)) {
                    category.value = this.suggestion.category_id;
                    category.dispatchEvent(new Event('change', { bubbles: true }));
                }
                this.suggestion = null;
                this.error = null;
            },
            dismissSuggestion() {
                this.suggestion = null;
                this.error = null;
            }
        }" data-request-ai-formulation data-error-message="{{ __('ai.request_formulation_error') }}"
             class="mb-6 rounded-xl border border-indigo-200 bg-white p-4 dark:border-indigo-600 dark:bg-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm font-medium text-indigo-700 dark:text-indigo-300">{{ __('ai.request_formulate_cta_title') }}</p>
                <button type="button" @click="formulate()" :disabled="loading || !canFormulate"
                    class="rounded-lg bg-indigo-50 px-4 py-2 text-sm font-medium text-indigo-700 transition hover:bg-indigo-100 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-indigo-900/30 dark:text-indigo-300 dark:hover:bg-indigo-900/50">
                    <span x-show="!loading">✨ {{ __('ai.request_formulate_cta') }}</span>
                    <span x-show="loading">{{ __('ai.request_formulating') }}...</span>
                </button>
            </div>
            <p x-show="!canFormulate" class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('ai.request_formulation_intention_hint') }}</p>

            <div x-show="suggestion" x-transition class="mt-4 rounded-lg border border-indigo-200 bg-indigo-50 p-4 dark:border-indigo-700 dark:bg-indigo-900/20">
                <h4 class="text-sm font-semibold text-indigo-800 dark:text-indigo-200">{{ __('ai.request_suggestion_title') }}</h4>
                <div class="mt-2 space-y-2 text-sm text-indigo-700 dark:text-indigo-300">
                    <p><strong>{{ __('marketplace.title') }} :</strong> <span x-text="suggestion?.title"></span></p>
                    <p class="whitespace-pre-line"><strong>{{ __('marketplace.description') }} :</strong> <span x-text="suggestion?.description"></span></p>
                    <p x-show="suggestion?.category_id"><strong>{{ __('marketplace.category') }} :</strong> <span x-text="suggestion?.category_label"></span></p>
                </div>
                <div class="mt-3 flex flex-wrap gap-2">
                    <button type="button" @click="applySuggestion()" class="rounded-lg bg-indigo-600 px-4 py-1.5 text-sm font-medium text-white transition hover:bg-indigo-700">{{ __('ai.request_apply_suggestion') }}</button>
                    <button type="button" @click="dismissSuggestion()" class="rounded-lg border border-gray-300 px-4 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">{{ __('ai.request_dismiss_suggestion') }}</button>
                </div>
            </div>

            <div x-show="error" x-transition class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-700 dark:bg-red-900/20 dark:text-red-300" x-text="error"></div>
        </div>
        @endif

        @if($errors->any())
        <div class="mb-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 px-4 py-3 rounded-lg text-sm">
            <ul class="list-disc ml-4">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
        @endif

        <x-marketplace-form-validation :attribute-labels="__('marketplace.validation_attributes')" />

        {{-- TASK-1553 — LA CARTE PRE-ENVOI.
             Depuis W2-1, cette page peut arriver PRE-REMPLIE : une description,
             un cercle deja choisi. Sans cette carte, la personne devait decider
             d'envoyer quelque chose sans savoir d'ou cela venait.

             Ce n'est pas un second formulaire : rien n'est editable ici. Le
             formulaire canonique juste en dessous reste le seul lieu d'edition,
             et c'est lui qui porte Annuler / Publier.

             Deux niveaux, jamais confondus (motif T1321) : le FAIT etabli par
             une requete serveur, et la FORMULATION du modele — qui n'est
             jamais une preuve. Aucun compteur : sur ce chemin, le seul fondement
             structure et denombrable est unique et invariable ; « fondee sur 1
             element » serait un compteur decoratif. On MONTRE le fondement au
             lieu de le compter.

             La carte ne promet RIEN : le brouillon est un relais ephemere, il
             a deja ete consomme, et aucune sauvegarde n'est annoncee. --}}
        @php
            $draftProvenance = $draftProvenance ?? null;
            $_pvVerified = is_array($draftProvenance) ? ($draftProvenance['verified'] ?? []) : [];
            $_pvLoopId = collect($_pvVerified)
                ->first(fn ($fait) => ($fait['type'] ?? null) === 'active_membership')['loop_id'] ?? null;
            $_pvLoop = $_pvLoopId ? ($relayLoops->firstWhere('id', $_pvLoopId)) : null;
            $_pvWording = is_array($draftProvenance) ? trim((string) ($draftProvenance['ai_wording']['text'] ?? '')) : '';
            $_pvOrigin = is_array($draftProvenance) ? (string) ($draftProvenance['origin'] ?? '') : '';
        @endphp
        @if($draftProvenance !== null && ($_pvLoop !== null || $_pvWording !== '' || $_pvOrigin !== ''))
        <div class="mb-5 rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-800/60 dark:bg-indigo-950/20"
             data-request-presend-card>
            <p class="text-[11px] font-semibold uppercase tracking-wide text-indigo-700 dark:text-indigo-300">
                {{ __('requests.presend_title') }}
            </p>

            @if($_pvLoop !== null)
            <p class="mt-2 text-sm text-gray-900 dark:text-gray-100" data-request-presend-destination>
                <span class="font-semibold">{{ __('requests.presend_destination') }}</span>
                {{ $_pvLoop->name }}
                {{-- Le nombre ne s'affiche que s'il a ete charge : il vient
                     d'une clause sur la requete des Boucles de relais, qui ne
                     contient que des Boucles dont la personne est membre
                     ACTIVE. Jamais un compte invente. --}}
                @isset($_pvLoop->members_count)
                    <span class="text-gray-500 dark:text-gray-400" data-request-presend-members="{{ $_pvLoop->members_count }}">
                        · {{ trans_choice('requests.presend_members', (int) $_pvLoop->members_count) }}
                    </span>
                @endisset
            </p>
            @endif

            <div class="mt-2 space-y-1">
                @if($_pvLoop !== null)
                <p class="text-xs text-indigo-700 dark:text-indigo-300" data-request-presend-verified>
                    {{ __('loops.help_request_suggested_loop_verified_active_membership') }}
                </p>
                @endif
                @if($_pvWording !== '')
                <p class="text-xs italic text-gray-500 dark:text-gray-400" data-request-presend-ai-wording>
                    {{ __('loops.help_request_suggested_loop_ai_wording') }} : « {{ $_pvWording }} »
                </p>
                @endif
                @if($_pvOrigin !== '')
                <p class="text-xs text-gray-500 dark:text-gray-400" data-request-presend-origin="{{ $_pvOrigin }}">
                    {{ __('requests.presend_origin_'.$_pvOrigin) }}
                </p>
                @endif
            </div>

            <p class="mt-2 text-xs leading-4 text-gray-500 dark:text-gray-400">{{ __('requests.presend_note') }}</p>
        </div>
        @endif

        <form method="POST" action="{{ $_reqStoreAction }}" enctype="multipart/form-data" data-marketplace-validation
              x-data="{ selectedCategory: '{{ old('category_id', '') }}', selectedSkill: '{{ old('skill_id', '') }}', files: [] }">
            @csrf

            {{-- TASK-1749 — la demande que l'on relance.

                 Les champs texte sont deja pre-remplis par `flashInput()` cote
                 controleur. Ce jeton ne sert qu'aux PIECES JOINTES : aucun
                 navigateur n'autorise a pre-remplir un champ `file`, elles sont
                 donc copiees a l'enregistrement.

                 Il est revalide dans `store()` — Organization courante, auteur,
                 statut `closed` — parce qu'un champ cache se modifie. --}}
            @if(($relance ?? null) !== null)
                <input type="hidden" name="relancer_de" value="{{ $relance->id }}">
                <div data-request-relaunch-notice
                     class="mb-6 rounded-xl border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200">
                    {{ __('requests.relaunch_notice', ['title' => $relance->title]) }}
                </div>
            @endif

            <div class="mb-5">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.request_title_label') }} {{ __('marketplace.required') }}</label>
                <input type="text" name="title" value="{{ old('title') }}" required minlength="10" maxlength="255"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500">
            </div>

            <div class="mb-5">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.request_description', ['request' => $requestTerm]) }} {{ __('marketplace.required') }}</label>
                {{-- TASK-1773 (demande Cyril, 06/11) — le MEME editeur que sur
                     « Proposer de l'aide ». Le composant porte deja la garde de
                     longueur minimale et pose un `<textarea name="description">`
                     cache : le POST, la validation serveur et la colonne ne
                     changent pas d'un octet.

                     CONSEQUENCE A NE PAS OUBLIER, et traitee avec : la saisie
                     produit desormais du Markdown. La fiche d'une demande
                     l'affichait en texte brut (`{{ }}` + `whitespace-pre-wrap`),
                     donc les `**gras**` seraient apparus tels quels. Elle rend
                     maintenant le Markdown, comme la fiche d'un service. --}}
                <x-markdown-wysiwyg-editor name="description" :value="old('description')" :placeholder="__('marketplace.request_description_placeholder')" required minLength="100" rows="6" :invalid="$errors->has('description')" />
            </div>

            <div class="mb-5">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.category') }} {{ __('marketplace.required') }}</label>
                <select name="category_id" required x-model="selectedCategory" @change="selectedSkill = ''"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500">
                    <option value="">{{ __('marketplace.select') }}</option>
                    @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(old('category_id') === $cat->id)>{{ $cat->name_b2c }}</option>
                    @endforeach
                </select>
            </div>

            @include('requests.partials.sous-categorie')

            <div class="mb-5">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{{ __('marketplace.request_delivery_mode') }} {{ __('marketplace.required') }}</label>
                <div class="flex gap-3">
                    @foreach(__('marketplace.delivery') as $val => $label)
                    <label class="flex-1 flex items-center justify-center gap-2 px-3 py-2.5 border rounded-lg cursor-pointer text-sm font-medium hover:border-indigo-400 has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50 dark:has-[:checked]:bg-indigo-900/30 dark:text-gray-300 border-gray-200 dark:border-gray-600 transition">
                        <input type="radio" name="delivery_mode" value="{{ $val }}" {{ old('delivery_mode') === $val ? 'checked' : '' }} required class="sr-only">
                        {{ $label }}
                    </label>
                    @endforeach
                </div>
            </div>

            <!-- Explication du système de points -->
            <div class="mb-5 p-4 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-xl text-sm text-amber-800 dark:text-amber-200">
                <p class="font-semibold mb-1">{{ __('marketplace.points_help_title') }}</p>
                <p class="mb-2 opacity-90">{{ __('marketplace.points_request_body', ['organization' => $organization->name]) }}</p>
                {{-- TASK-1773 — le meme recit que sur « Proposer de l'aide » :
                     on y parle de temps partage, plus d'un bareme. Les bornes
                     de l'Organization restent en liste : elles sont du fait,
                     pas du discours. --}}
                <p class="mb-2 opacity-90">{{ __('marketplace.request_points_help_count') }}</p>
                <p class="mb-2 opacity-90">{{ __('marketplace.request_points_help_estimate') }}</p>
                <ul class="space-y-0.5 mb-2 ml-2 opacity-90">
                    @if($pointMin !== null)
                        <li>{{ __('marketplace.points_minimum_allowed', $pointHelpContext) }}</li>
                    @endif
                    @if($pointMax !== null)
                        <li>{{ __('marketplace.points_maximum_allowed', $pointHelpContext) }}</li>
                    @endif
                </ul>

                <hr class="border-amber-200 dark:border-amber-700/50 my-3">
                
                <p class="opacity-90 text-xs">
                    {{ __('marketplace.profile_tip_before') }}
                    <a href="{{ route('profile.edit') }}" class="font-semibold underline decoration-2 underline-offset-2 hover:text-amber-900 dark:hover:text-amber-100">{{ __('marketplace.public_profile') }}</a>
                    {{ __('marketplace.profile_tip_after') }}
                </p>
            </div>

            <div class="mb-5 grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.budget_min') }} {{ __('marketplace.required') }}</label>
                    <input type="number" name="budget_min" value="{{ old('budget_min') }}" @if($pointMin !== null) min="{{ $pointMin }}" @endif @if($pointMax !== null) max="{{ $pointMax }}" @endif required
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.budget_max') }} <span class="text-gray-400">{{ __('marketplace.optional') }}</span></label>
                    <input type="number" name="budget_max" value="{{ old('budget_max') }}" @if($pointMin !== null) min="{{ $pointMin }}" @endif @if($pointMax !== null) max="{{ $pointMax }}" @endif
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500">
                </div>
                {{-- TASK-1773 — les champs se LISENT en minutes, et la valeur
                     envoyee est inchangee. Ce rappel discret est ce qui relie
                     les deux lectures ; sans lui, « 45 minutes » dans un champ
                     nomme budget ne voudrait plus rien dire. --}}
                <p class="col-span-2 -mt-2 text-xs text-gray-500 dark:text-gray-400" data-request-duration-hint>{{ __('marketplace.request_duration_hint') }}</p>
            </div>

            {{-- Fourchettes indicatives — TASK-1707 F1.

                 Le titre etait POSE AU-DESSUS de la boucle et montre des qu'une
                 categorie etait choisie, sans jamais demander si CETTE
                 categorie avait des fourchettes. Resultat en recette OFSH :
                 « Fourchettes indicatives par niveau : » suivi de rien.

                 Le titre descend donc DANS le bloc de chaque categorie, et une
                 categorie sans fourchette n'en produit aucun. Il n'y a plus de
                 balisage a cacher : l'absence est decidee au serveur. --}}
            @foreach($categories as $cat)
                @continue($cat->pointGuidelines->isEmpty())
                <div data-point-ranges="{{ $cat->id }}" x-show="selectedCategory === '{{ $cat->id }}'" class="mb-5 p-3 bg-green-50 dark:bg-green-900/20 rounded-lg">
                    <p class="text-xs font-semibold text-green-700 dark:text-green-300 mb-2">{{ __('marketplace.indicative_ranges_level') }}</p>
                    <div class="flex gap-4 flex-wrap">
                        @foreach($cat->pointGuidelines as $g)
                        <div class="text-xs text-green-600 dark:text-green-400">
                            <span class="font-medium">{{ ucfirst($g->level) }}</span> : {{ $g->points_min }}–{{ $g->points_max }} pts <span class="text-green-400">({{ $g->duration_label }})</span>
                        </div>
                        @endforeach
                    </div>
                </div>
            @endforeach

            {{-- Pièces jointes --}}
            <div class="mb-5"
                 x-data="{
                    files: [],
                    addFiles(e) {
                        const max = 5;
                        const newFiles = Array.from(e.target.files);
                        this.files = [...this.files, ...newFiles].slice(0, max);
                        // rebuild the file input with a DataTransfer
                        const dt = new DataTransfer();
                        this.files.forEach(f => dt.items.add(f));
                        e.target.files = dt.files;
                    },
                    remove(index) {
                        this.files.splice(index, 1);
                        const dt = new DataTransfer();
                        this.files.forEach(f => dt.items.add(f));
                        document.getElementById('attachments-input').files = dt.files;
                    },
                    icon(file) {
                        if (file.type.startsWith('image/')) return '🖼️';
                        if (file.type === 'application/pdf') return '📄';
                        if (file.type.includes('word')) return '📝';
                        if (file.type.includes('excel') || file.type.includes('spreadsheet')) return '📊';
                        return '📎';
                    }
                 }">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                    {{ __('marketplace.attachments') }} <span class="text-gray-400">{{ __('marketplace.attachments_help') }}</span>
                </label>
                <label class="flex flex-col items-center justify-center w-full h-28 border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg cursor-pointer hover:border-indigo-400 dark:hover:border-indigo-500 transition-colors bg-gray-50 dark:bg-gray-800/50">
                    <svg class="w-6 h-6 text-gray-400 mb-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ __('marketplace.attachments_add') }}</span>
                    <span class="text-xs text-gray-400 mt-0.5">{{ __('marketplace.attachments_types') }}</span>
                    <input id="attachments-input" type="file" name="attachments[]" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx"
                        class="hidden" @change="addFiles($event)">
                </label>
                <ul x-show="files.length > 0" class="mt-2 space-y-1">
                    <template x-for="(file, i) in files" :key="i">
                        <li class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-700 px-3 py-1.5 rounded-lg">
                            <span x-text="icon(file)" class="text-base"></span>
                            <span class="flex-1 truncate" x-text="file.name"></span>
                            <span class="text-xs text-gray-400" x-text="@js(__('marketplace.file_size_mb', ['size' => '__SIZE__'])).replace('__SIZE__', (file.size/1024/1024).toFixed(1))"></span>
                            <button type="button" @click="remove(i)" class="text-red-400 hover:text-red-600 text-lg leading-none">&times;</button>
                        </li>
                    </template>
                </ul>
                @error('attachments.*')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="mb-8">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('marketplace.deadline') }} <span class="text-gray-400">{{ __('marketplace.optional') }}</span></label>
                <input type="date" name="deadline" value="{{ old('deadline') }}" min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                    class="px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500">
            </div>

            {{-- TASK-1916 C4 — plusieurs Boucles, en cases a cocher. Le brouillon
                 venu d'une Boucle pose encore `relay_loop_id` : il pre-coche cette
                 Boucle. Hors des Boucles que la personne tient (ou administre),
                 l'envoi attend la validation du proprietaire : on le dit ici. --}}
            @php
                $_relaisCoches = collect(old('relay_loop_ids', array_filter([old('relay_loop_id')])))->map(fn ($id) => (string) $id)->all();
                $_relaisDirects = ($relayLoopsDirect ?? collect())->all();
            @endphp
            <fieldset class="mb-8" data-relay-loops>
                <legend class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ __('requests.relay_loop_label') }} <span class="font-normal text-gray-400">{{ __('marketplace.optional') }}</span></legend>
                @if($relayLoops->isEmpty())
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('requests.relay_loops_none_available') }}</p>
                @else
                    <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">{{ __('requests.relay_loop_help') }}</p>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach($relayLoops as $relayLoop)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 bg-white px-3 py-2.5 transition hover:border-indigo-300 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-indigo-500 dark:has-[:checked]:bg-indigo-900/30">
                                <input type="checkbox" name="relay_loop_ids[]" value="{{ $relayLoop->id }}" data-relay-loop="{{ $relayLoop->id }}"
                                       @checked(in_array((string) $relayLoop->id, $_relaisCoches, true))
                                       class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-900">
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-gray-900 dark:text-gray-100">{{ $relayLoop->name }}</span>
                                    @unless(in_array((string) $relayLoop->id, $_relaisDirects, true))
                                        <span class="block text-xs text-amber-700 dark:text-amber-400" data-relay-loop-approval>{{ __('requests.relay_needs_approval') }}</span>
                                    @endunless
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
                @error('relay_loop_id')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                @error('relay_loop_ids')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                @error('relay_loop_ids.*')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
            </fieldset>

            <div class="flex gap-3">
                <button type="submit" class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium">{{ __('marketplace.publish_request', ['request' => $requestTerm]) }}</button>
                <a href="{{ route('dashboard') }}" class="px-6 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700">{{ __('ui.cancel') }}</a>
            </div>
        </form>
</x-page>
