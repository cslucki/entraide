<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922 étape 2, famille « Compte » — les textes humanisés.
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

    private const FAMILLE = 'compte';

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
                'slug' => 'affectation-points-suite-inscription',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Welcome to {{ organization }}, {{ name }}!
TXT,
                'avant_content' => <<<'TXT'
<h1>Welcome to {{ organization }}, {{ name }}!</h1>
<p>Your account has been created. You received <strong>100 welcome points</strong> to get started.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Explore services</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Welcome, {{ recipient_first_name }}!
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>We are happy to welcome you to {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Discover help exchanges</a></p>

TXT,
                'variables' => ['welcome_points_sentence'],
            ],
            [
                'slug' => 'affectation-points-suite-inscription',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Bienvenue sur {{ organisation }}, {{ name }} !
TXT,
                'avant_content' => <<<'TXT'
<h1>Bienvenue sur {{ organisation }}, {{ name }} !</h1>
<p>Votre compte a bien été créé. Vous avez reçu <strong>100 points de bienvenue</strong> pour démarrer vos premières entraides.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les services</a></p>
TXT,
                'apres_subject' => <<<'TXT'
Bienvenue, {{ recipient_first_name }} !
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Nous sommes heureux de vous accueillir sur {{ organization }}. {{ welcome_points_sentence }}</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Découvrir les entraides</a></p>

TXT,
                'variables' => ['welcome_points_sentence'],
            ],
            [
                'slug' => 'confirmation-email-suite-inscription',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Confirm your email address
TXT,
                'avant_content' => <<<'TXT'
<h1>Hello {{ name }},</h1>
<p>One last step: confirm your email address.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm my address</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>24 hours</strong>. After that, you can request a new one from the waiting page.</p>
<p>If you did not create this account, you can ignore this message.</p>
<p>To receive our next messages, make sure emails sent by “relai-smtp.net” do not end up in your junk (spam) folder.</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirm your email address
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p>
<p>One last step: confirm your email address.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm my address</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>24 hours</strong>. After that, you can request a new one from the waiting page.</p>
<p>If you did not create this account, you can ignore this message.</p>
<p>To receive our next messages, make sure emails sent by “relai-smtp.net” do not end up in your junk (spam) folder.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'confirmation-email-suite-inscription',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Confirmez votre adresse email
TXT,
                'avant_content' => <<<'TXT'
<h1>Bonjour {{ name }},</h1>
<p>Il ne reste qu'une étape : confirmer votre adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, vous pourrez en demander un nouveau depuis la page d'attente.</p>
<p>Si vous n'êtes pas à l'origine de cette inscription, vous pouvez ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifiez que les emails envoyés par « relai-smtp.net » n'arrivent pas dans vos indésirables (spam).</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirmez votre adresse email
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Il ne reste qu'une étape : confirmer votre adresse email.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer mon adresse</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>24 heures</strong>. Passé ce délai, vous pourrez en demander un nouveau depuis la page d'attente.</p>
<p>Si vous n'êtes pas à l'origine de cette inscription, vous pouvez ignorer ce message.</p>
<p>Pour recevoir nos prochains messages, vérifiez que les emails envoyés par « relai-smtp.net » n'arrivent pas dans vos indésirables (spam).</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'liaison-comptes-confirmation',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Confirm linking your two accounts
TXT,
                'avant_content' => <<<'TXT'
<h1>Hello {{ name }},</h1>
<p>You asked to switch from <strong>{{ source_organization }}</strong> to <strong>{{ target_organization }}</strong>.</p>
<p>If this was you, confirm it: you will then be able to switch between them in one click, without a password.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm and continue</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>15 minutes</strong> and can only be used once.</p>
<p>Wasn't you? Ignore this message: nothing will be linked.</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirm linking your two accounts
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p>
<p>You asked to switch from <strong>{{ source_organization }}</strong> to <strong>{{ target_organization }}</strong>.</p>
<p>If this was you, confirm it: you will then be able to switch between them in one click, without a password.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirm and continue</a></p>
<p>If the link above does not work, copy this address into your browser:<br>{{ url }}</p>
<p>This link is valid for <strong>15 minutes</strong> and can only be used once.</p>
<p>Wasn't you? Ignore this message: nothing will be linked.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'liaison-comptes-confirmation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Confirmez la liaison de vos deux comptes
TXT,
                'avant_content' => <<<'TXT'
<h1>Bonjour {{ name }},</h1>
<p>Vous avez demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c'est bien vous, confirmez : vous pourrez ensuite passer de l'une à l'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu'une fois.</p>
<p>Ce n'était pas vous ? Ignorez ce message : rien ne sera lié.</p>
TXT,
                'apres_subject' => <<<'TXT'
Confirmez la liaison de vos deux comptes
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Vous avez demandé à passer de <strong>{{ source_organization }}</strong> à <strong>{{ target_organization }}</strong>.</p>
<p>Si c'est bien vous, confirmez : vous pourrez ensuite passer de l'une à l'autre en un clic, sans mot de passe.</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Confirmer et continuer</a></p>
<p>Si le lien ci-dessus ne fonctionne pas, copiez cette adresse dans votre navigateur :<br>{{ url }}</p>
<p>Ce lien est valable <strong>15 minutes</strong> et ne peut servir qu'une fois.</p>
<p>Ce n'était pas vous ? Ignorez ce message : rien ne sera lié.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'liaison-comptes-creee',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Your accounts are now linked
TXT,
                'avant_content' => <<<'TXT'
<h1>Hello {{ name }},</h1>
<p>Your account and your <strong>{{ other_organization }}</strong> account are now linked: you can switch between them in one click from your avatar menu.</p>
<p>Data from both organizations remains separate.</p>
<p>You can revoke this link at any time, from either account:</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Manage my linked accounts</a></p>
<p>If you did not create this link, revoke it and change your password.</p>
TXT,
                'apres_subject' => <<<'TXT'
Your accounts are now linked
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p>
<p>Your account and your <strong>{{ other_organization }}</strong> account are now linked: you can switch between them in one click from your avatar menu.</p>
<p>Data from both organizations remains separate.</p>
<p>You can revoke this link at any time, from either account:</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Manage my linked accounts</a></p>
<p>If you did not create this link, revoke it and change your password.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'liaison-comptes-creee',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Vos comptes sont maintenant liés
TXT,
                'avant_content' => <<<'TXT'
<h1>Bonjour {{ name }},</h1>
<p>Votre compte et votre compte de <strong>{{ other_organization }}</strong> sont maintenant liés : vous pouvez passer de l'un à l'autre en un clic, depuis le menu de votre avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Vous pouvez révoquer ce lien à tout moment, depuis l'un ou l'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si vous n'êtes pas à l'origine de cette liaison, révoquez-la et changez votre mot de passe.</p>
TXT,
                'apres_subject' => <<<'TXT'
Vos comptes sont maintenant liés
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p>
<p>Votre compte et votre compte de <strong>{{ other_organization }}</strong> sont maintenant liés : vous pouvez passer de l'un à l'autre en un clic, depuis le menu de votre avatar.</p>
<p>Les données des deux organisations restent séparées.</p>
<p>Vous pouvez révoquer ce lien à tout moment, depuis l'un ou l'autre compte :</p>
<p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Gérer mes comptes liés</a></p>
<p>Si vous n'êtes pas à l'origine de cette liaison, révoquez-la et changez votre mot de passe.</p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'organization_invitation',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
Your access to {{ organization_name }}
TXT,
                'avant_content' => <<<'TXT'
<div style="font-family: -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; color: #1f2937; line-height: 1.6;">
<h1 style="font-size: 20px; font-weight: 700; margin: 0 0 16px;">You are invited to join {{ organization_name }}</h1>
<p style="margin: 0 0 12px;">Hi {{ recipient_name }},</p>
<p style="margin: 0 0 12px;"><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization_name }}</strong>.</p>
<p style="margin: 0 0 20px;"><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization_name }}</a></p>
<p style="margin: 0 0 8px; font-size: 13px; color: #6b7280;">This link expires on {{ expires_at }}.</p>

