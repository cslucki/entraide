<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1925 C1 (demande Cyril, 01/12) — les textes des relances revus :
 * « Préciser ce que vous souhaitez recevoir du collectif », « Préciser vos
 * propositions d’intervention », les categories de competences, et la totalite
 * des Boucles ou le membre ne figure pas. Memes textes que
 * `SystemEmailTemplateSeeder`.
 *
 * Reprise A EGALITE STRICTE : une ligne globale n'est mise a jour que si son
 * objet ET son contenu sont encore ceux de `2026_12_01_130000`. Un texte deja
 * modifie dans « Templates systeme » n'est jamais ecrase. Le `down()` fait
 * l'inverse, aux memes conditions.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->reprendre(0, 1);
    }

    public function down(): void
    {
        $this->reprendre(1, 0);
    }

    private function reprendre(int $de, int $vers): void
    {
        foreach ($this->textes() as $slug => $textes) {
            foreach (['fr', 'en'] as $locale) {
                $t = $textes[$locale];

                DB::table('system_email_templates')
                    ->where('slug', $slug)
                    ->where('locale', $locale)
                    ->whereNull('organization_id')
                    ->where('subject', $t['subject'][$de])
                    ->where('content_html', $t['content_html'][$de])
                    ->update([
                        'name' => $t['name'][$vers],
                        'subject' => $t['subject'][$vers],
                        'content_html' => $t['content_html'][$vers],
                        'variables' => json_encode($textes['variables'][$vers]),
                        'updated_at' => now(),
                    ]);
            }
        }
    }

    /** Pour chaque champ : [texte de 2026_12_01_130000, texte revu]. */
    private function textes(): array
    {
        return [
            'relance_demande_aide' => [
                'fr' => [
                    'name' => ['Relance — faire une première demande d’aide', 'Relance — préciser ce que l’on souhaite recevoir du collectif'],
                    'subject' => ['{{ recipient_first_name }}, un coup de main vous serait utile ?', '{{ recipient_first_name }}, que souhaitez-vous recevoir du collectif ?'],
                    'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, demander de l’aide est la façon la plus simple de commencer. Quelques lignes suffisent, et les membres qui peuvent vous aider vous répondent.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Faire ma demande d’aide</a></p>
{proposition_aide;3;Ils proposent déjà leur aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chaque membre peut préciser ce qu’il souhaite recevoir du collectif : un conseil, un regard extérieur, un savoir-faire à découvrir. Le dire permet aux bonnes personnes de vous trouver.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que vous souhaitez recevoir du collectif</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
                ],
                'en' => [
                    'name' => ['Reminder — make a first help request', 'Reminder — say what you would like to receive from the community'],
                    'subject' => ['{{ recipient_first_name }}, could you use a hand?', '{{ recipient_first_name }}, what would you like to receive from the community?'],
                    'content_html' => ['<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, asking for help is the easiest way to get started. A few lines are enough, and the members who can help will answer you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ask for help</a></p>
{proposition_aide;3;They already offer their help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>', '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, every member can say what they would like to receive from the community: advice, a fresh look, a skill to discover. Saying it lets the right people find you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Say what you would like to receive from the community</a></p>
{categories;The community’s skills}
{demande_aide;3;What other members would like to receive}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>'],
                ],
                'variables' => [['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url'], ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url']],
            ],
            'relance_proposition_aide' => [
                'fr' => [
                    'name' => ['Relance — proposer son aide', 'Relance — préciser ses propositions d’intervention'],
                    'subject' => ['{{ recipient_first_name }}, et si vous proposiez votre aide ?', '{{ recipient_first_name }}, précisez vos propositions d’intervention'],
                    'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Vous savez faire quelque chose qui pourrait servir à un autre membre de <strong>{{ organization_name }}</strong> ? Un savoir-faire, un conseil, un peu de temps : proposez-le, quelqu’un en a peut-être besoin aujourd’hui.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Proposer mon aide</a></p>
{demande_aide;3;Ils ont besoin d’aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chacun a des compétences utiles aux autres. Précisez sur quoi vous pouvez intervenir : les membres sauront vers qui se tourner.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser vos propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
                ],
                'en' => [
                    'name' => ['Reminder — offer your help', 'Reminder — describe how you can contribute'],
                    'subject' => ['{{ recipient_first_name }}, what if you offered your help?', '{{ recipient_first_name }}, describe how you can contribute'],
                    'content_html' => ['<p>Hello {{ recipient_first_name }},</p>
<p>Can you do something that could help another member of <strong>{{ organization_name }}</strong>? A skill, some advice, a little time: offer it, someone may need it today.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Offer my help</a></p>
{demande_aide;3;They need help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>', '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, everyone has skills that are useful to others. Describe where you can contribute: members will know who to turn to.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Describe how you can contribute</a></p>
{categories;The community’s skills}
{proposition_aide;3;What other members offer}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>'],
                ],
                'variables' => [['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'service_create_url'], ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'service_create_url']],
            ],
            'relance_premiere_entraide' => [
                'fr' => [
                    'name' => ['Relance — première entraide (ni demande ni proposition)', 'Relance — première entraide (ni demande ni proposition)'],
                    'subject' => ['{{ recipient_first_name }}, votre première entraide vous attend', '{{ recipient_first_name }}, votre place dans le collectif vous attend'],
                    'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres s’entraident : certains demandent un coup de main, d’autres proposent ce qu’ils savent faire. Vous pouvez faire l’un ou l’autre, ou les deux.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Demander de l’aide</a>&nbsp; <a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Proposer mon aide</a></p>
{demande_aide;3;Ils ont besoin d’aide}
{proposition_aide;3;Ils proposent leur aide}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres partagent leurs compétences. Dites ce que vous souhaitez recevoir du collectif, et sur quoi vous pouvez intervenir : les bonnes personnes vous trouveront.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que vous souhaitez recevoir du collectif</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser vos propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
                ],
                'en' => [
                    'name' => ['Reminder — first help exchange (no request, no offer)', 'Reminder — first help exchange (no request, no offer)'],
                    'subject' => ['{{ recipient_first_name }}, your first help exchange is waiting', '{{ recipient_first_name }}, your place in the community is waiting'],
                    'content_html' => ['<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, members help each other: some ask for a hand, others offer what they know how to do. You can do either, or both.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Ask for help</a>&nbsp; <a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Offer my help</a></p>
{demande_aide;3;They need help}
{proposition_aide;3;They offer their help}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>', '<p>Hello {{ recipient_first_name }},</p>
<p>At <strong>{{ organization_name }}</strong>, members share their skills. Say what you would like to receive from the community, and where you can contribute: the right people will find you.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Say what you would like to receive from the community</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Describe how you can contribute</a></p>
{categories;The community’s skills}
{demande_aide;3;What other members would like to receive}
{proposition_aide;3;What other members offer}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>'],
                ],
                'variables' => [['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url', 'service_create_url'], ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'request_create_url', 'service_create_url']],
            ],
            'relance_rejoindre_boucle' => [
                'fr' => [
                    'name' => ['Relance — rejoindre une Boucle', 'Relance — rejoindre une Boucle'],
                    'subject' => ['{{ recipient_first_name }}, une Boucle pour vous ?', '{{ recipient_first_name }}, rejoignez les Boucles qui vous intéressent'],
                    'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Une Boucle, c’est un petit groupe de membres de <strong>{{ organization_name }}</strong> réunis autour d’un sujet commun : on y échange, on s’y retrouve, et on s’y entraide plus facilement.</p>
{boucles_ouvertes;3;Des Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p><strong>Rejoignez les Boucles selon vos préférences thématiques.</strong> Chaque Boucle réunit des membres de {{ organization_name }} autour d’un sujet : choisissez celles qui vous parlent.</p>
{boucles_a_rejoindre;Les Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
                ],
                'en' => [
                    'name' => ['Reminder — join a Loop', 'Reminder — join a Loop'],
                    'subject' => ['{{ recipient_first_name }}, a Loop for you?', '{{ recipient_first_name }}, join the Loops that interest you'],
                    'content_html' => ['<p>Hello {{ recipient_first_name }},</p>
<p>A Loop is a small group of <strong>{{ organization_name }}</strong> members gathered around a shared topic: people talk, meet, and help each other more easily.</p>
{boucles_ouvertes;3;Loops you can join}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>', '<p>Hello {{ recipient_first_name }},</p>
<p><strong>Join Loops based on your thematic interests.</strong> Each Loop brings {{ organization_name }} members together around a topic: pick the ones that speak to you.</p>
{boucles_a_rejoindre;Loops you can join}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this message because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Stop receiving reminders</a></p>'],
                ],
                'variables' => [['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'loops_url'], ['recipient_first_name', 'recipient_name', 'organization_name', 'unsubscribe_url', 'loops_url']],
            ],
        ];
    }
};
