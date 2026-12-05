<?php

namespace App\Policies;

use App\Models\ServiceRequest;
use App\Models\User;

class ServiceRequestPolicy
{
    public function update(User $user, ServiceRequest $request): bool
    {
        if (! $this->resourceBelongsToCurrentOrganization($request)) {
            return false;
        }

        // TASK-1935 P1 (demande Cyril, 05/12) — l'auteur peut modifier sa demande MEME si des
        // echanges sont en cours. La regle d'avant refusait des qu'une transaction la
        // referencait (meme refusee), « pour ne pas reecrire les termes d'un echange » ; ce
        // risque est desormais traite autrement : les aidants sont PREVENUS, dans leur fil, que
        // la demande a change (`RequestController::update()`).
        //
        // Une demande POURVUE, elle, ne se modifie pas : elle se relance (T1749). L'ancien blocage
        // par transaction masquait « Modifier » sur presque toutes les demandes pourvues ; sans
        // lui, la liste « Mes demandes » (`@can('update')`) l'aurait offert a cote de « Pourvue ».
        return $user->id === $request->user_id && $request->status !== 'closed';
    }

    public function delete(User $user, ServiceRequest $request): bool
    {
        return $this->resourceBelongsToCurrentOrganization($request)
            && $user->id === $request->user_id;
    }

    private function resourceBelongsToCurrentOrganization($resource): bool
    {
        $org = app()->bound('current_organization') ? app('current_organization') : null;

        if ($org === null) {
            return false;
        }

        return $resource->organization_id === $org->id;
    }
}