</div>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} invites you to join {{ organization_name }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization_name }}</strong>, a mutual-aid space where everyone can ask for or offer a helping hand.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization_name }}</a></p>
<p>This link expires on {{ expires_at }}.</p>

TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'organization_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
Votre accès à {{ organization_name }}
TXT,
                'avant_content' => <<<'TXT'
<div style="font-family: -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; color: #1f2937; line-height: 1.6;">
<h1 style="font-size: 20px; font-weight: 700; margin: 0 0 16px;">Vous êtes invité·e à rejoindre {{ organization_name }}</h1>
<p style="margin: 0 0 12px;">Bonjour {{ recipient_name }},</p>
<p style="margin: 0 0 12px;"><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization_name }}</strong>.</p>
<p style="margin: 0 0 20px;"><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p style="margin: 0 0 8px; font-size: 13px; color: #6b7280;">Ce lien expire le {{ expires_at }}.</p>

</div>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre {{ organization_name }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization_name }}</strong>, un espace d’entraide où chacun peut demander ou proposer un coup de main.</p>
<p><a href="{{ invitation_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization_name }}</a></p>
<p>Ce lien expire le {{ expires_at }}.</p>

TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'referral_invitation',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
{{ sender_name }} invites you to join {{ organization }}
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} invites you to join {{ organization }}</h1>
<p>{{ sender_name }} sent you the following message:</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} invites you to join {{ organization }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> invites you to join <strong>{{ organization }}</strong> and left you this message:</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Join {{ organization }}</a></p>

TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'referral_invitation',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre {{ organization }}
TXT,
                'avant_content' => <<<'TXT'
<h1>{{ sender_name }} vous invite à rejoindre {{ organization }}</h1>
<p>{{ sender_name }} vous a envoyé le message suivant :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>
TXT,
                'apres_subject' => <<<'TXT'
{{ sender_name }} vous invite à rejoindre {{ organization }}
TXT,
                'apres_content' => <<<'TXT'
<p>{{ recipient_greeting }}</p>
<p><strong>{{ sender_name }}</strong> vous invite à rejoindre <strong>{{ organization }}</strong> et vous a laissé ce message :</p>
<blockquote>{{ sender_message }}</blockquote>
<p><a href="{{ referral_link }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Rejoindre {{ organization }}</a></p>

TXT,
                'variables' => ['recipient_greeting'],
            ],
            [
                'slug' => 'weekly_help_digest',
                'locale' => 'en',
                'avant_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter of {{ newsletter_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Hello {{ recipient_name }},</p><p>Here are the latest help requests and offers from <strong>{{ organization_name }}</strong>. A helping hand, however small, often makes the difference.</p>{evenements;3}<h2 style="font-size:18px;margin:24px 0 8px">They need help</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">They offer their help</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See all requests and offers</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>
TXT,
                'apres_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter of {{ newsletter_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>Here are the latest help requests and offers from <strong>{{ organization_name }}</strong>. A helping hand, however small, often makes the difference.</p>{evenements;3}<h2 style="font-size:18px;margin:24px 0 8px">They need help</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">They offer their help</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See all requests and offers</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>
TXT,
                'variables' => [],
            ],
            [
                'slug' => 'weekly_help_digest',
                'locale' => 'fr',
                'avant_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter du {{ newsletter_date }}
TXT,
                'avant_content' => <<<'TXT'
<p>Bonjour {{ recipient_name }},</p><p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>{evenements;3}<h2 style="font-size:18px;margin:24px 0 8px">Ils ont besoin d’aide</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">Ils proposent leur aide</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir toutes les demandes et propositions</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Vous recevez cette lettre parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>
TXT,
                'apres_subject' => <<<'TXT'
[{{ organization_name }}] - newsletter du {{ newsletter_date }}
TXT,
                'apres_content' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>{evenements;3}<h2 style="font-size:18px;margin:24px 0 8px">Ils ont besoin d’aide</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">Ils proposent leur aide</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir toutes les demandes et propositions</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Vous recevez cette lettre parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>
TXT,
                'variables' => [],
            ],
        ];
    }
};
