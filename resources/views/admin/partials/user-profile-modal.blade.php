{{-- ================================================================
     TASK-1666 — LA FICHE, EN PARTIEL PARTAGE.

     Elle vivait dans `admin/users.blade.php`, a l'interieur du composant
     Alpine `adminUserDelete()`. Deux ecrans en ont desormais besoin
     (`/admin/users` et `/admin/transactions`), et un appel direct
     `openProfile(...)` ne franchit pas la frontiere d'un composant Alpine.

     Elle est donc sa PROPRE racine `x-data`, pilotee par un evenement
     fenetre. N'importe quel bouton, dans n'importe quel composant, l'ouvre
     sans rien savoir d'elle :

         @click="$dispatch('open-user-profile', { id: '...', name: '...' })"

     Rappel du garde-fou : une directive Alpine sans racine `x-data` sur un
     ancetre est inerte ET silencieuse. Ce partiel porte la sienne.
     ================================================================ --}}
<div x-data="adminUserProfileModal()"
     @open-user-profile.window="openProfile($event.detail.id, $event.detail.name)">

    {{-- ================================================================
         TASK-1640 — FICHE MEMBRE, une seule modal pour toute la page.
         Elle rend des COMPTAGES, jamais le contenu lui-meme : un ecran
         d'administration n'a pas a faire passer les messages ni les prompts IA
         d'une personne sous les yeux de l'admin pour repondre a « que fait-elle
         sur la plateforme ». C'est une decision, pas une limite technique.
         ================================================================ --}}
    <div x-show="profileOpen" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         @keydown.escape.window="profileOpen = false">
        <div class="absolute inset-0 bg-black/50" @click="profileOpen = false"></div>

        <div class="relative bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div class="sticky top-0 bg-white dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700 px-5 sm:px-6 py-4 flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-gray-100 truncate"
                        x-text="'{{ __('admin.users_profile_title') }}'.replace(':name', profileName)"></h3>
                    {{-- TASK-1812 correctif 09 (demande Cyril) — l'email se lisait deja
                         ici, mais en texte simple : un lien `mailto:` l'ouvre d'un clic
                         dans le client de messagerie de l'admin. --}}
                    <a :href="profile?.identite?.email ? ('mailto:' + profile.identite.email) : null"
                       class="text-xs text-gray-500 dark:text-gray-400 truncate hover:underline hover:text-indigo-600 dark:hover:text-indigo-400"
                       x-text="profile?.identite?.email ?? ''"></a>
                    {{-- TASK-1934 C6 (demande Cyril, 04/12) — « Se connecter sous », en haut
                         de la Fiche, comme sur `/admin/users` : meme POST, memes refus.
                         Le lien n'apparait que s'il aboutira ; sinon la raison est dite. --}}
                    {{-- TASK-1936 (demande Cyril, 06/12) — a cote : « Modifier profil » (meme POST,
                         arrivee sur l'edition du profil) et « Voir la fiche » (lien direct). --}}
                    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                        <template x-if="profile?.identite?.connexion_sous?.possible">
                            <form method="POST" :action="'{{ route('admin.users.login-as', ['user' => '__ID__']) }}'.replace('__ID__', profileId)">
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                <button type="submit" data-profile-login-as
                                        class="text-xs font-medium text-amber-600 hover:underline whitespace-nowrap">
                                    {{ __('admin.login_as_action') }}
                                </button>
                            </form>
                        </template>
                        <template x-if="profile?.identite?.connexion_sous?.possible && profile?.liens?.modifier_profil">
                            <form method="POST" :action="'{{ route('admin.users.login-as', ['user' => '__ID__']) }}'.replace('__ID__', profileId)">
                                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                <input type="hidden" name="vers" :value="profile.liens.modifier_profil">
                                <button type="submit" data-profile-edit-as
                                        class="text-xs font-medium text-amber-600 hover:underline whitespace-nowrap">
                                    {{ __('admin.users_profile_edit_as') }}
                                </button>
                            </form>
                        </template>
                        <template x-if="profile?.liens?.fiche">
                            <a :href="profile.liens.fiche" target="_blank" rel="noopener" data-profile-view
                               class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap">
                                {{ __('admin.users_profile_view') }}
                            </a>
                        </template>
                    </div>
                    <template x-if="profile && profile.identite.connexion_sous && ! profile.identite.connexion_sous.possible">
                        <p class="mt-1 text-xs text-gray-400" data-profile-login-as-unavailable x-text="profile.identite.connexion_sous.raison"></p>
                    </template>
                </div>
                <button type="button" @click="profileOpen = false"
                    class="flex-shrink-0 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-sm">
                    {{ __('admin.users_profile_close') }}
                </button>
            </div>

            <div class="px-5 sm:px-6 py-5">
                <template x-if="profileLoading">
                    <p class="text-sm text-gray-500 dark:text-gray-400 py-6">{{ __('admin.users_profile_loading') }}</p>
                </template>

                <template x-if="! profileLoading && profileError">
                    <p class="text-sm text-red-600 py-6">{{ __('admin.users_profile_error') }}</p>
                </template>

                <template x-if="! profileLoading && ! profileError && profile">
                    <div class="space-y-6">
                        {{-- Identite --}}
                        <div>
                            <h4 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-2">{{ __('admin.users_profile_section_identity') }}</h4>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_org') }}</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100 truncate"
                                       x-text="profile.identite.organization ?? '{{ __('admin.users_profile_org_none') }}'"></p>
                                </div>
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_status_label') }}</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100" x-text="profile.identite.statut"></p>
                                </div>
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_points') }}</p>
                                    <p class="text-sm font-semibold tabular-nums text-gray-900 dark:text-gray-100" x-text="profile.identite.points"></p>
                                </div>
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_registered') }}</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100" x-text="profile.identite.inscrit_le"></p>
                                </div>
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_last_login') }}</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100"
                                       x-text="profile.identite.derniere_connexion ?? '{{ __('admin.users_profile_never') }}'"></p>
                                </div>
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_rating') }}</p>
                                    <p class="text-sm font-medium text-gray-900 dark:text-gray-100" x-text="profile.identite.note ?? '—'"></p>
                                </div>
                                {{-- TASK-1812 correctif 09 (demande Cyril) — le telephone
                                     portable, en lien `tel:`. `replace` retire les espaces :
                                     un numero saisi « 06 12 34 56 78 » compose mal tel quel sur
                                     certains telephones. --}}
                                <div class="rounded-lg bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('admin.users_profile_phone') }}</p>
                                    <template x-if="profile.identite.telephone">
                                        <a :href="'tel:' + profile.identite.telephone.replace(/\s+/g, '')"
                                           class="text-sm font-medium text-gray-900 dark:text-gray-100 hover:underline hover:text-indigo-600 dark:hover:text-indigo-400"
                                           x-text="profile.identite.telephone"></a>
                                    </template>
                                    <template x-if="! profile.identite.telephone">
                                        <p class="text-sm font-medium text-gray-900 dark:text-gray-100">—</p>
                                    </template>
                                </div>
                            </div>
                        </div>

                        {{-- Contributions et interactions : meme forme, deux sources. --}}
                        <template x-for="section in [
                            { titre: '{{ __('admin.users_profile_section_contributions') }}', data: profile.contributions },
                            { titre: '{{ __('admin.users_profile_section_interactions') }}', data: profile.interactions }
                        ]" :key="section.titre">
                            <div>
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-2" x-text="section.titre"></h4>
                                <div class="rounded-xl border border-gray-100 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
                                    <template x-for="[libelle, valeur] in Object.entries(section.data)" :key="libelle">
                                        <div class="flex items-center justify-between gap-3 px-3 py-2">
                                            <span class="text-sm text-gray-600 dark:text-gray-300" x-text="libelle"></span>
                                            <div class="flex items-center gap-3">
                                                {{-- TASK-1936 etape 2 (demande Cyril, 06/12) — a 0, aucun lien ;
                                                     au-dessus : « Se connecter sous » vers la page membre, et la
                                                     liste Superadmin filtree quand elle existe. --}}
                                                <span class="w-28 text-right">
                                                <template x-if="valeur > 0 && profile.identite.connexion_sous?.possible && profile.acces?.[libelle]?.membre">
                                                    <form method="POST" :action="'{{ route('admin.users.login-as', ['user' => '__ID__']) }}'.replace('__ID__', profileId)">
                                                        <input type="hidden" name="_token" value="{{ csrf_token() }}">
                                                        <input type="hidden" name="vers" :value="profile.acces[libelle].membre">
                                                        <button type="submit" data-profile-row-login-as
                                                                class="text-xs font-medium text-amber-600 hover:underline whitespace-nowrap">
                                                            {{ __('admin.login_as_action') }}
                                                        </button>
                                                    </form>
                                                </template>
                                                </span>
                                                <span class="w-20 text-right">
                                                <template x-if="valeur > 0 && profile.acces?.[libelle]?.superadmin">
                                                    <a :href="profile.acces[libelle].superadmin" data-profile-row-superadmin
                                                       class="text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline whitespace-nowrap">
                                                        {{ __('admin.users_profile_superadmin') }}
                                                    </a>
                                                </template>
                                                </span>
                                                <span class="w-8 text-right text-sm font-semibold tabular-nums"
                                                      :class="valeur > 0 ? 'text-gray-900 dark:text-gray-100' : 'text-gray-300 dark:text-gray-600'"
                                                      x-text="valeur"></span>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- TASK-1812 correctif 09 (demande Cyril) — les Boucles
                             REJOINTES, PAR LEUR NOM : « Boucles créées » et « Boucles
                             rejointes » (interactions) n'etaient que des COMPTAGES,
                             silencieux sur lesquelles. Meme traitement visuel que les
                             badges de l'annuaire (TASK-1812 correctif 05) : coherence
                             entre les deux ecrans ou cette notion apparait.

                             Absente du DOM quand la liste est vide : une section vide
                             n'apprend rien et prend de la place pour rien. --}}
                        <template x-if="profile.boucles_rejointes && profile.boucles_rejointes.length > 0">
                            <div>
                                <h4 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-2">{{ __('admin.users_profile_section_loops_joined') }}</h4>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="nom in profile.boucles_rejointes" :key="nom">
                                        <span class="px-2 py-0.5 bg-violet-50 dark:bg-violet-900/20 text-violet-700 dark:text-violet-300 rounded text-xs font-medium" x-text="nom"></span>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- IA --}}
                        <div>
                            <h4 class="text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-2">{{ __('admin.users_profile_section_ai') }}</h4>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-3">
                                <div class="rounded-lg border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-900/20 px-3 py-2">
                                    <p class="text-[11px] text-indigo-700 dark:text-indigo-300">{{ __('admin.users_profile_ai_calls') }}</p>
                                    <p class="text-lg font-bold tabular-nums text-indigo-700 dark:text-indigo-300" x-text="profile.ia.appels"></p>
                                </div>
                                <div class="rounded-lg border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-900/20 px-3 py-2">
                                    <p class="text-[11px] text-indigo-700 dark:text-indigo-300">{{ __('admin.users_profile_ai_tokens') }}</p>
                                    <p class="text-lg font-bold tabular-nums text-indigo-700 dark:text-indigo-300"
                                       x-text="new Intl.NumberFormat('{{ app()->getLocale() }}').format(profile.ia.tokens)"></p>
                                </div>
                                <div class="rounded-lg border border-indigo-100 dark:border-indigo-900/50 bg-indigo-50/60 dark:bg-indigo-900/20 px-3 py-2">
                                    <p class="text-[11px] text-indigo-700 dark:text-indigo-300">{{ __('admin.users_profile_ai_cost') }}</p>
                                    <p class="text-lg font-bold tabular-nums text-indigo-700 dark:text-indigo-300" x-text="profile.ia.cout"></p>
                                </div>
                            </div>
                            <div class="rounded-xl border border-gray-100 dark:border-gray-700 divide-y divide-gray-100 dark:divide-gray-700">
                                <template x-for="[libelle, valeur] in [
                                    ['{{ __('admin.users_profile_ai_interactions') }}', profile.ia.interactions],
                                    ['{{ __('admin.users_profile_ai_shell') }}', profile.ia.shell],
                                    ['{{ __('admin.users_profile_ai_feedback') }}', profile.ia.retours]
                                ]" :key="libelle">
                                    <div class="flex items-center justify-between px-3 py-2">
                                        <span class="text-sm text-gray-600 dark:text-gray-300" x-text="libelle"></span>
                                        <span class="text-sm font-semibold tabular-nums"
                                              :class="valeur > 0 ? 'text-gray-900 dark:text-gray-100' : 'text-gray-300 dark:text-gray-600'"
                                              x-text="valeur"></span>
                                    </div>
                                </template>
                                <div class="flex items-center justify-between px-3 py-2">
                                    <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('admin.users_profile_ai_profile_label') }}</span>
                                    <span class="text-xs font-medium px-2 py-0.5 rounded-full"
                                          :class="profile.ia.profil_ia ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400'"
                                          x-text="profile.ia.profil_ia ? '{{ __('admin.users_profile_ai_profile_yes') }}' : '{{ __('admin.users_profile_ai_profile_no') }}'"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function adminUserProfileModal() {
        return {
            profileOpen: false,
            profileLoading: false,
            profileError: false,
            profileName: '',
            profileId: null,
            profile: null,

            async openProfile(id, name) {
                this.profileOpen = true;
                this.profileLoading = true;
                this.profileError = false;
                this.profileName = name;
                this.profileId = id;
                // Remis a null a CHAQUE ouverture : sinon la fiche afficherait un
                // instant les chiffres du membre precedent, ce qui est pire qu'un
                // ecran vide sur un ecran d'administration.
                this.profile = null;

                try {
                    const response = await fetch(
                        '{{ route('admin.users.profile-summary', ['user' => '__ID__']) }}'.replace('__ID__', id),
                        { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }
                    );

                    if (! response.ok) { throw new Error(response.status); }

                    this.profile = await response.json();
                } catch (e) {
                    this.profileError = true;
                } finally {
                    this.profileLoading = false;
                }
            },
        };
    }
</script>
@endpush
