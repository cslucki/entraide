<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1931 — les notifications Push de BouclePro tutoient (FR seulement).
 *
 * Suite de TASK-1930 (emails et écrans). Le fichier de langue
 * `lang/fr/notifications.php` (repli) change dans le même commit ; la base,
 * elle, est reprise ici, avec la même méthode que T1922 et T1930 :
 *
 * - une ligne GLOBALE n'est remplacée que si son titre ET son corps sont
 *   EXACTEMENT le texte d'avant (celui posé par TASK-1921 au 30/11, mesuré
 *   identique en PROD au 02/12). Un modèle modifié dans l'administration, ou
 *   propre à une Organization, n'est jamais écrasé ;
 * - le texte d'avant est copié dans `system_notification_templates_textes_avant_1931` ;
 * - `down()` ne restaure une ligne que si elle porte encore le texte posé ici.
 *
 * Aucune variable n'est ajoutée ni retirée. L'anglais ne change pas.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931';

    public function up(): void
    {
        if (! Schema::hasTable(self::SAUVEGARDE)) {
            Schema::create(self::SAUVEGARDE, function (Blueprint $table) {
                $table->string('template_id')->primary();
                $table->string('title', 160);
                $table->string('body', 255);
                $table->timestamp('saved_at');
            });
        }

        foreach (self::reprises() as $reprise) {
            $lignes = DB::table('system_notification_templates')
                ->whereNull('organization_id')
                ->where('slug', $reprise['slug'])
                ->where('locale', $reprise['locale'])
                ->get(['id', 'title', 'body']);

            foreach ($lignes as $ligne) {
                if ($ligne->title !== $reprise['avant_title'] || $ligne->body !== $reprise['avant_body']) {
                    continue;
                }

                DB::table(self::SAUVEGARDE)->insertOrIgnore([
                    'template_id' => (string) $ligne->id,
                    'title' => $ligne->title,
                    'body' => $ligne->body,
                    'saved_at' => now(),
                ]);

                DB::table('system_notification_templates')->where('id', $ligne->id)->update([
                    'title' => $reprise['apres_title'],
                    'body' => $reprise['apres_body'],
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

        foreach (DB::table(self::SAUVEGARDE)->get() as $sauvegarde) {
            foreach (self::reprises() as $reprise) {
                $ligne = DB::table('system_notification_templates')->where('id', $sauvegarde->template_id)->first(['id', 'slug', 'title', 'body']);

                if ($ligne === null || $ligne->slug !== $reprise['slug']) {
                    continue;
                }

                if ($ligne->title === $reprise['apres_title'] && $ligne->body === $reprise['apres_body']) {
                    DB::table('system_notification_templates')->where('id', $ligne->id)->update([
                        'title' => $sauvegarde->title,
                        'body' => $sauvegarde->body,
                        'updated_at' => now(),
                    ]);
                }
            }

            DB::table(self::SAUVEGARDE)->where('template_id', $sauvegarde->template_id)->delete();
        }

        if (DB::table(self::SAUVEGARDE)->doesntExist()) {
            Schema::dropIfExists(self::SAUVEGARDE);
        }
    }

    /**
     * @return list<array{slug: string, locale: string, avant_title: string, avant_body: string, apres_title: string, apres_body: string}>
     */
    public static function reprises(): array
    {
        return [
            [
                'slug' => 'loop.mention.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Vous a mentionné',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'T’a mentionné',
            ],
            [
                'slug' => 'loop.invitation',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} vous invite dans « {{ boucle }} »',
                'avant_body' => 'Touchez pour répondre.',
                'apres_title' => '{{ prenom }} t’invite dans « {{ boucle }} »',
                'apres_body' => 'Touche pour répondre.',
            ],
            [
                'slug' => 'loop.member_added',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} vous a ajouté à « {{ boucle }} »',
                'avant_body' => 'Vous pouvez maintenant y participer.',
                'apres_title' => '{{ prenom }} t’a ajouté à « {{ boucle }} »',
                'apres_body' => 'Tu peux maintenant y participer.',
            ],
            [
                'slug' => 'loop.join_request.accepted',
                'locale' => 'fr',
                'avant_title' => 'Bienvenue dans « {{ boucle }} »',
                'avant_body' => '{{ prenom }} a accepté votre demande.',
                'apres_title' => 'Bienvenue dans « {{ boucle }} »',
                'apres_body' => '{{ prenom }} a accepté ta demande.',
            ],
            [
                'slug' => 'transaction.proposal_created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} peut vous aider',
                'avant_body' => 'Touchez pour voir sa proposition.',
                'apres_title' => '{{ prenom }} peut t’aider',
                'apres_body' => 'Touche pour voir sa proposition.',
            ],
            [
                'slug' => 'transaction.proposal_created.service',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} répond à votre proposition d’aide',
                'avant_body' => 'Touchez pour voir sa demande.',
                'apres_title' => '{{ prenom }} répond à ta proposition d’aide',
                'apres_body' => 'Touche pour voir sa demande.',
            ],
            [
                'slug' => 'entraide.comment.created.request',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté votre demande d’aide',
                'avant_body' => 'Touchez pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta demande d’aide',
                'apres_body' => 'Touche pour lire.',
            ],
            [
                'slug' => 'entraide.comment.created.service',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté votre proposition d’aide',
                'avant_body' => 'Touchez pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta proposition d’aide',
                'apres_body' => 'Touche pour lire.',
            ],
            [
                'slug' => 'blog.comment.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté votre article',
                'avant_body' => 'Touchez pour lire.',
                'apres_title' => '{{ prenom }} a commenté ton article',
                'apres_body' => 'Touche pour lire.',
            ],
            [
                'slug' => 'blog.co_author.added',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} vous invite à co-écrire un article',
                'avant_body' => 'Touchez pour commencer.',
                'apres_title' => '{{ prenom }} t’invite à co-écrire un article',
                'apres_body' => 'Touche pour commencer.',
            ],
            [
                'slug' => 'blog.todo.assigned',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} vous confie une tâche',
                'avant_body' => 'Dans un article en cours d’écriture.',
                'apres_title' => '{{ prenom }} te confie une tâche',
                'apres_body' => 'Dans un article en cours d’écriture.',
            ],
            [
                'slug' => 'feed.post_comment.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté votre publication',
                'avant_body' => 'Touchez pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta publication',
                'apres_body' => 'Touche pour lire.',
            ],
            [
                'slug' => 'feed.post_mention.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} vous a identifié dans le Flux',
                'avant_body' => 'Touchez pour voir.',
                'apres_title' => '{{ prenom }} t’a identifié dans le Flux',
                'apres_body' => 'Touche pour voir.',
            ],
        ];
    }
};
