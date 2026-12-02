<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1930 lot 1 — les emails d'entraide et d'échanges passent au « tu ».
 *
 * Règle permanente de Cyril (01/12) : BouclePro tutoie ses membres. Décision
 * du 02/12 : on tutoie partout, y compris une personne qui n'est pas encore
 * membre. Seul le français change ; l'anglais n'a pas de tutoiement.
 *
 * ## Reprise « par égalité stricte », avec sauvegarde (même méthode que T1922)
 *
 * - Une ligne n'est remplacée que si son objet ET son corps sont EXACTEMENT
 *   le texte d'avant : celui du catalogue et de la PROD au 02/12, après la
 *   1.929 (mesuré : 35 modèles FR au « vous », les mêmes des deux côtés). Un
 *   modèle modifié dans l'administration n'est jamais écrasé.
 * - Le texte d'avant de chaque ligne remplacée est copié dans
 *   `system_email_templates_textes_avant_1930`, partagée par les lots de la
 *   TASK et repérée par `famille`.
 * - `down()` ne restaure une ligne que si elle porte encore le texte posé ici.
 * - Aucune variable n'est ajoutée : `sender_first_name`, désormais cité dans
 *   le corps des deux « accepte », est déjà déclaré et fourni.
 *
 * Le catalogue `SystemEmailTemplateSeeder` et le texte de secours
 * `lang/fr/gabarits_email.php` portent les MÊMES textes.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    private const FAMILLE = 'entraide_echanges';

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->string('famille');
                $table->longText('subject');
                $table->longText('content_html');
                $table->timestamp('saved_at');
            });
        }

        foreach (self::reprises() as $reprise) {
            $lignes = DB::table('system_email_templates')
                ->where('slug', $reprise['slug'])
                ->where('locale', $reprise['locale'])
                ->get(['id', 'subject', 'content_html']);

            foreach ($lignes as $ligne) {
                if (self::normaliser($ligne->subject) !== self::normaliser($reprise['avant_subject'])
                    || self::normaliser($ligne->content_html) !== self::normaliser($reprise['avant_content'])) {
                    continue;
                }

                DB::table(self::SAUVEGARDE)->insertOrIgnore([
                    'template_id' => (string) $ligne->id,
                    'famille' => self::FAMILLE,
                    'subject' => $ligne->subject,
                    'content_html' => $ligne->content_html,
                    'saved_at' => now(),
                ]);

                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'subject' => $reprise['apres_subject'],
                    'content_html' => $reprise['apres_content'],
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

        $apres = [];
        foreach (self::reprises() as $reprise) {
            $apres[$reprise['slug'].'|'.$reprise['locale']] = $reprise;
        }

        foreach (DB::table(self::SAUVEGARDE)->where('famille', self::FAMILLE)->get() as $sauvegarde) {
            $ligne = DB::table('system_email_templates')->where('id', $sauvegarde->template_id)
                ->first(['id', 'slug', 'locale', 'subject', 'content_html']);
            $reprise = $ligne ? ($apres[$ligne->slug.'|'.$ligne->locale] ?? null) : null;

            if ($reprise !== null
                && self::normaliser($ligne->subject) === self::normaliser($reprise['apres_subject'])
                && self::normaliser($ligne->content_html) === self::normaliser($reprise['apres_content'])) {
                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'subject' => $sauvegarde->subject,
                    'content_html' => $sauvegarde->content_html,
                    'updated_at' => now(),
                ]);
            }

            DB::table(self::SAUVEGARDE)->where('template_id', $sauvegarde->template_id)->delete();
        }

        if (DB::table(self::SAUVEGARDE)->count() === 0) {
            Schema::drop(self::SAUVEGARDE);
        }
    }

    private static function normaliser(?string $valeur): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $valeur);
    }

    /**
     * @return list<array{slug: string, locale: string, avant_subject: string, avant_content: string, apres_subject: string, apres_content: string}>
     */
    public static function reprises(): array
    {
        return [
            [
                'slug' => 'new_message',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} vous a écrit au sujet de « {{ transaction_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a écrit concernant l’entraide sur «&nbsp;{{ transaction_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} t’a écrit au sujet de « {{ transaction_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’a écrit concernant l’entraide sur «&nbsp;{{ transaction_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'private_message_received',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} vous a envoyé un message
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a envoyé un message sur {{ organization_name }} :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} t’a envoyé un message
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’a envoyé un message sur {{ organization_name }} :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'transaction_status_changed',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Mise à jour de votre entraide — {{ status_label }}
TXT,
                'avant_content' => <<<'TXT'
<h1>Mise à jour de votre entraide</h1>
<p>Bonjour {{ name }},</p>
<p>Le statut de votre entraide <strong>{{ title }}</strong> a changé : <strong>{{ status_label }}</strong>.</p>
<p>Points : {{ points }} pts</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Mise à jour de ton entraide — {{ status_label }}
TXT,
                'apres_content' => <<<'TXT'
<h1>Mise à jour de ton entraide</h1>
<p>Bonjour {{ name }},</p>
<p>Le statut de ton entraide <strong>{{ title }}</strong> a changé : <strong>{{ status_label }}</strong>.</p>
<p>Points : {{ points }} pts</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
            ],
            [
                'slug' => 'transaction_help_offered',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} propose de vous aider
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu votre demande «&nbsp;{{ subject_title }}&nbsp;» et propose de vous aider ({{ points_label }}).</p><p>Prenez le temps d’en parler ensemble avant de donner votre réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} propose de t’aider
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu ta demande «&nbsp;{{ subject_title }}&nbsp;» et propose de t’aider ({{ points_label }}).</p><p>Prends le temps d’en parler ensemble avant de donner ta réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'transaction_help_requested',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} aimerait profiter de votre aide
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de votre proposition «&nbsp;{{ subject_title }}&nbsp;» ({{ points_label }}).</p><p>Vous restez libre de votre réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} aimerait profiter de ton aide
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de ta proposition «&nbsp;{{ subject_title }}&nbsp;» ({{ points_label }}).</p><p>Tu restes libre de ta réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'transaction_proposal_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Quelqu’un répond à « {{ subject_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>{{ sender_name }} vient de répondre à <strong>{{ subject_title }}</strong> au sein de {{ organization_name }}, pour {{ points_proposed }} points.</p><p>Vous pouvez accepter ou refuser cette proposition depuis la conversation.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la proposition</a></p><p>Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ exchange_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Quelqu’un répond à « {{ subject_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>{{ sender_name }} vient de répondre à <strong>{{ subject_title }}</strong> au sein de {{ organization_name }}, pour {{ points_proposed }} points.</p><p>Tu peux accepter ou refuser cette proposition depuis la conversation.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la proposition</a></p><p>Si le lien ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ exchange_url }}</p>
TXT,
            ],
            [
                'slug' => 'entraide_accepted_helper',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} accepte votre aide
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre aide pour «&nbsp;{{ title }}&nbsp;». Merci pour votre générosité !</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} accepte ton aide
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté ton aide pour «&nbsp;{{ title }}&nbsp;». Merci pour ta générosité !</p><p>Il ne reste plus qu’à t’organiser avec {{ sender_first_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_accepted_helped',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} accepte de vous aider
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de vous aider pour «&nbsp;{{ title }}&nbsp;».</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} accepte de t’aider
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de t’aider pour «&nbsp;{{ title }}&nbsp;».</p><p>Il ne reste plus qu’à t’organiser avec {{ sender_first_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_declined',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} vous a répondu pour « {{ title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour «&nbsp;{{ title }}&nbsp;».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} t’a répondu pour « {{ title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour «&nbsp;{{ title }}&nbsp;».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_completed_thanks',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Merci pour votre aide à {{ sender_short_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide «&nbsp;{{ title }}&nbsp;» est terminée. {{ points_received_sentence }}</p><p>Merci pour votre aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Merci pour ton aide à {{ sender_short_name }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que ton entraide «&nbsp;{{ title }}&nbsp;» est terminée. {{ points_received_sentence }}</p><p>Merci pour ton aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_evaluation_invite',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Un mot pour remercier {{ aidant_short_name }} ?
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Votre entraide avec {{ aidant_short_name }} est terminée. {{ points_sentence }}</p><p>Si vous le souhaitez, laissez-lui quelques mots : c’est une belle façon de reconnaître son aide, et cela lui fera plaisir.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Remercier {{ aidant_first_name }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Un mot pour remercier {{ aidant_short_name }} ?
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Ton entraide avec {{ aidant_short_name }} est terminée. {{ points_sentence }}</p><p>Si tu le souhaites, laisse-lui quelques mots : c’est une belle façon de reconnaître son aide, et cela lui fera plaisir.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Remercier {{ aidant_first_name }}</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_review_received',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ aide_short_name }} a partagé son ressenti sur votre aide
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur votre entraide «&nbsp;{{ transaction_title }}&nbsp;» :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour votre aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ aide_short_name }} a partagé son ressenti sur ton aide
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur ton entraide «&nbsp;{{ transaction_title }}&nbsp;» :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour ton aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
            ],
            [
                'slug' => 'entraide_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} a commenté votre {{ listing_type }} « {{ listing_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à votre {{ listing_type }} «&nbsp;{{ listing_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : vous répondez si vous le souhaitez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a commenté ta {{ listing_type }} « {{ listing_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à ta {{ listing_type }} «&nbsp;{{ listing_title }}&nbsp;» :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : tu réponds si tu le souhaites.</p>
TXT,
            ],
        ];
    }
};
