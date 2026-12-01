<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1923 C8 (demande Cyril, 01/12) — les cinq sections de la newsletter
 * se comportent de meme, et chacune finit par son lien « Voir … ».
 *
 * Dans le gabarit `weekly_help_digest` (FR/EN) :
 *  - chaque bloc porte son titre dans son code : `{demande_aide;3;Ils ont
 *    besoin d’aide}`. Le titre se modifie ici, dans « Templates systeme », et
 *    disparait avec la section (a 0 ou sans rien a montrer) ;
 *  - les deux titres `<h2>` ecrits dans le texte (demandes, propositions)
 *    sont retires : ils restaient affiches a 0, suivis du code brut ;
 *  - le bouton « Voir toutes les demandes et propositions » est retire :
 *    chaque section porte desormais son propre lien (voir `HelpDigestBlocks`) ;
 *  - une section par ligne, pour que le texte se lise et se modifie dans
 *    l'editeur (sans effet sur le rendu de l'email).
 *
 * ## Reprise « par egalite stricte », avec sauvegarde (methode de T1922)
 *
 * - Une ligne n'est modifiee que si son corps est EXACTEMENT le texte pose
 *   par C3 (`2026_12_01_090100`), fige ci-dessous. Un gabarit modifie dans
 *   l'administration n'est jamais ecrase.
 * - Le corps d'avant est copie dans SA PROPRE table
 *   `system_email_templates_textes_avant_1923_sections` : celle de C3 a pour
 *   cle l'identifiant de la ligne, et ces lignes y sont deja.
 * - `down()` ne restaure une ligne que si elle porte encore le texte pose ici.
 *
 * Le catalogue `SystemEmailTemplateSeeder` porte le MEME texte.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_textes_avant_1923_sections';

    private const SLUG = 'weekly_help_digest';

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->longText('content_html');
                $table->timestamp('saved_at');
            });
        }

        foreach (self::reprises() as $locale => $reprise) {
            $lignes = DB::table('system_email_templates')
                ->where('slug', self::SLUG)
                ->where('locale', $locale)
                ->get(['id', 'content_html']);

            foreach ($lignes as $ligne) {
                if (self::normaliser($ligne->content_html) !== self::normaliser($reprise['avant'])) {
                    continue;
                }

                DB::table(self::SAUVEGARDE)->insertOrIgnore([
                    'template_id' => (string) $ligne->id,
                    'content_html' => $ligne->content_html,
                    'saved_at' => now(),
                ]);

                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'content_html' => $reprise['apres'],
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

        $reprises = self::reprises();

        foreach (DB::table(self::SAUVEGARDE)->get() as $sauvegarde) {
            $ligne = DB::table('system_email_templates')->where('id', $sauvegarde->template_id)
                ->first(['id', 'slug', 'locale', 'content_html']);
            $reprise = $ligne !== null && $ligne->slug === self::SLUG ? ($reprises[$ligne->locale] ?? null) : null;

            if ($reprise !== null && self::normaliser($ligne->content_html) === self::normaliser($reprise['apres'])) {
                DB::table('system_email_templates')->where('id', $ligne->id)->update([
                    'content_html' => $sauvegarde->content_html,
                    'updated_at' => now(),
                ]);
            }

            DB::table(self::SAUVEGARDE)->where('template_id', $sauvegarde->template_id)->delete();
        }

        Schema::drop(self::SAUVEGARDE);
    }

    private static function normaliser(?string $valeur): string
    {
        return str_replace(["\r\n", "\r"], "\n", (string) $valeur);
    }

    /**
     * Le texte de C3 (`avant`) et celui-ci (`apres`), par langue.
     *
     * @return array<string, array{avant: string, apres: string}>
     */
    public static function reprises(): array
    {
        return [
            'fr' => [
                'avant' => <<<'TXT'
<p>Bonjour {{ recipient_first_name }},</p><p>Voici les dernières demandes et propositions d’aide de <strong>{{ organization_name }}</strong>. Un coup de main, même petit, fait souvent la différence.</p>{evenements;3}{nouveaux_arrivants;6}<h2 style="font-size:18px;margin:24px 0 8px">Ils ont besoin d’aide</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">Ils proposent leur aide</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir toutes les demandes et propositions</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">Vous recevez cette lettre parce que vous êtes membre de {{ organization_name }}. <a href="{{ unsubscribe_url }}">Se désinscrire de la newsletter</a></p>
TXT,
                'apres' => <<<'TXT'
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
            ],
            'en' => [
                'avant' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p><p>Here are the latest help requests and offers from <strong>{{ organization_name }}</strong>. A helping hand, however small, often makes the difference.</p>{evenements;3}{nouveaux_arrivants;6}<h2 style="font-size:18px;margin:24px 0 8px">They need help</h2>{demande_aide;3}<h2 style="font-size:18px;margin:24px 0 8px">They offer their help</h2>{proposition_aide;3}{billets_blog;3}<p><a href="{{ explorer_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See all requests and offers</a></p><hr style="margin:24px 0;border:0;border-top:1px solid #eee"><p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>
TXT,
                'apres' => <<<'TXT'
<p>Hello {{ recipient_first_name }},</p>
<p>Here are the latest help requests and offers from <strong>{{ organization_name }}</strong>. A helping hand, however small, often makes the difference.</p>
{evenements;3;Agenda}
{nouveaux_arrivants;6;They just joined us}
{demande_aide;3;They need help}
{proposition_aide;3;They offer their help}
{billets_blog;3;On the blog}
<hr style="margin:24px 0;border:0;border-top:1px solid #eee">
<p style="font-size:12px;color:#777">You receive this letter because you are a member of {{ organization_name }}. <a href="{{ unsubscribe_url }}">Unsubscribe from the newsletter</a></p>
TXT,
            ],
        ];
    }
};
