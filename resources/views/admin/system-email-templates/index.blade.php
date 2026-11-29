<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('admin.emailer_system') }}
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg overflow-hidden">
                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <p class="text-sm text-gray-500 dark:text-gray-400 max-w-3xl">
                            {{ __('admin.system_email_desc') }}
                        </p>

                        {{-- TASK-1894 — tous les gabarits d'une langue sur une page. --}}
                        <a href="{{ route('admin.system-email-templates.view-all', ['locale' => in_array($localeSelectionnee, ['fr', 'en'], true) ? $localeSelectionnee : 'fr']) }}"
                           data-system-email-view-all-link
                           class="shrink-0 inline-flex items-center rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                            {{ __('admin.system_email_view_all') }}
                        </a>
                    </div>

                    {{-- TASK-1694 bug AD — DEUX nombres, pas un.
                         Le compte affiche seul laisserait croire que la base n'en
                         contient pas davantage des qu'un filtre est pose. Le total
                         porte sur la table entiere, jamais sur le filtre courant. --}}
                    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs" data-system-email-counters>
                        <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-1 font-medium text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200"
                              data-system-email-count-shown="{{ $compteurs['affiches'] }}">
                            {{-- TASK-1795 correctif 10 — `trans_choice()`, pas `__()`.
                                 La cle est une chaine de PLURALISATION
                                 (`{0}…|{1}…|[2,*]…`). `__()` ne la resout pas :
                                 il rendait les trois branches collees, ce que
                                 Cyril a lu comme « une mention non traduite ».
                                 Mesure : `__()` -> « {0}Aucun gabarit
                                 affiché|{1}1 gabarit affiché|[2,*]40 gabarits
                                 affichés » ; `trans_choice()` -> « 40 gabarits
                                 affichés ». Le fichier de langue etait juste. --}}
                            {{ trans_choice('admin.system_email_count_shown', $compteurs['affiches'], ['count' => $compteurs['affiches']]) }}
                        </span>

                        @if($compteurs['affiches'] !== $compteurs['total'])
                            <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-1 text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                  data-system-email-count-total="{{ $compteurs['total'] }}">
                                {{ __('admin.system_email_count_total', ['count' => $compteurs['total']]) }}
                            </span>
                        @endif

                        <span class="text-gray-500 dark:text-gray-400"
                              data-system-email-count-breakdown="{{ $compteurs['globaux'] }}/{{ $compteurs['tenants'] }}">
                            {{ __('admin.system_email_count_breakdown', ['globaux' => $compteurs['globaux'], 'tenants' => $compteurs['tenants']]) }}
                        </span>
                    </div>
                </div>

                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700">
                    <form method="GET" class="flex flex-wrap gap-4 items-end">
                        {{-- TASK-1659 : un filtre par slug arrive par l'URL (lien
                             « Gérer le modèle d'email »). Il doit survivre a une
                             soumission du formulaire, sinon filtrer par langue
                             ramenerait toute la liste. --}}
                        @if(request('slug'))
                            <input type="hidden" name="slug" value="{{ request('slug') }}">
                        @endif
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.organization') }}</label>
                            <select name="organization_id" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                <option value="">{{ __('admin.all_organizations') }}</option>
                                {{-- TASK-1694 bug O — « Global » est une VALEUR du filtre, pas
                                     son absence : le filtre vide veut dire « toutes », ce qui ne
                                     permettait pas de demander « seulement les Global ». --}}
                                <option value="{{ \App\Http\Controllers\Admin\AdminSystemEmailTemplatesController::FILTRE_GLOBAL }}"
                                        @selected(request('organization_id') === \App\Http\Controllers\Admin\AdminSystemEmailTemplatesController::FILTRE_GLOBAL)>
                                    {{ __('admin.system_email_only_global') }}
                                </option>
                                @foreach($organizations as $org)
                                    <option value="{{ $org->id }}" @selected(request('organization_id') == $org->id)>{{ $org->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.locale') }}</label>
                            <select name="locale" class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                {{-- TASK-1795 correctif 10 — `@selected` lit la langue RETENUE,
                                     pas la requete. Avec un defaut cote serveur, lire
                                     `request('locale')` aurait laisse le selecteur sur
                                     « Toutes les langues » pendant que la liste n'en montrait
                                     qu'une : l'ecran aurait menti sur son propre filtre. --}}
                                <option value="" @selected($localeSelectionnee === '')>{{ __('admin.all_locales') }}</option>
                                <option value="fr" @selected($localeSelectionnee === 'fr')>FR</option>
                                <option value="en" @selected($localeSelectionnee === 'en')>EN</option>
                            </select>
                        </div>
                        <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                            {{ __('admin.filter') }}
                        </button>
                        @if(request('organization_id') || $localeSelectionnee !== \App\Http\Controllers\Admin\AdminSystemEmailTemplatesController::LOCALE_PAR_DEFAUT)
                            <a href="{{ route('admin.system-email-templates', array_filter(['slug' => request('slug')])) }}" class="px-4 py-2 border border-gray-300 dark:border-gray-600 text-sm rounded-md hover:bg-gray-50 dark:hover:bg-gray-700">
                                {{ __('admin.clear') }}
                            </a>
                        @endif
                    </form>
                </div>

                {{-- TASK-1681 — le MODELE SYSTEME PAR DEFAUT, visible meme sans
                     surcharge DB : c'est lui que le mailer utilise (repli Blade).
                     La carte offre la creation d'UNE personnalisation, creee
                     DESACTIVEE (l'admin relit puis active — jamais un HTML brut
                     qui prendrait le pas d'office, regression du 01/10). --}}
                @if($defaultTemplate)
                <div class="p-4 sm:p-6 border-b border-gray-200 dark:border-gray-700">
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/60 p-4 dark:border-indigo-800 dark:bg-indigo-900/20">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $defaultTemplate['name'] }}</span>
                            <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">{{ __('admin.system_email_default_badge') }}</span>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">
                                {{ $defaultTemplate['has_enabled_override'] ? __('admin.system_email_default_in_use_partial') : __('admin.system_email_default_in_use') }}
                            </span>
                        </div>
                        <form method="POST" action="{{ route('admin.system-email-templates.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
                            @csrf
                            <input type="hidden" name="slug" value="{{ $defaultTemplate['slug'] }}">
                            <div>
                                <label for="customize_organization_id" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.organization') }}</label>
                                {{-- TASK-1694 bug O — « Global » est le PREMIER choix, et le
                                     defaut. Ce champ etait `required` cote serveur : l'ecran ne
                                     SAVAIT PAS creer une ligne globale, et toute creation
                                     naissait rattachee a une Organization. C'est la cause
                                     mecanique du desordre constate le 23/10. --}}
                                <select name="organization_id" id="customize_organization_id"
                                        class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm"
                                        data-system-email-scope>
                                    <option value="">{{ __('admin.system_email_scope_global') }}</option>
                                    @foreach($organizations as $org)
                                        <option value="{{ $org->id }}" @selected(request('organization_id') == $org->id)>{{ $org->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="customize_locale" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.locale') }}</label>
                                <select name="locale" id="customize_locale" required
                                        class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 text-sm">
                                    <option value="fr">FR</option>
                                    <option value="en">EN</option>
                                </select>
                            </div>
                            <button type="submit" class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                                {{ __('admin.system_email_create_customization') }}
                            </button>
                        </form>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.system_email_create_customization_hint') }}</p>
                    </div>
                </div>
                @endif

                <div class="p-4 sm:p-6">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-900/50">
                                {{-- TASK-1795 correctif 10 — l'ordre et le nombre de colonnes.

                                     Demande de Cyril : « Mettre la colonne "Nom", après la
                                     colonne "Sujet" » et « Supprimer la colonne "LOCALE" ».

                                     La LOCALE part parce que l'ecran s'ouvre desormais sur UNE
                                     langue : une colonne qui repete la meme valeur sur toutes
                                     les lignes ne renseigne rien. Elle reste lisible quand le
                                     filtre autorise plusieurs langues — voir la pastille posee
                                     sur le Sujet plus bas.

                                     RESPONSIVE : `Organisation` et `Slug` ne s'affichent qu'a
                                     partir de `md`. Ce sont les deux colonnes dont on peut se
                                     passer sur un telephone — l'Organization est deja le filtre
                                     en haut de page, et le slug est un identifiant technique.
                                     Le Sujet, le Nom et le Statut restent, qui sont ce qu'on
                                     vient lire. Le rembourrage passe de `px-6` a `px-3` sous
                                     `sm` : six fois 48 px de marge suffisaient a forcer le
                                     defilement horizontal. --}}
                                <tr>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider hidden md:table-cell">{{ __('admin.organization') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.system_email_subject_column') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.common_name') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider hidden md:table-cell">{{ __('admin.slug') }}</th>
                                    <th class="px-3 sm:px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">{{ __('admin.status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                @forelse($templates as $template)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm text-gray-700 dark:text-gray-300 hidden md:table-cell">
                                            @if($template->organization)
                                                <a href="{{ route('admin.organizations.edit', $template->organization) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                    {{ $template->organization->name }}
                                                </a>
                                            @else
                                                <span class="text-gray-400 italic">{{ __('admin.global') }}</span>
                                            @endif
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 text-sm text-gray-700 dark:text-gray-300 max-w-[14rem] sm:max-w-xs truncate">
                                            {{-- TASK-1795 correctif 10 — la LANGUE, seulement quand elle
                                                 distingue quelque chose. La colonne LOCALE est retiree ;
                                                 mais si le filtre autorise plusieurs langues, deux lignes
                                                 du meme gabarit deviendraient indiscernables. La pastille
                                                 ne s'affiche donc que dans ce cas — une information qui
                                                 n'apparait que lorsqu'elle departage. --}}
                                            @if($localeSelectionnee === '')
                                                <span class="mr-1.5 inline-flex items-center rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-mono font-medium text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                                      data-template-locale="{{ $template->locale }}">{{ strtoupper($template->locale ?? '-') }}</span>
                                            @endif
                                            {{ $template->subject }}
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 text-sm font-medium">
                                            {{-- TASK-1681 — le NOM est le lien d'edition : la
                                                 colonne Action vivait hors ecran a droite, et
                                                 la ligne semblait inerte. --}}
                                            <a href="{{ route('admin.system-email-templates.edit', ['systemEmailTemplate' => $template, 'redirect' => request()->fullUrl()]) }}"
                                               class="text-indigo-600 dark:text-indigo-400 hover:underline">
                                                {{ $template->name }}
                                            </a>
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400 font-mono hidden md:table-cell">
                                            {{ $template->slug }}
                                        </td>
                                        <td class="px-3 sm:px-6 py-4 whitespace-nowrap text-sm">
                                            @if($template->enabled)
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">
                                                    {{ __('admin.active') }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300">
                                                    {{ __('admin.inactive') }}
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-3 sm:px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                            {{-- TASK-1681 — arrive filtre par slug (lien de
                                                 bulk-create), une liste vide est l'etat NORMAL :
                                                 la surcharge est facultative, l'email part avec
                                                 le modele par defaut. Le dire, plutot qu'une
                                                 page vide inquietante. --}}
                                            @if(request('slug'))
                                                {{ __('admin.system_email_no_override') }}
                                            @else
                                                {{ __('admin.no_system_templates') }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-admin-layout>
