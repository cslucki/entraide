<?php

/*
 * TASK-1922 étape 4 — le texte par défaut de chaque gabarit d'email.
 *
 * Copie EXACTE du catalogue `Database\Seeders\SystemEmailTemplateSeeder`
 * (objet et corps, mêmes `{{ variables }}`). Il part quand aucune ligne
 * `system_email_templates` ne répond : voir `App\Support\Email\TexteParDefaut`.
 *
 * Ne pas modifier à la main : un test (`TASK1922Etape4TextesParDefautTest`)
 * exige l'égalité avec le catalogue. Modifier le catalogue, puis recopier ici.
 */

return [
    'new_message' => [
        'subject' => "{{ sender_short_name }} vous a écrit au sujet de «\u{00A0}{{ transaction_title }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a écrit concernant l’entraide sur «&nbsp;{{ transaction_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
    ],
    'private_message_received' => [
        'subject' => '{{ sender_short_name }} vous a envoyé un message',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a envoyé un message sur {{ organization_name }} :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
    ],
    'entraide_evaluation_invite' => [
        'subject' => 'Un mot pour remercier {{ aidant_short_name }} ?',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>Votre entraide avec {{ aidant_short_name }} est terminée. {{ points_sentence }}</p><p>Si vous le souhaitez, laissez-lui quelques mots : c’est une belle façon de reconnaître son aide, et cela lui fera plaisir.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Remercier {{ aidant_first_name }}</a></p>',
    ],
    'entraide_review_received' => [
        'subject' => '{{ aide_short_name }} a partagé son ressenti sur votre aide',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur votre entraide «&nbsp;{{ transaction_title }}&nbsp;» :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour votre aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
    ],
    'entraide_comment_created' => [
        'subject' => "{{ author_short_name }} a commenté votre {{ listing_type }} «\u{00A0}{{ listing_title }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à votre {{ listing_type }} «&nbsp;{{ listing_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : vous répondez si vous le souhaitez.</p>',
    ],
    'transaction_help_offered' => [
        'subject' => '{{ sender_short_name }} propose de vous aider',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu votre demande «&nbsp;{{ subject_title }}&nbsp;» et propose de vous aider ({{ points_label }}).</p><p>Prenez le temps d’en parler ensemble avant de donner votre réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
    ],
    'transaction_help_requested' => [
        'subject' => '{{ sender_short_name }} aimerait profiter de votre aide',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de votre proposition «&nbsp;{{ subject_title }}&nbsp;» ({{ points_label }}).</p><p>Vous restez libre de votre réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
    ],
    'entraide_accepted_helper' => [
        'subject' => '{{ sender_short_name }} accepte votre aide',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre aide pour «&nbsp;{{ title }}&nbsp;». Merci pour votre générosité !</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
    ],
    'entraide_accepted_helped' => [
        'subject' => '{{ sender_short_name }} accepte de vous aider',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de vous aider pour «&nbsp;{{ title }}&nbsp;».</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
    ],
    'entraide_declined' => [
        'subject' => "{{ sender_short_name }} vous a répondu pour «\u{00A0}{{ title }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour «&nbsp;{{ title }}&nbsp;».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>',
    ],
    'entraide_completed_thanks' => [
        'subject' => 'Merci pour votre aide à {{ sender_short_name }}',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide «&nbsp;{{ title }}&nbsp;» est terminée. {{ points_received_sentence }}</p><p>Merci pour votre aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
    ],
    'loop_event_created' => [
        'subject' => '{{ author_short_name }} propose : {{ event_title }}, {{ event_date }}',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous propose un moment ensemble dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement vous attend, vous y répondrez quand vous voudrez.</p>',
    ],
    'loop_help_request_created' => [
        'subject' => "{{ requester_short_name }} a besoin d’un coup de main dans «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si vous pouvez aider, même un peu, votre réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>',
    ],
    'loop_invitation' => [
        'subject' => "{{ sender_name }} vous invite dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> vous invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>',
    ],
    'loop_join_request_accepted' => [
        'subject' => "Bienvenue dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}» !",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre demande : vous faites maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>',
    ],
    'loop_join_request_created' => [
        'subject' => "{{ requester_short_name }} aimerait rejoindre «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que vous animez.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend votre réponse : un oui comme un non est une marque d’attention.</p>',
    ],
    'loop_join_requests_accepted_grouped' => [
        'subject' => 'Bienvenue dans {{ loops_count }} Boucles sur {{ organization_name }} !',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>Vos demandes sont acceptées : les Boucles <strong>{{ loop_names }}</strong> vous accueillent sur {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p>',
    ],
    'loop_member_added' => [
        'subject' => "{{ sender_short_name }} vous accueille dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Vous en faites maintenant partie : venez dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>',
    ],
    'loop_mention_all_created' => [
        'subject' => "{{ author_short_name }} s’adresse à toute la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont vous :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>',
    ],
    'loop_mention_created' => [
        'subject' => "{{ author_short_name }} s’adresse à vous dans «\u{00A0}{{ loop_name }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à vous dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>',
    ],
    'blog_comment_created' => [
        'subject' => "{{ author_short_name }} a commenté votre article «\u{00A0}{{ post_title }}\u{00A0}»",
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté votre article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire vous attend, vous y répondrez quand vous voudrez.</p>',
    ],
    'blog_contribution_invitation' => [
        'subject' => "{{ sender_name }} vous invite à lire «\u{00A0}{{ article_title }}\u{00A0}»",
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>
',
    ],
    'blog_todo_assigned' => [
        'subject' => '{{ author_short_name }} vous confie une tâche : {{ todo_title }}',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous confie une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>',
    ],
    'feed_post_comment_created' => [
        'subject' => '{{ author_short_name }} a réagi sur le Flux',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi sur le Flux, à propos d’un sujet qui vous concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : le commentaire vous attend.</p>',
    ],
    'feed_post_mention_created' => [
        'subject' => '{{ author_short_name }} vous a identifié sur le Flux',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’annonce dans le Flux</a></p>',
    ],
    'affectation-points-suite-inscription' => [
        'subject' => 'Bienvenue, {{ recipient_first_name }} !',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p><p>Nous sommes heureux de vous accueillir sur {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les entraides</a></p>
',
    ],
    'confirmation-email-suite-inscription' => [
        'subject' => 'Confirmez votre adresse email',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu\'une étape : confirmer votre adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, vous pourrez en demander un nouveau depuis la page d\'attente.</p>
<p>Si vous n\'êtes pas à l\'origine de cette inscription, vous pouvez ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifiez que les emails envoyés par «&nbsp;relai-smtp.net&nbsp;» n\'arrivent pas dans vos indésirables (spam).</p>',
    ],
    'liaison-comptes-confirmation' => [
        'subject' => 'Confirmez la liaison de vos deux comptes',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Vous avez demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c\'est bien vous, confirmez : vous pourrez ensuite passer de l\'une à l\'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu\'une fois.</p>
<p>Ce n\'était pas vous ? Ignorez ce message : rien ne sera lié.</p>',
    ],
    'liaison-comptes-creee' => [
        'subject' => 'Vos comptes sont maintenant liés',
        'body' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Votre compte et votre compte de <strong>{{ other_organization }}</strong> sont maintenant liés : vous pouvez passer de l\'un à l\'autre en un clic, depuis le menu de votre avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Vous pouvez révoquer ce lien à tout moment, depuis l\'un ou l\'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si vous n\'êtes pas à l\'origine de cette liaison, révoquez-la et changez votre mot de passe.</p>',
    ],
    'organization_invitation' => [
        'subject' => '{{ sender_name }} vous invite à rejoindre {{ organization_name }}',
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization_name }}</strong>, un espace d’entraide où chacun peut demander ou proposer un coup de main.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p>Ce lien expire le {{ expires_at }}.</p>
',
    ],
    'referral_invitation' => [
        'subject' => '{{ sender_name }} vous invite à rejoindre {{ organization }}',
        'body' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization }}</strong> et vous a laissé ce message :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>
',
    ],
];
