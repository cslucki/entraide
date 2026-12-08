<?php

use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1939 point 3 (demande Cyril, 08/12) — le modele systeme GLOBAL FR/EN
 * `google_play_info`, 2e modele de newsletter : inviter les utilisateurs
 * Android a tester la beta de l'application sur Google Play. Texte : celui de
 * `SystemEmailTemplateSeeder` (une seule source).
 *
 * Insertion idempotente : rien si la ligne globale existe deja. Le `down()` ne
 * retire qu'une ligne restee identique au texte d'origine : un texte modifie
 * dans « Templates systeme » n'est jamais perdu.
 */
return new class extends Migration
{
    private const SLUG = 'google_play_info';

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
