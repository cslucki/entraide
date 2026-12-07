<?php

namespace App\Support\Admin;

use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * TASK-1936 etape 3 — borne une liste de l'administration a UNE personne, selon un parametre
 * d'adresse (`user_id`, `buyer_id`, `reviewer_id`...). Meme regle que `applyAdminUserFilter()`
 * (TASK-1667) : la forme est validee AVANT PostgreSQL (une valeur libre sur une colonne `uuid`
 * leverait 22P02, donc un 500) ; une forme invalide ne rend rien. Rend la personne, pour que
 * l'ecran puisse dire sur qui la liste est bornee.
 */
final class FiltreParPersonne
{
    /**
     * @param  string|Closure(Builder, string): void  $colonne  colonne a comparer, ou contrainte sur mesure
     */
    public static function appliquer($query, Request $request, string $parametre, string|Closure $colonne): ?User
    {
        if (! $request->filled($parametre)) {
            return null;
        }

        $userId = (string) $request->input($parametre);

        if (! Str::isUuid($userId)) {
            $query->whereRaw('1 = 0');

            return null;
        }

        $colonne instanceof Closure ? $colonne($query, $userId) : $query->where($colonne, $userId);

        return User::withoutGlobalScope(BelongsToOrganizationScope::class)->find($userId);
    }
}
