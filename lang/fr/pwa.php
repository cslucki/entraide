<?php

/*
|--------------------------------------------------------------------------
| TASK-1737 — l'invitation a installer BouclePro
|--------------------------------------------------------------------------
|
| ## Les trois benefices sont VRAIS AUJOURD'HUI
|
| Le CDC (section 3.2) interdit de promettre la reception de notifications si
| elle n'est pas livree. La meme regle vaut pour le PARTAGE, qui attend la TASK
| suivante : les deux seraient des promesses creuses.
|
| Les trois lignes retenues sont donc verifiables des maintenant :
|
|   1. une icone sur l'ecran d'accueil — c'est ce que l'installation fait ;
|   2. plein ecran sans barre d'adresse — c'est `display: standalone` ;
|   3. demarrage plus rapide — c'est la coquille prechargee par le Service
|      Worker (`SHELL_ASSETS`).
|
| Deux emplacements s'ouvriront plus tard, le JOUR ou leur capacite est livree :
| le partage vers une Boucle, puis les notifications. Pas avant.
|
| ## « Reste connecte » n'y figure pas, et c'est deliberе
|
| Sur iOS, la web app d'ecran d'accueil a son PROPRE conteneur de stockage : la
| session Safari n'est pas heritee, et la personne devra se reconnecter une
| fois. Promettre le contraire serait faux des le premier lancement.
|
*/

// TASK-1805 — toutes les occurrences de « BouclePro » ci-dessous nomment
// L'APPLICATION QU'ON INSTALLE : elles doivent dire « BoucleDev » en local
// (recette Cyril sur un tunnel Cloudflare, 11/11 — le bandeau disait encore
// « Installer BouclePro »), jamais un hostname. Une SEULE lecture, en tete de
// fichier, plutot qu'un appel dans chaque chaine.
$appName = \App\Support\Pwa\PwaAppName::current();

