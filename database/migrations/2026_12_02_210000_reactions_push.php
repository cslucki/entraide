<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1931 C5 — les réactions (décision D3 de Cyril, 30/11).
 *
 * Trois modèles de Push AJOUTÉS (Global, FR et EN), jamais écrasés : une ligne
 * déjà présente est laissée.
 *
 * - `conversation.private.reaction` : « Cyril a réagi 👍 à « … » » dans une
 *   conversation privée ou un échange d'entraide ;
 * - `loop.reaction.created` : la même chose dans une Boucle ;
 * - `feed.post_reaction.created` : une réaction à une annonce du Flux (la clé
 *   existait déjà en application seule : elle gagne un Web Push réglable).
 *
 * Aucun email. `down()` ne retire un modèle que s'il est resté tel quel.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931c5';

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
        ];
    }

    /**
     * @return list<array{slug: string, locale: string, title: string, body: string}>
     */
    public static function ajouts(): array
    {
        return [
            ['slug' => 'conversation.private.reaction', 'locale' => 'fr', 'title' => '{{ prenom }}', 'body' => 'A réagi {{ reaction }} à « {{ apercu }} »'],
            ['slug' => 'loop.reaction.created', 'locale' => 'fr', 'title' => '{{ prenom }} · {{ boucle }}', 'body' => 'A réagi {{ reaction }} à « {{ apercu }} »'],
            ['slug' => 'feed.post_reaction.created', 'locale' => 'fr', 'title' => '{{ prenom }}', 'body' => 'A réagi {{ reaction }} à ton annonce : « {{ apercu }} »'],
            ['slug' => 'conversation.private.reaction', 'locale' => 'en', 'title' => '{{ prenom }}', 'body' => 'Reacted {{ reaction }} to “{{ apercu }}”'],
            ['slug' => 'loop.reaction.created', 'locale' => 'en', 'title' => '{{ prenom }} · {{ boucle }}', 'body' => 'Reacted {{ reaction }} to “{{ apercu }}”'],
            ['slug' => 'feed.post_reaction.created', 'locale' => 'en', 'title' => '{{ prenom }}', 'body' => 'Reacted {{ reaction }} to your post: “{{ apercu }}”'],
        ];
    }
};
