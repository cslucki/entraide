<?php

return [
    'default' => 'zen',

    /*
     * TASK-1942 I (decision Cyril, 09/12) — le bloc « publier » du Flux a deux
     * variantes. Les Organizations listees ici (par slug) ont un theme
     * personnalise : leur bloc prend les couleurs de ce theme (`card-*`), en
     * clair comme en sombre. Toutes les autres ont la variante en aplats, aux
     * couleurs fixes. Voir `App\Support\Feed\RaccourcisDuComposeur::variante()`.
     */
    'composeur_teinte' => ['main', 'ofsh', 'launchpals'],

    'themes' => [
        'zen' => [
            'label' => 'Zen',
            'description' => 'Theme principal issu du mockup design system BouclePro : bleu profond, violet Loop, vert progression et surfaces claires.',
            'tokens' => [
                'page' => '#F3FAF4',
                'surface' => '#F3FAF4',
                'surface-soft' => '#DDE3F0',
                'panel' => '#FFFFFF',
                'primary' => '#0B4DFF',
                'primary-deep' => '#1237C9',
                'accent' => '#8A2CFF',
                'progress' => '#7DFF00',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#101010',
                'muted' => '#667085',
                'disabled' => '#9AA3B0',
                'border' => '#DDE3F0',
                'card-loop' => '#0B4DFF',
                'card-exchange' => '#8A2CFF',
                'card-directory' => '#7DFF00',
                'card-news' => '#FFC700',
                'card-welcome' => '#FFFFFF',
            ],
            'dark' => [
                'page' => '#06143A',
                'surface' => '#0A2058',
                'surface-soft' => '#102B72',
                'panel' => '#050F2C',
                'primary' => '#527DFF',
                'primary-deep' => '#0B4DFF',
                'accent' => '#B13DFF',
                'progress' => '#73F000',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#F8FAFC',
                'muted' => '#C7D2FE',
                'disabled' => '#9AA3B0',
                'border' => '#24427F',
                'card-loop' => '#527DFF',
                'card-exchange' => '#B13DFF',
                'card-directory' => '#73F000',
                'card-news' => '#FFC700',
                'card-welcome' => '#050F2C',
            ],
        ],

        'sable' => [
            'label' => 'Sable',
            'description' => 'Theme alternatif chaleureux, sobre et mineral.',
            'tokens' => [
                'page' => '#EFEAE2',
                'surface' => '#FFFAF0',
                'surface-soft' => '#F5EFE3',
                'panel' => '#FFFFFF',
                'primary' => '#047857',
                'primary-deep' => '#065F46',
                'accent' => '#C084FC',
                'progress' => '#10B981',
                'validation' => '#F59E0B',
                'info' => '#DBEAFE',
                'warning' => '#FED7AA',
                'text' => '#292524',
                'muted' => '#78716C',
                'disabled' => '#A8A29E',
                'border' => '#E7E0D3',
                'card-loop' => '#047857',
                'card-exchange' => '#C084FC',
                'card-directory' => '#10B981',
                'card-news' => '#F59E0B',
                'card-welcome' => '#FFFFFF',
            ],
            'dark' => [
                'page' => '#0F172A',
                'surface' => '#111827',
                'surface-soft' => '#1F2937',
                'panel' => '#020617',
                'primary' => '#34D399',
                'primary-deep' => '#059669',
                'accent' => '#A78BFA',
                'progress' => '#4ADE80',
                'validation' => '#FBBF24',
                'info' => '#1E3A5F',
                'warning' => '#92400E',
                'text' => '#F8FAFC',
                'muted' => '#CBD5E1',
                'disabled' => '#64748B',
                'border' => '#334155',
                'card-loop' => '#34D399',
                'card-exchange' => '#A78BFA',
                'card-directory' => '#4ADE80',
                'card-news' => '#FBBF24',
                'card-welcome' => '#020617',
            ],
        ],

        'sea' => [
            'label' => 'Sea',
            'description' => 'Design system bleu BouclePro : energie, progression et validation visibles.',
            'tokens' => [
                'page' => '#E8EDF5',
                'surface' => '#F3FAF4',
                'surface-soft' => '#E6ECF7',
                'panel' => '#FFFFFF',
                'primary' => '#0B4DFF',
                'primary-deep' => '#1237C9',
                'accent' => '#8A2CFF',
                'progress' => '#7DFF00',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#101010',
                'muted' => '#667085',
                'disabled' => '#9AA3B0',
                'border' => '#DDE3F0',
                'card-loop' => '#0B4DFF',
                'card-exchange' => '#8A2CFF',
                'card-directory' => '#7DFF00',
                'card-news' => '#FFC700',
                'card-welcome' => '#FFFFFF',
            ],
            'dark' => [
                'page' => '#06143A',
                'surface' => '#0A2058',
                'surface-soft' => '#102B72',
                'panel' => '#050F2C',
                'primary' => '#527DFF',
                'primary-deep' => '#0B4DFF',
                'accent' => '#B13DFF',
                'progress' => '#73F000',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#F8FAFC',
                'muted' => '#C7D2FE',
                'disabled' => '#9AA3B0',
                'border' => '#24427F',
                'card-loop' => '#527DFF',
                'card-exchange' => '#B13DFF',
                'card-directory' => '#73F000',
                'card-news' => '#FFC700',
                'card-welcome' => '#050F2C',
            ],
        ],

        'inside' => [
            'label' => 'Inside',
            'description' => 'Theme bleu initial conserve pour compatibilite avec les premiers essais.',
            'tokens' => [
                'page' => '#E8EDF5',
                'surface' => '#F3FAF4',
                'surface-soft' => '#E6ECF7',
                'panel' => '#FFFFFF',
                'primary' => '#0B4DFF',
                'primary-deep' => '#1237C9',
                'accent' => '#8A2CFF',
                'progress' => '#7DFF00',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#1C1C1E',
                'muted' => '#667085',
                'disabled' => '#9AA3B0',
                'border' => '#DDE3F0',
                'card-loop' => '#0B4DFF',
                'card-exchange' => '#8A2CFF',
                'card-directory' => '#7DFF00',
                'card-news' => '#FFC700',
                'card-welcome' => '#FFFFFF',
            ],
            'dark' => [
                'page' => '#071338',
                'surface' => '#0B1F55',
                'surface-soft' => '#10276A',
                'panel' => '#06102F',
                'primary' => '#6C95FF',
                'primary-deep' => '#0B4DFF',
                'accent' => '#B13DFF',
                'progress' => '#73F000',
                'validation' => '#FFC700',
                'info' => '#C7F2FF',
                'warning' => '#FFB24D',
                'text' => '#F8FAFC',
                'muted' => '#C7D2FE',
                'disabled' => '#9AA3B0',
                'border' => '#24427F',
                'card-loop' => '#6C95FF',
                'card-exchange' => '#B13DFF',
                'card-directory' => '#73F000',
                'card-news' => '#FFC700',
                'card-welcome' => '#06102F',
            ],
        ],

        /*
         * TASK-1699 — le theme de l'Organization OFSH, clair ET sombre.
         *
         * ## Ce fichier est la SEMENCE, la base est la SOURCE
         *
         * TASK-1699 avait ecrit l'inverse : la palette ici, la ligne en base
         * volontairement VIDE, au motif que `Theme::regenerateCache()` fusionne
         * la base par-dessus la configuration et qu'y recopier la palette la
         * figerait. Le raisonnement etait juste et ratait l'essentiel —
         * l'ecran d'administration des themes edite la LIGNE EN BASE, pas ce
         * fichier. Avec une ligne vide, ses vingt selecteurs de couleur
         * etaient lies a `undefined` (mesure : les sept autres themes de la
         * table portaient tous 20 jetons clairs et 20 sombres ; seul `ofsh`
         * etait a 0/0).
         *
         * TASK-1701 a donc inscrit la palette en base, et le modele est
         * desormais celui-ci :
         *
         *   * la LIGNE EN BASE est la source — c'est elle que l'administration
         *     edite, et une couleur changee a l'ecran doit l'emporter ;
         *   * ce FICHIER est la semence — il alimente la migration qui remplit
         *     la ligne, et sert de repli dans tout environnement ou la ligne
         *     n'existerait pas (suite de tests fraiche, `migrate:fresh`).
         *
         * Corollaire a connaitre avant de corriger une couleur ici : sur une
         * base ou la ligne est deja remplie, modifier ce fichier ne change
         * RIEN. La migration ne remplit que ce qui est vide, pour ne jamais
         * ecraser un reglage fait a l'ecran. Passer par l'administration, ou
         * ecrire une migration dediee.
         *
         * ## La charte
         *
         * Quatre couleurs d'ADN, relevees sur la maquette validee
         * (`design/HomePage/OFSH-Homepage-Couleurs/assets/home-color.css`) :
         * bleu #097FD5, vert #158C68, ambre #FFC247, corail #F26A35, sur une
         * encre marine #09294B.
         *
         * Les quatre cartes de l'orbite portent ces quatre couleurs, dans cet
         * ordre — c'est le meme ordre que les quatre jetons `card-*`, et ce
         * n'est pas une coincidence : la landing lit ces jetons.
         */
        'ofsh' => [
            'label' => 'OFSH',
            'description' => 'Theme de l\'Organization OFSH : bleu oceanique, vert solidaire, ambre et corail sur encre marine. Decline en clair et en sombre. REGLE : du petit texte blanc va sur `primary-deep`, jamais sur `primary`, `accent` ou `warning` nus — ces trois-la sont sous 4,5:1 avec du blanc (4,19 / 4,21 / 3,05).',
            'tokens' => [
                'page' => '#F8FBFA',
                'surface' => '#F8FBFA',
                'surface-soft' => '#E4F0F6',
                'panel' => '#FFFFFF',
                'primary' => '#097FD5',
                'primary-deep' => '#0B3C72',
                'accent' => '#158C68',
                'progress' => '#24A76E',
                'validation' => '#FFC247',
                'info' => '#D9EEFB',
                'warning' => '#F26A35',
                'text' => '#09294B',
                'muted' => '#536D83',
                'disabled' => '#9AA8B5',
                'border' => '#DDE9E7',
                'card-loop' => '#097FD5',
                'card-exchange' => '#158C68',
                'card-directory' => '#FFC247',
                'card-news' => '#F26A35',
                'card-welcome' => '#FFFFFF',
            ],
            /*
             * Le volet sombre n'est pas une inversion mecanique : l'encre
             * marine #09294B devient le FOND, et les quatre couleurs d'ADN sont
             * eclaircies juste assez pour tenir le contraste sur ce fond. Le
             * bleu passe de #097FD5 a #3FA3E8, le vert de #158C68 a #2FB183 ;
             * l'ambre #FFC247 est deja lisible sur fond sombre et ne bouge pas.
             *
             * Contrastes mesures sur ce volet : texte sur fond 16,72:1, texte
             * secondaire sur surface 8,49:1, `primary` sur fond 6,50:1,
             * `accent` sur fond 6,60:1. Tous au-dessus de AA.
             */
            'dark' => [
                'page' => '#04182C',
                'surface' => '#072540',
                'surface-soft' => '#0D3557',
                'panel' => '#031523',
                'primary' => '#3FA3E8',
                'primary-deep' => '#097FD5',
                'accent' => '#2FB183',
                'progress' => '#36C48C',
                'validation' => '#FFC247',
                'info' => '#BBE3F8',
                'warning' => '#FF8A5B',
                'text' => '#F2F8FB',
                'muted' => '#A9C3D4',
                'disabled' => '#7A8B99',
                'border' => '#164263',
                'card-loop' => '#3FA3E8',
                'card-exchange' => '#2FB183',
                'card-directory' => '#FFC247',
                'card-news' => '#FF8A5B',
                'card-welcome' => '#031523',
            ],
        ],
    ],
];
