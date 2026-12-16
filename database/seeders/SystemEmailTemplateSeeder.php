<?php

namespace Database\Seeders;

use App\Models\SystemEmailTemplate;
use Illuminate\Database\Seeder;

class SystemEmailTemplateSeeder extends Seeder
{
    private array $templateDefinitions = [
        // TASK-1694 bug N — le gabarit de confirmation d'adresse entre au
        // CATALOGUE. Il etait ne par migration (bug D) et vivait hors de toute
        // liste : l'ecran d'administration ne savait donc pas afficher son
        // « modele systeme par defaut », et `store()` ne savait pas le
        // pre-remplir. Le texte est celui de la migration, a l'identique.
        'confirmation-email-suite-inscription' => [
            'name_fr' => 'Confirmation email suite inscription',
            'name_en' => 'Email confirmation after signup',
            'subject_fr' => 'Confirme ton adresse email',
            'subject_en' => 'Confirm your email address',
            // TASK-1707 L1 + F5 — les accents, et l'URL EN CLAIR.
            //
            // La table ne stocke que `content_html` : la version texte brut de
            // l'email est derivee en retirant les balises, ce qui fait
            // disparaitre le `href`. Le destinataire dont le client affiche le
            // texte brut lisait donc « Confirmer mon adresse » SANS adresse, et
            // ne pouvait pas valider son compte. L'URL ecrite en toutes lettres
            // survit au deshabillage des balises.
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu\'une étape : confirmer ton adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, tu pourras en demander un nouveau depuis la page d\'attente.</p>
<p>Si tu n\'es pas à l\'origine de cette inscription, tu peux ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifie que les emails envoyés par «&nbsp;relai-smtp.net&nbsp;» n\'arrivent pas dans tes indésirables (spam).</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>One last step: confirm your email address.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm my address</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>24 hours</strong>. After that, you can request a new one from the waiting page.</p>
<p>If you did not create this account, you can ignore this message.</p>
<p>To receive our next messages, make sure emails sent by “relai-smtp.net” do not end up in your junk (spam) folder.</p>',
            'variables' => ['name', 'url', 'recipient_first_name'],
        ],
        // TASK-1694 bug H — renomme : l'email annonce l'AFFECTATION DES POINTS.
        'affectation-points-suite-inscription' => [
            'name' => 'Affectation points suite inscription',
            'name_en' => 'Points granted after signup',
            'subject_fr' => 'Bienvenue, {{ recipient_first_name }} !',
            'subject_en' => 'Welcome, {{ recipient_first_name }}!',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Nous sommes heureux de t’accueillir sur {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les entraides</a></p>
',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>We are happy to welcome you to {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Discover help exchanges</a></p>
',
            'variables' => ['name', 'url', 'recipient_first_name', 'welcome_points', 'welcome_points_sentence'],
        ],
        'new_message' => [
            'name_fr' => 'Nouveau message reçu',
            'name_en' => 'New message received',
            'subject_fr' => "{{ sender_short_name }} t’a écrit au sujet de «\u{00A0}{{ transaction_title }}\u{00A0}»",
            'subject_en' => '{{ sender_short_name }} wrote to you about “{{ transaction_title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’a écrit concernant l’entraide sur «&nbsp;{{ transaction_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} wrote to you about the help exchange “{{ transaction_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
            // `sender_first_name` est fourni par `NewMessageReceived` et donc
            // utilisable dans le gabarit ; l'ecran d'administration doit le dire.
            'variables' => ['name', 'sender_first_name', 'sender_name', 'transaction_title', 'message_preview', 'url', 'recipient_first_name', 'sender_short_name'],
        ],

        // TASK-1795 correctif 2 — la DISCUSSION PRIVEE, distincte de l'entraide.
        //
        // `new_message` juste au-dessus reste le gabarit des messages d'un
        // ECHANGE : son texte parle d'echange et interpole
        // `{{ transaction_title }}`. Une discussion privee n'a ni service ni
        // demande — cette variable y valait « Echange », un mot invente par un
        // repli. `Transaction::isDirectConversation()` tranche entre les deux,
        // et `NewMessageReceived::toMail()` choisit le slug a partir d'elle.
        //
        // Pose AUSSI par la migration jumelle
        // `2026_11_09_160000_add_private_message_received_email_template`, qui
        // sert les bases DEJA installees qu'un seeder ne revisite pas. Les deux
        // textes sont identiques, et la migration a ete GENEREE depuis cette
        // entree — la divergence est impossible a la naissance. Ecrire la
        // migration seule avait fait rougir les deux gates en T1720 : une base
        // reconstruite n'aurait JAMAIS eu le gabarit.
        'private_message_received' => [
            'name_fr' => 'Message privé reçu',
            'name_en' => 'Private message received',
            'subject_fr' => '{{ sender_short_name }} t’a envoyé un message',
            'subject_en' => '{{ sender_short_name }} sent you a message',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’a envoyé un message sur {{ organization_name }} :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} sent you a message on {{ organization_name }}:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
            // Obligatoire : `ligne()` lit `$def['variables']` SANS repli.
            // Meme liste que la migration jumelle.
            'variables' => ['sender_first_name', 'sender_name', 'recipient_name', 'organization_name', 'message_preview', 'message_url', 'app_name', 'recipient_first_name', 'sender_short_name'],
        ],

        'transaction_status_changed' => [
            'name_fr' => 'Mise à jour de votre entraide',
            'name_en' => 'Mutual aid status update',
            'subject_fr' => 'Mise à jour de ton entraide — {{ status_label }}',
            'subject_en' => 'Your mutual aid has been updated — {{ status_label }}',
            'content_html_fr' => '<h1>Mise à jour de ton entraide</h1>
<p>Bonjour {{ name }},</p>
<p>Le statut de ton entraide <strong>{{ title }}</strong> a changé : <strong>{{ status_label }}</strong>.</p>
<p>Points : {{ points }} pts</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
            'content_html_en' => '<h1>Your mutual aid has been updated</h1>
<p>Hello {{ name }},</p>
<p>The status of your mutual aid <strong>{{ title }}</strong> changed to: <strong>{{ status_label }}</strong>.</p>
<p>Points: {{ points }} pts</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View conversation</a></p>',
            'variables' => ['name', 'title', 'status_label', 'points', 'url'],
        ],
        // TASK-1922 étape 3 — les 6 textes qui remplacent les deux gabarits
        // à tout faire (`transaction_proposal_created`, `transaction_status_changed`).
        'transaction_help_offered' => [
            'name_fr' => 'Proposition d’aide sur votre demande',
            'name_en' => 'Offer of help on your request',
            'subject_fr' => '{{ sender_short_name }} propose de t’aider',
            'subject_en' => '{{ sender_short_name }} offers to help you',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu ta demande «&nbsp;{{ subject_title }}&nbsp;» et propose de t’aider ({{ points_label }}).</p><p>Prends le temps d’en parler ensemble avant de donner ta réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} saw your request “{{ subject_title }}” and offers to help ({{ points_label }}).</p><p>Take the time to talk it over before you answer.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'organization_name', 'subject_title', 'points_proposed', 'points_label', 'exchange_url', 'app_name'],
        ],
        'transaction_help_requested' => [
            'name_fr' => 'Demande d’aide sur votre proposition',
            'name_en' => 'Request for the help you offer',
            'subject_fr' => '{{ sender_short_name }} aimerait profiter de ton aide',
            'subject_en' => '{{ sender_short_name }} would like your help',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de ta proposition «&nbsp;{{ subject_title }}&nbsp;» ({{ points_label }}).</p><p>Tu restes libre de ta réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} would like to take you up on your offer “{{ subject_title }}” ({{ points_label }}).</p><p>You are free to say yes or no: a quick message is enough to talk it over.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'organization_name', 'subject_title', 'points_proposed', 'points_label', 'exchange_url', 'app_name'],
        ],
        'entraide_accepted_helper' => [
            'name_fr' => 'Votre aide est acceptée',
            'name_en' => 'Your help was accepted',
            'subject_fr' => '{{ sender_short_name }} accepte ton aide',
            'subject_en' => '{{ sender_short_name }} accepted your help',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté ton aide pour «&nbsp;{{ title }}&nbsp;». Merci pour ta générosité !</p><p>Il ne reste plus qu’à t’organiser avec {{ sender_first_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your help with “{{ title }}”. Thank you for your generosity!</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
            'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
        ],
        'entraide_accepted_helped' => [
            'name_fr' => 'L’aidant accepte de vous aider',
            'name_en' => 'Your helper agreed to help',
            'subject_fr' => '{{ sender_short_name }} accepte de t’aider',
            'subject_en' => '{{ sender_short_name }} agreed to help you',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de t’aider pour «&nbsp;{{ title }}&nbsp;».</p><p>Il ne reste plus qu’à t’organiser avec {{ sender_first_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} agreed to help you with “{{ title }}”.</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
            'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
        ],
        'entraide_declined' => [
            'name_fr' => 'Entraide déclinée',
            'name_en' => 'Help exchange declined',
            'subject_fr' => "{{ sender_short_name }} t’a répondu pour «\u{00A0}{{ title }}\u{00A0}»",
            'subject_en' => '{{ sender_short_name }} replied about “{{ title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour «&nbsp;{{ title }}&nbsp;».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} can’t take “{{ title }}” further this time.</p><p>Thank you for reaching out: that’s how mutual aid begins.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See other requests and offers</a></p>',
            'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
        ],
        'entraide_completed_thanks' => [
            'name_fr' => 'Merci à l’aidant (entraide terminée)',
            'name_en' => 'Thank-you to the helper (exchange completed)',
            'subject_fr' => 'Merci pour ton aide à {{ sender_short_name }}',
            'subject_en' => 'Thank you for helping {{ sender_short_name }}',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que ton entraide «&nbsp;{{ title }}&nbsp;» est terminée. {{ points_received_sentence }}</p><p>Merci pour ton aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} marked your help with “{{ title }}” as complete. {{ points_received_sentence }}</p><p>Thank you for your help: this is what keeps {{ organization_name }} alive.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
            'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
        ],
        'referral_invitation' => [
            'name_fr' => 'Invitation parrainage',
            'name_en' => 'Referral invitation',
            'subject_fr' => '{{ sender_name }} t’invite à rejoindre {{ organization }}',
            'subject_en' => '{{ sender_name }} invites you to join {{ organization }}',
            'content_html_fr' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à rejoindre <strong>{{ organization }}</strong> et t’a laissé ce message :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>
',
            'content_html_en' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization }}</strong> and left you this message:</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization }}</a></p>
