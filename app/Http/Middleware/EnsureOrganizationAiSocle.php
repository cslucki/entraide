<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\Ai\OrganizationAiSocle;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TASK-1929 correctif 3 — les pages IA de l'admin d'Organization suivent le
 * socle, comme la section IA de son rail (decision du 01/12, recouvrement
 * avec TASK-1926 C7). Masquer la section ne protegeait pas l'URL.
 *
 * Socle coupe : 404 pour l'admin d'Organization, comme une fonction coupee
 * ailleurs (`CheckLoopsEnabled`). Le SuperAdmin passe : c'est lui qui regle
 * le socle, et sa page « IA par Organization » mene a ces ecrans.
 *
 * Pose apres `OrgAdminMiddleware`, qui a deja verifie l'acces.
 */
class EnsureOrganizationAiSocle
{
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $request->route('organization');

        if ($organization instanceof Organization
            && ! (bool) $request->user()?->is_admin
            && ! OrganizationAiSocle::isOn($organization)) {
            abort(404);
        }

        return $next($request);
    }
}
