<?php

return [
    // TASK-1752 — les evenements automatiques.
    //
    // Aucun libelle ne dit « vient de » : la meme ligne relue une semaine plus
    // tard serait fausse, et elle porte deja sa date juste a cote. Le temps du
    // verbe est un choix gratuit puisque le libelle est CALCULE a l'affichage
    // — c'est aussi ce qui permet la reprise d'historique antidatee.
    'events' => [
        'badge' => 'Activite',
        'presentation_completed' => ':name a fini sa présentation',
        'help_request_published' => ':name a publié une demande d\'aide',
        'service_published' => ':name a publié une proposition d\'aide',
        'loop_joined' => ':name a rejoint la Boucle :object',
        'loop_created' => ':name a créé la Boucle :object',
        'loop_event_created' => ':name a créé l\'évènement :object',
        'loop_watch_item_created' => ':name a partagé une veille dans la Boucle :object',
        'loop_poll_created' => ':name a posé un sondage dans la Boucle :object',
        'loop_article_published' => ':name a publié un article dans la Boucle :object',
        // TASK-1911 C1
        'article_published' => ':name a publié l\'article :object',
        'article_commented' => ':name a commenté l\'article :object',
        'loop_dossier_files_uploaded' => ':name a déposé des fichiers dans la Boucle :object',
        'loop_roadmap_item_created' => ':name a ajouté une action à la Roadmap de la Boucle :object',
        'loop_roadmap_item_moved' => ':name a fait avancer une action de la Roadmap de la Boucle :object',
        'loop_journal_entry_created' => ':name a écrit dans le Journal de la Boucle :object',
        // TASK-1911 C2
        'loop_decision_recorded' => ':name a consigné une décision dans la Boucle :object',
        'loop_manifesto_designated' => ':name a désigné un nouveau Manifeste pour la Boucle :object',
        // TASK-1911 C3
        'loop_assignment_created' => ':name a publié un travail à rendre dans la Boucle :object',
        'loop_quiz_published' => ':name a publié un QCM dans la Boucle :object',
        'loop_course_module_created' => ':name a ajouté un module au Support de cours de la Boucle :object',
        // TASK-1911 C4
        'loop_marketplace_offer_highlighted' => ':name a mis en avant une offre dans la Boucle :object',
        'loop_marketplace_request_highlighted' => ':name a mis en avant une demande dans la Boucle :object',
        // TASK-1911 C5
        'loop_poll_closed' => ':name a clos un sondage dans la Boucle :object',
        'loop_event_cancelled' => ':name a annulé l\'évènement :object',
        'loop_event_rescheduled' => ':name a reporté l\'évènement :object',
        'badge_cancelled' => 'Annulé',
        'badge_rescheduled' => 'Reporté',
        'poll_result' => 'Résultat : :options (:percentage %) · :voters',
        'poll_voters' => '1 votant|:count votants',
        'poll_no_vote' => 'Aucun vote',
        'files_count' => '1 fichier|:count fichiers',
        // TASK-1809 (decision Cyril, 12/11) — REMPLACE l'arbitrage du 05/11
        // (« seul l'AIDANT est nomme, jamais Barnabe ») : « Si on nomme les
        // deux, c'est une plateforme de confiance et ouverte. Et il faut
        // etre connecte et membre accepte. » Les deux personnes sont donc
        // nommees, et l'annonce par son TITRE (:object) — BouclePro est une
        // plateforme de pedagogie par entraide, pas de troc.
        'help_completed' => ':name a aidé :beneficiaire avec « :object » (:temps)',
        'help_category_fallback' => 'Entraide',
        'object_gone' => 'un contenu supprimé',
    ],

    'events_sans_boucle' => [
        'loop_watch_item_created' => ':name a partagé une veille',
        'loop_poll_created' => ':name a posé un sondage',
        'loop_article_published' => ':name a publié un article',
        'loop_dossier_files_uploaded' => ':name a déposé des fichiers',
        'loop_roadmap_item_created' => ':name a ajouté une action à la Roadmap',
        'loop_roadmap_item_moved' => ':name a fait avancer une action de la Roadmap',
        'loop_journal_entry_created' => ':name a écrit dans le Journal',
        'loop_decision_recorded' => ':name a consigné une décision',
        'loop_manifesto_designated' => ':name a désigné un nouveau Manifeste',
        'loop_assignment_created' => ':name a publié un travail à rendre',
        'loop_quiz_published' => ':name a publié un QCM',
        'loop_course_module_created' => ':name a ajouté un module au Support de cours',
        'loop_marketplace_offer_highlighted' => ':name a mis en avant une offre',
        'loop_marketplace_request_highlighted' => ':name a mis en avant une demande',
        'loop_poll_closed' => ':name a clos un sondage',
    ],

    'organization' => 'Organisation',
    'title' => 'Flux',
    // TASK-1885 C8 — titre, recherche et filtre par type.
    'title_with_org' => 'Flux - :org',
    'search_label' => 'Rechercher dans le Flux',
    'search_placeholder' => 'Rechercher une annonce, un membre…',
    'filter_label' => 'Type de publication',
    'filter_all' => 'Tout le Flux',
    'no_result' => 'Aucune publication ne correspond à votre recherche.',
    'reset_filters' => 'Effacer les filtres',
    'filter_types' => [
        'announcement' => 'Annonces',
        'event_presentation_completed' => 'Présentations terminées',
        'event_help_request_published' => 'Demandes d\'aide',
        'event_service_published' => 'Propositions d\'aide',
        'event_help_completed' => 'Entraides réalisées',
        'event_loop_joined' => 'Arrivées dans une Boucle',
        'event_loop_created' => 'Nouvelles Boucles',
        'event_loop_event_created' => 'Évènements',
        'event_loop_watch_item_created' => 'Veilles',
        'event_loop_poll_created' => 'Sondages',
        'event_loop_article_published' => 'Articles',
        'event_article_published' => 'Articles publiés',
        'event_article_commented' => 'Commentaires d\'articles',
        'event_loop_dossier_files_uploaded' => 'Fichiers déposés',
        'event_loop_roadmap_item_created' => 'Roadmap : nouvelles actions',
        'event_loop_roadmap_item_moved' => 'Roadmap : actions avancées',
        'event_loop_journal_entry_created' => 'Journal',
        'event_loop_decision_recorded' => 'Décisions',
        'event_loop_manifesto_designated' => 'Manifestes',
        'event_loop_assignment_created' => 'Travaux à rendre',
        'event_loop_quiz_published' => 'QCM',
        'event_loop_course_module_created' => 'Modules de cours',
        'event_loop_marketplace_offer_highlighted' => 'Offres mises en avant',
        'event_loop_marketplace_request_highlighted' => 'Demandes mises en avant',
        'event_loop_poll_closed' => 'Sondages clos',
        'event_loop_event_cancelled' => 'Évènements annulés',
        'event_loop_event_rescheduled' => 'Évènements reportés',
    ],
    'subtitle' => 'Annonces utiles, décisions et informations à retenir.',
    'dashboard' => 'Mon tableau de bord',
    'my_posts' => 'Mes annonces',
    'new_post' => 'Nouvelle annonce',
    'pinned' => 'Épinglées',
    'empty' => 'Aucune annonce pour le moment.',
    'create_first' => 'Créer la première annonce',
    'load_more' => 'Voir plus',
    'post_badge' => 'Annonce',
    'pinned_badge' => 'Épinglée',
    'loop_count' => ':count boucle|:count boucles',
    'member_fallback' => 'Membre',
    'shared_link' => 'Lien partagé',
    'open_loop' => 'Ouvrir la Boucle',
    'comment_cta' => 'Commentez',
    'view_comments' => 'Voir les :count commentaires',
    'comment_placeholder' => 'Ajouter un commentaire utile',
    'comment_submit' => 'Commenter',
    'react' => 'Réagir :type',
    'comments_title' => 'Commentaires (:count)',
];
