<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1931 C3 — l'APERÇU du contenu dans les Push d'activité de Boucle.
 *
 * Décision D1 de Cyril (30/11) : nom, avatar et aperçu autorisés, sans
 * interrupteur. Le corps des Push de mention, de demande d'aide, d'évènement,
 * de sondage, d'article, de fichier, d'action de Roadmap, de Journal et de
 * veille passe de « Propose un évènement » à « Propose un évènement :
 * {{ apercu }} » (le titre ou le début du contenu, borné à 90 caractères au
 * moment de l'envoi). FR et EN. Même méthode que T1922, T1930 et l'étape 2 :
 *
 * - une ligne GLOBALE n'est remplacée que si son titre ET son corps sont
 *   EXACTEMENT le texte d'avant (celui de la 1.929 puis du tutoiement). Un
 *   modèle modifié dans l'administration, ou propre à une Organization,
 *   n'est jamais écrasé ;
 * - le texte d'avant est copié dans `system_notification_templates_textes_avant_1931c3` ;
 * - `down()` ne restaure une ligne que si elle porte encore le texte posé ici.
 *
 * Sans aperçu connu au moment de l'envoi (fait d'un autre type, contenu
 * introuvable), le Push retombe sur le texte de repli : jamais un texte à
 * moitié rempli.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931c3';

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
                'avant_body' => 'T’a mentionné',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'loop.mention.created.all',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'A mentionné tous les membres',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'À tous : {{ apercu }}',
            ],
            [
                'slug' => 'loop.help_request.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Demande de l’aide',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Demande de l’aide : {{ apercu }}',
            ],
            [
                'slug' => 'loop.event.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Propose un évènement',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Propose un évènement : {{ apercu }}',
            ],
            [
                'slug' => 'loop.poll.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Lance un sondage',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Lance un sondage : {{ apercu }}',
            ],
            [
                'slug' => 'loop.article.published',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Publie un article',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Publie un article : {{ apercu }}',
            ],
            [
                'slug' => 'loop.dossier_file.uploaded',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'A déposé {{ nombre }} fichiers',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'A déposé {{ nombre }} fichiers : {{ apercu }}',
            ],
            [
                'slug' => 'loop.dossier_file.uploaded.one',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'A déposé un fichier',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'A déposé un fichier : {{ apercu }}',
            ],
            [
                'slug' => 'loop.roadmap_item.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Ajoute une action',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Ajoute une action : {{ apercu }}',
            ],
            [
                'slug' => 'loop.roadmap_item.moved',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Fait avancer une action',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Fait avancer une action : {{ apercu }}',
            ],
            [
                'slug' => 'loop.journal_entry.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Écrit dans le Journal',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Écrit dans le Journal : {{ apercu }}',
            ],
            [
                'slug' => 'loop.watch_item.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Partage une veille',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Partage une veille : {{ apercu }}',
            ],
            [
                'slug' => 'loop.mention.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Mentioned you',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'loop.mention.created.all',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Mentioned all members',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'To everyone: {{ apercu }}',
            ],
            [
                'slug' => 'loop.help_request.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Is asking for help',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Is asking for help: {{ apercu }}',
            ],
            [
                'slug' => 'loop.event.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Is proposing an event',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Is proposing an event: {{ apercu }}',
            ],
            [
                'slug' => 'loop.poll.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Started a poll',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Started a poll: {{ apercu }}',
            ],
            [
                'slug' => 'loop.article.published',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Published an article',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Published an article: {{ apercu }}',
            ],
            [
                'slug' => 'loop.dossier_file.uploaded',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Uploaded {{ nombre }} files',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Uploaded {{ nombre }} files: {{ apercu }}',
            ],
            [
                'slug' => 'loop.dossier_file.uploaded.one',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Uploaded a file',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Uploaded a file: {{ apercu }}',
            ],
            [
                'slug' => 'loop.roadmap_item.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Added an action',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Added an action: {{ apercu }}',
            ],
            [
                'slug' => 'loop.roadmap_item.moved',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Moved an action forward',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Moved an action forward: {{ apercu }}',
            ],
            [
                'slug' => 'loop.journal_entry.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Wrote in the Journal',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Wrote in the Journal: {{ apercu }}',
            ],
            [
                'slug' => 'loop.watch_item.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} · {{ boucle }}',
                'avant_body' => 'Shared a watch item',
                'apres_title' => '{{ prenom }} · {{ boucle }}',
                'apres_body' => 'Shared a watch item: {{ apercu }}',
            ],
        ];
    }
};
