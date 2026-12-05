<?php

namespace App\Support\Entraide;

use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\Service;
use App\Models\ServiceRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * TASK-1935 P12 (demande Cyril, 05/12) — l'adresse lisible d'une annonce d'entraide (demande ou
 * proposition) : `/org/ofsh/requests/temoignages-pour-la-newsletter-ofsh`.
 *
 * ## Le mecanisme est celui des profils, et ce n'est pas un hasard
 *
 * `User::profileRouteKey()` + la redirection canonique de `ProfileController::show()` donnent
 * deja de jolies adresses SANS toucher a la clef de route du modele. Les commentaires de `Loop`
 * (T1717) et de `User` disent pourquoi : surcharger `getRouteKey()` envoie le slug a des dizaines
 * de routes qui ne savent resoudre qu'un identifiant — 40 tests casses pour l'un, toute
 * l'administration en 404 pour l'autre. Ici comme la-bas :
 *
 *   - le modele garde son identifiant pour clef de route : tous les liens existants (emails,
 *     notifications, messages de Boucle, boutons d'action) restent bons, sans y toucher ;
 *   - SEULE la page publique de l'annonce resout « slug OU identifiant » (`resoudre()`) ;
 *   - arrivee par son identifiant, elle redirige vers son slug (`redirectionCanonique()`).
 *
 * ## Les regles du slug (decisions Cyril du 05/12)
 *
 *   - tire du titre A LA CREATION, unique dans l'Organization (homonymes : `-2`, `-3`…) ;
 *   - STABLE : il ne suit pas le titre. Un lien partage reste bon apres une modification ;
 *   - les annonces deja publiees sont rattrapees par la migration
 *     `2026_12_05_120000`, qui recopie ces memes regles (une migration ne doit pas dependre
 *     d'un service qui peut changer).
 *
 * Une annonce SANS slug (creee hors des formulaires : jeux de demonstration, fabriques de test)
 * garde simplement son adresse par identifiant, sans redirection.
 */
final class AnnonceSlug
{
    public const MAX = 80;

    /** Segments deja pris par des routes : `/requests/create`, `/services/create`… */
    public const RESERVES = ['create', 'edit', 'ai-formulate'];

    /** Le slug de base d'un titre ; `$repli` quand le titre n'en donne aucun (emojis seuls…). */
    public static function depuisLeTitre(?string $titre, string $repli): string
    {
        $base = self::tronquer(Str::slug((string) $titre), self::MAX);

        if ($base === '') {
            return $repli;
        }

        // Un titre qui EST un identifiant serait pris pour tel par `resoudre()`.
        return in_array($base, self::RESERVES, true) || Str::isUuid($base) ? $repli.'-'.$base : $base;
    }

    /**
     * Donne a l'annonce un slug libre dans son Organization. Ne fait rien si elle en a deja un.
     *
     * `saveQuietly()` : donner une adresse n'est pas modifier l'annonce — aucun evenement de
     * modele ne doit partir (`edited_at` de P10, emissions du Flux).
     */
    public static function attribuer(ServiceRequest|Service $annonce): ?string
    {
        if ($annonce->slug !== null) {
            return $annonce->slug;
        }

        if ($annonce->organization_id === null) {
            return null;
        }

        $base = self::depuisLeTitre($annonce->title, $annonce instanceof ServiceRequest ? 'demande' : 'proposition');
        $candidat = $base;
        $n = 1;

        while (self::pris($annonce, $candidat)) {
            $n++;
            $candidat = self::tronquer($base, self::MAX - strlen((string) $n) - 1).'-'.$n;
        }

        try {
            $annonce->forceFill(['slug' => $candidat])->saveQuietly();
        } catch (UniqueConstraintViolationException) {
            // Deux annonces homonymes creees au meme instant : la seconde prend un suffixe tire
            // de son identifiant, forcement libre.
            $suffixe = Str::lower(substr(str_replace('-', '', (string) $annonce->getKey()), -8));
            $candidat = self::tronquer($base, self::MAX - 9).'-'.$suffixe;
            $annonce->forceFill(['slug' => $candidat])->saveQuietly();
        }

        return $candidat;
    }

    /**
     * L'annonce designee par un segment d'adresse : son identifiant, ou son slug dans CETTE
     * Organization (le meme slug peut exister dans une autre).
     *
     * @template T of ServiceRequest|Service
     *
     * @param  class-string<T>  $classe
     * @return T|null
     */
    public static function resoudre(string $classe, string $segment, ?string $organisationId): ServiceRequest|Service|null
    {
        if ($organisationId === null || $segment === '') {
            return null;
        }

        // L'Organization est donnee EXPLICITEMENT : la portee globale (qui lit l'Organization
        // ambiante) est retiree pour que la reponse ne depende que de l'argument. La corbeille
        // des propositions (`SoftDeletes`) reste exclue.
        $requete = $classe::query()
            ->withoutGlobalScope(BelongsToOrganizationScope::class)
            ->where('organization_id', $organisationId);

        return Str::isUuid($segment)
            ? $requete->whereKey($segment)->first()
            : $requete->where('slug', $segment)->first();
    }

    /**
     * La redirection vers l'adresse par slug, quand l'annonce en a un et qu'on est arrive
     * autrement (par son identifiant). Meme route, memes parametres, meme chaine de requete.
     */
    public static function redirectionCanonique(ServiceRequest|Service $annonce, string $segment, string $parametre): ?RedirectResponse
    {
        if ($annonce->slug === null || $segment === $annonce->slug) {
            return null;
        }

        $route = request()->route();

        return redirect()->route(
            $route->getName(),
            // TASK-1935 P23 — `originalParameters()` : les segments tels qu'ARRIVES. `consume.org`
            // retire `organization` de `parameters()` (pages de suivi du tableau de bord) : sans
            // lui, l'adresse ne se reconstruisait pas (erreur 500).
            array_merge($route->originalParameters(), [$parametre => $annonce->slug], request()->query()),
            301,
        );
    }

    /**
     * Coupe un slug trop long au dernier MOT ENTIER (« …ou-garder-la-forme », pas « …ou-garder-la-f »),
     * sauf si cela en retirait plus du tiers : un tres long mot final est alors coupe net.
     * Un slug est en ASCII : `substr()` suffit.
     */
    private static function tronquer(string $slug, int $max): string
    {
        $slug = trim($slug, '-');

        if (strlen($slug) <= $max) {
            return $slug;
        }

        $coupe = substr($slug, 0, $max);
        $dernierTiret = strrpos($coupe, '-');

        return rtrim($dernierTiret !== false && $dernierTiret >= (int) ($max * 2 / 3) ? substr($coupe, 0, $dernierTiret) : $coupe, '-');
    }

    private static function pris(ServiceRequest|Service $annonce, string $slug): bool
    {
        // Sans portee : une proposition supprimee (corbeille) occupe encore son slug dans l'index.
        return $annonce->newQueryWithoutScopes()
            ->where('organization_id', $annonce->organization_id)
            ->where('slug', $slug)
            ->whereKeyNot($annonce->getKey())
            ->exists();
    }
}
