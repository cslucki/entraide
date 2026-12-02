<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1931 C3 bis — l'aperçu des commentaires et le regroupement des Push.
 *
 * 1. Les Push de commentaire (blog, entraide demande/proposition, Flux) et de
 *    mention dans le Flux disent le DÉBUT du commentaire au lieu de « Touche
 *    pour lire. » : le corps devient `{{ apercu }}`. Reprise à égalité stricte
 *    avec le texte d'avant, avec sauvegarde dans
 *    `system_notification_templates_textes_avant_1931c3bis` ; un modèle
 *    modifié dans l'administration, ou propre à une Organization, n'est jamais
 *    écrasé.
 * 2. Sept modèles « regroupés » (`loop.poll.created.grouped`…) : à partir de
 *    deux faits non lus de la même clé dans la même Boucle, un seul Push dit
 *    « {{ nombre }} nouveautés » (décision D4). Lignes AJOUTÉES (Global, FR et
 *    EN), jamais écrasées : une ligne déjà présente est laissée.
 *
 * `down()` ne restaure une ligne reprise que si elle porte encore le texte
 * posé ici, et ne retire un modèle ajouté que s'il est resté tel quel.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931c3bis';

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

        foreach (self::ajouts() as $ajout) {
            $existe = DB::table('system_notification_templates')
                ->whereNull('organization_id')
                ->where('slug', $ajout['slug'])
                ->where('locale', $ajout['locale'])
                ->exists();

            if ($existe) {
                continue;
            }

            DB::table('system_notification_templates')->insert($ajout + [
                'id' => (string) Str::uuid7(),
                'organization_id' => null,
                'enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (self::ajouts() as $ajout) {
            DB::table('system_notification_templates')
                ->whereNull('organization_id')
                ->where('slug', $ajout['slug'])
                ->where('locale', $ajout['locale'])
                ->where('title', $ajout['title'])
                ->where('body', $ajout['body'])
                ->delete();
        }

        if (! Schema::hasTable(self::SAUVEGARDE)) {
            return;
        }

        foreach (DB::table(self::SAUVEGARDE)->get() as $sauvegarde) {
            $ligne = DB::table('system_notification_templates')->where('id', $sauvegarde->template_id)->first(['id', 'slug', 'locale', 'title', 'body']);

            if ($ligne !== null) {
                foreach (self::reprises() as $reprise) {
                    if ($ligne->slug === $reprise['slug'] && $ligne->locale === $reprise['locale']
                        && $ligne->title === $reprise['apres_title'] && $ligne->body === $reprise['apres_body']) {
                        DB::table('system_notification_templates')->where('id', $ligne->id)->update([
                            'title' => $sauvegarde->title,
                            'body' => $sauvegarde->body,
                            'updated_at' => now(),
                        ]);
                    }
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
                'slug' => 'blog.comment.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté ton article',
                'avant_body' => 'Touche pour lire.',
                'apres_title' => '{{ prenom }} a commenté ton article',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'entraide.comment.created.request',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté ta demande d’aide',
                'avant_body' => 'Touche pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta demande d’aide',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'entraide.comment.created.service',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté ta proposition d’aide',
                'avant_body' => 'Touche pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta proposition d’aide',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'feed.post_comment.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} a commenté ta publication',
                'avant_body' => 'Touche pour lire.',
                'apres_title' => '{{ prenom }} a commenté ta publication',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'feed.post_mention.created',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }} t’a identifié dans le Flux',
                'avant_body' => 'Touche pour voir.',
                'apres_title' => '{{ prenom }} t’a identifié dans le Flux',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'blog.comment.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} commented on your article',
                'avant_body' => 'Tap to read.',
                'apres_title' => '{{ prenom }} commented on your article',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'entraide.comment.created.request',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} commented on your help request',
                'avant_body' => 'Tap to read.',
                'apres_title' => '{{ prenom }} commented on your help request',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'entraide.comment.created.service',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} commented on your offer of help',
                'avant_body' => 'Tap to read.',
                'apres_title' => '{{ prenom }} commented on your offer of help',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'feed.post_comment.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} commented on your post',
                'avant_body' => 'Tap to read.',
                'apres_title' => '{{ prenom }} commented on your post',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'feed.post_mention.created',
                'locale' => 'en',
                'avant_title' => '{{ prenom }} tagged you in the Feed',
                'avant_body' => 'Tap to see.',
                'apres_title' => '{{ prenom }} tagged you in the Feed',
                'apres_body' => '{{ apercu }}',
            ],
        ];
    }

    /**
     * @return list<array{slug: string, locale: string, title: string, body: string}>
     */
    public static function ajouts(): array
    {
        return [
            ['slug' => 'loop.poll.created.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.article.published.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.dossier_file.uploaded.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.roadmap_item.created.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.roadmap_item.moved.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.journal_entry.created.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.watch_item.created.grouped', 'locale' => 'fr', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} nouveautés'],
            ['slug' => 'loop.poll.created.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.article.published.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.dossier_file.uploaded.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.roadmap_item.created.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.roadmap_item.moved.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.journal_entry.created.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
            ['slug' => 'loop.watch_item.created.grouped', 'locale' => 'en', 'title' => '{{ boucle }}', 'body' => '{{ nombre }} new items'],
        ];
    }
};
