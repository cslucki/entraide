{{-- TASK-1762 point 16 — l'en-tete « Informations du profil / Mettez à jour
     les informations de votre compte et votre adresse e-mail » est retire.

     Il titrait un formulaire qui n'a plus un seul sujet : depuis ce point, la
     page porte DEUX blocs nommes — « Informations de profil » et
     « Présentation » — et un troisieme titre au-dessus d'eux ne faisait que
     repeter le premier. --}}
<section>
    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    {{-- TASK-1871 — le formulaire poste la ou on l'a ouvert.

         L'action partait sur la route NUE. Le meme helper que la redirection
         forcee la resout : scopee quand on est reellement dans `/org/{slug}`,
         nue partout ailleurs — donc les routes globales ne bougent pas.

         Ce que cette ligne ne change PAS, volontairement : la methode PUT, le
         jeton CSRF, les regles de validation, et l'autorite de l'Organization
         du compte, qui reste la seule qui compte (T1689). Le slug dans l'URL
         n'a jamais decide de rien ici.

         A ne pas confondre avec un bug de perte de contexte : en cas d'echec
         de validation, `$request->validate()` leve une `ValidationException`
         et Laravel renvoie vers `url()->previous()` — la page scopee d'ou
         l'on venait. C'est deja le cas aujourd'hui. --}}
    <form method="post" action="{{ organizationScopedUrl('profile.update', 'organization.profile.update') }}" class="space-y-6" enctype="multipart/form-data" data-live-validation data-precognition>
        @csrf
        @method('put')

        {{-- TASK-1871 — ce qui ne va pas, EN HAUT.

             Constat de Cyril : « le formulaire part et se réaffiche, mais on
             est obligé de scroller pour voir où se trouve le message
             d'erreur ». Les messages par champ existaient deja et ne bougent
             pas ; ce qui manquait, c'etait la vue d'ensemble. Ce formulaire
             fait plus de six cents lignes, et « Adresse de votre profil » —
             le champ que Cyril citait — vit tout en bas.

             Les ancres ci-dessous sont une LISTE BLANCHE, pas une derivation :
             chaque entree a ete verifiee contre un `id` reellement pose dans
             ce fichier. `bio` et `profile_links.*` n'y figurent pas et
             n'auront donc pas de lien — l'editeur de `bio` ne pose pas d'`id`,
             et les clefs de `profile_links` portent un indice de ligne absent
             du DOM. Un lien mort serait pire que pas de lien. --}}
        <x-form-error-summary
            :title="__('profile.error_summary_title')"
            :anchors="[
                'first_name' => 'first_name',
                'name' => 'name',
                'email' => 'email',
                'phone' => 'phone',
                'city' => 'city',
                'country_code' => 'country_code',
                'slogan' => 'slogan',
                'website' => 'website',
                'linkedin_url' => 'linkedin_url',
                'slug' => 'slug',
                'avatar' => 'avatar',
                'show_email' => 'show_email',
                'show_phone' => 'show_phone',
            ]"
        />


        {{-- TASK-1762 point 16 — DEUX blocs distincts, demande de Cyril.

             Chacun porte son propre cadre : la separation doit se VOIR, un
             simple titre au milieu d'une colonne continue ne la donne pas.

             Les fonds alternent sur les jetons de THEME de l'Organization
             (jamais une couleur figee) : `--bp-panel` ici, `--bp-surface-soft`
             pour le bloc suivant — memes jetons que `theme-tokens.blade.php`
             emet deja en clair ET en sombre pour chaque theme.

             PAS `--bp-surface` : sur le theme par defaut il est quasi
             identique au fond de page (`--bp-page`), le bloc devenait
             invisible (recette Cyril, capture a l'appui). --}}
        <div class="p-4 sm:p-8 bg-[var(--bp-panel)] shadow sm:rounded-lg" data-profile-block="identite">
        <div class="max-w-xl space-y-6">

            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{{ __('profile.identity_section') }}</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('profile.identity_description') }}</p>
            </div>

        {{-- TASK-1749 — meme zone de depot que la fenetre du profil public.

             Le champ gardait la commande NATIVE (« Choisir un fichier / Aucun
             fichier choisi »), qui ne ressemble a rien d'autre dans ce
             formulaire et se laisse oublier entre « Profil LinkedIn » et la
             case de disponibilite. Il reste ici — on modifie bien sa photo en
             modifiant son profil —, mais il se voit.

             `<label for>` et non un `<div>` au clic simule : le clavier y
             arrive sans qu'on ait a l'ecrire. L'`<input>` est masque
             visuellement (`sr-only`), pas `hidden` — un champ `hidden` ne se
             declenche pas au clavier. --}}
        {{-- TASK-1788 correctif 02 — l'adresse de l'avatar PAR DEFAUT.

             Elle est demandee au modele sur une COPIE dont l'avatar est vide,
             plutot que recopiee ici. `getAvatarUrlAttribute()` est la seule
             autorite sur « a quoi ressemble quelqu'un sans photo » ; en
             reecrire l'URL dans une vue garantirait qu'elles divergent au
             premier changement de couleur ou de service.

             `clone` : le tableau d'attributs d'un modele est copie par valeur,
             l'original n'est donc pas touche. --}}
        <div x-data="{
                 preview: null,
                 survol: false,
                 nom: null,
                 /* TASK-1788 correctif 02 — la suppression est une INTENTION,
                    appliquee a l'enregistrement comme le reste du formulaire.
                    Supprimer au clic aurait efface une photo a qui voulait
                    seulement voir a quoi ressemblerait le profil sans elle, et
                    « Annuler » n'aurait plus rien eu a annuler. */
                 supprimer: false,
                 get source() {
                     if (this.preview) return this.preview;
                     return this.supprimer ? '{{ (clone $user)->setAttribute('avatar', null)->avatar_url }}' : '{{ $user->avatar_url }}';
                 },
                 choisir(fichiers) {
                     const f = fichiers && fichiers[0];
                     /* TASK-1910 C3 — une photo refusee a ete retiree du champ
                        par `x-form-live-validation` (son ecouteur passe avant
                        celui-ci). L'apercu suit le CHAMP : montrer encore une
                        photo qui ne partira pas serait mentir. */
                     if (! f) {
                         this.preview = null;
                         this.nom = null;
                         return;
                     }
                     this.nom = f.name;
                     this.preview = URL.createObjectURL(f);
                     /* Choisir une photo ANNULE la suppression : les deux
                        gestes se contredisent, et c'est le dernier qui parle. */
                     this.supprimer = false;
                 },
                 deposer(e) {
                     this.survol = false;
                     this.$refs.champ.files = e.dataTransfer.files;
                     this.choisir(e.dataTransfer.files);
                 },
                 basculerSuppression() {
                     this.supprimer = ! this.supprimer;
                     if (this.supprimer) {
                         /* On retire aussi l'apercu du fichier choisi : sinon
                            l'ecran montrerait la photo qu'on vient de dire de
                            ne pas garder. */
                         this.preview = null;
                         this.nom = null;
                         this.$refs.champ.value = '';
                     }
                 }
             }">
            <x-input-label for="avatar" :value="__('profile.avatar')" />
            <div class="mt-2 flex items-center gap-4">
                <img :src="source"
                     class="w-14 h-14 flex-shrink-0 rounded-full object-cover border-2 border-gray-200 dark:border-gray-600" alt="">
                <label for="avatar"
                       @dragover.prevent="survol = true"
                       @dragleave.prevent="survol = false"
                       @drop.prevent="deposer($event)"
                       :class="survol
                           ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/20'
                           : 'border-gray-300 dark:border-gray-600 hover:border-indigo-400 hover:bg-gray-50 dark:hover:bg-gray-700/40'"
                       class="flex-1 cursor-pointer rounded-xl border-2 border-dashed px-4 py-3 text-center transition">
                    <span class="block text-sm font-semibold text-indigo-600 dark:text-indigo-400">{{ __('profile.avatar_drop') }}</span>
                    <span class="mt-0.5 block text-xs text-gray-400" x-text="nom ?? '{{ __('profile.avatar_help') }}'"></span>
                </label>
                {{-- TASK-1910 C3 — formats et poids du SERVEUR, controles des le
                     choix par `x-form-live-validation` (`data-max-ko`,
                     `data-mimes`) : une photo refusee ne part plus pour revenir
                     en erreur — et un retour en erreur vidait ce champ. --}}
                <input id="avatar" name="avatar" type="file"
                    accept="{{ implode(',', \App\Http\Requests\UpdateProfileInformationRequest::AVATAR_MIMES) }}"
                    data-max-ko="{{ \App\Http\Requests\UpdateProfileInformationRequest::AVATAR_MAX_KO }}"
                    data-mimes="{{ implode(',', \App\Http\Requests\UpdateProfileInformationRequest::AVATAR_MIMES) }}"
                    data-message-type="{{ __('validation.custom.avatar.mimes') }}"
                    data-message-taille="{{ __('validation.custom.avatar.max') }}"
                    x-ref="champ" @change="choisir($event.target.files)"
                    class="sr-only">
            </div>
            <x-input-error class="mt-2" field="avatar" :messages="$errors->get('avatar')" />

            {{-- TASK-1788 correctif 02 — SUPPRIMER sa photo.

                 On pouvait la remplacer, jamais l'enlever : qui en avait depose
                 une n'avait plus aucun moyen de revenir a ses initiales.

                 Le bouton n'existe que si une photo EST posee : l'offrir a qui
                 n'en a pas poserait un geste sans effet.

                 Pas de `<form>` imbrique — c'est invalide en HTML, et le bloc
                 vit DANS le formulaire de profil. L'intention voyage donc dans
                 un champ cache du formulaire existant, exactement comme les
                 cases `delete_images` du formulaire d'annonce. --}}
            @if($user->avatar)
            <input type="hidden" name="supprimer_avatar" x-bind:value="supprimer ? '1' : '0'">

            <div class="mt-2 flex items-center gap-3">
                <button type="button" @click="basculerSuppression()"
                        data-avatar-remove
                        class="text-xs font-medium underline-offset-2 hover:underline"
                        x-bind:class="supprimer
                            ? 'text-gray-500 dark:text-gray-400'
                            : 'text-red-600 dark:text-red-400'"
                        x-text="supprimer
                            ? @js(__('profile.avatar_remove_cancel'))
                            : @js(__('profile.avatar_remove'))"></button>

                <span x-show="supprimer" x-cloak
                      data-avatar-remove-pending
                      class="text-xs text-gray-500 dark:text-gray-400">{{ __('profile.avatar_remove_pending') }}</span>
            </div>
            @endif
        </div>

            {{-- TASK-1762 point 1 — la structure, AVANT prenom et nom.

                 Place demandee par Cyril. Sur toute la largeur et non dans la
                 grille a deux colonnes : un nom de structure est long la ou un
                 prenom est court, et le mettre en face du prenom l'aurait
                 tronque des le premier « Association ... ». --}}
            @if (structureIsShown($organization))
            <div data-profile-structure-field>
                <x-input-label for="structure" :value="__('profile.structure')" />
                <x-text-input :premium="true" id="structure" name="structure" type="text" class="mt-1 block w-full"
                              :value="old('structure', $user->structure)"
                              maxlength="255" autocomplete="organization" />
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('profile.structure_help') }}</p>
                <x-input-error class="mt-2" field="structure" :messages="$errors->get('structure')" />
            </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    {{-- TASK-1872 correctif 01 — ce champ etait obligatoire
                         SANS le dire. Voir le commentaire de
                         `ProfileController::update()`. --}}
                    <x-input-label for="first_name" :required="true" :value="__('profile.first_name')" />
                    <x-text-input :premium="true" id="first_name" name="first_name" type="text" class="mt-1 block w-full" :value="old('first_name', $user->first_name)" required maxlength="{{ \App\Rules\NomDePersonneAcceptable::LONGUEUR_MAX }}" autocomplete="given-name" />
                    <x-input-error class="mt-2" field="first_name" :messages="$errors->get('first_name')" />
                </div>

                <div>
                    <x-input-label for="name" :required="true" :value="__('profile.name')" />
                    <x-text-input :premium="true" id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required maxlength="{{ \App\Rules\NomDePersonneAcceptable::LONGUEUR_MAX }}" autofocus autocomplete="family-name" />
                    <x-input-error class="mt-2" field="name" :messages="$errors->get('name')" />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <x-input-label for="email" :required="true" :value="__('profile.email')" />
                    <x-text-input :premium="true" id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required maxlength="255" autocomplete="username" />
                    <x-input-error class="mt-2" field="email" :messages="$errors->get('email')" />

                    @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                        <div>
                            <p class="text-sm mt-2 text-gray-800 dark:text-gray-200">
                                {{ __('Your email address is unverified.') }}

                                <button form="send-verification" class="underline text-sm text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-100 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 dark:focus:ring-offset-gray-800">
                                    {{ __('Click here to re-send the verification email.') }}
                                </button>
                            </p>

                            @if (session('status') === 'verification-link-sent')
                                <p class="mt-2 font-medium text-sm text-green-600 dark:text-green-400">
                                    {{ __('A new verification link has been sent to your email address.') }}
                                </p>
                            @endif
                        </div>
                    @endif
                </div>

                <div>
                    <x-input-label for="phone" :required="true" :value="__('profile.phone')" />
                    <x-text-input :premium="true" id="phone" name="phone" type="tel" inputmode="tel" class="mt-1 block w-full" :value="old('phone', $user->phone)" required maxlength="30" placeholder="{{ __('profile.phone_placeholder') }}" autocomplete="tel" />
                    <p class="mt-1 text-xs text-gray-500">{{ __('profile.phone_help') }}</p>
                    <x-input-error class="mt-2" field="phone" :messages="$errors->get('phone')" />
                </div>
            </div>

            {{-- TASK-1762 point 17 (suite) — « Confidentialité » juste en
                 dessous d'email et telephone : demande de Cyril, « c'est bcp
                 plus logique » puisque ce bloc gouverne la visibilite de ces
                 deux champs precis. Vivait auparavant pres du slug, dans le
                 bloc « Présentation ». --}}
            <div class="p-4 bg-gray-50 dark:bg-gray-900/50 rounded-xl space-y-3 border border-gray-200 dark:border-gray-700" data-profile-privacy-section>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{{ __('profile.privacy') }}</h3>

                <div class="flex items-center gap-3">
                    <input id="show_email" name="show_email" type="checkbox" value="1"
                        {{ old('show_email', $user->show_email) ? 'checked' : '' }}
                        class="rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:bg-gray-800">
                    <x-input-label for="show_email" :value="__('profile.show_email')" class="font-normal text-gray-700 dark:text-gray-300" />
                </div>

                <div class="flex items-center gap-3">
                    <input id="show_phone" name="show_phone" type="checkbox" value="1"
                        {{ old('show_phone', $user->show_phone) ? 'checked' : '' }}
                        class="rounded border-gray-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500 dark:focus:ring-indigo-600 dark:bg-gray-800">
                    <x-input-label for="show_phone" :value="__('profile.show_phone')" class="font-normal text-gray-700 dark:text-gray-300" />
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    {{-- TASK-1872 correctif 01 — le champ par lequel Cyril a
                         vu le defaut : obligatoire pour publier, jamais
                         signale, et accepte vide a l'enregistrement. --}}
                    <x-input-label for="city" :required="true" :value="__('profile.city')" />
                    <x-text-input :premium="true" id="city" name="city" type="text" class="mt-1 block w-full" :value="old('city', $user->city)" required maxlength="255" autocomplete="address-level2" />
                    <x-input-error class="mt-2" field="city" :messages="$errors->get('city')" />
                </div>

                <div>
                    {{-- TASK-1872 correctif 01 — `required` sur un `<select>`
                         ne vaut que parce que sa PREMIERE option a une valeur
                         VIDE (le libelle d'invite juste en dessous) : c'est
                         elle qui rend l'etat « rien choisi » detectable. --}}
                    <x-input-label for="country_code" :required="true" :value="__('profile.country')" />
                    <select id="country_code" name="country_code" required class="mt-1 w-full rounded-lg border border-s-[3px] border-s-transparent border-[color:color-mix(in_srgb,var(--bp-muted)_55%,var(--bp-surface))] bg-[color:var(--bp-surface)] px-3 py-2 text-[color:var(--bp-text)] shadow-sm transition-colors duration-150 focus:outline-none focus:border-[color:var(--bp-primary)] focus:border-s-[color:var(--bp-primary)] focus:ring-2 focus:ring-[color:var(--bp-primary)]" autocomplete="country">
                        <option value="">{{ __('profile.country_placeholder') }}</option>
                        @foreach ($countries as $country)
                            <option value="{{ $country->code }}" @selected(old('country_code', $user->country_code) === $country->code)>
                                {{ $country->getLocalizedName() }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-2" field="country_code" :messages="$errors->get('country_code')" />
                </div>
            </div>

            {{-- TASK-1762 point 16 — le champ d'appartenance ne figurait pas
                 dans la liste de Cyril ; il EXISTE et reste donc ici, avec les
                 autres informations d'identite. Toujours conditionne au
                 reglage « Activer le champ d'appartenance ». --}}
            @if ($organization?->membership_enabled)
            <div class="md:w-1/2" data-profile-membership-field>
                <x-input-label for="membership_value" :value="app()->getLocale() === 'en' ? ($organization->membership_label_en ?: __('profile.membership')) : ($organization->membership_label_fr ?: __('profile.membership'))" />
                <x-text-input :premium="true" id="membership_value" name="membership_value" type="text" class="mt-1 block w-full" :value="old('membership_value', $user->membership_value)" maxlength="255" />
                <x-input-error class="mt-2" field="membership_value" :messages="$errors->get('membership_value')" />
            </div>
            @endif

        </div>
        </div>

        {{-- Second bloc : fond "Surface douce" du theme, pour que la
             separation entre les deux blocs se voie sans etre massive. --}}
        <div class="p-4 sm:p-8 bg-[var(--bp-surface-soft)] shadow sm:rounded-lg" data-profile-block="presentation">
        <div class="max-w-xl space-y-6">

            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{{ __('profile.presentation_section') }}</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('profile.presentation_description') }}</p>
            </div>

            {{-- TASK-1762 point 17 — le slogan, AVANT la presentation.

                 Obligatoire (contrairement a tous les champs voisins de ce
                 formulaire) : c'est la garde SERVEUR dans `ProfileController`
                 qui le fait respecter, pas le `required` HTML ci-dessous — un
                 `PUT` force sans slogan est refuse. `maxlength` borne la
                 saisie a la meme valeur que la regle serveur, pour que la
                 phrase tienne sur une carte de l'annuaire (3 colonnes). --}}
            <div>
                {{-- Demande de Cyril : le libelle EST la phrase d'aide, pas
                     « Slogan » — « Ce qui vous définit en une phrase. » --}}
                <x-input-label for="slogan" :required="true" :value="__('profile.slogan_help')" />
                <x-text-input :premium="true" id="slogan" name="slogan" type="text" required class="mt-1 block w-full"
                               :value="old('slogan', $user->slogan)" maxlength="120" required />
                <x-input-error class="mt-2" field="slogan" :messages="$errors->get('slogan')" />
            </div>

            {{-- TASK-1762 point 16 — la presentation passe en editeur riche.

                 `x-markdown-wysiwyg-editor` est le MEME composant que
                 `services/create` : une seconde barre d'outils ecrite a la main
                 aurait diverge de celle-la a la premiere retouche.

                 `tall` et `fullscreen` sont des attributs ADDITIFS du
                 composant — `services/create`, qui ne les passe pas, rend
                 exactement comme avant.

                 **Consequence assumee** : la presentation devient du Markdown.
                 Les trois surfaces qui l'affichent la rendent donc par
                 `markdown()`, sinon les membres liraient `**gras**` en clair.
                 La limite passe de 500 a 2000 caracteres : le balisage est
                 compte dedans. --}}
            <div>
                {{-- TASK-1872 correctif 01 — `required` passe a l'EDITEUR, pas
                     ecrit a la main : la prop existe deja et trois autres
                     ecrans s'en servent (`services/create`, `requests/create`,
                     `services/edit`). Elle le pose sur le `<textarea>` que
                     TipTap masque.

                     Un champ MASQUE et `required` est un piege connu : le
                     navigateur refuse l'envoi sans pouvoir montrer le champ.
                     Deux choses le neutralisent ici, et aucune n'est de trop.
                     `novalidate`, pose par `x-form-live-validation`, retire la
                     bulle native ; et le meme script sait desormais reporter
                     le focus sur la zone d'edition quand le champ fautif n'est
                     pas atteignable. Sans ce second point, « Enregistrer »
                     n'aurait simplement rien fait. --}}
                <x-input-label for="bio" :required="true" :value="__('profile.bio')" />
                <div class="mt-1">
                    {{-- TASK-1872 correctif 10 — `minLength` passe a l'editeur,
                         pas ecrit a la main : la prop existe, et `services/create`
                         comme `requests/create` l'emploient deja avec la MEME
                         valeur. Le navigateur annonce alors precisement ce qui
                         manque (« …au moins 100 caracteres ; vous en avez saisi
                         N »), au `blur`, avant toute soumission. --}}
                    <x-markdown-wysiwyg-editor name="bio" :value="old('bio', $user->bio)"
                                               :placeholder="__('profile.bio_placeholder')"
                                               rows="8" tall fullscreen required
                                               minLength="100"
                                               :invalid="$errors->has('bio')" />
                </div>
                {{-- La contrainte se DIT avant d'etre rencontree. Decouvrir un
                     minimum en se faisant refuser est la facon la plus surement
                     agacante de l'appliquer. --}}
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-profile-bio-hint>{{ __('profile.bio_min_hint', ['min' => 100]) }}</p>
                <x-input-error class="mt-2" field="bio" :messages="$errors->get('bio')" />
            </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <x-input-label for="website" :value="__('profile.website')" />
                <div class="mt-1 flex rounded-md shadow-sm">
                    <span class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-500 text-sm">🌐</span>
                    <x-text-input :premium="true" id="website" name="website" type="url" class="rounded-l-none block w-full"
                        :value="old('website', $user->website)"
                        maxlength="255" inputmode="url" autocomplete="url" data-prefixe-https
                        placeholder="https://monsite.fr" />
                </div>
                <x-input-error class="mt-2" field="website" :messages="$errors->get('website')" />
            </div>

            <div>
                <x-input-label for="linkedin_url" :value="__('profile.linkedin')" />
                <div class="mt-1 flex rounded-md shadow-sm">
                    <span class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-gray-300 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 text-gray-500 text-sm">in</span>
                    <x-text-input :premium="true" id="linkedin_url" name="linkedin_url" type="url" class="rounded-l-none block w-full"
                        :value="old('linkedin_url', $user->linkedin_url)"
                        maxlength="255" inputmode="url" data-prefixe-https
                        placeholder="https://www.linkedin.com/in/votre-profil" />
                </div>
                <x-input-error class="mt-2" field="linkedin_url" :messages="$errors->get('linkedin_url')" />
            </div>
        </div>

        {{-- TASK-1750 — « Autres liens », EN DESSOUS des deux champs ci-dessus.

            Les deux champs du haut restent les liens mis en avant : ce bloc les
            complete, il ne les remplace pas.

            Alpine porte l'ajout et le retrait de lignes. Il EST disponible
            ici — c'est ce qui fait marcher la modale photo de T1749 — a ne pas
            confondre avec `layouts/guest`, qui ne l'embarque pas.

            L'index de chaque ligne vient d'un compteur PROPRE (`suivant`) et
            non de la position dans le tableau : apres un retrait, reutiliser la
            position ferait porter a deux lignes le meme `name`, et la seconde
            ecraserait la premiere a l'envoi.
        --}}
        <div class="mt-6"
             x-data="{
                liens: @js(old('profile_links', $user->liensDeProfil())),
                suivant: {{ count(old('profile_links', $user->liensDeProfil())) }},
                ajouter() {
                    if (this.liens.length >= {{ \App\Support\ProfileLinks::MAXIMUM }}) return;
                    this.liens.push({ type: '{{ \App\Support\ProfileLinks::clefs()[0] }}', url: '', _k: this.suivant++ });
                },
                retirer(i) { this.liens.splice(i, 1); },
             }"
             data-profile-links>
            <div class="flex items-center justify-between">
                <x-input-label :value="__('profile.links_heading')" />
                <span class="text-xs text-gray-500 dark:text-gray-400" x-text="liens.length + ' / {{ \App\Support\ProfileLinks::MAXIMUM }}'"></span>
            </div>

            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('profile.links_help') }}</p>

            <template x-for="(lien, i) in liens" :key="lien._k ?? i">
                <div class="mt-2 flex items-start gap-2" data-profile-link-row>
                    <select :name="'profile_links[' + i + '][type]'" x-model="lien.type"
                            class="w-40 shrink-0 rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm">
                        @foreach(\App\Support\ProfileLinks::types() as $clef => $type)
                            <option value="{{ $clef }}">{{ __($type['label']) }}</option>
                        @endforeach
                    </select>

                    <div class="min-w-0 flex-1">
                        <input type="url" :name="'profile_links[' + i + '][url]'" x-model="lien.url"
                               placeholder="https://..." maxlength="255" inputmode="url" data-prefixe-https
                               class="block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 text-sm aria-[invalid=true]:border-red-500 dark:aria-[invalid=true]:border-red-500" />
                    </div>

                    <button type="button" @click="retirer(i)" data-profile-link-remove
                            class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-gray-400 transition hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-900/30"
                            :aria-label="'{{ __('profile.links_remove') }}'">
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

            <x-input-error class="mt-2" field="profile_links" :messages="$errors->get('profile_links')" />
            @foreach($errors->get('profile_links.*.url') as $messages)
                <x-input-error class="mt-2" :messages="$messages" />
            @endforeach
        </div>

            {{-- TASK-1693 bug Z — l'adresse publique, choisie par la personne.

                 Derivee de « prenom-nom » a l'inscription, modifiable ensuite.
                 La laisser au choix plutot que de l'imposer repond aussi a une
                 question de discretion : qui tient a la sienne prend un
                 pseudonyme, qui veut etre trouve prend son nom. --}}
            <div class="mt-6" data-profile-slug-field>
                {{-- TASK-1762 point 4 bis — l'adresse ACTUELLE, a droite du libelle.

                     Demande de Cyril : « ainsi les gens comprennent plus
                     facilement qu'ils ont interet a personnaliser ». Qui n'a
                     rien choisi lit son identifiant technique en toutes
                     lettres, et l'argument se passe de phrase.

                     `profileRouteKey()` et non `$user->slug` : c'est l'adresse
                     qui SERT aujourd'hui — le slug choisi, ou l'identifiant a
                     defaut. Afficher le slug seul laisserait un « Actuellement :
                     …/profile/ » vide a ceux-la memes qu'il s'agit de
                     convaincre.

                     `break-all` : un UUID fait 36 caracteres et deborderait du
                     telephone. `flex-wrap` le fait passer sous le libelle quand
                     la place manque, au lieu de le serrer. --}}
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    {{-- TASK-1762 point 16 — « Adresse de votre profil sur <Organization> ».
                     Le nom du tenant retire l'ambiguite : cette adresse vaut ICI,
                     pas sur la plateforme entiere. Repli sur l'ancien libelle
                     quand il n'y a pas d'Organization resolue. --}}
                <x-input-label for="slug" :value="$organization ? __('profile.slug_on', ['organization' => $organization->name]) : __('profile.slug')" />
                    <span class="break-all text-xs text-gray-500 dark:text-gray-400" data-profile-slug-current>
                        {{ __('profile.slug_current') }}
                        {{-- L'adresse en « Accent / Loop » (`--bp-accent`), la couleur
                             du theme choisi par l'Organization — #8A2CFF sur Zen.
                             Ecrire `#8A2CFF` en dur aurait fige la couleur d'UN theme
                             sur tous les autres.

                             Seule l'ADRESSE est coloree : « Actuellement : » reste
                             gris, pour que l'oeil tombe sur la valeur et non sur le
                             mot qui l'introduit. --}}
                        <span class="font-mono font-semibold text-[var(--bp-accent)]">{{ __('profile.slug_prefix') }}{{ $user->profileRouteKey() }}</span>
                    </span>
                </div>
                <div class="mt-1 flex items-center gap-1">
                    <span class="shrink-0 text-sm text-gray-400">{{ __('profile.slug_prefix') }}</span>
                    {{-- TASK-1872 correctif 02 — la forme se dit AVANT l'envoi.
                         =========================================================
                         Demande de Cyril, 21/11 : l'alerte sur cette adresse
                         doit paraitre avant la soumission, « c'est aussi
                         valable s'il est mal renseigné (exemple : espace,
                         caractères non autorisés) ».

                         Le champ ne portait que `maxlength="60"`. Un espace,
                         une majuscule, un accent, deux tirets de suite, deux
                         caracteres seulement : tout cela ne se decouvrait
                         qu'au retour du serveur.

                         ⚠️ Les contraintes sont DERIVEES de
                         `UserSlugService` — ses constantes et sa methode
                         `motifHtml()` —, jamais recopiees. C'est le point qui
                         compte : ecrire `3`, `60` et le motif ici aurait cree
                         une seconde verite, et la premiere retouche de la
                         regle les aurait fait diverger en silence.

                         Ce que le navigateur ne peut PAS verifier reste au
                         serveur, qui demeure la seule autorite : la
                         disponibilite de l'adresse, les mots reserves, et le
                         refus d'une forme d'UUID. Le message de forme vient
                         d'ailleurs de la MEME clef que son refus
                         (`profile.slug_invalid`) : une seule formulation.

                         `nullable` cote serveur, donc PAS de `required` ici :
                         laisser ce champ vide conserve l'adresse technique,
                         et cela doit rester possible. --}}
                    <x-text-input :premium="true" id="slug" name="slug" type="text" class="block w-full"
                                  :value="old('slug', $user->slug)"
                                  :minlength="\App\Services\UserSlugService::MIN"
                                  :maxlength="\App\Services\UserSlugService::MAX"
                                  :pattern="\App\Services\UserSlugService::motifHtml()"
                                  :data-message-forme="__('profile.slug_invalid')"
                                  autocomplete="off" />
                </div>
                <x-input-error class="mt-2" field="slug" :messages="$errors->get('slug')" />
                {{-- TASK-1762 point 4 — une seule phrase, avec de VRAIES adresses.

                     Les trois phrases precedentes recitaient la regle de forme
                     (« lettres minuscules, chiffres et tirets, entre 3 et 60
                     caracteres ») et la politique de conservation des anciennes
                     adresses. Cyril : « Dire juste choisissez une adresse qui
                     vous represente, par exemple ... ».

                     La regle de forme n'est pas perdue : elle a rejoint le
                     message d'ERREUR, c'est-a-dire le seul moment ou elle sert.
                     L'afficher en permanence faisait porter a tout le monde le
                     prix d'un cas rare.

                     Les exemples sont construits sur l'adresse REELLE de
                     l'Organization : ecrits en dur, ils auraient menti partout
                     ailleurs que sur `main`. --}}
                @php
                    $_exempleSlugComplet = ($_slugOrg = $organization?->slug) && Route::has('organization.profile.show')
                        ? route('organization.profile.show', ['organization' => $_slugOrg, 'user' => 'ofsh'])
                        : route('profile.show', 'ofsh');
                    $_exempleSlugCourt = ($_slugOrg && Route::has('organization.profile.show'))
                        ? '/org/'.$_slugOrg.'/profile/camille'
                        : '/profile/camille';
                @endphp
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-profile-slug-help>
                    {{ __('profile.slug_help', ['exemple' => $_exempleSlugComplet, 'exemple_court' => $_exempleSlugCourt]) }}
                </p>
            </div>

            {{-- TASK-1762 point 16 — « Langue principale » devient sa propre
                 section, et elle disparait sur un site MONOLINGUE.

                 Cyril : « si c'est décoché, donc le site web n'a qu'une langue,
                 donc logique de ne pas afficher Langue principale ». Proposer
                 un choix qui n'en est pas un est pire que ne rien proposer.

                 La garde vaut aussi au SERVEUR : voir `ProfileController`. --}}
            @if($organization?->multilingual_enabled)
            <div class="space-y-6 border-t border-gray-200 dark:border-gray-700 pt-6" data-profile-locale-section>
                <div>
                    <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{{ __('profile.locale_section') }}</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('profile.locale_description') }}</p>
                </div>

                <div class="md:w-1/2">
                    <x-input-label for="preferred_locale" :value="__('profile.preferred_locale')" />
                    <select id="preferred_locale" name="preferred_locale" class="mt-1 w-full rounded-lg border border-s-[3px] border-s-transparent border-[color:color-mix(in_srgb,var(--bp-muted)_55%,var(--bp-surface))] bg-[color:var(--bp-surface)] px-3 py-2 text-[color:var(--bp-text)] shadow-sm transition-colors duration-150 focus:outline-none focus:border-[color:var(--bp-primary)] focus:border-s-[color:var(--bp-primary)] focus:ring-2 focus:ring-[color:var(--bp-primary)]">
                        <option value="">{{ __('profile.preferred_locale_placeholder') }}</option>
                        <option value="fr" @selected(old('preferred_locale', $user->preferred_locale) === 'fr')>{{ __('profile.locale_fr') }}</option>
                        <option value="en" @selected(old('preferred_locale', $user->preferred_locale) === 'en')>{{ __('profile.locale_en') }}</option>
                    </select>
                    <x-input-error class="mt-2" field="preferred_locale" :messages="$errors->get('preferred_locale')" />
                </div>
            </div>
            @endif

        {{-- TASK-1762 point 15 — la section de facturation n'existe que si
             l'Organization propose des abonnements.

             Cyril : « si on ne propose pas d'abonnement, pas la peine de parler
             de facturation, ça fait peur aux utilisateurs. Puis ainsi on évite
             de recueillir des coordonnées pour rien. »

             La garde vaut aussi au SERVEUR (`ProfileController::update`) :
             masquer trois champs ne garde rien, un `PUT` forge les ecrirait. --}}
        @if(billingIsCollected($organization))
        <div class="space-y-6 border-t border-gray-200 dark:border-gray-700 pt-6" data-profile-billing-section>
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 uppercase tracking-wider">{{ __('profile.private_billing_section') }}</h3>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">{{ __('profile.private_billing_description') }}</p>
            </div>

            <div>
                <x-input-label for="address_line1" :value="__('profile.address_line1')" />
                <x-text-input :premium="true" id="address_line1" name="address_line1" type="text" class="mt-1 block w-full" :value="old('address_line1', $user->address_line1)" maxlength="255" autocomplete="address-line1" />
                <x-input-error class="mt-2" field="address_line1" :messages="$errors->get('address_line1')" />
            </div>

            <div>
                <x-input-label for="address_line2" :value="__('profile.address_line2')" />
                <x-text-input :premium="true" id="address_line2" name="address_line2" type="text" class="mt-1 block w-full" :value="old('address_line2', $user->address_line2)" maxlength="255" autocomplete="address-line2" />
                <x-input-error class="mt-2" field="address_line2" :messages="$errors->get('address_line2')" />
            </div>

            <div>
                <x-input-label for="postal_code" :value="__('profile.postal_code')" />
                <x-text-input :premium="true" id="postal_code" name="postal_code" type="text" class="mt-1 block w-full" :value="old('postal_code', $user->postal_code)" maxlength="30" autocomplete="postal-code" />
                <x-input-error class="mt-2" field="postal_code" :messages="$errors->get('postal_code')" />
            </div>
        </div>
        @endif

        {{-- TASK-1694 bug AE — cinquieme surface, trouvee a l'inventaire : le
             reglage de son propre profil. Le retirer avec la fonctionnalite evite
             de laisser quelqu'un regler une valeur que plus aucun ecran n'affiche.

             Aucun risque de perte de donnee en la masquant, et pour une raison
             qui merite d'etre ecrite : cette case etait DEJA INERTE. Mesure du
             24/10 — `is_available` n'est ni dans les regles de
             `ProfileController::update()`, ni dans son traitement des cases a
             cocher. Elle AFFICHAIT la valeur, l'enregistrement ne la touchait
             jamais. Seule la bascule du menu (`profile.availability`) la change.

             Defaut prexistant, signale a Cyril plutot que corrige ici : une case
             qui ressemble a un reglage et n'enregistre rien est un autre geste
             que celui demande. --}}
        @if(availabilityIsShown())
        <div class="flex items-center gap-3" data-availability-field>
            <input id="is_available" name="is_available" type="checkbox" value="1"
                {{ $user->is_available ? 'checked' : '' }}
                class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
            <x-input-label for="is_available" :value="__('profile.available_label')" />
        </div>
        @endif

        <div class="flex items-center gap-4">
            <x-primary-button>{{ __('profile.save') }}</x-primary-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-sm text-gray-600 dark:text-gray-400"
                >{{ __('profile.saved') }}</p>
            @endif
        </div>
        </div>
        </div>
        {{-- TASK-1871 — le retour au fil de la saisie, DANS le formulaire et
         juste avant sa fermeture : les champs sont deja la, et le script se
         rattache a SON formulaire par `closest()`, sans repli possible vers
         un autre formulaire de la page. --}}
    <x-form-live-validation />
    </form>
</section>
