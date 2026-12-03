<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1930 lot 3 — les emails du compte, des invitations et la newsletter
 * passent au « tu ».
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
 * - Les invitations (`organization_invitation`, `referral_invitation`) et la
 *   confirmation d'inscription s'adressent à une personne qui n'est pas
 *   encore membre : décision du 02/12, on la tutoie aussi.
 * - `weekly_help_digest` part du texte posé par T1923 (090200) : la ligne
 *   n'est reprise que si elle porte exactement ce texte.
 *
 * Le catalogue `SystemEmailTemplateSeeder` et le texte de secours
 * `lang/fr/gabarits_email.php` portent les MÊMES textes.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_textes_avant_1930';

    private const FAMILLE = 'compte_invitations_newsletter';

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
                'slug' => 'confirmation-email-suite-inscription',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Confirmez votre adresse email
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu'une étape : confirmer votre adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, vous pourrez en demander un nouveau depuis la page d'attente.</p>
<p>Si vous n'êtes pas à l'origine de cette inscription, vous pouvez ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifiez que les emails envoyés par «&nbsp;relai-smtp.net&nbsp;» n'arrivent pas dans vos indésirables (spam).</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirme ton adresse email
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu'une étape : confirmer ton adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, tu pourras en demander un nouveau depuis la page d'attente.</p>
<p>Si tu n'es pas à l'origine de cette inscription, tu peux ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifie que les emails envoyés par «&nbsp;relai-smtp.net&nbsp;» n'arrivent pas dans tes indésirables (spam).</p>
TXT,
            ],
            [
                'slug' => 'affectation-points-suite-inscription',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Bienvenue, {{ recipient_first_name }} !
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Nous sommes heureux de vous accueillir sur {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les entraides</a></p>

TXT,
                'apres_subject' => <<<'TXT'
Bienvenue, {{ recipient_first_name }} !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Nous sommes heureux de t’accueillir sur {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les entraides</a></p>

TXT,
            ],
            [
                'slug' => 'referral_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre {{ organization }}
TXT,
                'avant_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization }}</strong> et vous a laissé ce message :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>

TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} t’invite à rejoindre {{ organization }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à rejoindre <strong>{{ organization }}</strong> et t’a laissé ce message :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>

TXT,
            ],
            [
                'slug' => 'organization_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre {{ organization_name }}
TXT,
                'avant_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization_name }}</strong>, un espace d’entraide où chacun peut demander ou proposer un coup de main.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p>Ce lien expire le {{ expires_at }}.</p>

TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} t’invite à rejoindre {{ organization_name }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> t’invite à rejoindre <strong>{{ organization_name }}</strong>, un espace d’entraide où chacun peut demander ou proposer un coup de main.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p>Ce lien expire le {{ expires_at }}.</p>

TXT,
            ],
            [
                'slug' => 'liaison-comptes-confirmation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Confirmez la liaison de vos deux comptes
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Vous avez demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c'est bien vous, confirmez : vous pourrez ensuite passer de l'une à l'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu'une fois.</p>
<p>Ce n'était pas vous ? Ignorez ce message : rien ne sera lié.</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirme la liaison de tes deux comptes
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Tu as demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c'est bien toi, confirme : tu pourras ensuite passer de l'une à l'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copie cette adresse dans ton navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu'une fois.</p>
<p>Ce n'était pas toi ? Ignore ce message : rien ne sera lié.</p>
TXT,
            ],
            [
                'slug' => 'liaison-comptes-creee',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Vos comptes sont maintenant liés
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Votre compte et votre compte de <strong>{{ other_organization }}</strong> sont maintenant liés : vous pouvez passer de l'un à l'autre en un clic, depuis le menu de votre avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Vous pouvez révoquer ce lien à tout moment, depuis l'un ou l'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si vous n'êtes pas à l'origine de cette liaison, révoquez-la et changez votre mot de passe.</p>
TXT,
                'apres_subject' => <<<'TXT'
Tes comptes sont maintenant liés
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Ton compte et ton compte de <strong>{{ other_organization }}</strong> sont maintenant liés : tu peux passer de l'un à l'autre en un clic, depuis le menu de ton avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Tu peux révoquer ce lien à tout moment, depuis l'un ou l'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si tu n'es pas à l'origine de cette liaison, révoque-la et change ton mot de passe.</p>
TXT,
            ],
            [
                'slug' => 'weekly_help_digest',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter du {{ newsletter_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>
{evenements;3;Agenda}
{nouveaux_arrivants;6;Ils viennent de nous rejoindre}
{demande_aide;3;Ils ont besoin d’aide}
{proposition_aide;3;Ils proposent leur aide}
{billets_blog;3;À lire sur le blog}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez cette lettre parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>
TXT,
                'apres_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter du {{ newsletter_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>
{evenements;3;Agenda}
{nouveaux_arrivants;6;Ils viennent de nous rejoindre}
{demande_aide;3;Ils ont besoin d’aide}
{proposition_aide;3;Ils proposent leur aide}
{billets_blog;3;À lire sur le blog}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois cette lettre parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>
TXT,
            ],
        ];
    }
};
