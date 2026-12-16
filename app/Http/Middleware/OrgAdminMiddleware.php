<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

class OrgAdminMiddleware
{
    /**
     * TASK-1950 correctif 4 — la regle d'acces a l'admin d'une Organization, en UN endroit :
     * l'admin de CETTE Organization, ou le SuperAdmin. Inchangee ; extraite pour que
     * l'annuaire la lise aussi et ne montre « Se connecter sous » qu'a ceux que la route
     * `organization.admin.users.login-as` acceptera.
     */
    public static function autorise(mixed $organization, ?User $user): bool
    {
        return $organization instanceof Organization
            && $user !== null
            && ($organization->admin_id === $user->id || (bool) $user->is_admin);
    }

    public function handle(Request $request, Closure $next)
    {
        abort_unless(self::autorise($request->route('organization'), auth()->user()), 403);

        return $next($request);
    }
}
