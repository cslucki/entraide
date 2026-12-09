<?php

namespace App\Http\Controllers;

use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TASK-1942 C6 — le point d'accès UNIQUE des menus de mention.
 *
 * Le contexte (Organization, Boucles autorisées, exclus, plafond) arrive
 * CHIFFRÉ, rédigé par le serveur pour CET utilisateur : un jeton illisible,
 * périmé ou rédigé pour un autre compte est refusé (403).
 */
class MentionController extends Controller
{
    public function __invoke(Request $request, AnnuaireDesMentions $annuaire): JsonResponse
    {
        $donnees = $request->validate([
            'contexte' => ['required', 'string', 'max:4000'],
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'texte' => ['nullable', 'string', 'max:20000'],
            'boucles' => ['nullable', 'array', 'max:200'],
            'boucles.*' => ['string', 'max:64'],
        ]);

        $contexte = ContexteDeMention::depuisJeton($donnees['contexte']);
        $moi = $request->user();

        abort_if($contexte === null || $moi === null, 403);
        // Le jeton a été rédigé pour CE compte : son Organization et ses Boucles
        // sont celles que le serveur a choisies au rendu de la page.
        abort_unless((string) $moi->id === $contexte->utilisateurId, 403);

        $resultat = $annuaire->chercher(
            $contexte,
            (string) ($donnees['q'] ?? ''),
            (int) ($donnees['page'] ?? 1),
            (string) ($donnees['texte'] ?? ''),
            array_key_exists('boucles', $donnees) ? array_values($donnees['boucles'] ?? []) : null,
        );

        return response()->json($resultat + ['max' => $contexte->max]);
    }
}
