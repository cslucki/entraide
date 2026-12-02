<?php

// TASK-1898 — page publique de suppression de compte (/suppression-de-compte),
// exigee par Google Play. Le texte decrit le parcours REEL :
// ProfileController::close() (desactivation immediate + demande d'effacement)
// puis l'effacement execute par un administrateur (UserDeletionExecutor, selon
// UserDataLifecycleRegistry). Aucun effacement automatique n'est promis.

return [
    'title' => 'Supprimer ton compte et tes données',
    'meta_description' => 'Comment supprimer ton compte BouclePro et ce que deviennent tes données.',
    'updated' => 'Version du 24 novembre 2026',
    'intro' => 'Cette page s’applique au site bouclepro.com, aux espaces des organisations qui l’utilisent et à l’application Android BouclePro, éditée par l’Association AMT.',
    'privacy_link' => 'Politique de confidentialité',
    'legal_link' => 'Mentions légales',

    'sections' => [
        [
            'title' => 'Depuis l’application ou le site (recommandé)',
            'steps' => [
                'Connecte-toi à BouclePro.',
                'Ouvre ton profil, puis « Sécurité du compte ».',
                'Dans « Fermer mon compte », coche « Demander également l’effacement de mes données personnelles », saisis ton mot de passe et confirme.',
            ],
            'after' => [
                'Ton compte est désactivé immédiatement : tu es déconnecté, tu ne peux plus te connecter et ton profil n’est plus visible. Ta demande d’effacement est ensuite examinée et exécutée par un administrateur.',
            ],
        ],
        [
            'title' => 'Sans accès à ton compte',
            'paragraphs' => [
                'Écris à l’éditeur, aux coordonnées des mentions légales, depuis l’adresse email de ton compte, en indiquant « Suppression de compte BouclePro » et l’organisation à laquelle tu appartiens. Nous pourrons te demander de confirmer ton identité.',
            ],
            'link' => 'legal',
        ],
        [
            'title' => 'Ce qui est supprimé',
            'items' => [
                'ton compte et ton profil ;',
                'tes appartenances aux Boucles, tes réactions, favoris et badges ;',
                'tes préférences de notification, tes notifications et tes abonnements aux notifications sur tes appareils ;',
                'tes échanges avec les assistants d’intelligence artificielle ;',
                'tes inscriptions aux ateliers.',
            ],
        ],
        [
            'title' => 'Ce qui est conservé sans ton nom',
            'paragraphs' => [
                'Tes messages et commentaires dans les espaces partagés, tes évaluations et tes contributions aux Boucles restent visibles, sans ton nom, pour que les échanges restent compréhensibles pour les autres membres.',
            ],
        ],
        [
            'title' => 'Ce qui est confié à un autre membre',
            'paragraphs' => [
                'Tes articles, publications, demandes d’aide et services proposés peuvent être confiés à un autre membre de ton organisation, qui en devient l’auteur.',
            ],
        ],
        [
            'title' => 'Ce qui peut être conservé',
            'items' => [
                'les journaux techniques de connexion et d’envoi d’emails, les signalements et rapports de modération ;',
                'les fichiers que tu as déposés dans des Dossiers partagés ;',
                'les données que la loi nous oblige à conserver, pendant la durée prévue par la loi ;',
                'les sauvegardes de la base de données, 7 jours au plus.',
            ],
        ],
        [
            'title' => 'Ce qui peut retarder la suppression',
            'paragraphs' => [
                'Certaines données engagent une autre personne : un échange, un vote ou une écriture de points, par exemple, ou un rôle de responsable d’organisation. Tant que ces situations existent, l’effacement ne peut pas être exécuté ; nous te contactons alors pour les régulariser.',
            ],
        ],
        [
            'title' => 'Délai',
            'paragraphs' => [
                'Nous traitons ta demande dans un délai d’un mois, sous réserve des exceptions et prolongations prévues par la loi.',
            ],
        ],
        [
            'title' => 'Fermer sans effacer',
            'paragraphs' => [
                'Si tu fermes ton compte sans cocher la demande d’effacement, il est seulement désactivé : tes contributions et ton historique sont conservés, et seul un administrateur peut rouvrir un compte fermé. Tu peux demander l’effacement plus tard, de la manière décrite ci-dessus.',
            ],
        ],
    ],
];
