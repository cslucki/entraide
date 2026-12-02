<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1925 R2 — une relance ciblee est un envoi groupe (`bulk_email_sends`,
 * `content_source = reminder`, `member_filter` = son public). Ses options,
 * figees a la creation pour que chaque lot envoie le meme email :
 * `{"show_requests": bool, "show_offers": bool, "excluded_loop_ids": [uuid]}`.
 *
 * `bulk_email_sends` est deja classee dans `DatasetRegistry` (TASK-1883) :
 * une colonne de plus n'y change rien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bulk_email_sends', function (Blueprint $table) {
            $table->json('reminder_options')->nullable()->after('organization_template');
        });
    }

    public function down(): void
    {
        Schema::table('bulk_email_sends', function (Blueprint $table) {
            $table->dropColumn('reminder_options');
        });
    }
};
