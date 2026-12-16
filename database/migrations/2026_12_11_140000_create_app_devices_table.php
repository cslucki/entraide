<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TASK-1950 correctif 11 (demande Cyril, 11/12) — les appareils sur lesquels un
 * membre utilise BouclePro EN APPLI : l'appli Google Play (`play`) ou le site
 * installé depuis le navigateur (`pwa`).
 *
 * Une ligne par appareil et par membre. `device_key` est l'empreinte d'un
 * identifiant tiré au hasard par l'appareil lui-même : jamais d'identifiant
 * matériel. Pas d'`organization_id` : l'Organization se lit sur le membre.
 *
 * `users.emails_avec_appli` : le membre redemande ses emails de notification
 * même quand il utilise l'appli avec le Push actif (règle du même correctif).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_key', 64);
            $table->string('source', 10);
            $table->string('model', 60)->nullable();
            $table->string('platform', 30)->nullable();
            $table->foreignUuid('push_subscription_id')->nullable()
                ->constrained('push_subscriptions')->nullOnDelete();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['user_id', 'device_key'], 'app_devices_user_device_unique');
            $table->index('last_seen_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('emails_avec_appli')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('emails_avec_appli');
        });

        Schema::dropIfExists('app_devices');
    }
};
