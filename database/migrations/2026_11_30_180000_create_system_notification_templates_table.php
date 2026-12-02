<?php

use App\Support\Notifications\NotificationPushTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1921 — les modeles des notifications Push, modifiables depuis le
 * SuperAdmin (« Template notification système »).
 *
 * ## Ce que Cyril a decide (30/11)
 *
 * - une table, SEMEE avec les textes actuels (ceux de TASK-1920), en Global,
 *   FR et EN ; le fichier de langue reste le filet de secours ;
 * - Global + par Organization : la colonne le permet, mais rien n'est seme
 *   pour une Organization.
 *
 * ## Additive
 *
 * Une table neuve et ses lignes : aucune donnee existante n'est lue ni
 * modifiee. Tant qu'une ligne est identique au fichier de langue, le Push
 * envoye ne change pas d'un caractere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_notification_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('slug', 100);
            $table->string('title', 160);
            $table->string('body', 255);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['organization_id', 'locale', 'slug']);
            $table->index(['slug', 'locale']);
        });

        // Dans un index unique, NULL n'est egal a rien : sans cet index
        // partiel, deux lignes GLOBALES du meme slug et de la meme langue
        // pourraient coexister. PostgreSQL et SQLite le comprennent tous deux.
        DB::statement('CREATE UNIQUE INDEX system_notification_templates_global_unique ON system_notification_templates (slug, locale) WHERE organization_id IS NULL');

        $maintenant = now();
        $lignes = [];

        foreach (NotificationPushTemplates::slugs() as $slug) {
            foreach (NotificationPushTemplates::LOCALES as $locale) {
                $texte = NotificationPushTemplates::texteParDefaut($slug, $locale);

                $lignes[] = [
                    'id' => (string) Str::uuid7(),
                    'organization_id' => null,
                    'locale' => $locale,
                    'slug' => $slug,
                    'title' => $texte['title'],
                    'body' => $texte['body'],
                    'enabled' => true,
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ];
            }
        }

        DB::table('system_notification_templates')->insert($lignes);
    }

    public function down(): void
    {
        Schema::dropIfExists('system_notification_templates');
    }
};
