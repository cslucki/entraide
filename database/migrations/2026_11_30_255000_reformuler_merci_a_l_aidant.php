<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1922 étape 3, arbitrage de Cyril (30/11) — le merci à l'aidant ne dit
 * plus deux fois « coup de main ».
 *
 * À 0 point, le texte disait « C'était un coup de main offert. Merci pour ce
 * coup de main : … ». La 2e phrase devient « Merci pour votre aide : … »
 * (EN : « Thank you for your help: … »), valable avec ou sans points.
 *
 * Le gabarit `entraide_completed_thanks` est né dans cette même TASK
 * (`2026_11_30_250000`), dont le texte figé porte déjà la nouvelle phrase :
 * cette reprise ne sert qu'à une base qui aurait reçu la première version
 * (le jumeau local). Ailleurs, elle ne trouve rien et ne fait rien.
 *
 * Égalité stricte, sans table de sauvegarde : le texte d'avant est figé
 * ci-dessous et seule une ligne qui le porte EXACTEMENT est touchée (objet et
 * corps) ; les variables ne changent pas. `down()` ne rétablit que les lignes
 * qui portent encore exactement le texte posé ici.
 */
return new class extends Migration
{
    private const SLUG = 'entraide_completed_thanks';

    public function up(): void
    {
        foreach (self::reprises() as $r) {
            $this->remplacer($r['locale'], $r['subject'], $r['avant_content'], $r['apres_content']);
        }
    }

    public function down(): void
    {
        foreach (self::reprises() as $r) {
            $this->remplacer($r['locale'], $r['subject'], $r['apres_content'], $r['avant_content']);
        }
    }

    private function remplacer(string $locale, string $objet, string $de, string $vers): void
    {
        $lignes = DB::table('system_email_templates')
            ->where('slug', self::SLUG)
            ->where('locale', $locale)
            ->get(['id', 'subject', 'content_html']);

        foreach ($lignes as $ligne) {
            if (self::normaliser($ligne->subject) === self::normaliser($objet)
                && self::normaliser($ligne->content_html) === self::normaliser($de)) {
                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'content_html' => $vers,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private static function normaliser(?string $valeur): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $valeur);
    }

    /**
     * @return list<array{locale: string, subject: string, avant_content: string, apres_content: string}>
     */
    public static function reprises(): array
    {
        return [
            [
                'locale' => 'fr',
                'subject' => 'Merci pour votre aide à {{ sender_short_name }}',
                'avant_content' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide « {{ title }} » est terminée. {{ points_received_sentence }}</p><p>Merci pour ce coup de main : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
                'apres_content' => '<p>Bonjour {{ recipient_first_name }},</p><p>{{ sender_short_name }} a indiqué que votre entraide « {{ title }} » est terminée. {{ points_received_sentence }}</p><p>Merci pour votre aide : c’est ce qui fait vivre {{ organization_name }}.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir la conversation</a></p>',
            ],
            [
                'locale' => 'en',
                'subject' => 'Thank you for helping {{ sender_short_name }}',
                'avant_content' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} marked your help with “{{ title }}” as complete. {{ points_received_sentence }}</p><p>Thank you for lending a hand: this is what keeps {{ organization_name }} alive.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
                'apres_content' => '<p>Hello {{ recipient_first_name }},</p><p>{{ sender_short_name }} marked your help with “{{ title }}” as complete. {{ points_received_sentence }}</p><p>Thank you for your help: this is what keeps {{ organization_name }} alive.</p><p><a href="{{ url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">View the conversation</a></p>',
            ],
        ];
    }
};
