<?php

return [
    'notification' => [
        'created' => 'Service publié avec succès.',
        'updated' => 'Service mis à jour.',
        'deleted' => 'Service supprimé.',
        // TASK-1935 P25
        'deactivated' => 'Proposition désactivée : elle n\'est plus visible par les autres membres.',
        'reactivated' => 'Proposition réactivée : elle est de nouveau visible.',
        'delete_blocked' => 'Impossible de supprimer une proposition dont un échange est en cours.',
    ],

    'show' => [
        'back' => 'Retour à l\'explorateur',
        'paused_banner' => 'Cette proposition est désactivée : elle n\'est pas visible par les autres membres.',
        'edit' => 'Modifier',
        'points' => 'points',
        'skills' => 'Compétences',
        'tags' => 'Tags',
        'report_button' => 'Signaler ce service',
        'report_placeholder' => 'Motif du signalement...',
        'report_inappropriate' => 'Contenu inapproprié',
        'report_scam' => 'Arnaque ou fraude',
        'report_spam' => 'Spam',
        'report_other' => 'Autre',
        'report_details' => 'Détails (optionnel)...',
        'report_submit' => 'Envoyer le signalement',
        'request_this_help' => 'Demander cette aide',
        'your_balance' => 'Ton temps disponible : :temps',
    ],

    'edit' => [
        'heading' => 'Proposition d\'aide',
        'status_label' => 'Statut',
        'status_active' => 'Active (visible)',
        'status_paused' => 'Désactivée (masquée)',
        'save' => 'Enregistrer',
        'cancel' => 'Annuler',
        'images_label' => 'Illustrations (facultatif)',
        'images_help' => 'Ajouter des images (JPG, PNG, WebP — max 2 Mo)',
        'add_tag' => 'Ajouter',
        'add_tag_placeholder' => 'Ajouter un tag...',
        'delivery_mode' => 'Comment souhaites-tu aider ? *',
        'remote' => '🌐 À distance',
        'onsite' => '📍 Sur site',
        'both' => '🌐📍 Les deux',
        'skill_label' => 'Compétences',
        'points_requested' => 'Temps estimé pour cette aide *',
        'tags_label' => 'Mots-clés (facultatif)',
        'tags_hint' => '(max 5)',
    ],
];
