<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1937 etape 3 (demande Cyril, 07/12) — case « Inclure l'en-tete » de la newsletter : chaque
 * destinataire recoit en haut l'en-tete de SON Organization (`email_headers`). Faux par defaut :
 * les envois passes et ceux sans la case gardent l'habillage standard. Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'include_header')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->boolean('include_header')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'include_header')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('include_header');
            });
        }
    }
};
