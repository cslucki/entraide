@php
    $_champ = 'w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500';
    $_label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';
    $_bloc = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-6 space-y-5';
    $_titre = 'text-sm font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide';
    $_facultatif = '<span class="font-normal text-gray-400">('.e(__('admin.users_create_optional')).')</span>';
@endphp
<x-admin-layout title="Créer un utilisateur">
    {{-- TASK-1913 C11 (demande Cyril, 29/11) — un condense de l'inscription et
         de la page Profil. Obligatoires : Organisation, prenom, nom, email, mot
         de passe, points. Le compte nait approuve ET verifie : aucun email ne
         part (ni confirmation d'adresse, ni attente de validation). --}}
    <div class="max-w-2xl">
        <form method="POST" action="{{ route('admin.users.store') }}" enctype="multipart/form-data" class="space-y-6" data-marqueur="creer-utilisateur">
            @csrf

            {{-- TASK-1918 C1 — formulaire ouvert depuis une invitation (creation de comptes en masse). --}}
            @if(! empty($prefill))
                <p class="rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800 dark:border-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-200" data-marqueur="prerempli-invitation">
                    {{ __('admin.users_create_prefilled_from_invitation', ['email' => $prefill['email']]) }}
                </p>
            @endif

            <div class="{{ $_bloc }}">
                <h2 class="{{ $_titre }}">{{ __('admin.users_create_section_organization') }}</h2>
                <div>
                    <label for="organization_id" class="{{ $_label }}">{{ __('admin.users_create_organization') }}</label>
                    <select id="organization_id" name="organization_id" required class="{{ $_champ }}" data-marqueur="organisation-cible">
                        @foreach($organizations as $org)
                            <option value="{{ $org->id }}" @selected(old('organization_id', $defaultOrganizationId) === $org->id)>{{ $org->name }} ({{ $org->slug }})</option>
                        @endforeach
                    </select>
                    @error('organization_id')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="{{ $_bloc }}">
                <h2 class="{{ $_titre }}">Informations du compte</h2>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="first_name" class="{{ $_label }}">{{ __('profile.first_name') }}</label>
                        <input type="text" id="first_name" name="first_name" value="{{ old('first_name', $prefill['first_name'] ?? null) }}" class="{{ $_champ }}" required maxlength="255" autocomplete="off">
                        @error('first_name')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="name" class="{{ $_label }}">{{ __('profile.name') }}</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $prefill['name'] ?? null) }}" class="{{ $_champ }}" required maxlength="255" autocomplete="off">
                        @error('name')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div>
                    <label for="email" class="{{ $_label }}">{{ __('profile.email') }}</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $prefill['email'] ?? null) }}" class="{{ $_champ }}" required maxlength="255" autocomplete="off">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.users_create_email_verified_hint') }}</p>
                    @error('email')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="password" class="{{ $_label }}">Mot de passe</label>
                        <input type="password" id="password" name="password" class="{{ $_champ }}" required minlength="8" autocomplete="new-password">
                        @error('password')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="password_confirmation" class="{{ $_label }}">Confirmer le mot de passe</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" class="{{ $_champ }}" required minlength="8" autocomplete="new-password">
                    </div>
                </div>

                <div>
                    <label for="phone" class="{{ $_label }}">{{ __('admin.users_create_phone') }} {!! $_facultatif !!}</label>
                    <input type="tel" id="phone" name="phone" value="{{ old('phone') }}" class="{{ $_champ }}" maxlength="30" autocomplete="off">
                    @error('phone')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="avatar" class="{{ $_label }}">{{ __('admin.users_create_photo') }} {!! $_facultatif !!}</label>
                    <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" class="block w-full text-sm text-gray-700 dark:text-gray-300" data-marqueur="champ-photo">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('profile.avatar_help') }}</p>
                    @error('avatar')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="city" class="{{ $_label }}">{{ __('profile.city') }} {!! $_facultatif !!}</label>
                        <input type="text" id="city" name="city" value="{{ old('city') }}" class="{{ $_champ }}" maxlength="255">
                        @error('city')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="country_code" class="{{ $_label }}">{{ __('profile.country') }} {!! $_facultatif !!}</label>
                        <select id="country_code" name="country_code" class="{{ $_champ }}">
                            <option value="">—</option>
                            @foreach($countries as $country)
                                <option value="{{ $country->code }}" @selected(old('country_code') === $country->code)>{{ app()->getLocale() === 'en' ? $country->name_en : $country->name_fr }}</option>
                            @endforeach
                        </select>
                        @error('country_code')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="{{ $_bloc }}">
                <h2 class="{{ $_titre }}">{{ __('admin.users_create_section_profile') }}</h2>

                <div>
                    <label for="slogan" class="{{ $_label }}">{{ __('profile.slogan') }} {!! $_facultatif !!}</label>
                    <input type="text" id="slogan" name="slogan" value="{{ old('slogan') }}" class="{{ $_champ }}" maxlength="120" placeholder="{{ __('profile.slogan_help') }}">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('profile.slogan_help') }}</p>
                    @error('slogan')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="bio" class="{{ $_label }}">{{ __('profile.bio') }} {!! $_facultatif !!}</label>
                    <textarea id="bio" name="bio" rows="5" maxlength="3500" class="{{ $_champ }}" placeholder="{{ __('profile.bio_placeholder') }}">{{ old('bio') }}</textarea>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.users_create_bio_hint') }}</p>
                    @error('bio')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="website" class="{{ $_label }}">{{ __('profile.website') }} {!! $_facultatif !!}</label>
                        <input type="url" id="website" name="website" value="{{ old('website') }}" class="{{ $_champ }}" maxlength="255" placeholder="https://">
                        @error('website')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="linkedin_url" class="{{ $_label }}">{{ __('profile.linkedin') }} {!! $_facultatif !!}</label>
                        <input type="url" id="linkedin_url" name="linkedin_url" value="{{ old('linkedin_url') }}" class="{{ $_champ }}" maxlength="255" placeholder="https://www.linkedin.com/in/">
                        @error('linkedin_url')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                {{-- « Autres liens » (ajout Cyril, 29/11) — le MEME bloc que la page
                     Profil (`profile/partials/update-profile-information-form`) : le
                     compteur `_k` tient la cle de chaque ligne, les `name` sont
                     renumerotes par position apres un retrait (jamais deux lignes
                     au meme `name`). --}}
                <div x-data="{
                        liens: @js(array_values(old('profile_links', []))),
                        suivant: {{ count(old('profile_links', [])) }},
                        ajouter() {
                            if (this.liens.length >= {{ \App\Support\ProfileLinks::MAXIMUM }}) return;
                            this.liens.push({ type: '{{ \App\Support\ProfileLinks::clefs()[0] }}', url: '', _k: this.suivant++ });
                        },
                        retirer(i) { this.liens.splice(i, 1); },
                     }"
                     data-profile-links>
                    <div class="flex items-center justify-between">
                        <span class="{{ $_label }}">{{ __('profile.links_heading') }} {!! $_facultatif !!}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400" x-text="liens.length + ' / {{ \App\Support\ProfileLinks::MAXIMUM }}'"></span>
                    </div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('profile.links_help') }}</p>

                    <template x-for="(lien, i) in liens" :key="lien._k ?? i">
                        <div class="mt-2 flex items-start gap-2" data-profile-link-row>
                            <select :name="'profile_links[' + i + '][type]'" x-model="lien.type"
                                    class="w-40 shrink-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm">
                                @foreach(\App\Support\ProfileLinks::types() as $clef => $type)
                                    <option value="{{ $clef }}">{{ __($type['label']) }}</option>
                                @endforeach
                            </select>
                            <input type="url" :name="'profile_links[' + i + '][url]'" x-model="lien.url"
                                   placeholder="https://..." maxlength="255" inputmode="url" data-prefixe-https
                                   class="min-w-0 flex-1 {{ $_champ }}">
                            <button type="button" @click="retirer(i)" data-profile-link-remove
                                    class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-900/30"
                                    aria-label="{{ __('profile.links_remove') }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </template>

                    <button type="button" @click="ajouter()" data-profile-link-add
                            x-show="liens.length < {{ \App\Support\ProfileLinks::MAXIMUM }}"
                            class="mt-3 inline-flex items-center gap-1.5 rounded-lg border border-dashed border-gray-300 px-3 py-1.5 text-sm text-gray-600 transition hover:border-indigo-400 hover:text-indigo-600 dark:border-gray-600 dark:text-gray-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        {{ __('profile.links_add') }}
                    </button>

                    @error('profile_links')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    @foreach($errors->get('profile_links.*.url') as $messages)
                        @foreach($messages as $message)<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@endforeach
                    @endforeach
                </div>

                <div>
                    <label for="slug" class="{{ $_label }}">{{ __('admin.users_create_slug') }} {!! $_facultatif !!}</label>
                    <input type="text" id="slug" name="slug" value="{{ old('slug') }}" class="{{ $_champ }}" maxlength="60" placeholder="prenom-nom" autocomplete="off">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('admin.users_create_slug_hint') }}</p>
                    @error('slug')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div class="space-y-2">
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="show_email" value="1" @checked(old('show_email')) class="mt-0.5 w-4 h-4 text-indigo-600 rounded border-gray-300 focus:ring-indigo-500" data-marqueur="afficher-email">
                        <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('profile.show_email') }}</span>
                    </label>
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox" name="show_phone" value="1" @checked(old('show_phone')) class="mt-0.5 w-4 h-4 text-indigo-600 rounded border-gray-300 focus:ring-indigo-500" data-marqueur="afficher-telephone">
                        <span class="text-sm text-gray-700 dark:text-gray-300">{{ __('profile.show_phone') }}</span>
                    </label>
                </div>
            </div>

            <div class="{{ $_bloc }}">
                <h2 class="{{ $_titre }}">{{ __('admin.users_create_section_admin') }}</h2>

                <div>
                    <label for="points" class="{{ $_label }}">Points de départ</label>
                    <input type="number" id="points" name="points" value="{{ old('points', 100) }}" min="0" class="{{ $_champ }}" required>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Si supérieur à 0, une entrée welcome_bonus sera ajoutée au ledger.</p>
                    @error('points')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="is_admin" value="1" @checked(old('is_admin')) class="w-4 h-4 text-indigo-600 rounded border-gray-300 focus:ring-indigo-500">
                        <span class="text-sm text-gray-700 dark:text-gray-300">Droits administrateur</span>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-between">
                <a href="{{ route('admin.users') }}" class="text-sm text-gray-500 dark:text-gray-400 hover:underline">Annuler</a>
                <button type="submit" class="px-6 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-lg transition" data-marqueur="creer-utilisateur-bouton">Créer l'utilisateur</button>
            </div>
        </form>
    </div>
</x-admin-layout>
