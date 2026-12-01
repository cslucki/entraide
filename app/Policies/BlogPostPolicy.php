<?php

namespace App\Policies;

use App\Models\BlogPost;
use App\Models\Dossier;
use App\Models\Loop;
use App\Models\User;
use App\Support\Loops\LoopPermissionResolver;

class BlogPostPolicy
{
    public function create(User $user): bool
    {
        $org = app()->bound('current_organization') ? app('current_organization') : null;

        if ($org === null) {
            return false;
        }

        return $user->organization_id === $org->id && ! $user->banned_at;
    }

    public function update(User $user, BlogPost $post): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if (! $this->resourceBelongsToCurrentOrganization($post)) {
            return false;
        }

        if ($user->id === $post->user_id) {
            return true;
        }

        // TASK-1926 C5 (demande Cyril, 01/12) — « le proprietaire de
        // l'organisation doit pouvoir modifier les articles du blog [...] pour
        // l'integralite des elements, notamment photo de couverture ». Il passe
        // par l'editeur de l'auteur. MODIFIER seulement : supprimer et gerer
        // les co-auteurs restent a l'auteur (et au SuperAdmin).
        if ($this->isOrganizationOwner($user)) {
            return true;
        }

        if ($post->coAuthors()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return $this->canUpdateAsLoopRootDocument($user, $post)
            || $this->canEditAsLoopLead($user, $post);
    }

    /**
     * TASK-1884 #3 (demande Cyril, 22/11) — proprietaire et animateurs d'une
     * Boucle liee a l'article (pivot `blog_post_loop` ou Dossier) le modifient
     * comme son auteur, via `writing.edit_any` : `LoopPermissionResolver` reste
     * la seule autorite (Boucle archivee = refus, role du simple membre = refus).
     */
    public function canEditAsLoopLead(User $user, BlogPost $post): bool
    {
        $resolver = app(LoopPermissionResolver::class);

        return $post->linkedLoops()
            ->contains(fn (Loop $loop) => $resolver->can($user, $loop, 'writing.edit_any'));
    }

    /**
     * Le document racine d'une Boucle (Manifeste, Cadre du dialogue,
     * Programme...) s'edite selon la grille centrale, pas selon l'auteur du
     * post : `manifesto.update` est deja accorde a l'owner et au facilitator
     * dans /admin/loop-permissions, mais l'editeur Blog l'ignorait et repondait
     * 403 a un owner que la Card invitait pourtant a modifier (TASK-1279,
     * symptome A). Aucun elargissement : `LoopPermissionResolver` reste la
     * seule autorite — un simple membre reste refuse, et la branche ne s'ouvre
     * qu'en dessous du garde tenant (`resourceBelongsToCurrentOrganization`).
     *
     * La racine se lit comme partout ailleurs : le Dossier racine
     * (`root_blog_post_id`), puis le champ legacy `manifesto_blog_post_id`
     * qu'un backfill n'a pas encore resorbe — les deux sont maintenus en phase
     * par LoopRootDocumentService.
     */
    private function canUpdateAsLoopRootDocument(User $user, BlogPost $post): bool
    {
        $loopIds = Dossier::where('root_blog_post_id', $post->id)->pluck('loop_id')
            ->merge(Loop::where('manifesto_blog_post_id', $post->id)->pluck('id'))
            ->filter()
            ->unique();

        if ($loopIds->isEmpty()) {
            return false;
        }

        $resolver = app(LoopPermissionResolver::class);

        return Loop::whereIn('id', $loopIds)->get()
            ->contains(fn (Loop $loop) => $resolver->can($user, $loop, 'manifesto.update'));
    }

    public function delete(User $user, BlogPost $post): bool
    {
        if ($user->is_admin) {
            return true;
        }

        return $this->resourceBelongsToCurrentOrganization($post)
            && $user->id === $post->user_id;
    }

    public function manageCoAuthors(User $user, BlogPost $post): bool
    {
        if ($user->is_admin) {
            return true;
        }

        return $this->resourceBelongsToCurrentOrganization($post)
            && $user->id === $post->user_id;
    }

    /**
     * Le proprietaire (`admin_id`) de l'Organization COURANTE, compte actif.
     * L'appelant a deja verifie que la ressource appartient a cette
     * Organization.
     */
    private function isOrganizationOwner(User $user): bool
    {
        $org = app()->bound('current_organization') ? app('current_organization') : null;

        return $org !== null
            && $org->admin_id === $user->id
            && ! $user->isDeactivated();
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
