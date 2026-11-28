<x-admin-layout title="Modifier la boucle">
    <div class="max-w-3xl">
        <a href="{{ route('admin.loops') }}" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">&larr; Retour aux boucles</a>
        <div class="mt-2 mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-xl font-bold text-gray-900 dark:text-gray-100">{{ $boucle->name }}</h1>
            {{-- Le configurateur de composition existait sans aucun lien
                 entrant : cette action est son point d'entrée depuis l'écran
                 où l'on administre déjà la Boucle. Il agit sur CETTE Boucle,
                 jamais sur son type ni sur les autres. Visible seulement si la
                 capacité est réelle (canConfigure + Boucle non archivée) :
                 pas de bouton que le serveur refuserait. --}}
            <div class="flex flex-wrap items-center gap-2">
                {{-- TASK-1679 — acces direct a la Boucle qu'on vient de creer ou
                     qu'on administre. workspaceUrl() et non route('loops.show') :
                     l'admin plateforme regarde des Boucles d'AUTRES Organizations,
                     et la route courte resoudrait la sienne. --}}
                <a href="{{ $boucle->workspaceUrl() }}" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                    {{ __('admin.loop_view_front') }}
                </a>
                @if($canConfigureCards)
                <a href="{{ route('admin.loops.configure', $boucle) }}"
                   class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-300 dark:hover:bg-indigo-900/50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766M11.42 15.17l-4.655 5.653a2.548 2.548 0 1 1-3.586-3.586l6.837-5.63m5.108-.233c.55-.164 1.163-.188 1.743-.14a4.5 4.5 0 0 0 4.486-6.336l-3.276 3.277a3.004 3.004 0 0 1-2.25-2.25l3.276-3.276a4.5 4.5 0 0 0-6.336 4.486c.091 1.076-.071 2.264-.904 2.95l-.102.085"/></svg>
                    {{ __('loops.edit_tools_action') }}
                </a>
                @endif
            </div>
        </div>

        @if(session('success'))
        <div class="mb-6 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-300 px-4 py-3 rounded-lg text-sm">{{ session('success') }}</div>
        @endif
        @if(session('error'))
        <div class="mb-6 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 px-4 py-3 rounded-lg text-sm">{{ session('error') }}</div>
        @endif

        <div class="space-y-6">
            {{-- Informations --}}
            {{-- TASK-1725 (demande Cyril, 29/10) — `enctype` AJOUTE, sans quoi le
                 fichier n'atteint jamais le serveur : `hasFile()` repond faux, la
                 validation passe, et l'ecran annonce un enregistrement reussi
                 pendant que l'image n'a pas bouge. Echec entierement silencieux,
                 deja rencontre sur l'ecran d'Organization de cette meme TASK. --}}
            <form method="POST" action="{{ route('admin.loops.update', $boucle) }}" class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-5" enctype="multipart/form-data">
                @csrf @method('PUT')

                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Informations</h2>

                <div>
                    <span class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Organisation liée</span>
                    <div class="rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-3 py-2 text-sm">
                        @if($boucle->organization)
                            <a href="{{ route('admin.organizations.edit', $boucle->organization) }}" class="font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                {{ $boucle->organization->name }}
                            </a>
                        @else
                            <span class="font-medium text-gray-500 dark:text-gray-400">Organisation inconnue</span>
                        @endif
                        <p class="mt-1 truncate font-mono text-[11px] text-gray-500 dark:text-gray-400">{{ $boucle->organization_id }}</p>
                    </div>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Lecture seule : la réaffectation d'organisation est désactivée pour préserver l'isolation tenant.</p>
                </div>

                <div>
                    <label for="name" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Nom</label>
                    <input type="text" name="name" id="name" value="{{ old('name', $boucle->name) }}" required maxlength="255"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                {{-- TASK-1717 — l'adresse publique de la Boucle, modifiable ici
                     aussi : l'enonce citait explicitement le SuperAdmin comme
                     porte d'entree. Champ OPTIONNEL — vide conserve l'adresse
                     actuelle. --}}
                <div>
                    <label for="slug" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('loops.slug_label') }}</label>
                    <input type="text" name="slug" id="slug" value="{{ old('slug', $boucle->slug) }}" maxlength="80"
                        placeholder="{{ __('loops.slug_placeholder') }}"
                        data-marqueur="champ-slug-boucle-admin"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                    <p class="text-xs text-gray-400 mt-1">{{ __('loops.slug_help') }}</p>
                    @error('slug')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="description" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Description</label>
                    <textarea name="description" id="description" rows="3" maxlength="5000"
                        class="w-full resize-none px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">{{ old('description', $boucle->description) }}</textarea>
                    @error('description')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                @include('loops.partials.pitch-field', ['value' => $boucle->pitch])

                <div>
                    <label for="visibility" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">Visibilité</label>
                    <select name="visibility" id="visibility" required
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                        <option value="private" @selected(old('visibility', $boucle->visibility) === 'private')>Privée — uniquement les membres invités</option>
                        <option value="public" @selected(old('visibility', $boucle->visibility) === 'public')>Publique — tous les membres de l'organisation peuvent rejoindre</option>
                    </select>
                    @error('visibility')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                {{-- TASK-1872 correctif 07 — deleguer la personnalisation des
                     outils, Boucle par Boucle.

                     Le proprietaire passait DEJA `canConfigure()`, mais sous
                     condition d'un reglage d'Organization ferme par defaut et
                     qu'aucun ecran ne permettait d'ouvrir. Cet interrupteur
                     est cette commande, au grain le plus fin.

                     TROIS etats : une case a cocher ne saurait pas distinguer
                     « refuse ici » de « rien decide ici ». Le troisieme —
                     l'heritage — est le defaut, et c'est lui qui garantit
                     qu'aucune Boucle existante ne change de comportement tant
                     que personne n'a choisi.

                     Mêmes libelles que l'ecran d'Organization : deux portes,
                     une seule semantique. --}}
                <div>
                    <label for="owner_may_compose" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_admin_loop_composition') }}</label>
                    <p class="text-xs text-gray-400 mb-1">{{ __('admin.org_admin_loop_composition_hint') }}</p>
                    @php($_delegation = old('owner_may_compose', $boucle->owner_may_compose === null ? '' : (int) $boucle->owner_may_compose))
                    <select name="owner_may_compose" id="owner_may_compose" data-marqueur="champ-composition"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                        <option value="" @selected((string) $_delegation === '')>{{ __('admin.org_admin_loop_composition_inherit') }}</option>
                        <option value="1" @selected((string) $_delegation === '1')>{{ __('admin.org_admin_loop_composition_allow') }}</option>
                        <option value="0" @selected((string) $_delegation === '0')>{{ __('admin.org_admin_loop_composition_deny') }}</option>
                    </select>
                    @error('owner_may_compose')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                {{-- TASK-1725 — inserer, remplacer ou supprimer la couverture.

                     L'apercu passe par `cover_image_thumb_url` (TASK-1873), accesseur du modele :
                     cette vue ne reconstruit aucun chemin de stockage.

                     La case de retrait n'apparait QUE s'il y a une image a
                     retirer. La proposer quand il n'y en a pas est un geste sans
                     effet, donc un piege. --}}
                <div>
                    <span class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.org_admin_loop_cover') }}</span>
                    <p class="text-xs text-gray-400 mb-2">{{ __('admin.org_admin_loop_cover_hint') }}</p>

                    @if($boucle->cover_image_path)
                        <img src="{{ $boucle->cover_image_thumb_url }}" alt=""
                             data-marqueur="apercu-couverture"
                             class="mb-2 h-28 w-full rounded-lg object-cover sm:w-64">
                    @endif

                    <input type="file" name="cover_image" accept="image/png,image/jpeg,image/webp"
                           data-marqueur="champ-couverture"
                           class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100 dark:text-gray-300">
                    @error('cover_image')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror

                    @if($boucle->cover_image_path)
                        <label class="mt-2 flex cursor-pointer items-center gap-2">
                            <input type="hidden" name="remove_cover_image" value="0">
                            <input type="checkbox" name="remove_cover_image" value="1"
                                   data-marqueur="retrait-couverture"
                                   class="rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <span class="text-xs text-gray-600 dark:text-gray-300">{{ __('admin.org_admin_loop_cover_remove') }}</span>
                        </label>
                    @endif
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg transition">
                        Enregistrer
                    </button>
                </div>
            </form>

            {{-- Membres --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Membres ({{ $boucle->members->count() }})</h2>

                {{-- TASK-1693 bug M — les DEMANDES EN ATTENTE, que cette fiche
                     ne montrait pas du tout.

                     Elle affichait les membres et laissait en ajouter, mais
                     taisait les personnes qui en avaient fait la demande : un
                     administrateur venu regler le cas d'un demandeur ne voyait
                     aucune trace de lui, et l'ajoutait « a la main » sans
                     savoir qu'une demande existait. C'est ainsi que la Boucle
                     `ofsh` s'est retrouvee avec des membres actifs portant
                     encore une demande ouverte.

                     Le bloc n'apparait que s'il y a quelque chose a decider :
                     un cadre vide ferait croire a une attente permanente. --}}
                @if($demandesEnAttente->isNotEmpty())
                <div class="rounded-xl border border-amber-300 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-900/20 p-4 space-y-3"
                     data-loop-join-requests="{{ $demandesEnAttente->count() }}">
                    <p class="text-xs font-semibold uppercase tracking-wide text-amber-800 dark:text-amber-300">
                        {{ trans_choice('admin.loop_join_requests_pending', $demandesEnAttente->count(), ['count' => $demandesEnAttente->count()]) }}
                    </p>

                    @foreach($demandesEnAttente as $demande)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white dark:bg-gray-800 px-3 py-2"
                         data-loop-join-request="{{ $demande->id }}">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate">{{ $demande->user?->full_name ?? '—' }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400 truncate">
                                {{ $demande->user?->email }} · {{ $demande->created_at?->diffForHumans() }}
                            </p>
                            @if(filled($demande->message))
                            <p class="mt-1 text-xs italic text-gray-600 dark:text-gray-300">« {{ $demande->message }} »</p>
                            @endif
                        </div>
                        <div class="flex flex-shrink-0 gap-2">
                            <form method="POST" action="{{ route('admin.loops.join-requests.accept', [$boucle, $demande]) }}">
                                @csrf
                                <button type="submit" data-loop-join-request-accept="{{ $demande->id }}"
                                        class="px-3 py-1.5 text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition">
                                    {{ __('admin.loop_join_request_accept') }}
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.loops.join-requests.reject', [$boucle, $demande]) }}">
                                @csrf
                                <button type="submit" data-loop-join-request-reject="{{ $demande->id }}"
                                        class="px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                    {{ __('admin.loop_join_request_reject') }}
                                </button>
                            </form>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Ajouter un membre — TASK-1681 : la liste ne contient plus
                     que les utilisateurs de l'Organization de la Boucle (le
                     controller filtre), chacun affiche avec son identite
                     complete « Prenom NOM — email · Organization ». --}}
                {{-- L'erreur vit HORS du @if : une requete forgee doit rester
                     expliquee meme quand l'Organization n'a aucun utilisateur
                     assignable (le selecteur laisse alors place a l'etat vide). --}}
                @error('user_id')<p class="text-red-500 text-xs">{{ $message }}</p>@enderror
                @if($users->isEmpty())
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-300">
                    <p>{{ __('admin.loop_no_assignable_users') }}</p>
                    {{-- Le workflow canonique existant, jamais un second circuit :
                         les invitations en masse savent deja pre-selectionner
                         l'Organization via la query string. --}}
                    <a href="{{ route('admin.users.bulk-create', ['organization_id' => $boucle->organization_id]) }}"
                       class="mt-1 inline-block font-semibold text-amber-900 underline dark:text-amber-200">
                        {{ __('admin.loop_invite_users_cta') }}
                    </a>
                </div>
                @else
                <form method="POST" action="{{ route('admin.loops.members.add', $boucle) }}" class="flex gap-2 items-end">
                    @csrf
                    <div class="flex-1">
                        <label for="user_id" class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">{{ __('admin.owner_select_label') }}</label>
                        <select name="user_id" id="user_id" required
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500">
                            <option value="">{{ __('admin.owner_select_placeholder') }}</option>
                            @foreach($users as $u)
                            <option value="{{ $u->id }}" @disabled($boucle->members->pluck('user_id')->contains($u->id))>
                                {{ $u->full_name }} — {{ $u->email }} · {{ $u->organization?->name }}
                            </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="add_role" class="block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('loops.governance_add_as') }}</label>
                        <select name="role" id="add_role"
                                class="mt-1 min-h-[44px] rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                            <option value="member">{{ __('loops.members_role_member') }}</option>
                            <option value="facilitator">{{ __('loops.members_role_facilitator') }}</option>
                            <option value="owner">{{ __('loops.members_role_owner') }}</option>
                        </select>
                    </div>
                    <button type="submit"
                        class="min-h-[44px] px-4 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg transition whitespace-nowrap">
                        Ajouter
                    </button>
                </form>
                @endif

                {{-- Gouvernance : propriétaires, Animateurs, membres --}}
                <x-loops.governance-roster
                    :members="$boucle->members->where('status', 'active')"
                    :role-route="fn($m) => route('admin.loops.members.role', [$boucle, $m])"
                    :remove-route="fn($m) => route('admin.loops.members.remove', [$boucle, $m])"
                    :can-manage-owners="true"
                    :can-manage-facilitators="true"
                    :can-remove="true"
                    :creator-id="$boucle->created_by"
                    :current-user-id="auth()->id()"
                    :inline-actions="true"
                    :owner-emails="true"
                    :transfer-route="fn($m) => route('admin.loops.members.transfer-ownership', [$boucle, $m])" />
            </div>

            {{-- Status / Archive / Restore --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-4">
                <h2 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">Statut</h2>

                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium
                        {{ $boucle->isActive() ? 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' : 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300' }}">
                        {{ $boucle->isActive() ? 'Active' : 'Archivée' }}
                    </span>

                    @if($boucle->isActive())
                    <form method="POST" action="{{ route('admin.loops.archive', $boucle) }}"
                          onsubmit="return confirm('Archiver la boucle « {{ addslashes($boucle->name) }} » ?')">
                        @csrf
                        <button type="submit"
                            class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-medium rounded-lg transition">
                            Archiver
                        </button>
                    </form>
                    @else
                    <form method="POST" action="{{ route('admin.loops.restore', $boucle) }}"
                          onsubmit="return confirm('Réactiver la boucle « {{ addslashes($boucle->name) }} » ?')">
                        @csrf
                        <button type="submit"
                            class="px-4 py-2 bg-green-600 hover:bg-green-700 text-white text-sm font-medium rounded-lg transition">
                            Réactiver
                        </button>
                    </form>
                    @endif
                </div>
            </div>

            {{-- Suppression --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-red-200 dark:border-red-900/50 p-6">
                <h2 class="text-sm font-semibold text-red-600 dark:text-red-400 uppercase tracking-wide mb-2">Zone dangereuse</h2>
                @if($boucle->hasContent())
                <p class="text-xs text-amber-600 dark:text-amber-400 mb-3">Cette boucle contient des messages. La suppression est désactivée. Archivez-la plutôt.</p>
                @else
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-3">Supprimer définitivement cette boucle. Action irréversible.</p>
                <form method="POST" action="{{ route('admin.loops.destroy', $boucle) }}"
                      onsubmit="return confirm('Supprimer définitivement la boucle « {{ addslashes($boucle->name) }} » ? Cette action est irréversible.')">
                    @csrf @method('DELETE')
                    <button type="submit"
                        class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg transition">
                        Supprimer la boucle
                    </button>
                </form>
                @endif
            </div>
        </div>
    </div>
</x-admin-layout>
