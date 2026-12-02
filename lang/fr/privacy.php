<?php

// TASK-1898 — Politique de confidentialite publique (/confidentialite), exigee
// par Google Play. CHAQUE phrase decrit un fait verifie dans le code ou dans
// le jumeau de la PROD (detail et references : TASK file). Ce qui n'est pas
// encore decide (durees, mecanisme de transfert, prestataire email nomme...)
// est ABSENT du texte, jamais invente : voir « A confirmer » du TASK file.

return [
    'title' => 'Politique de confidentialité',
    'meta_description' => 'Quelles données BouclePro traite, pourquoi, avec qui, et comment exercer tes droits.',
    'updated' => 'Version du 24 novembre 2026',
    'intro' => 'BouclePro est une plateforme d’entraide et de collaboration utilisée par plusieurs organisations (associations, réseaux, collectifs). Cette politique explique quelles données nous traitons, pourquoi, avec qui, et comment exercer tes droits. Elle s’applique au site bouclepro.com, aux espaces des organisations qui l’utilisent et à l’application Android BouclePro, qui affiche le même service.',
    'deletion_link' => 'Supprimer mon compte et mes données',
    'legal_link' => 'Mentions légales',

    'sections' => [
        [
            'title' => '1. Qui édite BouclePro',
            'paragraphs' => [
                'BouclePro est édité par l’Association AMT, à Marseille (France). Ses coordonnées complètes figurent dans les mentions légales. Pour toute question relative à tes données personnelles, écris à l’éditeur à ces coordonnées.',
            ],
            'link' => 'legal',
        ],
        [
            'title' => '2. Les données que nous traitons',
            'items' => [
                'Ton compte : nom, prénom, adresse email et mot de passe (conservé sous une forme chiffrée irréversible).',
                'Ton profil, selon ce que tu choisis d’ajouter : structure, slogan, présentation, photo, ville, code postal, pays, téléphone, site web, liens. Tu décides si ton email et ton téléphone sont visibles des autres membres.',
                'Ce que tu publies : messages, messages vocaux, articles, publications, commentaires, demandes et propositions d’aide, fichiers déposés dans les Dossiers, évaluations.',
                'Tes appartenances et réglages : organisations et Boucles dont tu es membre, langue, préférences de notification.',
                'Des données techniques : adresse IP et type de navigateur, enregistrés lors de tes connexions et pour gérer ta session ; les signalements que tu nous envoies.',
                'Si tu actives les notifications : une adresse technique propre à ton appareil, fournie par ton navigateur, qui permet de te les envoyer.',
            ],
            'after' => [
                'Nous ne collectons ni ta localisation, ni tes contacts, ni de données de paiement.',
            ],
        ],
        [
            'title' => '3. Pourquoi nous les utilisons',
            'items' => [
                'Fournir le service : créer et sécuriser ton compte, montrer ton profil aux membres de tes organisations, acheminer tes messages et tes fichiers (exécution du service que tu utilises).',
                'Te prévenir, par email ou par notification, des activités qui te concernent, selon tes réglages (exécution du service ; tu peux les modifier dans tes réglages de notification).',
                'Assurer la sécurité : protéger les comptes, détecter les connexions anormales, prévenir les abus (intérêt légitime).',
                'Proposer des fonctions d’intelligence artificielle, décrites ci-dessous.',
            ],
            'after' => [
                'Tes données ne sont jamais vendues ni utilisées à des fins publicitaires.',
            ],
        ],
        [
            'title' => '4. Intelligence artificielle',
            'paragraphs' => [
                'Certaines fonctions facultatives s’appuient sur des modèles d’intelligence artificielle : assistant dans les discussions de Boucle, aide à la rédaction d’articles, recherche et synthèse dans les documents d’un Dossier, aide à la formulation d’une demande d’aide ou d’une offre, assistant de profil, réponses aux questions posées depuis l’accueil, synthèse des connaissances d’une Boucle. Certaines ne sont disponibles que si ton organisation les a activées ; l’aide à la rédaction d’articles, l’aide à la formulation d’une offre et l’assistant de profil sont proposés par la plateforme, indépendamment de ce réglage.',
                'Lorsque tu utilises l’une de ces fonctions, le texte nécessaire à la réponse est transmis : ta demande et, selon la fonction, les derniers messages de la Boucle avec le nom de leurs auteurs, des extraits des documents d’un Dossier ou les informations de ton profil (nom, présentation, compétences). Dans les organisations où la recherche dans les Dossiers est activée, le texte des documents déposés est aussi transmis automatiquement, pour être indexé.',
                'Ces données sont transmises à OpenAI et à OpenRouter. OpenRouter les achemine vers le fournisseur du modèle utilisé, par exemple Mistral AI ou OpenAI. Ces fournisseurs traitent les données selon leurs propres conditions : ils peuvent les conserver et, pour certains, les utiliser pour améliorer leurs modèles. Évite de confier à ces fonctions des informations que tu ne souhaites pas leur transmettre.',
                'L’IA assiste les membres : elle ne prend aucune décision à leur place.',
            ],
        ],
        [
            'title' => '5. Qui peut voir tes données',
            'paragraphs' => [
                'Tes données sont visibles des membres des organisations auxquelles tu appartiens, selon les règles de chaque espace (Boucle publique ou privée, Dossier partagé…). Les données d’une organisation ne sont pas accessibles depuis une autre.',
                'Nous faisons appel aux prestataires suivants pour faire fonctionner le service :',
            ],
            'items' => [
                'Laravel Cloud : hébergement de l’application et des fichiers ;',
                'Neon : base de données ;',
                'Cloudflare : acheminement et protection du trafic ;',
                'un prestataire de relais d’emails : envoi des emails ;',
                'le service de notification de ton navigateur ou de ton appareil (par exemple Google Firebase Cloud Messaging sur Android) : acheminement des notifications, dont le contenu est chiffré et ne lui est pas lisible ;',
                'OpenAI, OpenRouter et les fournisseurs de modèles vers lesquels OpenRouter achemine les requêtes : fonctions d’intelligence artificielle (voir la section 4) ;',
                'des réseaux de diffusion de ressources (Bunny Fonts pour les polices, jsDelivr et cdnjs pour certaines bibliothèques et icônes), qui reçoivent l’adresse IP de ton appareil lorsqu’une page les charge.',
            ],
        ],
        [
            'title' => '6. Transferts hors de l’Union européenne',
            'paragraphs' => [
                'L’application et ses fichiers sont hébergés aux États-Unis, et nos prestataires d’intelligence artificielle y sont établis. Tes données sont donc transférées et traitées hors de l’Union européenne.',
            ],
        ],
        [
            'title' => '7. Combien de temps nous les conservons',
            'items' => [
                'Messages vocaux : supprimés automatiquement 5 jours après leur envoi.',
                'Ton compte et tes contenus : conservés tant que ton compte est ouvert. Après sa fermeture, voir la page « Supprimer mon compte et mes données ».',
                'Sauvegardes : la base de données peut être restaurée sur les 7 derniers jours ; une donnée effacée disparaît donc des sauvegardes de la base au plus tard 7 jours après.',
                'Données transmises aux fonctions d’intelligence artificielle : conservées par les fournisseurs d’IA selon leurs propres politiques, sur lesquelles nous n’avons pas la main.',
            ],
            'link' => 'deletion',
        ],
        [
            'title' => '8. Cookies',
            'paragraphs' => [
                'Nous utilisons uniquement des cookies nécessaires au fonctionnement du service : maintien de ta connexion (session, et option « Rester connecté sur cet appareil », valable 400 jours au plus), protection des formulaires, reconnaissance d’un visiteur sur la page publique d’une organisation, et mémorisation de ton refus de l’invitation à installer l’application. Aucun cookie publicitaire ni de mesure d’audience.',
            ],
        ],
        [
            'title' => '9. Tes droits',
            'paragraphs' => [
                'Tu peux accéder à tes données, les rectifier (la plupart depuis ton profil), demander leur effacement ou leur portabilité, demander la limitation de leur traitement et t’opposer aux traitements fondés sur l’intérêt légitime.',
                'Pour exercer ces droits, écris à l’éditeur aux coordonnées des mentions légales. Nous répondons dans un délai d’un mois, sous réserve des exceptions et prolongations prévues par la loi. Tu peux aussi adresser une réclamation à la CNIL (www.cnil.fr).',
            ],
            'link' => 'legal',
        ],
        [
            'title' => '10. Sécurité',
            'paragraphs' => [
                'Connexions chiffrées (HTTPS), mots de passe chiffrés de manière irréversible, contenu des notifications chiffré, cloisonnement des données entre organisations.',
            ],
        ],
        [
            'title' => '11. Modifications',
            'paragraphs' => [
                'Toute modification de cette politique sera publiée sur cette page, avec sa date.',
            ],
        ],
    ],
];
