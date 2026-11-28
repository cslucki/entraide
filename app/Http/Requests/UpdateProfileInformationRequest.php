<?php

namespace App\Http\Requests;

use App\Rules\NomDePersonneAcceptable;
use App\Rules\UniqueEmailInOrganization;
use App\Services\UserSlugService;
use App\Support\ProfileLinks;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * TASK-1910 C3 — les regles du formulaire « Modifier mon profil ».
 *
 * Deplacees du controleur (inchangees, sauf ce qui est note) pour servir DEUX
 * moments avec UNE seule redaction :
 *
 * - avant l'envoi : le navigateur les fait verifier par Laravel Precognition
 *   (`HandlePrecognitiveRequests` sur la route). La methode du controleur n'est
 *   alors JAMAIS executee : rien n'est ecrit, et aucune regle n'est recopiee en
 *   JavaScript ;
 * - a l'envoi : la meme validation, qui reste la seule autorite.
 */
class UpdateProfileInformationRequest extends FormRequest
{
    /** Ce que la photo de profil accepte (dit a l'ecran, controle au choix). */
    public const AVATAR_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const AVATAR_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const AVATAR_MAX_KO = 2048;

    /** Les hotes acceptes pour le champ LinkedIn (et leurs sous-domaines : fr., www.). */
    public const LINKEDIN_HOTE = 'linkedin.com';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Normaliser AVANT de juger, plutot que refuser :
     * - l'e-mail en minuscules (la regle `lowercase` refusait « Jean@x.fr ») ;
     * - une adresse web sans schema recoit `https://` (« monsite.fr »).
     * Le navigateur applique la meme correction a la sortie du champ.
     */
    protected function prepareForValidation(): void
    {
        $fusion = [];

        if (is_string($this->input('email'))) {
            $fusion['email'] = mb_strtolower(trim($this->input('email')));
        }

        foreach (['website', 'linkedin_url'] as $champ) {
            if (is_string($this->input($champ))) {
                $fusion[$champ] = self::avecSchema($this->input($champ));
            }
        }

        if (is_array($this->input('profile_links'))) {
            $liens = $this->input('profile_links');

            foreach ($liens as $i => $lien) {
                if (is_array($lien) && is_string($lien['url'] ?? null)) {
                    $liens[$i]['url'] = self::avecSchema($lien['url']);
                }
            }

            $fusion['profile_links'] = $liens;
        }

        $this->merge($fusion);
    }

    /** `monsite.fr` -> `https://monsite.fr` ; une valeur qui a deja un schema est laissee telle quelle. */
    public static function avecSchema(string $valeur): string
    {
        $valeur = trim($valeur);

        if ($valeur === '' || preg_match('~^[a-z][a-z0-9+.\-]*:~i', $valeur) === 1) {
            return $valeur;
        }

        return 'https://'.ltrim($valeur, '/');
    }

