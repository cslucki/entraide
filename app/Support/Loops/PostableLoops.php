<?php

namespace App\Support\Loops;

use App\Models\Loop;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Les Boucles ou cette personne peut REELLEMENT publier.
 *
 * Extraite de `ShareTargetController` (partage PWA) par TASK-1910 C1, pour
 * servir aussi le transfert de message entre Boucles : une seule regle, deux
 * usages.
 *
 * Deux filtres, et les deux sont necessaires. `VisibleLoops` dit ce qu'elle a
 * le droit de VOIR dans son Organization courante (frontiere de tenant, Boucles
 * actives seulement). `LoopPermissionResolver` dit si elle peut y PUBLIER : voir
 * une Boucle en lecture n'autorise pas a y ecrire.
 *
 * Cette liste est une COMMODITE d'affichage. Elle ne fait pas autorite : la
 * permission est revalidee a la publication, sur la Boucle reellement soumise.
 */
final class PostableLoops
{
    public function __construct(
        private readonly VisibleLoops $visibleLoops,
        private readonly LoopPermissionResolver $permissions,
    ) {}

    /**
     * @return Collection<int, Loop>
     */
    public function forUser(?User $user): Collection
    {
        $organizationId = $user?->organization_id;

        if ($user === null || $organizationId === null) {
            return collect();
        }

        return $this->visibleLoops
            ->query($organizationId, $user)
            // `reorder()`, pas `orderBy()` : la requete du catalogue pose deja
            // `latest('updated_at')`, et un `orderBy` AJOUTE ne passe qu'apres
            // lui — il ne trierait jamais rien.
            ->reorder('name')
            ->get()
            // `is_member` en PLUS de la permission, et ce n'est pas une
            // redondance : le resolveur accorde `chatloop.post` a un admin
            // d'Organization SANS appartenance, mais
            // `LoopMessageService::assertCanSend()` exige une appartenance
            // active. Lister une Boucle que la publication refuserait ensuite
            // serait un bouton factice.
            ->filter(fn (Loop $loop): bool => (bool) $loop->is_member
                && $this->permissions->can($user, $loop, 'chatloop.post'))
            ->values();
    }

    /**
     * La meme regle pour UNE Boucle soumise : celle qu'on revalide a
     * l'ecriture.
     */
    public function allows(User $user, Loop $loop): bool
    {
        return $loop->status === 'active'
            && $user->organization_id !== null
            && $loop->organization_id === $user->organization_id
            && $loop->members()->where('user_id', $user->id)->where('status', 'active')->exists()
            && $this->permissions->can($user, $loop, 'chatloop.post');
    }
}
