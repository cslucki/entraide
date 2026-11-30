<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922 étape 2, famille « boucles » — les textes humanisés.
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

    private const FAMILLE = 'boucles';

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
                'slug' => 'loop_event_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ event_title }} — {{ event_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> proposed a new event in the Loop <strong>{{ loop_name }}</strong>: <strong>{{ event_title }}</strong>, on {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>No rush: the event will wait for you.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} suggests: {{ event_title }}, {{ event_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} suggests getting together in the <strong>{{ loop_name }}</strong> Loop: <strong>{{ event_title }}</strong>, on {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>No rush: the event will wait for you.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_event_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ event_title }} — {{ event_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> a proposé un nouvel évènement dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} propose : {{ event_title }}, {{ event_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} vous propose un moment ensemble dans la Boucle <strong>{{ loop_name }}</strong> : <strong>{{ event_title }}</strong>, le {{ event_date }}.</p><p>{{ event_practical_info }}</p><p>{{ event_description }}</p><p><a href="{{ event_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : l’évènement vous attend, vous y répondrez quand vous voudrez.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_help_request_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
A help request in “{{ loop_name }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ requester_name }}</strong> published a help request in the Loop <strong>{{ loop_name }}</strong>, which you are a member of.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>No rush: the request will wait for you.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} could use a hand in “{{ loop_name }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} could use a hand in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>If you can help, even a little, your reply will count. And if you can’t, no worries.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See the request</a></p>
TXT,
                'variables' => ['request_title'],
            ],
            [
                'slug' => 'loop_help_request_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Une demande d’aide dans « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ requester_name }}</strong> a publié une demande d’aide dans la Boucle <strong>{{ loop_name }}</strong>, dont vous êtes membre.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Rien ne presse : la demande vous attend, vous la lirez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} a besoin d’un coup de main dans « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} a besoin d’un coup de main dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ request_title }}</blockquote><p>Si vous pouvez aider, même un peu, votre réponse comptera. Et si ce n’est pas possible, aucun souci.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande</a></p>
TXT,
                'variables' => ['request_title'],
            ],
            [
                'slug' => 'loop_invitation',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ sender_name }} invites you to join the {{ loop_name }} Loop
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} invites you to join {{ loop_name }}</h1>
<p>Hello {{ recipient_name }},</p>
<p><strong>{{ sender_name }}</strong> invites you to join the <strong>{{ loop_name }}</strong> Loop within {{ organization_name }}.</p>
<p><em>{{ loop_tagline }}</em></p>
<blockquote>{{ personal_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the invitation and join the Loop</a></p>
<p>This invitation expires on {{ expires_at }}.</p>

TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} invites you to the “{{ loop_name }}” Loop
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> invites you to join the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the invitation and join the Loop</a></p><p>This invitation expires on {{ expires_at }}.</p>
TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'loop_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre la Boucle {{ loop_name }}
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} vous invite à rejoindre {{ loop_name }}</h1>
<p>Bonjour {{ recipient_name }},</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre la Boucle <strong>{{ loop_name }}</strong> au sein de {{ organization_name }}.</p>
<p><em>{{ loop_tagline }}</em></p>
<blockquote>{{ personal_message }}</blockquote>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l'invitation et rejoindre la Boucle</a></p>
<p>Cette invitation expire le {{ expires_at }}.</p>

TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} vous invite dans la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p><p><strong>{{ sender_name }}</strong> vous invite à rejoindre la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><em>{{ loop_tagline }}</em></p><blockquote>{{ personal_message }}</blockquote><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir l’invitation et rejoindre la Boucle</a></p><p>Cette invitation expire le {{ expires_at }}.</p>
TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'loop_join_request_accepted',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Your request to join the {{ loop_name }} Loop has been accepted
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>Your request to join the <strong>{{ loop_name }}</strong> Loop in {{ organization_name }} has been accepted. You are now a member.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>If the link does not work, copy this address into your browser:<br>{{ invitation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Welcome to the “{{ loop_name }}” Loop!
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your request: you’re now part of the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_join_request_accepted',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Votre demande pour rejoindre la Boucle {{ loop_name }} a été acceptée
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>Votre demande pour rejoindre la Boucle <strong>{{ loop_name }}</strong> au sein de {{ organization_name }} a été acceptée. Vous en êtes désormais membre.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ invitation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Bienvenue dans la Boucle « {{ loop_name }} » !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre demande : vous faites maintenant partie de la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_join_request_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Someone is asking to join “{{ loop_name }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ requester_name }}</strong> is asking to join the Loop <strong>{{ loop_name }}</strong>, which you are responsible for.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the request and reply</a></p><p>Until you reply, this person stays on hold.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} would like to join “{{ loop_name }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ requester_short_name }} would like to join the <strong>{{ loop_name }}</strong> Loop, which you look after.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ requester_first_name }}</a></p><p>{{ requester_first_name }} is waiting for your answer: a yes or a no is a sign of care.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_join_request_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Quelqu’un demande à rejoindre « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ requester_name }}</strong> demande à rejoindre la Boucle <strong>{{ loop_name }}</strong>, dont vous êtes responsable.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la demande et répondre</a></p><p>Tant que vous n’avez pas répondu, cette personne reste en attente.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ requester_short_name }} aimerait rejoindre « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ requester_short_name }} aimerait rejoindre la Boucle <strong>{{ loop_name }}</strong>, que vous animez.</p><p><a href="{{ request_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ requester_first_name }}</a></p><p>{{ requester_first_name }} attend votre réponse : un oui comme un non est une marque d’attention.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_join_requests_accepted_grouped',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Your requests to join {{ loops_count }} Loops in {{ organization_name }} have been accepted
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>Your requests to join the <strong>{{ loop_names }}</strong> Loops in {{ organization_name }} have been accepted. You are now a member.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See my Loops</a></p><p>See you soon,<br>{{ app_name }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Welcome to {{ loops_count }} Loops on {{ organization_name }}!
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>Your requests have been accepted: the <strong>{{ loop_names }}</strong> Loops welcome you on {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See my Loops</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_join_requests_accepted_grouped',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Vos demandes pour rejoindre {{ loops_count }} Boucles de {{ organization_name }} ont été acceptées
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>Vos demandes pour rejoindre les Boucles <strong>{{ loop_names }}</strong> au sein de {{ organization_name }} ont été acceptées. Vous en êtes désormais membre.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p><p>À bientôt,<br>{{ app_name }}</p>
TXT,
                'apres_subject' => <<<'TXT'
Bienvenue dans {{ loops_count }} Boucles sur {{ organization_name }} !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Vos demandes sont acceptées : les Boucles <strong>{{ loop_names }}</strong> vous accueillent sur {{ organization_name }}.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_member_added',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
You have been added to the {{ loop_name }} Loop
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>{{ sender_name }} added you to the <strong>{{ loop_name }}</strong> Loop in {{ organization_name }}. You are now a member.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p><p>If the link does not work, copy this address into your browser:<br>{{ invitation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} welcomes you to the “{{ loop_name }}” Loop
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} has welcomed you into the <strong>{{ loop_name }}</strong> Loop on {{ organization_name }}. You’re now part of it: come and say hello!</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Open the Loop</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_member_added',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Vous avez été ajouté à la Boucle {{ loop_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>{{ sender_name }} vous a ajouté à la Boucle <strong>{{ loop_name }}</strong> au sein de {{ organization_name }}. Vous en êtes désormais membre.</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p><p>Si le lien ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ invitation_url }}</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_short_name }} vous accueille dans la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} vous accueille dans la Boucle <strong>{{ loop_name }}</strong>, sur {{ organization_name }}. Vous en faites maintenant partie : venez dire bonjour !</p><p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ouvrir la Boucle</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_mention_all_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ author_name }} mentioned all the members of “{{ loop_name }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> mentioned <strong>all the members</strong> of the Loop <strong>{{ loop_name }}</strong>, including you.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the message in the Loop</a></p><p>No rush: the message will wait for you.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} is talking to the whole “{{ loop_name }}” Loop
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to every member of the <strong>{{ loop_name }}</strong> Loop, including you:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_mention_all_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_name }} a mentionné tous les membres de « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> a mentionné <strong>tous les membres</strong> de la Boucle <strong>{{ loop_name }}</strong>, dont vous.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le message dans la Boucle</a></p><p>Rien ne presse : le message vous attend, vous le lirez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à toute la Boucle « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à tous les membres de la Boucle <strong>{{ loop_name }}</strong>, dont vous :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_mention_created',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ author_name }} mentioned you in “{{ loop_name }}”
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> mentioned you in a message from the Loop <strong>{{ loop_name }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read the message in the Loop</a></p><p>No rush: the message will wait for you.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} mentioned you in “{{ loop_name }}”
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>{{ author_short_name }} is talking to you in the <strong>{{ loop_name }}</strong> Loop:</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Read and reply</a></p><p>No rush: the message will wait for you.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'loop_mention_created',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ author_name }} vous a mentionné dans « {{ loop_name }} »
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p><strong>{{ author_name }}</strong> vous a mentionné dans un message de la Boucle <strong>{{ loop_name }}</strong>.</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire le message dans la Boucle</a></p><p>Rien ne presse : le message vous attend, vous le lirez quand vous voudrez.</p>
TXT,
                'apres_subject' => <<<'TXT'
{{ author_short_name }} s’adresse à vous dans « {{ loop_name }} »
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>{{ author_short_name }} s’adresse à vous dans la Boucle <strong>{{ loop_name }}</strong> :</p><blockquote style="margin:16px 0;padding:12px 16px;border-left:3px solid #ccc;white-space:pre-line">{{ message_excerpt }}</blockquote><p><a href="{{ message_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Lire et répondre</a></p><p>Rien ne presse : le message vous attend.</p>
TXT,
                'variables' => [],
            ],
        ];
    }
};
