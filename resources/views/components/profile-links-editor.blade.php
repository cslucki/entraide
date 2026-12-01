@props([
    // Lignes de depart : `old('profile_links', ...)`, liste de {type, url}.
    'liens' => [],
    // « profil » (page Profil du membre) ou « admin » (formulaires SuperAdmin
    // de creation et de modification d'un utilisateur) : seul l'habillage change.
    'variante' => 'profil',
    // Classes du menu et du champ, pour un ecran dont les champs ont un autre
    // habillage (la fiche SuperAdmin de modification). Null = celles de la variante.
    'classeMenu' => null,
    'classeChamp' => null,
])

{{-- TASK-1928 — le bloc « Autres liens », UN seul exemplaire pour les trois
     formulaires (profil du membre, creation et modification SuperAdmin).

     - L'index de chaque ligne vient d'un compteur PROPRE (`suivant`, cle
       `_k`) et non de la position : apres un retrait, reutiliser la position
       ferait porter a deux lignes la meme cle (TASK-1750). Les `name` sont
       renumerotes par position : jamais deux lignes au meme `name`.
     - Decision D4 de Cyril : quand l'adresse d'une ligne est reconnue
       (`ProfileLinks::HOTES`, recue telle quelle, sans liste recopiee ici),
       le menu se cale sur son type, SAUF si le type a ete choisi a la main
       (`typeChoisi`, pose au `change` du menu ou calcule au chargement par
       `ProfileLinks::lignesDeFormulaire()`). Si l'adresse cesse d'etre
       reconnue en cours de frappe (`x.com` -> `x.company.fr`), le type
       d'avant le calage revient (`typeAvant`).
     - La comparaison d'hote suit `ProfileLinks::typeDepuisUrl()` : hote exact
       ou sous-domaine, jamais « contient ».
     - Le prefixe `https://` reste celui de `x-form-live-validation`
       (`data-prefixe-https`) ; il emet `input`, donc repasse par `deviner()`,
       sans effet sur un type choisi a la main.
     - Plus aucune ligne : un champ `profile_links` VIDE part quand meme. Sans
       lui, le formulaire n'envoyait rien, et le serveur — qui ne touche a la
       liste que si le champ est present (`ProfileController`, `updateUser`) —
       gardait le dernier lien : il etait impossible de tout retirer. --}}

@php
    $_admin = $variante === 'admin';
    $_lignes = \App\Support\ProfileLinks::lignesDeFormulaire($liens);
    $_maximum = \App\Support\ProfileLinks::MAXIMUM;
    $_select = $classeMenu ? 'w-40 shrink-0 '.$classeMenu : ($_admin
        ? 'w-40 shrink-0 px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm'
        : 'w-40 shrink-0 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm');
    $_champ = $classeChamp ? 'block '.$classeChamp : ($_admin
        ? 'block w-full px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm focus:ring-2 focus:ring-indigo-500'
        : 'block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm aria-[invalid=true]:border-red-500 dark:aria-[invalid=true]:border-red-500');
@endphp

<div {{ $attributes }}
     x-data="{
        liens: @js($_lignes),
        suivant: {{ count($_lignes) }},
        hotes: @js(\App\Support\ProfileLinks::HOTES),
        ajouter() {
            if (this.liens.length >= {{ $_maximum }}) return;
            this.liens.push({ type: '{{ \App\Support\ProfileLinks::clefs()[0] }}', url: '', _k: this.suivant++, typeChoisi: false, typeAvant: null });
        },
        retirer(i) { this.liens.splice(i, 1); },
        choisir(lien) { lien.typeChoisi = true; lien.typeAvant = null; },
        deviner(lien) {
            if (lien.typeChoisi) return;
            const type = this.typeDepuisUrl(lien.url);
            if (type) {
                if (lien.typeAvant === null) lien.typeAvant = lien.type;
                lien.type = type;
            } else if (lien.typeAvant !== null) {
                lien.type = lien.typeAvant;
                lien.typeAvant = null;
            }
        },
        typeDepuisUrl(url) {
            let valeur = (url || '').trim();
            if (valeur === '') return null;
            if (! /^[a-z][a-z0-9+.\-]*:/i.test(valeur)) valeur = 'https://' + valeur.replace(/^\/+/, '');
            let adresse;
            try { adresse = new URL(valeur); } catch (e) { return null; }
            if (adresse.protocol !== 'http:' && adresse.protocol !== 'https:') return null;
            const hote = adresse.hostname.toLowerCase().replace(/\.$/, '').replace(/^www\./, '');
            for (const domaine in this.hotes) {
                if (hote === domaine || hote.endsWith('.' + domaine)) return this.hotes[domaine];
            }
            return null;
        },
     }"
     data-profile-links>
    <div class="flex items-center justify-between">
        @if (isset($titre))
            {{ $titre }}
        @else
            <x-input-label :value="__('profile.links_heading')" />
        @endif
        <span class="text-xs text-gray-500 dark:text-gray-400" x-text="liens.length + ' / {{ $_maximum }}'"></span>
    </div>

    <p @class(['text-xs text-gray-500 dark:text-gray-400', 'mt-1' => ! $_admin])>{{ __('profile.links_help') }}</p>

    <template x-if="liens.length === 0">
        <input type="hidden" name="profile_links" value="" data-profile-links-vide>
    </template>

    <template x-for="(lien, i) in liens" :key="lien._k ?? i">
        <div class="mt-2 flex items-start gap-2" data-profile-link-row>
            <select :name="'profile_links[' + i + '][type]'" x-model="lien.type" @change="choisir(lien)"
                    class="{{ $_select }}">
                @foreach(\App\Support\ProfileLinks::types() as $clef => $type)
                    <option value="{{ $clef }}">{{ __($type['label']) }}</option>
                @endforeach
            </select>

            <div class="min-w-0 flex-1">
                <input type="url" :name="'profile_links[' + i + '][url]'" x-model="lien.url" @input="deviner(lien)"
                       placeholder="https://..." maxlength="255" inputmode="url" data-prefixe-https
                       class="{{ $_champ }}" />
            </div>

            <button type="button" @click="retirer(i)" data-profile-link-remove
                    class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-900/30"
                    aria-label="{{ __('profile.links_remove') }}">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </template>

    <button type="button" @click="ajouter()" data-profile-link-add
            x-show="liens.length < {{ $_maximum }}"
            class="mt-3 inline-flex items-center gap-1.5 rounded-lg border border-dashed border-gray-300 px-3 py-1.5 text-sm text-gray-600 transition hover:border-indigo-400 hover:text-indigo-600 dark:border-gray-600 dark:text-gray-300">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        {{ __('profile.links_add') }}
    </button>

    @if ($_admin)
        @error('profile_links')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
        @foreach($errors->get('profile_links.*.url') as $messages)
            @foreach($messages as $message)<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@endforeach
        @endforeach
    @else
        <x-input-error class="mt-2" field="profile_links" :messages="$errors->get('profile_links')" />
        @foreach($errors->get('profile_links.*.url') as $messages)
            <x-input-error class="mt-2" :messages="$messages" />
        @endforeach
    @endif
</div>