    public function rules(): array
    {
        $organization = $this->user()?->organization;

        $rules = [
            // TASK-1872 correctif 01 — OBLIGATOIRE, et ce n'est pas un
            // durcissement : c'est la fin d'une contradiction.
            //
            // `EnsureProfileComplete` refuse DEJA de publier un service ou une
            // demande sans `first_name`, `city`, `country_code` ni `bio`.
            // Cette regle-ci les acceptait vides. Le resultat etait le pire
            // des deux mondes : on enregistrait un profil que le produit
            // jugeait incomplet, puis on refusait l'action SANS dire quel
            // champ manquait — l'ecran ne le marquait pas davantage.
            //
            // Demande de Cyril, 21/11 : « l'idee est de ne pas laisser des
            // membres, sans presentation, faire certaines actions ». Les trois
            // endroits disent donc desormais la meme chose.
            'first_name' => ['required', 'string', 'max:255', new NomDePersonneAcceptable],
            // TASK-1712 — un nom de personne, pas un support publicitaire.
            //
            // `ProfileUpdateRequest` existe mais AUCUN controleur ne l'utilise :
            // c'est ici que la validation du profil se joue reellement. Sans
            // cette regle, il suffirait de s'inscrire proprement puis de se
            // renommer.
            'name' => ['required', 'string', 'max:255', new NomDePersonneAcceptable],
            // TASK-1729 (A4) — unicite dans SON Organization, son propre compte
            // excepte. L'Organization n'est pas un choix ici : elle est celle du
            // compte, et elle est immuable depuis T1726.
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255',
                new UniqueEmailInOrganization($this->user()->organization_id, $this->user()->id)],
            'phone' => ['required', 'string', 'max:30'],
            'show_email' => ['nullable', 'boolean'],
            'show_phone' => ['nullable', 'boolean'],
            // TASK-1910 C3 — formats ANNONCES a l'ecran et controles avant l'envoi.
            'avatar' => ['nullable', 'image', 'mimes:'.implode(',', self::AVATAR_EXTENSIONS), 'max:'.self::AVATAR_MAX_KO],
            // TASK-1788 correctif 02 — l'INTENTION de supprimer sa photo.
            // Le formulaire la pose toujours (0 ou 1) quand une photo existe ;
            // elle est consommee plus bas, puis retiree de `$data` avant le
            // `fill()` — `users` n'a pas de colonne de ce nom.
            'supprimer_avatar' => ['nullable', 'boolean'],
            // TASK-1762 point 17 — le slogan, OBLIGATOIRE et sans condition
            // d'Organization (contrairement a `structure`, `address_line1` ou
            // `preferred_locale` plus bas) : « c'est important que les gens
            // puissent se definir en une phrase ». 120 caracteres : la limite
            // qui fait tenir la phrase sur une carte d'annuaire a 3 colonnes.
            'slogan' => ['required', 'string', 'max:120'],
            // TASK-1762 point 16 — 2000 et non 500 : la presentation est
            // desormais du Markdown, et le BALISAGE est compte dans la limite.
            // « **Auditeur Qualiopi** » coute 24 caracteres pour 18 lisibles,
            // un lien en coute 31 pour 8.
            // TASK-1788 correctif 12 (demande Cyril) — 2000 releve a 3500 :
            // meme raisonnement, la video et les liens inseres depuis la
            // barre d'outils alourdissent encore le balisage compte ici.
            // TASK-1872 correctif 01 — obligatoire, meme motif que
            // `first_name` ci-dessus : `EnsureProfileComplete` l'exige deja.
            /* TASK-1872 correctif 10 — un PLANCHER de 100 caracteres.
               =========================================================
               Chiffre demande par Cyril « selon les bonnes pratiques », et
               choisi sur mesure plutot qu'au jugé. Trois raisons, dans cet
               ordre :

               1. **C'est deja la regle de la maison.** La description d'un
                  service et celle d'une demande emploient le MEME editeur
                  avec `minLength="100"`. Un troisieme seuil pour le meme
                  geste d'ecriture serait une incoherence injustifiable.
               2. **Le cout est mesure.** Sur le jumeau local : 74
                  presentations renseignees, mediane a 307 caracteres, 1er
                  quartile a 114. A 100, quinze d'entre elles (20%) devront
                  etre rallongees — et seulement quand leur auteur touchera
                  son profil. A 150 ce serait 27%, a 200 31%.
               3. **En dessous, le champ ne fait pas son travail.** 50
                  caracteres, c'est « Consultant independant. » Dans un
                  annuaire d'entraide, la presentation est ce qui rend
                  quelqu'un trouvable et abordable.

               Ce qu'un minimum achete, et ce qu'il n'achete pas : un
               plancher contre « . » et « test ». Pas de la qualite — au-dela
               de ~150 il produit du remplissage, et c'est pourquoi on ne
               monte pas plus haut meme si cela « ferait plus serieux ».

               Compte sur le Markdown BRUT, comme le `max:3500` juste a cote
               dont le commentaire d'origine precise que « le BALISAGE est
               compte dans la limite ». Les deux bornes se lisent donc de la
               meme facon. */
            'bio' => ['required', 'string', 'min:100', 'max:3500'],
            'city' => ['required', 'string', 'max:255'],
            'country_code' => ['required', 'string', 'size:2', Rule::exists('countries', 'code')->where('active', true)],
            // TASK-1910 C3 — http(s) seulement (le navigateur, lui, acceptait
            // `htps://`, `javascript:`, des espaces...).
            'website' => ['nullable', 'string', 'max:255', 'url:'.implode(',', ProfileLinks::SCHEMAS)],
            'linkedin_url' => ['nullable', 'string', 'max:255', 'url:'.implode(',', ProfileLinks::SCHEMAS), $this->regleLinkedIn()],
            // TASK-1750 — la liste de liens supplementaires.
            //
            // `url:http,https` et pas `url` seul : ces adresses sortent dans
            // un `href` rendu a des visiteurs, et `url` accepte `javascript:`
            // comme `data:`. La liste BLANCHE est la seule forme qui tienne —
            // interdire au cas par cas laisserait passer le schema suivant.
            //
            // Les lignes VIDES ne sont pas refusees : le formulaire renvoie
            // celles que la personne a ajoutees puis abandonnees, et les
            // refuser transformerait un geste anodin en message d'erreur.
            // Elles sont ecartees plus bas, a l'assainissement.
            'profile_links' => ['nullable', 'array', 'max:'.ProfileLinks::MAXIMUM],
            'profile_links.*.type' => ['nullable', Rule::in(ProfileLinks::clefs())],
            'profile_links.*.url' => ['nullable', 'string', 'max:255', 'url:'.implode(',', ProfileLinks::SCHEMAS)],
            // TASK-1693 bug Z — l'adresse publique. `nullable` : la laisser
            // vide revient a l'adresse technique, ce qui doit rester possible.
            'slug' => ['nullable', 'string', 'max:60', $this->regleSlug()],
        ];