',
            'variables' => ['sender_name', 'recipient_name', 'sender_message', 'referral_link', 'recipient_greeting'],
        ],
        'ai_budget_exceeded' => [
            'name_fr' => 'Alerte budget IA dépassé',
            'name_en' => 'AI budget exceeded alert',
            'subject_fr' => 'Alerte budget IA — {{ scenario_id }}',
            'subject_en' => 'AI budget alert — {{ scenario_id }}',
            'content_html_fr' => '<h1>Alerte budget IA</h1>
<p>Bonjour {{ name }},</p>
<p>Le scénario IA <strong>{{ scenario_id }}</strong> a dépassé son budget.</p>
<ul>
<li>Coût actuel : <strong>{{ current_cost }} €</strong></li>
<li>Limite : <strong>{{ budget_limit }} €</strong></li>
</ul>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les détails</a></p>',
            'content_html_en' => '<h1>AI Budget Alert</h1>
<p>Hello {{ name }},</p>
<p>The AI scenario <strong>{{ scenario_id }}</strong> has exceeded its budget.</p>
<ul>
<li>Current cost: <strong>{{ current_cost }} €</strong></li>
<li>Limit: <strong>{{ budget_limit }} €</strong></li>
</ul>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See details</a></p>',
            'variables' => ['name', 'scenario_id', 'current_cost', 'budget_limit', 'url'],
        ],
        'blog_contribution_invitation' => [
            'name_fr' => 'Invitation contribuer article',
            'name_en' => 'Blog contribution invitation',
            'subject_fr' => "{{ sender_name }} t’invite à lire «\u{00A0}{{ article_title }}\u{00A0}»",
            'subject_en' => '{{ sender_name }} invites you to read “{{ article_title }}”',
            'content_html_fr' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>
',
            'content_html_en' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to read the article <strong>{{ article_title }}</strong> and contribute to it.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article</a></p>
',
            'variables' => ['sender_name', 'recipient_name', 'sender_message', 'article_url', 'article_title', 'register_url', 'recipient_greeting', 'invitation_url'],
        ],
        /*
         * TASK-1720 volet C — « ajoute » n'est pas « invite ».
         *
         * L'ajout direct empruntait `loop_invitation`, dont le sujet dit
         * « X vous invite a rejoindre ». Or la personne EST membre quand elle
         * lit le message : il n'y a rien a accepter, aucun lien a suivre pour
         * entrer. Le texte decrivait une demarche qui n'existait pas.
         *
         * Pas d'accroche de Boucle ici, contrairement a l'invitation
         * ci-dessous : en recette, elle affichait une ligne en italique qui
         * n'apprend rien a quelqu'un qu'on vient d'ajouter, et un paragraphe
         * VIDE pour une Boucle sans accroche. La variable reste declaree — un
         * SuperAdmin qui la veut peut l'ecrire.
         *
         * `expires_at` n'est pas employe : un ajout n'expire pas.
         *
         * La migration `2026_10_28_170000` pose les deux memes lignes sur les
         * bases DEJA installees, qu'un seeder ne revisite pas. Les deux textes
         * doivent donc rester identiques.
         */
        'loop_member_added' => [
            'name_fr' => 'Ajout a une Boucle',
            'name_en' => 'Added to a Loop',
            'subject_fr' => "{{ sender_short_name }} t’accueille dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ sender_short_name }} welcomes you to the “{{ loop_name }}” Loop',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Tu en fais maintenant partie : viens dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} has welcomed you into the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}. You’re now part of it: come and say hello!</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>',
            'variables' => ['recipient_name', 'sender_name', 'organization_name', 'loop_name', 'loop_tagline', 'invitation_url', 'app_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name'],
        ],

        /**
         * TASK-1725 (demande Cyril, 29/10) — la demande d'adhesion ACCEPTEE.
         *
         * Son propre gabarit, pour la raison qui avait deja separe
         * `loop_member_added` de `loop_invitation` : « on vous a ajoute » n'est
         * pas « on a dit oui a votre demande ». Ici la personne a fait la
         * demarche et attend une reponse ; le texte repond, il n'annonce pas.
         *
         * Le defaut ne nomme PAS le decideur : une acceptation peut n'avoir
         * aucun acteur identifie (demande soldee par un ajout direct), et le
         * gabarit afficherait alors un nom vide en tete de phrase.
         * `sender_name` reste declaree pour qui veut l'ecrire.
         *
         * `loop_tagline` et `expires_at` sont declarees pour l'homogeneite de la
         * famille et non employees : une acceptation n'expire pas, et une
         * accroche n'apprend rien a qui vient d'entrer (recette TASK-1720).
         *
         * La migration `2026_10_29_140000` pose les deux memes lignes sur les
         * bases DEJA installees, qu'un seeder ne revisite pas. Les deux textes
         * doivent donc rester identiques.
         */
        'loop_join_request_accepted' => [
            'name_fr' => 'Demande d\'adhésion acceptée',
            'name_en' => 'Join request accepted',
            'subject_fr' => "Bienvenue dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}» !",
            'subject_en' => 'Welcome to the “{{ loop_name }}” Loop!',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté ta demande : tu fais maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your request: you’re now part of the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'organization_name', 'loop_name', 'loop_tagline', 'personal_message', 'invitation_url', 'expires_at', 'app_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name'],
        ],

        /*
         * TASK-1751 — la proposition recue sur une annonce.
         *
         * Pose AUSSI par migration, pour les bases deja migrees. Cette entree
         * sert les bases FRAICHES — recette, CI, nouvelle installation — qui
         * ne rejouent pas l'historique des migrations. Les deux textes doivent
         * donc rester identiques.
         *
         * A ne pas confondre avec `transaction_status_changed` ci-dessus, qui
         * sert le chemin HERITE (approve/refuse/complete/confirm), hors
         * catalogue et hors preferences.
         */
        'transaction_proposal_created' => [
            'name_fr' => 'Réponse à votre demande ou proposition d’aide',
            'name_en' => 'Reply to your help request or offer',
            'subject_fr' => "Quelqu’un répond à «\u{00A0}{{ subject_title }}\u{00A0}»",
            'subject_en' => 'Someone replied to “{{ subject_title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_name }},</p><p>{{ sender_name }} vient de répondre à <strong>{{ subject_title }}</strong> au sein de {{ organization_name }}, pour {{ points_proposed }} points.</p><p>Tu peux accepter ou refuser cette proposition depuis la conversation.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la proposition</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ exchange_url }}</p>',
            'content_html_en' => '<p>Hello {{ recipient_name }},</p><p>{{ sender_name }} has just replied to <strong>{{ subject_title }}</strong> in {{ organization_name }}, for {{ points_proposed }} points.</p><p>You can accept or decline this proposal from the conversation.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the proposal</a></p><p>If the link does not work, copy this address into your browser:<br>{{ exchange_url }}</p>',
            'variables' => [
                'recipient_name', 'recipient_email', 'sender_name', 'organization_name',
                'subject_title', 'points_proposed', 'exchange_url', 'app_name',
            ],
        ],

        /*
         * TASK-1761 point 1 — la DEMANDE d'adhesion, cote proprietaire.
         *
         * Pose AUSSI par la migration `2026_11_05_150000`, pour les
         * environnements deja deployes ou le seeder ne tourne pas. Les deux
         * doivent dire la meme chose : un gabarit pose par migration entre au
         * catalogue du seeder, sinon une base reconstruite de zero ne l'a pas.
         */
        // TASK-1772 — meme contenu que la migration
        // `2026_11_06_090000_add_loop_mention_created_email_template`.
        // Un gabarit pose par migration doit entrer ICI aussi : sans quoi une
        // base reconstruite de zero ne l'aurait pas.
        // TASK-1784 — « on a commente votre article ».
        //
        // Les deux points d'entree sont tenus : CE catalogue, qui fait autorite
        // pour une base fraiche, ET la migration
        // `2026_11_07_230000_add_blog_comment_created_email_template`, qui pose
        // les lignes sur les bases deja installees. Ecrire la migration seule
        // avait fait rougir les deux gates en T1720 : une base reconstruite
        // n'aurait JAMAIS eu le gabarit. Les deux textes sont identiques, et
        // compares programmatiquement avant commit — pas a l'oeil.
        // TASK-1786 — on a commente votre annonce d'entraide.
        //
        // Pose AUSSI par la migration jumelle
        // `2026_11_08_031000_add_entraide_comment_created_email_template`, qui
        // sert les bases DEJA installees qu'un seeder ne revisite pas. Les deux
        // textes sont identiques, et la migration a ete GENEREE depuis cette
        // entree — la divergence est donc impossible a la naissance. Ecrire la
        // migration seule avait fait rougir les deux gates en T1720 : une base
        // reconstruite n'aurait JAMAIS eu le gabarit.
        //
        // `listing_type` porte « proposition d'entraide » ou « demande d'aide ».
        // C'est ce qui permet a UN seul gabarit de servir les DEUX types
        // d'annonce, comme une seule cle de catalogue les sert.
        //
        // Le SUJET ne nomme personne : il se lit dans un apercu de boite mail,
        // sans deverrouiller. C'est le texte du CDC §8.
        // TASK-1808 §6, puis TASK-1809 §3 — l'invitation a evaluer l'aidant,
        // APRES la cloture.
        //
        // Pose AUSSI par la migration jumelle
        // `2026_11_12_110000_add_entraide_evaluation_invite_email_template`
        // (insertion) puis `2026_11_12_150000_update_..._immediate_copy`
        // (texte immediat), qui servent les bases DEJA installees qu'un
        // seeder ne revisite pas. Les textes sont IDENTIQUES, generes depuis
        // cette entree.
        //
        // Destinataire UNIQUE : l'aide (D1). Jamais l'aidant — MASTER
        // l'ecrit explicitement (« ne jamais envoyer a l'aidant un message
        // indiquant qu'une evaluation lui a ete demandee ou qu'elle n'a pas
        // ete donnee »). `EvaluationInviteMailer` est le seul emetteur, et
        // il ne connait que `transaction->buyer`.
        //
        // TASK-1809 §3 — MASTER a retire la relance PLANIFIEE (dix minutes
        // apres cloture, `entraide:invite-to-evaluate`, supprimee) :
        // « BouclePro lutte contre l'infobesite ». Desormais UN SEUL email,
        // envoye IMMEDIATEMENT par `TransactionController::complete()`,
        // borne a UNE fois par entraide par la MEME colonne
        // `transactions.evaluation_invited_at` (semantique inchangee, seul
        // le declencheur change : synchrone a la cloture, plus un balayage
        // planifie). `{{ points }}` (nouvelle variable) nomme le nombre de
        // points transferes.
        //
        // Pas de `preferences_url` : cette invitation n'est pas une
        // notification du catalogue (pas de canal in-app ni push a
        // desactiver).
        'entraide_evaluation_invite' => [
            'name_fr' => 'Invitation à évaluer l’aidant',
            'name_en' => 'Invitation to rate the helper',
            'subject_fr' => 'Un mot pour remercier {{ aidant_short_name }} ?',
            'subject_en' => 'A word of thanks for {{ aidant_short_name }}?',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Ton entraide avec {{ aidant_short_name }} est terminée. {{ points_sentence }}</p><p>Si tu le souhaites, laisse-lui quelques mots : c’est une belle façon de reconnaître son aide, et cela lui fera plaisir.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Remercier {{ aidant_first_name }}</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Your help exchange with {{ aidant_short_name }} is complete. {{ points_sentence }}</p><p>If you like, leave them a few words: it’s a lovely way to recognise their help, and it will make their day.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Thank {{ aidant_first_name }}</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'aidant_name', 'aidant_first_name', 'organization_name', 'evaluation_url', 'app_name', 'points', 'recipient_first_name', 'aidant_short_name', 'points_sentence'],
        ],

        // TASK-1809 §4 — l'email a l'aidant QUAND son evaluation arrive.
        // Destinataire UNIQUE : l'aidant (D2, `reviewed_id`). Declenche
        // SEULEMENT par `EvaluationEntraide::enregistrer()` (jamais par
        // `ReviewModeration` — modifier/masquer/demasquer/supprimer/
        // restaurer ne cree jamais de ligne et ne declenche donc jamais cet
        // envoi). Pose AUSSI par la migration jumelle
        // `2026_11_12_160000_add_entraide_review_received_email_template`.
        //
        // « Jean ne doit pas avoir besoin de revenir sur BouclePro pour
        // connaitre sa note et lire le commentaire » (MASTER) : la note
        // est portee en etoiles ET en chiffre, le commentaire s'il existe —
        // jamais de HTML non echappe issu d'un commentaire membre,
        // `EmailerService::interpolate()` applique `e()` a chaque variable.
        'entraide_review_received' => [
            'name_fr' => 'Vous avez reçu une évaluation',
            'name_en' => 'You received a review',
            'subject_fr' => '{{ aide_short_name }} a partagé son ressenti sur ton aide',
            'subject_en' => '{{ aide_short_name }} shared feedback on your help',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur ton entraide «&nbsp;{{ transaction_title }}&nbsp;» :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour ton aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ aide_short_name }} took the time to share feedback on your help with “{{ transaction_title }}”:</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Thank you for your help: it keeps {{ organization_name }} alive.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'aide_name', 'aide_first_name', 'rating_stars', 'rating_fraction', 'comment_text', 'conversation_url', 'organization_name', 'app_name', 'recipient_first_name', 'aide_short_name', 'transaction_title'],
        ],

        // TASK-1905 (MASTER D2/D6) — alerte au contact designe a chaque
        // nouveau signalement « Securite des enfants ». Ne porte JAMAIS la
        // description, le signaleur ni l'URL du contenu. Pose AUSSI par la
        // migration jumelle `2026_11_26_100100_add_child_safety_report_alert_email_template`.
        'child_safety_report_alert' => [
            'name_fr' => 'Alerte : signalement « Sécurité des enfants »',
            'name_en' => 'Alert: "Child safety" report',
            'subject_fr' => '[{{ app_name }}] Signalement prioritaire à examiner',
            'subject_en' => '[{{ app_name }}] Priority report to review',
            'content_html_fr' => '<p>Bonjour,</p><p>Un nouveau signalement de catégorie «&nbsp;Sécurité des enfants&nbsp;» a été enregistré le {{ report_date }} dans l’organisation <strong>{{ organization_name }}</strong>.</p><p>Il doit être examiné en priorité dans le back-office. Pour des raisons de confidentialité, ce message ne contient ni le contenu du signalement, ni l’identité de son auteur.</p><p><a href="{{ admin_url }}">Ouvrir les signalements en attente</a></p><p>La décision de modération reste humaine.</p>',
            'content_html_en' => '<p>Hello,</p><p>A new "Child safety" report was recorded on {{ report_date }} in the organization <strong>{{ organization_name }}</strong>.</p><p>It must be reviewed first in the back-office. For confidentiality reasons, this message contains neither the content of the report nor the identity of its author.</p><p><a href="{{ admin_url }}">Open pending reports</a></p><p>The moderation decision remains human.</p>',
            'variables' => ['organization_name', 'report_date', 'admin_url', 'app_name'],
        ],

        // TASK-1913 C2 — acceptation groupee de plusieurs demandes d'adhesion
        // d'une meme personne. Pose AUSSI par la migration jumelle
        // `2026_11_28_120000_add_loop_join_requests_accepted_grouped_email_template`.
        'loop_join_requests_accepted_grouped' => [
            'name_fr' => 'Demandes d\'adhésion acceptées (groupées)',
            'name_en' => 'Join requests accepted (grouped)',
            'subject_fr' => 'Bienvenue dans {{ loops_count }} Boucles sur {{ organization_name }} !',
            'subject_en' => 'Welcome to {{ loops_count }} Loops on {{ organization_name }}!',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Tes demandes sont acceptées : les Boucles <strong>{{ loop_names }}</strong> t’accueillent sur {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Your requests have been accepted: the <strong>{{ loop_names }}</strong> Loops welcome you on {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See my Loops</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'organization_name', 'loop_names', 'loops_count', 'loops_url', 'app_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name'],
        ],

        'entraide_comment_created' => [
            'name_fr' => 'Commentaire sur votre entraide',
            'name_en' => 'Comment on your mutual aid',
            'subject_fr' => "{{ author_short_name }} a commenté ta {{ listing_type }} «\u{00A0}{{ listing_title }}\u{00A0}»",
            'subject_en' => '{{ author_short_name }} commented on your {{ listing_type }} “{{ listing_title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à ta {{ listing_type }} «&nbsp;{{ listing_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : tu réponds si tu le souhaites.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} responded to your {{ listing_type }} “{{ listing_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>A comment commits no one: reply only if you wish.</p>',
            // Obligatoire : `ligne()` lit `$def['variables']` SANS repli
            // (`SystemEmailTemplateSeeder:450`). L'omettre ne casse pas le
            // seeder tout seul — il casse TOUT ce qui l'invoque, soit 209 tests
            // en `ErrorException` et zero assertion (mesure en T1784). Meme
            // liste que la migration jumelle.
            'variables' => ['recipient_name', 'recipient_email', 'author_name', 'organization_name', 'listing_type', 'listing_title', 'comment_url', 'comment_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        // TASK-1934 C4.c (demande Cyril, 04/12) — « Réponse à votre commentaire » :
        // l'email de la personne dont le commentaire d'entraide a reçu une
        // réponse. Posé AUSSI par la migration jumelle
        // `2026_12_04_130000_add_blog_comment_by_user_email_template` ; les deux
        // textes sont IDENTIQUES. `variables` obligatoire (voir plus bas).
        'blog_comment_by_user' => [
            'name_fr' => 'Réponse à votre commentaire',
            'name_en' => 'Reply to your comment',
            'subject_fr' => "{{ author_short_name }} a répondu à ton commentaire sur «\u{00A0}{{ listing_title }}\u{00A0}»",
            'subject_en' => '{{ author_short_name }} replied to your comment on “{{ listing_title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a répondu à ton commentaire sur la {{ listing_type }} «&nbsp;{{ listing_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : tu réponds quand tu le souhaites.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} replied to your comment on the {{ listing_type }} “{{ listing_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: reply whenever you wish.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'author_name', 'organization_name', 'listing_type', 'listing_title', 'comment_url', 'comment_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        'blog_comment_created' => [
            'name_fr' => 'Commentaire sur votre article',
            'name_en' => 'Comment on your article',
            'subject_fr' => "{{ author_short_name }} a commenté ton article «\u{00A0}{{ post_title }}\u{00A0}»",
            'subject_en' => '{{ author_short_name }} commented on your article “{{ post_title }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté ton article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire t’attend, tu y répondras quand tu voudras.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} commented on your article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the comment</a></p><p>No rush: the comment will wait for you.</p>',
            // Obligatoire : `ligne()` lit `$def['variables']` SANS repli
            // (`SystemEmailTemplateSeeder:450`). L'omettre ne casse pas le
            // seeder tout seul — il casse TOUT ce qui l'invoque, soit 209
            // tests en `ErrorException` et zero assertion. Meme liste que la
            // migration jumelle.
            'variables' => ['recipient_name', 'recipient_email', 'author_name', 'organization_name', 'post_title', 'comment_url', 'comment_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        // TASK-1810 (demande Cyril, 12/11) — « Commentaire sur le flux ».
        //
        // Pose AUSSI par la migration jumelle
        // `2026_11_12_170000_add_feed_post_comment_created_email_template`, qui
        // sert les bases DEJA installees qu'un seeder ne revisite pas. Les
        // deux textes sont IDENTIQUES.
        //
        // Le SUJET est litteral, SANS variable — demande explicite : « Sujet
        // : Commentaire sur le flux ». `feed_context` reprend EXACTEMENT ce
        // qui est affiche dans la carte du Flux (`FeedCommentMailer::
        // contexteDuFlux()`), pour que le destinataire comprenne de QUOI il
        // s'agit sans se connecter. `author_first_name`, pas `author_name` :
        // demande explicite (« $prenom_commentateur »).
        'feed_post_comment_created' => [
            'name_fr' => 'Commentaire sur le flux',
            'name_en' => 'Comment on the Feed',
            'subject_fr' => '{{ author_short_name }} a réagi sur le Flux',
            'subject_en' => '{{ author_short_name }} replied on the Feed',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi sur le Flux, à propos d’un sujet qui te concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : le commentaire t’attend.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} replied on the Feed about something that concerns you: <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View in the Feed</a></p><p>No rush: the comment will wait for you.</p>',
            // Obligatoire : `ligne()` lit `$def['variables']` SANS repli — voir
            // le commentaire identique sur `blog_comment_created` ci-dessus.
            // Meme liste que la migration jumelle.
            'variables' => ['recipient_name', 'recipient_email', 'author_first_name', 'organization_name', 'feed_context', 'comment_url', 'comment_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_short_name'],
        ],

        // TASK-1880 (demande Cyril, 22/11) — « Prenom vous a identifie sur le
        // Flux ». Pose AUSSI par la migration jumelle
        // `2026_11_22_200000_add_feed_post_mention_created_email_template` ;
        // les deux textes sont IDENTIQUES. `post_message` porte la TOTALITE du
        // message de l'annonce.
        'feed_post_mention_created' => [
            'name_fr' => 'Mention dans une annonce du Flux',
            'name_en' => 'Mention in a Feed announcement',
            'subject_fr' => '{{ author_short_name }} t’a identifié sur le Flux',
            'subject_en' => '{{ author_short_name }} tagged you on the Feed',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} t’a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’annonce dans le Flux</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} tagged you in a Feed announcement:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the announcement in the Feed</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'author_first_name', 'organization_name', 'post_message', 'post_url', 'preferences_url', 'app_name', 'recipient_first_name', 'author_short_name'],
        ],

        // TASK-1884 #1 (demande Cyril, 22/11) — « Prenom vous a nomme co-auteur
        // d'un article ». Pose AUSSI par la migration jumelle
        // `2026_11_23_110000_add_blog_co_author_added_email_template` ; les deux
        // textes sont IDENTIQUES.
        'blog_co_author_added' => [
            'name_fr' => 'Nomination comme co-auteur d’un article',
            'name_en' => 'Named co-author of an article',
            'subject_fr' => '{{ author_first_name }} t’a nommé co-auteur d’un article',
            'subject_en' => '{{ author_first_name }} made you co-author of an article',
            'content_html_fr' => '<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> t’a nommé co-auteur d’un article : <strong>{{ post_title }}</strong>.</p><p>Tu peux désormais le modifier toi aussi. Voici le lien de cet article :</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> made you co-author of an article: <strong>{{ post_title }}</strong>.</p><p>You can now edit it together. Here is the link to this article:</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the article</a></p>',
            'variables' => [
                'recipient_name', 'recipient_email', 'author_first_name',
                'organization_name', 'post_title', 'post_url',
                'preferences_url', 'app_name',
            ],
        ],

        // TASK-1884 #7 (demande Cyril, 22/11) — « {tache} sur « {titre court}… » ».
        // Pose AUSSI par la migration jumelle
        // `2026_11_23_120000_add_blog_todo_assigned_email_template` ; textes IDENTIQUES.
        'blog_todo_assigned' => [
            'name_fr' => 'Tâche confiée sur un article',
            'name_en' => 'Task assigned on an article',
            'subject_fr' => '{{ author_short_name }} te confie une tâche : {{ todo_title }}',
            'subject_en' => '{{ author_short_name }} has a task for you: {{ todo_title }}',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} te confie une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} has a task for you on the article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Task created on {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the article</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'author_first_name', 'organization_name', 'todo_title', 'todo_date', 'post_title', 'post_title_short', 'post_url', 'preferences_url', 'app_name', 'recipient_first_name', 'author_short_name'],
        ],

        'loop_mention_created' => [
            'name_fr' => 'Mention dans une Boucle',
            'name_en' => 'Mention in a Loop',
            'subject_fr' => "{{ author_short_name }} s’adresse à toi dans «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ author_short_name }} mentioned you in “{{ loop_name }}”',
            // Le contenu suit la migration
            // `2026_11_06_150000_add_message_and_preferences_to_mention_email` :
            // une base reconstruite de zero recoit directement la version
            // qui porte l'extrait et le lien de desabonnement, sans passer
            // par la precedente. La suite TASK-1772 verifie que ces deux
            // chaines ne divergent pas.
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à toi dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message t’attend.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to you in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'organization_name', 'loop_name', 'author_name', 'message_url', 'message_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        // TASK-1797 — la mention COLLECTIVE (`@tous`), gabarit DISTINCT du
        // precedent pour la meme raison que le sujet distinct de
        // `notifications.keys_named` : « vous a mentionné » serait une
        // interpellation nominative abusive quand personne n'a ete nomme.
        // MEME liste de variables que `loop_mention_created` — aucune
        // nouvelle variable n'etait necessaire, seul le texte change.
        'loop_mention_all_created' => [
            'name_fr' => 'Mention collective dans une Boucle',
            'name_en' => 'Collective mention in a Loop',
            'subject_fr' => "{{ author_short_name }} s’adresse à toute la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ author_short_name }} is talking to the whole “{{ loop_name }}” Loop',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont toi :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message t’attend.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to every member of the <strong>{{ loop_name }}</strong> Loop, including you:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'organization_name', 'loop_name', 'author_name', 'message_url', 'message_excerpt', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        'loop_join_request_created' => [
            'name_fr' => 'Demande pour rejoindre une Boucle',
            'name_en' => 'Request to join a Loop',
            'subject_fr' => "{{ requester_short_name }} aimerait rejoindre «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ requester_short_name }} would like to join “{{ loop_name }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que tu animes.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend ta réponse : un oui comme un non est une marque d’attention.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} would like to join the <strong>{{ loop_name }}</strong> Loop, which you look after.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ requester_first_name }}</a></p><p>{{ requester_first_name }} is waiting for your answer: a yes or a no is a sign of care.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'organization_name', 'loop_name', 'requester_name', 'request_url', 'app_name', 'recipient_first_name', 'requester_first_name', 'requester_short_name'],
        ],

        // TASK-1775 (CDC C3) — un gabarit pose par migration doit entrer au
        // catalogue du seeder, sinon une base reconstruite de zero ne
        // l'aurait pas (lecon deja payee sur ce fichier).
        'loop_help_request_created' => [
            'name_fr' => 'Demande d’aide publiée dans une Boucle',
            'name_en' => 'Help request published in a Loop',
            'subject_fr' => "{{ requester_short_name }} a besoin d’un coup de main dans «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ requester_short_name }} could use a hand in “{{ loop_name }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si tu peux aider, même un peu, ta réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} could use a hand in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>If you can help, even a little, your reply will count. And if you can’t, no worries.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See the request</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'organization_name', 'loop_name', 'requester_name', 'request_url', 'app_name', 'recipient_first_name', 'requester_first_name', 'requester_short_name', 'request_title'],
        ],

        // TASK-1802 (demande Cyril) — un Evenement propose dans une Boucle.
        //
        // Pose AUSSI par la migration jumelle
        // `..._add_loop_event_created_email_template`, qui sert les bases
        // DEJA installees qu'un seeder ne revisite pas (meme doctrine que
        // `loop_help_request_created` juste au-dessus). `event_practical_info`
        // est COMPOSE par `LoopEventMailer` (en-ligne/sur-place/hybride) :
        // le gabarit administrable n'a pas de conditionnelle.
        'loop_event_created' => [
            'name_fr' => 'Nouvel évènement proposé dans une Boucle',
            'name_en' => 'New event proposed in a Loop',
            'subject_fr' => '{{ author_short_name }} propose : {{ event_title }}, {{ event_date }}',
            'subject_en' => '{{ author_short_name }} suggests: {{ event_title }}, {{ event_date }}',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} te propose un moment ensemble dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement t’attend, tu y répondras quand tu voudras.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} suggests getting together in the <strong>{{ loop_name }}</strong> Loop: <strong>{{ event_title }}</strong>, on {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>No rush: the event will wait for you.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'author_name', 'organization_name', 'loop_name', 'event_title', 'event_date', 'event_description', 'event_practical_info', 'event_url', 'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name'],
        ],

        'loop_invitation' => [
            'name_fr' => 'Invitation à rejoindre une Boucle',
            'name_en' => 'Invitation to join a Loop',
            'subject_fr' => "{{ sender_name }} t’invite dans la Boucle «\u{00A0}{{ loop_name }}\u{00A0}»",
            'subject_en' => '{{ sender_name }} invites you to the “{{ loop_name }}” Loop',
            'content_html_fr' => '<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> t’invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>',
            'content_html_en' => '<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> invites you to join the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the invitation and join the Loop</a></p><p>This invitation expires on {{ expires_at }}.</p>',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'organization_name', 'loop_name', 'loop_tagline', 'personal_message', 'invitation_url', 'expires_at', 'app_name', 'recipient_greeting'],
        ],
        // TASK-1659 — "Création de comptes en masse" : contrairement a
        // loop_invitation, ce lien cree DIRECTEMENT le compte au clic (pas
        // de formulaire d'inscription intermediaire, aucun mot de passe).
        'organization_invitation' => [
            'name_fr' => 'Invitation directe a une Organization',
            'name_en' => 'Direct Organization invitation',
            'subject_fr' => '{{ sender_name }} t’invite à rejoindre {{ organization_name }}',
            'subject_en' => '{{ sender_name }} invites you to join {{ organization_name }}',
            // Styles INLINE a dessein : les clients de messagerie ignorent
            // une balise <style>. Ce gabarit a d'abord ete seme en HTML nu, et
            // comme il prend le pas sur le repli Blade, les courriels sont
            // partis sans mise en forme — regression vue par Cyril le 01/10.
            // La forme reprend donc celle du repli `emails/organization-invitation`.
            'content_html_fr' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à rejoindre <strong>{{ organization_name }}</strong>, un espace d’entraide où chacun peut demander ou proposer un coup de main.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p>Ce lien expire le {{ expires_at }}.</p>
',
            'content_html_en' => '<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization_name }}</strong>, a mutual-aid space where everyone can ask for or offer a helping hand.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization_name }}</a></p>
<p>This link expires on {{ expires_at }}.</p>
',
            'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'organization_name', 'invitation_url', 'expires_at', 'app_name', 'recipient_first_name', 'recipient_greeting'],
        ],
        // TASK-1734 — les deux emails de « Mes organisations ». GLOBAUX comme
        // l'email de verification : ils traversent les tenants, aucune
        // Organization n'a a les surcharger. L'URL figure EN CLAIR sous le
        // bouton (lecon T1707 L1/F5 : la version texte brut perd les href).
        'liaison-comptes-confirmation' => [
            'name_fr' => 'Liaison de comptes — confirmation',
            'name_en' => 'Account link — confirmation',
            'subject_fr' => 'Confirme la liaison de tes deux comptes',
            'subject_en' => 'Confirm linking your two accounts',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Tu as demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c\'est bien toi, confirme : tu pourras ensuite passer de l\'une à l\'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu\'une fois.</p>
<p>Ce n\'était pas toi ? Ignore ce message : rien ne sera lié.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>You asked to switch from <strong>{{ source_organization }}</strong> to <strong>{{ target_organization }}</strong>.</p>
<p>If this was you, confirm it: you will then be able to switch between them in one click, without a password.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm and continue</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>15 minutes</strong> and can only be used once.</p>
<p>Wasn\'t you? Ignore this message: nothing will be linked.</p>',
            'variables' => ['name', 'url', 'source_organization', 'target_organization', 'recipient_first_name'],
        ],
        'liaison-comptes-creee' => [
            'name_fr' => 'Liaison de comptes — avis de création',
            'name_en' => 'Account link — created notice',
            'subject_fr' => 'Tes comptes sont maintenant liés',
            'subject_en' => 'Your accounts are now linked',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Ton compte et ton compte de <strong>{{ other_organization }}</strong> sont maintenant liés : tu peux passer de l\'un à l\'autre en un clic, depuis le menu de ton avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Tu peux révoquer ce lien à tout moment, depuis l\'un ou l\'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si tu n\'es pas à l\'origine de cette liaison, révoque-la et change ton mot de passe.</p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Your account and your <strong>{{ other_organization }}</strong> account are now linked: you can switch between them in one click from your avatar menu.</p>
<p>Data from both organizations remains separate.</p>
<p>You can revoke this link at any time, from either account:</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Manage my linked accounts</a></p>
<p>If you did not create this link, revoke it and change your password.</p>',
            'variables' => ['name', 'url', 'other_organization', 'recipient_first_name'],
        ],

        // TASK-1883 (demande Cyril, 22/11) — newsletter hebdomadaire des demandes et
        // propositions d'aide. Memes textes que la migration
        // `2026_11_23_100100_add_weekly_help_digest_email_template`. Les blocs
        // `{evenements;N}` (TASK-1891, en tete) / `{nouveaux_arrivants;N}` (TASK-1923, apres l'agenda) / `{demande_aide;N}` /
        // `{proposition_aide;N}` / `{billets_blog;N}` ne sont PAS des variables : ils sont developpes par `HelpDigestBlocks`
        // avant l'interpolation. TASK-1923 C8 : chacun porte son titre (`{demande_aide;3;Ils ont besoin d’aide}`) et
        // finit par son lien « Voir … » ; le bouton global est retire.
        'weekly_help_digest' => [
            'name_fr' => 'Newsletter hebdomadaire — demandes et propositions d’aide',
            'name_en' => 'Weekly newsletter — help requests and offers',
            'subject_fr' => '[{{ organization_name }}] - newsletter du {{ newsletter_date }}',
            'subject_en' => '[{{ organization_name }}] - newsletter of {{ newsletter_date }}',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>
{evenements;3;Agenda}
{nouveaux_arrivants;6;Ils viennent de nous rejoindre}
{demande_aide;3;Ils ont besoin d’aide}
{proposition_aide;3;Ils proposent leur aide}
{billets_blog;3;À lire sur le blog}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois cette lettre parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Here are the latest help requests and offers from <strong>{{ organization_name }}</strong>. A helping hand, however small, often makes the difference.</p>
{evenements;3;Agenda}
{nouveaux_arrivants;6;They just joined us}
{demande_aide;3;They need help}
{proposition_aide;3;They offer their help}
{billets_blog;3;On the blog}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>',
            'variables' => ['recipient_name', 'organization_name', 'explorer_url', 'unsubscribe_url', 'app_name', 'newsletter_date', 'recipient_first_name'],
        ],

        // TASK-1925 (cahier Newsletter-relances, §4 ; demandes de Cyril, 01/12) —
        // les relances ciblees, une par etape qui manque, envoyees a la main
        // depuis « Relances » (`App\Support\Email\RelancesCiblees`). Memes
        // textes que la migration `2026_12_01_130000_ajouter_les_modeles_de_relance`.
        // Blocs developpes par `HelpDigestBlocks`. TASK-1925 C1 (demande Cyril, 01/12) :
        // `{categories}` et `{boucles_a_rejoindre}` (sans nombre : tout), textes revus ;
        // reprise par la migration `2026_12_01_140000_preciser_les_textes_des_relances`.
        // TASK-1925 C3 (Cyril, 01/12 : « on tutoie ») : textes FR au tutoiement,
        // reprise par la migration `2026_12_01_150000_tutoyer_les_relances`.
        'relance_demande_aide' => [
            'name_fr' => 'Relance — préciser ce que l’on souhaite recevoir du collectif',
            'name_en' => 'Reminder — say what you would like to receive from the community',
            'subject_fr' => '{{ recipient_first_name }}, que souhaites-tu recevoir du collectif ?',
            'subject_en' => '{{ recipient_first_name }}, what would you like to receive from the community?',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chaque membre peut préciser ce qu’il souhaite recevoir du collectif : un conseil, un regard extérieur, un savoir-faire à découvrir. Le dire permet aux bonnes personnes de te trouver.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que tu souhaites recevoir du collectif</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, every member can say what they would like to receive from the community: advice, a fresh look, a skill to discover. Saying it lets the right people find you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Say what you would like to receive from the community</a></p>
{categories;The community’s skills}
{demande_aide;3;What other members would like to receive}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url'],
        ],
        'relance_proposition_aide' => [
            'name_fr' => 'Relance — préciser ses propositions d’intervention',
            'name_en' => 'Reminder — describe how you can contribute',
            'subject_fr' => '{{ recipient_first_name }}, précise tes propositions d’intervention',
            'subject_en' => '{{ recipient_first_name }}, describe how you can contribute',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chacun a des compétences utiles aux autres. Précise sur quoi tu peux intervenir : les membres sauront vers qui se tourner.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser tes propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, everyone has skills that are useful to others. Describe where you can contribute: members will know who to turn to.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Describe how you can contribute</a></p>
{categories;The community’s skills}
{proposition_aide;3;What other members offer}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'service_create_url'],
        ],
        'relance_premiere_entraide' => [
            'name_fr' => 'Relance — première entraide (ni demande ni proposition)',
            'name_en' => 'Reminder — first help exchange (no request, no offer)',
            'subject_fr' => '{{ recipient_first_name }}, ta place dans le collectif t’attend',
            'subject_en' => '{{ recipient_first_name }}, your place in the community is waiting',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres partagent leurs compétences. Dis ce que tu souhaites recevoir du collectif, et sur quoi tu peux intervenir : les bonnes personnes te trouveront.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que tu souhaites recevoir du collectif</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser tes propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, members share their skills. Say what you would like to receive from the community, and where you can contribute: the right people will find you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Say what you would like to receive from the community</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Describe how you can contribute</a></p>
{categories;The community’s skills}
{demande_aide;3;What other members would like to receive}
{proposition_aide;3;What other members offer}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url', 'service_create_url'],
        ],
        'relance_rejoindre_boucle' => [
            'name_fr' => 'Relance — rejoindre une Boucle',
            'name_en' => 'Reminder — join a Loop',
            'subject_fr' => '{{ recipient_first_name }}, rejoins les Boucles qui t’intéressent',
            'subject_en' => '{{ recipient_first_name }}, join the Loops that interest you',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p><strong>Rejoins les Boucles selon tes préférences thématiques.</strong> Chaque Boucle réunit des membres de {{ organization_name }} autour d’un sujet : choisis celles qui te parlent.</p>
{boucles_a_rejoindre;Les Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p><strong>Join Loops based on your thematic interests.</strong> Each Loop brings {{ organization_name }} members together around a topic: pick the ones that speak to you.</p>
{boucles_a_rejoindre;Loops you can join}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'loops_url'],
        ],
        'relance_se_presenter' => [
            'name_fr' => 'Relance — se présenter',
            'name_en' => 'Reminder — introduce yourself',
            'subject_fr' => '{{ recipient_first_name }}, présente-toi en quelques lignes',
            'subject_en' => '{{ recipient_first_name }}, introduce yourself in a few lines',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Les membres de <strong>{{ organization_name }}</strong> aiment savoir à qui ils parlent. Quelques lignes sur toi, ce que tu fais et ce que tu aimes partager suffisent : on te trouvera plus facilement, et on osera t’écrire.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire ma présentation</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Members of <strong>{{ organization_name }}</strong> like to know who they are talking to. A few lines about you, what you do and what you like to share are enough: people will find you more easily, and feel free to write to you.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write my introduction</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'profile_edit_url'],
        ],
        // TASK-1939 point 3 (demande Cyril, 08/12) — 2e modele de newsletter : inviter les
        // utilisateurs Android a tester la beta de l'application sur Google Play.
        // TASK-1942 (demande Cyril, 09/12) — « Tu as été mentionné dans un
        // commentaire » : UN gabarit GLOBAL pour les commentaires d'article ET
        // d'entraide (demande / proposition d'aide). `content_type` porte
        // « l’article », « la demande d’aide » ou « la proposition d’aide ».
        // Posé AUSSI par la migration jumelle
        // `2026_12_09_100000_ajouter_le_gabarit_comment_mention_created`, qui lit
        // CETTE définition.
        // TASK-1950 correctif 10 (demande Cyril, 11/12) — mention dans le TEXTE d'un
        // article. Posé AUSSI par la migration `2026_12_11_120000_ajouter_le_gabarit_blog_post_mention_created`.
        'blog_post_mention_created' => [
            'name_fr' => 'Mention dans un article',
            'name_en' => 'Mention in an article',
            'subject_fr' => "{{ author_first_name }} t’a mentionné dans «\u{00A0}{{ post_title_short }}\u{00A0}»",
            'subject_en' => '{{ author_first_name }} mentioned you in “{{ post_title_short }}”',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_first_name }} t’a mentionné dans l’article «&nbsp;<strong>{{ post_title }}</strong>&nbsp;».</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_summary }}</blockquote><p>Catégorie : {{ post_category }}<br>Boucles : {{ post_loops }}</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Consulter l’article</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_first_name }} mentioned you in the article “<strong>{{ post_title }}</strong>”.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_summary }}</blockquote><p>Category: {{ post_category }}<br>Loops: {{ post_loops }}</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'recipient_first_name', 'author_name', 'author_first_name', 'author_short_name', 'organization_name', 'post_title', 'post_title_short', 'post_summary', 'post_category', 'post_loops', 'post_url', 'preferences_url', 'app_name'],
        ],

        'comment_mention_created' => [
            'name_fr' => 'Mention dans un commentaire',
            'name_en' => 'Mention in a comment',
            'subject_fr' => '{{ author_short_name }} t’a mentionné dans un commentaire',
            'subject_en' => '{{ author_short_name }} mentioned you in a comment',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} t’a mentionné dans un commentaire sur {{ content_type }} <strong>{{ content_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir le commentaire</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} mentioned you in a comment on {{ content_type }} <strong>{{ content_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the comment</a></p>',
            'variables' => ['recipient_name', 'recipient_email', 'recipient_first_name', 'author_name', 'author_first_name', 'author_short_name', 'organization_name', 'content_type', 'content_title', 'comment_excerpt', 'comment_url', 'preferences_url', 'app_name'],
        ],

        'google_play_info' => [
            'name_fr' => 'Version bêta de l’appli sur Google Play',
            'name_en' => 'Beta version of the app on Google Play',
            'subject_fr' => '[{{ organization_name }}] - Version bêta de l’appli sur Google Play',
            'subject_en' => '[{{ organization_name }}] - Beta version of the app on Google Play',
            'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Bonne nouvelle : notre application Android est disponible sur Google Play, en version bêta. Tu y retrouves <strong>{{ organization_name }}</strong> comme sur le site, directement depuis ton téléphone.</p>
<p>Nous cherchons des bêta-testeurs pour l’essayer avant tout le monde. Installe-la, sers-t’en comme d’habitude, et dis-nous ce qui marche, ce qui coince et ce qui te manque.</p>
<p><a href="{{ app_download_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Installer l’application bêta</a></p>
<p>Tu ne te souviens plus de ton mot de passe ? <a href="{{ password_reset_url }}">Choisis-en un nouveau</a> avant d’ouvrir l’application.</p>
<p>Un souci avec l’application ? <a href="{{ bug_report_url }}">Signale-nous un bug</a>.</p>
<p>Tes retours nous aideront à rendre l’application meilleure pour tous les membres. Merci d’avance !</p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois cette lettre parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>',
            'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Good news: our Android app is available on Google Play, as a beta version. You will find <strong>{{ organization_name }}</strong> there just like on the website, right from your phone.</p>
<p>We are looking for beta testers to try it before everyone else. Install it, use it as usual, and tell us what works, what gets stuck and what you miss.</p>
<p><a href="{{ app_download_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Install the beta app</a></p>
<p>Can’t remember your password? <a href="{{ password_reset_url }}">Choose a new one</a> before opening the app.</p>
<p>A problem with the app? <a href="{{ bug_report_url }}">Report a bug</a>.</p>
<p>Your feedback will help us make the app better for all members. Thank you in advance!</p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>',
            'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'app_download_url', 'password_reset_url', 'bug_report_url'],
        ],
    ];

    /**
     * TASK-1681 — le catalogue CANONIQUE des modeles systeme, en lecture.
     *
     * L'ecran admin s'en sert pour montrer qu'un modele par defaut existe et
     * pour pre-remplir UNE personnalisation a la demande — sans jamais
     * rejouer ce seeder ni semer quoi que ce soit en masse.
     * `database/seeders` est dans l'autoload PRINCIPAL de composer (pas
     * autoload-dev) : l'appel est sur en production.
     */
    public static function definitions(): array
    {
        return (new self)->templateDefinitions;
    }

    /**
     * Les champs d'une surcharge pre-remplie depuis le catalogue, dans la
     * MEME correspondance que run() — une seule traduction slug+locale ->
     * colonnes, jamais deux.
     */
    public static function rowFor(string $slug, string $locale): array
    {
        $def = self::definitions()[$slug];

        return [
            'name' => $locale === 'fr' ? ($def['name_fr'] ?? $def['name']) : ($def['name_en'] ?? $def['name']),
            'subject' => $def["subject_{$locale}"] ?? $def['subject_fr'],
            'content_html' => $def["content_html_{$locale}"] ?? $def['content_html_fr'],
            'variables' => $def['variables'],
        ];
    }

    /**
     * TASK-1694 bug N — le catalogue se seme en GLOBAL, plus par Organization.
     *
     * ## Ce que ce seeder fabriquait
     *
     * Une ligne PAR Organization active, pour chaque slug et chaque langue.
     * C'est la mecanique qui a produit la pagaille constatee le 23/10 : 21
     * lignes rattachees a deux Organizations, et **aucune personnalisation
     * humaine dedans** — les 21 etaient identiques au catalogue, octet pour
     * octet. Du bruit, pas du travail.
     *
     * Et ce bruit avait un cout : une Organization creee APRES le seeder — OFSH
     * — n'avait aucune ligne, pendant que l'ecran d'administration en affichait
     * pour les autres. Deux Organizations servies differemment par la seule
     * grace de leur date de creation.
     *
     * ## Decision de Cyril
     *
     * « Il faudrait qu'on ait uniquement des emails de type Global. » Une ligne
     * par slug et par langue, independante du nombre d'Organizations. Une
     * Organization nouvelle est servie des sa creation, sans rien semer.
     *
     * ## Ce qui N'EST PAS supprime ici
     *
     * Les lignes par Organization deja en base restent, et le resolveur (bug M)
     * continue de les faire gagner. Leur suppression est un geste a part, avec
     * son archive et sa reversibilite.
     */
    public function run(): void
    {
        foreach ($this->templateDefinitions as $slug => $def) {
            foreach (['fr', 'en'] as $locale) {
                SystemEmailTemplate::firstOrCreate(
                    [
                        'organization_id' => null,
                        'locale' => $locale,
                        'slug' => $slug,
                    ],
                    self::rowFor($slug, $locale) + ['enabled' => true],
                );
            }
        }
    }
}
