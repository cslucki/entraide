<?php

namespace App\Support\Entraide;

use App\Models\EntraideComment;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\Support\Str;

/**
 * TASK-1935 P24 (demande Cyril, 05/12) — ce que montre la FICHE d'une demande (et d'une proposition), ecrit une seule
 * fois : la page publique (`RequestController::show`) et la page de suivi du tableau de bord
 * (`DashboardController::requestDetail`) rendent la meme vue avec les memes donnees. Seule la
 * barre du haut change (le retour vers « Entraide » ou vers « Mes demandes »).
 *
 * L'appelant a deja resolu l'annonce, verifie qui la voit et redirige vers le slug.
 */
final class FicheAnnonce
{
    /** @return array<string, mixed> les variables de `requests.show`, `request` compris */
    public static function demande(ServiceRequest $request): array
    {
        $request->loadMissing(['user', 'category', 'skill', 'attachments']);

        $ogTitle = $request->title;
        $ogDescription = Str::limit(strip_tags($request->description), 160);
        $ogImage = null;

        // TASK-1754 (§4.2a) — meme defaut cote DEMANDES (« Proposer mon aide »).
        // L'enonce de Cyril ne citait que le cote propositions ; la recette a
        // montre que le cul-de-sac existait identiquement ici.
        $echangeActif = auth()->check()
            ? Transaction::echangeActif(auth()->id(), null, $request->id)
            : null;

        // TASK-1935 P3 (demande Cyril, 05/12) — « tout le monde doit voir la liste des repondants »,
        // comme sur le detail du tableau de bord, et l'aide y garde ses boutons.
        //
        // L'auteur voit TOUTES les propositions (comme sur son tableau de bord). Les autres membres
        // voient les personnes dont l'aide est proposee, en cours ou terminee — pas celles dont la
        // proposition a ete declinee ou annulee : afficher « Proposition declinee » a cote d'un nom,
        // a toute l'Organization, n'aiderait personne. Chacun voit toujours SA propre ligne.
        $moi = auth()->id();
        $repondants = $request->transactions()
            ->with('seller')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Transaction $echange): bool => $moi === $request->user_id
                || $moi === $echange->seller_id
                || in_array($echange->status, ['pending', 'accepted', 'buyer_done', 'completed'], true))
            ->values();

        // TASK-1935 P5 — « Cloturer : les commentaires ont suffi » n'est offert a l'aide que si une
        // AUTRE personne a commente (regle de T1934 C4.e, qui vivait dans le bloc des commentaires).
        $commentairesDAutrui = $moi === $request->user_id
            && $request->status !== 'closed'
            && EntraideComment::query()
                ->where('commentable_type', $request->getMorphClass())
                ->where('commentable_id', $request->getKey())
                ->where('is_approved', true)
                ->where('user_id', '!=', $request->user_id)
                ->exists();

        // TASK-1935 P11 — les Boucles ou la demande est diffusee, avec la regle de l'explorateur :
        // le nom d'une Boucle privee n'est donne qu'a ses membres.
        $bouclesLiees = EntraidesRealisees::boucles(
            (string) $request->organization_id,
            collect([(string) $request->id]),
            collect(),
            auth()->user(),
        )['d:'.$request->id] ?? [];

        return compact('request', 'ogTitle', 'ogDescription', 'ogImage', 'echangeActif', 'repondants', 'commentairesDAutrui', 'bouclesLiees');
    }

    /**
     * TASK-1935 P24 — la fiche d'une PROPOSITION, pour la page publique (`ServiceController::show`)
     * et la page de suivi (`DashboardController::serviceDetail`).
     *
     * @return array<string, mixed> les variables de `services.show`, `service` compris
     */
    public static function proposition(Service $service): array
    {
        $service->loadMissing(['user', 'category', 'skills.category', 'tags', 'images']);

        $isFavorited = auth()->check() && auth()->user()->hasFavorited($service->id);
        $isPaused = $service->status === 'paused';

        $ogTitle = $service->title;
        $ogDescription = Str::limit(strip_tags(Str::markdown($service->description, ['html_input' => 'strip', 'allow_unsafe_links' => false])), 160);
        $ogImage = $service->images->first()
            ? $service->images->first()->url
            : null;
        $jsonLd = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Service',
            'name' => $service->title,
            'description' => $ogDescription,
            'provider' => [
                '@type' => 'Person',
                'name' => $service->user->publicDisplayName(),
                'url' => route('profile.show', $service->user->profileRouteKey()),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        ViewFacade::share('ogTitle', $ogTitle);
        ViewFacade::share('ogDescription', $ogDescription);
        ViewFacade::share('ogImage', $ogImage);
        ViewFacade::share('jsonLd', $jsonLd);

        // TASK-1754 (§4.2a) — la vue SAIT qu'un echange est deja en cours : sans cela, la page
        // rendait toujours « Demander cette aide » et la garde serveur repondait par un toast rouge,
        // sans chemin vers la conversation existante (cul-de-sac reproduit en recette le 04/11).
        $echangeActif = auth()->check()
            ? Transaction::echangeActif(auth()->id(), $service->id, null)
            : null;

        // TASK-1935 P24 — les personnes qui ont fait appel a cette proposition (l'aide est `buyer`),
        // avec la regle des demandes (P3) : l'auteur voit tout ; les autres voient les echanges
        // proposes, en cours ou termines, et toujours leur propre ligne.
        $moi = auth()->id();
        $repondants = $service->transactions()
            ->with('buyer')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (Transaction $echange): bool => $moi === $service->user_id
                || $moi === $echange->buyer_id
                || in_array($echange->status, ['pending', 'accepted', 'buyer_done', 'completed'], true))
            ->values();

        // TASK-1935 P24 — les Boucles ou la proposition est diffusee (P11/P16 pour les demandes).
        $bouclesLiees = EntraidesRealisees::boucles(
            (string) $service->organization_id,
            collect(),
            collect([(string) $service->id]),
            auth()->user(),
        )['s:'.$service->id] ?? [];

        return compact('service', 'isFavorited', 'isPaused', 'ogTitle', 'ogDescription', 'ogImage', 'jsonLd', 'echangeActif', 'repondants', 'bouclesLiees');
    }
}
