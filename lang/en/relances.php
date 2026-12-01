<?php

// TASK-1925 — "Reminders" page (Email&Messages rail), targeted reminders sent by hand.
return [
    'nav' => 'Reminders',
    'title' => 'Reminders',
    'intro' => 'An email sent by hand to members who are missing a step. Each reminder has its own template, in French and English: every member receives it in their language.',

    'public_legend' => 'Reminder',
    'groups' => [
        'entraide' => 'Help exchange',
        'boucles' => 'Loops',
        'presentation' => 'Introduction',
    ],
    'publics' => [
        'no_request' => 'No help request',
        'no_offer' => 'No help offer',
        'no_help_activity' => 'Neither request nor offer',
        'no_loop' => 'In no Loop',
        'no_presentation' => 'No introduction',
    ],
    'publics_help' => [
        'no_request' => 'Have never asked for help.',
        'no_offer' => 'Have never offered their help.',
        'no_help_activity' => 'Have done neither.',
        'no_loop' => 'Main Loop excluded, since every member is already in it.',
        'no_presentation' => 'Their profile has no introduction.',
    ],

    'exclude_loops' => 'Exclude Loops from the email',
    'exclude_loops_help' => 'Checked Loops are not suggested. An organization whose Loops are all excluded gets no reminder.',
    'exclude_loops_none' => 'No Loop to suggest in the checked organizations.',
    'loop_by_invitation' => 'by invitation',

    'show_requests' => 'Show current requests',
    'show_offers' => 'Show current offers',
    'show_lists_help' => 'Unchecked: a simple email, with no list.',

    'send_legend' => 'Sending',
    'send_help' => 'Recipients are fixed when sending. A member who completes the step in the meantime receives nothing.',
    'send' => 'Send the reminder',
    'send_confirm' => 'Send this reminder to :n member(s)?',
    'send_cancel' => 'Cancel',
    'send_confirm_button' => 'Confirm sending',

    'history_title' => 'Latest reminders',
    'history_all_orgs' => 'All organizations',
    'history_sent' => ':sent / :total sent',

    'progress_title' => 'Sending the reminder',
    'progress_done' => 'Done',
    'progress_stopped' => 'Interrupted — reload the page',
    'progress_running' => 'Sending…',
    'progress_sent' => 'Sent',
    'progress_queued' => 'Queued',
    'progress_skipped' => 'Skipped',
    'progress_failed' => 'Failed',
    'progress_ambiguous' => 'Uncertain',
    'progress_skipped_help' => '“Skipped”: the step was completed in the meantime, the account is blocked or unsubscribed, or there is no Loop left to suggest.',
    'progress_logs' => 'Every email is logged in',
    'progress_logs_link' => 'the email history',
    'option_requests' => 'with current requests',
    'option_offers' => 'with current offers',
    'option_excluded' => 'Excluded Loops: :list',

    'recipients_legend' => 'Recipients',
    'scope_all' => 'All organizations',
    'scope_selection' => 'Selected organizations',
    'select_at_least_one' => 'Select at least one organization.',
    'recipients_count' => 'member(s) will receive this reminder.',
    'excluded_intro' => 'Left out:',
    'excluded_none' => 'Nobody is left out.',
    'excluded' => [
        'bloques' => 'blocked',
        'non_verifies' => 'unverified email',
        'en_attente' => 'account(s) awaiting approval',
        'sans_boucle_ouverte' => 'in an organization with no Loop to join',
    ],

    'edit_template' => 'Edit the text',
    'language_label' => 'Preview language',
    'language_fr' => 'Français',
    'language_en' => 'English',
    'updating' => 'Updating…',
    'preview_error' => 'Preview unavailable.',
    'preview_subject' => 'Subject:',
    'preview_example_for' => 'example for',
    'preview_frame_title' => 'Reminder preview',
];
