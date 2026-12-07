<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1937 etape 2 (demande Cyril, 07/12) — « En-tete email » : UNE en-tete HTML par Organization,
 * administree dans Email&Messages et posee en haut de la newsletter quand l'envoi le demande.
 *
 * `organization_id` NOT NULL et UNIQUE : une ligne par Organization, jamais de ligne orpheline (donc
 * hors perimetre de `DatasetRegistry`, qui ne classe que les `organization_id` nullables).
 *
 * Les trois en-tetes de depart (OFSH, main, launchpals : les Organizations dont la page d'accueil est
 * designee) sont posees ICI, pour que la PROD les ait a la release sans ressaisie. Celle d'OFSH reprend
 * le bloc « EN-TETE OFSH » de son modele d'email « Annonce ouverture des tests ». Une Organization
 * absente est ignoree ; une en-tete deja presente n'est jamais ecrasee.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_headers')) {
            Schema::create('email_headers', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('organization_id')->unique()->constrained('organizations')->cascadeOnDelete();
                $table->text('html');
                $table->timestamps();
            });
        }

        foreach ($this->enTetesDeDepart() as $slug => $html) {
            $organisationId = DB::table('organizations')->where('slug', $slug)->value('id');

            if ($organisationId === null || DB::table('email_headers')->where('organization_id', $organisationId)->exists()) {
                continue;
            }

            DB::table('email_headers')->insert([
                'id' => (string) Str::orderedUuid(),
                'organization_id' => $organisationId,
                'html' => $html,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_headers');
    }

    /** @return array<string, string> */
    private function enTetesDeDepart(): array
    {
        $bloc = fn (string $nom, string $couleurNom, string $ligne, string $couleurLigne) => <<<HTML
<div style="padding:30px 35px 25px; border-bottom:1px solid #e5edf3; background:#ffffff;">
  <div style="font-family:Arial,sans-serif; font-size:42px; font-weight:800; letter-spacing:-2px; color:{$couleurNom};">{$nom}</div>
  <div style="font-family:Arial,sans-serif; font-size:12px; font-weight:bold; letter-spacing:1.2px; text-transform:uppercase; color:{$couleurLigne}; margin-top:6px;">{$ligne}</div>
</div>
HTML;

        return [
            'ofsh' => $bloc('OFSH', '#0c2c52', 'Organismes de formation<br>solidaires et humanistes', '#148c67'),
            'main' => $bloc('BouclePro', '#1e1b4b', 'L’intelligence augmentée<br>par tes pairs', '#4f46e5'),
            'launchpals' => $bloc('Launch-Pals', '#111827', 'ArtSciLab<br>a caravanserai for the mycelial age', '#b45309'),
        ];
    }
};
