<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922 étape 2, famille « entraide » — les textes humanisés.
 *
 * Décisions de Cyril (30/11) : saluer au prénom ; nommer l'autre personne
 * « Cyril S. » à sa 1re mention (objet, 1re phrase), puis « Cyril » ; un seul
 * bouton ; aucune signature dans le texte (la fin commune de T1894 la porte).
 *
 * ## Reprise « par égalité stricte », avec sauvegarde
 *
 * - Une ligne n'est remplacée que si son sujet ET son corps sont EXACTEMENT
 *   le texte d'avant (celui du jumeau PROD, après toutes les migrations
 *   antérieures). Un gabarit modifié dans l'administration n'est jamais
 *   écrasé.
 * - Le texte d'avant de chaque ligne remplacée est copié dans
 *   `system_email_templates_textes_avant_1922` (partagée par les quatre
 *   familles, repérée par `famille`).
 * - `down()` ne restaure une ligne que si elle porte encore le texte posé ici :
 *   une modification faite depuis dans l'administration est conservée.
 * - Les noms de variables utilisés par les nouveaux textes sont ajoutés à la
 *   colonne `variables` ; aucun n'est retiré.
 *
 * Le catalogue `SystemEmailTemplateSeeder` porte les MÊMES textes : une base
 * neuve naît avec eux.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_textes_avant_1922';

    private const FAMILLE = 'entraide';

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->string('famille');
                $table->longText('subject');
                $table->longText('content_html');
                $table->longText('variables')->nullable();
                $table->timestamp('saved_at');
            });
        }

        foreach (self::reprises() as $reprise) {
            $lignes = DB::table('system_email_templates')
                ->where('slug', $reprise['slug'])
                ->where('locale', $reprise['locale'])
                ->get(['id', 'subject', 'content_html', 'variables']);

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
                    'variables' => $ligne->variables,
                    'saved_at' => now(),
                ]);

                $variables = json_decode((string) $ligne->variables, true);
                $variables = array_values(array_unique(array_merge(
                    is_array($variables) ? array_values($variables) : [],
                    $reprise['variables'],
                )));

                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'subject' => $reprise['apres_subject'],
                    'content_html' => $reprise['apres_content'],
                    'variables' => json_encode($variables),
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
                    'variables' => $sauvegarde->variables,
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
     * @return list<array{slug: string, locale: string, avant_subject: string, avant_content: string, apres_subject: string, apres_content: string, variables: list<string>}>
     */
    public static function reprises(): array
    {
        return [
            [
                'slug' => 'entraide_comment_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
A member commented on your {{ listing_type }}
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> left a comment on your {{ listing_type }} <strong>{{ listing_title }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the comment</a></p><p>A comment commits to nothing: no mutual aid started, no accepted help, no promised time. You may reply if you wish.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} commented on your {{ listing_type }} “{{ listing_title }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} responded to your {{ listing_type }} “{{ listing_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>A comment commits no one: reply only if you wish.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'entraide_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Un membre a commenté votre {{ listing_type }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> a laissé un commentaire sur votre {{ listing_type }} <strong>{{ listing_title }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir le commentaire</a></p><p>Un commentaire n’engage rien : ni entraide engagée, ni acceptation d’aide, ni temps promis. Vous répondrez si vous le souhaitez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a commenté votre {{ listing_type }} « {{ listing_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi à votre {{ listing_type }} « {{ listing_title }} » :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Un commentaire n’engage personne : vous répondez si vous le souhaitez.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'entraide_evaluation_invite',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Finish and rate your exchange with {{ aidant_first_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>You’ve marked your exchange with {{ aidant_first_name }} as complete, and {{ points }} points have been transferred from your account.</p><p>We’d really appreciate it if you could leave them a review to recognize their contribution!</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rate your exchange with {{ aidant_first_name }}</a></p><p>If the link does not work, copy this address into your browser:<br>{{ evaluation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
A word of thanks for {{ aidant_short_name }}?
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>Your help exchange with {{ aidant_short_name }} is complete. {{ points_sentence }}</p><p>If you like, leave them a few words: it’s a lovely way to recognise their help, and it will make their day.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Thank {{ aidant_first_name }}</a></p>
TXT,
                'variables' => ['points_sentence'],
            ],
            [
                'slug' => 'entraide_evaluation_invite',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Terminer et évaluer l’entraide de {{ aidant_first_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>Vous avez indiqué que votre échange avec {{ aidant_first_name }} est terminé et {{ points }} points lui ont été transférés depuis votre compte.</p><p>Merci d’avance de lui laisser une évaluation pour reconnaître sa contribution. Ce sera sûrement apprécié !</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Évaluer l’entraide avec {{ aidant_first_name }}</a></p><p>Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ evaluation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Un mot pour remercier {{ aidant_short_name }} ?
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Votre entraide avec {{ aidant_short_name }} est terminée. {{ points_sentence }}</p><p>Si vous le souhaitez, laissez-lui quelques mots : c’est une belle façon de reconnaître son aide, et cela lui fera plaisir.</p><p><a href="{{ evaluation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Remercier {{ aidant_first_name }}</a></p>
TXT,
                'variables' => ['points_sentence'],
            ],
            [
                'slug' => 'entraide_review_received',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ aide_first_name }} left you a review!
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>{{ aide_first_name }} left you a review for your mutual aid.</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p><p>Thank you for keeping mutual aid alive.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ aide_short_name }} shared feedback on your help
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ aide_short_name }} took the time to share feedback on your help with “{{ transaction_title }}”:</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Thank you for your help: it keeps {{ organization_name }} alive.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>
TXT,
                'variables' => ['transaction_title'],
            ],
            [
                'slug' => 'entraide_review_received',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ aide_first_name }} vous a laissé une évaluation !
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>{{ aide_first_name }} vous a laissé une évaluation pour votre entraide.</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p><p>Merci de faire vivre l’entraide.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ aide_short_name }} a partagé son ressenti sur votre aide
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ aide_short_name }} a pris le temps de partager son ressenti sur votre entraide « {{ transaction_title }} » :</p><p style="font-size:20px;letter-spacing:2px">{{ rating_stars }} <span style="font-size:14px;color:#777">({{ rating_fraction }})</span></p><p>{{ comment_text }}</p><p>Merci pour votre aide : elle fait vivre {{ organization_name }}.</p><p><a href="{{ conversation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
                'variables' => ['transaction_title'],
            ],
            [
                'slug' => 'new_message',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
New message from {{ sender_name }}
TXT,
                'avant_content' => <<<'TXT'
<h1>New message from {{ sender_name }}</h1>
<p>Hello {{ name }},</p>
<p><strong>{{ sender_name }}</strong> sent you a message about <strong>{{ transaction_title }}</strong>.</p>
<blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View conversation</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} wrote to you about “{{ transaction_title }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} wrote to you about the help exchange “{{ transaction_title }}”:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>
TXT,
                'variables' => ['sender_first_name'],
            ],
            [
                'slug' => 'new_message',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Nouveau message de {{ sender_name }}
TXT,
                'avant_content' => <<<'TXT'
<h1>Nouveau message de {{ sender_name }}</h1>
<p>Bonjour {{ name }},</p>
<p><strong>{{ sender_name }}</strong> vous a envoyé un message à propos de l'entraide <strong>{{ transaction_title }}</strong>.</p>
<blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} vous a écrit au sujet de « {{ transaction_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a écrit concernant l’entraide sur « {{ transaction_title }} » :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'variables' => ['sender_first_name'],
            ],
            [
                'slug' => 'private_message_received',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Private message from {{ sender_first_name }} {{ sender_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>You received a private message from <strong>{{ sender_first_name }} {{ sender_name }}</strong> on {{ organization_name }}.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p style="font-size:12px;color:#777">Link: {{ message_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} sent you a message
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} sent you a message on {{ organization_name }}:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'private_message_received',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Message privé de {{ sender_first_name }} {{ sender_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>Vous avez reçu un message privé de <strong>{{ sender_first_name }} {{ sender_name }}</strong> sur {{ organization_name }}.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le message et répondre</a></p><p style="font-size:12px;color:#777">Lien : {{ message_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} vous a envoyé un message
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous a envoyé un message sur {{ organization_name }} :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_preview }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>
TXT,
                'variables' => [],
            ],
        ];
    }
};
