<?php

// TASK-1925 — page « Relances » (rail Email&Messages), relances ciblées envoyées à la main.
return [
    'nav' => 'Relances',
    'title' => 'Relances',
    'intro' => 'Un email envoyé à la main aux membres à qui il manque une étape. Chaque relance a son modèle, en français et en anglais : chaque membre la reçoit dans sa langue.',

    'public_legend' => 'Relance',
    'groups' => [
        'entraide' => 'Entraide',
        'boucles' => 'Boucles',
        'presentation' => 'Présentation',
    ],
    'publics' => [
        'no_request' => 'Sans demande d’aide',
        'no_offer' => 'Sans proposition d’aide',
        'no_help_activity' => 'Ni demande ni proposition',
        'no_loop' => 'Dans aucune Boucle',
        'no_presentation' => 'Sans présentation',
    ],
    'publics_help' => [
        'no_request' => 'N’ont jamais fait de demande d’aide.',
        'no_offer' => 'N’ont jamais proposé leur aide.',
        'no_help_activity' => 'N’ont fait ni l’un ni l’autre.',
        'no_loop' => 'Hors Boucle principale, où chaque membre est déjà.',
        'no_presentation' => 'Leur profil n’a pas de présentation.',
    ],

    'exclude_loops' => 'Exclure des Boucles de l’email',
    'exclude_loops_help' => 'Les Boucles cochées ne sont pas proposées. Une organisation dont toutes les Boucles sont exclues n’est pas relancée.',
    'exclude_loops_none' => 'Aucune Boucle à proposer dans les organisations cochées.',
    'loop_by_invitation' => 'sur invitation',

    'show_requests' => 'Montrer les demandes en cours',
    'show_offers' => 'Montrer les propositions en cours',
    'show_lists_help' => 'Décoché : un email simple, sans liste.',

    'send_legend' => 'Envoi',
    'send_help' => 'Les destinataires sont figés au moment de l’envoi. Un membre qui a fait l’étape entre-temps ne reçoit rien.',
    'send' => 'Envoyer la relance',
    'send_confirm' => 'Envoyer cette relance à :n membre(s) ?',
    'send_cancel' => 'Annuler',
    'send_confirm_button' => 'Confirmer l’envoi',

    'history_title' => 'Dernières relances',
    'history_all_orgs' => 'Toutes les organisations',
    'history_sent' => ':sent / :total envoyés',

    'progress_title' => 'Envoi de la relance',
    'progress_done' => 'Terminé',
    'progress_stopped' => 'Interrompu — rechargez la page',
    'progress_running' => 'Envoi en cours…',
    'progress_sent' => 'Envoyés',
    'progress_queued' => 'En file',
    'progress_skipped' => 'Ignorés',
    'progress_failed' => 'Échecs',
    'progress_ambiguous' => 'Incertains',
    'progress_skipped_help' => '« Ignorés » : l’étape faite entre-temps, un compte bloqué ou désinscrit, ou plus de Boucle à proposer.',
    'progress_logs' => 'Chaque email est journalisé dans',
    'progress_logs_link' => 'l’historique des emails',
    'option_requests' => 'avec les demandes en cours',
    'option_offers' => 'avec les propositions en cours',
    'option_excluded' => 'Boucles exclues : :list',

    'recipients_legend' => 'Destinataires',
    'scope_all' => 'Toutes les organisations',
    'scope_selection' => 'Les organisations cochées',
    'select_at_least_one' => 'Cochez au moins une organisation.',
    'recipients_count' => 'membre(s) recevront cette relance.',
    'excluded_intro' => 'Écartés :',
    'excluded_none' => 'Personne n’est écarté.',
    'excluded' => [
        'bloques' => 'bloqué(s)',
        'non_verifies' => 'email non vérifié',
        'en_attente' => 'compte(s) en attente de validation',
        'sans_boucle_ouverte' => 'dans une organisation sans Boucle à rejoindre',
    ],

    'edit_template' => 'Modifier le texte',
    'language_label' => 'Langue de l’aperçu',
    'language_fr' => 'Français',
    'language_en' => 'English',
    'updating' => 'Mise à jour…',
    'preview_error' => 'Aperçu impossible.',
    'preview_subject' => 'Objet :',
    'preview_example_for' => 'exemple pour',
    'preview_frame_title' => 'Aperçu de la relance',
];
