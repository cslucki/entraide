{{-- TASK-1942 I (demande Cyril, 09/12) — le bloc « publier » pose en tete du Flux.

     Il remplace l'invite d'une ligne. On n'y ecrit pas : le texte, les boutons
     de mise en forme, « Mentionner » et « Publier » ouvrent la fenetre « Nouvelle
     annonce » (la seule zone de saisie) ; « Photo » ouvre d'abord le choix du
     fichier, puis la fenetre. Les Boucles se cochent ici ou dans la fenetre :
     ce sont les MEMES proprietes Livewire (`selectedLoops`, `allLoops`).

     Dessous, les cases menent aux formulaires des autres modules et disent ce
     qui s'y est passe en dernier (`RaccourcisDuComposeur`).

     TASK-1942 M — une case porte DEUX liens, donc ce n'est plus un <a> (un lien
     dans un lien est interdit) : le titre mene au formulaire et son `::after`
     couvre toute la case ; l'element cite (`.bp-case__dernier`) passe au-dessus
     et mene a cet element.

     Deux variantes, choisies par Organization (`bouclepro_themes.composeur_teinte`) :
     - `aplats` : cases de couleur pleine, les memes en clair et en sombre ;
     - `teinte` : cases teintees aux couleurs du theme (`--bp-card-*`) ; la carte
       ou l'on ecrit, son menu des Boucles et « Publier » prennent eux aussi les
       jetons du theme (`--bp-panel`, `--bp-border`, `--bp-primary`...). Les classes
       Tailwind grises/indigo restent le rendu de la variante `aplats`.

     Sur telephone (moins de 640 px), les cases sont compactes : icone et titre
     sur une ligne, sans la ligne « Dernier... » — le bloc ne doit pas repousser la
     premiere annonce hors de l'ecran. Cette regle vient APRES celles des deux
     variantes : a specificite egale, c'est l'ordre qui la fait gagner.

     Variables : celles du composant + `$moi`, `$prenom`. Aucun commentaire dans
     le <style> : il serait rendu dans la page. --}}
@php
    $_nomsChoisis = collect($loops)
        ->filter(fn ($b) => in_array((string) data_get($b, 'id'), array_map('strval', $selectedLoops), true))
        ->pluck('name')->values();
    $_resumeBoucles = match (true) {
        count($loops) === 0 => __('feed-post.no_loops'),
        $allLoops || (count($loops) > 1 && $_nomsChoisis->count() === count($loops)) => __('feed-post.all_loops'),
        $_nomsChoisis->isEmpty() => __('feed-post.bloc_boucles_choisir'),
        default => $_nomsChoisis->first().($_nomsChoisis->count() > 1 ? ' +'.($_nomsChoisis->count() - 1) : ''),
    };

    // La ligne « vivante » d'une case : le gabarit vient du lexique, le titre
    // (donnee d'un membre) est echappe ICI avant d'etre mis en gras. Gabarit et
    // titre passent par `insecables()` : aucun guillemet ni signe isole en
    // debut de ligne (TASK-1942 N).
    $_insecables = fn (string $texte): string => \App\Support\Feed\RaccourcisDuComposeur::insecables($texte);
    $_echo = function (array $case) use ($variante, $_insecables): string {
        if ($case['titre'] === null) {
            return e(__('feed-post.raccourcis_vide.'.$case['cle']));
        }

        $fort = $case['cle'] === 'agenda'
            ? $case['titre']
            : strtr(__('feed-post.raccourcis_citation'), [':titre' => $case['titre']]);
        $date = '';

        if ($case['quand'] !== null) {
            $date = $case['quand']->translatedFormat(__('feed-post.raccourcis_date'));

            if ($variante === 'teinte') {
                $date = strtr(__('feed-post.raccourcis_quand'), [
                    ':date' => $date,
                    ':heure' => $case['quand']->translatedFormat(__($case['quand']->minute === 0 ? 'feed-post.raccourcis_heure_ronde' : 'feed-post.raccourcis_heure')),
                ]);
            }
        }

        $cite = '<b>'.e($_insecables($fort)).'</b>';

        if (($case['lien'] ?? null) !== null) {
            $cite = '<a href="'.e($case['lien']).'" class="bp-case__dernier" data-feed-shortcut-dernier>'.$cite.'</a>';
        }

        return strtr($_insecables(e(__('feed-post.raccourcis_echo.'.$variante.'.'.$case['cle']))), [
            ':fort' => $cite,
            ':date' => e($date),
        ]);
    };
    $_outil = 'bp-outil hidden h-9 w-9 shrink-0 place-items-center rounded-full text-gray-500 transition hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--bp-accent)] sm:grid dark:text-gray-400 dark:hover:bg-gray-800';
