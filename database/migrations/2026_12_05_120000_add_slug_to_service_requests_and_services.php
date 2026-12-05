<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TASK-1935 P12 (demande Cyril, 05/12) — des adresses lisibles pour les annonces d'entraide :
 * `/org/ofsh/requests/temoignages-pour-la-newsletter-ofsh` au lieu d'un identifiant.
 *
 * ## Ce que fait cette migration
 *
 * 1. Ajoute `slug` (nullable) aux demandes et aux propositions — additive.
 * 2. RATTRAPE les annonces deja publiees (decision Cyril : par la migration, au deploiement, pas
 *    par un outil superadmin) : chacune recoit un slug tire de son titre, unique dans SON
 *    organisation ; les homonymes sont suffixes `-2`, `-3`… dans l'ordre de publication.
 * 3. Pose l'index unique `(organization_id, slug)` APRES le rattrapage.
 *
 * Rejouable : une colonne deja la n'est pas recreee, une annonce qui a deja un slug le garde
 * (le slug est STABLE, il ne suit pas le titre), l'index n'est pas pose deux fois.
 *
 * ## Pourquoi la regle est ECRITE ICI et pas appelee dans `AnnonceSlug`
 *
 * Une migration doit rester ce qu'elle etait le jour ou elle a ete jouee. Si elle appelait le
 * service, une retouche ulterieure du service changerait ce que cette migration produit sur une
 * base neuve. La regle est donc recopiee ; `TASK1935P12SlugsDesAnnoncesTest` verifie que les
 * deux ecritures donnent le meme resultat.
 */
return new class extends Migration
{
    /** Table => mot de repli quand le titre ne donne aucun slug. */
    private const TABLES = ['service_requests' => 'demande', 'services' => 'proposition'];

    private const MAX = 80;

    /** Segments deja pris par des routes (`/requests/create`…). */
    private const RESERVES = ['create', 'edit', 'ai-formulate'];

    public function up(): void
    {
        foreach (self::TABLES as $table => $repli) {
            if (! Schema::hasColumn($table, 'slug')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('slug', 100)->nullable();
                });
            }

            $this->rattraper($table, $repli);

            $index = $table.'_organization_id_slug_unique';

            if (! Schema::hasIndex($table, $index)) {
                Schema::table($table, function (Blueprint $t) use ($index) {
                    $t->unique(['organization_id', 'slug'], $index);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $index = $table.'_organization_id_slug_unique';

            if (Schema::hasIndex($table, $index)) {
                Schema::table($table, function (Blueprint $t) use ($index) {
                    $t->dropUnique($index);
                });
            }

            if (Schema::hasColumn($table, 'slug')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('slug');
                });
            }
        }
    }

    private function rattraper(string $table, string $repli): void
    {
        /** @var array<string, array<string, true>> $pris slugs deja pris, par organisation */
        $pris = [];

        foreach (DB::table($table)->whereNotNull('slug')->get(['organization_id', 'slug']) as $ligne) {
            $pris[(string) $ligne->organization_id][(string) $ligne->slug] = true;
        }

        $sansSlug = DB::table($table)
            ->whereNull('slug')
            ->whereNotNull('organization_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'organization_id', 'title']);

        foreach ($sansSlug as $ligne) {
            $organisation = (string) $ligne->organization_id;
            $base = $this->base((string) $ligne->title, $repli);
            $candidat = $base;
            $n = 1;

            while (isset($pris[$organisation][$candidat])) {
                $n++;
                $candidat = $this->tronquer($base, self::MAX - strlen((string) $n) - 1).'-'.$n;
            }

            $pris[$organisation][$candidat] = true;

            // `DB::table()` : `updated_at` ne bouge pas — donner une adresse n'est pas modifier l'annonce.
            DB::table($table)->where('id', $ligne->id)->update(['slug' => $candidat]);
        }
    }

    private function base(string $titre, string $repli): string
    {
        $base = $this->tronquer(Str::slug($titre), self::MAX);

        if ($base === '') {
            return $repli;
        }

        return in_array($base, self::RESERVES, true) || Str::isUuid($base) ? $repli.'-'.$base : $base;
    }

    /** Coupe au dernier mot entier, sauf si cela retirait plus du tiers du slug. */
    private function tronquer(string $slug, int $max): string
    {
        $slug = trim($slug, '-');

        if (strlen($slug) <= $max) {
            return $slug;
        }

        $coupe = substr($slug, 0, $max);
        $dernierTiret = strrpos($coupe, '-');

        return rtrim($dernierTiret !== false && $dernierTiret >= (int) ($max * 2 / 3) ? substr($coupe, 0, $dernierTiret) : $coupe, '-');
    }
};
