<x-admin-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            Création de comptes en masse
        </h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <p class="text-sm text-gray-500 dark:text-gray-400">
                Créer des accès pour plusieurs personnes, envoyer leurs invitations et suivre leur activation.
            </p>

            @if (session('success'))
                <div class="rounded-lg bg-green-50 dark:bg-green-900/30 border border-green-200 dark:border-green-800 p-4 text-sm text-green-800 dark:text-green-300">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 p-4 text-sm text-red-800 dark:text-red-300">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('bulkCreateResult'))
                @php $result = session('bulkCreateResult'); @endphp
                <div class="rounded-lg bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6 space-y-2 text-sm">
                    {{-- TASK-1862 : l'envoi SMTP est deporte, donc "programmée"
                         et non "envoyée" — au moment ou cet ecran s'affiche,
                         on sait seulement que l'email a ete MIS EN FILE. --}}
                    @if ($result['created'] > 0)
                        <p class="text-green-700 dark:text-green-400">{{ $result['created'] }} invitation(s) créée(s), email programmé pour envoi.</p>
                    @endif
                    @if ($result['resent'] > 0)
                        <p class="text-indigo-700 dark:text-indigo-400">{{ $result['resent'] }} invitation(s) relancée(s) (en attente déjà existante), email programmé pour renvoi.</p>
                    @endif
                    @foreach ($result['alreadyMember'] as $email)
                        <p class="text-amber-700 dark:text-amber-400">{{ $email }} — cette personne possède déjà un compte dans cette organisation.</p>
                    @endforeach
                    {{-- TASK-1732 (A6) : remplace la liste « usedElsewhere ».
                         Elle annonçait « cette adresse possède déjà un compte
                         BouclePro associé à une autre organisation » — donc
                         elle renseignait l'administrateur de CETTE Organization
                         sur les comptes des autres (exigence MASTER 3,
                         non-énumération). Ce cas n'existe plus : une adresse
                         déjà employée dans un autre tenant est désormais
                         invitée normalement, et un compte frère se crée au clic.
                         Ce qui reste est une anomalie de plateforme — un compte
                         sans Organization —, annoncée sans en dire la cause. --}}
                    @foreach ($result['notInvitable'] as $email)
                        <p class="text-red-700 dark:text-red-400">{{ $email }} — cette adresse ne peut pas être invitée. Contactez le support.</p>
                    @endforeach
                </div>
            @endif

            <!-- Créer des accès -->
            @php
                // Les Boucles proposables, par Organization — le selecteur se
                // filtre cote client, sans aller-retour serveur.
                $loopOptions = $loopsByOrganization->map(fn ($loops) => $loops
                    ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'private' => $l->visibility === 'private'])
                    ->values());
            @endphp
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg p-6"
                 x-data="{
                    people: [{ first_name: '', last_name: '', email: '' }],
                    addRow() { this.people.push({ first_name: '', last_name: '', email: '' }) },
                    removeRow(i) { if (this.people.length > 1) this.people.splice(i, 1) },
                    loopsByOrg: {{ Js::from($loopOptions) }},
                    organizationId: '{{ old('organization_id', $selectedOrganizationId) }}',
                    loopId: '{{ old('loop_id') }}',
                    get loops() { return this.loopsByOrg[this.organizationId] ?? [] },
                    onOrganizationChange() { this.loopId = '' },
                 }">
                <h3 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-4">
                    Créer des accès
                </h3>

                <form method="POST" action="{{ route('admin.users.bulk-create.invitations.store') }}" class="space-y-6">
                    @csrf

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Organisation</label>
                        <select name="organization_id" required
                                x-model="organizationId" @change="onOrganizationChange()"
                                class="w-full max-w-md rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">— Sélectionner —</option>
                            @foreach ($organizations as $organization)
                                <option value="{{ $organization->id }}" @selected(old('organization_id', $selectedOrganizationId) === $organization->id)>
                                    {{ $organization->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('organization_id')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                            Les organisations en sandbox du Scenario Manager ne sont pas proposées : aucun vrai compte n'y est créé.
                        </p>
                    </div>

                    <div x-show="organizationId" x-cloak>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Boucle cible <span class="text-gray-400 font-normal">(facultatif)</span></label>
                        <select name="loop_id" x-model="loopId"
                                class="w-full max-w-md rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">— Aucune —</option>
                            <template x-for="loop in loops" :key="loop.id">
                                <option :value="loop.id" x-text="loop.name + (loop.private ? ' (privée)' : '')"></option>
                            </template>
                        </select>
                        @error('loop_id')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                            La personne rejoint cette Boucle en acceptant, et y atterrit après avoir choisi son mot de passe.
                            Pour une Boucle privée, l'invitation vaut autorisation d'y entrer.
                        </p>
                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500" x-show="loops.length === 0" x-cloak>
                            Aucune Boucle active dans cette organisation.
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Langue de l'email</label>
                        <select name="locale"
                                class="w-full max-w-xs rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="fr" @selected(old('locale', \App\Models\OrganizationInvitation::DEFAULT_LOCALE) === 'fr')>Français</option>
                            <option value="en" @selected(old('locale') === 'en')>English</option>
                        </select>
                        @error('locale')
                            <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                            S'applique à toutes les personnes de cet envoi.
                        </p>
                    </div>

                    @if ($hostOverrideAllowed)
                        {{-- Le champ n'est rendu qu'en local/testing. Le masquage
                             n'est PAS la garde : le serveur refuse de toute facon
                             un host_override soumis ailleurs. --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                {{ __('organization_invitations.host_label') }}
                                <span class="text-gray-400 font-normal">(facultatif)</span>
                            </label>
                            <input type="text" name="host_override" value="{{ old('host_override') }}"
                                   placeholder="{{ __('organization_invitations.host_placeholder') }}"
                                   class="w-full max-w-md rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                            @error('host_override')
                                <p class="mt-1 text-xs text-red-500">{{ $message }}</p>
                            @enderror
                            <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                {{ __('organization_invitations.host_help') }}
                            </p>
                        </div>
                    @endif

                    <div class="space-y-3">
                        <template x-for="(person, index) in people" :key="index">
                            <div class="grid grid-cols-1 sm:grid-cols-[1fr_1fr_1.5fr_auto] gap-3 items-start">
                                <div>
                                    <input type="text" :name="`people[${index}][first_name]`" x-model="person.first_name"
                                           placeholder="Prénom" required
                                           class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                </div>
                                <div>
                                    <input type="text" :name="`people[${index}][last_name]`" x-model="person.last_name"
                                           placeholder="Nom" required
                                           class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                </div>
                                <div>
                                    <input type="email" :name="`people[${index}][email]`" x-model="person.email"
                                           placeholder="Email" required
                                           class="w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm">
                                </div>
                                <button type="button" @click="removeRow(index)" x-show="people.length > 1"
                                        class="text-gray-400 hover:text-red-600 dark:hover:text-red-400 px-2 py-2" title="Retirer">
                                    ✕
                                </button>
                            </div>
                        </template>

                        <button type="button" @click="addRow()"
                                class="text-sm text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300 font-medium">
                            + Ajouter une personne
                        </button>
                    </div>

                    <div class="flex items-center gap-4 pt-2">
                        <button type="submit"
                                class="px-6 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700 text-sm font-medium">
                            Créer les accès et envoyer les invitations
                        </button>
                        <a href="{{ route('admin.system-email-templates', ['slug' => 'organization_invitation']) }}" class="text-sm text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">
                            {{-- TASK-1681 : « Personnaliser », pas « Gérer » — la
                                 surcharge est facultative, et peut n'exister pas
                                 encore (l'email part alors du modèle par défaut). --}}
                            Personnaliser le modèle d'email
                        </a>
                        <a href="{{ route('admin.email-logs', ['source' => 'organization-invitation']) }}" class="text-sm text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">
                            Voir l'historique des emails
                        </a>
                    </div>
                </form>
            </div>

            <!-- Suivi des invitations -->
            <div class="bg-white dark:bg-gray-800 shadow sm:rounded-lg overflow-hidden">
                <div class="p-6 pb-0 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <h3 class="text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide">
                        Suivi des invitations
                    </h3>
                    <form method="GET" class="flex gap-2">
                        @if ($selectedStatus)
                            <input type="hidden" name="status" value="{{ $selectedStatus }}">
                        @endif
                        <select name="organization_id" onchange="this.form.submit()"
                                class="rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-300 shadow-sm text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Toutes les organisations</option>
                            @foreach ($organizations as $organization)
                                <option value="{{ $organization->id }}" @selected($selectedOrganizationId === $organization->id)>
                                    {{ $organization->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                </div>

                @php
                    $statusTabs = [
                        null => 'Toutes',
                        \App\Models\OrganizationInvitation::STATUS_PENDING => 'En attente',
                        \App\Models\OrganizationInvitation::STATUS_ACCEPTED => 'Activées',
                        \App\Models\OrganizationInvitation::STATUS_EXPIRED => 'Expirées',
                        \App\Models\OrganizationInvitation::STATUS_REVOKED => 'Révoquées',
                    ];
                @endphp
                <div class="px-6 pt-4 flex flex-wrap gap-2">
                    @foreach ($statusTabs as $value => $label)
                        @php
                            $active = $selectedStatus === $value;
                            $count = $statusCounts[$value ?? 'all'] ?? 0;
                        @endphp
                        <a href="{{ route('admin.users.bulk-create', array_filter(['organization_id' => $selectedOrganizationId, 'status' => $value])) }}"
                           class="px-3 py-1.5 rounded-full text-xs font-medium transition
                                  {{ $active
                                        ? 'bg-indigo-600 text-white'
                                        : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-600' }}">
                            {{ $label }} <span class="opacity-70">({{ $count }})</span>
                        </a>
                    @endforeach
                </div>

                <div class="overflow-x-auto mt-4">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                        <thead class="bg-gray-50 dark:bg-gray-900/50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Personne</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Email</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Organisation</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Statut</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Actions</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Envoyée</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Expiration</th>
                                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Activée</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                            @forelse ($invitations as $invitation)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td class="px-3 py-3 text-sm text-gray-700 dark:text-gray-300">
                                        {{ $invitation->recipientFullName() }}
                                    </td>
                                    <td class="min-w-[10rem] px-3 py-3 text-sm text-gray-700 dark:text-gray-300 [overflow-wrap:anywhere]">
                                        {{ $invitation->recipient_email }}
                                        <span class="ml-1 text-xs uppercase text-gray-400 dark:text-gray-500">{{ $invitation->locale }}</span>
                                        @if ($invitation->host_override)
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300"
                                                  title="{{ $invitation->host_override }}">{{ __('organization_invitations.host_badge') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-sm text-gray-500 dark:text-gray-400">
                                        {{ $invitation->organization?->name }}
                                        @if ($invitation->loop)
                                            <span class="block text-xs text-gray-400 dark:text-gray-500">↳ {{ $invitation->loop->name }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        @if ($invitation->isAccepted())
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-300">Activée</span>
                                        @elseif ($invitation->isRevoked())
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">Révoquée</span>
                                        @elseif ($invitation->status === \App\Models\OrganizationInvitation::STATUS_EXPIRED || $invitation->isExpired())
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300">Expirée</span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300">En attente</span>
                                        @endif
                                    </td>
                                    {{-- TASK-1918 C1 (recette Cyril) — Actions juste apres Statut, et liens qui
                                         passent a la ligne entre eux : le tableau tient sans defilement. --}}
                                    <td class="min-w-[11rem] px-3 py-3 text-sm font-medium">
                                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 [&_a]:whitespace-nowrap [&_button]:whitespace-nowrap">
                                        <a href="{{ route('admin.users.bulk-create.invitations.show', $invitation) }}"
                                           class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300">Voir</a>
                                        {{-- Reutilise la route d'emprunt d'identite existante
                                             (admin.users.login-as), inchangee : un seul mecanisme
                                             d'impersonation dans le produit. --}}
                                        @if ($invitation->acceptedBy && ! $invitation->acceptedBy->is_admin && ! $invitation->acceptedBy->banned_at)
                                            <form method="POST" action="{{ route('admin.users.login-as', $invitation->acceptedBy) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">Se connecter sous</button>
                                            </form>
                                        @endif
                                        @if ($invitation->isPending())
                                            <form method="POST" action="{{ route('admin.users.bulk-create.invitations.resend', $invitation) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">Relancer</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.users.bulk-create.invitations.revoke', $invitation) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300">Révoquer</button>
                                            </form>
                                        @endif
                                        {{-- TASK-1918 C1 — creer le compte a la main, formulaire pre-rempli
                                             par l'invitation (prenom, nom, email, organisation). Pas pour
                                             une invitation activee : son compte existe deja. --}}
                                        @unless ($invitation->isAccepted())
                                            <a href="{{ route('admin.users.create', ['invitation' => $invitation->id]) }}" data-invitation-creer-compte
                                               class="text-indigo-600 dark:text-indigo-400 hover:text-indigo-900 dark:hover:text-indigo-300">{{ __('organization_invitations.admin_create_account') }}</a>
                                        @endunless
                                        {{-- TASK-1917 C1 — suppression definitive, quel que soit l'etat. --}}
                                        <form method="POST" action="{{ route('admin.users.bulk-create.invitations.destroy', $invitation) }}" class="inline"
                                              onsubmit="return confirm(@js(__('organization_invitations.admin_delete_confirm')))">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" data-invitation-supprimer class="text-red-600 dark:text-red-400 hover:text-red-900 dark:hover:text-red-300">{{ __('organization_invitations.admin_delete') }}</button>
                                        </form>
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                        {{ $invitation->created_at->format('d/m/Y') }}<span class="block text-xs text-gray-400 dark:text-gray-500">{{ $invitation->created_at->format('H:i') }}</span>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                        @if ($invitation->expires_at){{ $invitation->expires_at->format('d/m/Y') }}<span class="block text-xs text-gray-400 dark:text-gray-500">{{ $invitation->expires_at->format('H:i') }}</span>@else — @endif
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                        @if ($invitation->accepted_at){{ $invitation->accepted_at->format('d/m/Y') }}<span class="block text-xs text-gray-400 dark:text-gray-500">{{ $invitation->accepted_at->format('H:i') }}</span>@else — @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-3 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                        Aucune invitation pour le moment.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="p-6 pt-4">
                    {{ $invitations->links() }}
                </div>
            </div>

        </div>
    </div>
</x-admin-layout>
