<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922, arbitrage de Cyril (30/11) — des espaces insécables dans les
 * guillemets français des gabarits d'email.
 *
 * La recette de l'étape 3 a montré « Réparer un vélo » coupé en fin de ligne,
 * le « » » passant seul à la ligne suivante : l'espace qui le précède était
 * ordinaire. 21 gabarits français sur 37 étaient concernés, y compris des
 * textes antérieurs à T1922.
 *
 * - Corps : « {{ x }} » devient «&nbsp;{{ x }}&nbsp;» (entité visible dans
 *   l'éditeur HTML de l'administration ; la version texte de l'email la
 *   décode).
 * - Objet (texte simple, sans entités) : l'espace U+00A0 elle-même.
 * - Les textes anglais n'ont pas de guillemets français : non concernés.
 *
 * ## Reprise « par égalité stricte », avec sauvegarde (méthode de l'étape 2)
 *
 * - Une ligne n'est modifiée que si son objet ET son corps sont EXACTEMENT
 *   le texte d'avant, figé ci-dessous (celui du jumeau PROD après toutes les
 *   migrations de T1922). Un gabarit modifié dans l'administration n'est
 *   jamais écrasé.
 * - Le texte d'avant de chaque ligne modifiée est copié dans SA PROPRE table
 *   `system_email_templates_guillemets_avant_1922` : la table des familles de
 *   l'étape 2 a pour clé l'identifiant de la ligne, et beaucoup de ces lignes
 *   y sont déjà.
 * - `down()` ne restaure une ligne que si elle porte encore le texte posé ici.
 *
 * Le catalogue `SystemEmailTemplateSeeder` porte les MÊMES textes : une base
 * neuve naît avec eux.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_guillemets_avant_1922';

    private const ESPACE_INSECABLE = "\u{00A0}";

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->longText('subject');
                $table->longText('content_html');
                $table->timestamp('saved_at');
            });
        }

        foreach (self::avant() as $slug => $avant) {
            $lignes = DB::table('system_email_templates')
                ->where('slug', $slug)
                ->where('locale', 'fr')
                ->get(['id', 'subject', 'content_html']);

            foreach ($lignes as $ligne) {
                if (self::normaliser($ligne->subject) !== self::normaliser($avant['subject'])
                    || self::normaliser($ligne->content_html) !== self::normaliser($avant['content_html'])) {
                    continue;
                }

                DB::table(self::SAUVEGARDE)->insertOrIgnore([
                    'template_id' => (string) $ligne->id,
                    'subject' => $ligne->subject,
                    'content_html' => $ligne->content_html,
                    'saved_at' => now(),
                ]);

                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'subject' => self::objetApres($avant['subject']),
                    'content_html' => self::corpsApres($avant['content_html']),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            return;
        }

        $avant = self::avant();

        foreach (DB::table(self::SAUVEGARDE)->get() as $sauvegarde) {
            $ligne = DB::table('system_email_templates')->where('id', $sauvegarde->template_id)
                ->first(['id', 'slug', 'subject', 'content_html']);
            $texte = $ligne ? ($avant[$ligne->slug] ?? null) : null;

            if ($texte !== null
                && self::normaliser($ligne->subject) === self::normaliser(self::objetApres($texte['subject']))
                && self::normaliser($ligne->content_html) === self::normaliser(self::corpsApres($texte['content_html']))) {
                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'subject' => $sauvegarde->subject,
                    'content_html' => $sauvegarde->content_html,
                    'updated_at' => now(),
                ]);
            }

            DB::table(self::SAUVEGARDE)->where('template_id', $sauvegarde->template_id)->delete();
        }

        Schema::drop(self::SAUVEGARDE);
    }

    /** L'objet est du texte simple : l'espace insécable elle-même. */
    public static function objetApres(string $objet): string
    {
        return str_replace(['« ', ' »'], ['«'.self::ESPACE_INSECABLE, self::ESPACE_INSECABLE.'»'], $objet);
    }

    /** Le corps est du HTML : l'entité, visible dans l'éditeur. */
    public static function corpsApres(string $corps): string
    {
        return str_replace(['« ', ' »'], ['«&nbsp;', '&nbsp;»'], $corps);
    }

    private static function normaliser(?string $valeur): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $valeur);
    }

    /**
     * Les 21 textes français d'avant, figés au 30/11.
     *
     * @return array<string, array{subject: string, content_html: string}>
     */
    public static function avant(): array
    {
        return [
            'blog_comment_created' => [
                'subject' => <<<'TXT'
{{ author_short_name }} a commenté votre article « {{ post_title }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté votre article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
            ],
            'blog_contribution_invitation' => [
                'subject' => <<<'TXT'
{{ sender_name }} vous invite à lire « {{ article_title }} »
TXT,
                'content_html' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>

TXT,
            ],
            'child_safety_report_alert' => [
                'subject' => <<<'TXT'
[{{ app_name }}] Signalement prioritaire à examiner
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour,</p><p>Un nouveau signalement de catégorie « Sécurité des enfants » a été enregistré le {{ report_date }} dans l’organisation <strong>{{ organization_name }}</strong>.</p><p>Il doit être examiné en priorité dans le back-office. Pour des raisons de confidentialité, ce message ne contient ni le contenu du signalement, ni l’identité de son auteur.</p><p><a href="{{ admin_url }}">Ouvrir les signalements en attente</a></p><p>La décision de modération reste humaine.</p>
TXT,
            ],
            'confirmation-email-suite-inscription' => [
                'subject' => <<<'TXT'
Confirmez votre adresse email
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu'une étape : confirmer votre adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, vous pourrez en demander un nouveau depuis la page d'attente.</p>
<p>Si vous n'êtes pas à l'origine de cette inscription, vous pouvez ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifiez que les emails envoyés par « relai-smtp.net » n'arrivent pas dans vos indésirables (spam).</p>
TXT,
            ],
            'entraide_accepted_helped' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} accepte de vous aider
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de vous aider pour « {{ title }} ».</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
            ],
            'entraide_accepted_helper' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} accepte votre aide
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre aide pour « {{ title }} ». Merci pour votre générosité !</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
            ],
            'entraide_comment_created' => [
                'subject' => <<<'TXT'
{{ author_short_name }} a commenté votre {{ listing_type }} « {{ listing_title }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à votre {{ listing_type }} « {{ listing_title }} » :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : vous répondez si vous le souhaitez.</p>
TXT,
            ],
            'entraide_completed_thanks' => [
                'subject' => <<<'TXT'
Merci pour votre aide à {{ sender_short_name }}
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide « {{ title }} » est terminée. {{ points_received_sentence }}</p><p>Merci pour votre aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
            ],
            'entraide_declined' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} vous a répondu pour « {{ title }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour « {{ title }} ».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>
TXT,
            ],
            'entraide_review_received' => [
                'subject' => <<<'TXT'
{{ aide_short_name }} a partagé son ressenti sur votre aide
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur votre entraide « {{ transaction_title }} » :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour votre aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
            ],
            'loop_help_request_created' => [
                'subject' => <<<'TXT'
{{ requester_short_name }} a besoin d’un coup de main dans « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si vous pouvez aider, même un peu, votre réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>
TXT,
            ],
            'loop_invitation' => [
                'subject' => <<<'TXT'
{{ sender_name }} vous invite dans la Boucle « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> vous invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>
TXT,
            ],
            'loop_join_request_accepted' => [
                'subject' => <<<'TXT'
Bienvenue dans la Boucle « {{ loop_name }} » !
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre demande : vous faites maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
            ],
            'loop_join_request_created' => [
                'subject' => <<<'TXT'
{{ requester_short_name }} aimerait rejoindre « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que vous animez.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend votre réponse : un oui comme un non est une marque d’attention.</p>
TXT,
            ],
            'loop_member_added' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} vous accueille dans la Boucle « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Vous en faites maintenant partie : venez dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
            ],
            'loop_mention_all_created' => [
                'subject' => <<<'TXT'
{{ author_short_name }} s’adresse à toute la Boucle « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont vous :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
            ],
            'loop_mention_created' => [
                'subject' => <<<'TXT'
{{ author_short_name }} s’adresse à vous dans « {{ loop_name }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à vous dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
            ],
            'new_message' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} vous a écrit au sujet de « {{ transaction_title }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a écrit concernant l’entraide sur « {{ transaction_title }} » :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            'transaction_help_offered' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} propose de vous aider
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu votre demande « {{ subject_title }} » et propose de vous aider ({{ points_label }}).</p><p>Prenez le temps d’en parler ensemble avant de donner votre réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            'transaction_help_requested' => [
                'subject' => <<<'TXT'
{{ sender_short_name }} aimerait profiter de votre aide
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de votre proposition « {{ subject_title }} » ({{ points_label }}).</p><p>Vous restez libre de votre réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            'transaction_proposal_created' => [
                'subject' => <<<'TXT'
Quelqu’un répond à « {{ subject_title }} »
TXT,
                'content_html' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>{{ sender_name }} vient de répondre à <strong>{{ subject_title }}</strong> au sein de {{ organization_name }}, pour {{ points_proposed }} points.</p><p>Vous pouvez accepter ou refuser cette proposition depuis la conversation.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la proposition</a></p><p>Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ exchange_url }}</p>
TXT,
            ],
        ];
    }
};
