<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1925 C3 (Cyril, 01/12) — « on tutoie, pas vouvoiement, car c'est une
 * plateforme d'entraide entre gens de confiance ». Les 5 relances, en
 * francais seulement : objet, texte, boutons et pied de page au tutoiement.
 * Memes textes que `SystemEmailTemplateSeeder`.
 *
 * Reprise A EGALITE STRICTE : une ligne globale francaise n'est mise a jour
 * que si son objet ET son contenu sont encore ceux de `2026_12_01_140000`
 * (ou de `130000` pour `relance_se_presenter`, que 140000 n'a pas touchee).
 * Un texte deja modifie dans « Templates systeme » n'est jamais ecrase. Le
 * `down()` fait l'inverse, aux memes conditions.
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
        foreach ($this->textes() as $slug => $t) {
            DB::table('system_email_templates')
                ->where('slug', $slug)
                ->where('locale', 'fr')
                ->whereNull('organization_id')
                ->where('subject', $t['subject'][$de])
                ->where('content_html', $t['content_html'][$de])
                ->update([
                    'subject' => $t['subject'][$vers],
                    'content_html' => $t['content_html'][$vers],
                    'updated_at' => now(),
                ]);
        }
    }

    /** Pour chaque champ : [texte vouvoye, texte tutoye]. */
    private function textes(): array
    {
        return [
            'relance_demande_aide' => [
                'subject' => ['{{ recipient_first_name }}, que souhaitez-vous recevoir du collectif ?', '{{ recipient_first_name }}, que souhaites-tu recevoir du collectif ?'],
                'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chaque membre peut préciser ce qu’il souhaite recevoir du collectif : un conseil, un regard extérieur, un savoir-faire à découvrir. Le dire permet aux bonnes personnes de vous trouver.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que vous souhaitez recevoir du collectif</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chaque membre peut préciser ce qu’il souhaite recevoir du collectif : un conseil, un regard extérieur, un savoir-faire à découvrir. Le dire permet aux bonnes personnes de te trouver.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que tu souhaites recevoir du collectif</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
            ],
            'relance_proposition_aide' => [
                'subject' => ['{{ recipient_first_name }}, précisez vos propositions d’intervention', '{{ recipient_first_name }}, précise tes propositions d’intervention'],
                'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chacun a des compétences utiles aux autres. Précisez sur quoi vous pouvez intervenir : les membres sauront vers qui se tourner.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser vos propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, chacun a des compétences utiles aux autres. Précise sur quoi tu peux intervenir : les membres sauront vers qui se tourner.</p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser tes propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
            ],
            'relance_premiere_entraide' => [
                'subject' => ['{{ recipient_first_name }}, votre place dans le collectif vous attend', '{{ recipient_first_name }}, ta place dans le collectif t’attend'],
                'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres partagent leurs compétences. Dites ce que vous souhaitez recevoir du collectif, et sur quoi vous pouvez intervenir : les bonnes personnes vous trouveront.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que vous souhaitez recevoir du collectif</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser vos propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Chez <strong>{{ organization_name }}</strong>, les membres partagent leurs compétences. Dis ce que tu souhaites recevoir du collectif, et sur quoi tu peux intervenir : les bonnes personnes te trouveront.</p>
<p><a href="{{ request_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser ce que tu souhaites recevoir du collectif</a></p>
<p><a href="{{ service_create_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Préciser tes propositions d’intervention</a></p>
{categories;Les compétences du collectif}
{demande_aide;3;Ce que d’autres membres souhaitent recevoir}
{proposition_aide;3;Ce que d’autres membres proposent}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
            ],
            'relance_rejoindre_boucle' => [
                'subject' => ['{{ recipient_first_name }}, rejoignez les Boucles qui vous intéressent', '{{ recipient_first_name }}, rejoins les Boucles qui t’intéressent'],
                'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p><strong>Rejoignez les Boucles selon vos préférences thématiques.</strong> Chaque Boucle réunit des membres de {{ organization_name }} autour d’un sujet : choisissez celles qui vous parlent.</p>
{boucles_a_rejoindre;Les Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p><strong>Rejoins les Boucles selon tes préférences thématiques.</strong> Chaque Boucle réunit des membres de {{ organization_name }} autour d’un sujet : choisis celles qui te parlent.</p>
{boucles_a_rejoindre;Les Boucles à rejoindre}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
            ],
            'relance_se_presenter' => [
                'subject' => ['{{ recipient_first_name }}, présentez-vous en quelques lignes', '{{ recipient_first_name }}, présente-toi en quelques lignes'],
                'content_html' => ['<p>Bonjour {{ recipient_first_name }},</p>
<p>Les membres de <strong>{{ organization_name }}</strong> aiment savoir à qui ils parlent. Quelques lignes sur vous, ce que vous faites et ce que vous aimez partager suffisent : on vous trouvera plus facilement, et on osera vous écrire.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire ma présentation</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Vous recevez ce message parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>', '<p>Bonjour {{ recipient_first_name }},</p>
<p>Les membres de <strong>{{ organization_name }}</strong> aiment savoir à qui ils parlent. Quelques lignes sur toi, ce que tu fais et ce que tu aimes partager suffisent : on te trouvera plus facilement, et on osera t’écrire.</p>
<p><a href="{{ profile_edit_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Écrire ma présentation</a></p>
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">Tu reçois ce message parce que tu es membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Ne plus recevoir de relances</a></p>'],
            ],
        ];
    }
};
