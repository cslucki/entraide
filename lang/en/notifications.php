<?php

return [
    // The Center
    'title' => 'My notifications',
    'subtitle' => 'What BouclePro wanted to bring to your attention.',

    // Filters
    'filter_all' => 'All',
    'filter_unread' => 'Unread',

    // Actions
    'mark_read' => 'Mark as read',
    'mark_all_read' => 'Mark all as read',
    'mark_unread' => 'Mark as unread',

    // Empty states — TWO, deliberately. An empty page and an empty filter do
    // not say the same thing: the first says "nothing awaits you", the second
    // "nothing HERE, but there is elsewhere". Merging them would suggest an
    // empty inbox when it is not.
    'empty_title' => 'No notifications',
    'empty_body' => 'You will be told here when something concerns you.',
    'filter_empty_title' => 'All caught up',
    'filter_empty_body' => 'No unread notifications right now.',

    // Read state
    'target_unreachable' => 'This item is no longer available.',
    'open' => 'Open',
    'unread_badge' => 'Unread',
    // TASK-1934 C2 — the state after the gesture, without reloading the page.
    'read_badge' => 'Read',
    'all_read' => 'All read',

    // Labels per catalogue key. Dots in the key become underscores:
    // `loop.invitation` -> `keys.loop_invitation`.
    'preferences_title' => 'Notification settings',
    'preferences_subtitle' => 'Choose what BouclePro sends you.',
    'preferences_save' => 'Save',
    'preferences_saved' => 'Your settings have been saved.',
    'preferences_mandatory' => 'Always on',

    // TASK-1746 (CDC §7A) — sections named by what the event ASKS of the
    // person, never by the technical object it refers to. The third one is
    // provisioned for §9.2 and stays empty; an empty section is not shown.
    'intentions' => [
        'sollicitation_directe' => [
            'title' => 'When someone reaches out to me',
            'hint' => 'Addressed to you personally, and waiting for your reply.',
        ],
        'changements' => [
            'title' => 'Invitations and changes',
            'hint' => 'Things that concern you without asking anything: you are kept informed.',
        ],
        'sollicitation_pertinente' => [
            'title' => 'Relevant requests',
            // TASK-1747 — widened: the section now also carries requests
            // posted in the Boucles you belong to, not just future matches.
            'hint' => 'Requests you could answer: those from your Boucles, and those matching what you know how to do.',
        ],
    ],
    'preferences_mandatory_hint' => 'This notification is addressed to you personally and calls for a reply: it cannot be turned off.',

    // TASK-1775 (CDC B1) — collective settings, Loop by Loop.
    'loops' => [
        'title' => 'My Loops',
        'hint' => 'Help requests published in your Loops are set Loop by Loop.',
        'master_label' => 'Receive notifications',
        'empty_message' => "You haven't joined a Loop yet. Join one to take part in mutual aid and receive help requests.",
        'join_cta' => 'Join a loop',
    ],
    'preferences_link' => 'Settings',
    'preferences_back' => 'My notifications',
    'channel_in_app' => 'In the app',
    'channel_email' => 'By email',
    // TASK-1740 — third channel. The label names the DEVICE, not the
    // technique: "web push" means nothing to the person setting it.
    // TASK-1775 (Cyril's request, 07/11) — replaces "On my devices": names
    // the installed APP, not the physical device.
    'channel_web_push' => 'On the downloaded app',

    // TASK-1740 — text that lands on a LOCKED screen.
    //
    // TASK-1920 — the CDC 6.4 rule ("no person's name, no excerpt, no
    // confidential Loop name") is REPLACED by Cyril's decision of 28/11: the
    // actor's FIRST NAME and the Loop's NAME (even private) appear, NO
    // content. Those named texts live in `push_named`; `push_title` and
    // `push_body` below stay GENERIC: they are the fallback when the actor is
    // missing or deactivated. See `NotificationPushText`.
    'push_title_fallback' => 'BouclePro',
    'push_body_generic' => 'Tap to see.',
    /*
     * TASK-1744 — a BODY per event.
     *
     * "Tap to see" said nothing the title did not already say. It
     * remains the last resort, for a key without its own sentence.
     *
     * TASK-1920 — these sentences are now only the FALLBACK, when
     * the named text (`push_named`) cannot be filled; even then, if
     * the Loop is known (public or private), the deliverer puts its
     * NAME here instead, which is what the person is looking for.
     */
    // TASK-1942 — ce qui a été commenté, dans le courriel de mention (`{{ content_type }}`).
    'comment_mention_type' => [
        'article' => 'the article',
        'request' => 'the help request',
        'service' => 'the help offer',
        'feed' => 'the Feed post',
    ],

    'push_body' => [
        'loop_poll_created' => 'Open BouclePro to vote.',
        'loop_article_published' => 'Open BouclePro to read the article.',
        'loop_dossier_file_uploaded' => 'Open BouclePro to see the files.',
        'loop_roadmap_item_created' => 'Open BouclePro to see the Roadmap.',
        'loop_roadmap_item_moved' => 'Open BouclePro to see the Roadmap.',
        'loop_journal_entry_created' => 'Open BouclePro to read the Journal.',
        // TASK-1879
        'loop_watch_item_created' => 'Open BouclePro to read the watch item.',
        'loop_mention_created' => 'Open BouclePro to read the message.',
        'loop_invitation' => 'Open BouclePro to reply.',
        'loop_member_added' => 'You can now take part.',
        'loop_join_request_accepted' => 'You can now take part.',
        'blog_comment_created' => 'Open the article to read the comment.',
        'blog_co_author_added' => 'Open the article to get started.',
        'blog_todo_assigned' => 'Open the article to see the task.',
        // TASK-1786 — generic on purpose: a push shows on a LOCKED SCREEN, so
        // naming the person would expose someone's mutual aid to whoever walks
        // past the phone. The full story lives in `keys_named`, behind auth.
        'entraide_comment_created' => 'Open BouclePro to read the suggestion.',

        // TASK-1747 — names NEITHER the Boucle NOR the person: a request
        // may be posted in a private Boucle, and a Push body shows on a
        // locked screen.
        'loop_help_request_created' => 'Open BouclePro to see if you can help.',

        // TASK-1751 — names neither the person nor the listing.
        'transaction_proposal_created' => 'Open BouclePro to see the proposal.',
        'conversation_private_received' => 'Open BouclePro to read the conversation.',
        'conversation_private_reaction' => 'Open BouclePro to see.',
        'loop_reaction_created' => 'Open BouclePro to see.',
        'loop_join_request_created' => 'Open BouclePro to reply.',
        'loop_help_request_relay_pending' => 'Open BouclePro to approve it.',
        'feed_post_reaction_created' => 'Open the Feed to see.',

        // TASK-1802 — names neither the Boucle nor the event: a Push shows on
        // a locked screen, and the Boucle may be private.
        'loop_event_created' => 'Open BouclePro to see the details.',

        // TASK-1810 — neither the person nor the item's context: a Push
        // shows on a LOCKED screen, same doctrine as its neighbours.
        'feed_post_comment_created' => 'Open the Feed to read the comment.',
        'feed_post_mention_created' => 'Open the Feed to read the announcement.',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'Open BouclePro to read the comment.',
        'blog_post_mention_created' => 'Open BouclePro to read the article.',
        'entraide_comment_mention_created' => 'Open BouclePro to read the comment.',
        'feed_comment_mention_created' => 'Open the Feed to read the comment.',
    ],

    'push_title' => [
        'loop_poll_created' => 'A new poll in your Loop',
        'loop_article_published' => 'A new article in your Loop',
        'loop_dossier_file_uploaded' => 'New files in your Loop',
        'loop_roadmap_item_created' => 'A new action in the Roadmap',
        'loop_roadmap_item_moved' => 'A Roadmap action moved forward',
        'loop_journal_entry_created' => 'A new entry in the Journal',
        // TASK-1879
        'loop_watch_item_created' => 'A new watch item in your Loop',
        // TASK-1772 — texte GENERIQUE (repli de `push_named`, TASK-1920) :
        // le corps porte le nom de la Boucle quand elle est connue.
        'loop_mention_created' => 'You were mentioned',
        'loop_invitation' => 'An invitation is waiting',
        'loop_member_added' => 'You have joined a Boucle',
        'loop_join_request_accepted' => 'Your request was accepted',

        // TASK-1744 — the fourth key opened to Push. The title does not name
        // the article: a co-written draft has no reason to show up in front of
        // anyone.
        'blog_comment_created' => 'A new comment on your article',
        'blog_co_author_added' => 'You have been added to an article',
        'blog_todo_assigned' => 'A task was assigned to you',

        // TASK-1786 — names neither the person nor the listing.
        'entraide_comment_created' => 'New suggestion on your mutual aid',

        // TASK-1747 — the channel is OFF by default, but the label must
        // exist: the coherence guard requires it as soon as a channel is
        // declared.
        'loop_help_request_created' => 'A request for help in your Boucle',

        // TASK-1751 — shown on a LOCKED screen (CDC §6.4/6.5).
        'transaction_proposal_created' => 'Someone replied to your help request',
        'conversation_private_received' => 'You received a private message',
        'conversation_private_reaction' => 'Someone reacted to your message',
        'loop_reaction_created' => 'Someone reacted to your message',
        'loop_join_request_created' => 'A request to join your Loop',
        'loop_help_request_relay_pending' => 'A help request is waiting for your approval',
        'feed_post_reaction_created' => 'Someone reacted to your post',

        // TASK-1802 — names neither the Boucle nor the event, same reason as
        // its collective neighbours: a Push shows on a locked screen.
        'loop_event_created' => 'A new event in your Loop',

        // TASK-1810 — same doctrine: neither the person nor the item's
        // context, on a locked screen.
        'feed_post_comment_created' => 'New comment on the Feed',
        'feed_post_mention_created' => 'You were tagged on the Feed',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'You were mentioned in a comment',
        'blog_post_mention_created' => 'You were mentioned in an article',
        'entraide_comment_mention_created' => 'You were mentioned in a comment',
        'feed_comment_mention_created' => 'You were mentioned in a comment',
    ],

    /*
     * TASK-1920 — WhatsApp-style Push (Cyril's decision, 28/11).
     *
     * For a Loop, the title says "First name · Loop" and the body says the
     * action, like a WhatsApp group. Allowed variables only: `:prenom`,
     * `:loop` and `:count` (`NotificationPushText::VARIABLES_PERMISES`, test
     * guard) — NEVER a title, an excerpt or a file name. A missing variant or
     * an unresolvable variable falls back to `push_title` / `push_body`.
     */
    'push_named' => [
        'conversation_private_received' => ['title' => ':prenom', 'body' => ':preview'],
        'conversation_private_reaction' => ['title' => ':prenom', 'body' => 'Reacted :reaction to “:preview”'],
        'loop_reaction_created' => ['title' => ':prenom · :loop', 'body' => 'Reacted :reaction to “:preview”'],
        'loop_join_request_created' => ['title' => ':prenom · :loop', 'body' => 'Wants to join your Loop'],
        'loop_help_request_relay_pending' => ['title' => ':prenom · :loop', 'body' => 'Help request to approve'],
        'feed_post_reaction_created' => ['title' => ':prenom', 'body' => 'Reacted :reaction to your post: “:preview”'],
        'conversation_private_grouped' => [
            'title' => ':prenom',
            'body' => ':count new messages: :preview',
            'body_count' => '{1} :count new message: :preview|[2,*] :count new messages: :preview',
        ],
        'loop_mention_created' => ['title' => ':prenom · :loop', 'body' => ':preview'],
        'loop_mention_all_created' => ['title' => ':prenom · :loop', 'body' => 'To everyone: :preview'],
        'loop_invitation' => ['title' => ':prenom invites you to “:loop”', 'body' => 'Tap to respond.'],
        'loop_member_added' => ['title' => ':prenom added you to “:loop”', 'body' => 'You can now take part.'],
        'loop_join_request_accepted' => ['title' => 'Welcome to “:loop”', 'body' => ':prenom accepted your request.'],
        'transaction_proposal_created' => ['title' => ':prenom can help you', 'body' => 'Tap to see their offer.'],
        'transaction_proposal_created_service' => ['title' => ':prenom replied to your offer of help', 'body' => 'Tap to see their request.'],
        'entraide_comment_created_request' => ['title' => ':prenom commented on your help request', 'body' => ':preview'],
        'entraide_comment_created_service' => ['title' => ':prenom commented on your offer of help', 'body' => ':preview'],
        'blog_comment_created' => ['title' => ':prenom commented on your article', 'body' => ':preview'],
        'blog_co_author_added' => ['title' => ':prenom invites you to co-write an article', 'body' => 'Tap to get started.'],
        'blog_todo_assigned' => ['title' => ':prenom assigned you a task', 'body' => 'In an article being written.'],
        'feed_post_comment_created' => ['title' => ':prenom commented on your post', 'body' => ':preview'],
        'feed_post_mention_created' => ['title' => ':prenom tagged you in the Feed', 'body' => ':preview'],
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => ['title' => ':prenom mentioned you in a comment', 'body' => ':preview'],
        'blog_post_mention_created' => ['title' => ':prenom mentioned you in an article', 'body' => 'Tap to read the article.'],
        'entraide_comment_mention_created' => ['title' => ':prenom mentioned you in a comment', 'body' => ':preview'],
        'feed_comment_mention_created' => ['title' => ':prenom mentioned you in a comment', 'body' => ':preview'],
        'loop_help_request_created' => ['title' => ':prenom · :loop', 'body' => 'Is asking for help: :preview'],
        'loop_event_created' => ['title' => ':prenom · :loop', 'body' => 'Is proposing an event: :preview'],
        'loop_poll_created' => ['title' => ':prenom · :loop', 'body' => 'Started a poll: :preview'],
        'loop_article_published' => ['title' => ':prenom · :loop', 'body' => 'Published an article: :preview'],
        'loop_dossier_file_uploaded' => [
            'title' => ':prenom · :loop',
            'body' => 'Uploaded files: :preview',
            'body_count' => '{1} Uploaded a file: :preview|[2,*] Uploaded :count files: :preview',
        ],
        'loop_roadmap_item_created' => ['title' => ':prenom · :loop', 'body' => 'Added an action: :preview'],
        'loop_roadmap_item_moved' => ['title' => ':prenom · :loop', 'body' => 'Moved an action forward: :preview'],
        'loop_journal_entry_created' => ['title' => ':prenom · :loop', 'body' => 'Wrote in the Journal: :preview'],
        'loop_watch_item_created' => ['title' => ':prenom · :loop', 'body' => 'Shared a watch item: :preview'],
        'loop_activity_grouped' => [
            'title' => ':loop',
            'body' => ':count new items',
            'body_count' => '{1} :count new item|[2,*] :count new items',
        ],
    ],

    'keys' => [
        // TASK-1916 C4 — help request sent to a Loop, pending approval.
        'loop_help_request_relay_pending' => 'A help request is waiting for your approval for your Loop',
        'loop_help_request_relay_approved' => 'Your help request was sent to the Loop',
        'loop_help_request_relay_rejected' => 'Your help request was not sent to the Loop',
        'loop_poll_created' => 'A new poll was posted',
        'loop_article_published' => 'A new article was published',
        'loop_dossier_file_uploaded' => 'Files were uploaded',
        'loop_roadmap_item_created' => 'An action was added to the Roadmap',
        'loop_roadmap_item_moved' => 'A Roadmap action moved forward',
        'loop_journal_entry_created' => 'An entry was written in the Journal',
        // TASK-1879
        'loop_watch_item_created' => 'A new watch item was shared',
        'loop_mention_created' => 'You were mentioned in a Loop',
        // TASK-1761 — the REQUEST, owner side.
        'loop_join_request_created' => 'Someone is asking to join your Loop',
        // TASK-1747 (CDC §8.1)
        'loop_help_request_created' => 'A request for help was posted',

        // TASK-1751 — one key for both directions of the mutual aid.
        'transaction_proposal_created' => 'Someone replied to your help request or offer',
        'conversation_private_received' => 'Receive a private message',
        'conversation_private_reaction' => 'A reaction to your private message',
        'loop_reaction_created' => 'A reaction to your message in a Loop',

        // TASK-1702
        'blog_co_author_added' => 'You were added as a co-author of an article',
        'blog_todo_assigned' => 'An article task is assigned to you',

        // TASK-1697
        'blog_comment_created' => 'A new comment on your article',

        // TASK-1786 — the label shown in notification settings.
        'entraide_comment_created' => 'Comments on my offers and help requests',
        'loop_invitation' => 'Invitation to join a Loop',
        'loop_member_added' => 'Added to a Loop',

        // TASK-1381 — two labels, because these are two facts. The member must
        // know what happened without having to open anything.
        'loop_join_request_accepted' => 'Your request to join was accepted',
        'loop_join_request_rejected' => 'Your request to join was not accepted',

        // TASK-1802 (Cyril's request) — a new event proposed in a Loop.
        'loop_event_created' => 'A new event was proposed',

        // TASK-1810 (demande Cyril, 12/11) — comments or reactions on my Feed items.
        'feed_post_comment_created' => 'Comments on my Feed items',
        'feed_post_mention_created' => 'Mentions in Feed announcements',
        // TASK-1942 — mention dans un commentaire d'article ou d'entraide.
        'blog_comment_mention_created' => 'I am mentioned in an article comment',
        'blog_post_mention_created' => 'I am mentioned in an article',
        'entraide_comment_mention_created' => 'I am mentioned in a comment on a help request or offer',
        'feed_comment_mention_created' => 'I am mentioned in a Feed comment',
        'feed_post_reaction_created' => 'Reactions on my Feed items',
    ],

    /*
     * TASK-1725 — the SAME facts, naming the Loop.
     *
     * A separate group rather than a `:loop` placeholder inside `keys`: the
     * name is not always known at render time (deleted Loop, other tenant), and
     * a sentence with a hole fed an empty string would read « Added to the Loop
     * "" ». Both forms coexist; the view picks according to what it has.
     *
     * These keys are a SUBSET of `keys`: only notifications whose OBJECT can be
     * named. TASK-1757 — that meant "a Loop" until now; a help exchange is
     * named too (first name, listing title, time), so the placeholder is no
     * longer always `:loop`.
     */
    'keys_named' => [
        // TASK-1916 C4 — named ONLY here (authenticated Centre).
        'loop_help_request_relay_pending' => 'A help request is waiting for your approval for the Loop ":loop"',
        'loop_help_request_relay_approved' => 'Your help request was sent to the Loop ":loop"',
        'loop_help_request_relay_rejected' => 'Your help request was not accepted for the Loop ":loop"',
        'loop_poll_created' => 'A new poll was posted in the Loop “:loop”',
        'loop_article_published' => 'A new article was published in the Loop “:loop”',
        'loop_dossier_file_uploaded' => 'Files were uploaded in the Loop “:loop”',
        'loop_roadmap_item_created' => 'An action was added to the Roadmap of the Loop “:loop”',
        'loop_roadmap_item_moved' => 'A Roadmap action moved forward in the Loop “:loop”',
        'loop_journal_entry_created' => 'An entry was written in the Journal of the Loop “:loop”',
        // TASK-1879
        'loop_watch_item_created' => 'A new watch item was shared in the Loop “:loop”',
        // TASK-1772 — nommee UNIQUEMENT ici : le Centre est derriere
        // l'authentification. `push_title` et le sujet d'email restent
        // generiques (ecran verrouille, apercu de boite mail).
        'loop_mention_created' => '“:prenom” mentioned you in the Loop “:loop”',
        // TASK-1797 — separate key, not a rewrite of the one above: a
        // collective mention never named you personally. Same
        // `notification_key`, same recipient, same event — only the TEXT
        // differs, read by `sujetsDesMentions()` when the message carries
        // `mention_all`.
        'loop_mention_all_created' => '“:prenom” mentioned all the members of the Loop “:loop”',
        // TASK-1757 — see the French file for why this surface only.
        'transaction_proposal_created' => ':prenom replies to “:titre” — :temps',
        'conversation_private_received' => ':prenom sent you a private message',
        'conversation_private_reaction' => ':prenom reacted to your message',
        'loop_reaction_created' => ':prenom reacted to your message',
        // TASK-1786 — named ONLY here. `:type` carries "mutual aid offer" or
        // "help request", resolved by the controller, which is what lets ONE
        // key serve both listing types.
        'entraide_comment_created' => ':prenom commented on your :type “:titre”',
        'loop_invitation' => 'Invitation to join the :loop Loop',
        'loop_member_added' => 'Added to the :loop Loop',
        'loop_join_request_accepted' => 'Your request to join :loop was accepted',
        'loop_join_request_rejected' => 'Your request to join :loop was not accepted',

        // TASK-1775 (CDC C4) — named ONLY here, same reasoning as the entries
        // above.
        'loop_help_request_created' => 'A help request was published in the :loop Loop',

        // TASK-1802 — named ONLY here, same reasoning as the entries above.
        'loop_event_created' => 'A new event was proposed in the :loop Loop',
    ],

    // TASK-1725 — « Open » did not say what. The label now follows the object.
    'open_loop' => 'Open the Loop',

    // Fallback when a catalogue key has no label yet. It must never show the
    // technical key: that means nothing to a member.
    // TASK-1772 — a message can be a photo only: `loop_messages.body` is
    // then empty, and the quote block would look broken.
    'mention_email_excerpt_empty' => '(message with no text)',

    'key_fallback' => 'Notification',

    /*
    |--------------------------------------------------------------------------
    | Notification emails (TASK-1378)
    |--------------------------------------------------------------------------
    |
    | The sub-array is named after the catalogue key with DOTS REPLACED:
    | `loop.invitation` becomes `loop_invitation`. A dot would be read as a
    | group hierarchy by the translation resolver, making the key unreachable
    | for a reason unrelated to its content.
    |
    | `:url` is rendered TWICE by the deliverer: with the real address for the
    | send, with a redacted marker for archiving. Do not hard-code a link here:
    | those two renders are what protect the token.
    |
    */
    'blog_comment_email_excerpt_empty' => '(comment without text)',
    // TASK-1786 — meme repli pour un commentaire d'entraide sans texte.
    'entraide_comment_email_excerpt_empty' => '(comment without text)',
    // TASK-1810 — same fallback for a Feed comment without text.
    'feed_post_comment_email_excerpt_empty' => '(comment without text)',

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
        // TASK-1786 — language FALLBACK only. The authoritative template is the
        // administrable `entraide_comment_created` (seeder + migration); this is
        // used only if it is missing. Generic subject: a mailbox preview is read
        // without unlocking, same doctrine as `push_title`.
        // TASK-1808 §6 — fallback. The authoritative template is the
        // administrable `entraide_evaluation_invite` (seeder + migration);
        // this only serves if it is missing.
        'entraide_evaluation_invite' => [
            'subject' => 'A quick word on the help you received?',
            'body' => '<p>Hello,</p><p>Your mutual aid with :aidant is complete.</p><p>You can leave them a review.</p><p><a href=":url">Leave a review</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>Thank you for keeping mutual aid alive on BouclePro.</p>',
        ],

        // TASK-1809 §4 — fallback. The authoritative template is the
        // administrable `entraide_review_received` (seeder + migration);
        // this only serves if it is missing.
        // TASK-1905 — repli si le gabarit global est absent.
        'child_safety_report_alert' => [
            'subject' => '[:app] Priority report to review',
            'body' => '<p>A new "Child safety" report was recorded on :date in the organization <strong>:org</strong>. This message contains neither its content nor the identity of its author.</p><p><a href=":url">Open pending reports</a></p>',
        ],

        'entraide_review_received' => [
            'subject' => ':aide left you a review!',
            'body' => '<p>Hello,</p><p>:aide left you a review for your mutual aid.</p><p style="font-size:20px;letter-spacing:2px">:etoiles <span style="font-size:14px;color:#777">(:note)</span></p><p>:commentaire</p><p>Thank you for keeping mutual aid alive on BouclePro.</p>',
        ],

        'entraide_comment_created' => [
            'subject' => 'A member commented on your mutual aid',
            'body' => '<p>Hello,</p><p>A member left a comment on your mutual aid.</p><p><a href=":url">View the comment</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>A comment commits to nothing: no mutual aid started, no accepted help, no promised time.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],

        // TASK-1934 C4.c — fallback of the `blog_comment_by_user` template, same doctrine as above.
        'blog_comment_by_user' => [
            'subject' => 'Someone replied to your comment',
            'body' => '<p>Hello,</p><p>Someone replied to your comment on <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Read and reply</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>No rush: reply whenever you wish.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],

        'blog_comment_created' => [
            'subject' => 'Someone commented on your article',
            'body' => '<p>Hello,</p><p>Someone left a comment on your article <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Read the comment</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>No rush: the comment will wait for you.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],

        // TASK-1810 — fallback, same doctrine: `:prenom` (the commenter's
        // first name), `:contexte` (what the Feed card shows) and
        // `:extrait` (the comment text) stay PLACEHOLDERS, never a
        // hardcoded address.
        'feed_post_comment_created' => [
            'subject' => 'Comment on the Feed',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> just commented on the Feed about something that concerns you: <strong>:contexte</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">View in the Feed</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>No rush: you don’t need to sign in to read it.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        // TASK-1880 — fallback for the `feed_post_mention_created` template.
        // TASK-1884 #1 — repli du gabarit `blog_co_author_added` : `:prenom`, `:titre`,
        // `:url` et `:reglages` restent des JETONS.
        // TASK-1884 #7 — repli du gabarit `blog_todo_assigned` (jetons :tache, :titre_court, :titre, :prenom, :date, :url, :reglages).
        'blog_todo_assigned' => [
            'subject' => ':tache on “:titre_court”',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> assigned you a task on the article <strong>:titre</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:tache</blockquote><p>Task created on :date.</p><p><a href=":url">Open the article</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'blog_co_author_added' => [
            'subject' => ':prenom made you co-author of an article',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> made you co-author of an article: <strong>:titre</strong>.</p><p>Here is the link to this article:</p><p><a href=":url">Open the article</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        // TASK-1942 — repli du gabarit global `comment_mention_created` (une entrée par clé du catalogue) : `:prenom`, `:titre`, `:extrait`, `:url` et `:reglages` restent des JETONS.
        // TASK-1950 C10 — repli du gabarit `blog_post_mention_created`.
        'blog_post_mention_created' => [
            'subject' => ':prenom mentioned you in “:titre”',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> mentioned you in the article <strong>:titre</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:resume</blockquote><p>Category: :categorie<br>Loops: :boucles</p><p><a href=":url">Read the article</a></p>',
        ],
        'blog_comment_mention_created' => [
            'subject' => ':prenom mentioned you in a comment',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> mentioned you in a comment on <strong>:titre</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">View the comment</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'entraide_comment_mention_created' => [
            'subject' => ':prenom mentioned you in a comment',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> mentioned you in a comment on <strong>:titre</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">View the comment</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'feed_comment_mention_created' => [
            'subject' => ':prenom mentioned you in a comment',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> mentioned you in a comment on <strong>:titre</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">View the comment</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'feed_post_mention_created' => [
            'subject' => ':prenom tagged you on the Feed',
            'body' => '<p>Hello,</p><p><strong>:prenom</strong> tagged you in a Feed announcement:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:message</blockquote><p><a href=":url">View the announcement in the Feed</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'loop_mention_created' => [
            'subject' => 'You were mentioned in a Loop',
            // TASK-1772 — see the French file: both the excerpt and the
            // settings link stay placeholders, never hardcoded addresses.
            'body' => '<p>Hello,</p><p>Someone mentioned you in a message from a Loop.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Read the message</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>No rush: the message will wait for you.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        // TASK-1797 — fallback for the COLLECTIVE mention. Mirrors the
        // French file: never says "mentioned you", nobody was named.
        'loop_mention_all_created' => [
            'subject' => 'All members of a Loop were mentioned',
            'body' => '<p>Hello,</p><p>Someone mentioned all the members of a Loop you belong to.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">:extrait</blockquote><p><a href=":url">Read the message</a></p><p>If the link does not work, copy this address into your browser:<br>:url</p><p>No rush: the message will wait for you.</p><p>See you soon,<br>The BouclePro team</p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
        'loop_join_request_created' => [
            'subject' => 'Someone is asking to join your Loop',
            'body' => '<p>Hello,</p>'
                .'<p>Someone is asking to join a Loop you are responsible for.</p>'
                .'<p><a href=":url">View the request</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],
        // TASK-1751 — FALLBACK, used when the administrable template is
        // missing or disabled. The coherence suite requires it as soon as
        // the `email` channel is declared.
        // TASK-1885 C5 — required by the coherence suite; never used in
        // practice (the email is sent by `SendNewMessageReceivedEmail`).
        'conversation_private_received' => [
            'subject' => 'You received a private message',
            'body' => '<p>Hello,</p>'
                .'<p>A member sent you a private message on BouclePro.</p>'
                .'<p><a href=":url">Read the conversation</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],
        'transaction_proposal_created' => [
            'subject' => 'Someone replied to your help request or offer',
            'body' => '<p>Hello,</p>'
                .'<p>Someone has just replied to a help request or offer you published on BouclePro.</p>'
                .'<p><a href=":url">View the mutual aid</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],
        'loop_invitation' => [
            'subject' => 'You have been invited to join a loop',
            'body' => '<p>Hello,</p>'
                .'<p>You have been invited to join a loop on BouclePro.</p>'
                .'<p><a href=":url">View the invitation</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],
        'loop_member_added' => [
            'subject' => 'You have been added to a Loop',
            'body' => '<p>Hello,</p>'
                .'<p>You have been added to a Loop on BouclePro. You are now a member.</p>'
                .'<p><a href=":url">Open the Loop</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],
        // TASK-1725 — ultimate fallback for an ACCEPTED join request. See the
        // French file for the three layers; deliberately neutral, because at
        // this level neither the Loop nor the decider is known any more.
        'loop_join_request_accepted' => [
            'subject' => 'Your request to join a Loop has been accepted',
            'body' => '<p>Hello,</p>'
                .'<p>Your request to join a Loop on BouclePro has been accepted. You are now a member.</p>'
                .'<p><a href=":url">Open the Loop</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],

        // TASK-1775 (CDC C3) — ultimate fallback for "a help request was
        // published". Same reasoning as the entries above.
        'loop_help_request_created' => [
            'subject' => 'A help request was published in a Loop',
            'body' => '<p>Hello,</p>'
                .'<p>A help request was published in a Loop you are a member of.</p>'
                .'<p><a href=":url">Open the Loop</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>',
        ],

        // TASK-1802 — fallback. The real render goes through the
        // administrable `loop_event_created` template (seeder + migration);
        // this only serves when it is missing or disabled. `:url`,
        // `:reglages`, `:titre`, `:date`, `:boucle` and `:infos` stay
        // TOKENS — a hardcoded address here would escape the deliverer's
        // redaction (guard TASK1379…::test_every_email_body_uses_the_url_placeholder).
        'loop_event_created' => [
            'subject' => ':titre — :date',
            'body' => '<p>Hello,</p>'
                .'<p>A new event has been proposed in the <strong>:boucle</strong> Loop: <strong>:titre</strong>, on :date.</p>'
                .'<p>:infos</p>'
                .'<p>:description</p>'
                .'<p><a href=":url">Open the Loop</a></p>'
                .'<p>If the link does not work, copy this address into your browser:<br>:url</p>'
                .'<p>See you soon,<br>The BouclePro team</p>'
                .'<hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">To stop receiving this email, go to <a href=":reglages">Notification settings</a>.</p>',
        ],
    ],

    // TASK-1802 — the three meeting shapes, composed by `LoopEventMailer`
    // SERVER SIDE, never inside the template (administrable emails carry no
    // conditional).
    // TASK-1931 C2 — the preview of a message without text: the kind of attachment.
    'push_media_photo' => '📷 Photo',
    'push_media_voice' => '🎤 Voice message',
    'push_media_video' => '🎬 Video',
    'push_media_file' => '📎 :name',
    'loop_event_email_description_empty' => '(no description)',
    'loop_event_email_practical_online' => 'Online — meeting link: :url',
    'loop_event_email_practical_hybrid' => 'Hybrid — in person: :location, or online: :url',
    // TASK-1922 — `points_sentence` de `entraide_evaluation_invite` : les
    // points transférés, ou « coup de main offert » à 0 point (décision Q7).
    'entraide_points_sentence' => '{1} :count point has been sent to them.|[2,*] :count points have been sent to them.',
    'entraide_points_sentence_offert' => 'It was a helping hand, freely given.',
    // TASK-1922 — salut des invitations extérieures (calculé par le code).
    'greeting_named' => 'Hello :name,',
    'greeting_anonymous' => 'Hello,',
    // TASK-1922 — email de bienvenue : les points réellement crédités.
    'welcome_points_sentence' => '{0} To get started, discover the help requests and offers of your community.|{1} To get started, :count welcome point is waiting for you: it lets you ask for a first helping hand.|[2,*] To get started, :count welcome points are waiting for you: they let you ask for a first helping hand.',
    // TASK-1922 étape 3 — proposition d'entraide et merci à l'aidant.
    'entraide_points_label' => '{1} :count point|[2,*] :count points',
    'entraide_points_label_offert' => 'a helping hand, freely given',
    'entraide_points_received_sentence' => '{1} :count point has been sent to you.|[2,*] :count points have been sent to you.',
    'entraide_points_received_sentence_offert' => 'It was a helping hand, freely given.',
    'loop_event_email_practical_in_person' => 'In person: :location',

    // TASK-1942 Q — written in place of the loop name when the same help
    // request is shared in other loops of the recipient.
    'boucle_et_autres' => '{1} :loop and 1 other|[2,*] :loop and :nombre others',
    // TASK-1950 C11 — l'appli remplace les emails ; le membre peut les redemander.
    'appli_emails' => [
        'title' => 'Emails and app',
        'hint' => 'When you use the app with notifications turned on, you no longer get by email what already reaches your phone. After :jours days without using the app, emails come back. The newsletter is not affected.',
        'label' => 'Also receive emails when I use the app',
        'save' => 'Save',
        'saved' => 'Your choice is saved.',
    ],
];
