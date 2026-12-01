<?php

namespace App\Support;

/**
 * TASK-1750 — le catalogue des types de liens de profil, en UN exemplaire.
 *
 * ## Pourquoi une classe et pas un tableau dans la vue
 *
 * Trois endroits ont besoin de la MEME liste : la validation (quels types sont
 * admis), le formulaire d'edition (le menu deroulant) et le profil public
 * (l'icone et la couleur de chaque pastille). Recopier l'enumeration trois fois
 * garantirait qu'elles divergent — ajouter un type en oubliant la validation
 * donnerait un menu qui propose une valeur que le serveur refuse.
 *
 * ## Les schemas admis, et pourquoi c'est une LISTE BLANCHE
 *
 * Ces URL finissent dans un `href` rendu a des visiteurs. `javascript:` et
 * `data:` y sont des vecteurs d'injection, et `url` de Laravel les ACCEPTE
 * tous les deux. Interdire au cas par cas laisserait passer le suivant
 * (`vbscript:`, `file:`…) : seule une liste blanche de deux schemas tient.
 */
final class ProfileLinks
{
    /** Le plafond : au-dela, la rangee publique cesse d'etre lisible. */
    public const MAXIMUM = 6;

    /** Les SEULS schemas qui peuvent sortir dans un `href`. */
    public const SCHEMAS = ['http', 'https'];

    /**
     * TASK-1928 (cahier, section 4.2) — l'hote d'une URL -> le type qu'elle
     * designe. UNE seule table : `typeDepuisUrl()` la lit cote serveur (outil
     * SuperAdmin), et les formulaires la recoivent telle quelle en JSON
     * (`x-profile-links-editor`), sans liste recopiee en JavaScript.
     *
     * Tout autre hote — linkedin.com compris — ne suggere rien.
     *
     * @var array<string, string>
     */
    public const HOTES = [
        'tiktok.com' => 'tiktok',
        'calendly.com' => 'calendly',
        'linktr.ee' => 'linktree',
        'instagram.com' => 'instagram',
        'x.com' => 'twitter',
        'twitter.com' => 'twitter',
        'facebook.com' => 'facebook',
        'fb.com' => 'facebook',
        'youtube.com' => 'youtube',
        'youtu.be' => 'youtube',
    ];

