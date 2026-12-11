<?php

use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1950 correctif 10 (demande Cyril, 11/12) — le gabarit GLOBAL « Tu as été mentionné
 * dans un article » (FR et EN), administrable comme les autres gabarits
 * système. Le texte est celui de `SystemEmailTemplateSeeder::definitions()` :
 * une seule source. Idempotente ; `down()` ne retire que des lignes intactes.
 */
return new class extends Migration
{
    private const SLUG = 'blog_post_mention_created';

    public function up(): void
    {
        $m = SystemEmailTemplateSeeder::definitions()[self::SLUG];

        foreach (['fr', 'en'] as $locale) {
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

    public function down(): void
    {
        $m = SystemEmailTemplateSeeder::definitions()[self::SLUG];

        foreach (['fr', 'en'] as $locale) {
            DB::table('system_email_templates')
                ->where('slug', self::SLUG)
                ->where('locale', $locale)
                ->whereNull('organization_id')
                ->where('subject', $m['subject_'.$locale])
                ->where('content_html', $m['content_html_'.$locale])
                ->delete();
        }
    }
};
