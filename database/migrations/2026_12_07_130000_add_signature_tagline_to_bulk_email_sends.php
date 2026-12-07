<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1937 (demande Cyril, 07/12) — signature de la newsletter sur deux lignes : `signature` porte
 * la ligne 1 (prenom et nom), `signature_tagline` la ligne 2, en italique. Nulle = la tagline de
 * l'organisation. Additive et idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'signature_tagline')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->string('signature_tagline', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'signature_tagline')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('signature_tagline');
            });
        }
    }
};