@endphp
<div data-feed-composer-bloc data-variante-bloc="{{ $variante }}">
    <style>
        [data-feed-composer-bloc] .bp-boucles-pastille{color:var(--bp-accent);border:1px solid color-mix(in srgb,var(--bp-accent) 45%,transparent);background:color-mix(in srgb,var(--bp-accent) 9%,transparent)}
        [data-feed-composer-bloc] .bp-cases{display:grid;gap:.625rem;margin-top:.625rem;grid-template-columns:repeat(2,minmax(0,1fr))}
        [data-feed-composer-bloc] .bp-cases>.bp-case:last-child:nth-child(odd){grid-column:span 2}
        [data-feed-composer-bloc] .bp-case{--r:1.375rem;position:relative;display:flex;flex-direction:column;gap:.5rem;min-width:0;padding:.95rem;border-radius:var(--r);transition:border-color .15s,filter .15s}
        [data-feed-composer-bloc] .bp-case__pastille{display:grid;place-items:center;width:2.25rem;height:2.25rem;border-radius:.75rem;flex:none}
        [data-feed-composer-bloc] .bp-case__pastille svg{width:1.125rem;height:1.125rem}
        [data-feed-composer-bloc] .bp-case__titre{font-weight:800;line-height:1.25;color:inherit;text-decoration:none}
        [data-feed-composer-bloc] .bp-case__titre::after{content:"";position:absolute;inset:0;border-radius:var(--r)}
        [data-feed-composer-bloc] .bp-case__titre:focus-visible{outline:none}
        [data-feed-composer-bloc] .bp-case__titre:focus-visible::after{outline:2px solid var(--bp-accent);outline-offset:2px}
        [data-feed-composer-bloc] .bp-case__dernier{position:relative;z-index:1;color:inherit;text-decoration:underline;text-decoration-thickness:1px;text-underline-offset:2px;text-decoration-color:color-mix(in srgb,currentColor 45%,transparent);border-radius:.25rem}
        [data-feed-composer-bloc] .bp-case__dernier:hover,[data-feed-composer-bloc] .bp-case__dernier:focus-visible{text-decoration-color:currentColor;text-decoration-thickness:2px}
        [data-feed-composer-bloc] .bp-case__dernier:focus-visible{outline:2px solid var(--bp-accent);outline-offset:2px}
        [data-feed-composer-bloc] .bp-case__echo{margin-top:auto;font-size:.78rem;font-weight:600;line-height:1.35;overflow-wrap:anywhere}
        [data-variante-bloc="aplats"] .bp-case{min-height:8.5rem;background:var(--f);color:#10192b}
        [data-variante-bloc="aplats"] .bp-case:hover{filter:brightness(1.06)}
        [data-variante-bloc="aplats"] .bp-case--agenda{--f:#ff8d9a}
        [data-variante-bloc="aplats"] .bp-case--question{--f:#5ed3e9}
        [data-variante-bloc="aplats"] .bp-case--article{--f:#f2a93b}
        [data-variante-bloc="aplats"] .bp-case--service{--f:#98e078}
        [data-variante-bloc="aplats"] .bp-case__pastille{background:rgba(16,25,43,.13)}
        [data-variante-bloc="aplats"] .bp-case__titre{font-size:1.0625rem;letter-spacing:-.01em;margin-top:.25rem}
        [data-variante-bloc="aplats"] .bp-case__echo{color:rgba(16,25,43,.8)}
        [data-variante-bloc="aplats"] .bp-case__echo b{font-weight:600}
        @media (min-width:640px){
            [data-variante-bloc="aplats"] .bp-cases{grid-template-columns:repeat(var(--n),minmax(0,1fr))}
            [data-variante-bloc="aplats"] .bp-cases>.bp-case:last-child:nth-child(odd){grid-column:auto}
        }
        [data-variante-bloc="teinte"] .bp-case{background:color-mix(in srgb,var(--c) 12%,var(--bp-panel));border:1px solid color-mix(in srgb,var(--c) 32%,var(--bp-border));color:var(--bp-text)}
        [data-variante-bloc="teinte"] .bp-case:hover{border-color:var(--c)}
        [data-variante-bloc="teinte"] .bp-case--agenda{--c:var(--bp-card-loop)}
        [data-variante-bloc="teinte"] .bp-case--question{--c:var(--bp-card-exchange)}
        [data-variante-bloc="teinte"] .bp-case--article{--c:var(--bp-card-news)}
        [data-variante-bloc="teinte"] .bp-case--service{--c:var(--bp-card-directory)}
        [data-variante-bloc="teinte"] .bp-case__pastille{background:color-mix(in srgb,var(--c) 22%,transparent);color:color-mix(in srgb,var(--c) 55%,var(--bp-text))}
        [data-variante-bloc="teinte"] .bp-case__titre{font-size:.9375rem}
        [data-variante-bloc="teinte"] .bp-case__echo{background:color-mix(in srgb,var(--bp-panel) 72%,transparent);border-radius:.625rem;padding:.45rem .55rem}
        [data-variante-bloc="teinte"] .bp-case__echo b,[data-variante-bloc="teinte"] .bp-case__dernier{font-weight:800;color:color-mix(in srgb,var(--c) 45%,var(--bp-text))}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-carte,[data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-menu{background:var(--bp-panel);border-color:var(--bp-border)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-invite,[data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-outil,[data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-menu__vide{color:var(--bp-muted)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-invite:hover{color:var(--bp-text)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-barre{border-top-color:var(--bp-border)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-trait{background:var(--bp-border)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-outil:hover,[data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-menu__ligne:hover{background:color-mix(in srgb,var(--bp-text) 8%,transparent)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-photo{color:var(--bp-accent)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-photo:hover{background:color-mix(in srgb,var(--bp-accent) 14%,transparent)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-mention,[data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-menu__coche{color:var(--bp-primary)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-mention:hover{background:color-mix(in srgb,var(--bp-primary) 14%,transparent)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-menu__ligne{color:var(--bp-text);border-color:var(--bp-border)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-publier{background:var(--bp-primary);color:#fff;--tw-ring-color:var(--bp-primary);--tw-ring-offset-color:var(--bp-panel)}
        [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-publier:hover{background:var(--bp-primary-deep)}
        .dark [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-publier{color:var(--bp-panel)}
        .dark [data-feed-composer-bloc][data-variante-bloc="teinte"] .bp-publier:hover{background:color-mix(in srgb,var(--bp-primary) 86%,#fff)}
        @media (max-width:639.98px){
            [data-feed-composer-bloc] .bp-cases{gap:.5rem;margin-top:.5rem}
            [data-feed-composer-bloc] .bp-case{--r:1rem;flex-direction:row;align-items:center;gap:.55rem;min-height:0;padding:.6rem .7rem}
            [data-feed-composer-bloc] .bp-case__pastille{width:1.875rem;height:1.875rem;border-radius:.625rem}
            [data-feed-composer-bloc] .bp-case__titre{margin-top:0;font-size:.8125rem;line-height:1.2}
            [data-feed-composer-bloc] .bp-case__echo{display:none}
        }
        @media (prefers-reduced-motion:reduce){[data-feed-composer-bloc] .bp-case{transition:none}}
    </style>

    <div class="bp-carte rounded-3xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <div class="flex gap-3.5">
            <div class="hidden shrink-0 sm:block"><x-user-avatar :user="$moi" size="md" variant="solid" /></div>
            <div class="min-w-0 flex-1">
                {{-- Dans quelles Boucles : plusieurs au choix. --}}
                <div class="relative inline-block max-w-full" data-feed-bloc-boucles
                     x-data="{ menu: false }" x-on:click.outside="menu = false" x-on:keydown.escape.stop="menu = false">
                    <button type="button" x-on:click="menu = ! menu" x-bind:aria-expanded="menu" aria-haspopup="true"
                            class="bp-boucles-pastille inline-flex max-w-full items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--bp-accent)]">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="12" cy="12" r="7.5"/><circle cx="12" cy="12" r="2.6"/></svg>
                        <span class="truncate" data-feed-bloc-boucles-resume>{{ $_resumeBoucles }}</span>
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div x-cloak x-show="menu" x-transition.opacity.duration.100ms role="group" aria-label="{{ __('feed-post.composer_audience') }}"
                         class="bp-menu absolute left-0 top-full z-30 mt-1.5 w-72 max-w-[calc(100vw-4rem)] rounded-2xl border border-gray-200 bg-white p-1.5 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                        @if(count($loops) > 1)
                            <label class="bp-menu__ligne mb-1 flex cursor-pointer items-center gap-2.5 rounded-xl border-b border-gray-100 px-2.5 py-2.5 text-sm font-semibold text-gray-800 hover:bg-gray-100 dark:border-gray-800 dark:text-gray-100 dark:hover:bg-gray-800">
                                <input type="checkbox" wire:model.live="allLoops" class="bp-menu__coche h-[18px] w-[18px] rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                {{ __('feed-post.all_loops') }}
                            </label>
                        @endif
                        @forelse($loops as $_boucle)
                            <label class="bp-menu__ligne flex cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-100 dark:text-gray-100 dark:hover:bg-gray-800 {{ $allLoops ? 'opacity-70' : '' }}">
                                <input type="checkbox" wire:model.live="selectedLoops" value="{{ data_get($_boucle, 'id') }}" @disabled($allLoops) class="bp-menu__coche h-[18px] w-[18px] rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="min-w-0 truncate">{{ data_get($_boucle, 'name') }}</span>
                            </label>
                        @empty
                            <p class="bp-menu__vide px-2.5 py-2 text-sm text-gray-500 dark:text-gray-400">{{ __('feed-post.no_loops') }}</p>
                        @endforelse
                    </div>
                </div>

                <button type="button" data-feed-composer-trigger x-on:click="ouvrir()"
                        class="bp-invite block w-full rounded-lg py-2.5 text-left text-lg font-medium text-gray-500 transition hover:text-gray-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--bp-accent)] sm:text-xl dark:text-gray-400 dark:hover:text-gray-100">
                    {{ __('feed-post.composer_placeholder', ['name' => $prenom]) }}
                </button>

                <div class="bp-barre flex items-center gap-0.5 border-t border-gray-200 pt-2.5 dark:border-gray-700" data-feed-bloc-barre>
                    <button type="button" x-on:click="choisirPhoto()" data-feed-bloc-photo title="{{ __('feed-post.composer_photo') }}" aria-label="{{ __('feed-post.composer_photo') }}"
                            class="bp-photo grid h-9 w-9 shrink-0 place-items-center rounded-full text-emerald-600 transition hover:bg-emerald-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--bp-accent)] dark:text-emerald-400 dark:hover:bg-emerald-900/30">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.8"/><path d="m21 16-5.2-5.2a1.5 1.5 0 0 0-2.1 0L5 19.5"/></svg>
                    </button>
                    @if($mentions)
                        <button type="button" x-on:click="ouvrir('mention')" data-feed-bloc-mention title="{{ __('feed-post.bloc_mentionner') }}" aria-label="{{ __('feed-post.bloc_mentionner') }}"
                                class="bp-mention grid h-9 w-9 shrink-0 place-items-center rounded-full text-sky-600 transition hover:bg-sky-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--bp-accent)] dark:text-sky-400 dark:hover:bg-sky-900/30">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3.8"/><path d="M15.8 12v1.4a2.6 2.6 0 0 0 5.2 0V12a9 9 0 1 0-3.6 7.2"/></svg>
                        </button>
                    @endif
                    <span class="bp-trait mx-1.5 hidden h-5 w-px bg-gray-200 sm:block dark:bg-gray-700" aria-hidden="true"></span>
                    <button type="button" x-on:click="ouvrir()" title="{{ __('ai.markdown_bold') }}" aria-label="{{ __('ai.markdown_bold') }}" class="{{ $_outil }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 5h6a3.5 3.5 0 0 1 0 7H7zM7 12h7a3.5 3.5 0 0 1 0 7H7z"/></svg>
                    </button>
                    <button type="button" x-on:click="ouvrir()" title="{{ __('ai.markdown_link') }}" aria-label="{{ __('ai.markdown_link') }}" class="{{ $_outil }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/></svg>
                    </button>
                    <button type="button" x-on:click="ouvrir()" title="{{ __('ai.markdown_bullet_list') }}" aria-label="{{ __('ai.markdown_bullet_list') }}" class="{{ $_outil }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><path d="M9 6.5h11M9 12h11M9 17.5h11"/><circle cx="4.5" cy="6.5" r="1" fill="currentColor"/><circle cx="4.5" cy="12" r="1" fill="currentColor"/><circle cx="4.5" cy="17.5" r="1" fill="currentColor"/></svg>
                    </button>
                    <button type="button" x-on:click="ouvrir()" title="{{ __('ai.markdown_youtube') }}" aria-label="{{ __('ai.markdown_youtube') }}" class="{{ $_outil }}">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2.5"/><path d="m16 10.5 5-3v9l-5-3z"/></svg>
                    </button>
                    <button type="button" x-on:click="ouvrir()" data-feed-bloc-publier
                            class="bp-publier ml-auto shrink-0 rounded-full bg-indigo-600 px-5 py-2.5 text-sm font-extrabold text-white shadow-sm transition hover:bg-indigo-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900">
                        {{ __('feed-post.composer_publish') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if(count($raccourcis) > 0)
        <div class="bp-cases" style="--n: {{ count($raccourcis) }}" data-feed-composer-shortcuts>
            @foreach($raccourcis as $_case)
                <div class="bp-case bp-case--{{ $_case['cle'] }}" data-feed-shortcut="{{ $_case['cle'] }}">
                    <span class="bp-case__pastille" aria-hidden="true">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            @switch($_case['cle'])
                                @case('agenda')
                                    <rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/><circle cx="12" cy="15" r="1.4" fill="currentColor"/>
                                    @break
                                @case('question')
                                    <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H11l-4.5 4v-4A2.5 2.5 0 0 1 4 13.5z"/><path d="M10 8a2 2 0 1 1 2.6 1.9c-.4.2-.6.5-.6.9v.4M12 13.2v.1"/>
                                    @break
                                @case('article')
                                    <rect x="3.5" y="3.5" width="17" height="17" rx="3"/><path d="M7.5 8.5h9M7.5 12h9M7.5 15.5h5.5"/>
                                    @break
                                @default
                                    <rect x="3.5" y="4" width="17" height="11.5" rx="2.5"/><path d="M12 15.5v2.5M8 20.5l4-2.5 4 2.5M7.5 8.5h5M7.5 11.5h8.5"/>
                            @endswitch
                        </svg>
                    </span>
                    <a href="{{ $_case['url'] }}" class="bp-case__titre" data-feed-shortcut-creer>{{ __('feed-post.raccourcis.'.$variante.'.'.$_case['cle']) }}</a>
                    <span class="bp-case__echo" data-feed-shortcut-echo>{!! $_echo($_case) !!}</span>
                </div>
            @endforeach
        </div>
    @endif
</div>
