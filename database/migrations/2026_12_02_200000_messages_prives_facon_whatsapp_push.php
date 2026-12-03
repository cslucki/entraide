<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1931 C2 — les messages privés façon WhatsApp.
 *
 * 1. Le Push d'un message privé dit le DÉBUT du message (ou « 📷 Photo »,
 *    « 🎤 Message vocal », « 🎬 Vidéo », « 📎 nom ») au lieu de « Nouveau
 *    message » : le corps devient `{{ apercu }}`. Reprise à égalité stricte
 *    avec le texte d'avant, sauvegarde dans
 *    `system_notification_templates_textes_avant_1931c2` ; un modèle modifié
 *    dans l'administration, ou propre à une Organization, n'est jamais écrasé.
 * 2. Un modèle « regroupé » (`conversation.private.received.grouped`, FR et
 *    EN) : à partir de deux messages non lus dans la même conversation, un
 *    seul Push dit « 3 nouveaux messages : … ». Ligne AJOUTÉE, jamais écrasée.
 *
 * `down()` ne restaure une ligne reprise que si elle porte encore le texte
 * posé ici, et ne retire un modèle ajouté que s'il est resté tel quel.
 */
return new class extends Migration
{
    private const SAUVEGARDE = 'system_notification_templates_textes_avant_1931c2';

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
                'slug' => 'conversation.private.received',
                'locale' => 'fr',
                'avant_title' => '{{ prenom }}',
                'avant_body' => 'Nouveau message',
                'apres_title' => '{{ prenom }}',
                'apres_body' => '{{ apercu }}',
            ],
            [
                'slug' => 'conversation.private.received',
                'locale' => 'en',
                'avant_title' => '{{ prenom }}',
                'avant_body' => 'New message',
                'apres_title' => '{{ prenom }}',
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
            ['slug' => 'conversation.private.received.grouped', 'locale' => 'fr', 'title' => '{{ prenom }}', 'body' => '{{ nombre }} nouveaux messages : {{ apercu }}'],
            ['slug' => 'conversation.private.received.grouped', 'locale' => 'en', 'title' => '{{ prenom }}', 'body' => '{{ nombre }} new messages: {{ apercu }}'],
        ];
    }
};