    /**
     * Les types, dans l'ordre ou Cyril les a nommes.
     *
     * `website` figure dans la liste alors qu'un champ « Site web » existe
     * au-dessus : c'est voulu — le champ du haut reste le site PRINCIPAL, et
     * celui-ci sert un second site.
     *
     * TASK-1762 point 18 — chaque type porte desormais son PROPRE pictogramme
     * (`icone`, le contenu d'un `<svg>`) et `remplie` dit comment le rendre :
     * `true` pour un logo de marque plein (Instagram, X, Facebook — recopies
     * depuis simple-icons.org, memes traces que le site officiel), `false`
     * pour une icone de TRAIT au gabarit Heroicons deja utilise partout
     * ailleurs dans l'application (website, blog, app).
     *
     * `twitter` garde sa CLEF — renommer la clef aurait orphelin les lignes
     * deja enregistrees (`assainir()` les aurait jetees au prochain
     * enregistrement). Seuls le libelle (« X (ex Twitter) », demande de
     * Cyril) et l'icone changent, pour le nouveau logo.
     *
     * `facebook` est un ajout de ma part (Cyril a demande : « vois s'il faut
     * ajouter un autre type de lien ») — tres repandu chez les associations
     * et petites structures, le public meme de la Structure du point 1.
     *
     * TASK-1928 (decisions D1-D2 de Cyril, 01/12) — TikTok, Calendly et
     * Linktree. Ordre du menu : instagram, twitter, facebook, youtube,
     * tiktok, website, blog, app, calendly, linktree ; Instagram reste le
     * defaut (`clefs()[0]`). Les trois sont des logos de marque PLEINS,
     * traces recopies de simple-icons.org (version 16.39.0).
     *
     * @return array<string, array{label: string, couleur: string, icone: string, remplie: bool}>
     */
    public static function types(): array
    {
        return [
            'instagram' => [
                'label' => 'profile.link_type_instagram',
                'couleur' => 'text-pink-600 dark:text-pink-400',
                'remplie' => true,
                'icone' => '<path d="M7.0301.084c-1.2768.0602-2.1487.264-2.911.5634-.7888.3075-1.4575.72-2.1228 1.3877-.6652.6677-1.075 1.3368-1.3802 2.127-.2954.7638-.4956 1.6365-.552 2.914-.0564 1.2775-.0689 1.6882-.0626 4.947.0062 3.2586.0206 3.6671.0825 4.9473.061 1.2765.264 2.1482.5635 2.9107.308.7889.72 1.4573 1.388 2.1228.6679.6655 1.3365 1.0743 2.1285 1.38.7632.295 1.6361.4961 2.9134.552 1.2773.056 1.6884.069 4.9462.0627 3.2578-.0062 3.668-.0207 4.9478-.0814 1.28-.0607 2.147-.2652 2.9098-.5633.7889-.3086 1.4578-.72 2.1228-1.3881.665-.6682 1.0745-1.3378 1.3795-2.1284.2957-.7632.4966-1.636.552-2.9124.056-1.2809.0692-1.6898.063-4.948-.0063-3.2583-.021-3.6668-.0817-4.9465-.0607-1.2797-.264-2.1487-.5633-2.9117-.3084-.7889-.72-1.4568-1.3876-2.1228C21.2982 1.33 20.628.9208 19.8378.6165 19.074.321 18.2017.1197 16.9244.0645 15.6471.0093 15.236-.005 11.977.0014 8.718.0076 8.31.0215 7.0301.0839m.1402 21.6932c-1.17-.0509-1.8053-.2453-2.2287-.408-.5606-.216-.96-.4771-1.3819-.895-.422-.4178-.6811-.8186-.9-1.378-.1644-.4234-.3624-1.058-.4171-2.228-.0595-1.2645-.072-1.6442-.079-4.848-.007-3.2037.0053-3.583.0607-4.848.05-1.169.2456-1.805.408-2.2282.216-.5613.4762-.96.895-1.3816.4188-.4217.8184-.6814 1.3783-.9003.423-.1651 1.0575-.3614 2.227-.4171 1.2655-.06 1.6447-.072 4.848-.079 3.2033-.007 3.5835.005 4.8495.0608 1.169.0508 1.8053.2445 2.228.408.5608.216.96.4754 1.3816.895.4217.4194.6816.8176.9005 1.3787.1653.4217.3617 1.056.4169 2.2263.0602 1.2655.0739 1.645.0796 4.848.0058 3.203-.0055 3.5834-.061 4.848-.051 1.17-.245 1.8055-.408 2.2294-.216.5604-.4763.96-.8954 1.3814-.419.4215-.8181.6811-1.3783.9-.4224.1649-1.0577.3617-2.2262.4174-1.2656.0595-1.6448.072-4.8493.079-3.2045.007-3.5825-.006-4.848-.0608M16.953 5.5864A1.44 1.44 0 1 0 18.39 4.144a1.44 1.44 0 0 0-1.437 1.4424M5.8385 12.012c.0067 3.4032 2.7706 6.1557 6.173 6.1493 3.4026-.0065 6.157-2.7701 6.1506-6.1733-.0065-3.4032-2.771-6.1565-6.174-6.1498-3.403.0067-6.156 2.771-6.1496 6.1738M8 12.0077a4 4 0 1 1 4.008 3.9921A3.9996 3.9996 0 0 1 8 12.0077"/>',
            ],
            'twitter' => [
                'label' => 'profile.link_type_twitter',
                'couleur' => 'text-gray-900 dark:text-gray-100',
                'remplie' => true,
                // Le logo X (2023), pas l'oiseau Twitter : la mue de marque
                // que le libelle annonce desormais, « X (ex Twitter) ».
                'icone' => '<path d="M14.234 10.162 22.977 0h-2.072l-7.591 8.824L7.251 0H.258l9.168 13.343L.258 24H2.33l8.016-9.318L16.749 24h6.993zm-2.837 3.299-.929-1.329L3.076 1.56h3.182l5.965 8.532.929 1.329 7.754 11.09h-3.182z"/>',
            ],
            'facebook' => [
                'label' => 'profile.link_type_facebook',
                'couleur' => 'text-blue-600 dark:text-blue-400',
                'remplie' => true,
                'icone' => '<path d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/>',
            ],
            // TASK-1910 C4 — YouTube (demande Cyril), facultatif comme les autres.
            'youtube' => [
                'label' => 'profile.link_type_youtube',
                'couleur' => 'text-red-600 dark:text-red-500',
                'remplie' => true,
                'icone' => '<path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>',
            ],
            // TASK-1928 (D1) — juste apres YouTube.
            'tiktok' => [
                'label' => 'profile.link_type_tiktok',
                'couleur' => 'text-gray-900 dark:text-gray-100',
                'remplie' => true,
                'icone' => '<path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/>',
            ],
            'website' => [
                'label' => 'profile.link_type_website',
                'couleur' => 'text-indigo-600 dark:text-indigo-400',
                'remplie' => false,
                // Le MEME globe que le champ « Site web » au-dessus.
                'icone' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>',
            ],
            'blog' => [
                'label' => 'profile.link_type_blog',
                'couleur' => 'text-amber-600 dark:text-amber-400',
                'remplie' => false,
                'icone' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/>',
            ],
            'app' => [
                'label' => 'profile.link_type_app',
                'couleur' => 'text-emerald-600 dark:text-emerald-400',
                'remplie' => false,
                'icone' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3"/>',
            ],
            // TASK-1928 (D1) — en fin de menu.
            'calendly' => [
                'label' => 'profile.link_type_calendly',
                'couleur' => 'text-blue-600 dark:text-blue-400',
                'remplie' => true,
                'icone' => '<path d="M19.655 14.262c.281 0 .557.023.828.064 0 .005-.005.01-.005.014-.105.267-.234.534-.381.786l-1.219 2.106c-1.112 1.936-3.177 3.127-5.411 3.127h-2.432c-2.23 0-4.294-1.191-5.412-3.127l-1.218-2.106a6.251 6.251 0 0 1 0-6.252l1.218-2.106C6.736 4.832 8.8 3.641 11.035 3.641h2.432c2.23 0 4.294 1.191 5.411 3.127l1.219 2.106c.147.252.271.519.381.786 0 .004.005.009.005.014-.267.041-.543.064-.828.064-1.816 0-2.501-.607-3.291-1.306-.764-.676-1.711-1.517-3.44-1.517h-1.029c-1.251 0-2.387.455-3.2 1.278-.796.805-1.233 1.904-1.233 3.099v1.411c0 1.196.437 2.295 1.233 3.099.813.823 1.949 1.278 3.2 1.278h1.034c1.729 0 2.676-.841 3.439-1.517.791-.703 1.471-1.306 3.287-1.301Zm.005-3.237c.399 0 .794-.036 1.179-.11-.002-.004-.002-.01-.002-.014-.073-.414-.193-.823-.349-1.218.731-.12 1.407-.396 1.986-.819 0-.004-.005-.013-.005-.018-.331-1.085-.832-2.101-1.489-3.03-.649-.915-1.435-1.719-2.331-2.395-1.867-1.398-4.088-2.138-6.428-2.138-1.448 0-2.855.28-4.175.841-1.273.543-2.423 1.315-3.407 2.299S2.878 6.552 2.341 7.83c-.557 1.324-.842 2.726-.842 4.175 0 1.448.281 2.855.842 4.174.542 1.274 1.314 2.423 2.298 3.407s2.129 1.761 3.407 2.299c1.324.556 2.727.841 4.175.841 2.34 0 4.561-.74 6.428-2.137a10.815 10.815 0 0 0 2.331-2.396c.652-.929 1.158-1.949 1.489-3.03 0-.004.005-.014.005-.018-.579-.423-1.255-.699-1.986-.819.161-.395.276-.804.349-1.218.005-.009.005-.014.005-.023.869.166 1.692.506 2.404 1.035.685.505.552 1.075.446 1.416C22.184 20.437 17.619 24 12.221 24c-6.625 0-12-5.375-12-12s5.37-12 12-12c5.398 0 9.963 3.563 11.471 8.464.106.341.239.915-.446 1.421-.717.529-1.535.873-2.404 1.034.128.716.128 1.45 0 2.166-.387-.074-.782-.11-1.182-.11-4.184 0-3.968 2.823-6.736 2.823h-1.029c-1.899 0-3.15-1.357-3.15-3.095v-1.411c0-1.738 1.251-3.094 3.15-3.094h1.034c2.768 0 2.552 2.823 6.731 2.827Z"/>',
            ],
            'linktree' => [
                'label' => 'profile.link_type_linktree',
                'couleur' => 'text-green-600 dark:text-green-400',
                'remplie' => true,
                'icone' => '<path d="m13.73635 5.85251 4.00467-4.11665 2.3248 2.3808-4.20064 4.00466h5.9085v3.30473h-5.9365l4.22865 4.10766-2.3248 2.3338L12.0005 12.099l-5.74052 5.76852-2.3248-2.3248 4.22864-4.10766h-5.9375V8.12132h5.9085L3.93417 4.11666l2.3248-2.3808 4.00468 4.11665V0h3.4727zm-3.4727 10.30614h3.4727V24h-3.4727z"/>',
            ],
        ];
    }

