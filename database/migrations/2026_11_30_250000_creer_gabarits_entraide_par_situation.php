<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1922 étape 3 — six textes, un par situation, au lieu de deux gabarits
 * à tout faire.
 *
 * - `transaction_proposal_created` se scinde :
 *   - `transaction_help_offered` : quelqu'un propose d'aider sur votre demande ;
 *   - `transaction_help_requested` : quelqu'un aimerait profiter de votre
 *     proposition.
 * - `transaction_status_changed` se scinde :
 *   - `entraide_accepted_helper` : à l'aidant, son aide est acceptée ;
 *   - `entraide_accepted_helped` : à l'aidé, l'aidant accepte de l'aider ;
 *   - `entraide_declined` : la proposition n'est pas retenue ;
 *   - `entraide_completed_thanks` : le merci à l'aidant, à la clôture.
 *
 * Les deux anciens gabarits restent : ils servent de repli si un texte dédié
 * manque, et pour les cas sans texte dédié (chemin hérité de confirmation).
 *
 * - Création des lignes GLOBALES FR et EN, seulement si elles n'existent pas :
 *   une base neuve les reçoit déjà du catalogue `SystemEmailTemplateSeeder`,
 *   qui porte les MÊMES textes.
 * - `down()` ne retire une ligne que si elle porte encore le texte posé ici :
 *   une modification faite depuis dans l'administration est conservée.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (self::gabarits() as $slug => $g) {
            foreach (['fr', 'en'] as $locale) {
                $existe = DB::table('system_email_templates')
                    ->where('slug', $slug)
                    ->where('locale', $locale)
                    ->whereNull('organization_id')
                    ->exists();

                if ($existe) {
                    continue;
                }

                DB::table('system_email_templates')->insert([
                    'slug' => $slug,
                    'locale' => $locale,
                    'organization_id' => null,
                    'name' => $g['name_'.$locale],
                    'subject' => $g['subject_'.$locale],
                    'content_html' => $g['content_html_'.$locale],
                    'variables' => json_encode($g['variables']),
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::gabarits() as $slug => $g) {
            foreach (['fr', 'en'] as $locale) {
                DB::table('system_email_templates')
                    ->where('slug', $slug)
                    ->where('locale', $locale)
                    ->whereNull('organization_id')
                    ->where('subject', $g['subject_'.$locale])
                    ->where('content_html', $g['content_html_'.$locale])
                    ->delete();
            }
        }
    }

    /**
     * Textes figés au 30/11 (une migration ne lit pas le code de
     * l'application, qui bougera).
     *
     * @return array<string, array{name_fr: string, name_en: string, subject_fr: string, subject_en: string, content_html_fr: string, content_html_en: string, variables: list<string>}>
     */
    public static function gabarits(): array
    {
        return [
            'transaction_help_offered' => [
                'name_fr' => 'Proposition d’aide sur votre demande',
                'name_en' => 'Offer of help on your request',
                'subject_fr' => '{{ sender_short_name }} propose de vous aider',
                'subject_en' => '{{ sender_short_name }} offers to help you',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} a vu votre demande « {{ subject_title }} » et propose de vous aider ({{ points_label }}).</p><p>Prenez le temps d’en parler ensemble avant de donner votre réponse.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} saw your request “{{ subject_title }}” and offers to help ({{ points_label }}).</p><p>Take the time to talk it over before you answer.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
                'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'organization_name', 'subject_title', 'points_proposed', 'points_label', 'exchange_url', 'app_name'],
            ],
            'transaction_help_requested' => [
                'name_fr' => 'Demande d’aide sur votre proposition',
                'name_en' => 'Request for the help you offer',
                'subject_fr' => '{{ sender_short_name }} aimerait profiter de votre aide',
                'subject_en' => '{{ sender_short_name }} would like your help',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} aimerait profiter de votre proposition « {{ subject_title }} » ({{ points_label }}).</p><p>Vous restez libre de votre réponse : un message suffit pour en parler.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Répondre à {{ sender_first_name }}</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} would like to take you up on your offer “{{ subject_title }}” ({{ points_label }}).</p><p>You are free to say yes or no: a quick message is enough to talk it over.</p><p><a href="{{ exchange_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Reply to {{ sender_first_name }}</a></p>',
                'variables' => ['recipient_name', 'recipient_email', 'sender_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'organization_name', 'subject_title', 'points_proposed', 'points_label', 'exchange_url', 'app_name'],
            ],
            'entraide_accepted_helper' => [
                'name_fr' => 'Votre aide est acceptée',
                'name_en' => 'Your help was accepted',
                'subject_fr' => '{{ sender_short_name }} accepte votre aide',
                'subject_en' => '{{ sender_short_name }} accepted your help',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a accepté votre aide pour « {{ title }} ». Merci pour votre générosité !</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} accepted your help with “{{ title }}”. Thank you for your generosity!</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
                'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
            ],
            'entraide_accepted_helped' => [
                'name_fr' => 'L’aidant accepte de vous aider',
                'name_en' => 'Your helper agreed to help',
                'subject_fr' => '{{ sender_short_name }} accepte de vous aider',
                'subject_en' => '{{ sender_short_name }} agreed to help you',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>Bonne nouvelle : {{ sender_short_name }} accepte de vous aider pour « {{ title }} ».</p><p>Il ne reste plus qu’à vous organiser ensemble.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire à {{ sender_first_name }}</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>Good news: {{ sender_short_name }} agreed to help you with “{{ title }}”.</p><p>All that’s left is to arrange things together.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write to {{ sender_first_name }}</a></p>',
                'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
            ],
            'entraide_declined' => [
                'name_fr' => 'Entraide déclinée',
                'name_en' => 'Help exchange declined',
                'subject_fr' => '{{ sender_short_name }} vous a répondu pour « {{ title }} »',
                'subject_en' => '{{ sender_short_name }} replied about “{{ title }}”',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} ne peut pas donner suite cette fois-ci pour « {{ title }} ».</p><p>Merci d’avoir fait le premier pas : c’est comme ça que l’entraide commence.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir les autres entraides</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} can’t take “{{ title }}” further this time.</p><p>Thank you for reaching out: that’s how mutual aid begins.</p><p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See other requests and offers</a></p>',
                'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
            ],
            'entraide_completed_thanks' => [
                'name_fr' => 'Merci à l’aidant (entraide terminée)',
                'name_en' => 'Thank-you to the helper (exchange completed)',
                'subject_fr' => 'Merci pour votre aide à {{ sender_short_name }}',
                'subject_en' => 'Thank you for helping {{ sender_short_name }}',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide « {{ title }} » est terminée. {{ points_received_sentence }}</p><p>Merci pour ce coup de main : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} marked your help with “{{ title }}” as complete. {{ points_received_sentence }}</p><p>Thank you for lending a hand: this is what keeps {{ organization_name }} alive.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
                'variables' => ['name', 'title', 'status_label', 'points', 'url', 'explorer_url', 'organization_name', 'recipient_first_name', 'sender_first_name', 'sender_short_name', 'points_received_sentence'],
            ],
        ];
    }
};
