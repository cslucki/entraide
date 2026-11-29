<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1913 C2 (demande Cyril, 28/11) — UN email quand le SuperAdmin accepte
 * en une fois plusieurs demandes d'adhesion d'une meme personne. Gabarit
 * GLOBAL FR/EN, administrable dans `/admin/system-email-templates`.
 *
 * Idempotent : une ligne deja posee (rejeu, reecriture du SuperAdmin) n'est
 * jamais ecrasee. `down()` ne supprime que les lignes restees au defaut
 * (doctrine TASK-1711). Pas d'`id` explicite : BIGINT auto-incremente.
 */
return new class extends Migration
{
    private const SLUG = 'loop_join_requests_accepted_grouped';

    /** @return array<string, array{name: string, subject: string, html: string}> */
    private function gabarits(): array
    {
        return [
            'fr' => [
                'name' => 'Demandes d\'adhésion acceptées (groupées)',
                'subject' => 'Vos demandes pour rejoindre {{ loops_count }} Boucles de {{ organization_name }} ont été acceptées',
                'html' => '<p>Bonjour {{ recipient_name }},</p><p>Vos demandes pour rejoindre les Boucles <strong>{{ loop_names }}</strong> au sein de {{ organization_name }} ont été acceptées. Vous en êtes désormais membre.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">Voir mes Boucles</a></p><p>À bientôt,<br>{{ app_name }}</p>',
            ],
            'en' => [
                'name' => 'Join requests accepted (grouped)',
                'subject' => 'Your requests to join {{ loops_count }} Loops in {{ organization_name }} have been accepted',
                'html' => '<p>Hello {{ recipient_name }},</p><p>Your requests to join the <strong>{{ loop_names }}</strong> Loops in {{ organization_name }} have been accepted. You are now a member.</p><p><a href="{{ loops_url }}" style="display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;">See my Loops</a></p><p>See you soon,<br>{{ app_name }}</p>',
            ],
        ];
    }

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
                'variables' => json_encode(['recipient_name', 'recipient_email', 'sender_name', 'organization_name', 'loop_names', 'loops_count', 'loops_url', 'app_name']),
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
};
