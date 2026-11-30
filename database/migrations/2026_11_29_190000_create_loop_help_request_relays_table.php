<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1916 C4 — l'envoi d'une demande d'aide dans une Boucle, quand il attend
 * la validation du proprietaire de la Boucle (ou d'un administrateur).
 *
 * Une ligne par (Boucle, demande). Seuls les envois SOUMIS a validation y
 * vivent : l'envoi direct (proprietaire, administrateurs) reste la projection
 * `help_request` du fil, sans ligne ici. `loop_message_id` relie la ligne
 * validee au message qu'elle a produit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loop_help_request_relays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('loop_id')->constrained('loops')->cascadeOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->foreignUuid('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('loop_message_id')->nullable()->constrained('loop_messages')->nullOnDelete();
            $table->timestamps();

            // La meme demande n'attend pas deux fois la meme Boucle : tenu par
            // la base, pas par un SELECT puis un INSERT.
            $table->unique(['loop_id', 'service_request_id']);
            $table->index(['organization_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loop_help_request_relays');
    }
};