    /** @return list<string> */
    public static function clefs(): array
    {
        return array_keys(self::types());
    }

    public static function libelle(string $type): string
    {
        return __(self::types()[$type]['label'] ?? 'profile.link_type_website');
    }

    public static function couleur(string $type): string
    {
        return self::types()[$type]['couleur'] ?? self::types()['website']['couleur'];
    }

    /** Le contenu brut d'un `<svg>` — un ou plusieurs `<path>`, sans la balise `<svg>` elle-meme. */
    public static function icone(string $type): string
    {
        return self::types()[$type]['icone'] ?? self::types()['website']['icone'];
    }

    /**
     * `true` : logo de marque plein (`fill="currentColor"`, sans `stroke`).
     * `false` : icone de trait, au gabarit Heroicons du reste de l'application.
     */
    public static function iconeRemplie(string $type): bool
    {
        return self::types()[$type]['remplie'] ?? false;
    }

    /**
     * Le nom d'hote, pour l'affichage de la pastille.
     *
     * `parse_url()` rend `null` sur une URL sans schema — et la pastille
     * afficherait alors l'URL brute. La validation impose deja `http(s)`, mais
     * les lignes ECRITES AVANT une evolution de regle, elles, sont deja en
     * base : le repli sur l'URL complete est la seule reponse sure.
     */
    public static function hote(string $url): string
    {
        $hote = parse_url($url, PHP_URL_HOST);

        return is_string($hote) && $hote !== ''
            ? preg_replace('/^www\./', '', $hote)
            : $url;
    }