        if ($organization?->membership_enabled) {
            $rules['membership_value'] = ['nullable', 'string', 'max:255'];
        }

        // TASK-1762 point 2 — la structure n'existe que si l'Organization l'a
        // voulu.
        //
        // **C'est ici que la garde tient, pas dans la vue.** Masquer le champ
        // ne garde rien : un `PUT /profile` forge porterait `structure` et il
        // serait enregistre. Une regle absente du tableau fait que la cle
        // n'entre jamais dans `$data`, donc jamais dans le `fill()`.
        //
        // Une chaine simple, et **pas** `NomDePersonneAcceptable` : cette regle
        // (T1712) refuse ce qui ne ressemble pas a un nom de personne, et elle
        // ecarterait « Association Les Amis du Quartier » ou « SCOP Oxalis ».
        // Le champ decrit justement autre chose qu'une personne.
        // L'Organization est passee EXPLICITEMENT : une garde d'ecriture se lie
        // a l'Organization de la personne ecrite, jamais a ce que l'URL raconte.
        if (structureIsShown($organization)) {
            $rules['structure'] = ['nullable', 'string', 'max:255'];
        }

        // TASK-1762 point 15 — l'adresse de facturation n'est recueillie que si
        // l'Organization propose des abonnements.
        //
        // Au SERVEUR, comme la structure : masquer la section ne garde rien,
        // un `PUT` forge ecrirait les trois champs. Une regle absente du
        // tableau fait que la cle n'entre jamais dans `$data`.
        //
        // Elle n'EFFACE pas pour autant ce qui etait deja saisi : la cle est
        // simplement absente du `fill()`. Une Organization qui coupe les
        // abonnements cache les champs, elle ne detruit pas les adresses.
        // TASK-1762 point 16 — la langue principale n'existe que sur un site
        // multilingue. Masquer la section ne garde rien : un `PUT` forge
        // changerait la langue d'un membre sur un site qui n'en a qu'une.
        if ($organization?->multilingual_enabled) {
            $rules['preferred_locale'] = ['nullable', Rule::in(['fr', 'en'])];
        }

        if (billingIsCollected($organization)) {
            $rules['address_line1'] = ['nullable', 'string', 'max:255'];
            $rules['address_line2'] = ['nullable', 'string', 'max:255'];
            $rules['postal_code'] = ['nullable', 'string', 'max:30'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'profile_links.*.url' => __('validation.attributes.profile_link'),
            'profile_links.*.type' => __('validation.attributes.profile_link_type'),
        ];
    }

    /** Un lien LinkedIn pointe vers linkedin.com (ou un sous-domaine : fr., www.). */
    private function regleLinkedIn(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $hote = is_string($value) ? strtolower((string) parse_url($value, PHP_URL_HOST)) : '';

            if ($hote !== self::LINKEDIN_HOTE && ! str_ends_with($hote, '.'.self::LINKEDIN_HOTE)) {
                $fail('validation.custom.linkedin_url.linkedin')->translate();
            }
        };
    }

    /**
     * TASK-1693 bug Z — forme puis disponibilite, deux refus distincts. Ils
     * etaient verifies APRES `validate()` dans le controleur : on ne les
     * decouvrait qu'en envoyant. Meme service, memes messages.
     */
    private function regleSlug(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $slug = is_string($value) ? trim($value) : '';
            $moi = $this->user();

            if ($slug === '' || $moi === null || $slug === $moi->slug) {
                return;
            }

            $slugs = app(UserSlugService::class);

            if (! $slugs->formeValide($slug)) {
                $fail(__('profile.slug_invalid'));

                return;
            }

            if (! $slugs->disponiblePour($moi, $slug)) {
                $fail(__('profile.slug_taken'));
            }
        };
    }
}
