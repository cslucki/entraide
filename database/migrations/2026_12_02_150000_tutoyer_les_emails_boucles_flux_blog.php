<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1930 lot 2 — les emails des Boucles, du Flux et du Blog passent au « tu ».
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
 * - Aucune variable n'est ajoutée.
 * - Les invitations (`loop_invitation`, `blog_contribution_invitation`)
 *   partent parfois vers une personne qui n'est pas encore membre : décision
 *   du 02/12, on la tutoie aussi.
 *
 * Le catalogue `SystemEmailTemplateSeeder` et le texte de secours
 * `lang/fr/gabarits_email.php` portent les MÊMES textes.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    private const FAMILLE = 'boucles_flux_blog';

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
                'slug' => 'loop_event_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} propose : {{ event_title }}, {{ event_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous propose un moment ensemble dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} propose : {{ event_title }}, {{ event_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} te propose un moment ensemble dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement t’attend, tu y répondras quand tu voudras.</p>
TXT,
            ],
            [
                'slug' => 'loop_help_request_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ requester_short_name }} a besoin d’un coup de main dans « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si vous pouvez aider, même un peu, votre réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} a besoin d’un coup de main dans « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si tu peux aider, même un peu, ta réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>
TXT,
            ],
            [
                'slug' => 'loop_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite dans la Boucle « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> vous invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} t’invite dans la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> t’invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>
TXT,
            ],
            [
                'slug' => 'loop_join_request_accepted',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Bienvenue dans la Boucle « {{ loop_name }} » !
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre demande : vous faites maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Bienvenue dans la Boucle « {{ loop_name }} » !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté ta demande : tu fais maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
            ],
            [
                'slug' => 'loop_join_request_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ requester_short_name }} aimerait rejoindre « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que vous animez.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend votre réponse : un oui comme un non est une marque d’attention.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} aimerait rejoindre « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que tu animes.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend ta réponse : un oui comme un non est une marque d’attention.</p>
TXT,
            ],
            [
                'slug' => 'loop_join_requests_accepted_grouped',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Bienvenue dans {{ loops_count }} Boucles sur {{ organization_name }} !
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Vos demandes sont acceptées : les Boucles <strong>{{ loop_names }}</strong> vous accueillent sur {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Bienvenue dans {{ loops_count }} Boucles sur {{ organization_name }} !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Tes demandes sont acceptées : les Boucles <strong>{{ loop_names }}</strong> t’accueillent sur {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p>
TXT,
            ],
            [
                'slug' => 'loop_member_added',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_short_name }} vous accueille dans la Boucle « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Vous en faites maintenant partie : venez dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} t’accueille dans la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} t’accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Tu en fais maintenant partie : viens dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
            ],
            [
                'slug' => 'loop_mention_all_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à toute la Boucle « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont vous :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à toute la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont toi :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message t’attend.</p>
TXT,
            ],
            [
                'slug' => 'loop_mention_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à vous dans « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à vous dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à toi dans « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à toi dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message t’attend.</p>
TXT,
            ],
            [
                'slug' => 'feed_post_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} a réagi sur le Flux
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi sur le Flux, à propos d’un sujet qui vous concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : le commentaire vous attend.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a réagi sur le Flux
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a réagi sur le Flux, à propos d’un sujet qui te concerne : <strong>{{ feed_context }}</strong></p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir dans le Flux</a></p><p>Rien ne presse : le commentaire t’attend.</p>
TXT,
            ],
            [
                'slug' => 'feed_post_mention_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} vous a identifié sur le Flux
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’annonce dans le Flux</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} t’a identifié sur le Flux
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} t’a identifié dans une annonce du Flux :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ post_message }}</blockquote><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’annonce dans le Flux</a></p>
TXT,
            ],
            [
                'slug' => 'blog_co_author_added',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_first_name }} vous a nommé co-auteur d’un article
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> vous a nommé co-auteur d’un article : <strong>{{ post_title }}</strong>.</p><p>Vous pouvez désormais le modifier vous aussi. Voici le lien de cet article :</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_first_name }} t’a nommé co-auteur d’un article
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_first_name }}</strong> t’a nommé co-auteur d’un article : <strong>{{ post_title }}</strong>.</p><p>Tu peux désormais le modifier toi aussi. Voici le lien de cet article :</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
            ],
            [
                'slug' => 'blog_comment_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} a commenté votre article « {{ post_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté votre article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} a commenté ton article « {{ post_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} a commenté ton article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ comment_excerpt }}</blockquote><p><a href="{{ comment_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le commentaire</a></p><p>Rien ne presse : le commentaire t’attend, tu y répondras quand tu voudras.</p>
TXT,
            ],
            [
                'slug' => 'blog_contribution_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à lire « {{ article_title }} »
TXT,
                'avant_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>

TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} t’invite à lire « {{ article_title }} »
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à lire l’article <strong>{{ article_title }}</strong> et à y contribuer.</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire l’article</a></p>

TXT,
            ],
            [
                'slug' => 'blog_todo_assigned',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_short_name }} vous confie une tâche : {{ todo_title }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous confie une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} te confie une tâche : {{ todo_title }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} te confie une tâche sur l’article <strong>{{ post_title }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ todo_title }}</blockquote><p>Tâche saisie le {{ todo_date }}.</p><p><a href="{{ post_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir l’article</a></p>
TXT,
            ],
        ];
    }
};