    /**
     * TASK-1928 — le type que designe une URL, ou `null` si son hote n'est
     * pas dans `HOTES`.
     *
     * L'hote doit etre EXACTEMENT un domaine de la table, ou l'un de ses
     * sous-domaines (`vm.tiktok.com`) — meme regle que `regleLinkedIn()`.
     * Jamais un « contient » : `faketiktok.com` ou `tiktok.com.evil.fr`
     * recevraient sinon un logo de marque.
     *
     * Une URL sans schema est lue comme le formulaire l'enverra, prefixee de
     * `https://` (`UpdateProfileInformationRequest::avecSchema()`). Un schema
     * hors `SCHEMAS` ne suggere rien.
     */
    public static function typeDepuisUrl(string $url): ?string
    {
        $url = trim($url);

        if ($url === '') {
            return null;
        }

        if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $url) !== 1) {
            $url = 'https://'.ltrim($url, '/');
        }

        $schema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $hote = parse_url($url, PHP_URL_HOST);

        if (! in_array($schema, self::SCHEMAS, true) || ! is_string($hote) || $hote === '') {
            return null;
        }

        $hote = preg_replace('/^www\./', '', rtrim(strtolower($hote), '.'));

        foreach (self::HOTES as $domaine => $type) {
            if ($hote === $domaine || str_ends_with($hote, '.'.$domaine)) {
                return $type;
            }
        }

        return null;
    }

    /**
     * TASK-1928 — les lignes de depart du bloc « Autres liens »
     * (`x-profile-links-editor`), telles qu'Alpine les recoit.
     *
     * `typeChoisi` (decision D4 : un type choisi a la main n'est plus ecrase)
     * est VRAI quand le type enregistre contredit l'adresse reconnue :
     * quelqu'un l'a donc choisi lui-meme, et retoucher l'adresse ne doit pas
     * le remplacer. Le drapeau survit ainsi au rechargement apres une erreur
     * de validation, ou `old()` ne renvoie que le type et l'URL.
     *
     * `typeAvant` sert au formulaire : le type d'avant un calage automatique,
     * remis si l'adresse cesse d'etre reconnue en cours de frappe.
     *
     * @return list<array{type: string, url: string, _k: int, typeChoisi: bool, typeAvant: null}>
     */
    public static function lignesDeFormulaire(mixed $liens): array
    {
        $lignes = [];

        foreach (array_values(is_array($liens) ? $liens : []) as $index => $lien) {
            $type = is_array($lien) && is_string($lien['type'] ?? null) ? $lien['type'] : '';
            $url = is_array($lien) && is_string($lien['url'] ?? null) ? $lien['url'] : '';
            $devine = self::typeDepuisUrl($url);

            $lignes[] = [
                'type' => $type,
                'url' => $url,
                '_k' => $index,
                'typeChoisi' => $devine !== null && $devine !== $type,
                'typeAvant' => null,
            ];
        }

        return $lignes;
    }

    /**
     * Ne garde que les lignes COMPLETES et de type connu.
     *
     * Le formulaire envoie ses lignes telles que l'utilisateur les a laissees :
     * une ligne ajoutee puis abandonnee arrive vide, et une ligne vide
     * enregistree telle quelle produirait une pastille sans texte ni
     * destination sur le profil public.
     *
     * @param  mixed  $brut
     * @return list<array{type: string, url: string}>
     */
    public static function assainir($brut): array
    {
        if (! is_array($brut)) {
            return [];
        }

        $propres = [];

        foreach ($brut as $ligne) {
            if (! is_array($ligne)) {
                continue;
            }

            $type = is_string($ligne['type'] ?? null) ? $ligne['type'] : '';
            $url = is_string($ligne['url'] ?? null) ? trim($ligne['url']) : '';

            if ($url === '' || ! in_array($type, self::clefs(), true)) {
                continue;
            }

            $propres[] = ['type' => $type, 'url' => $url];
        }

        return array_slice($propres, 0, self::MAXIMUM);
    }
}
