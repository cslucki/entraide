{{-- TASK-1772 (recette Cyril, 06/11) — `apercu-membre` est emis par la
     gouttiere d'avatar de chaque bulle. L'ecoute est posee ICI, une fois, et
     non sur chaque bulle : trente ecouteurs pour un seul panneau. --}}
{{-- TASK-1841 — `wire:poll.3s="pollChat"` est remplace par un minuteur
     Alpine pilote par l'etat du canal Reverb de CETTE Boucle : 3s tant que
     Reverb est desactive/indisponible (comportement inchange), 20s de
     securite une fois le canal prive reellement abonne. `pollChat()` lui-
     meme n'est pas touche — voir `chatloop-adaptive-polling.js`. --}}
<div x-data="chatLoopAdaptivePolling('{{ $loop->id }}')" class="flex-1 flex flex-col min-h-0"
     x-on:reply-to-message.window="$wire.replyTo($event.detail.messageId)"
     x-on:apercu-membre.window="$wire.ouvrirApercuMembre($event.detail.userId)">
    <x-conversation.pinned-message-banner
        :pinned-message="$pinnedMessage"
        :can-unpin="$isMember"
    />

    {{-- TASK-1890 (Cyril, 23/11) — l'evenement epingle : UNE ligne, « titre —
         date et heure », relue en direct (un evenement deplace se lit a sa
         nouvelle date ; annule ou passe, le bandeau disparait).
         Telephone/tablette : ticker qui defile en boucle (texte rendu deux
         fois, la copie est muette pour les lecteurs d'ecran). Ordinateur : une
         ligne fixe, tronquee. Le telephone defile meme en mouvement reduit :
         sinon on ne lit pas la date (Cyril, 23/11). --}}
    @if($pinnedEvent)
        @php
            $tickerEvent = $pinnedEvent['event'];
            $tickerTexte = $tickerEvent->title.' — '.$tickerEvent->startsAtLocal()->locale(app()->getLocale())->isoFormat('ddd D MMM, HH:mm');
        @endphp
        <div data-pinned-event-ticker
             class="sticky top-0 z-20 mx-3 mt-2 flex items-center gap-2 rounded-lg border border-sky-200 bg-sky-50/95 px-3 py-1.5 shadow-sm backdrop-blur dark:border-sky-800/50 dark:bg-sky-900/90">
            <svg class="h-4 w-4 shrink-0 text-sky-600 dark:text-sky-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0V11.25A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>
            <button type="button"
                    x-on:click="$dispatch('bp-open-loop-card', { card: 'core.events' })"
                    title="{{ $tickerTexte }}"
                    class="bp-ticker-fenetre min-w-0 flex-1 overflow-hidden whitespace-nowrap text-left text-xs font-medium text-sky-900 dark:text-sky-100">
                <span class="bp-ticker" style="--bp-ticker-duree: {{ max(8, (int) ceil(mb_strlen($tickerTexte) * 0.3)) }}s">
                    <span class="bp-ticker-item">{{ $tickerTexte }}</span>
                    <span class="bp-ticker-item bp-ticker-copie" aria-hidden="true">{{ $tickerTexte }}</span>
                </span>
            </button>
            @if($canUnpinEvent)
                <button type="button" wire:click="unpinEvent" data-action="unpin-event"
                        class="shrink-0 text-xs text-gray-500 transition hover:text-red-600 dark:text-gray-400 dark:hover:text-red-400">
                    {{ __('messages.unpin') }}
                </button>
            @endif
        </div>
    @endif

    <x-conversation.message-list :has-messages="$messages->isNotEmpty()">
        <x-slot:messages>
            @if($hasOlderMessages)
                <div class="flex justify-center pb-3">
                    <button
                        type="button"
                        x-on:click="$dispatch('loading-older')"
                        wire:click="loadOlderMessages"
                        class="inline-flex items-center rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-gray-600 shadow-sm transition hover:border-violet-200 hover:text-violet-700 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:text-violet-300"
                    >
                        {{ __('messages.load_previous_messages') }}
                    </button>
                </div>
            @endif

            @if($messages->isNotEmpty())
                <div class="flex items-center gap-3 px-1 pb-3 pt-1 text-[11px] font-semibold text-gray-400 dark:text-gray-500">
                    <span class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></span>
                    {{ __('loops.today') }}
                    <span class="h-px flex-1 bg-gray-200 dark:bg-gray-700"></span>
                </div>
            @endif

            @php
                // TASK-1621 — les bulles « Pour / Contre » d'un MEME
                // declenchement se rendent ENSEMBLE, dans une carte de debat.
                //
                // La cle de regroupement est `reply_to_id` : le message humain
                // qui a declenche le tour. C'est une COLONNE indexee, pas une
                // metadonnee, et elle est exactement ce que le mandat demande
                // — « meme declenchement humain ».
                //
                // Ce n'est PAS `correlation_id`, malgre ce que laissait
                // entendre le publisher : depuis que les deux roles tournent
                // dans deux requetes DIFFEREES, chacun genere sa propre
                // correlation. Mesure : 2 correlations distinctes pour chaque
                // paire. Regrouper par elle ne regrouperait rien.
                //
                // Aucune migration, aucun identifiant neuf : les deux
                // `LoopMessage` restent distincts en base, seule leur
                // PROJECTION change.
                // Libelles et modeles des roles. Ils etaient calcules APRES
                // le fil, pour le seul indicateur d'attente ; la carte en a
                // besoin AVANT. Une seule source, lue deux fois.
                $debatLabels = collect($this->multiAiAssistants())->pluck('label', 'key')->all();
                $debatModels = $this->multiAiModelLabels();

                $debats = [];

                foreach ($messages as $candidat) {
                    if ($candidat->type !== 'ai' || ($candidat->metadata['ai_mode'] ?? null) !== 'multi_ai') {
                        continue;
                    }

                    $ancre = $candidat->reply_to_id;
                    $role = $candidat->metadata['assistant_key'] ?? null;

                    // Une bulle sans ancre ni role ne se regroupe pas : elle
                    // reste rendue seule, comme avant.
                    if ($ancre === null || ! is_string($role)) {
                        continue;
                    }

                    $debats[(string) $ancre][$role] = $candidat;
                    $debats[(string) $ancre]['_question'] = (string) ($candidat->metadata['question'] ?? '');
                }

                // Le tour EN COURS : sa carte doit exister AVANT la premiere
                // reponse, sinon elle apparaitrait d'un coup au milieu du fil.
                // Elle est construite depuis le declencheur et l'etat de la
                // file — JAMAIS depuis l'existence des deux bulles IA (garde
                // MASTER, addendum UX) : submit -> carte, POUR absent -> mire,
                // CONTRE absent -> attente.
                //
                // `$multiAiStates` entre dans la condition pour que la carte
                // SURVIVE a une file videe par des echecs : deux roles en
                // erreur laissaient la file vide et aucune bulle publiee — la
                // carte disparaissait d'un coup avec ses deux encarts. Un
                // flash de disparition est exactement ce que l'addendum
                // interdit.
                //
                // Exception : NOT_APPLICABLE n'ouvre aucune carte — la notice
                // neutre suffit, et une carte vide serait un mensonge. La cle
                // `_hors_sujet` etant le seul etat non lie a un role, le test
                // d'existence ci-dessous suffit a l'ecarter.
                $debatEnCours = (($pourContreQueue !== [] || $multiAiStates !== [])
                        && $multiAiQuestionMessageId !== null
                        && ! array_key_exists('_hors_sujet', $multiAiStates))
                    ? (string) $multiAiQuestionMessageId
                    : null;

                if ($debatEnCours !== null && ! isset($debats[$debatEnCours])) {
                    $debats[$debatEnCours] = ['_question' => trim($multiAiQuestion)];
                }
            @endphp

            @forelse($messages as $msg)
                @php
                    // TASK-1308 : identite tenant-generique d'une bulle IA —
                    // jamais « Facilitateur IA », jamais un nom code en dur.
                    // `ai_mode` est le discriminant canonique ('llm'|'rag') ;
                    // les messages IA anterieurs a cette TASK sont derives
                    // depuis leur `action` historique (aucune migration).
                    $orgName = $viewLoop->organization?->name ?? config('app.name', 'BouclePro');
                    // TASK-1309 : troisieme valeur `llm_rag` (IA + Dossiers).
                    // TASK-1621 — `multi_ai` MANQUAIT a cette liste blanche.
                    //
                    // Le publisher ecrit pourtant `ai_mode = 'multi_ai'` depuis
                    // TASK-1618. Non reconnu ici, il tombait dans l'heuristique
                    // du dessous et ressortait en `'llm'` : la bulle recevait
                    // un mode faux, et tout ce que le composant conditionnait a
                    // `multi_ai` — sa couleur — restait eteint a l'ecran alors
                    // que le code etait bien la. Une valeur canonique doit etre
                    // reconnue, pas devinee.
                    $aiModeOf = function ($message) {
                        $mode = $message?->metadata['ai_mode'] ?? null;
                        if (in_array($mode, ['llm', 'rag', 'llm_rag', 'multi_ai'], true)) {
                            return $mode;
                        }
                        $action = $message?->metadata['action'] ?? null;
                        return in_array($action, ['knowledge', 'slash_ia', 'continuation', 'dossiers'], true) ? 'rag' : 'llm';
                    };
                    $aiModeLabel = fn ($mode) => match ($mode) {
                        'rag' => __('loops.dossiers_mode_label'),
                        'llm_rag' => __('loops.hybrid_mode_label'),
                        default => __('loops.ia_mode_label'),
                    };
                    // TASK-1619 — une seule autorite pour l'identite de bulle.
                    //
                    // Cette ligne portait une COPIE de `LoopChat::aiBubbleLabel()`,
                    // et la copie a fait exactement ce que font les copies :
                    // corriger le composant n'a rien change a l'ecran, parce
                    // que l'ecran ne le lisait pas. Le test l'a montre.
                    //
                    // La vue delegue desormais au composant. Les deux closures
                    // ci-dessus restent utilisees par l'en-tete de reply.
                    $aiBubbleLabel = fn ($message) => $this->bubbleLabelFor($message);

                    $isOwn = $msg->sender_id === auth()->id();
                    $senderDisplayable = $msg->sender?->isDisplayableIn(currentOrganization()) ?? false;
                    $senderName = $msg->type === 'ai' ? $aiBubbleLabel($msg) : ($msg->sender?->publicDisplayName() ?? __('messages.member'));
                    $replySenderName = $msg->replyTo
                        ? ($msg->replyTo->type === 'ai' ? $aiBubbleLabel($msg->replyTo) : ($msg->replyTo->sender?->publicDisplayName() ?? __('messages.member')))
                        : null;
                    $replyBody = $msg->replyTo?->isDeleted()
                        ? __('messages.deleted_message_placeholder')
                        : \App\Support\Markdown\TexteBrut::apercu($msg->replyTo?->body, 120);
                    $isDeleted = $msg->isDeleted();
                    $canEdit = $isMember && auth()->user() && $msg->isEditableBy(auth()->user());

                    $aiBubbleSubtitle = null;
                    // TASK-1316 : l'attribution humaine cesse d'etre CONCATENEE au
                    // sous-titre. Elle voyage a part, avec l'identifiant de la
                    // personne, et la bulle lui donne sa propre ligne : dans un
                    // groupe, « qui a demande cette reponse » n'est pas un detail
                    // qu'on tronque quand la place manque.
                    $aiRequestedBy = null;
                    if ($msg->type === 'ai') {
                        $aiBubbleSubtitle = match ($aiModeOf($msg)) {
                            'rag' => __('loops.dossiers_bubble_subtitle'),
                            'llm_rag' => __('loops.hybrid_bubble_subtitle'),
                            default => __('loops.ia_bubble_subtitle'),
                        };
                        // La provenance est la metadata persistee — jamais le texte
                        // de la bulle, jamais un nom relu dans le corps.
                        if (isset($requestedByNames[$msg->id]) && isset($msg->metadata['requested_by'])) {
                            $aiRequestedBy = [
                                'id' => (string) $msg->metadata['requested_by'],
                                'name' => $requestedByNames[$msg->id],
                            ];
                        }
                    }
                @endphp
                @php
                    // TASK-1621 — la carte de debat est une projection DESKTOP
                    // (`md:` et au-dela, decision Cyril 22/09) : sur telephone,
                    // pas de tableau — les bulles classiques empilees suffisent
                    // et arrivent une a une, comme avant la carte.
                    //
                    // Le serveur ne connait pas le viewport : les DEUX
                    // projections sont rendues, chacune derriere sa porte CSS.
                    // Une bulle regroupee garde donc son rendu de fil, masque
                    // des `md:` — la carte, elle, est `hidden md:block`. Meme
                    // identite DOM (`wire:key`) sur les deux formats.
                    $estRegroupee = $msg->type === 'ai'
                        && ($msg->metadata['ai_mode'] ?? null) === 'multi_ai'
                        && $msg->reply_to_id !== null
                        && isset($debats[(string) $msg->reply_to_id]);

                    // Ce message humain a-t-il ouvert un debat ?
                    $debatDeCeMessage = $debats[(string) $msg->id] ?? null;

                    // TASK-1772 (recette Cyril, telephone) — WhatsApp serre les
                    // messages d'un MEME auteur et aere ceux de deux auteurs
                    // differents. L'auteur precedent est memorise d'un tour de
                    // boucle a l'autre ; un message IA compte comme un auteur.
                    // En PADDING et non en marge : `space-y-1` de la liste pose
                    // deja une marge haute sur chaque enfant, avec une
                    // specificite superieure a `mt-*` — elle aurait gagne.
                    $_signatureAuteur = ($msg->type === 'ai' ? 'ai' : (string) $msg->sender_id);
                    $_changeAuteur = $_signatureAuteur !== ($_auteurPrecedent ?? null);
                    $_auteurPrecedent = $_signatureAuteur;
                @endphp

                @php $carteRepondable = ! $isDeleted && $editingMessageId !== $msg->id && in_array($msg->type, \App\Livewire\LoopChat::TYPES_CARTES_REPONDABLES, true); @endphp
                <div id="loop-message-{{ $msg->id }}" wire:key="msg-{{ $msg->id }}" class="{{ $carteRepondable ? 'relative max-w-md md:max-w-[30.8rem]' : '' }} transition-all duration-300 {{ $estRegroupee ? 'md:hidden' : '' }} {{ $_changeAuteur ? 'pt-1.5 md:pt-0' : '' }}">
                    @if($isDeleted)
                        <x-conversation.message-bubble
                            :type="$isOwn ? 'sent' : 'received'"
                            :time="$msg->created_at->diffForHumans()"
                            :name="$isOwn ? __('messages.me') : $senderName"
                            :message-id="$msg->id"
                            :reply-to="$msg->replyTo ? ['body' => $replyBody, 'sender_name' => $replySenderName] : null"
                        >
                            {{ __('messages.deleted_message_placeholder') }}
                        </x-conversation.message-bubble>
                    @elseif($editingMessageId === $msg->id)
                        <div class="flex justify-end">
                            <form wire:submit="saveEdit" class="w-full max-w-[90%] sm:max-w-md md:max-w-lg rounded-2xl rounded-br-sm bg-indigo-600 p-3 text-white shadow-sm">
                                <textarea
                                    wire:model="editingBody"
                                    rows="3"
                                    class="w-full rounded-lg border-indigo-400 bg-white/95 text-sm text-gray-900 focus:border-white focus:ring-white"
                                ></textarea>
                                @error('editingBody')
                                    <p class="mt-1 text-xs text-indigo-100">{{ $message }}</p>
                                @enderror
                                <div class="mt-2 flex justify-end gap-2">
                                    <button type="button" wire:click="cancelEdit" class="text-xs font-medium text-indigo-100 hover:text-white">
                                        {{ __('messages.cancel_edit') }}
                                    </button>
                                    <button type="submit" class="rounded-lg bg-white px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">
                                        {{ __('messages.save') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    @elseif($msg->type === 'user' && ($msg->metadata['type'] ?? null) === 'announcement' && ! empty($msg->metadata['feed_post_id']))
                        {{-- TASK-1879 (demande Cyril, 22/11) — une annonce du Flux diffusee
                             dans la Boucle : carte d'outil (icone « Flux » du rail), relue
                             EN DIRECT ($projectedFeedPosts), jamais le corps brut. --}}
                        @php
                            $fpPost = $projectedFeedPosts->get($msg->metadata['feed_post_id']);
                        @endphp
                        <div class="max-w-md rounded-xl border border-indigo-200 bg-indigo-50/70 p-3 md:max-w-[30.8rem] dark:border-indigo-800/50 dark:bg-indigo-900/20" data-feed-announcement-card>
                            <div class="mb-1.5 flex items-center gap-1.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
                                <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ config('navigation_icons.feed') }}"/></svg>
                                {{ __('feed-post.chat_badge') }}
                            </div>
                            @if($fpPost)
                                <a href="{{ $fpPost->announcementUrl() }}" class="group block">
                                    @if($fpPost->title)
                                        <span class="block text-sm font-bold text-gray-900 group-hover:underline dark:text-gray-100">{{ $fpPost->title }}</span>
                                    @endif
                                    @if(filled($fpPost->loop_message))
                                        <span class="mt-0.5 block text-xs font-medium leading-5 text-indigo-900 dark:text-indigo-100">{{ $fpPost->loop_message }}</span>
                                    @endif
                                    <span class="mt-0.5 line-clamp-3 block text-xs leading-5 text-gray-600 dark:text-gray-300">{{ Str::limit($fpPost->contenuTexte(), 220) }}</span>
                                </a>
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    <span class="text-[11px] text-gray-500 dark:text-gray-400">{{ $fpPost->user?->publicDisplayName() ?? __('messages.member') }} · {{ $msg->created_at->diffForHumans() }}</span>
                                    <a href="{{ $fpPost->announcementUrl() }}" class="shrink-0 rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-indigo-700">{{ __('feed-post.chat_open') }}</a>
                                </div>
                            @else
                                <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ __('feed-post.chat_unavailable') }}</p>
                                <span class="mt-1 block text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                            @endif
                        </div>
                    @elseif($msg->type === 'loop_event')
                        {{-- Une rencontre proposee, deplacee ou annulee. Meme
                             forme discrete que le message de Sondage : un
                             reperage dans la conversation, pas une prise de
                             parole. --}}
                        @php
                            $evMeta = $msg->metadata ?? [];
                            $evCancelled = ($evMeta['event'] ?? null) === 'cancelled';
                            // TASK-1802 (demande Cyril) — « si c'est un evenement
                            // qui contient une URL [...] il faut que l'URL soit
                            // cliquable ». Valide cote serveur a la creation
                            // (`LoopEventService::isSafeUrl()`, http/https
                            // uniquement) : sans risque a rendre tel quel en
                            // `href`, jamais en texte echappe par `{{ }}` dans
                            // `$msg->body` (ce qui le rendait illisible comme lien).
                            $evLienConnexion = in_array($evMeta['format'] ?? null, ['online', 'hybrid'], true)
                                ? trim((string) ($evMeta['meeting_url'] ?? ''))
                                : '';
                            // Les messages crees avant ce correctif portaient le
                            // lien concatene dans le corps (« — Lien : :url » /
                            // « — Link: :url »). On le retire a l'affichage pour
                            // ces messages figes, sinon le lien apparait deux
                            // fois : une fois en texte brut, une fois en <a>.
                            $evCorps = $evLienConnexion !== ''
                                ? preg_replace(
                                    '/\s*[—-]\s*(?:Lien|Link)\s*:\s*'.preg_quote($evLienConnexion, '/').'\s*$/u',
                                    '',
                                    $msg->body,
                                )
                                : $msg->body;
                        @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 {{ $evCancelled
                                ? 'border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800/60'
                                : 'border-sky-200 bg-sky-50/70 dark:border-sky-800/50 dark:bg-sky-900/20' }}">
                            <svg class="h-4 w-4 shrink-0 {{ $evCancelled ? 'text-gray-400' : 'text-sky-600 dark:text-sky-300' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0V11.25A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>
                            <span class="min-w-0 flex-1 text-xs leading-5 {{ $evCancelled ? 'text-gray-600 line-through dark:text-gray-400' : 'text-sky-900 dark:text-sky-100' }}">{{ $evCorps }}</span>
                            <button type="button"
                                    x-on:click="$dispatch('bp-open-loop-card', { card: 'core.events' })"
                                    class="shrink-0 rounded-lg px-2.5 py-1 text-[11px] font-semibold text-white transition {{ $evCancelled ? 'bg-gray-500 hover:bg-gray-600' : 'bg-sky-600 hover:bg-sky-700' }}">
                                {{ __('events.chat_open_card') }}
                            </button>
                            {{-- TASK-1890 — l'auteur de l'evenement (ou qui peut le gerer)
                                 l'epingle en bandeau ; meme bouton pour le retirer. --}}
                            @if(in_array($msg->id, $pinnableEventMessageIds, true))
                                <button type="button" wire:click="toggleEventPin('{{ $msg->id }}')" data-action="pin-event"
                                        class="shrink-0 rounded-lg border border-sky-300 px-2.5 py-1 text-[11px] font-semibold text-sky-700 transition hover:bg-sky-100 dark:border-sky-700 dark:text-sky-200 dark:hover:bg-sky-800/40">
                                    {{ $msg->isPinned() ? __('events.chat_unpin') : __('events.chat_pin') }}
                                </button>
                            @endif
                            @if($evLienConnexion !== '')
                                <a href="{{ $evLienConnexion }}" target="_blank" rel="noopener noreferrer"
                                   data-event-chat-meeting-link
                                   class="w-full truncate text-xs font-medium text-sky-700 underline hover:text-sky-900 dark:text-sky-300 dark:hover:text-sky-100">
                                    {{ $evLienConnexion }}
                                </a>
                            @endif
                            <span class="w-full text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'dossier_file')
                        {{-- TASK-1772 (demande Cyril) — un depot dans la Card
                             Dossiers. Meme forme discrete que l'Evenement et le
                             Sondage : un reperage dans la conversation, pas une
                             prise de parole. Le bouton ouvre la Card, la ou le
                             fichier se trouve vraiment — le message ne le porte
                             pas, il l'annonce.

                             TASK-1826 — enrichie quand `file_ids` est present
                             (messages posterieurs a cette TASK) : les fichiers
                             sont relus EN DIRECT (type, taille, Dossier). Un
                             message ANTERIEUR (sans `file_ids`), ou dont le
                             fichier a disparu depuis, degrade silencieusement
                             vers l'ancien rendu — jamais de lien mort.

                             TASK-1828 — le bouton n'ouvre plus un telechargement
                             direct (`$dfSingleUrl` pointait vers la route de
                             TELECHARGEMENT, jamais d'apercu) : il ouvre la Card
                             ET y pose l'identifiant cible, meme idiome que
                             Roadmap (`open-roadmap-detail`). Un depot de
                             PLUSIEURS fichiers pose la liste entiere : la Card
                             affiche une selection bornee a CE depot, jamais un
                             telechargement choisi pour la personne. --}}
                        @php
                            $dfMeta = $msg->metadata ?? [];
                            $dfIds = $dfMeta['file_ids'] ?? [];
                            $dfResolved = collect($dfIds)->map(fn ($id) => $projectedDossierFiles->get($id))->filter()->values();
                            $dfSingle = $dfResolved->count() === 1 ? $dfResolved->first() : null;
                            // TASK-1889 — le texte de l'annonce fige le nom du depot ; un
                            // fichier renomme depuis Dossiers doit s'y lire sous son nom
                            // ACTUEL. Seul le nom change : rien d'autre n'est reecrit, et
                            // le bouton vise l'identifiant, jamais le nom (pas de lien casse).
                            $dfBody = $msg->body;
                            $dfAncien = $dfMeta['files'][0] ?? null;
                            if ($dfSingle && count($dfIds) === 1 && is_string($dfAncien) && $dfAncien !== $dfSingle->nomLisible()) {
                                $dfBody = str_replace('« '.$dfAncien.' »', '« '.$dfSingle->nomLisible().' »', $dfBody);
                            }
                        @endphp
                        <div data-dossier-file-event class="flex flex-wrap items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2 dark:border-emerald-800/50 dark:bg-emerald-900/20">
                            <svg class="h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/></svg>
                            <span class="min-w-0 flex-1 text-xs leading-5 text-emerald-900 dark:text-emerald-100">
                                {{ $dfBody }}
                                @if($dfSingle)
                                    <span class="block text-[11px] text-emerald-700/80 dark:text-emerald-300/80">{{ $dfSingle->typeLisible() }} · {{ $dfSingle->tailleLisible() }}@if($dfSingle->dossier) · {{ $dfSingle->dossier->name }}@endif</span>
                                @endif
                            </span>
                            @if($dfResolved->isNotEmpty())
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'core.dossiers' }); Livewire.dispatch('open-dossier-file-detail', { ids: @js($dfResolved->pluck('id')->values()) })"
                                        class="shrink-0 rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-emerald-700">
                                    {{ $dfResolved->count() === 1 ? __('loops.chat_dossier_file_open') : __('loops.chat_dossier_file_open_many') }}
                                </button>
                            @else
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'core.dossiers' })"
                                        class="shrink-0 rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-emerald-700">
                                    {{ __('loops.chat_dossier_open_card') }}
                                </button>
                            @endif
                            <span class="w-full text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'poll_event')
                        {{-- Un Sondage pose ou clos. Une ligne discrete, pas une
                             bulle : c'est un reperage dans la conversation, pas
                             une prise de parole. Le bouton ouvre la Card. --}}
                        @php $pollMeta = $msg->metadata ?? []; @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-violet-200 bg-violet-50/70 px-3 py-2 dark:border-violet-800/50 dark:bg-violet-900/20">
                            <svg class="h-4 w-4 shrink-0 text-violet-600 dark:text-violet-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z"/></svg>
                            <span class="min-w-0 flex-1 text-xs leading-5 text-violet-900 dark:text-violet-100">{{ $msg->body }}</span>
                            <button type="button"
                                    x-on:click="$dispatch('bp-open-loop-card', { card: 'core.polls' })"
                                    class="shrink-0 rounded-lg bg-violet-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-violet-700">
                                {{ __('polls.chat_open_card') }}
                            </button>
                            <span class="w-full text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'journal_entry')
                        {{-- TASK-1879 (demande Cyril, 22/11) — une entree ecrite dans le
                             Journal. Texte relu EN DIRECT ($projectedJournalEntries). --}}
                        @php
                            $jrEntry = $projectedJournalEntries->get($msg->metadata['journal_entry_id'] ?? null);
                        @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3 py-2 dark:border-stone-700/60 dark:bg-stone-800/40" data-journal-entry-card>
                            <svg class="h-4 w-4 shrink-0 text-stone-600 dark:text-stone-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                            @if($jrEntry)
                                <span class="min-w-0 flex-1 text-xs leading-5 text-stone-900 dark:text-stone-100">
                                    {{ $msg->body }}
                                    <span class="block text-[11px] text-stone-600 dark:text-stone-300">
                                        @if($jrEntry->occurred_on)<span class="font-semibold">{{ $jrEntry->occurred_on->isoFormat('LL') }}</span> · @endif{{ \Illuminate\Support\Str::limit($jrEntry->displayBody(), 140) }}
                                    </span>
                                </span>
                            @else
                                <span class="min-w-0 flex-1 text-xs leading-5 text-stone-900/60 dark:text-stone-100/60">{{ __('loops.chat_journal_unavailable') }}</span>
                            @endif
                            <button type="button"
                                    x-on:click="$dispatch('bp-open-loop-card', { card: 'core.journal' })"
                                    class="shrink-0 rounded-lg bg-stone-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-stone-700">
                                {{ __('loops.chat_journal_open') }}
                            </button>
                            <span class="w-full text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'roadmap_action')
                        {{-- TASK-1826 — une action de Roadmap creee. Meme
                             forme discrete que l'Evenement et le Sondage : un
                             reperage, pas une prise de parole. Le statut, le
                             responsable et l'echeance sont relus EN DIRECT
                             ($projectedRoadmapItems) — jamais figes au moment
                             de la creation. Le bouton ouvre la fiche detail
                             precise dans la Card Roadmap, pas seulement la
                             Card elle-meme. --}}
                        @php
                            $rmMeta = $msg->metadata ?? [];
                            $rmItem = $projectedRoadmapItems->get($rmMeta['roadmap_item_id'] ?? null);
                        @endphp
                        <div class="flex flex-wrap items-center gap-2 rounded-xl border border-teal-200 bg-teal-50/70 px-3 py-2 dark:border-teal-800/50 dark:bg-teal-900/20">
                            {{-- TASK-1879 (demande Cyril) — l'icone « Kanban » de la Card Roadmap. --}}
                            <svg class="h-4 w-4 shrink-0 text-teal-600 dark:text-teal-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" data-roadmap-kanban-icon><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v12a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18V6ZM13.5 6A2.25 2.25 0 0 1 15.75 3.75H18A2.25 2.25 0 0 1 20.25 6v6A2.25 2.25 0 0 1 18 14.25h-2.25A2.25 2.25 0 0 1 13.5 12V6Z"/></svg>
                            @if($rmItem)
                                <span class="min-w-0 flex-1 text-xs leading-5 text-teal-900 dark:text-teal-100">
                                    {{ $msg->body }}
                                    <span class="block text-[11px] text-teal-700/80 dark:text-teal-300/80">
                                        {{-- TASK-1879 — une carte de DEPLACEMENT montre son etape
                                             (A faire -> En cours), pas le statut du moment :
                                             sinon « passee En cours » s'afficherait « Fait ». --}}
                                        @if(($rmMeta['event'] ?? null) === 'moved' && \App\Models\LoopRoadmapItem::isValidStatus($rmMeta['from'] ?? '') && \App\Models\LoopRoadmapItem::isValidStatus($rmMeta['to'] ?? ''))
                                            <span class="font-semibold" data-roadmap-move>{{ __('loops.roadmap_status_'.$rmMeta['from']) }} → {{ __('loops.roadmap_status_'.$rmMeta['to']) }}</span>
                                        @else
                                            <span class="font-semibold">{{ __('loops.roadmap_status_'.$rmItem->status) }}</span>
                                        @endif
                                        @if($rmItem->assignees->isNotEmpty())
                                            · {{ $rmItem->assignees->pluck('name')->join(', ') }}
                                        @endif
                                        @if($rmItem->due_at)
                                            · {{ $rmItem->due_at->isoFormat('D MMM') }}
                                        @endif
                                    </span>
                                </span>
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'core.roadmap' }); Livewire.dispatch('open-roadmap-detail', { id: '{{ $rmItem->id }}' })"
                                        class="shrink-0 rounded-lg bg-teal-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-teal-700">
                                    {{ __('loops.chat_roadmap_open') }}
                                </button>
                            @else
                                <span class="min-w-0 flex-1 text-xs leading-5 text-teal-900/60 dark:text-teal-100/60">{{ __('loops.chat_roadmap_unavailable') }}</span>
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'core.roadmap' })"
                                        class="shrink-0 rounded-lg bg-teal-600 px-2.5 py-1 text-[11px] font-semibold text-white transition hover:bg-teal-700">
                                    {{ __('loops.chat_roadmap_open') }}
                                </button>
                            @endif
                            <span class="w-full text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'watch_item')
                        {{-- TASK-1879 — une veille publiee. Ligne compacte, meme
                             famille que Sondage / Roadmap : un reperage, pas une
                             prise de parole. Le message ne porte que
                             l'identifiant ; categorie et extrait sont relus EN
                             DIRECT ($projectedWatchItems). Supprimee, plugin
                             eteint ou lecteur sans droit : rien d'elle ne
                             s'affiche. Le bouton ouvre la Card Veille. --}}
                        @php
                            $wiMeta = $msg->metadata ?? [];
                            $wiItem = $projectedWatchItems->get($wiMeta['watch_item_id'] ?? null);
                        @endphp
                        {{-- TASK-1879 (design) — une « coupure » de veille : toute la
                             carte ouvre la Card (une seule cible, pas de bouton
                             concurrent). Le Sujet est le titre ; la pastille de
                             categorie est la meme que dans la Card et le Flux. --}}
                        <div data-watch-announcement="{{ $wiItem ? 'available' : 'unavailable' }}" class="relative max-w-md md:max-w-[30.8rem]">
                            @if($wiItem)
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'plugin.veille' })"
                                        data-action="open-watch-card"
                                        class="group relative flex w-full items-start gap-3 rounded-xl border border-sky-200 bg-white p-3 text-left transition hover:border-sky-400 focus-visible:outline focus-visible:outline-2 focus-visible:outline-sky-500 dark:border-sky-900/70 dark:bg-gray-900 dark:hover:border-sky-600">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-sky-100 text-sky-600 dark:bg-sky-900/50 dark:text-sky-300" aria-hidden="true">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z"/></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[11px] leading-4 text-gray-500 dark:text-gray-400">{{ $msg->body }}</span>
                                        <span class="mt-0.5 line-clamp-2 block text-sm font-semibold leading-snug text-gray-900 group-hover:underline dark:text-gray-50">
                                            {{ filled($wiItem->subject) ? $wiItem->subject : \Illuminate\Support\Str::limit($wiItem->information, 140) }}
                                        </span>
                                        <span class="mt-1 flex items-center gap-2 text-[11px] text-gray-400 dark:text-gray-500">
                                            <x-veille.categorie :category="$wiItem->category" />
                                            <span class="shrink-0">{{ $msg->created_at->diffForHumans() }}</span>
                                        </span>
                                    </span>
                                    <span class="mt-2.5 self-start text-sky-600 dark:text-sky-300" aria-hidden="true">
                                        <svg class="h-4 w-4 transition group-hover:translate-x-0.5 motion-reduce:transition-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
                                    </span>
                                    <span class="sr-only">{{ __('veille.chat_open_card') }}</span>
                                </button>
                            @else
                                <div class="flex items-center gap-2 rounded-xl border border-dashed border-gray-300 px-3 py-2 dark:border-gray-700">
                                    <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                    <span class="min-w-0 flex-1 text-xs italic text-gray-500 dark:text-gray-400">{{ __('veille.chat_unavailable') }}</span>
                                    <span class="shrink-0 text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                                </div>
                            @endif
                            @if($carteRepondable)
                                @include('livewire.partials.loop-chat-reply-card')
                            @endif
                        </div>
                    @elseif($msg->type === 'blog_post')
                        {{-- TASK-1826 — un Article publie ou partage dans la
                             Boucle. Carte PREMIUM (meme famille que la
                             demande d'aide ci-dessous : bloc, pas simple
                             ligne), parce que le mandat demande titre, resume,
                             couverture, auteur et date — une ligne discrete ne
                             les porterait pas lisiblement. L'Article est relu
                             EN DIRECT ($projectedArticles) : depublie,
                             supprime ou hors tenant depuis l'annonce, il
                             degrade sans jamais fuiter son titre ou son
                             resume.

                             TASK-1828 — le clic n'ouvre plus directement
                             `organization.blog.show` (sortie immediate de la
                             Boucle) : il ouvre la Card Dossiers ET y pose
                             l'identifiant cible, meme idiome que Roadmap et
                             Fichier ci-dessus. « Lire l'article complet »
                             reste a un clic, a l'INTERIEUR du panneau ouvert
                             (voir `loop-dossiers-card.blade.php`), jamais
                             perdu. --}}
                        @php
                            $bpMeta = $msg->metadata ?? [];
                            $bpPost = $projectedArticles->get($bpMeta['blog_post_id'] ?? null);
                            $bpUrl = $bpPost ? ($projectedArticleUrls[$bpPost->id] ?? null) : null;
                        @endphp
                        <div class="rounded-xl border border-rose-200 bg-rose-50/70 p-3 dark:border-rose-800/50 dark:bg-rose-900/20">
                            <div class="mb-1.5 flex items-center gap-1.5 text-[11px] font-semibold text-rose-700 dark:text-rose-300">
                                <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z"/></svg>
                                {{ __('loops.chat_article_badge') }}
                            </div>
                            @if($bpPost && $bpUrl)
                                <button type="button"
                                        x-on:click="$dispatch('bp-open-loop-card', { card: 'core.dossiers' }); Livewire.dispatch('open-dossier-article-detail', { id: '{{ $bpPost->id }}' })"
                                        class="group flex w-full gap-3 text-left">
                                    <span class="h-14 w-14 shrink-0 overflow-hidden rounded-lg bg-rose-100 dark:bg-rose-900/40">
                                        @if($bpPost->image_url)
                                            <img src="{{ $bpPost->image_thumb_url }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                        @else
                                            <span class="flex h-full w-full items-center justify-center text-rose-400 dark:text-rose-600">
                                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z"/></svg>
                                            </span>
                                        @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-bold text-gray-900 group-hover:underline dark:text-gray-100">{{ $bpPost->title }}</span>
                                        @if($bpPost->summary)
                                            <span class="mt-0.5 line-clamp-2 block text-xs leading-5 text-gray-600 dark:text-gray-300">{{ Str::limit(strip_tags($bpPost->summary), 140) }}</span>
                                        @endif
                                        <span class="mt-1 block text-[11px] text-gray-400 dark:text-gray-500">
                                            {{ $bpPost->user?->publicDisplayName() ?? __('messages.member') }} · {{ $bpPost->published_at?->diffForHumans() }}
                                        </span>
                                    </span>
                                </button>
                            @else
                                <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ __('loops.chat_article_unavailable') }}</p>
                            @endif
                            <span class="mt-1.5 block text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                        </div>
                    @elseif($msg->type === 'help_request')
                        @php
                            $meta = $msg->metadata ?? [];
                            $projectionId = $msg->isServiceRequestProjection()
                                ? ($meta['service_request_id'] ?? null)
                                : null;
                            $canonicalRequest = $projectionId
                                ? $projectedRequests->get($projectionId)
                                : null;
                        @endphp
                        <div x-data="{ deleteOpen: false }" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700/50 rounded-xl p-4 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-semibold text-amber-700 dark:text-amber-300 bg-amber-100 dark:bg-amber-900/40 px-2 py-0.5 rounded-full">{{ __('loops.help_request_badge') }}</span>
                                    <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ $msg->created_at->diffForHumans() }}</span>
                                    @if($msg->edited_at)
                                        <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ __('messages.edited') }}</span>
                                    @endif
                                </div>
                                @if($canDeleteMessages)
                                    <button
                                        type="button"
                                        x-on:click="deleteOpen = true"
                                        class="text-[11px] text-gray-400 hover:text-red-600 dark:hover:text-red-400 transition"
                                    >
                                        {{ __('messages.delete') }}
                                    </button>
                                    <template x-teleport="body">
                                        <div x-show="deleteOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4" x-on:keydown.escape.window="deleteOpen = false">
                                            <div class="fixed inset-0 bg-gray-950/50 backdrop-blur-sm" x-on:click="deleteOpen = false"></div>
                                            <div class="relative w-full max-w-sm rounded-2xl border border-white/70 bg-white p-5 shadow-2xl shadow-gray-950/20 dark:border-gray-700 dark:bg-gray-900">
                                                <h3 class="text-sm font-semibold text-gray-950 dark:text-gray-100">{{ __('messages.delete_modal_title') }}</h3>
                                                <p class="mt-1 text-sm leading-5 text-gray-500 dark:text-gray-400">{{ __('messages.delete_modal_body') }}</p>
                                                <div class="mt-5 flex justify-end gap-2">
                                                    <button type="button" x-on:click="deleteOpen = false" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold text-gray-600 transition hover:bg-gray-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                                                        {{ __('messages.cancel_edit') }}
                                                    </button>
                                                    <button type="button" x-on:click="$wire.deleteMessage('{{ $msg->id }}'); deleteOpen = false" class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-red-700">
                                                        {{ __('messages.delete') }}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                @endif
                            </div>
                            @if($projectionId)
                                @if($canonicalRequest)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="min-w-0 flex-1 text-sm font-bold text-gray-900 dark:text-gray-100">{{ $canonicalRequest->title }}</h3>
                                        @if($canonicalRequest->status === 'closed')
                                            <span class="rounded-full bg-gray-200 px-2 py-0.5 text-[10px] font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ __('requests.status_closed') }}</span>
                                        @endif
                                    </div>
                                    <p class="text-sm leading-relaxed text-gray-700 dark:text-gray-300">{{ Str::limit(strip_tags($canonicalRequest->description), 320) }}</p>
                                    <a href="{{ $projectedRequestUrls[$canonicalRequest->id] }}"
                                       class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-amber-700">
                                        {{ __('requests.view_request') }}
                                    </a>
                                @else
                                    <p class="text-sm font-medium text-gray-600 dark:text-gray-300">{{ __('requests.projection_unavailable') }}</p>
                                @endif
                            @else
                                {{-- Compatibilite des help_request historiques : leur snapshot
                                     reste lisible, mais n'est jamais presente comme une demande canonique. --}}
                                <h3 class="text-sm font-bold text-gray-900 dark:text-gray-100">{{ $meta['title'] ?? __('loops.help_request_badge') }}</h3>
                                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">{{ $msg->body }}</p>
                                @if(!empty($meta['expected_help_type']))
                                    <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        <span>{{ __('loops.expected_help', ['type' => $meta['expected_help_type']]) }}</span>
                                    </div>
                                @endif
                            @endif
                            <div class="flex items-center gap-2 text-xs text-gray-400 dark:text-gray-500 pt-1 border-t border-amber-200/50 dark:border-amber-700/30">
                                @if($canonicalRequest?->user)
                                    <span>{{ $canonicalRequest->user_id === auth()->id() ? __('messages.me') : $canonicalRequest->user->publicDisplayName() }}</span>
                                @elseif($msg->sender)
                                    <span>{{ $isOwn ? __('messages.me') : $senderName }}</span>
                                @else
                                    <span>{{ __('messages.member') }}</span>
                                @endif
                            </div>
                        </div>
                    @elseif($msg->type === 'ai')
                        <x-conversation.message-bubble
                            type="received"
                            :time="$msg->created_at->diffForHumans()"
                            {{-- TASK-1312 : le nom porte l'identite TENANT, le badge
                                 porte le moteur. `$aiBubbleLabel` reste la forme
                                 concatenee, employee la ou aucun badge n'existe
                                 (apercu de reply, composeur). --}}
                            :name="$orgName"
                            :ai-mode="$aiModeOf($msg)"
                            {{-- TASK-1619 — le badge NOMME l'assistant. Trois
                                 bulles qui diraient toutes « IA » se liraient
                                 comme un seul interlocuteur qui se contredit. --}}
                            :ai-mode-label="$this->bubbleBadgeFor($msg)"
                            {{-- TASK-1621 — le ROLE, et le modele qui a repondu.
                                 Le role donne sa couleur a la bulle (vert pour
                                 « Pour », rouge pour « Contre ») ; le modele se
                                 lit discretement a cote du badge. Les deux
                                 viennent de la metadata ecrite par le
                                 publisher, jamais d'une deduction sur le
                                 texte. --}}
                            :ai-assistant-key="$msg->metadata['assistant_key'] ?? null"
                            :ai-model="$msg->metadata['model'] ?? null"
                            {{-- TASK-1621 — la bulle DIT qu'elle est coupee.
                                 Ecrit par le publisher quand le modele a ete
                                 arrete en cours de phrase ; absent sinon. --}}
                            :ai-truncated="($msg->metadata['partial'] ?? null) === 'output_truncated'"
                            :subtitle="$aiBubbleSubtitle"
                            :requested-by="$aiRequestedBy"
                            :message-id="$msg->id"
                            :show-reply-button="$isMember"
                            :show-pin-button="$isMember"
                            {{-- TASK-1870 — sur telephone, la selection passe
                                 par un APPUI LONG ici ; le simple appui ne
                                 sert plus qu'a changer de bulle. --}}
                            long-press-selection="true"
                            show-copy-button="true"
                            :show-delete-button="$canDeleteMessages"
                            :is-pinned="$pinnedMessage?->id === $msg->id"
                            :is-edited="$msg->edited_at !== null"
                            :show-reactions="$isMember"
                            :reaction-counts="$reactionData[$msg->id] ?? []"
                            :my-reaction="$myReactions[$msg->id] ?? null"
                            :reply-to="$msg->replyTo ? ['body' => $replyBody, 'sender_name' => $replySenderName] : null"
                            :sources="$msg->metadata['sources'] ?? null"
                            :consulted-sources="$msg->metadata['consulted'] ?? null"
                            is-ai="true"
                        >
                            {!! $msg->body !!}

                            {{-- TASK-1310 : « Ajouter au Dossier ». Discret, sous
                                 la reponse, et affiche UNIQUEMENT quand le
                                 serveur a deja juge la bulle capitalisable ET
                                 l'utilisateur ecrivain quelque part
                                 (`$capitalizableMessageIds`). L'UI n'est pas la
                                 barriere — le service refait toutes les gardes —
                                 mais elle ne propose pas une action vouee au
                                 refus. --}}
                            {{-- Le `@if` vit A L'INTERIEUR du slot, jamais autour.
                                 Livewire encadre chaque bloc conditionnel de
                                 marqueurs `<!--[if BLOCK]><![endif]-->` ; places
                                 entre la balise du composant et ses slots, ils
                                 tombent dans le slot PAR DEFAUT, lequel traverse
                                 `markdown()` qui les echappe — et l'utilisateur
                                 lit ces marqueurs en clair dans la bulle.
                                 Constate en recette reelle. --}}
                            <x-slot:footer>
                            {{-- TASK-1329 : « Ajouter au Dossier » et « Pourquoi
                                 cette réponse ? » vivent sur la MEME ligne — deux
                                 blocs empiles, chacun avec sa bordure haute,
                                 doublaient la hauteur du pied de bulle pour deux
                                 actions de meme rang. `flex-wrap` : sur mobile,
                                 si les deux ne tiennent pas, le second passe
                                 dessous sans deborder. --}}
                            @if(in_array($msg->id, $capitalizableMessageIds, true) || $isMember)
                                <div class="mt-2 border-t border-violet-200/70 pt-2 dark:border-violet-800/70">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                    @if(in_array($msg->id, $capitalizableMessageIds, true))
                                        {{-- TASK-1313 : l'action est VISIBLE par tout membre,
                                             et seulement ACTIVE pour qui en a le droit.
                                             La masquer revenait a ce qu'un membre
                                             ordinaire ne puisse pas meme savoir qu'elle
                                             existe : un refus explique informe, une
                                             absence laisse croire que rien n'est
                                             possible. `disabled` n'est evidemment pas la
                                             garantie — le service revalide tout. --}}
                                        <button
                                            type="button"
                                            @if($canCapitalize)
                                            wire:click="startCapitalization('{{ $msg->id }}')"
                                            wire:loading.attr="disabled"
                                            wire:target="startCapitalization('{{ $msg->id }}')"
                                            @else
                                            disabled
                                            aria-describedby="capitalize-hint-{{ $msg->id }}"
                                            @endif
                                            data-capitalize-open="{{ $msg->id }}"
                                            data-capitalize-allowed="{{ $canCapitalize ? '1' : '0' }}"
                                            class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50/80 px-2.5 py-1 text-[11px] font-semibold text-emerald-800 transition disabled:cursor-not-allowed disabled:opacity-50 enabled:hover:border-emerald-300 enabled:hover:bg-emerald-100 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200 dark:enabled:hover:bg-emerald-900/40"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v4m2-2h-4"/></svg>
                                            {{ __('loops.capitalize_action') }}
                                        </button>
                                    @endif
                                    {{-- TASK-1328 : « Pourquoi cette réponse ? » — sur TOUTE
                                         bulle IA, pour tout membre. L'UI n'est pas la
                                         barrière : le service refait toutes les gardes et
                                         peut rendre un panneau « trace indisponible »
                                         honnête sur une bulle antérieure au ledger. --}}
                                    @if($isMember)
                                        <button
                                            type="button"
                                            wire:click="showWhy('{{ $msg->id }}')"
                                            wire:loading.attr="disabled"
                                            wire:target="showWhy('{{ $msg->id }}')"
                                            data-why-open="{{ $msg->id }}"
                                            class="inline-flex items-center gap-1.5 rounded-full border border-violet-200 bg-violet-50/80 px-2.5 py-1 text-[11px] font-semibold text-violet-800 transition hover:border-violet-300 hover:bg-violet-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-violet-800/60 dark:bg-violet-900/20 dark:text-violet-200 dark:hover:bg-violet-900/40"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>
                                            {{ __('loops.why_action') }}
                                        </button>
                                    @endif
                                    </div>
                                    @if(in_array($msg->id, $capitalizableMessageIds, true) && ! $canCapitalize)
                                    <p id="capitalize-hint-{{ $msg->id }}" data-capitalize-hint class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ __('loops.capitalize_reserved_to_facilitators') }}</p>
                                    @endif
                                </div>
                            @endif

                            {{-- TASK-1595 : « Pour approfondir ». Meme intitule et
                                 meme forme que la page Dossier (`dossiers.answer_follow_ups_heading`),
                                 mais un clic ne quitte JAMAIS la Boucle : il
                                 repose la question dans le composeur en mode
                                 Dossiers, et le tour repart par
                                 `loop_chat.dossiers`. Sur la page Dossier, les
                                 memes boutons ouvrent le Shell — la, il n'y a
                                 pas de fil ou poursuivre.

                                 L'INDEX voyage, jamais le texte : le serveur
                                 relit la question dans CETTE bulle. --}}
                            @php
                                $followUps = $isMember && is_array($msg->metadata['follow_up_questions'] ?? null)
                                    ? $msg->metadata['follow_up_questions']
                                    : [];
                            @endphp
                            @if($followUps !== [])
                                <div class="mt-2 border-t border-violet-200/70 pt-2 dark:border-violet-800/70" data-loop-follow-ups>
                                    <p class="text-[11px] font-semibold uppercase tracking-wide text-violet-700 dark:text-violet-300">{{ __('dossiers.answer_follow_ups_heading') }}</p>
                                    <ul class="mt-1.5 flex flex-col gap-1.5 sm:flex-row sm:flex-wrap">
                                        @foreach($followUps as $i => $followUp)
                                        <li>
                                            <button type="button"
                                                    wire:click="askFollowUp('{{ $msg->id }}', {{ $i }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="askFollowUp"
                                                    data-loop-follow-up="{{ $i }}"
                                                    class="inline-flex min-h-[36px] items-center rounded-full border border-violet-200 bg-white px-3 py-1.5 text-left text-[11px] font-medium text-violet-700 transition hover:bg-violet-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-violet-800 dark:bg-gray-900 dark:text-violet-300 dark:hover:bg-gray-800">{{ $followUp }}</button>
                                        </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            </x-slot:footer>
                        </x-conversation.message-bubble>
                    @else
                        <x-conversation.message-bubble
                            :type="$isOwn ? 'sent' : 'received'"
                            :time="$msg->created_at->diffForHumans()"
                            :name="$isOwn ? __('messages.me') : $senderName"
                            :avatar="$senderDisplayable ? $msg->sender?->avatar_url : null"
                            {{-- TASK-1772 (recette Cyril, 06/11) — l'avatar sort
                                 de la bulle, facon WhatsApp. Allume ICI et pas
                                 dans le composant : la Messagerie partage cette
                                 bulle, et un avatar par message n'a pas de sens
                                 dans un fil a deux. --}}
                            detached-avatar="true"
                            {{-- L'identite n'est donnee que si l'auteur est
                                 AFFICHABLE dans l'Organization courante — la
                                 meme porte que l'avatar juste au-dessus. Sans
                                 elle, la pastille reste decorative et n'ouvre
                                 aucun apercu. --}}
                            :avatar-user-id="$senderDisplayable ? $msg->sender?->id : null"
                            :requested-mode="$msg->metadata['requested_mode'] ?? null"
                            {{-- TASK-1772 — les noms des personnes mentionnees,
                                 resolus ICI sans requete : `$nomsPourMentions`
                                 est deja en memoire. La bulle ne cherche rien,
                                 sinon chaque message ferait sa requete. --}}
                            {{-- TASK-1797 — le token `@tous` se met en valeur
                                 EXACTEMENT comme une mention nominative : on
                                 pousse le mot-cle litteral dans la meme liste,
                                 la bulle ne sait pas la difference. --}}
                            :mention-names="collect($msg->metadata['mentions'] ?? [])
                                ->map(fn ($id) => $nomsPourMentions[$id] ?? null)
                                ->filter()
                                ->when(
                                    $msg->metadata['mention_all'] ?? false,
                                    fn ($c) => $c->push(\App\Livewire\LoopChat::MENTION_ALL_TOKEN),
                                )
                                ->values()->all()"
                            {{-- TASK-1801 correctif 03 — `nom => identifiant`, pour
                                 les SEULES mentions qui designent une vraie
                                 personne. Le jeton `@tous` ci-dessus n'y figure
                                 jamais : il n'est jamais dans
                                 `$msg->metadata['mentions']`, qui ne porte que
                                 des identifiants reels. --}}
                            :mention-user-ids="collect($msg->metadata['mentions'] ?? [])
                                ->mapWithKeys(fn ($id) => [$id => $nomsPourMentions[$id] ?? null])
                                ->filter()
                                ->flip()
                                ->all()"
                            :message-id="$msg->id"
                            :show-reply-button="$isMember"
                            :show-pin-button="$isMember"
                            {{-- TASK-1870 — sur telephone, la selection passe
                                 par un APPUI LONG ici ; le simple appui ne
                                 sert plus qu'a changer de bulle. --}}
                            long-press-selection="true"
                            :show-edit-button="$canEdit"
                            show-copy-button="true"
                            {{-- TASK-1910 C1 — meme regle que `LoopMessageForwarder::isForwardable()`
                                 (messages humains seulement), revalidee au serveur. --}}
                            :show-forward-button="$isMember && $msg->type === 'user' && ! $isDeleted && $msg->sender_id !== null"
                            :forwarded="$msg->isForwarded()"
                            :show-delete-button="$canDeleteMessages"
                            :is-pinned="$pinnedMessage?->id === $msg->id"
                            :is-edited="$msg->edited_at !== null"
                            :show-reactions="$isMember"
                            :reaction-counts="$reactionData[$msg->id] ?? []"
                            :my-reaction="$myReactions[$msg->id] ?? null"
                            :reply-to="$msg->replyTo ? ['body' => $replyBody, 'sender_name' => $replySenderName] : null"
                            :image-path="$msg->imageUrl()"
                            :image-paths="$msg->imageUrls()"
                            :image-original-path="$msg->originalImageUrl()"
                            :image-original-paths="$msg->originalImageUrls()"
                            :url-preview="$msg->metadata['url_preview'] ?? null"
                        >
                            {!! $msg->body !!}
                        </x-conversation.message-bubble>
                    @endif

                    {{-- TASK-1879 (demande Cyril, 22/11) — on repond a une carte
                         (Evenement, Sondage, Veille, Article, depot, Roadmap,
                         demande d'aide) COMME a une bulle : l'icone ↩ vit DANS la
                         carte, en bas a droite, comme les actions d'une bulle.
                         Meme evenement `reply-to-message` (citation, mention
                         automatique de l'auteur, focus). Ancre par le `relative`
                         du conteneur du message — jamais hors du fil (cf. bug
                         sr-only du 22/11). --}}
                    {{-- TASK-1879 (demande Cyril, 22/11) — toutes les cartes ont la
                         largeur de la carte Veille (`max-w-md`, +10 % sur desktop) :
                         l'icone Repondre reste dans leur coin, jamais au bout du fil. --}}
                    @if($carteRepondable && $msg->type !== 'watch_item')
                        @include('livewire.partials.loop-chat-reply-card')
                    @endif
                </div>

                @if($debatDeCeMessage !== null)
                    {{-- TASK-1621 — la carte de debat, ANCREE sous la question
                         qui l'a ouverte. Elle existe des la soumission et se
                         remplit zone par zone ; son `wire:key` ne change pas,
                         donc Livewire la met a jour au lieu de la recreer —
                         c'est ce qui evite le clignotement et le saut de mise
                         en page entre POUR et CONTRE. --}}
                    @include('livewire.partials.loop-chat-pour-contre-card', [
                        'declencheurId' => (string) $msg->id,
                        'questionDebat' => (string) ($debatDeCeMessage['_question'] ?? ''),
                        'messagesDebat' => $debatDeCeMessage,
                        'queue' => ((string) $msg->id === (string) $multiAiQuestionMessageId) ? $pourContreQueue : [],
                        'states' => ((string) $msg->id === (string) $multiAiQuestionMessageId) ? $multiAiStates : [],
                        'labels' => $debatLabels,
                        'models' => $debatModels,
                    ])
                @endif
            @empty
                <x-slot:empty>
                    <div class="flex flex-col items-center justify-center h-full text-gray-400 dark:text-gray-500 py-12">
                        <svg class="w-12 h-12 mb-3 opacity-50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                        <p class="text-sm">{{ __('loops.no_messages') }}</p>
                        <p class="text-xs mt-1">{{ __('loops.no_messages_hint') }}</p>
                    </div>
                </x-slot:empty>
            @endforelse
        </x-slot:messages>

        {{-- TASK-1316 : le signal PARTAGE « une reponse IA est en cours ».
             Il vit apres le fil, la ou la reponse va paraitre — et il DISPARAIT
             de lui-meme : `LoopAiTurnSignal` ne le produit plus des que la
             reponse existe (meme condition de fin que `AiTurnIdempotency`), que
             le verrou du tour a ete rendu (refus economique, panne provider) ou
             que la borne de temps du verrou est passee.

             Aucun faux streaming : rien n'est affiche du texte a venir. Le
             `wire:poll.3s` deja porte par ce composant suffit — c'est le
             transport accepte pour la V1, et il n'y a pas de second moteur de
             conversation. --}}
        <x-slot:after>
            @foreach($pendingAiTurns as $turn)
                <div wire:key="ai-turn-{{ $turn['message_id'] }}"
                     data-ai-turn-pending="{{ $turn['message_id'] }}"
                     data-ai-turn-mode="{{ $turn['ai_mode'] }}"
                     data-ai-turn-requester="{{ $turn['requester_id'] }}"
                     role="status"
                     aria-live="polite"
                     class="flex justify-start pt-1">
                    <p class="inline-flex max-w-[90%] items-center gap-2 rounded-2xl rounded-bl-sm bg-violet-50 px-3 py-2 text-[11px] font-medium leading-tight text-violet-800 ring-1 ring-violet-200 dark:bg-violet-900/40 dark:text-violet-100 dark:ring-violet-800">
                        <span aria-hidden="true" class="relative flex h-2 w-2 shrink-0">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-violet-500 opacity-75"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-violet-500"></span>
                        </span>
                        <span class="min-w-0">{{ __('loops.ai_turn_in_progress', ['ai' => $turn['identity'], 'name' => $turn['requester_name']]) }}</span>
                    </p>
                </div>
            @endforeach
        </x-slot:after>
    </x-conversation.message-list>

    {{-- TASK-1550 : « Depuis cet échange, BouclePro a retenu… »
         Entre le fil et le composeur : c'est là que le regard revient, et c'est
         non bloquant — la carte ne recouvre rien, ne demande rien, et n'attend
         aucune validation. Elle n'existe QUE si la mémoire a réellement été
         écrite depuis la dernière fois que cette personne a parlé ici. Aucun
         état « en cours d'apprentissage », aucun délai promis : avant la
         consolidation il n'y a simplement pas de carte (CDC CORE V3 §3.3). --}}
    @if($digestPanel !== null)
    <div class="mx-3 mb-2 rounded-xl border border-violet-200 bg-violet-50/50 p-3 text-xs dark:border-violet-900/40 dark:bg-violet-950/20" data-memory-digest>
        <div class="flex items-start justify-between gap-2">
            <p class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-violet-700 dark:text-violet-300">
                <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                {{ __('loops.digest_title') }}
            </p>
            <button type="button" wire:click="dismissDigest" data-memory-digest-dismiss
                    aria-label="{{ __('loops.digest_dismiss') }}"
                    class="shrink-0 rounded-full p-1 text-gray-400 transition hover:bg-violet-100 hover:text-gray-600 dark:hover:bg-violet-900/40 dark:hover:text-gray-200">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        {{-- Hauteur BORNÉE, et c'est une garantie, pas une esthétique : la carte
             ne peut jamais repousser la conversation hors de l'écran, même sur
             une fenêtre courte ou avec trois énoncés longs. Elle commente le
             fil, elle ne le remplace pas. --}}
        <ul class="mt-2 max-h-[38vh] space-y-1.5 overflow-y-auto">
            @foreach($digestPanel['entries'] as $entry)
            @include('livewire.partials.memory-entry', [
                'entry' => $entry,
                'ancre' => \App\Livewire\LoopChat::ANCRE_DIGEST,
                'canCorrect' => $digestCanCorrect,
                'entryMarker' => 'data-digest-memory-entry',
                'correctPrefix' => 'data-digest-correct',
                'compact' => true,
            ])
            @endforeach
        </ul>
        {{-- La carte ne prétend JAMAIS montrer tout ce que BouclePro sait : elle
             montre la tête de ce qui vient d'être appris (CDC : aucun wording
             d'exhaustivité mémoire). --}}
        <p class="mt-2 text-[11px] leading-4 text-gray-500 dark:text-gray-400">{{ __('loops.digest_note') }}</p>
    </div>
    @endif

    {{-- TASK-1550 : l'ACK ou le conflit d'une correction faite DEPUIS LA CARTE
         vit HORS de la carte, et c'est un correctif, pas un détail de mise en
         page.

         Placé à l'intérieur, il disparaissait exactement quand il comptait le
         plus : retirer le dernier énoncé de la carte la vide, la carte cesse
         d'être rendue — et l'accusé de réception part avec elle. La personne
         voyait son geste faire disparaître quelque chose, sans un mot. Or le
         résultat d'une correction qu'elle vient de DEMANDER lui est dû
         (exception explicite du CDC Lab §10). --}}
    @if($correctionFeedbackAnchor === \App\Livewire\LoopChat::ANCRE_DIGEST)
    <div class="mx-3 mb-2">
        @if($correctionFlash !== '')
        <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs leading-5 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200" data-digest-correction-flash>{{ $correctionFlash }}</p>
        @endif
        @if($correctionConflict !== null)
        <p class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200" data-digest-correction-conflict>{{ $correctionConflict }}</p>
        @endif
    </div>
    @endif

    @php
        // TASK-1322 (Core-2) : « Qui peut m'aider ? » n'est plus conditionne a
        // AiConfig::clarification_enabled. L'entree du parcours reste visible
        // et le modal (loops/show) degrade proprement quand l'IA n'est pas
        // disponible — message explicite + chemin manuel canonique — au lieu
        // de disparaitre ou de bloquer.
        // TASK-1308 : dans une Boucle agent, l'agent (T-2) repond deja a
        // chaque message — les deux moteurs du composeur unifie restent
        // masques pour ne jamais laisser croire a un choix sans effet
        // (sendMessage() les neutralise deja cote serveur, section 42).
        // TASK-1685 : et l'IA doit etre disponible pour l'Organization. Meme
        // raison, au mot pres, que celle ecrite juste au-dessus pour les
        // Boucles agent — « ne jamais laisser croire a un choix sans effet ».
        // Sur une Organization dont les fonctions IA sont desactivees, ces deux
        // moteurs s'affichaient et `ProviderResolver` refusait au premier clic.
        // Le predicat vient du composant, qui delegue a l'autorite unique ; ce
        // gabarit n'en ecrit aucun.
        //
        // Portee EXACTE : les deux moteurs du composeur (« Demander a l'IA » et
        // le moteur « Dossiers », qui produit une reponse IA ancree dans les
        // Dossiers) et l'indicateur hybride. L'ECRAN Dossiers, le depot de
        // fichiers et la publication d'un message restent INCHANGES — ils
        // n'appellent aucun provider.
        $aiEnginesAvailable = ! $viewLoop->isAiAgent() && $this->organizationAiAvailable();
        // TASK-1929 correctif 4 — chaque moteur suit l'interrupteur de SA
        // fonction (`AiFeatureGate`, la meme autorite que le serveur) : IA →
        // « IA dans les Boucles », Dossiers → « Interrogation des Dossiers ».
        // IA + Dossiers demande les deux.
        $iaEngineAvailable = $aiEnginesAvailable && $this->aiFeatureAllowed(\App\Support\Ai\AiFeature::LOOP_AI);
        $dossiersEngineAvailable = $aiEnginesAvailable && $this->aiFeatureAllowed(\App\Support\Ai\AiFeature::DOSSIER_ASK);
        // TASK-1309 : les deux actions existantes sont desormais deux
        // INTERRUPTEURS qui se combinent — les quatre etats (aucun / IA /
        // Dossiers / IA + Dossiers) s'atteignent sans troisieme bouton.
        $engineActive = [
            'ia' => in_array($composerMode, ['ia', 'ia_dossiers'], true),
            'dossiers' => in_array($composerMode, ['dossiers', 'ia_dossiers'], true),
        ];
        // TASK-1619 / SLICE E — les 3 assistants IA. Calcule UNE fois : les
        // boutons apparaissent a deux endroits (rangee bureau + feuille
        // mobile) et deux calculs auraient pu diverger.
        $multiAiAssistants = $this->multiAiAssistants();
        // TASK-1620 — le mode ARME, pas une action. Le lien de configuration a
        // quitte cette zone : il vit desormais dans « Gerer la Boucle », avec
        // Outils et Modifier. Configurer n'est pas un geste de conversation.
        $multiAiModeActive = $this->multiAiModeActive();
        // TASK-1621 — les libelles des roles, pour l'indicateur d'attente.
        $multiAiLabels = collect($multiAiAssistants)->pluck('label', 'key')->all();
    @endphp

    @if($isMember && $canContribute && ($multiAiStates !== [] || $pourContreQueue !== []))
        {{-- TASK-1619 — l'etat des assistants, AU-DESSUS du composeur et sur
             TOUS les formats. Ce bloc n'est pas dans la rangee `hidden md:flex`
             : un membre sur telephone doit lire « Traverse est momentanement
             indisponible » comme un membre sur ordinateur. --}}
        <div class="flex-shrink-0 px-3 pt-2">
            @include('livewire.partials.loop-chat-multi-ai-states', [
                'states' => $multiAiStates,
                'queue' => $pourContreQueue,
                'labels' => $multiAiLabels,
                'models' => $this->multiAiModelLabels(),
            ])
        </div>
    @endif

    @if($isMember && $canContribute && config('ai.chatloop.enabled', true))
        {{-- TASK-1237 : le FAB dispatche `bp-open-ask-ai` / `bp-open-knowledge`
             pour ouvrir CES MEMES modales historiques (route loops.ai /
             loops.knowledge.ask) — elles restent en place, INCHANGEES, pour
             cette dependance technique documentee (brief T-1308 section 39 :
             ne pas refondre le FAB global). Les DEUX boutons ci-dessous, eux,
             ne les ouvrent plus : ils selectionnent desormais le moteur du
             composeur unique (sections 3-4).

             TASK-1621 — cette rangee etait `hidden md:flex` : sous 768 px les
             modes n'existaient QUE dans le menu `+`, derriere un geste et sans
             nom visible. Le menu les contient bien (verifie en recette) — mais
             le bouton `+` etait lui-meme illisible, et un membre en a conclu
             que les modes avaient ete retires. Les deux defauts sont corriges :
             le contraste du `+` plus bas, et cette rangee rendue VISIBLE.

             Sur mobile elle defile HORIZONTALEMENT (`flex-nowrap` +
             `overflow-x-auto`) au lieu de passer a la ligne : quatre pastilles
             empilees auraient mange trois lignes de conversation a chaque
             ouverture. A partir de `md`, le retour a la ligne reprend son
             comportement d'avant. --}}
        {{-- TASK-1769 — la rangee passe au BUREAU seulement.
             Elle etait visible sur mobile depuis T1621, et c'etait juste : sans
             elle, la seule porte vers l'IA etait un « + » gris qui ne nommait
             rien. La promesse de T1621 n'est pas levee, elle DEMENAGE : la
             porte nommee « Demander a l'IA » entre dans la pilule du composeur,
             juste a droite du « + » (voir le slot `leading` plus bas). Elle
             reste donc visible sans ouvrir quoi que ce soit — ce que
             TASK1475LoopMobileAiVisibleTest exige, et continue de verifier.
             La rangee reste dans le DOM : elle porte l'ecouteur
             `bp-open-ask-ai` du FAB global, que le masquage ne touche pas. --}}
        <div class="hidden flex-shrink-0 flex-nowrap items-center gap-2 overflow-x-auto px-3 pt-2 md:flex md:flex-wrap md:overflow-visible" x-data="{ askOpen: false, asking: false }"
             @bp-open-ask-ai.window="askOpen = true; $nextTick(() => $refs.askQuestion?.focus())">
            @if($aiEnginesAvailable)
            @if($iaEngineAvailable)
            <button
                type="button"
                wire:click="toggleComposerEngine('ia')"
                data-engine-toggle="ia"
                aria-pressed="{{ $engineActive['ia'] ? 'true' : 'false' }}"
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $engineActive['ia']
                    ? 'border-violet-400 bg-violet-600 text-white hover:bg-violet-700'
                    : 'border-violet-100 bg-violet-50/70 text-violet-700 hover:border-violet-200 hover:bg-violet-100 dark:border-violet-800/50 dark:bg-violet-900/20 dark:text-violet-200 dark:hover:bg-violet-900/40' }}"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 11.18 18.55a.75.75 0 0 0 1.38-.031l1.745-3.83a.75.75 0 0 1 .322-.36l3.746-2.25a.75.75 0 0 0 0-1.27l-3.746-2.25a.75.75 0 0 1-.322-.36L12.56 5.48a.75.75 0 0 0-1.38-.031l-1.367 2.647a.75.75 0 0 1-.5.369L4.88 9.373a.75.75 0 0 0 0 1.463l3.432.92a.75.75 0 0 1 .5.368z"/><path stroke-linecap="round" stroke-linejoin="round" d="M18 5h.01M18 9h.01M6 4h.01"/></svg>
                {{ __('loops.ask_ai_button') }}
                @if($engineActive['ia'])<span aria-hidden="true">×</span>@endif
            </button>
            @endif

            @if($dossiersEngineAvailable)
            <button
                type="button"
                wire:click="toggleComposerEngine('dossiers')"
                data-knowledge-open
                data-engine-toggle="dossiers"
                aria-pressed="{{ $engineActive['dossiers'] ? 'true' : 'false' }}"
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $engineActive['dossiers']
                    ? 'border-sky-400 bg-sky-600 text-white hover:bg-sky-700'
                    : 'border-sky-100 bg-sky-50/70 text-sky-700 hover:border-sky-200 hover:bg-sky-100 dark:border-sky-800/50 dark:bg-sky-900/20 dark:text-sky-200 dark:hover:bg-sky-900/40' }}"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                {{ __('loops.knowledge_button') }}
                @if($engineActive['dossiers'])<span aria-hidden="true">×</span>@endif
            </button>
            @endif

            {{-- TASK-1309 : l'etat combine se NOMME, pour qu'un membre voie
                 qu'il a atteint « IA + Dossiers » et ne croie pas avoir
                 simplement clique deux boutons sans effet. --}}
            @if($composerMode === 'ia_dossiers')
            <span data-hybrid-indicator
                  class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border border-indigo-300 bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white dark:border-indigo-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5a4.5 4.5 0 0 0 0-9H15M16.5 3 21 7.5"/></svg>
                {{ __('loops.hybrid_mode_label') }}
            </span>
            @endif
            @endif

            {{-- TASK-1619 — les 3 assistants IA. Rangee BUREAU ; la feuille
                 mobile du `+` porte les memes boutons, depuis la meme
                 partielle. --}}
            @include('livewire.partials.loop-chat-multi-ai-actions', [
                'assistants' => $multiAiAssistants,
                'modeActive' => $multiAiModeActive,
                'variant' => 'pills',
            ])

            {{-- TASK-1621 — l'indicateur d'armement a QUITTE cette rangee.
                 Il vivait dans `hidden md:flex`, donc invisible sur mobile :
                 le membre armait le mode sans aucun retour (finding de la
                 campagne humaine). Le badge unique est desormais dans le
                 panneau d'etat, rendu sur tous les formats. --}}

            {{-- TASK-1725 (demande Cyril, 29/10) — sans IA, le bouton MENE au
                 formulaire au lieu d'ouvrir la clarification.

                 TASK-1322 Core-2 avait choisi de garder le modal pour tout le monde
                 et de le faire « degrader proprement » quand l'IA n'est pas
                 disponible : message explicite, puis lien vers le chemin manuel. Ca
                 tenait, mais ca coute deux gestes et une explication pour arriver
                 ou l'on allait de toute facon. Cyril : « faisons simple : pointer
                 directement vers le formulaire de demande d'aide ».

                 Un LIEN, pas un bouton qui ouvre un modal vide : la destination est
                 la meme pour tout le monde, seul le chemin raccourcit. Meme
                 apparence, pour que le geste ne change pas de place sous la main.

                 Le predicat vient du COMPOSANT, qui delegue a l'autorite unique —
                 ce gabarit n'en ecrit aucun, comme pour `$aiEnginesAvailable`
                 ci-dessus. L'URL aussi : `helpRequestRoute()` prend
                 l'Organization sur la BOUCLE des que `request()` ne la porte pas,
                 parce qu'une mise a jour Livewire est un POST sur
                 `/livewire/update` ou le helper global retomberait sur la route
                 sans prefixe. Meme precaution que `aiRoute()`.
                 TASK-1929 correctif 4 : clarification coupee pour l'Organization,
                 meme lien direct que sans IA. --}}
            @if($this->organizationAiAvailable() && $this->aiFeatureAllowed(\App\Support\Ai\AiFeature::CLARIFY))
            <button
                type="button"
                x-on:click="window.dispatchEvent(new CustomEvent('bp-open-help-request'))"
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-full border border-amber-200 bg-amber-50/80 px-3 py-1.5 text-xs font-semibold text-amber-700 transition hover:border-amber-300 hover:bg-amber-100 dark:border-amber-700/50 dark:bg-amber-900/20 dark:text-amber-200 dark:hover:bg-amber-900/40"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                {{ __('loops.who_can_help') }}
            </button>
            @else
            <a
                href="{{ $this->helpRequestRoute() }}"
                data-loop-help-request-direct
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-full border border-amber-200 bg-amber-50/80 px-3 py-1.5 text-xs font-semibold text-amber-700 transition hover:border-amber-300 hover:bg-amber-100 dark:border-amber-700/50 dark:bg-amber-900/20 dark:text-amber-200 dark:hover:bg-amber-900/40"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                {{ __('loops.who_can_help') }}
            </a>
            @endif

            {{-- TASK-1917 C2 (demande Cyril, 30/11) — le pendant pour les aidants :
                 « Je peux aider » mene au formulaire de proposition d'aide. Un lien,
                 meme forme que « Qui peut m'aider ? », couleur des propositions. --}}
            <a
                href="{{ $this->helpOfferRoute() }}"
                data-loop-help-offer
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-full border border-emerald-200 bg-emerald-50/80 px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:border-emerald-300 hover:bg-emerald-100 dark:border-emerald-700/50 dark:bg-emerald-900/20 dark:text-emerald-200 dark:hover:bg-emerald-900/40"
            >
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.05 4.575a1.575 1.575 0 1 0-3.15 0v3m3.15-3v-1.5a1.575 1.575 0 0 1 3.15 0v1.5m-3.15 0 .075 5.925m3.075.75V4.575m0 0a1.575 1.575 0 0 1 3.15 0V15M6.9 7.575a1.575 1.575 0 1 0-3.15 0v8.175a6.75 6.75 0 0 0 6.75 6.75h2.018a5.25 5.25 0 0 0 3.712-1.538l1.732-1.732a5.25 5.25 0 0 0 1.538-3.712l.003-2.024a.668.668 0 0 1 .198-.471 1.575 1.575 0 1 0-2.228-2.228 3.818 3.818 0 0 0-1.12 2.687M6.9 7.575V12m6.27 4.318A4.49 4.49 0 0 1 16.35 15m.002 0h-.002"/></svg>
                {{ __('loops.i_can_help') }}
            </a>

            <template x-teleport="body">
                <div x-show="askOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-3"
                     x-effect="document.body.style.overflow = askOpen ? 'hidden' : ''"
                     @keydown.escape.window="askOpen = false">
                    <div x-show="askOpen" class="fixed inset-0 bg-black/50" x-on:click="askOpen = false"></div>
                    <form method="POST" action="{{ $aiRoute }}" x-show="askOpen" x-on:submit="asking = true"
                          class="relative w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl dark:bg-gray-800">
                        @csrf
                        <input type="hidden" name="action" value="ask">
                        <label for="ai-question" class="block text-sm font-medium text-gray-800 dark:text-gray-200">{{ __('loops.ask_question') }}</label>
                        <input id="ai-question" x-ref="askQuestion" type="text" name="question" required maxlength="500"
                               placeholder="{{ __('loops.ask_question_placeholder') }}"
                               class="mt-2 w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 focus:border-violet-500 focus:ring-violet-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                        <div class="mt-4 flex items-center justify-end gap-2">
                            <button type="button" x-on:click="askOpen = false" class="text-xs font-medium text-gray-600 transition hover:text-gray-900 dark:text-gray-300 dark:hover:text-gray-100">{{ __('loops.cancel') }}</button>
                            <button type="submit" x-bind:disabled="asking" class="inline-flex items-center gap-2 rounded-lg bg-violet-600 px-3 py-2 text-xs font-medium text-white transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50">
                                <span x-show="!asking">{{ __('loops.ask_question_submit') }}</span>
                                <span x-show="asking" x-cloak>{{ __('loops.ai_generating') }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </template>
        </div>
    @endif

    @if($isMember && ! $canContribute)
        {{-- Boucle archivee : on retire le champ plutot que de laisser ecrire un
             message que le serveur refusera sans rien dire. La conversation
             reste entierement lisible au-dessus. --}}
        <div class="flex-shrink-0 px-3 pb-3 pt-2">
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-center text-xs leading-5 text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200">
                {{ __('loops.archive_read_only') }}
            </p>
        </div>
    @endif

    @if($isMember && $canContribute)
        @php
            // TASK-1308 : chip + placeholder du composeur, derives du mode
            // choisi — jamais un texte "RAG"/"LLM" (section 9), toujours le
            // meme couple IA/Dossiers que la barre d'actions et le menu.
            $composerModeLabel = match ($composerMode) {
                'ia' => __('loops.ia_mode_label'),
                'dossiers' => __('loops.dossiers_mode_label'),
                'ia_dossiers' => __('loops.hybrid_mode_label'),
                default => null,
            };
            $composerPlaceholder = match ($composerMode) {
                'ia' => __('loops.composer_placeholder_ia'),
                'dossiers' => __('loops.composer_placeholder_dossiers'),
                'ia_dossiers' => __('loops.composer_placeholder_hybrid'),
                default => __('messages.write_message'),
            };
        @endphp
        <x-conversation.composer
            model="body"
            :placeholder="$composerPlaceholder"
            :replying-to="$replyingTo"
            on-cancel-reply="cancelReply"
            show-upload="true"
            {{-- TASK-1772 — SEUL le ChatLoop passe cette prop : la Messagerie
                 et le chat agent n'ont pas de menu `@`, et c'est voulu. --}}
            :mentionables="$mentionables"
            :mentions="true"
            {{-- TASK-1942 C6b — l'annuaire et le pop-up communs. --}}
            :mentions-source="$sourceMentions"
            {{-- TASK-1953 — le bouton « Aa ». --}}
            :mise-en-forme="true"
            {{-- TASK-1797 — `false` pour tout le monde sauf le proprietaire et
                 l'animateur de CETTE Boucle (voir le docblock de la propriete
                 dans `LoopChat`). N'autorise rien a elle seule : l'affichage
                 seul, l'autorisation reelle est re-controlee au serveur a
                 l'envoi. --}}
            :can-mention-all="$peutMentionnerTous"
            :photo="$photo ?? null"
            :photos="$photos ?? []"
            {{-- TASK-1621 — le composeur ne rend PLUS de pastille de mode, pour
                 AUCUN moteur.
                 Le bouton du mode choisi change d'aspect : c'est deja
                 l'indicateur, il est a l'endroit ou le geste a eu lieu, et il
                 sert aussi a revenir en arriere. La pastille disait la meme
                 chose une seconde fois, ailleurs, avec son propre bouton × —
                 deux surfaces pour un meme etat. Le mode lui-meme n'a pas
                 bouge : c'est son AFFICHAGE redondant qui disparait.
                 (`$composerModeLabel` reste calcule : l'accessibilite et les
                 assertions serveur le lisent encore.) --}}
        >
            {{-- TASK-1308 : menu mobile (section 36) — reprend les DEUX
                 actions IA/Dossiers (masquees dans la barre desktop sur
                 mobile) + « Qui peut m'aider » + l'upload d'image existant,
                 sans dupliquer sa saisie de fichier (voir composer.blade.php). --}}
            <x-slot:leading>
                {{-- TASK-1475, RETIRE par TASK-1621.

                     Ce raccourci « Demander a l'IA » existait parce que, sous
                     768 px, aucune affordance IA n'etait visible : la seule
                     porte etait le menu `+`, qui ne nomme pas l'IA. La premisse
                     est levee — la rangee des modes est desormais visible sur
                     mobile, avec ses libelles, et elle defile.

                     Le garder aurait fait DEUX surfaces pour le meme
                     interrupteur, a 20 pixels l'une de l'autre : un glyphe muet
                     dans le champ de saisie, et une pastille nommee juste
                     au-dessus. Constat de recette : « je n'arrive pas a
                     comprendre a quoi sert l'icone en bas a gauche ».

                     Il ne reste donc que le `+`, qui ouvre le menu — et lui,
                     on sait ce qu'il fait. --}}
                <div class="md:hidden" x-data="{ sheetOpen: false }">
                    {{-- TASK-1329 : bouton INTEGRE au champ (composer.blade.php
                         le positionne en absolu dans le cadre du textarea) —
                         transparent, taille reduite, jamais une pastille pleine
                         qui doublerait visuellement le bouton envoyer. --}}
                    <button
                        type="button"
                        x-on:click="sheetOpen = true"
                        {{-- TASK-1621 — CONTRASTE. Ce bouton etait `text-gray-400`
                             sur le fond clair du composeur et `dark:text-gray-500`
                             sur le fond sombre : dans les deux themes il
                             disparaissait, et avec lui la SEULE porte vers les
                             modes sur mobile. Un membre a conclu que les modes
                             avaient ete retires.
                             Il porte desormais un fond, comme un bouton — ce
                             qu'il est — au lieu d'un glyphe gris sur gris. --}}
                        class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-600 transition hover:bg-gray-200 hover:text-indigo-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600 dark:hover:text-indigo-300"
                        aria-label="{{ __('loops.composer_more_actions') }}"
                        aria-haspopup="true"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    </button>
                    <template x-teleport="body">
                        <div
                            x-show="sheetOpen"
                            x-cloak
                            class="fixed inset-0 z-50 flex items-end justify-center"
                            x-effect="document.body.style.overflow = sheetOpen ? 'hidden' : ''"
                            @keydown.escape.window="sheetOpen = false"
                        >
                            <div x-show="sheetOpen" class="fixed inset-0 bg-black/50" x-on:click="sheetOpen = false"></div>
                            <div
                                x-show="sheetOpen"
                                x-transition:enter="transition ease-out duration-200"
                                x-transition:enter-start="translate-y-full opacity-0"
                                x-transition:enter-end="translate-y-0 opacity-100"
                                class="relative w-full max-w-lg rounded-t-2xl bg-white p-4 shadow-2xl dark:bg-gray-800"
                                style="padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px))"
                                role="dialog"
                                aria-modal="true"
                                aria-label="{{ __('loops.composer_more_actions') }}"
                            >
                                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-gray-300 dark:bg-gray-600"></div>
                                {{-- TASK-1329 : GRILLE de tuiles, plus une liste — cinq
                                     lignes pleine largeur consommaient un tiers de
                                     l'ecran (constate en recette mobile). Motif des
                                     feuilles d'actions des messageries mobiles : pastille
                                     d'icone + libelle court, trois par rangee. La
                                     semantique T1308/T1309 est INCHANGEE : les deux
                                     interrupteurs IA/Dossiers restent combinables (ils ne
                                     ferment pas la feuille), le raccourci hybride ferme,
                                     et les attributs `data-engine-toggle` /
                                     `data-hybrid-shortcut` / `aria-pressed` sont
                                     identiques — ce sont eux qu'un test asserte.
                                     Etat actif = pastille remplie + fond teinte, jamais
                                     la couleur seule (aria-pressed porte l'etat). --}}
                                <div class="grid grid-cols-3 gap-1.5">
                                    @if($aiEnginesAvailable)
                                    @if($iaEngineAvailable)
                                    <button type="button" wire:click="toggleComposerEngine('ia')"
                                        data-engine-toggle="ia"
                                        aria-pressed="{{ $engineActive['ia'] ? 'true' : 'false' }}"
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition {{ $engineActive['ia'] ? 'bg-violet-50 dark:bg-violet-900/30' : 'hover:bg-gray-50 dark:hover:bg-gray-700' }}">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full transition {{ $engineActive['ia'] ? 'bg-violet-600 text-white shadow-sm shadow-violet-500/30' : 'bg-violet-100 text-violet-600 dark:bg-violet-900/40 dark:text-violet-300' }}">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 11.18 18.55a.75.75 0 0 0 1.38-.031l1.745-3.83a.75.75 0 0 1 .322-.36l3.746-2.25a.75.75 0 0 0 0-1.27l-3.746-2.25a.75.75 0 0 1-.322-.36L12.56 5.48a.75.75 0 0 0-1.38-.031l-1.367 2.647a.75.75 0 0 1-.5.369L4.88 9.373a.75.75 0 0 0 0 1.463l3.432.92a.75.75 0 0 1 .5.368z"/></svg>
                                        </span>
                                        <span class="text-[11px] font-medium leading-tight {{ $engineActive['ia'] ? 'text-violet-800 dark:text-violet-100' : 'text-gray-700 dark:text-gray-200' }}">{{ __('loops.ask_ai_button') }}</span>
                                    </button>
                                    @endif
                                    @if($dossiersEngineAvailable)
                                    <button type="button" wire:click="toggleComposerEngine('dossiers')"
                                        data-engine-toggle="dossiers"
                                        aria-pressed="{{ $engineActive['dossiers'] ? 'true' : 'false' }}"
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition {{ $engineActive['dossiers'] ? 'bg-sky-50 dark:bg-sky-900/30' : 'hover:bg-gray-50 dark:hover:bg-gray-700' }}">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full transition {{ $engineActive['dossiers'] ? 'bg-sky-600 text-white shadow-sm shadow-sky-500/30' : 'bg-sky-100 text-sky-600 dark:bg-sky-900/40 dark:text-sky-300' }}">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                                        </span>
                                        <span class="text-[11px] font-medium leading-tight {{ $engineActive['dossiers'] ? 'text-sky-800 dark:text-sky-100' : 'text-gray-700 dark:text-gray-200' }}">{{ __('loops.knowledge_button') }}</span>
                                    </button>
                                    @endif

                                    {{-- TASK-1619 — les 3 assistants IA, dans
                                         la grille de tuiles existante. Memes
                                         libelles et memes `data-multi-ai-*`
                                         que la rangee bureau : c'est la meme
                                         partielle. --}}
                                    @include('livewire.partials.loop-chat-multi-ai-actions', [
                                        'assistants' => $multiAiAssistants,
                                        'modeActive' => $multiAiModeActive,
                                        'variant' => 'tiles',
                                    ])
                                    @if($iaEngineAvailable && $dossiersEngineAvailable)
                                    <button type="button" wire:click="setComposerMode('ia_dossiers')" x-on:click="sheetOpen = false"
                                        data-hybrid-shortcut
                                        aria-pressed="{{ $composerMode === 'ia_dossiers' ? 'true' : 'false' }}"
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition {{ $composerMode === 'ia_dossiers' ? 'bg-indigo-50 dark:bg-indigo-900/30' : 'hover:bg-gray-50 dark:hover:bg-gray-700' }}">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full transition {{ $composerMode === 'ia_dossiers' ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-500/30' : 'bg-indigo-100 text-indigo-600 dark:bg-indigo-900/40 dark:text-indigo-300' }}">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5a4.5 4.5 0 0 0 0-9H15M16.5 3 21 7.5"/></svg>
                                        </span>
                                        <span class="text-[11px] font-medium leading-tight {{ $composerMode === 'ia_dossiers' ? 'text-indigo-800 dark:text-indigo-100' : 'text-gray-700 dark:text-gray-200' }}">{{ __('loops.hybrid_button') }}</span>
                                    </button>
                                    @endif
                                    @endif
                                    {{-- TASK-1684 — « Qui peut m'aider ? » RETIRE de cette feuille.
                                         Il y etait en DOUBLE : la rangee de pastilles au-dessus du
                                         composeur porte le meme geste (meme evenement
                                         `bp-open-help-request`), et T1621 l'a rendue visible sur
                                         mobile — elle etait `hidden md:flex` a l'epoque ou cette
                                         tuile a ete posee, ce qui la justifiait alors. La capacite
                                         n'est donc pas perdue, seule la seconde poignee disparait. --}}

                                    {{-- TASK-1684 — « Ajouter un fichier » : le fichier va DANS LA
                                         BOUCLE, pas dans le message. Un <a>, pas un <button> : c'est
                                         une navigation vers le Dossier racine de la Boucle, dont la
                                         page porte deja l'upload. `loopDossierUrl()` rend null — donc
                                         rien ici — si la Boucle n'a pas de Dossier ou si le membre
                                         n'a pas le droit d'y deposer : jamais de lien mort. --}}
                                    @if($this->loopDossierUploadEndpoint())
                                    {{-- `contents` : le conteneur Alpine ne doit pas devenir une
                                         case de la grille a 3 colonnes, sinon la tuile se decale. --}}
                                    <div class="contents" x-data="bpDepotFichierBoucle('{{ $this->loopDossierUploadEndpoint() }}')">
                                        <button type="button" x-on:click="$refs.fichierBoucle.click()" x-bind:disabled="envoi"
                                            class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition hover:bg-gray-50 disabled:opacity-50 dark:hover:bg-gray-700">
                                            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 dark:bg-emerald-900/40 dark:text-emerald-300">
                                                <svg x-show="!envoi" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 10.5v6m3-3H9m4.06-7.19-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/></svg>
                                                <svg x-show="envoi" style="display: none" class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                                </svg>
                                            </span>
                                            <span class="text-[11px] font-medium leading-tight text-gray-700 dark:text-gray-200">{{ __('loops.composer_add_file') }}</span>
                                        </button>
                                        {{-- TASK-1772 (recette Cyril, 06/11, PWA Android) — « on ne
                                             peut pas envoyer de PDF depuis le telephone ; sur
                                             Desktop, PDF passe ».

                                             Ce champ n'avait AUCUN `accept`, au motif que le
                                             serveur decide seul des types recevables. Sur un
                                             ordinateur, pas d'`accept` veut dire « tous les
                                             fichiers ». Sur Android, c'est autre chose : le
                                             selecteur choisit alors lui-meme ses fournisseurs, et
                                             dans une PWA installee il ouvre volontiers la seule
                                             galerie — un PDF n'y est pas atteignable, donc
                                             « on ne peut pas l'envoyer », sans le moindre refus
                                             serveur.

                                             L'`accept` vient de la MEME source que la regle
                                             serveur (`TypesDeFichiersAcceptes`), jamais d'une
                                             liste recopiee : c'etait le motif de l'absence
                                             d'`accept`, et il est respecte. --}}
                                        <input type="file" x-ref="fichierBoucle" multiple class="hidden"
                                            accept="{{ \App\Support\Files\TypesDeFichiersAcceptes::pourAttributAccept() }}"
                                            x-on:change="deposer($event); sheetOpen = false">
                                    </div>
                                    @endif
                                    <button type="button" x-on:click="$refs.uploadInput?.click(); sheetOpen = false"
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition hover:bg-gray-50 dark:hover:bg-gray-700">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        </span>
                                        <span class="text-[11px] font-medium leading-tight text-gray-700 dark:text-gray-200">{{ __('loops.composer_add_image') }}</span>
                                    </button>
                                    {{-- TASK-1771 (demande Cyril) — « Prendre une
                                         photo » revient dans la feuille, avec
                                         « Ajouter un fichier » et « Ajouter une
                                         image ». T1769 l'avait retiree parce
                                         qu'elle doublait la poignee de la pilule ;
                                         la poignee vient de partir, le doublon
                                         n'existe plus, et la feuille redevient la
                                         SEULE porte.
                                         `capture` ouvre directement l'appareil
                                         photo — meme upload, meme pipeline que la
                                         galerie (`$refs.cameraInput`).
                                         `data-composer-camera` est porte ici :
                                         c'est le marqueur que lit
                                         `TASK1693MobileMessagingTest`, et il ne
                                         doit pas disparaitre du ChatLoop. --}}
                                    {{-- TASK-1942 C6b (demande Cyril, 09/12) — « Mentions » :
                                         le pop-up commun « Mentionner membres ». --}}
                                    @if($sourceMentions)
                                    <button type="button" x-on:click="sheetOpen = false; mentionOuvrirPopup()"
                                        data-mentions-tuile
                                        x-bind:disabled="mentionAuPlafond"
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition hover:bg-gray-50 disabled:opacity-40 dark:hover:bg-gray-700">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-lg font-semibold text-gray-500 dark:bg-gray-700 dark:text-gray-300" aria-hidden="true">@</span>
                                        <span class="text-[11px] font-medium leading-tight text-gray-700 dark:text-gray-200">{{ __('mentions.bouton_court') }}</span>
                                    </button>
                                    @endif
                                    <button type="button" x-on:click="$refs.cameraInput?.click(); sheetOpen = false"
                                        data-composer-take-photo
                                        data-composer-camera
                                        class="flex flex-col items-center gap-1.5 rounded-xl px-1.5 py-2 text-center transition hover:bg-gray-50 dark:hover:bg-gray-700">
                                        <span class="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-300">
                                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z"/></svg>
                                        </span>
                                        <span class="text-[11px] font-medium leading-tight text-gray-700 dark:text-gray-200">{{ __('loops.composer_take_photo') }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- TASK-1769 — LA PORTE NOMMEE VERS L'IA, dans la pilule.
                     ===================================================
                     C'est la piece qui tient la promesse de TASK-1475, celle
                     que TASK-1621 avait deplacee une premiere fois : sous
                     768 px, une action IA NOMMEE doit etre visible sans
                     ouvrir quoi que ce soit. La rangee des modes la portait ;
                     elle passe au bureau, donc la porte demenage ici, a
                     trente-quatre pixels plus bas, juste a droite du « + ».

                     Le defaut de T1621 etait un GLYPHE MUET (« je n'arrive pas
                     a comprendre a quoi sert l'icone »). Ce bouton porte un
                     mot — « IA » — et son intitule complet en `aria-label`.
                     Le mot court est deliberе : la pilule doit garder de la
                     place pour ce qu'on ecrit.

                     Deux etats, jamais les deux a la fois :
                     - mode normal   -> le bouton qui ARME l'IA ;
                     - mode arme     -> la pastille qui le DIT, avec sa croix.
                     Le second remplace le premier, donc la pilule ne porte
                     jamais deux commandes pour un meme etat — c'est la lecon
                     de T1621, et elle vaut encore ici. --}}
                @if($composerMode === 'normal')
                    @if($iaEngineAvailable)
                    <button
                        type="button"
                        wire:click="toggleComposerEngine('ia')"
                        data-engine-toggle="ia"
                        data-composer-ai-door
                        aria-pressed="false"
                        aria-label="{{ __('loops.ask_ai_button') }}"
                        title="{{ __('loops.ask_ai_button') }}"
                        class="inline-flex h-9 shrink-0 items-center gap-1 whitespace-nowrap rounded-full bg-violet-100 px-2.5 text-[11px] font-semibold text-violet-700 transition hover:bg-violet-200 dark:bg-violet-900/40 dark:text-violet-200 dark:hover:bg-violet-900/60"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 11.18 18.55a.75.75 0 0 0 1.38-.031l1.745-3.83a.75.75 0 0 1 .322-.36l3.746-2.25a.75.75 0 0 0 0-1.27l-3.746-2.25a.75.75 0 0 1-.322-.36L12.56 5.48a.75.75 0 0 0-1.38-.031l-1.367 2.647a.75.75 0 0 1-.5.369L4.88 9.373a.75.75 0 0 0 0 1.463l3.432.92a.75.75 0 0 1 .5.368z"/></svg>
                        {{ __('loops.ia_mode_label') }}
                    </button>
                    @endif
                {{-- TASK-1769 — la garde de T1621, conservee telle quelle.
                     `$composerModeLabel` vaut `null` pour `multi_ai` : sans ce
                     test, la pastille sortirait VIDE, reduite a son bouton ×,
                     a cote du badge nomme « Pour / Contre » qui dit deja
                     l'etat. C'est le constat exact de Cyril en recette, et
                     c'est pour lui que la pastille avait ete retiree. Un mode
                     sans libelle n'a pas de pastille — il a son badge. --}}
                @elseif($composerModeLabel !== null)
                    <span data-composer-mode="{{ $composerMode }}"
                          class="inline-flex h-9 max-w-[42vw] shrink items-center gap-1 whitespace-nowrap rounded-full px-2.5 text-[11px] font-semibold {{ match ($composerMode) {
                              'dossiers' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-200',
                              'ia_dossiers' => 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200',
                              default => 'bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-200',
                          } }}">
                        <span class="truncate">{{ $composerModeLabel }}</span>
                        <button type="button" wire:click="setComposerMode('normal')"
                                class="-mr-0.5 inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-current transition hover:bg-black/10 dark:hover:bg-white/10"
                                aria-label="{{ __('loops.composer_mode_clear') }}">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </span>
                @endif
            </x-slot:leading>

            @error('body')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
            @error('photo')
                <p class="text-red-500 text-xs mt-1">{{ $message }}</p>
            @enderror
            {{-- TASK-1910 C2 — plus de 4 images, ou une image refusee. --}}
            @error('photos')
                <p class="text-red-500 text-xs mt-1" data-composer-images-error>{{ $message }}</p>
            @enderror
        </x-conversation.composer>
    @endif

    {{-- TASK-1310 : formulaire « Ajouter au Dossier ». Monte UNE seule fois,
         hors de la boucle des messages : l'etat vit cote serveur
         (`$capitalizingMessageId`), donc un seul brouillon a la fois — et un
         double-clic sur l'action ne peut pas ouvrir deux formulaires.
         `wire:loading.attr="disabled"` sur l'enregistrement couvre la double
         soumission triviale ; le verrou IA global reste hors scope (FILE-2). --}}
    @if($capitalizingMessageId !== null)
        <template x-teleport="body">
            <div class="fixed inset-0 z-50 flex items-center justify-center px-3" data-capitalize-modal
                 x-data x-effect="document.body.style.overflow = 'hidden'"
                 x-on:keydown.escape.window="$wire.cancelCapitalization()">
                <div class="fixed inset-0 bg-black/50" wire:click="cancelCapitalization"></div>
                <form wire:submit="saveCapitalization"
                      class="relative w-full max-w-xl rounded-2xl bg-white p-5 shadow-xl dark:bg-gray-800"
                      style="max-height: calc(100dvh - 2rem); overflow-y: auto; padding-bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px))">
                    <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('loops.capitalize_title') }}</h2>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('loops.capitalize_intro') }}</p>

                    <label for="capitalize-dossier" class="mt-4 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('loops.capitalize_dossier_label') }}</label>
                    <select id="capitalize-dossier" wire:model="capitalizeDossierId" data-capitalize-dossier
                            class="mt-1 w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                        @foreach($writableDossiers as $dossier)
                            <option value="{{ $dossier->id }}">{{ $dossier->name }}</option>
                        @endforeach
                    </select>
                    @error('capitalizeDossierId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror

                    <label for="capitalize-title" class="mt-3 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('loops.capitalize_article_title_label') }}</label>
                    <input id="capitalize-title" type="text" wire:model="capitalizeTitle" maxlength="255" data-capitalize-title
                           class="mt-1 w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                    @error('capitalizeTitle')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror

                    <label for="capitalize-content" class="mt-3 block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('loops.capitalize_article_content_label') }}</label>
                    <textarea id="capitalize-content" wire:model="capitalizeContent" rows="10" data-capitalize-content
                              class="mt-1 w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"></textarea>
                    @error('capitalizeContent')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror

                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button type="button" wire:click="cancelCapitalization"
                                class="text-xs font-medium text-gray-600 transition hover:text-gray-900 dark:text-gray-300 dark:hover:text-gray-100">
                            {{ __('loops.cancel') }}
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveCapitalization" data-capitalize-submit
                                class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">
                            {{ __('loops.capitalize_submit') }}
                        </button>
                    </div>
                </form>
            </div>
        </template>
    @endif

    {{-- TASK-1328 : panneau « Pourquoi cette réponse ? ». Monté UNE fois, hors
         de la boucle des messages, état côté serveur (`$whyMessageId`) — même
         motif que le formulaire T1310 : un seul panneau, il survit au
         `wire:poll`, et un snapshot rejoué ne peut montrer que ce que le
         service a déjà jugé montrable à CE spectateur. Tout le contenu vient
         de `$whyPanel` (assemblé par AiResponseExplanationService depuis les
         traces réelles de génération), rendu ÉCHAPPÉ — jamais un prompt, une
         réponse brute ou un identifiant technique de source refusée. --}}
    @if($whyMessageId !== null && $whyPanel !== null)
        <template x-teleport="body">
            <div class="fixed inset-0 z-50 flex items-center justify-center px-3" data-why-panel
                 x-data x-effect="document.body.style.overflow = 'hidden'"
                 x-on:keydown.escape.window="$wire.closeWhy()">
                {{-- Meme voile que les modales de suppression du fil :
                     gray-950/50 + blur, jamais un noir pur. --}}
                <div class="fixed inset-0 bg-gray-950/50 backdrop-blur-sm" wire:click="closeWhy"></div>
                <div class="relative w-full max-w-xl overflow-hidden rounded-2xl border border-white/70 bg-white shadow-2xl shadow-gray-950/20 dark:border-gray-700 dark:bg-gray-900"
                     style="max-height: calc(100dvh - 2rem); overflow-y: auto; padding-bottom: env(safe-area-inset-bottom, 0px)">
                    {{-- Bandeau d'identite : la provenance IA porte la teinte
                         violette du fil — la meme que la bulle qu'elle explique. --}}
                    <div class="flex items-start gap-3 border-b border-violet-100 bg-gradient-to-br from-violet-50 via-white to-white px-5 py-4 dark:border-violet-900/40 dark:from-violet-950/40 dark:via-gray-900 dark:to-gray-900">
                        <span class="mt-0.5 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-emerald-400 text-white shadow-sm shadow-violet-500/30 ring-1 ring-white/60 dark:ring-violet-300/20" aria-hidden="true">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.091-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.091L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.091 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.091ZM18.25 8.25 18 9.25l-.25-1a2.5 2.5 0 0 0-1.75-1.75L15 6.25l1-.25a2.5 2.5 0 0 0 1.75-1.75l.25-1 .25 1A2.5 2.5 0 0 0 20 6l1 .25-1 .25a2.5 2.5 0 0 0-1.75 1.75Z"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <h2 class="text-sm font-semibold text-gray-950 dark:text-gray-100">{{ __('loops.why_title') }}</h2>
                            <p class="mt-0.5 text-xs leading-5 text-gray-500 dark:text-gray-400">{{ __('loops.why_intro') }}</p>
                        </div>
                    </div>

                    <div class="px-5 py-4">
                    <dl class="overflow-hidden rounded-xl border border-gray-200 text-xs dark:border-gray-700">
                        <div class="flex gap-3 px-3 py-2"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_org_label') }}</dt><dd class="min-w-0 font-medium text-gray-900 dark:text-gray-100">{{ $whyPanel['organization_name'] }}</dd></div>
                        <div class="flex gap-3 border-t border-gray-100 px-3 py-2 dark:border-gray-800"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_loop_label') }}</dt><dd class="min-w-0 font-medium text-gray-900 dark:text-gray-100">{{ $whyPanel['loop_name'] }}</dd></div>
                        @if($whyPanel['ai_mode'])
                        <div class="flex items-center gap-3 border-t border-gray-100 px-3 py-2 dark:border-gray-800"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_mode_label') }}</dt><dd data-why-mode="{{ $whyPanel['ai_mode'] }}"><span class="inline-flex items-center rounded bg-violet-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-violet-700 ring-1 ring-violet-200 dark:bg-violet-800/60 dark:text-violet-100 dark:ring-violet-700">{{ match($whyPanel['ai_mode']) {
                            'llm' => __('loops.ia_mode_label'),
                            'rag' => __('loops.dossiers_mode_label'),
                            'llm_rag' => __('loops.hybrid_mode_label'),
                            {{-- TASK-1621 — sans cette ligne, `default` rendait
                                 la cle technique NUE : le panneau affichait
                                 « MULTI_AI », un identifiant de code donne a
                                 lire a un membre. --}}
                            'multi_ai' => __('loops.plugins_multi_ai_ask_all'),
                            default => $whyPanel['ai_mode'],
                        } }}</span>
                        @if($whyPanel['ai_mode'] === 'multi_ai' && $whyPanel['model'])
                        {{-- TASK-1621 — le role et le modele appele, DISCRETS :
                             casse normale, gris, pas de fond. Le slug est
                             reduit a sa famille, comme dans la bulle — le
                             fournisseur et le palier tarifaire sont du jargon
                             d'administration, pas une information pour un
                             membre. --}}
                        <span data-why-model="{{ $whyPanel['model'] }}" class="ml-2 text-[11px] font-normal text-gray-500 dark:text-gray-400">{{ trim(explode(':', basename($whyPanel['model']))[0]) }}</span>
                        @endif
                        </dd></div>
                        @endif
                        @if($whyPanel['requested_by_name'])
                        <div class="flex gap-3 border-t border-gray-100 px-3 py-2 dark:border-gray-800"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_requested_by_label') }}</dt><dd class="min-w-0 font-medium text-violet-700 dark:text-violet-300">{{ $whyPanel['requested_by_name'] }}</dd></div>
                        @endif
                        @if($whyPanel['question'])
                        <div class="flex gap-3 border-t border-gray-100 px-3 py-2 dark:border-gray-800"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_question_label') }}</dt><dd class="min-w-0 italic leading-5 text-gray-700 dark:text-gray-300">« {{ $whyPanel['question'] }} »</dd></div>
                        @endif
                        @if($whyPanel['generated_at'])
                        <div class="flex gap-3 border-t border-gray-100 px-3 py-2 dark:border-gray-800"><dt class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_generated_label') }}</dt><dd class="min-w-0 text-gray-700 dark:text-gray-300">{{ $whyPanel['generated_at'] }}</dd></div>
                        @endif
                    </dl>

                    @if($whyPanel['ledger'] === null)
                        {{-- Bulle antérieure au ledger, trace introuvable ou
                             incohérente : le gap est DIT, jamais comblé par une
                             reconstruction plausible. --}}
                        <p class="mt-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200" data-why-trace-unavailable>
                            <svg class="mt-0.5 h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                            <span>{{ __('loops.why_trace_unavailable') }}</span>
                        </p>
                    @else
                        <div class="mt-4 space-y-3" data-why-ledger data-why-capability="{{ $whyPanel['ledger']['capability'] }}">
                            <div class="flex items-center gap-3 text-xs"><span class="w-32 shrink-0 font-medium text-gray-500 dark:text-gray-400">{{ __('loops.why_function_label') }}</span><span class="font-medium text-gray-900 dark:text-gray-100">{{ $whyPanel['ledger']['capability_label'] }}</span></div>

                            <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/50" data-why-conversation>
                                <p class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <svg class="h-3.5 w-3.5 shrink-0 text-violet-500 dark:text-violet-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                    {{ __('loops.why_conversation_title') }}
                                </p>
                                @if($whyPanel['ledger']['conversation'] === null)
                                    <p class="mt-1.5 leading-5 text-gray-600 dark:text-gray-300">{{ __('loops.why_conversation_unavailable') }}</p>
                                @else
                                    <p class="mt-1.5 leading-5 text-gray-700 dark:text-gray-200" data-why-conversation-used="{{ $whyPanel['ledger']['conversation']['used_count'] }}">{{ trans_choice('loops.why_conversation_used', $whyPanel['ledger']['conversation']['used_count']) }}</p>
                                    @if($whyPanel['ledger']['conversation']['hidden_count'] > 0)
                                    <p class="mt-0.5 leading-5 text-amber-700 dark:text-amber-300" data-why-conversation-hidden="{{ $whyPanel['ledger']['conversation']['hidden_count'] }}">{{ trans_choice('loops.why_conversation_hidden', $whyPanel['ledger']['conversation']['hidden_count']) }}</p>
                                    @endif
                                @endif
                            </div>

                            <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-3 text-xs dark:border-gray-700 dark:bg-gray-800/50" data-why-documents>
                                <p class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    <svg class="h-3.5 w-3.5 shrink-0 text-violet-500 dark:text-violet-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                                    {{ __('loops.why_documents_title') }}
                                </p>
                                @if($whyPanel['ledger']['documents'] === null)
                                    <p class="mt-1.5 leading-5 text-gray-600 dark:text-gray-300">{{ __('loops.why_documents_unavailable') }}</p>
                                @elseif($whyPanel['ledger']['documents']['applies'] === false)
                                    <p class="mt-1.5 leading-5 text-gray-600 dark:text-gray-300" data-why-documents-none>{{ __('loops.why_documents_none') }}</p>
                                @else
                                    <p class="mt-1.5 leading-5 text-gray-700 dark:text-gray-200">
                                        {{ trans_choice('loops.why_documents_cited', $whyPanel['ledger']['documents']['cited_count']) }}
                                        · {{ trans_choice('loops.why_documents_consulted', $whyPanel['ledger']['documents']['consulted_count']) }}
                                    </p>
                                    @if($whyPanel['ledger']['documents']['entries'] !== [])
                                    <ul class="mt-2 space-y-1">
                                        @foreach($whyPanel['ledger']['documents']['entries'] as $entry)
                                        <li class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 dark:border-gray-700 dark:bg-gray-900" data-why-document-entry>
                                            @if($entry['ref'])<span class="font-mono text-[10px] text-sky-700 dark:text-sky-300">[{{ $entry['ref'] }}]</span>@endif
                                            <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $entry['title'] }}</span>
                                            @if($entry['dossier_name'])<span class="text-gray-500 dark:text-gray-400"> · {{ $entry['dossier_name'] }}</span>@endif
                                        </li>
                                        @endforeach
                                    </ul>
                                    @endif
                                    @if($whyPanel['ledger']['documents']['masked_count'] > 0)
                                    <p class="mt-1.5 leading-5 text-amber-700 dark:text-amber-300" data-why-documents-masked="{{ $whyPanel['ledger']['documents']['masked_count'] }}">{{ trans_choice('loops.why_documents_masked', $whyPanel['ledger']['documents']['masked_count']) }}</p>
                                    @endif
                                @endif
                            </div>

                            {{-- TASK-1549 : la mémoire durable citée par cette réponse.
                                 Seuls les chunks portant une FK de note dérivée entrent
                                 ici (discriminateur côté lecture, jamais la forme
                                 publique) ; un refus d'ACL est générique, une trace
                                 injoignable a son propre wording — et rien ici ne
                                 prétend montrer tout ce que BouclePro sait. --}}
                            @php($whyMemory = $whyPanel['ledger']['memory'] ?? null)
                            @if($whyMemory !== null)
                            <div class="rounded-xl border border-violet-200 bg-violet-50/40 p-3 text-xs dark:border-violet-900/40 dark:bg-violet-950/20" data-why-memory>
                                <p class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-violet-700 dark:text-violet-300">
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                                    {{ __('loops.why_memory_title') }}
                                </p>
                                @if($whyMemory['entries'] !== [])
                                <ul class="mt-2 space-y-2">
                                    @foreach($whyMemory['entries'] as $entry)
                                    @include('livewire.partials.memory-entry', [
                                        'entry' => $entry,
                                        'ancre' => \App\Livewire\LoopChat::ANCRE_WHY,
                                        'canCorrect' => $whyCanCorrect,
                                        'entryMarker' => 'data-why-memory-entry',
                                        'correctPrefix' => 'data-correct',
                                        'compact' => false,
                                    ])
                                    @endforeach
                                </ul>
                                @endif
                                @if($whyMemory['denied_count'] > 0)
                                <p class="mt-2 leading-5 text-amber-700 dark:text-amber-300" data-why-memory-denied="{{ $whyMemory['denied_count'] }}">{{ trans_choice('loops.why_memory_denied', $whyMemory['denied_count']) }}</p>
                                @endif
                            </div>
                            @endif

                            {{-- TASK-1549 (remédiation) : le TROISIÈME état, HORS de la
                                 section mémoire. Une source citée dont la ligne a disparu
                                 n'a plus d'origine établissable — la dire ici, en une ligne
                                 discrète et sans nommer de famille, évite d'affirmer une
                                 mémoire qu'on ne peut plus prouver. Distinct d'un refus
                                 de droit, qui lui reste dans la section mémoire. --}}
                            @if(($whyPanel['ledger']['unreachable_count'] ?? 0) > 0)
                            <p class="leading-5 text-gray-500 dark:text-gray-400" data-why-source-unreachable="{{ $whyPanel['ledger']['unreachable_count'] }}">{{ trans_choice('loops.why_source_unreachable', $whyPanel['ledger']['unreachable_count']) }}</p>
                            @endif

                            @if($whyPanel['ledger']['denied_count'] > 0)
                            <p class="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200" data-why-denied="{{ $whyPanel['ledger']['denied_count'] }}">
                                <svg class="mt-0.5 h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                                <span>{{ trans_choice('loops.why_denied', $whyPanel['ledger']['denied_count']) }}</span>
                            </p>
                            @endif
                        </div>
                    @endif

                    {{-- TASK-1549 : l'ACK ou le conflit d'une correction que la
                         personne vient de DEMANDER lui est dû (exception
                         explicite du CDC Lab §10). Propriétés publiques, jamais
                         un flash : le `wire:poll.3s` le consommerait. --}}
                    {{-- TASK-1550 : le résultat d'un geste s'affiche LÀ OÙ le geste a
                         été fait. Sans ce filtre, une correction faite depuis la carte
                         aurait aussi posé son accusé de réception ici. --}}
                    @if($correctionFeedbackAnchor !== \App\Livewire\LoopChat::ANCRE_DIGEST)
                    @if($correctionFlash !== '')
                    <p class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs leading-5 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200" data-correction-flash>{{ $correctionFlash }}</p>
                    @endif
                    @if($correctionConflict !== null)
                    <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs leading-5 text-amber-800 dark:border-amber-800/60 dark:bg-amber-900/20 dark:text-amber-200" data-correction-conflict>{{ $correctionConflict }}</p>
                    @endif
                    @endif

                    @if($whyPanel['can_feedback'])
                    <div class="mt-4 rounded-xl border border-violet-100 bg-violet-50/50 px-3 py-2.5 dark:border-violet-900/40 dark:bg-violet-950/20" data-why-feedback>
                        <p class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('loops.why_feedback_title') }}</p>
                        <div class="mt-2 flex items-center gap-2">
                            <button type="button" wire:click="submitWhyFeedback('helpful')" wire:loading.attr="disabled" wire:target="submitWhyFeedback"
                                    data-why-feedback-helpful data-why-feedback-active="{{ $whyPanel['my_verdict'] === 'helpful' ? '1' : '0' }}"
                                    class="rounded-full border px-3 py-1 text-[11px] font-semibold transition disabled:opacity-50 {{ $whyPanel['my_verdict'] === 'helpful' ? 'border-emerald-300 bg-emerald-100 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-100' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                                {{ __('loops.why_feedback_helpful') }}
                            </button>
                            <button type="button" wire:click="submitWhyFeedback('improve')" wire:loading.attr="disabled" wire:target="submitWhyFeedback"
                                    data-why-feedback-improve data-why-feedback-active="{{ $whyPanel['my_verdict'] === 'improve' ? '1' : '0' }}"
                                    class="rounded-full border px-3 py-1 text-[11px] font-semibold transition disabled:opacity-50 {{ $whyPanel['my_verdict'] === 'improve' ? 'border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-700 dark:bg-amber-900/40 dark:text-amber-100' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-700' }}">
                                {{ __('loops.why_feedback_improve') }}
                            </button>
                        </div>
                    </div>
                    @endif

                    <div class="mt-4 flex justify-end">
                        <button type="button" wire:click="closeWhy" data-why-close
                                class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-semibold text-gray-600 transition hover:bg-gray-50 hover:text-gray-900 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-gray-100">
                            {{ __('loops.why_close') }}
                        </button>
                    </div>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- Etat du composant, jamais un flash de session : le `wire:poll` de cette
         page consommerait le flash avant que l'utilisateur ne le lise. --}}
    @if($capitalizeFlash !== '')
        <div class="px-3 pb-2" data-capitalize-flash>
            <p class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200">
                {{ $capitalizeFlash }}
            </p>
        </div>
    @endif

    {{-- TASK-1684 recette 2 — le depot de fichier dans la Boucle, sur place.

         Fonction GLOBALE plutot que `Alpine.data()` : Alpine evalue `x-data`
         dans la portee globale, et une registration posee apres son demarrage
         arriverait trop tard pour ce composant rendu par Livewire.

         Le contrat multipart est celui de l'ecran Dossiers (`files[]`, en-tetes
         Accept/CSRF/XHR) : meme endpoint, meme validation serveur. --}}
    @once
        <script>
            window.bpDepotFichierBoucle = function (endpoint) {
                return {
                    endpoint: endpoint,
                    envoi: false,
                    async deposer(e) {
                        const fichiers = Array.from(e.target.files || []);
                        // Le champ est remis a zero dans tous les cas : sans cela,
                        // redeposer le MEME fichier n'emet aucun `change`.
                        e.target.value = '';
                        if (!fichiers.length) { return; }

                        this.envoi = true;

                        // TASK-1772 (recette Cyril) — LA MIRE. Le depot passe
                        // par `bpTeleverserFichiers`, qui rapporte la
                        // progression REELLE de l'envoi (`xhr.upload`) ; la
                        // feuille, elle, se referme aussitot, donc la seule
                        // chose que le membre voit est le bandeau du bas. Sans
                        // lui, un envoi de 20 Mo en 4G ne montrait RIEN.
                        const progression = (pourcent, phase) => window.dispatchEvent(
                            new CustomEvent('bp-depot-progression', {
                                detail: {
                                    pourcent: pourcent,
                                    // La PHASE, et pas seulement le chiffre :
                                    // les octets d'abord, le serveur ensuite.
                                    // Sans elle, la mire reste « Ajout en
                                    // cours » pendant tout le traitement.
                                    phase: phase || 'envoi',
                                    nombre: fichiers.length,
                                    // Le nom du PREMIER fichier : la mire en
                                    // montre un, et le compteur dit le reste.
                                    nom: fichiers[0]?.name ?? '',
                                },
                            }),
                        );
                        progression(0, 'envoi');

                        const { ok, raison } = await window.bpTeleverserFichiers(this.endpoint, fichiers, progression);

                        this.envoi = false;
                        window.dispatchEvent(new CustomEvent('bp-depot-fichier', {
                            detail: { ok: ok, nombre: fichiers.length, raison: raison },
                        }));

                        // La Card Dossiers est deja montee et ne voit PAS ce
                        // depot : il part en `fetch` direct, hors du cycle
                        // Livewire. Sans cet avertissement, le membre devait
                        // quitter la Boucle et y revenir pour voir son fichier.
                        if (ok && window.Livewire) {
                            window.Livewire.dispatch('bp-dossier-fichier-depose');
                        }
                    },
                };
            };
        </script>
    @endonce

    {{-- Retour visible du depot : sans lui, le geste reussit en silence et le
         membre ne sait pas si son fichier est parti. --}}
    <div x-data="{ vu: false, ok: false, nombre: 0, raison: '', enCours: false, pourcent: 0 }"
        {{-- TASK-1772 (recette Cyril, 06/11) — « ajouter une mire de
             televersement, sinon on a l'impression que rien ne se passe ».
             La feuille se referme des l'appui : son propre indicateur
             d'activite n'est donc JAMAIS visible. Le seul endroit ou la mire
             peut vivre est ici, au-dessus du composeur. --}}
        x-on:bp-depot-progression.window="enCours = true; vu = true; pourcent = $event.detail.pourcent; nombre = $event.detail.nombre"
        x-on:bp-depot-fichier.window="enCours = false; ok = $event.detail.ok; nombre = $event.detail.nombre; raison = $event.detail.raison || ''; vu = true; setTimeout(() => vu = false, 6000)"
        x-show="vu" x-cloak style="display: none"
        {{-- TASK-1772 — `hidden md:flex` : au telephone, `x-conversation.depot-mire`
             couvre l'ecran et dit la meme chose, en mieux place. Ce bandeau
             vivait a `bottom-24`, dans la zone que le composeur, la barre
             d'onglets et la zone sure se disputent. --}}
        class="pointer-events-none fixed inset-x-0 bottom-24 z-50 hidden justify-center px-4 md:flex">
        <div x-show="enCours" class="w-full max-w-sm rounded-2xl bg-gray-900/90 px-4 py-3 text-white shadow-lg backdrop-blur dark:bg-gray-800/95" role="status" aria-live="polite">
            <div class="flex items-center justify-between gap-3">
                <span class="text-xs font-semibold" x-text="nombre > 1
                    ? @js(__('loops.composer_file_uploading_many')).replace(':count', nombre)
                    : @js(__('dossiers.file_uploading'))"></span>
                <span class="text-xs font-bold tabular-nums" x-text="pourcent + ' %'"></span>
            </div>
            <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/20">
                <div class="h-full rounded-full bg-emerald-400 transition-all duration-200" x-bind:style="'width: ' + pourcent + '%'" aria-hidden="true"></div>
            </div>
        </div>
        <p x-show="! enCours" class="rounded-full px-4 py-2 text-xs font-medium shadow-lg"
            x-bind:class="ok ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'"
            x-text="ok
                ? @js(__('loops.composer_file_uploaded'))
                : (raison || @js(__('loops.composer_file_failed')))"></p>
    </div>
    {{-- TASK-1771 — la barre du mode selection. Teleportee en haut de
         l'ecran, telephone uniquement. Rendue UNE fois par fil. --}}
    <x-conversation.selection-bar />

    {{-- TASK-1910 C1 — « Transferer le message », UNE modale par fil.
         Ouverte par la bulle (`bp-forward-message`, rangee d'actions ou barre
         de selection), sans requete : l'apercu vient de la bulle. La liste des
         Boucles est demandee UNE fois (`forwardTargets`), la selection vit dans
         Alpine, et un seul appel publie (`forwardMessage`, qui revalide tout).
         Aucune valeur serveur dans `x-data` hormis le plafond constant : Livewire
         ne reinitialise pas `x-data` (lecon T1909). --}}
    <div x-data="{
            ouvert: false,
            messageId: null,
            texte: '',
            image: null,
            boucles: null,
            chargement: false,
            choix: [],
            envoi: false,
            resultat: null,
            erreur: null,
            max: {{ \App\Services\Loops\LoopMessageForwarder::MAX_TARGETS }},
            async ouvrir(detail) {
                this.messageId = detail.messageId;
                this.texte = detail.text || '';
                this.image = detail.image || null;
                this.choix = [];
                this.resultat = null;
                this.erreur = null;
                this.envoi = false;
                this.ouvert = true;
                if (this.boucles === null && ! this.chargement) {
                    this.chargement = true;
                    try {
                        this.boucles = await $wire.forwardTargets();
                    } catch (e) {
                        this.erreur = @js(__('loops.forward_failed'));
                    }
                    this.chargement = false;
                }
            },
            coche(id) { return this.choix.includes(id); },
            basculer(id) {
                if (this.coche(id)) { this.choix = this.choix.filter(x => x !== id); return; }
                if (this.choix.length < this.max) { this.choix.push(id); }
            },
            async transferer() {
                if (this.envoi || this.resultat || this.choix.length === 0) return;
                this.envoi = true;
                this.erreur = null;
                try {
                    const r = await $wire.forwardMessage(this.messageId, this.choix);
                    if (r && r.ok) {
                        this.resultat = r.message;
                        setTimeout(() => { if (this.resultat) this.fermer(); }, 1800);
                    } else {
                        this.erreur = (r && r.message) || @js(__('loops.forward_failed'));
                    }
                } catch (e) {
                    this.erreur = @js(__('loops.forward_failed'));
                }
                this.envoi = false;
            },
            fermer() { if (this.envoi) return; this.ouvert = false; this.resultat = null; },
         }"
         x-on:bp-forward-message.window="ouvrir($event.detail)"
         x-on:keydown.escape.window="if (ouvert) fermer()"
         data-marqueur="transfert">
        <template x-teleport="body">
            <div x-show="ouvert" x-cloak x-transition.opacity
                 class="fixed inset-0 z-[70] flex items-end justify-center sm:items-center sm:px-4"
                 role="dialog" aria-modal="true" aria-labelledby="bp-transfert-titre" data-modale-transfert>
                <div class="fixed inset-0 bg-gray-950/50 backdrop-blur-sm" x-on:click="fermer()"></div>
                <div class="relative flex max-h-[85vh] w-full max-w-md flex-col rounded-t-2xl border border-white/70 bg-white shadow-2xl shadow-gray-950/20 dark:border-gray-700 dark:bg-gray-900 sm:rounded-2xl">
                    <div class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                        <h3 id="bp-transfert-titre" class="text-sm font-semibold text-gray-950 dark:text-gray-100">{{ __('loops.forward_title') }}</h3>
                        <button type="button" x-on:click="fermer()" class="inline-flex h-8 w-8 items-center justify-center rounded-full text-gray-400 transition hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200" aria-label="{{ __('loops.forward_cancel') }}">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    {{-- Apercu du message original. --}}
                    <div class="mx-5 mt-4 flex gap-3 rounded-xl border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-800/60" data-transfert-apercu>
                        <template x-if="image">
                            <img x-bind:src="image" alt="" class="h-12 w-12 shrink-0 rounded-lg object-cover">
                        </template>
                        <p class="min-w-0 flex-1 whitespace-pre-line text-sm leading-5 text-gray-700 line-clamp-3 dark:text-gray-200"
                           x-text="texte || @js(__('loops.forward_preview_photo'))"></p>
                    </div>

                    <p class="px-5 pt-4 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('loops.forward_choose') }}</p>

                    <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                        <p x-show="chargement" class="px-2 py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('loops.forward_loading') }}</p>
                        <p x-show="! chargement && boucles !== null && boucles.length === 0" x-cloak class="px-2 py-3 text-sm text-gray-500 dark:text-gray-400">{{ __('loops.forward_empty') }}</p>
                        <ul class="space-y-1" x-show="boucles && boucles.length">
                            <template x-for="b in (boucles || [])" x-bind:key="b.id">
                                <li>
                                    <label class="flex items-center gap-3 rounded-xl px-2 py-2 transition hover:bg-gray-50 dark:hover:bg-gray-800"
                                           x-bind:class="(! coche(b.id) && choix.length >= max) ? 'cursor-not-allowed opacity-50' : 'cursor-pointer'">
                                        <template x-if="b.image">
                                            <img x-bind:src="b.image" alt="" class="h-9 w-9 shrink-0 rounded-lg object-cover">
                                        </template>
                                        <template x-if="! b.image">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-sm font-semibold text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-200" x-text="(b.name || '?').charAt(0).toUpperCase()"></span>
                                        </template>
                                        <span class="min-w-0 flex-1 truncate text-sm font-medium text-gray-900 dark:text-gray-100" x-text="b.name"></span>
                                        <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-800"
                                               x-bind:checked="coche(b.id)"
                                               x-bind:disabled="envoi || resultat || (! coche(b.id) && choix.length >= max)"
                                               x-on:change="basculer(b.id)"
                                               x-bind:data-boucle="b.id">
                                    </label>
                                </li>
                            </template>
                        </ul>
                    </div>

                    <div class="space-y-3 border-t border-gray-100 px-5 py-4 dark:border-gray-800">
                        <p class="text-xs text-gray-500 dark:text-gray-400" data-transfert-compteur
                           x-text="choix.length >= max
                               ? @js(__('loops.forward_max_reached', ['max' => \App\Services\Loops\LoopMessageForwarder::MAX_TARGETS]))
                               : @js(__('loops.forward_counter', ['max' => \App\Services\Loops\LoopMessageForwarder::MAX_TARGETS])).replace(':count', choix.length)"></p>
                        <p x-show="erreur" x-cloak x-text="erreur" role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-800/60 dark:bg-red-900/20 dark:text-red-200"></p>
                        <p x-show="resultat" x-cloak x-text="resultat" role="status" data-transfert-confirmation class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-900/20 dark:text-emerald-200"></p>
                        <div class="flex justify-end gap-2">
                            <button type="button" x-on:click="fermer()" x-bind:disabled="envoi"
                                    class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-600 transition hover:bg-gray-50 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">
                                {{ __('loops.forward_cancel') }}
                            </button>
                            <button type="button" x-on:click="transferer()" data-transfert-envoyer
                                    x-bind:disabled="envoi || resultat || choix.length === 0"
                                    class="rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-indigo-700 disabled:opacity-50">
                                <span x-show="! envoi" x-text="@js(__('loops.forward_submit')).replace(':count', choix.length)"></span>
                                <span x-show="envoi" x-cloak>{{ __('loops.forward_sending') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- TASK-1772 (recette Cyril) — la mire de televersement du telephone.
         Elle n'est liee a aucune surface de depot : elle ecoute les
         evenements que toutes emettent. --}}
    <x-conversation.depot-mire />

    {{-- ==================================================================
         TASK-1772 (recette Cyril, 06/11) — L'APERCU D'ANNUAIRE.

         « Quand on clique sur cet avatar on puisse avoir un pop-up, qui va
         permettre de voir un apercu de sa card d'annuaire. »

         APERCU et non fiche complete : les memes champs que la rangee
         d'annuaire (T1762), bio BORNEE, et un lien vers la vraie fiche. Le
         but est de savoir a qui on parle sans quitter le fil — pas de
         recopier l'annuaire dans la ChatLoop.

         Rendu UNE fois par fil, et seulement quand il est ouvert : le
         composant repasse ici a chaque `wire:poll.3s`, et trente fiches
         latentes dans le DOM couteraient a chaque battement.
         ================================================================== --}}
    {{-- ATTENTION — AUCUN bloc « php … endphp » dans ce gabarit.

         (Pas un seul sigle d'arobase dans ce commentaire : Blade compile les
         directives ECRITES DANS un commentaire. Les nommer en clair ici a
         casse la vue, deux fois.)

         Blade range les blocs bruts AVANT de compiler les directives, avec
         une expression qui ne distingue pas la directive de sa variante
         PARENTHESEE. Or ce gabarit en contient deja une, bien plus haut
         (`whyMemory`). Elle y est inoffensive tant que rien ne la suit qui
         ressemble a une fermeture — mais le premier bloc ajoute en dessous
         lui sert de fin : tout ce qui est entre les deux part en PHP brut, le
         `if` d'ouverture compris.

         Symptome : « syntax error, unexpected end of file, expecting elseif
         or else or endif », a quatre-vingts lignes de la vraie cause. Et
         `view:cache` ne le dit pas — il compile sans executer. C'est un test
         qui REND la vue qui l'a trouve.

         Les liens sont donc calcules dans le composant
         (`LoopChat::apercuMembreLiens()`), ce qui vaut mieux de toute
         facon : la vue n'a plus a deviner l'Organization. --}}
    @php($_apercu = $this->apercuMembre)
    @php($_liens = $this->apercuMembreLiens())
    @if($_apercu && $_liens)
    <div class="fixed inset-0 z-[80] flex items-end justify-center p-0 sm:items-center sm:p-4"
         x-on:keydown.escape.window="$wire.fermerApercuMembre()"
         role="dialog" aria-modal="true" data-member-preview="{{ $_apercu->getKey() }}">
        {{-- Le voile ferme au clic. Un frere du panneau et non son parent :
             un `click.outside` sur le panneau se declencherait aussi sur les
             clics partis d'un element qui dispparait pendant le clic. --}}
        <div class="absolute inset-0 bg-black/50" wire:click="fermerApercuMembre"></div>

        <div class="relative w-full max-w-lg overflow-hidden rounded-t-2xl bg-white shadow-xl sm:rounded-2xl dark:bg-gray-800">
            <div class="flex items-start gap-4 p-5">
                <a href="{{ $_liens['profil'] }}" class="relative shrink-0">
                    <img src="{{ $_apercu->avatar_url }}" alt=""
                         class="h-20 w-20 rounded-2xl object-cover ring-1 ring-gray-200 dark:ring-gray-600">
                    @if(availabilityIsShown() && $_apercu->is_available)
                    <span class="absolute -bottom-1 -right-1 h-4 w-4 rounded-full border-2 border-white bg-green-500 dark:border-gray-800"></span>
                    @endif
                </a>

                <div class="min-w-0 flex-1">
                    <a href="{{ $_liens['profil'] }}"
                       data-member-preview-name
                       class="text-lg font-bold text-gray-900 transition hover:text-[var(--bp-accent)] dark:text-gray-100">{{ $_apercu->publicDisplayName() }}</a>

                    @if(structureIsShown() && filled($_apercu->structure))
                    <p class="mt-0.5 text-sm font-bold text-[var(--bp-accent)]" data-member-preview-structure>{{ $_apercu->structure }}</p>
                    @endif

                    @if($_apercu->public_location)
                    <p class="mt-0.5 text-xs text-gray-400">📍 {{ $_apercu->public_location }}</p>
                    @endif

                    {{-- TASK-1950 correctif 5 — l'e-mail et le telephone que le membre
                         montre (« Confidentialité »), en boutons-icones mailto et tel :
                         le meme composant que l'annuaire et le profil public, donc la
                         meme regle. Rendu ici par Blade, a l'ouverture : quand le membre
                         ne les montre pas, ils ne sont nulle part dans la page, ni dans
                         l'instantane Livewire, qui ne porte que l'identifiant. --}}
                    <x-member-contact :user="$_apercu" variant="icones" class="mt-2 flex flex-wrap items-center gap-2" />

                    @if(filled($_apercu->slogan))
                    <p class="mt-1.5 text-sm font-semibold text-[var(--bp-accent)]">{{ $_apercu->slogan }}</p>
                    @endif
                </div>

                <button type="button" wire:click="fermerApercuMembre"
                        aria-label="{{ __('messages.member_preview_close') }}"
                        class="-mr-1 -mt-1 shrink-0 rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-200">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            @if(filled($_apercu->bio))
            {{-- `line-clamp-5` : c'est un APERCU. L'annuaire, lui, rend la bio
                 ENTIERE — c'etait la demande explicite de T1762 point 17, et
                 elle vaut pour l'annuaire, pas pour une fenetre posee sur un
                 fil de discussion. Le lien dessous mene au texte complet. --}}
            <div class="prose prose-sm dark:prose-invert line-clamp-5 max-w-none border-t border-gray-100 px-5 py-4 text-gray-600 dark:border-gray-700 dark:text-gray-300"
                 data-member-preview-bio>{!! markdown($_apercu->bio, ['renderer' => ['soft_break' => "<br />\n"]]) !!}</div>
            @elseif($_liens['vide'])
            <p class="border-t border-gray-100 px-5 py-4 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">{{ __('messages.member_preview_empty') }}</p>
            @endif

            <div class="flex flex-wrap gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3 dark:border-gray-700 dark:bg-gray-900/40">
                <a href="{{ $_liens['profil'] }}" data-member-preview-profile
                   class="inline-flex items-center gap-1.5 rounded-lg bg-[var(--bp-accent)] px-3 py-2 text-sm font-semibold text-white transition hover:brightness-95">{{ __('messages.member_preview_full') }}</a>
                @if(auth()->id() !== $_apercu->getKey())
                {{-- TASK-1950 correctif 5 — bleu, icone blanche, comme « Écrire un message
                     privé » en tete du profil et le bouton « Écrire » de l'annuaire :
                     demande de Cyril, pour inciter a ecrire en prive. --}}
                <a href="{{ $_liens['ecrire'] }}" data-member-preview-write
                   class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-800">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    {{ __('messages.member_preview_write') }}
                </a>
                @endif
            </div>
        </div>
    </div>
    @endif
</div>
