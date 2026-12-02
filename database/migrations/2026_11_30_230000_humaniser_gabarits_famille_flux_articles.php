<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922 étape 2, famille « Flux et articles » — les textes humanisés.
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

    private const FAMILLE = 'flux_articles';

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
                'slug' => 'blog_comment_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ author_name }} commented on “{{ post_title }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> left a comment on your article <strong>{{ post_title }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the comment</a></p><p>No rush: the comment will wait for you.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} commented on your article “{{ post_title }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} commented on your article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the comment</a></p><p>No rush: the comment will wait for you.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'blog_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_name }} a commenté « {{ post_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> a laissé un commentaire sur votre article <strong>{{ post_title }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a commenté votre article « {{ post_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté votre article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'blog_contribution_invitation',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ sender_name }} invites you to read « {{ article_title }} »
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} invites you to read and contribute</h1>
<p>Hello {{ recipient_name }},</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ article_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article: {{ article_title }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} invites you to read “{{ article_title }}”
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to read the article <strong>{{ article_title }}</strong> and contribute to it.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the article</a></p>

TXT,
                'variables' => ['recipient_greeting', 'invitation_url'],
            ],
            [
                'slug' => 'blog_contribution_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à lire « {{ article_title }} »
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} vous invite à lire et contribuer</h1>
<p>Bonjour {{ recipient_name }},</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ article_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l'article : {{ article_title }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} vous invite à lire « {{ article_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>

TXT,
                'variables' => ['recipient_greeting', 'invitation_url'],
            ],
            [
                'slug' => 'blog_todo_assigned',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ todo_title }} on “{{ post_title_short }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> assigned you a task on the article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Task created on {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the article</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} has a task for you: {{ todo_title }}
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} has a task for you on the article <strong>{{ post_title }}</strong>:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Task created on {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the article</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'blog_todo_assigned',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ todo_title }} sur « {{ post_title_short }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> vous a confié une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} vous confie une tâche : {{ todo_title }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous confie une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'feed_post_comment_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Comment on the Feed
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> just commented on the Feed about something that concerns you: <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View in the Feed</a></p><p>No rush: you don't need to sign in to read it.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} replied on the Feed
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} replied on the Feed about something that concerns you: <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View in the Feed</a></p><p>No rush: the comment will wait for you.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'feed_post_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Commentaire sur le flux
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> vient de commenter le flux à propos d'un sujet qui vous concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : vous n'avez pas besoin de vous connecter pour en prendre connaissance.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a réagi sur le Flux
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi sur le Flux, à propos d’un sujet qui vous concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : le commentaire vous attend.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'feed_post_mention_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ author_first_name }} tagged you on the Feed
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> tagged you in a Feed announcement:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the announcement in the Feed</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} tagged you on the Feed
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} tagged you in a Feed announcement:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the announcement in the Feed</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'feed_post_mention_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_first_name }} vous a identifié sur le Flux
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> vous a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l'annonce dans le Flux</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} vous a identifié sur le Flux
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’annonce dans le Flux</a></p>
TXT,
                'variables' => [],
            ],
        ];
    }
};
