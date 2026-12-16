<?php

/*
 * TASK-1922 step 4 — the default text of each email template.
 *
 * EXACT copy of the `Database\Seeders\SystemEmailTemplateSeeder` catalogue
 * (subject and body, same `{{ variables }}`). Sent when no
 * `system_email_templates` row answers: see `App\Support\Email\TexteParDefaut`.
 *
 * Do not edit by hand: a test (`TASK1922Etape4TextesParDefautTest`) requires
 * equality with the catalogue. Edit the catalogue, then copy it here.
 */

return [
    'new_message' => [
        'subject' => '{{ sender_short_name }} wrote to you about “{{ transaction_title }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} wrote to you about the help exchange “{{ transaction_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
    ],
    'private_message_received' => [
        'subject' => '{{ sender_short_name }} sent you a message',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} sent you a message on {{ organization_name }}:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
    ],
    'entraide_evaluation_invite' => [
        'subject' => 'A word of thanks for {{ aidant_short_name }}?',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>Your help exchange with {{ aidant_short_name }} is complete. {{ points_sentence }}</p><p>If you like, leave them a few words: it’s a lovely way to recognise their help, and it will make their day.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Thank {{ aidant_first_name }}</a></p>',
    ],
    'entraide_review_received' => [
        'subject' => '{{ aide_short_name }} shared feedback on your help',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ aide_short_name }} took the time to share feedback on your help with “{{ transaction_title }}”:</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Thank you for your help: it keeps {{ organization_name }} alive.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
    ],
    // TASK-1934 C4.c — reply to a mutual aid comment (equal to the seeder).
    'blog_comment_by_user' => [
        'subject' => '{{ author_short_name }} replied to your comment on “{{ listing_title }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} replied to your comment on the {{ listing_type }} “{{ listing_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: reply whenever you wish.</p>',
    ],
    'entraide_comment_created' => [
        'subject' => '{{ author_short_name }} commented on your {{ listing_type }} “{{ listing_title }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} responded to your {{ listing_type }} “{{ listing_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>A comment commits no one: reply only if you wish.</p>',
    ],
    'transaction_help_offered' => [
        'subject' => '{{ sender_short_name }} offers to help you',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} saw your request “{{ subject_title }}” and offers to help ({{ points_label }}).</p><p>Take the time to talk it over before you answer.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
    ],
    'transaction_help_requested' => [
        'subject' => '{{ sender_short_name }} would like your help',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} would like to take you up on your offer “{{ subject_title }}” ({{ points_label }}).</p><p>You are free to say yes or no: a quick message is enough to talk it over.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
    ],
    'entraide_accepted_helper' => [
        'subject' => '{{ sender_short_name }} accepted your help',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your help with “{{ title }}”. Thank you for your generosity!</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
    ],
    'entraide_accepted_helped' => [
        'subject' => '{{ sender_short_name }} agreed to help you',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} agreed to help you with “{{ title }}”.</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
    ],
    'entraide_declined' => [
        'subject' => '{{ sender_short_name }} replied about “{{ title }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} can’t take “{{ title }}” further this time.</p><p>Thank you for reaching out: that’s how mutual aid begins.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See other requests and offers</a></p>',
    ],
    'entraide_completed_thanks' => [
        'subject' => 'Thank you for helping {{ sender_short_name }}',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} marked your help with “{{ title }}” as complete. {{ points_received_sentence }}</p><p>Thank you for your help: this is what keeps {{ organization_name }} alive.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
    ],
    'loop_event_created' => [
        'subject' => '{{ author_short_name }} suggests: {{ event_title }}, {{ event_date }}',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} suggests getting together in the <strong>{{ loop_name }}</strong> Loop: <strong>{{ event_title }}</strong>, on {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>No rush: the event will wait for you.</p>',
    ],
    'loop_help_request_created' => [
        'subject' => '{{ requester_short_name }} could use a hand in “{{ loop_name }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} could use a hand in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>If you can help, even a little, your reply will count. And if you can’t, no worries.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See the request</a></p>',
    ],
    'loop_invitation' => [
        'subject' => '{{ sender_name }} invites you to the “{{ loop_name }}” Loop',
        'body' => '<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> invites you to join the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the invitation and join the Loop</a></p><p>This invitation expires on {{ expires_at }}.</p>',
    ],
    'loop_join_request_accepted' => [
        'subject' => 'Welcome to the “{{ loop_name }}” Loop!',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your request: you’re now part of the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>',
    ],
    'loop_join_request_created' => [
        'subject' => '{{ requester_short_name }} would like to join “{{ loop_name }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} would like to join the <strong>{{ loop_name }}</strong> Loop, which you look after.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ requester_first_name }}</a></p><p>{{ requester_first_name }} is waiting for your answer: a yes or a no is a sign of care.</p>',
    ],
    'loop_join_requests_accepted_grouped' => [
        'subject' => 'Welcome to {{ loops_count }} Loops on {{ organization_name }}!',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>Your requests have been accepted: the <strong>{{ loop_names }}</strong> Loops welcome you on {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See my Loops</a></p>',
    ],
    'loop_member_added' => [
        'subject' => '{{ sender_short_name }} welcomes you to the “{{ loop_name }}” Loop',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} has welcomed you into the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}. You’re now part of it: come and say hello!</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>',
    ],
    'loop_mention_all_created' => [
        'subject' => '{{ author_short_name }} is talking to the whole “{{ loop_name }}” Loop',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to every member of the <strong>{{ loop_name }}</strong> Loop, including you:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>',
    ],
    'loop_mention_created' => [
        'subject' => '{{ author_short_name }} mentioned you in “{{ loop_name }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to you in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>',
    ],
    'blog_comment_created' => [
        'subject' => '{{ author_short_name }} commented on your article “{{ post_title }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} commented on your article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the comment</a></p><p>No rush: the comment will wait for you.</p>',
    ],
    'blog_contribution_invitation' => [
        'subject' => '{{ sender_name }} invites you to read “{{ article_title }}”',
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to read the article <strong>{{ article_title }}</strong> and contribute to it.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article</a></p>
',
    ],
    'blog_todo_assigned' => [
        'subject' => '{{ author_short_name }} has a task for you: {{ todo_title }}',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} has a task for you on the article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Task created on {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the article</a></p>',
    ],
    'feed_post_comment_created' => [
        'subject' => '{{ author_short_name }} replied on the Feed',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} replied on the Feed about something that concerns you: <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View in the Feed</a></p><p>No rush: the comment will wait for you.</p>',
    ],
    'blog_post_mention_created' => [
        'subject' => '{{ author_first_name }} mentioned you in “{{ post_title_short }}”',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_first_name }} mentioned you in the article “<strong>{{ post_title }}</strong>”.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_summary }}</blockquote><p>Category: {{ post_category }}<br>Loops: {{ post_loops }}</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article</a></p>',
    ],
    'comment_mention_created' => [
        'subject' => '{{ author_short_name }} mentioned you in a comment',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} mentioned you in a comment on {{ content_type }} <strong>{{ content_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the comment</a></p>',
    ],
    'feed_post_mention_created' => [
        'subject' => '{{ author_short_name }} tagged you on the Feed',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} tagged you in a Feed announcement:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the announcement in the Feed</a></p>',
    ],
    'affectation-points-suite-inscription' => [
        'subject' => 'Welcome, {{ recipient_first_name }}!',
        'body' => '<p>Hello {{ recipient_first_name }},</p><p>We are happy to welcome you to {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Discover help exchanges</a></p>
',
    ],
    'confirmation-email-suite-inscription' => [
        'subject' => 'Confirm your email address',
        'body' => '<p>Hello {{ recipient_first_name }},</p>
<p>One last step: confirm your email address.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm my address</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>24 hours</strong>. After that, you can request a new one from the waiting page.</p>
<p>If you did not create this account, you can ignore this message.</p>
<p>To receive our next messages, make sure emails sent by “relai-smtp.net” do not end up in your junk (spam) folder.</p>',
    ],
    'liaison-comptes-confirmation' => [
        'subject' => 'Confirm linking your two accounts',
        'body' => '<p>Hello {{ recipient_first_name }},</p>
<p>You asked to switch from <strong>{{ source_organization }}</strong> to <strong>{{ target_organization }}</strong>.</p>
<p>If this was you, confirm it: you will then be able to switch between them in one click, without a password.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm and continue</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>15 minutes</strong> and can only be used once.</p>
<p>Wasn\'t you? Ignore this message: nothing will be linked.</p>',
    ],
    'liaison-comptes-creee' => [
        'subject' => 'Your accounts are now linked',
        'body' => '<p>Hello {{ recipient_first_name }},</p>
<p>Your account and your <strong>{{ other_organization }}</strong> account are now linked: you can switch between them in one click from your avatar menu.</p>
<p>Data from both organizations remains separate.</p>
<p>You can revoke this link at any time, from either account:</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Manage my linked accounts</a></p>
<p>If you did not create this link, revoke it and change your password.</p>',
    ],
    'organization_invitation' => [
        'subject' => '{{ sender_name }} invites you to join {{ organization_name }}',
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization_name }}</strong>, a mutual-aid space where everyone can ask for or offer a helping hand.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization_name }}</a></p>
<p>This link expires on {{ expires_at }}.</p>
',
    ],
    'referral_invitation' => [
        'subject' => '{{ sender_name }} invites you to join {{ organization }}',
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization }}</strong> and left you this message:</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization }}</a></p>
',
    ],
];
