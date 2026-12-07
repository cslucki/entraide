<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1937 etape 1 (demande Cyril, 07/12) — la newsletter peut porter une SIGNATURE propre a
 * l'envoi, saisie sur `/admin/newsletter` comme l'objet. Nulle = la signature automatique
 * (`HabillageOrganisation::pour()`), donc les envois passes ne changent pas. Additive et
 * idempotente. `bulk_email_sends` est deja classee dans `DatasetRegistry` (TASK-1803).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'signature')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->string('signature', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'signature')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('signature');
            });
        }
    }
};
