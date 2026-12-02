<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1925 (cahier Newsletter-relances, §4 ; demandes de Cyril, 01/12) — les
 * cinq modeles systeme GLOBAUX FR/EN des relances ciblees. Memes textes que
 * `SystemEmailTemplateSeeder` (verifie par `TASK1925PageRelancesTest`).
 *
 * Insertion idempotente : rien si la ligne globale existe deja. Le `down()`
 * ne retire qu'une ligne restee identique au texte d'origine : un texte
 * modifie dans « Templates systeme » n'est jamais perdu.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->modeles() as $slug => $m) {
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
                    'name' => $m['name_'.$locale],
                    'subject' => $m['subject_'.$locale],
                    'content_html' => $m['content_html_'.$locale],
                    'variables' => json_encode($m['variables']),
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach ($this->modeles() as $slug => $m) {
            foreach (['fr', 'en'] as $locale) {
                DB::table('system_email_templates')
                    ->where('slug', $slug)
                    ->where('locale', $locale)
                    ->whereNull('organization_id')
                    ->where('subject', $m['subject_'.$locale])
                    ->where('content_html', $m['content_html_'.$locale])
                    ->delete();
            }
        }
    }

    /** @return array<string, array<string, mixed>> */
    private function modeles(): array
    {
        return [
            'relance_demande_aide' => [
                'name_fr' => 'Relance — faire une première demande d’aide',
                'name_en' => 'Reminder — make a first help request',
                'subject_fr' => '{{ recipient_first_name }}, un coup de main vous serait utile ?',
                'subject_en' => '{{ recipient_first_name }}, could you use a hand?',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, demander de l’aide est la façon la plus simple de commencer. Quelques lignes suffisent, et les membres qui peuvent vous aider vous répondent.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Faire ma demande d’aide</a></p>
{proposition_aide;3;Ils proposent déjà leur aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, asking for help is the easiest way to get started. A few lines are enough, and the members who can help will answer you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ask for help</a></p>
{proposition_aide;3;They already offer their help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
                'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url'],
            ],
            'relance_proposition_aide' => [
                'name_fr' => 'Relance — proposer son aide',
                'name_en' => 'Reminder — offer your help',
                'subject_fr' => '{{ recipient_first_name }}, et si vous proposiez votre aide ?',
                'subject_en' => '{{ recipient_first_name }}, what if you offered your help?',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Vous savez faire quelque chose qui pourrait servir à un autre membre de <strong>{{ organization_name }}</strong> ? Un savoir-faire, un conseil, un peu de temps : proposez-le, quelqu’un en a peut-être besoin aujourd’hui.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Proposer mon aide</a></p>
{demande_aide;3;Ils ont besoin d’aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Can you do something that could help another member of <strong>{{ organization_name }}</strong>? A skill, some advice, a little time: offer it, someone may need it today.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Offer my help</a></p>
{demande_aide;3;They need help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
                'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'service_create_url'],
            ],
            'relance_premiere_entraide' => [
                'name_fr' => 'Relance — première entraide (ni demande ni proposition)',
                'name_en' => 'Reminder — first help exchange (no request, no offer)',
                'subject_fr' => '{{ recipient_first_name }}, votre première entraide vous attend',
                'subject_en' => '{{ recipient_first_name }}, your first help exchange is waiting',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres s’entraident : certains demandent un coup de main, d’autres proposent ce qu’ils savent faire. Vous pouvez faire l’un ou l’autre, ou les deux.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Demander de l’aide</a>&nbsp; <a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Proposer mon aide</a></p>
{demande_aide;3;Ils ont besoin d’aide}
{proposition_aide;3;Ils proposent leur aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, members help each other: some ask for a hand, others offer what they know how to do. You can do either, or both.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ask for help</a>&nbsp; <a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Offer my help</a></p>
{demande_aide;3;They need help}
{proposition_aide;3;They offer their help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
                'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url', 'service_create_url'],
            ],
            'relance_rejoindre_boucle' => [
                'name_fr' => 'Relance — rejoindre une Boucle',
                'name_en' => 'Reminder — join a Loop',
                'subject_fr' => '{{ recipient_first_name }}, une Boucle pour vous ?',
                'subject_en' => '{{ recipient_first_name }}, a Loop for you?',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Une Boucle, c’est un petit groupe de membres de <strong>{{ organization_name }}</strong> réunis autour d’un sujet commun : on y échange, on s’y retrouve, et on s’y entraide plus facilement.</p>
{boucles_ouvertes;3;Des Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>A Loop is a small group of <strong>{{ organization_name }}</strong> members gathered around a shared topic: people talk, meet, and help each other more easily.</p>
{boucles_ouvertes;3;Loops you can join}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
                'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'loops_url'],
            ],
            'relance_se_presenter' => [
                'name_fr' => 'Relance — se présenter',
                'name_en' => 'Reminder — introduce yourself',
                'subject_fr' => '{{ recipient_first_name }}, présentez-vous en quelques lignes',
                'subject_en' => '{{ recipient_first_name }}, introduce yourself in a few lines',
                'content_html_fr' => '<p>Bonjour {{ recipient_first_name }},</p>
<p>Les membres de <strong>{{ organization_name }}</strong> aiment savoir à qui ils parlent. Quelques lignes sur vous, ce que vous faites et ce que vous aimez partager suffisent : on vous trouvera plus facilement, et on osera vous écrire.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire ma présentation</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>',
                'content_html_en' => '<p>Hello {{ recipient_first_name }},</p>
<p>Members of <strong>{{ organization_name }}</strong> like to know who they are talking to. A few lines about you, what you do and what you like to share are enough: people will find you more easily, and feel free to write to you.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Write my introduction</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>',
                'variables' => ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'profile_edit_url'],
            ],
        ];
    }
};
