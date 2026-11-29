<?php

return [
    'notification' => [
        'created' => 'Request published successfully.',
        'created_and_relayed' => 'Request published and announced in the Loop.',
        'updated' => 'Request updated.',
        'closed' => 'Your request is marked as fulfilled.',
    ],

    'relay_loop_label' => 'Also share in a Loop',
    'relay_loop_none' => 'Do not share in a Loop',
    'relay_loop_help' => 'Your request will be shared in the selected Loop once it is published.',
    'relay_loop_invalid' => 'This Loop is not an authorized relay destination.',
    'relay_failed' => 'The request was created, but its Loop announcement could not be published.',
    'chat_projection_body' => 'New help request: :title',
    'view_request' => 'View request',
    'projection_unavailable' => 'This request is no longer accessible.',
    'status_closed' => 'Request closed',

    'show' => [
        'back' => 'Back to explorer',
        'edit' => 'Edit',
        'relaunch' => 'Post a similar request',
        'points' => 'points',
        'attachments' => 'Attachments',
        'report_button' => 'Report this request',
        'report_placeholder' => 'Reason for the report...',
        'report_inappropriate' => 'Inappropriate content',
        'report_scam' => 'Scam or fraud',
        'report_spam' => 'Spam',
        'report_other' => 'Other',
        'report_details' => 'Details (optional)...',
        'report_submit' => 'Send report',
        'propose_help' => 'Propose my help',
        'your_balance' => 'Your balance: :points pts',
        'before' => 'Before :date',
    ],

    'edit' => [
        'heading' => 'Help request',
        'description' => 'Description *',
        'category' => 'Category *',
        'delivery_mode' => 'How does the help happen? *',
        'remote' => '🌐 Remote',
        'onsite' => '📍 On site',
        'both' => '🌐📍 Both',
        'budget_min' => 'Min budget *',
        'budget_max' => 'Max budget',
        'optional' => '(optional)',
        'attachments' => 'Attachments',
        'attachments_add' => 'Add files',
        'attachments_types' => 'JPG, PNG, PDF, DOC, XLS — max 10 MB',
        'deadline' => 'Desired date',
        'save' => 'Save',
        'cancel' => 'Cancel',
    ],

    // TASK-1553 — W2-2: the pre-send card. It promises NOTHING — see the French
    // file for the full rationale.
    'presend_title' => 'Before publishing',
    'presend_destination' => 'Will be published in:',
    'presend_members' => '{0} no members|{1} 1 member|[2,*] :count members',
    'presend_origin_shell' => 'Prepared from your conversation with BouclePro AI.',
    'presend_origin_loop_clarification' => 'Prepared from "Who can help me?" in this Loop.',
    'presend_origin_loop_clarification_unavailable' => 'Prepared from your own words, without AI involvement.',
    'presend_note' => 'Nothing is published until you confirm it. You can change everything below.',
    // TASK-1693 bug W — several people may offer their help.
    'lifecycle' => [
        'another_offer_accepted' => 'The requester accepted another offer. This exchange is therefore closed — thank you for offering.',
        // TASK-1916 C2 — the balance must cover this exchange ON TOP of those
        // already accepted (several helpers, no overdraft).
        'insufficient_balance' => 'The helped member’s balance does not cover this exchange on top of those already accepted. The exchange cannot be accepted.',
        // TASK-1916 C2
        'request_fulfilled' => 'This request is fulfilled: it no longer accepts offers.',
        'exchange_already_active' => 'Another exchange with this person is already active on this request.',
    ],
    // TASK-1749 — the relaunch form banner.
    'relaunch_notice' => 'You are posting a request similar to \":title\". The text and attachments are carried over; adjust anything before publishing. The deadline needs setting again.',
];
