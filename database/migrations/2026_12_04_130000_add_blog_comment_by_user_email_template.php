<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1934 correctif 4.c (demande Cyril, 04/12) — le gabarit global
 * `blog_comment_by_user` (FR et EN), administrable dans
 * `/admin/system-email-templates` : l'email de la personne dont le commentaire
 * d'une proposition ou d'une demande d'aide a reçu une réponse.
 *
 * Meme texte que `SystemEmailTemplateSeeder` et `lang/*\/gabarits_email.php`.
 * Additive : n'ecrase jamais un gabarit deja present (une personne a pu le
 * modifier) ; `down()` ne retire que la ligne encore identique a l'origine.
 */
return new class extends Migration
{
    private const SLUG = 'blog_comment_by_user';

    public function up(): void
    {
        foreach ($this->gabarits() as $locale => $g) {
            $existe = DB::table('system_email_templates')
                ->where('slug', self::SLUG)
                ->where('locale', $locale)
                ->whereNull('organization_id')
                ->exists();

            if ($existe) {
                continue;
            }

            DB::table('system_email_templates')->insert([
                'slug' => self::SLUG,
                'locale' => $locale,
                'organization_id' => null,
                'name' => $g['name'],
                'subject' => $g['subject'],
                'content_html' => $g['html'],
                'variables' => json_encode([
                    'recipient_name', 'recipient_email', 'author_name', 'organization_name',
                    'listing_type', 'listing_title', 'comment_url', 'comment_excerpt',
                    'preferences_url', 'app_name', 'recipient_first_name', 'author_first_name', 'author_short_name',
                ]),
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach ($this->gabarits() as $locale => $g) {
            DB::table('system_email_templates')
                ->where('slug', self::SLUG)
                ->where('locale', $locale)
                ->whereNull('organization_id')
                ->where('subject', $g['subject'])
                ->where('content_html', $g['html'])
                ->delete();
        }
    }

    /** @return array<string, array{name: string, subject: string, html: string}> */
    private function gabarits(): array
    {
        $fr = trans('gabarits_email.'.self::SLUG, [], 'fr');
        $en = trans('gabarits_email.'.self::SLUG, [], 'en');

        return [
            'fr' => ['name' => 'Réponse à votre commentaire', 'subject' => $fr['subject'], 'html' => $fr['body']],
            'en' => ['name' => 'Reply to your comment', 'subject' => $en['subject'], 'html' => $en['body']],
        ];
    }
};
