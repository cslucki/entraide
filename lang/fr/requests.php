<?php

return [
    'notification' => [
        'created' => 'Demande publiée avec succès.',
        'created_and_relayed' => 'Demande publiée et annoncée dans la Boucle.',
        'updated' => 'Demande mise à jour.',
        'closed' => 'Ta demande est marquée comme pourvue.',
    ],

    'relay_loop_label' => 'Envoyer aussi dans des Boucles',
    'relay_loop_none' => 'Ne pas partager dans une Boucle',
    'relay_loop_help' => 'Les membres de chaque Boucle cochée sont prévenus, y compris par email. Dans une Boucle dont tu n’es pas propriétaire, l’envoi attend sa validation.',
    'relay_loop_invalid' => 'Cette Boucle n’est pas une destination de relais autorisée.',
    'relay_failed' => 'La demande a bien été créée, mais son annonce dans la Boucle n’a pas pu être publiée.',
    // TASK-1916 C4 — envoi dans plusieurs Boucles, et validation par le proprietaire.
    'relay_needs_approval' => 'Envoi après validation du propriétaire',
    'relay_loops_none_available' => 'Tu n’es membre d’aucune Boucle pour l’instant.',
    'relay_sent_to' => 'Envoyée dans : :loops.',
    'relay_pending_for' => 'En attente de validation pour : :loops.',
    'relay_moderation' => [
        'nav' => 'Validation des envois',
        'title' => 'Demandes d’aide à valider',
        'intro' => 'Ces demandes d’aide attendent ton accord avant d’être envoyées dans la Boucle, à tous ses membres (notification et email). La demande est déjà publiée dans l’organisation.',
        'empty' => 'Aucune demande d’aide n’attend de validation.',
        'count' => '{1} 1 en attente|[2,*] :count en attente',
        'see_all' => 'Tout voir',
        'loop' => 'Boucle « :loop »',
        'by' => 'Demandée par :name',
        'organization' => 'Organisation : :name',
        'read' => 'Voir la demande',
        'approve' => 'Valider l’envoi',
        'reject' => 'Refuser',
        'approved' => 'Demande envoyée dans la Boucle « :loop ».',
        'rejected' => 'Envoi refusé : la demande n’est pas envoyée dans la Boucle « :loop ».',
        'failed' => 'Cette demande ne peut plus être envoyée dans la Boucle (demande close, ou personne sortie de la Boucle). Tu peux refuser l’envoi.',
        'already' => 'Cet envoi a déjà été traité.',
    ],
    'chat_projection_body' => 'Nouvelle demande d’aide : :title',
    'view_request' => 'Voir la demande',
    'projection_unavailable' => 'Cette demande n’est plus accessible.',
    'status_closed' => 'Demande fermée',

    'show' => [
        'back' => 'Retour à l\'explorateur',
        'edit' => 'Modifier',
        'relaunch' => 'Relancer une demande similaire',
        // TASK-1935 P5 — les deux « Clôturer » de l'aidé, sous les pièces jointes.
        'close' => 'Clôturer',
        'close_question' => 'Ta demande est pourvue ?',
        'close_comments' => 'Clôturer : les commentaires ont suffi',
        'close_comments_question' => 'Les commentaires ont résolu ta demande ?',
        'close_yes' => 'Oui, clôturer',
        'points' => 'points',
        'attachments' => 'Pièces jointes',
        'report_button' => 'Signaler cette demande',
        'report_placeholder' => 'Motif du signalement...',
        'report_inappropriate' => 'Contenu inapproprié',
        'report_scam' => 'Arnaque ou fraude',
        'report_spam' => 'Spam',
        'report_other' => 'Autre',
        'report_details' => 'Détails (optionnel)...',
        'report_submit' => 'Envoyer le signalement',
        'propose_help' => 'Proposer mon aide',
        'your_balance' => 'Ton solde : :points pts',
        'before' => 'Avant le :date',
        // TASK-1935 P10 — dates de diffusion et de dernière modification.
        'published_on' => 'Publiée le :date',
        'edited_on' => 'Modifiée le :date',
    ],

    'edit' => [
        'heading' => 'Demande d\'aide',
        // TASK-1935 P2 — relier la demande a des Boucles depuis la modification.
        'relay_label' => 'Diffuser dans des Boucles',
        'relay_help' => 'Coche une Boucle pour y diffuser ta demande. Ses membres reçoivent une notification dans l’application et sur leur téléphone, sans email. Dans une Boucle dont tu n’es pas propriétaire, l’envoi attend sa validation.',
        'relay_already' => 'Déjà diffusée dans cette Boucle',
        'relay_pending' => 'En attente de validation du propriétaire',
        'relay_rejected' => 'Envoi refusé par le propriétaire',
        'relay_failed' => 'La demande est mise à jour, mais son annonce dans une Boucle n’a pas pu être publiée.',
        'description' => 'Description *',
        'category' => 'Catégorie *',
        'delivery_mode' => 'Comment se passe l’aide ? *',
        'remote' => '🌐 À distance',
        'onsite' => '📍 Sur site',
        'both' => '🌐📍 Les deux',
        'budget_min' => 'Budget min *',
        'budget_max' => 'Budget max',
        'optional' => '(optionnel)',
        'attachments' => 'Pièces jointes',
        'attachments_add' => 'Ajouter des fichiers',
        'attachments_types' => 'JPG, PNG, PDF, DOC, XLS — max 10 Mo',
        'deadline' => 'Délai',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
    ],

    // TASK-1553 — W2-2 : la carte pre-envoi.
    //
    // Elle ne promet RIEN. Le brouillon est un relais ephemere (15 min), deja
    // consomme quand cette page s'affiche : aucune sauvegarde n'est annoncee,
    // aucune restauration n'est suggeree. Ce qu'elle dit est ce qui est vrai
    // maintenant, a l'ecran.
    'presend_title' => 'Avant de publier',
    'presend_destination' => 'Sera publiée dans :',
    'presend_members' => '{0} aucun membre|{1} 1 membre|[2,*] :count membres',
    // L'ORIGINE du brouillon : de quel geste il vient. Sans elle, la carte
    // dirait « voici les fondements » sans dire de quoi.
    'presend_origin_shell' => 'Préparée depuis ta conversation avec BouclePro IA.',
    'presend_origin_loop_clarification' => 'Préparée depuis « Qui peut m\'aider ? » dans cette Boucle.',
    'presend_origin_loop_clarification_unavailable' => 'Préparée à partir de tes mots, sans intervention de l\'IA.',
    'presend_note' => 'Rien n\'est publié tant que tu ne l\'as pas confirmé. Tu peux tout modifier ci-dessous.',
    // TASK-1693 bug W — plusieurs personnes peuvent proposer leur aide.
    'lifecycle' => [
        'another_offer_accepted' => 'L\'auteur de la demande a retenu une autre proposition. Cet échange est donc clos — merci de ta proposition.',
        // TASK-1916 C2 — le solde doit couvrir l'echange EN PLUS de ceux deja
        // acceptes (plusieurs aidants, pas de decouvert).
        'insufficient_balance' => 'Le solde de la personne aidée ne couvre pas cet échange en plus de ceux déjà acceptés. L’échange ne peut pas être accepté.',
        // TASK-1916 C2
        'request_fulfilled' => 'Cette demande est pourvue : elle ne reçoit plus de proposition.',
        'exchange_already_active' => 'Un autre échange est déjà en cours avec cette personne sur cette demande.',
    ],
    // TASK-1749 — le bandeau du formulaire de relance.
    'relaunch_notice' => 'Tu relances une demande similaire à « :title ». Les textes et les pièces jointes sont repris ; ajuste ce que tu veux avant de publier. L\'échéance est à redéfinir.',
];