return [

    // ── Ecran plein format ──────────────────────────────────────────────────
    'title' => "Installe {$appName} sur ton téléphone",
    'promise' => 'Tes Boucles, à portée de pouce.',

    'benefits' => [
        'home_screen' => [
            'title' => 'Tes Boucles en un geste',
            'body' => 'Une icône sur ton écran d\'accueil, plus d\'adresse à taper.',
        ],
        'fullscreen' => [
            'title' => 'Tout l\'écran pour tes échanges',
            'body' => 'Sans barre d\'adresse, la conversation respire.',
        ],
        'faster' => [
            'title' => 'Plus rapide au lancement',
            'body' => 'L\'habillage de l\'application reste en mémoire.',
        ],
    ],

    'install' => "Installer {$appName}",
    'continue_in_browser' => 'Continuer dans le navigateur',

    // Sur `/installer`, l'action secondaire n'est PAS un renoncement : la
    // personne a demande a voir cette page, en repartir ne refuse rien.
    // Le libelle doit donc dire RETOUR, pas « continuer sans ».
    'back_to_site' => 'Retour au site',

    // ── Etat apres acceptation ──────────────────────────────────────────────
    //
    // On ne dit JAMAIS « c'est installe » : l'installation se termine hors de
    // notre page, et sur iOS elle n'est meme pas observable. On invite a ouvrir
    // l'icone, ce qui est verifiable par la personne elle-meme.
    'installing_title' => "{$appName} s’installe sur ton téléphone",
    'installing_body' => 'Tu es encore dans ton navigateur. Retrouve son icône sur ton écran d’accueil ou dans tes applications, puis ouvre-la.',
    'installing_note' => "Lors du premier lancement, {$appName} te proposera d’activer les notifications importantes.",

    // ── Quand `/installer` n'a rien a proposer ───────────────────────────────
    //
    // Le kill-switch `PWA_INSTALL_POLICY=off` n'emet aucun ecran. Mais
    // `/installer` reste une URL : un signet, un lien dans un courriel, une
    // adresse tapee. Sans ces deux chaines la page rendait un ecran VIDE —
    // le meme defaut que la recette du 31/10/2026 a remonte par une autre
    // porte. Une page atteignable doit toujours dire quelque chose.
    'unavailable_title' => 'Installation indisponible',
    'unavailable_body' => "L'installation de {$appName} sur ton appareil n'est pas proposée pour le moment. Le site reste accessible depuis ton navigateur.",

    // ── Instructions par plateforme ─────────────────────────────────────────
    'manual_title' => "Pour installer {$appName}",

    'ios' => [
        'intro' => 'Trois gestes, depuis Safari :',
        'step_share' => 'Touche le bouton Partager, en bas de l\'écran',
        'step_add' => 'Choisis « Sur l\'écran d\'accueil »',
        'step_confirm' => "Touche « Ajouter », puis ouvre l'icône {$appName}",
        // Honnetete : les libelles des menus iOS changent d'une version a
        // l'autre, et on ne peut pas les connaitre toutes.
        'disclaimer' => 'Selon ta version d\'iOS, les libellés peuvent différer.',
    ],

    // Beaucoup de gens utilisent Chrome sur iPhone. Leur montrer les
    // instructions de Safari serait leur decrire un menu qu'ils n'ont pas.
    'ios_other_browser' => [
        'title' => 'Ouvre cette page dans Safari',
        'body' => 'Sur iPhone et iPad, l\'installation sur l\'écran d\'accueil passe par Safari.',
    ],

    'generic' => [
        'intro' => 'Depuis le menu de ton navigateur :',
        'step_menu' => 'Ouvre le menu du navigateur',
        'step_add' => 'Choisis « Installer l\'application » ou « Ajouter à l\'écran d\'accueil »',
    ],

    // ── Bandeau non bloquant ────────────────────────────────────────────────
    'banner' => [
        'title' => "{$appName} s'installe sur ton téléphone",
        'body' => 'Tes Boucles en un geste, plein écran.',
        'action' => 'Installer',
        'dismiss' => 'Masquer',
    ],

    // ── Accessibilite ───────────────────────────────────────────────────────
    'dialog_label' => "Installer l'application {$appName}",
    'close' => 'Fermer',

    /*
     * TASK-1745 — la proposition du PREMIER LANCEMENT installe.
     *
     * Le corps nomme les evenements reellement couverts par le catalogue
     * (T1744) : invitation, ajout a une Boucle, demande acceptee. Promettre
     * plus serait creux, promettre moins ferait refuser a tort.
     *
     * Et il dit comment revenir en arriere AVANT de demander : une
     * permission qu'on sait reversible se refuse moins par reflexe.
     */
    'first_run_title' => "Activer les notifications ?",
    'first_run_body' => "{$appName} te préviendra lorsqu’on t’invite, qu’on t’ajoute à une Boucle ou qu’on accepte ta demande. Tu pourras changer d’avis à tout moment dans tes réglages.",
    'first_run_accept' => "Activer les notifications",
    'first_run_later' => "Plus tard",
    'first_run_failed' => 'Les notifications n’ont pas pu être activées. Tu pourras réessayer depuis tes réglages.',

    /*
     * TASK-1745, recette du 03/11 — les trois états de permission sont trois
     * parcours, et chacun a son corps de texte.
     *
     * `granted` : l'autorisation système est déjà là (accordée autrefois, ou
     * depuis les contrôles du site — Chrome Android 155+). Le texte doit dire
     * qu'AUCUNE demande ne repartira : c'est ce qui fait cliquer.
     *
     * `denied` : aucun bouton ne peut rouvrir une permission refusée — on
     * EXPLIQUE le chemin, sans relancer une demande impossible. Le texte
     * nomme le geste Android réel : les réglages du site.
     */
    'first_run_granted_body' => 'Ton autorisation est déjà accordée : il ne reste qu’à activer cet appareil, sans nouvelle demande.',
    'first_run_denied_body' => "Les notifications sont bloquées pour {$appName} dans ton navigateur. Pour les rouvrir : réglages du site (icône à côté de l’adresse, ou Paramètres › Notifications), autorise les notifications, puis reviens ici.",
    // TASK-1948 — dans l'appli installée sur Android, l'autorisation appartient
    // à l'application du TÉLÉPHONE : pas de barre d'adresse, pas de « réglages
    // du site ». Et Chrome ne relit cette autorisation qu'à son démarrage, d'où
    // le redémarrage (mesuré le 10/12/2026, Samsung S23, Android 16).
    'first_run_denied_android_body' => "Les notifications sont bloquées pour {$appName} sur ce téléphone. Pour les rouvrir : Paramètres du téléphone › Applications › {$appName} › Notifications, autorise-les, puis redémarre ton téléphone.",
    // TASK-1949 — même appli, autre impasse : la demande s'est terminée sans
    // accord ni refus (appli réinstallée, Chrome pas encore redémarré). Aucun
    // report n'est posé : après le redémarrage, la proposition revient.
    'first_run_no_effect_android_body' => "L’autorisation n’a pas été accordée. Si aucune fenêtre ne s’est affichée : Paramètres du téléphone › Applications › {$appName} › Notifications, autorise-les, puis redémarre ton téléphone. {$appName} te proposera de nouveau de les activer.",
    'first_run_understood' => "Compris",

    // TASK-1822 — l'abonnement existe, la permission est peut-être accordée,
    // mais il a été créé avec une clé de sécurité qui n'a plus cours : le
    // navigateur jette les messages sans rien afficher. Ne JAMAIS présenter
    // cela comme « activez les notifications » — la personne les croyait
    // actives, et elles l'étaient.
    'first_run_stale_key_body' => "Cet appareil était abonné avec une clé de sécurité qui n’a plus cours : les notifications ne lui parviennent plus, même si elles semblent activées. Une réactivation suffit à rétablir la réception.",
    'first_run_stale_key_action' => "Réactiver les notifications",

    /*
     * TASK-1745, recette du 03/11 — les gestes NUMEROTES de la carte de
     * confirmation. Une liste se parcourt du coin de l'oeil ; une phrase
     * continue oblige a tout lire pour trouver ce qu'on doit faire.
     *
     * Le dernier n'est pas un geste mais une ANNONCE, et il a sa variante
     * `_done` : une reinstallation sur un appareil deja abonne ne doit pas
     * promettre une question qui ne sera pas posee.
     */
    'installing_step_wait' => "Android termine l’installation, cela prend quelques secondes.",
    'installing_step_icon' => "Retrouve l’icône {$appName} sur ton écran d’accueil ou dans tes applications.",
    'installing_step_open' => 'Ouvre-la : tu es encore dans ton navigateur, pas dans l’application.',
    'installing_step_notifications' => "Au premier lancement, {$appName} te proposera d’activer les notifications importantes.",
    'installing_step_notifications_done' => "Les notifications sont déjà actives sur cet appareil : rien à refaire.",

    /*
    | TASK-1878 — console « Diagnostic PWA ». Chaque anomalie porte une
    | explication et, quand c'est possible, une action. Aucun texte ne promet
    | ce qu'une mesure web ne peut pas prouver.
    */
    'diagnostic' => [
        'title' => 'Diagnostic PWA',
        'intro' => "Cette page mesure l’état de {$appName} sur cet appareil. Elle ne modifie rien : ni réglage, ni Service Worker, ni partage en attente.",
        'link_from_device' => 'Diagnostic PWA complet',
        'back_device' => '← Réglages sur cet appareil',
        'auto_heading' => 'Mesures automatiques',
        'manual_heading' => 'Vérifications manuelles',
        'limits' => "Limites : être ouvert dans l’application installée ne prouve pas qu’Android a enregistré {$appName} dans son menu Partager. Une simulation technique ne remplace pas un test réel sur Android. Un envoi accepté par le fournisseur n’est pas une preuve de réception.",
        'measuring' => 'Mesure en cours…',

        'status' => [
            'ok' => 'OK',
            'fail' => 'ÉCHEC',
            'unverifiable' => 'NON VÉRIFIABLE',
            'untested' => 'NON TESTÉ',
        ],
        'yes' => 'Oui',
        'no' => 'Non',
        'none' => 'aucun',
        'no_answer' => 'pas de réponse',

        'sections' => [
            'installation' => 'Installation',
            'service_worker' => 'Service Worker',
            'notifications' => 'Notifications',
            'sharing' => 'Partage Android',
        ],

        'rows' => [
            'inst_origin' => 'Origine',
            'inst_secure' => 'Connexion sécurisée (HTTPS)',
            'inst_standalone' => 'Ouvert dans l’application installée',
            'inst_manifest_link' => 'Manifeste déclaré dans la page',
            'inst_manifest_valid' => 'Manifeste servi et valide',
            'inst_name' => 'Nom de l’application',
            'inst_support' => 'Fonctions PWA du navigateur',
            'sw_registration' => 'Service Worker enregistré',
            'sw_controller' => 'Service Worker contrôlant la page',
            'sw_scope' => 'Portée (scope)',
            'sw_version' => 'Version active',
            'sw_waiting' => 'Mise à jour en attente',
            'push_permission' => 'Autorisation des notifications',
            'push_subscription' => 'Abonnement de cet appareil',
            'push_server' => 'Reconnu par le serveur',
            'push_key' => 'Clé VAPID de l’abonnement',
            'push_events' => 'Événements ouverts au Push',
            'push_local' => 'Test d’affichage local',
            'push_simulate' => 'Simulation de réception (Service Worker)',
            'push_real' => 'Test Web Push réel',
            'share_standalone' => 'Ouvert dans l’application installée',
            'share_declared' => "Partage vers {$appName} déclaré",
            'share_params' => 'Méthode GET et paramètres url, text, title',
            'share_server' => 'Déclaration attendue par le serveur',
            'share_route' => 'Parcours de réception (/partage → choix de Boucle)',
            'share_simulation' => 'Simulation technique du partage (sans Android)',
            'share_pending' => 'Partage reçu en attente',
            'share_native' => 'Présence dans le menu Partager d’Android',
        ],

        'values' => [
            'name_expected' => '%s (attendu : %s)',
            'sw_version' => '%s (publiée : %s)',
            'support' => 'Service Worker %s · Push %s · Notifications %s · Presse-papiers %s',
            'manifest_ok' => 'lu, complet',
            'events' => '%s événement(s)',
            'simulation_ok' => 'un partage type « titre + lien » est bien compris',
            'not_run' => 'pas encore lancé',
            'real_sent' => 'envoi accepté par le fournisseur — réception à confirmer manuellement',
            'native_manual' => 'à vérifier à la main (test ci-dessous)',
        ],

        'help' => [
            'inst_secure' => 'Sans HTTPS, ni Service Worker ni notifications ne fonctionnent. Ouvre l’adresse en https://.',
            'inst_standalone' => "Cette page est ouverte dans le navigateur. Pour diagnostiquer l’application, ouvre {$appName} depuis son icône, puis reviens ici (Notifications → Réglages sur cet appareil → Diagnostic PWA complet).",
            'inst_manifest_link' => 'La page ne déclare aucun manifeste : le navigateur ne peut pas proposer l’installation. À signaler à l’équipe avec ce rapport.',
            'inst_manifest_valid' => 'Le manifeste n’a pas pu être lu ou est incomplet (%s). À signaler à l’équipe avec ce rapport.',
            'inst_name' => 'Le nom servi diffère du nom attendu : l’icône installée correspond peut-être à une autre version. Désinstalle-la, puis réinstalle depuis cette adresse.',
            'inst_support' => 'Ce navigateur ne prend pas en charge toutes les fonctions nécessaires. Sur Android, utilise Chrome à jour.',
            'sw_registration' => 'Aucun Service Worker : recharge la page. S’il reste absent, vérifie que tu n’es pas en navigation privée.',
            'sw_controller' => 'La page n’est pas encore contrôlée (premier chargement ou rechargement forcé). Recharge normalement la page.',
            'sw_scope' => 'La portée ne couvre pas tout le site : notifications et partage peuvent s’ouvrir hors de l’application. À signaler à l’équipe.',
            'sw_version' => "L’exemplaire actif est plus ancien que celui publié. Ferme toutes les fenêtres et l’application {$appName}, puis rouvre-la.",
            'sw_version_silent' => "L’exemplaire actif ne répond pas au diagnostic : il est antérieur à ce protocole. Ferme toutes les fenêtres et l’application {$appName}, puis rouvre-la.",
            'sw_waiting' => "Une nouvelle version attend que toutes les fenêtres {$appName} soient fermées. Ferme-les toutes, application comprise, puis rouvre. Cette page ne force pas la mise à jour.",
            'push_permission' => "Les notifications sont bloquées. Android : Paramètres → Applications → {$appName} (ou Chrome) → Notifications → Autoriser, puis redémarre le téléphone.",
            'push_permission_default' => 'Autorisation pas encore demandée : utilise « Activer » dans Réglages sur cet appareil.',
            'push_subscription' => 'Aucun abonnement : active les notifications dans Réglages sur cet appareil.',
            'push_server' => 'Le serveur ne connaît pas cet abonnement : désactive puis réactive les notifications dans Réglages sur cet appareil.',
            'push_key' => 'L’abonnement a été créé avec une ancienne clé : les notifications seront rejetées en silence. Désactive puis réactive.',
            'push_key_hidden' => 'Ce navigateur ne montre pas la clé de l’abonnement : la concordance ne peut pas être mesurée.',
            'push_events' => 'Aucun événement n’est coché pour le canal Push : rien ne sera envoyé. Coches-en dans tes préférences.',
            'push_local' => 'L’affichage local échoue : la cause est sur l’appareil (permission, notifications coupées dans Android, mode Ne pas déranger).',
            'push_simulate' => 'Le Service Worker n’affiche pas une charge simulée : ferme puis rouvre l’application pour charger la version publiée.',
            'push_real' => 'L’envoi réel échoue : suis le message affiché par le test, puis réactive les notifications si besoin.',
            'share_standalone' => "Ouvre {$appName} depuis son icône pour tester le partage dans les conditions réelles.",
            'share_declared' => "Le manifeste servi ne déclare pas le partage vers /partage : Android ne peut pas proposer {$appName}. À signaler à l’équipe.",
            'share_params' => 'La déclaration de partage est incomplète (méthode ou paramètres). À signaler à l’équipe.',
            'share_server' => 'Le manifeste de référence du serveur ne correspond plus à la déclaration attendue. À signaler à l’équipe.',
            'share_route' => 'Le parcours de réception du partage est indisponible sur ce serveur. À signaler à l’équipe.',
            'share_simulation' => 'Le serveur ne sait plus extraire un lien d’un partage. À signaler à l’équipe.',
            'share_pending' => 'Un partage reçu attend : il s’affichera sur la page de choix de Boucle. Ce diagnostic ne l’a pas modifié.',
            'share_native' => 'Aucune API web ne permet de le vérifier. Faites le test manuel ci-dessous. Dans Chrome Android, l’adresse chrome://webapks liste les applications installées.',
            'manual_failed' => 'Diagnostic manuel en échec : voir l’explication ci-dessous.',
        ],

        'manual' => [
            'intro' => 'Ces points ne se mesurent pas depuis une page web. Fais le test, puis réponds : tes réponses restent sur cet appareil et entrent dans le rapport.',
            'steps_heading' => 'Tester le partage Android',
            'steps' => [
                "Installe {$appName} depuis Chrome (menu ⋮ → Installer l’application), puis ouvre-la depuis son icône.",
                'Dans Chrome, ouvre une page web, puis menu ⋮ → Partager.',
                "Cherche {$appName} dans la liste (parfois sous « Plus »).",
                "Touche {$appName} : la page « Partager dans une Boucle » doit afficher le lien.",
                'Vérifie que tu peux choisir une Boucle. Pour un simple essai, ne publie pas : reviens en arrière.',
                'Reviens ici et réponds aux questions.',
            ],
            'open_choose' => 'Ouvrir la page de choix de Boucle (sans publier)',
            'answer_yes' => 'Oui',
            'answer_no' => 'Non',
            'answer_untested' => 'Pas testé',
            'questions' => [
                'm_push_received' => 'J’ai reçu la notification du test Web Push réel',
                'm_share_menu' => "{$appName} apparaît dans le menu Partager d’Android",
                'm_share_transmitted' => 'À l’ouverture, le lien partagé est affiché',
                'm_share_choose' => 'La page de choix de Boucle s’affiche',
                'm_share_loop' => 'Je peux choisir une Boucle autorisée',
            ],
            'help' => [
                'm_push_received' => "Envoi accepté mais rien reçu : vérifie les notifications Android de {$appName} et de Chrome, le mode Ne pas déranger et l’économiseur de batterie. Compare avec la simulation de réception : si elle s’affiche, la panne est dans la livraison.",
                'm_share_menu' => "Installée comme simple raccourci (et non comme application), {$appName} n’est pas enregistrée comme cible de partage : désinstalle-la, puis réinstalle depuis Chrome (« Installer l’application »). Contrôle dans chrome://webapks. Le menu peut aussi la ranger sous « Plus ».",
                'm_share_transmitted' => 'L’application source n’a peut-être transmis qu’un texte sans lien. Réessaie depuis Chrome (Partager une page web).',
                'm_share_choose' => 'Note l’écran obtenu (connexion demandée ? erreur ?) et joins ce rapport.',
                'm_share_loop' => 'Aucune Boucle proposée : tu n’es membre d’aucune Boucle où la publication est autorisée.',
            ],
        ],

        'report' => [
            'copy' => 'Copier le rapport de diagnostic',
            'copied' => 'Rapport copié. Colle-le dans ton message à l’équipe.',
            'copy_failed' => 'Copie impossible ici : sélectionne le texte ci-dessous et copie-le.',
            'title' => "Rapport de diagnostic PWA {$appName}",
            'date' => 'Date',
            'environment' => 'Environnement',
            'version' => 'Version applicative',
            'platform' => 'Plateforme',
            'install_mode' => 'Mode d’installation détecté',
            'mode_standalone' => 'application installée (standalone)',
            'mode_browser' => 'navigateur',
            'causes' => 'Causes probables et étapes suivantes',
            'no_cause' => 'Aucune anomalie mesurée.',
            'unknown' => 'inconnue',
        ],
    ],
];
