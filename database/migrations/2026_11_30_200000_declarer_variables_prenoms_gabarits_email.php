<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1922 étape 1 — DÉCLARER les variables de prénom que les envois
 * fournissent désormais, sans toucher à aucun texte.
 *
 * La colonne `variables` d'un gabarit est ce que l'éditeur de
 * `/admin/system-email-templates` affiche (« Variables disponibles ») et ce que
 * l'aperçu interpole. Une variable fournie par le code mais non déclarée reste
 * invisible pour qui écrit le gabarit, et l'aperçu l'afficherait brute.
 *
 * - On AJOUTE des noms à la liste, on n'en retire aucun : le sujet et le corps
 *   ne changent pas ; un gabarit personnalisé par une organisation reçoit les
 *   mêmes noms, puisque l'envoi les lui fournit aussi.
 * - La liste par gabarit est FIGÉE ici, recopiée de ce que chaque envoi passe
 *   au 30/11 (une migration ne lit pas le code de l'application, qui bougera).
 * - Réversible : la liste d'avant est sauvegardée, ligne par ligne, et
 *   `down()` la remet telle quelle (même principe qu'en 1.894).
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_email_templates_variables_avant_1922';

    /** @var array<string, list<string>> */
    public const AJOUTS = [
        'new_message' => ['recipient_first_name', 'sender_short_name'],
        'private_message_received' => ['recipient_first_name', 'sender_short_name'],
        'transaction_proposal_created' => ['recipient_first_name', 'sender_first_name', 'sender_short_name'],
        'transaction_status_changed' => ['recipient_first_name'],
        'entraide_evaluation_invite' => ['recipient_first_name', 'aidant_short_name'],
        'entraide_review_received' => ['recipient_first_name', 'aide_short_name'],
        'entraide_comment_created' => ['recipient_first_name', 'author_first_name', 'author_short_name'],
        'loop_help_request_created' => ['recipient_first_name', 'requester_first_name', 'requester_short_name'],
        'loop_join_request_created' => ['recipient_first_name', 'requester_first_name', 'requester_short_name'],
        'loop_member_added' => ['recipient_first_name', 'sender_first_name', 'sender_short_name'],
        'loop_join_request_accepted' => ['recipient_first_name', 'sender_first_name', 'sender_short_name'],
        'loop_join_requests_accepted_grouped' => ['recipient_first_name', 'sender_first_name', 'sender_short_name'],
        'loop_mention_created' => ['recipient_first_name', 'author_first_name', 'author_short_name'],
        'loop_mention_all_created' => ['recipient_first_name', 'author_first_name', 'author_short_name'],
        'loop_event_created' => ['recipient_first_name', 'author_first_name', 'author_short_name'],
        'feed_post_comment_created' => ['recipient_first_name', 'author_short_name'],
        'feed_post_mention_created' => ['recipient_first_name', 'author_short_name'],
        'blog_comment_created' => ['recipient_first_name', 'author_first_name', 'author_short_name'],
        'blog_todo_assigned' => ['recipient_first_name', 'author_short_name'],
        'blog_co_author_added' => ['recipient_first_name', 'author_short_name'],
        'affectation-points-suite-inscription' => ['recipient_first_name', 'welcome_points'],
        'confirmation-email-suite-inscription' => ['recipient_first_name'],
        'liaison-comptes-confirmation' => ['recipient_first_name'],
        'liaison-comptes-creee' => ['recipient_first_name'],
        'organization_invitation' => ['recipient_first_name'],
        'weekly_help_digest' => ['recipient_first_name'],
        'ai_budget_exceeded' => ['recipient_first_name'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->longText('variables')->nullable();
                $table->timestamp('saved_at');
            });
        }

        $lignes = DB::table('system_email_templates')
            ->whereIn('slug', array_keys(self::AJOUTS))
            ->get(['id', 'slug', 'variables']);

        foreach ($lignes as $ligne) {
            $avant = json_decode((string) $ligne->variables, true);
            $avant = is_array($avant) ? array_values($avant) : [];
            $apres = array_values(array_unique(array_merge($avant, self::AJOUTS[$ligne->slug])));

            if ($apres === $avant) {
                continue;
            }

            DB::table(self::SAUVEGARDE)->insertOrIgnore([
                'template_id' => (string) $ligne->id,
                'variables' => $ligne->variables,
                'saved_at' => now(),
            ]);

            DB::table('system_email_templates')->where('id', $ligne->id)
                ->update(['variables' => json_encode($apres)]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            return;
        }

        foreach (DB::table(self::SAUVEGARDE)->get() as $sauvegarde) {
            DB::table('system_email_templates')->where('id', $sauvegarde->template_id)
                ->update(['variables' => $sauvegarde->variables]);
        }

        Schema::drop(self::SAUVEGARDE);
    }
};
