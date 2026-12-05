<?php

return [
    'notification' => [
        'created' => 'Request published successfully.',
        'created_and_relayed' => 'Request published and announced in the Loop.',
        'updated' => 'Request updated.',
        'closed' => 'Your request is marked as fulfilled.',
    ],

    'relay_loop_label' => 'Also send to Loops',
    'relay_loop_none' => 'Do not share in a Loop',
    'relay_loop_help' => 'Members of each checked Loop are notified, including by email. In a Loop you do not own, sending waits for the owner\'s approval.',
    'relay_loop_invalid' => 'This Loop is not an authorized relay destination.',
    'relay_failed' => 'The request was created, but its Loop announcement could not be published.',
    // TASK-1916 C4 — sending to several Loops, approved by the owner.
    'relay_needs_approval' => 'Sent after the owner approves',
    'relay_loops_none_available' => 'You are not a member of any Loop yet.',
    'relay_sent_to' => 'Sent to: :loops.',
    'relay_pending_for' => 'Waiting for approval for: :loops.',
    'relay_moderation' => [
        'nav' => 'Sending approvals',
        'title' => 'Help requests to approve',
        'intro' => 'These help requests are waiting for your approval before being sent to the Loop and all its members (notification and email). The request is already published in the organization.',
        'empty' => 'No help request is waiting for approval.',
        'count' => '{1} 1 pending|[2,*] :count pending',
        'see_all' => 'See all',
        'loop' => 'Loop ":loop"',
        'by' => 'Requested by :name',
        'organization' => 'Organization: :name',
        'read' => 'View the request',
        'approve' => 'Approve sending',
        'reject' => 'Decline',
        'approved' => 'Request sent to the Loop ":loop".',
        'rejected' => 'Sending declined: the request is not sent to the Loop ":loop".',
        'failed' => 'This request can no longer be sent to the Loop (request closed, or person left the Loop). You can decline it.',
        'already' => 'This sending has already been handled.',
    ],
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
        'relay_label' => 'Share in Loops',
        'relay_help' => 'Check a Loop to share your request there. Its members get a notification in the app and on their phone, with no email. In a Loop you do not own, sending waits for the owner’s approval.',
        'relay_already' => 'Already shared in this Loop',
        'relay_pending' => 'Waiting for the owner’s approval',
        'relay_rejected' => 'Sending declined by the owner',
        'relay_failed' => 'The request is updated, but its announcement in a Loop could not be published.',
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
