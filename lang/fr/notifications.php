<?php

return [
    // Le Centre
    'title' => 'Mes notifications',
    'subtitle' => 'Ce que BouclePro a voulu te signaler.',

    // Les filtres
    'filter_all' => 'Toutes',
    'filter_unread' => 'Non lues',

    // Les actions
    'mark_read' => 'Marquer comme lu',
    'mark_all_read' => 'Tout marquer comme lu',
    'mark_unread' => 'Marquer comme non lue',

    // Les etats vides — DEUX, et c'est voulu. Une page vide et un filtre vide
    // ne disent pas la meme chose : la premiere dit « rien ne vous attend »,
    // la seconde « rien ICI, mais ailleurs oui ». Les confondre laisserait
    // croire a une boite vide alors qu'elle ne l'est pas.
    'empty_title' => 'Aucune notification',
    'empty_body' => 'Tu seras prévenu ici quand quelque chose te concernera.',
    'filter_empty_title' => 'Tout est lu',
    'filter_empty_body' => 'Aucune notification non lue pour le moment.',

    // L'etat de lecture
    'target_unreachable' => "Cet élément n'est plus accessible.",
    'open' => 'Ouvrir',
    'unread_badge' => 'Non lue',
    // TASK-1934 C2 — l'etat apres le geste, sans recharger la page.
    'read_badge' => 'Lu',
    'all_read' => 'Toutes lues',

    // Les libelles par cle du catalogue. Les points de la cle deviennent des
    // tirets bas : `loop.invitation` -> `keys.loop_invitation`.
    'preferences_title' => 'Réglages des notifications',
    'preferences_subtitle' => 'Choisis ce que BouclePro t\'envoie.',
    'preferences_save' => 'Enregistrer',
    'preferences_saved' => 'Tes réglages ont été enregistrés.',
    'preferences_mandatory' => 'Toujours active',

    /*
     * TASK-1746 (CDC §7A) — les sections de l'ecran, nommees par ce que
     * l'evenement DEMANDE a la personne, jamais par l'objet technique dont il
     * parle. « Boucles » et « Blog » auraient classe par domaine ; ici on
     * repond a « pourquoi suis-je prevenu, et que dois-je en faire ».
     *
     * La troisieme est provisionnee pour le §9.2 et reste vide : une section
     * sans cle eligible n'est pas affichee.
     */
    'intentions' => [
        'sollicitation_directe' => [
            'title' => 'Quand on me sollicite',
            'hint' => 'Ce qui t\'est adressé personnellement et attend une réponse de ta part.',
        ],
        'changements' => [
            'title' => 'Invitations et changements',
            'hint' => 'Ce qui te concerne sans rien exiger : on te tient au courant.',
        ],
        'sollicitation_pertinente' => [
            'title' => 'Sollicitations pertinentes',
            // TASK-1747 — elargi : la section n'est plus seulement celle du
            // matching a venir, elle porte des maintenant les demandes
            // publiees dans les Boucles dont on est membre.
            'hint' => 'Les demandes auxquelles tu pourrais répondre : celles de tes Boucles, et celles qui correspondent à ce que tu sais faire.',
        ],
    ],
    'preferences_mandatory_hint' => 'Cette notification t\'est adressée personnellement et appelle une réponse : elle ne peut pas être désactivée.',

    // TASK-1775 (CDC B1) — les reglages COLLECTIFS, Boucle par Boucle. Place
    // AVANT le reste de l'ecran : c'est la premiere decision, « de quelle
    // Boucle je veux entendre parler ».
    'loops' => [
        'title' => 'Mes Boucles',
        'hint' => 'Les demandes d\'aide publiées dans tes Boucles se règlent Boucle par Boucle.',
        'master_label' => 'Recevoir les notifications',
        'empty_message' => 'Tu n\'as pas encore rejoint de Boucle. Rejoins-en une pour participer aux entraides et recevoir les demandes d\'aide.',
        'join_cta' => 'Rejoindre une boucle',
    ],
    'preferences_link' => 'Réglages',
    'preferences_back' => 'Mes notifications',
    'channel_in_app' => "Dans l'application",
    'channel_email' => 'Par email',
    // TASK-1740 — troisieme canal. Le libelle nomme l'APPAREIL, pas la
    // technique : « web push » ne veut rien dire pour la personne qui regle.
    // TASK-1775 (demande Cyril, 07/11) — remplace "Sur mes appareils" :
    // nomme l'APPLICATION installee, pas l'appareil physique.
    'channel_web_push' => 'Sur l\'application téléchargée',

    // TASK-1740 — les textes qui partent sur un ecran VERROUILLE.
    //
    // TASK-1920 — la regle du CDC 6.4 (« aucun nom de personne, aucun
    // extrait, aucun nom de Boucle confidentielle ») est REMPLACEE par
    // l'arbitrage de Cyril du 28/11 : le PRENOM de l'acteur et le NOM de la
    // Boucle (meme privee) apparaissent, AUCUN contenu. Ces textes nommes
    // vivent dans `push_named` ; `push_title` et `push_body` ci-dessous
    // restent GENERIQUES : ils servent de repli quand l'acteur est absent ou
    // desactive. Le livreur en decide — voir `NotificationPushText`.
    'push_title_fallback' => 'BouclePro',
    'push_body_generic' => 'Touche pour voir.',
    /*
     * TASK-1744 — un CORPS par evenement.
     *
     * « Touchez pour voir » ne disait rien que le titre ne disait
     * deja. Il reste le dernier recours, pour une cle qui n'aurait
     * pas sa phrase.
     *
     * TASK-1920 — ces phrases ne servent plus que de REPLI, quand le
     * texte nomme (`push_named`) ne peut pas etre rempli ; et meme
     * alors, si la Boucle est connue (publique ou privee), le livreur
     * met son NOM a la place, qui est ce que la personne cherche.
     */
    // TASK-1942 — ce qui a été commenté, dans le courriel de mention (`{{ content_type }}`).
    'comment_mention_type' => [
        'article' => 'l’article',
        'request' => 'la demande d’aide',
        'service' => 'la proposition d’aide',
        'feed' => 'la publication du Flux',
    ],

    'push_body' => [
        'loop_poll_created' => 'Ouvre BouclePro pour voter.',
        'loop_article_published' => 'Ouvre BouclePro pour lire l\'article.',
        'loop_dossier_file_uploaded' => 'Ouvre BouclePro pour voir les fichiers.',
        'loop_roadmap_item_created' => 'Ouvre BouclePro pour voir la Roadmap.',
        'loop_roadmap_item_moved' => 'Ouvre BouclePro pour voir la Roadmap.',
        'loop_journal_entry_created' => 'Ouvre BouclePro pour lire le Journal.',
        // TASK-1879
        'loop_watch_item_created' => 'Ouvre BouclePro pour lire la veille.',
        'loop_mention_created' => 'Ouvre BouclePro pour lire le message.',
        'loop_invitation' => 'Ouvre BouclePro pour répondre.',
        'loop_member_added' => 'Tu peux maintenant y participer.',
        'loop_join_request_accepted' => 'Tu peux maintenant y participer.',
        'blog_comment_created' => 'Ouvre l’article pour lire le commentaire.',
        // TASK-1786 — GENERIQUE a dessein. Le CDC T1786 §9 proposait « Marie a
        // commente votre proposition d'entraide » ; la doctrine du depot, posee
        // par le CDC notifications §6.4/6.5 et redite dans
        // `NotificationCenterController`, veut l'inverse : un Push s'affiche sur
        // un ECRAN VERROUILLE, et nommer la personne y exposerait l'entraide de
        // quelqu'un a qui passe devant le telephone. Le fait se raconte en
        // entier dans `keys_named`, qui n'est lisible qu'authentifie.
        'entraide_comment_created' => 'Ouvre BouclePro pour lire la suggestion.',
        'blog_co_author_added' => 'Ouvre l’article pour commencer.',
        'blog_todo_assigned' => 'Ouvre l’article pour voir la tâche.',

        // TASK-1747 — ne nomme NI la Boucle NI la personne : une demande
        // d'aide peut etre posee dans une Boucle privee, et le corps d'un
        // Push s'affiche sur un ecran verrouille.
        'loop_help_request_created' => 'Ouvre BouclePro pour voir si tu peux aider.',

        // TASK-1751 — ni la personne, ni le titre de l'annonce.
        'transaction_proposal_created' => 'Ouvre BouclePro pour voir la proposition.',
        // TASK-1885 C5 — ecran verrouille : ni nom, ni extrait.
        'conversation_private_received' => 'Ouvre BouclePro pour lire la conversation.',
        // TASK-1931 C5 — repli sans acteur.
        'conversation_private_reaction' => 'Ouvre BouclePro pour voir.',
        'loop_reaction_created' => 'Ouvre BouclePro pour voir.',
        'loop_join_request_created' => 'Ouvre BouclePro pour répondre.',
        'loop_help_request_relay_pending' => 'Ouvre BouclePro pour la valider.',
        'feed_post_reaction_created' => 'Ouvre le Flux pour voir.',

        // TASK-1802 — ni la Boucle ni l'Evenement : un Push s'affiche sur un
        // ecran VERROUILLE, et la Boucle peut etre privee.
        'loop_event_created' => 'Ouvre BouclePro pour voir les details.',

        // TASK-1810 — ni la personne, ni le contexte de l'item : un Push
        // s'affiche sur un ecran VERROUILLE, meme doctrine que ses voisines.
        'feed_post_comment_created' => 'Ouvre le Flux pour lire le commentaire.',
        'feed_post_mention_created' => 'Ouvre le Flux pour lire l’annonce.',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'Ouvre BouclePro pour lire le commentaire.',
        'blog_post_mention_created' => 'Ouvre BouclePro pour lire l’article.',
        'entraide_comment_mention_created' => 'Ouvre BouclePro pour lire le commentaire.',
        'feed_comment_mention_created' => 'Ouvre le Flux pour lire le commentaire.',
    ],

    'push_title' => [
        'loop_poll_created' => 'Un nouveau sondage dans ta Boucle',
        'loop_article_published' => 'Un nouvel article dans ta Boucle',
        'loop_dossier_file_uploaded' => 'Nouveaux fichiers dans ta Boucle',
        'loop_roadmap_item_created' => 'Une nouvelle action dans la Roadmap',
        'loop_roadmap_item_moved' => 'Une action de la Roadmap avance',
        'loop_journal_entry_created' => 'Une nouvelle entrée dans le Journal',
        // TASK-1879
        'loop_watch_item_created' => 'Une nouvelle veille dans ta Boucle',
        // TASK-1772 — texte GENERIQUE (repli de `push_named`, TASK-1920) :
        // le corps porte le nom de la Boucle quand elle est connue.
        'loop_mention_created' => 'On t’a mentionné',
        'loop_invitation' => 'Une invitation t’attend',

        // TASK-1751 — ni le nom de la personne, ni le titre de l'annonce :
        // ce texte s'affiche sur un écran VERROUILLÉ (CDC §6.4/6.5).
        'transaction_proposal_created' => 'On répond à ta demande d’aide',
        'conversation_private_received' => 'Tu as reçu un message privé',
        'conversation_private_reaction' => 'Quelqu’un a réagi à ton message',
        'loop_reaction_created' => 'Quelqu’un a réagi à ton message',
        'loop_join_request_created' => 'Une demande pour rejoindre ta Boucle',
        'loop_help_request_relay_pending' => 'Une demande d’aide attend ta validation',
        'feed_post_reaction_created' => 'Quelqu’un a réagi à ton annonce',
        'loop_member_added' => 'Tu as rejoint une Boucle',
        'loop_join_request_accepted' => 'Ta demande a été acceptée',

        // TASK-1744 — la quatrième clé ouverte au Push. Le titre ne nomme pas
        // l'article : un brouillon co-écrit n'a aucune raison de s'afficher
        // devant n'importe qui.
        'blog_comment_created' => 'Un nouveau commentaire sur ton article',
        'blog_co_author_added' => 'On t’associe à un article',
        'blog_todo_assigned' => 'Une tâche t’est confiée',

        // TASK-1786 — le titre exact du CDC §9, qui ne nomme ni la personne ni
        // l'annonce : il est donc compatible avec l'ecran verrouille.
        'entraide_comment_created' => 'Nouvelle suggestion sur ton entraide',

        // TASK-1747 — le canal est ETEINT par defaut, mais le libelle doit
        // exister : la garde de coherence l'exige des qu'un canal est
        // declare, et l'oublier ferait rougir le jour de l'ouverture.
        'loop_help_request_created' => 'Une demande d’aide dans ta Boucle',

        // TASK-1802 — meme doctrine que sa voisine ci-dessus : ni la Boucle,
        // ni l'Evenement, un Push s'affichant sur un ecran verrouille.
        'loop_event_created' => 'Un nouvel évènement dans ta Boucle',

        // TASK-1810 — meme doctrine : ni la personne, ni le contexte de
        // l'item, sur un ecran verrouille.
        'feed_post_comment_created' => 'Nouveau commentaire sur le Flux',
        'feed_post_mention_created' => 'On t’a identifié sur le Flux',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'On t’a mentionné dans un commentaire',
        'blog_post_mention_created' => 'On t’a mentionné dans un article',
        'entraide_comment_mention_created' => 'On t’a mentionné dans un commentaire',
        'feed_comment_mention_created' => 'On t’a mentionné dans un commentaire',
    ],

    /*
     * TASK-1920 — les Push facon WhatsApp (arbitrage de Cyril, 28/11).
     *
     * Pour une Boucle, le titre dit « Prenom · Boucle » et le corps dit
     * l'action, comme un groupe WhatsApp. Seules variables permises :
     * `:prenom`, `:loop` et `:count` (`NotificationPushText::
     * VARIABLES_PERMISES`, garde de test) — JAMAIS un titre, un extrait ou
     * un nom de fichier. Une variante absente ou une variable introuvable
     * fait retomber le Push sur `push_title` / `push_body`.
     */
    'push_named' => [
        'conversation_private_received' => ['title' => ':prenom', 'body' => ':preview'],
        // TASK-1931 C5 (decision D3) — « Cyril a réagi 👍 à « … » ».
        'conversation_private_reaction' => ['title' => ':prenom', 'body' => 'A réagi :reaction à « :preview »'],
        'loop_reaction_created' => ['title' => ':prenom · :loop', 'body' => 'A réagi :reaction à « :preview »'],
        'loop_join_request_created' => ['title' => ':prenom · :loop', 'body' => 'Demande à rejoindre ta Boucle'],
        'loop_help_request_relay_pending' => ['title' => ':prenom · :loop', 'body' => 'Demande d’aide à valider'],
        'feed_post_reaction_created' => ['title' => ':prenom', 'body' => 'A réagi :reaction à ton annonce : « :preview »'],
        // TASK-1931 C2 — au moins deux messages non lus dans la meme conversation.
        'conversation_private_grouped' => [
            'title' => ':prenom',
            'body' => ':count nouveaux messages : :preview',
            'body_count' => '{1} :count nouveau message : :preview|[2,*] :count nouveaux messages : :preview',
        ],
        'loop_mention_created' => ['title' => ':prenom · :loop', 'body' => ':preview'],
        // TASK-1797 — mention collective : personne n'a ete appele nommement.
        'loop_mention_all_created' => ['title' => ':prenom · :loop', 'body' => 'À tous : :preview'],
        'loop_invitation' => ['title' => ':prenom t’invite dans « :loop »', 'body' => 'Touche pour répondre.'],
        'loop_member_added' => ['title' => ':prenom t’a ajouté à « :loop »', 'body' => 'Tu peux maintenant y participer.'],
        'loop_join_request_accepted' => ['title' => 'Bienvenue dans « :loop »', 'body' => ':prenom a accepté ta demande.'],
        // Reponse a une DEMANDE : la personne offre son aide.
        'transaction_proposal_created' => ['title' => ':prenom peut t’aider', 'body' => 'Touche pour voir sa proposition.'],
        // Reponse a une PROPOSITION : la personne sollicite la votre.
        'transaction_proposal_created_service' => ['title' => ':prenom répond à ta proposition d’aide', 'body' => 'Touche pour voir sa demande.'],
        'entraide_comment_created_request' => ['title' => ':prenom a commenté ta demande d’aide', 'body' => ':preview'],
        'entraide_comment_created_service' => ['title' => ':prenom a commenté ta proposition d’aide', 'body' => ':preview'],
        'blog_comment_created' => ['title' => ':prenom a commenté ton article', 'body' => ':preview'],
        'blog_co_author_added' => ['title' => ':prenom t’invite à co-écrire un article', 'body' => 'Touche pour commencer.'],
        // Canal Push ferme pour cette cle a ce jour : le texte est pret.
        'blog_todo_assigned' => ['title' => ':prenom te confie une tâche', 'body' => 'Dans un article en cours d’écriture.'],
        'feed_post_comment_created' => ['title' => ':prenom a commenté ta publication', 'body' => ':preview'],
        'feed_post_mention_created' => ['title' => ':prenom t’a identifié dans le Flux', 'body' => ':preview'],
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => ['title' => ':prenom t’a mentionné dans un commentaire', 'body' => ':preview'],
        'blog_post_mention_created' => ['title' => ':prenom t’a mentionné dans un article', 'body' => 'Touche pour lire l’article.'],
        'entraide_comment_mention_created' => ['title' => ':prenom t’a mentionné dans un commentaire', 'body' => ':preview'],
        'feed_comment_mention_created' => ['title' => ':prenom t’a mentionné dans un commentaire', 'body' => ':preview'],
        'loop_help_request_created' => ['title' => ':prenom · :loop', 'body' => 'Demande de l’aide : :preview'],
        'loop_event_created' => ['title' => ':prenom · :loop', 'body' => 'Propose un évènement : :preview'],
        'loop_poll_created' => ['title' => ':prenom · :loop', 'body' => 'Lance un sondage : :preview'],
        'loop_article_published' => ['title' => ':prenom · :loop', 'body' => 'Publie un article : :preview'],
        // Un NOMBRE est permis, jamais un nom de fichier.
        'loop_dossier_file_uploaded' => [
            'title' => ':prenom · :loop',
            'body' => 'A déposé des fichiers : :preview',
            'body_count' => '{1} A déposé un fichier : :preview|[2,*] A déposé :count fichiers : :preview',
        ],
        'loop_roadmap_item_created' => ['title' => ':prenom · :loop', 'body' => 'Ajoute une action : :preview'],
        'loop_roadmap_item_moved' => ['title' => ':prenom · :loop', 'body' => 'Fait avancer une action : :preview'],
        'loop_journal_entry_created' => ['title' => ':prenom · :loop', 'body' => 'Écrit dans le Journal : :preview'],
        'loop_watch_item_created' => ['title' => ':prenom · :loop', 'body' => 'Partage une veille : :preview'],
        // TASK-1931 C3 bis — au moins deux faits de la meme cle non lus dans la meme Boucle.
        'loop_activity_grouped' => [
            'title' => ':loop',
            'body' => ':count nouveautés',
            'body_count' => '{1} :count nouveauté|[2,*] :count nouveautés',
        ],
    ],

    'keys' => [
        // TASK-1916 C4 — envoi d'une demande d'aide dans une Boucle, soumis a validation.
        'loop_help_request_relay_pending' => 'Une demande d’aide attend ta validation pour ta Boucle',
        'loop_help_request_relay_approved' => 'Ta demande d’aide a été envoyée dans la Boucle',
        'loop_help_request_relay_rejected' => 'Ta demande d’aide n’a pas été envoyée dans la Boucle',
        'loop_poll_created' => 'Un nouveau sondage a été posé',
        'loop_article_published' => 'Un nouvel article a été publié',
        'loop_dossier_file_uploaded' => 'Des fichiers ont été déposés',
        'loop_roadmap_item_created' => 'Une action a été ajoutée à la Roadmap',
        'loop_roadmap_item_moved' => 'Une action de la Roadmap a avancé',
        'loop_journal_entry_created' => 'Une entrée a été écrite dans le Journal',
        // TASK-1879
        'loop_watch_item_created' => 'Une nouvelle veille a été partagée',
        'loop_mention_created' => 'On t’a mentionné dans une Boucle',
        // TASK-1761 — la DEMANDE, cote proprietaire. Ses deux voisines
        // portent la DECISION et vont au demandeur.
        'loop_join_request_created' => 'Quelqu’un demande à rejoindre ta Boucle',
        // TASK-1702
        'blog_co_author_added' => 'On t’a ajouté comme co-auteur d’un article',
        'blog_todo_assigned' => 'Une tâche d’article t’est confiée',

        // TASK-1697
        'blog_comment_created' => 'Un nouveau commentaire sur ton article',

        // TASK-1786 — le libelle que le CDC §6 demande pour « Reglages des
        // notifications », et qui sert aussi de repli dans le Centre quand
        // l'annonce n'a pas pu etre nommee.
        'entraide_comment_created' => 'Commentaires sur mes propositions et demandes d’aide',
        'loop_invitation' => 'Invitation à rejoindre une Boucle',
        'loop_member_added' => 'Ajout à une Boucle',

        // TASK-1747 (CDC §8.1)
        'loop_help_request_created' => 'Une demande d’aide a été publiée',

        // TASK-1751 — le libellé ne dit pas « service » ou « demande » :
        // une seule clé sert les deux sens de l'échange, et le fait vu du
        // destinataire est le même — on répond à SON annonce.
        'transaction_proposal_created' => 'Quelqu’un répond à ta demande ou proposition d’aide',
        // TASK-1885 C5 — libelle du reglage demande par Cyril.
        'conversation_private_received' => 'Recevoir un message privé',
        'conversation_private_reaction' => 'Une réaction à ton message privé',
        'loop_reaction_created' => 'Une réaction à ton message dans une Boucle',

        // TASK-1381 — deux libellés, parce que ce sont deux faits. Le membre
        // doit savoir ce qui lui est arrivé sans avoir à ouvrir quoi que ce soit.
        'loop_join_request_accepted' => 'Ta demande d’adhésion a été acceptée',
        'loop_join_request_rejected' => 'Ta demande d’adhésion n’a pas été retenue',

        // TASK-1802 (demande Cyril) — un nouvel évènement proposé dans une Boucle.
        'loop_event_created' => 'Un nouvel évènement a été proposé',

        // TASK-1810 (demande Cyril, 12/11) — on a commente ou réagi à un item du Flux.
        'feed_post_comment_created' => 'Commentaires sur mes items du Flux',
        'feed_post_mention_created' => 'Mentions dans les annonces du Flux',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'Je suis mentionné dans un commentaire d’article',
        'blog_post_mention_created' => 'Je suis mentionné dans un article',
        'entraide_comment_mention_created' => 'Je suis mentionné dans un commentaire de demande ou de proposition d’aide',
        'feed_comment_mention_created' => 'Je suis mentionné dans un commentaire du Flux',
        'feed_post_reaction_created' => 'Réactions sur mes items du Flux',
    ],

    /*
     * TASK-1725 (demande Cyril, 29/10) — les MEMES faits, en nommant la Boucle.
     *
     * « Ajout a une Boucle » ne disait pas LAQUELLE : un membre de plusieurs
     * Boucles devait ouvrir pour savoir de quoi on lui parlait, ce que le
     * libelle existe precisement pour lui epargner.
     *
     * Un groupe SEPARE, et non un `:loop` ajoute au groupe `keys` : le nom
     * n'est pas toujours connu au rendu — Boucle supprimee, ou d'un autre
     * tenant — et une phrase a trou qui recevrait une chaine vide donnerait
     * « Ajout a la Boucle «  » ». Les deux formes coexistent donc, et la vue
     * choisit selon ce qu'elle a. `keys` reste la forme sans objet.
     *
     * Les cles ici sont un SOUS-ENSEMBLE de `keys` : seules les notifications
     * dont l'OBJET peut etre nomme en ont une.
     *
     * TASK-1757 — ce n'etait « une Boucle » que jusqu'ici. Une entraide se
     * nomme aussi (prenom, titre de l'annonce, temps), et le parametre n'est
     * donc plus toujours `:loop` : la vue passe la carte de parametres que le
     * controleur a pu resoudre, quelle qu'elle soit.
     */
    'keys_named' => [
        // TASK-1916 C4 — nommees UNIQUEMENT ici (Centre authentifie).
        'loop_help_request_relay_pending' => 'Une demande d’aide attend ta validation pour la Boucle « :loop »',
        'loop_help_request_relay_approved' => 'Ta demande d’aide a été envoyée dans la Boucle « :loop »',
        'loop_help_request_relay_rejected' => 'Ta demande d’aide n’a pas été retenue pour la Boucle « :loop »',
        'loop_poll_created' => 'Un nouveau sondage a été posé dans la Boucle « :loop »',
        'loop_article_published' => 'Un nouvel article a été publié dans la Boucle « :loop »',
        'loop_dossier_file_uploaded' => 'Des fichiers ont été déposés dans la Boucle « :loop »',
        'loop_roadmap_item_created' => 'Une action a été ajoutée à la Roadmap de la Boucle « :loop »',
        'loop_roadmap_item_moved' => 'Une action de la Roadmap a avancé dans la Boucle « :loop »',
        'loop_journal_entry_created' => 'Une entrée a été écrite dans le Journal de la Boucle « :loop »',
        // TASK-1879
        'loop_watch_item_created' => 'Une nouvelle veille a été partagée dans la Boucle « :loop »',
        // TASK-1772 — nommee UNIQUEMENT ici : le Centre est derriere
        // l'authentification. `push_title` et le sujet d'email restent
        // generiques (ecran verrouille, apercu de boite mail).
        'loop_mention_created' => '« :prenom » t’a mentionné dans la Boucle « :loop »',
        // TASK-1797 — cle DISTINCTE, et non une reecriture de celle du
        // dessus : une mention collective ne vous a pas nommement appele,
        // le dire ainsi serait une interpellation nominative abusive. Meme
        // `notification_key` (`loop.mention.created`), meme destinataire,
        // meme evenement — seul le TEXTE change, lu par
        // `sujetsDesMentions()` quand le message porte `mention_all`.
        'loop_mention_all_created' => '« :prenom » a mentionné tous les membres de la Boucle « :loop »',
        // TASK-1757 — nommee UNIQUEMENT ici : la liste en-appli est derriere
        // l'authentification. `push_title` et le sujet d'email restent
        // generiques (ecran verrouille, apercu de boite mail).
        'transaction_proposal_created' => ':prenom répond à « :titre » — :temps',
        // TASK-1885 C5 — nomme UNIQUEMENT ici (Centre authentifie).
        'conversation_private_received' => ':prenom t’a envoyé un message privé',
        'conversation_private_reaction' => ':prenom a réagi à ton message',
        'loop_reaction_created' => ':prenom a réagi à ton message',
        // TASK-1786 — nommee UNIQUEMENT ici, meme doctrine que ses voisines : le
        // Centre est derriere l'authentification. C'est le texte du CDC §7, et
        // `:type` porte « proposition d'entraide » ou « demande d'aide », resolu
        // par le controleur — ce qui permet a UNE cle de servir les deux.
        'entraide_comment_created' => ':prenom a commenté ta :type « :titre »',
        'loop_invitation' => 'Invitation à rejoindre la Boucle « :loop »',
        'loop_member_added' => 'Ajout à la Boucle « :loop »',
        'loop_join_request_accepted' => 'Ta demande d’adhésion à « :loop » a été acceptée',
        'loop_join_request_rejected' => 'Ta demande d’adhésion à « :loop » n’a pas été retenue',

        // TASK-1775 (CDC C4) — nommee UNIQUEMENT ici, meme doctrine que ses
        // voisines : le Centre est derriere l'authentification, `push_title`
        // reste generique (ecran verrouille).
        'loop_help_request_created' => 'Une demande d’aide a été publiée dans la Boucle « :loop »',

        // TASK-1802 — nommee UNIQUEMENT ici, meme raisonnement que sa voisine.
        'loop_event_created' => 'Un nouvel évènement a été proposé dans la Boucle « :loop »',
    ],

    // TASK-1725 — « Ouvrir » ne disait pas quoi. Le libelle depend donc de
    // l'objet : une notification de Boucle mene a une Boucle, et le dire evite
    // au membre de deviner ou le bouton l'emmene.
    'open_loop' => 'Ouvrir la Boucle',

    // Repli quand une cle du catalogue n'a pas encore de libelle. Il ne doit
    // jamais afficher la cle technique : elle ne veut rien dire pour un membre.
    // TASK-1772 — un message peut n'etre QU'une photo : `loop_messages.body`
    // est alors vide, et le bloc de citation du courriel aurait l'air casse.
    'mention_email_excerpt_empty' => '(message sans texte)',

    'key_fallback' => 'Notification',

    /*
    |--------------------------------------------------------------------------
    | Emails de notification (TASK-1378)
    |--------------------------------------------------------------------------
    |
    | Le sous-tableau est nomme d'apres la cle du catalogue, POINTS REMPLACES :
    | `loop.invitation` devient `loop_invitation`. Un point y serait lu comme
    | une hierarchie de groupes par le resolveur de traductions, et la cle
    | deviendrait introuvable pour une raison sans rapport avec son contenu.
    |
    | `:url` est rendu DEUX FOIS par le livreur : avec la vraie adresse pour
    | l'envoi, avec un marqueur expurge pour l'archivage. Ne pas construire de
    | lien en dur ici : ce sont ces deux rendus qui protegent le jeton.
    |
    */
    'blog_comment_email_excerpt_empty' => '(commentaire sans texte)',
    // TASK-1786 — meme repli pour un commentaire d'entraide sans texte.
    'entraide_comment_email_excerpt_empty' => '(commentaire sans texte)',
    // TASK-1810 — meme repli pour un commentaire de Flux sans texte.
    'feed_post_comment_email_excerpt_empty' => '(commentaire sans texte)',

    'email' => [
        // TASK-1772 — REPLI. Le rendu passe normalement par le gabarit
        // administrable `loop_mention_created` ; ceci ne sert que si le
        // gabarit est desactive ou absent.
        // TASK-1784 — REPLI. Le rendu passe normalement par le gabarit
        // administrable `blog_comment_created` ; ceci ne sert que si le
        // gabarit est desactive ou absent.
        //
        // `:url`, `:reglages`, `:titre` et `:extrait` restent des JETONS.
        // Une adresse en dur ici echapperait a l'expurgation du livreur et
        // finirait telle quelle dans `email_logs` — garde
        // `TASK1379…::test_every_email_body_uses_the_url_placeholder`.
        // TASK-1786 — REPLI de langue. Le gabarit qui fait foi est
        // l'administrable `entraide_comment_created` (seeder + migration) ; ceci
        // ne sert que s'il manque. Sujet GENERIQUE : un apercu de boite mail se
        // lit sans deverrouiller, meme doctrine que `push_title`.
        // TASK-1808 §6 — REPLI. Le gabarit qui fait foi est l'administrable
        // `entraide_evaluation_invite` (seeder + migration) ; ceci ne sert
        // que s'il manque. `:aidant` et `:url` restent des JETONS, meme
        // regle que les reprs ci-dessus.
        'entraide_evaluation_invite' => [
            'subject' => 'Un petit retour sur l’aide reçue ?',
            'body' => '<p>Bonjour,</p><p>Ton entraide avec :aidant est terminée.</p><p>Tu peux lui laisser une évaluation.</p><p><a href=":url">Laisser une évaluation</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Merci de faire vivre l’entraide sur BouclePro.</p>',
        ],

        // TASK-1809 §4 — REPLI. Le gabarit qui fait foi est l'administrable
        // `entraide_review_received` (seeder + migration) ; ceci ne sert que
        // s'il manque. `:aide`, `:etoiles`, `:note`, `:commentaire` restent
        // des JETONS, meme regle que les reprs ci-dessus.
        // TASK-1905 — repli si le gabarit global est absent.
        'child_safety_report_alert' => [
            'subject' => '[:app] Signalement prioritaire à examiner',
            'body' => '<p>Un nouveau signalement « Sécurité des enfants » a été enregistré le :date dans l’organisation <strong>:org</strong>. Il ne contient ici ni son contenu, ni l’identité de son auteur.</p><p><a href=":url">Ouvrir les signalements en attente</a></p>',
        ],

        'entraide_review_received' => [
            'subject' => ':aide t’a laissé une évaluation !',
            'body' => '<p>Bonjour,</p><p>:aide t’a laissé une évaluation pour ton entraide.</p><p style="font-size:20px;letter-spacing:2px">:etoiles <span style="font-size:14px;color:#777">(:note)</span></p><p>:commentaire</p><p>Merci de faire vivre l’entraide sur BouclePro.</p>',
        ],

        'entraide_comment_created' => [
            'subject' => 'Un membre a commenté ton entraide',
            'body' => '<p>Bonjour,</p><p>Un membre a laissé un commentaire sur ton entraide.</p><p><a href=":url">Voir le commentaire</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Un commentaire n’engage rien : ni entraide engagée, ni acceptation d’aide, ni temps promis.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],

        // TASK-1934 C4.c — repli du modèle `blog_comment_by_user`, même doctrine que ci-dessus.
        'blog_comment_by_user' => [
            'subject' => 'On a répondu à ton commentaire',
            'body' => '<p>Bonjour,</p><p>Une personne a répondu à ton commentaire sur <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Lire et répondre</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Rien ne presse : tu réponds quand tu le souhaites.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],

        'blog_comment_created' => [
            'subject' => 'On a commenté ton article',
            'body' => '<p>Bonjour,</p><p>Une personne a laissé un commentaire sur ton article <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Lire le commentaire</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Rien ne presse : le commentaire t’attend, tu y répondras quand tu voudras.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],

        // TASK-1810 — repli, meme doctrine : `:prenom` (le prénom du
        // commentateur), `:contexte` (ce qui est affiché dans le Flux) et
        // `:extrait` (le texte du commentaire) restent des JETONS, jamais
        // une adresse en dur.
        'feed_post_comment_created' => [
            'subject' => 'Commentaire sur le flux',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> vient de commenter le flux à propos d’un sujet qui te concerne : <strong>:contexte</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Voir dans le Flux</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Rien ne presse : tu n’as pas besoin de te connecter pour en prendre connaissance.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        // TASK-1880 — repli du gabarit `feed_post_mention_created` : `:prenom`,
        // `:message`, `:url` et `:reglages` restent des JETONS.
        // TASK-1884 #1 — repli du gabarit `blog_co_author_added` : `:prenom`, `:titre`,
        // `:url` et `:reglages` restent des JETONS.
        // TASK-1884 #7 — repli du gabarit `blog_todo_assigned` (jetons :tache, :titre_court, :titre, :prenom, :date, :url, :reglages).
        'blog_todo_assigned' => [
            'subject' => ':tache sur « :titre_court »',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a confié une tâche sur l’article <strong>:titre</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:tache</blockquote><p>Tâche saisie le :date.</p><p><a href=":url">Ouvrir l’article</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'blog_co_author_added' => [
            'subject' => ':prenom t’a nommé co-auteur d’un article',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a nommé co-auteur d’un article : <strong>:titre</strong>.</p><p>Voici le lien de cet article :</p><p><a href=":url">Ouvrir l’article</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        // TASK-1942 — repli du gabarit global `comment_mention_created` (une entrée par clé du catalogue) : `:prenom`, `:titre`, `:extrait`, `:url` et `:reglages` restent des JETONS.
        // TASK-1950 C10 — repli du gabarit `blog_post_mention_created`.
        'blog_post_mention_created' => [
            'subject' => ':prenom t’a mentionné dans « :titre »',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a mentionné dans l’article <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:resume</blockquote><p>Catégorie : :categorie<br>Boucles : :boucles</p><p><a href=":url">Consulter l’article</a></p>',
        ],
        'blog_comment_mention_created' => [
            'subject' => ':prenom t’a mentionné dans un commentaire',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a mentionné dans un commentaire sur <strong>:titre</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Voir le commentaire</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'entraide_comment_mention_created' => [
            'subject' => ':prenom t’a mentionné dans un commentaire',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a mentionné dans un commentaire sur <strong>:titre</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Voir le commentaire</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'feed_comment_mention_created' => [
            'subject' => ':prenom t’a mentionné dans un commentaire',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a mentionné dans un commentaire sur <strong>:titre</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Voir le commentaire</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'feed_post_mention_created' => [
            'subject' => ':prenom t’a identifié sur le Flux',
            'body' => '<p>Bonjour,</p><p><strong>:prenom</strong> t’a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:message</blockquote><p><a href=":url">Voir l’annonce dans le Flux</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'loop_mention_created' => [
            'subject' => 'On t’a mentionné dans une Boucle',
            // TASK-1772 (recette 06/11) — `:extrait` porte le message, et
            // `:reglages` le lien de desabonnement. Les DEUX restent des
            // jetons : une adresse en dur ici echapperait a l'expurgation du
            // livreur et finirait telle quelle dans `email_logs` (garde
            // `TASK1379…::test_every_email_body_uses_the_url_placeholder`).
            'body' => '<p>Bonjour,</p><p>Une personne t’a mentionné dans un message d’une Boucle.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Lire le message</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Rien ne presse : le message t’attend, tu le liras quand tu voudras.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        // TASK-1797 — REPLI de la mention COLLECTIVE. Sert uniquement si le
        // gabarit administrable `loop_mention_all_created` est absent ou
        // desactive ; le rendu normal passe par lui (seeder + migration).
        // Le texte ne dit jamais « vous a mentionné » : personne ne vous a
        // nommement appele.
        'loop_mention_all_created' => [
            'subject' => 'On a mentionné tous les membres d’une Boucle',
            'body' => '<p>Bonjour,</p><p>Une personne a mentionné tous les membres d’une Boucle dont tu fais partie.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Lire le message</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p><p>Rien ne presse : le message t’attend, tu le liras quand tu voudras.</p><p>À bientôt,<br>L’équipe BouclePro</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
        'loop_join_request_created' => [
            'subject' => 'Quelqu’un demande à rejoindre ta Boucle',
            'body' => '<p>Bonjour,</p>'
                .'<p>Une personne demande à rejoindre une Boucle dont tu es responsable.</p>'
                .'<p><a href=":url">Voir la demande</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L’équipe BouclePro</p>',
        ],
        // TASK-1751 — REPLI. Le rendu passe normalement par le gabarit
        // administrable `transaction_proposal_created` ; ce texte sert si
        // le gabarit est absent ou désactivé. La suite de cohérence
        // l'exige dès que le canal `email` est déclaré.
        // TASK-1885 C5 — exige par la suite de coherence (canal email declare).
        // Jamais employe en pratique : l'email part par `SendNewMessageReceivedEmail`
        // (gabarit `private_message_received`), le canal n'etant pas planifie.
        'conversation_private_received' => [
            'subject' => 'Tu as reçu un message privé',
            'body' => '<p>Bonjour,</p>'
                .'<p>Un membre t’a envoyé un message privé sur BouclePro.</p>'
                .'<p><a href=":url">Lire la conversation</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L’équipe BouclePro</p>',
        ],
        'transaction_proposal_created' => [
            'subject' => 'Quelqu’un répond à ta demande ou proposition d’aide',
            'body' => '<p>Bonjour,</p>'
                .'<p>Quelqu’un vient de répondre à une demande ou une proposition d’aide que tu as publiée sur BouclePro.</p>'
                .'<p><a href=":url">Voir l’entraide</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L’équipe BouclePro</p>',
        ],
        'loop_invitation' => [
            'subject' => 'On t’invite à rejoindre une boucle',
            'body' => '<p>Bonjour,</p>'
                .'<p>On t’invite à rejoindre une boucle sur BouclePro.</p>'
                .'<p><a href=":url">Voir l\'invitation</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L\'équipe BouclePro</p>',
        ],
        'loop_member_added' => [
            'subject' => 'On t’a ajouté à une Boucle',
            'body' => '<p>Bonjour,</p>'
                .'<p>On t’a ajouté à une Boucle sur BouclePro. Tu en es désormais membre.</p>'
                .'<p><a href=":url">Ouvrir la Boucle</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L\'équipe BouclePro</p>',
        ],
        // TASK-1725 — dernier recours pour la demande d'adhesion ACCEPTEE.
        //
        // Trois couches, de la plus specifique a la plus generale :
        // `SystemEmailTemplate` (autorite administrable, par Organization et
        // locale), puis la vue `emails.loop-join-request-accepted` quand le
        // gabarit manque ou echoue, puis CES clefs quand le livreur ne sait
        // meme plus de quel objet il parle. Volontairement neutre : elle ne
        // nomme ni la Boucle ni le decideur, parce qu'a ce niveau on ne les a
        // plus. Le contrat de coherence TASK-1379 l'exige pour toute cle
        // portant le canal EMAIL.
        'loop_join_request_accepted' => [
            'subject' => 'Ta demande pour rejoindre une Boucle a été acceptée',
            'body' => '<p>Bonjour,</p>'
                .'<p>Ta demande pour rejoindre une Boucle sur BouclePro a été acceptée. Tu en es désormais membre.</p>'
                .'<p><a href=":url">Ouvrir la Boucle</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L\'équipe BouclePro</p>',
        ],

        // TASK-1775 (CDC C3) — ultime repli pour « une demande d'aide a ete
        // publiee ». Meme doctrine que ses voisines : volontairement neutre,
        // car a ce niveau ni la Boucle ni l'auteur ne sont plus connus. Exige
        // par la suite de coherence TASK-1379 des que le canal EMAIL est
        // declare.
        'loop_help_request_created' => [
            'subject' => 'Une demande d’aide a été publiée dans une Boucle',
            'body' => '<p>Bonjour,</p>'
                .'<p>Une demande d’aide a été publiée dans une Boucle dont tu es membre.</p>'
                .'<p><a href=":url">Ouvrir la Boucle</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L\'équipe BouclePro</p>',
        ],

        // TASK-1802 — REPLI. Le rendu passe normalement par le gabarit
        // administrable `loop_event_created` (seeder + migration) ; ceci ne
        // sert que si le gabarit est absent ou desactive. Volontairement
        // neutre : a ce niveau, ni la Boucle ni l'Evenement ne sont plus
        // connus. `:url`, `:reglages`, `:titre`, `:date`, `:boucle` et
        // `:infos` restent des JETONS — une adresse en dur echapperait a
        // l'expurgation du livreur (garde TASK1379…::
        // test_every_email_body_uses_the_url_placeholder).
        'loop_event_created' => [
            'subject' => ':titre — :date',
            'body' => '<p>Bonjour,</p>'
                .'<p>Un nouvel évènement a été proposé dans la Boucle <strong>:boucle</strong> : <strong>:titre</strong>, le :date.</p>'
                .'<p>:infos</p>'
                .'<p>:description</p>'
                .'<p><a href=":url">Ouvrir la Boucle</a></p>'
                .'<p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>:url</p>'
                .'<p>À bientôt,<br>L\'équipe BouclePro</p>'
                .'<hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Pour ne plus recevoir cet email, va dans <a href=":reglages">Réglages des notifications</a>.</p>',
        ],
    ],

    // TASK-1802 — les trois formes de rencontre, composees par
    // `LoopEventMailer` SERVEUR COTE, jamais dans le gabarit (les courriels
    // administrables n'ont pas de conditionnelle). Le lien de connexion est
    // du texte ici, pas un `<a>` : c'est la ligne d'action dediee
    // (« Ouvrir la Boucle ») qui porte le lien cliquable.
    // TASK-1931 C2 — l'apercu d'un message sans texte : la nature de la piece jointe.
    'push_media_photo' => '📷 Photo',
    'push_media_voice' => '🎤 Message vocal',
    'push_media_video' => '🎬 Vidéo',
    'push_media_file' => '📎 :name',
    'loop_event_email_description_empty' => '(pas de description)',
    'loop_event_email_practical_online' => 'En ligne — lien de connexion : :url',
    'loop_event_email_practical_hybrid' => 'Hybride — sur place : :location, ou en ligne : :url',
    // TASK-1922 — `points_sentence` de `entraide_evaluation_invite` : les
    // points transférés, ou « coup de main offert » à 0 point (décision Q7).
    'entraide_points_sentence' => '{1} :count point lui a été transféré.|[2,*] :count points lui ont été transférés.',
    'entraide_points_sentence_offert' => 'C’était un coup de main offert.',
    // TASK-1922 — salut des invitations extérieures (calculé par le code).
    'greeting_named' => 'Bonjour :name,',
    'greeting_anonymous' => 'Bonjour,',
    // TASK-1922 — email de bienvenue : les points réellement crédités.
    'welcome_points_sentence' => '{0} Pour bien démarrer, découvre les demandes et les propositions d’aide de ta communauté.|{1} Pour bien démarrer, :count point de bienvenue t’attend : il te permet de demander un premier coup de main.|[2,*] Pour bien démarrer, :count points de bienvenue t’attendent : ils te permettent de demander un premier coup de main.',
    // TASK-1922 étape 3 — proposition d'entraide et merci à l'aidant.
    'entraide_points_label' => '{1} :count point|[2,*] :count points',
    'entraide_points_label_offert' => 'coup de main offert',
    'entraide_points_received_sentence' => '{1} :count point t’a été transféré.|[2,*] :count points t’ont été transférés.',
    'entraide_points_received_sentence_offert' => 'C’était un coup de main offert.',
    'loop_event_email_practical_in_person' => 'Sur place : :location',

    // TASK-1942 Q — ce qui s'ecrit a la place du nom de la Boucle quand la meme
    // demande d'aide est diffusee dans d'autres Boucles du destinataire.
    'boucle_et_autres' => '{1} :loop et 1 autre|[2,*] :loop et :nombre autres',
    // TASK-1950 C11 — l'appli remplace les emails ; le membre peut les redemander.
    'appli_emails' => [
        'title' => 'Emails et appli',
        'hint' => 'Quand tu utilises l’appli avec les notifications activées, tu ne reçois plus par email ce qui t’arrive déjà sur ton téléphone. Après :jours jours sans utiliser l’appli, les emails reviennent. La newsletter n’est pas concernée.',
        'label' => 'Recevoir aussi les emails même quand j’utilise l’appli',
        'save' => 'Enregistrer',
        'saved' => 'Ton choix est enregistré.',
    ],
];
