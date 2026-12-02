<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1924 L5 (demande Cyril, 01/12) — la newsletter d'une organisation,
 * envoyee depuis son admin, part avec le modele de CETTE organisation
 * (surcharge `weekly_help_digest` a son `organization_id`, active).
 *
 * `organization_template` marque ces envois-la. Les newsletters du
 * SuperAdmin (FALSE, la valeur par defaut, donc tous les envois passes)
 * gardent le modele global : une organisation ne surcharge pas le texte
 * envoye a toutes.
 *
 * Additive et idempotente. `bulk_email_sends` est deja classee dans
 * `DatasetRegistry` (TASK-1803).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bulk_email_sends', 'organization_template')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->boolean('organization_template')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_email_sends', 'organization_template')) {
            Schema::table('bulk_email_sends', function (Blueprint $table) {
                $table->dropColumn('organization_template');
            });
        }
    }
};
