<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Services\LoopMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BlogPostLoopController extends Controller
{
    public function store(Request $request, BlogPost $post): JsonResponse
    {
        $organization = currentOrganization();
        if (! $organization || $post->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $post);

        $validated = $request->validate([
            'loop_id' => ['required', 'string', 'uuid'],
        ]);

        $loop = Loop::where('id', $validated['loop_id'])
            ->where('organization_id', $organization->id)
            ->firstOrFail();

        $isMember = LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->exists();

        if (! $isMember) {
            return response()->json(['message' => __('blog.loop_not_member')], 403);
        }

        if ($post->loops()->where('loop_id', $loop->id)->exists()) {
            return response()->json(['message' => __('blog.loop_already_linked')], 422);
        }

        $post->loops()->attach($loop->id);

        // TASK-1826 — partager un Article DEJA publie est le second des deux
        // chemins qui doivent annoncer une carte dans ChatLoop (le premier
        // est la transition brouillon -> publie, constatee par
        // `BlogPostObserver`). Aucun statut ne change ici : sans cet appel,
        // partager un Article publie resterait muet. La methode est
        // idempotente — aucun risque de double annonce si l'Observer a deja
        // ecrit la sienne par un autre chemin pour cette meme paire.
        if ($post->statusIsPublished()) {
            try {
                app(LoopMessageService::class)->sendArticlePublishedMessage($loop, $request->user(), $post);
            } catch (\Throwable $e) {
                Log::warning('TASK-1826 : annonce de partage impossible dans la Boucle', [
                    'blog_post_id' => $post->id,
                    'loop_id' => $loop->id,
                    'erreur' => $e->getMessage(),
                ]);
            }
        }

        $orgSlug = request()->route('organization');
        $loopUrl = $orgSlug
            ? route('organization.loops.show', ['organization' => $orgSlug, 'loop' => $loop])
            : route('loops.show', $loop);

        return response()->json([
            'message' => __('blog.loop_linked'),
            'loop' => [
                'id' => $loop->id,
                'name' => $loop->name,
                'slug' => $loop->slug,
                'discussionUrl' => $loopUrl,
            ],
        ]);
    }

    public function destroy(Request $request, BlogPost $post, Loop $loop): JsonResponse
    {
        $organization = currentOrganization();
        if (! $organization || $post->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $post);

        $post->loops()->detach($loop->id);

        return response()->json(['message' => __('blog.loop_unlinked')]);
    }

    public function messages(Request $request, BlogPost $post): JsonResponse
    {
        $organization = currentOrganization();
        if (! $organization || $post->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $post);

        $loops = $post->loops()->get();

        $orgSlug = $request->route('organization');

        $result = $loops->map(function ($loop) use ($request, $orgSlug) {
            $isMember = LoopMember::where('loop_id', $loop->id)
                ->where('user_id', $request->user()->id)
                ->where('status', 'active')
                ->exists();

            $loopUrl = $orgSlug
                ? route('organization.loops.show', ['organization' => $orgSlug, 'loop' => $loop])
                : route('loops.show', $loop);

            return [
                'id' => $loop->id,
                'name' => $loop->name,
                'slug' => $loop->slug,
                'discussionUrl' => $loopUrl,
                'is_member' => $isMember,
                // TASK-1529 : le droit d'ecrire l'article (auteur, co-auteur,
                // is_admin, racine de Boucle) n'est JAMAIS un substitut a
                // l'appartenance a la Boucle. `$isMember` etait calcule puis
                // rendu comme simple drapeau d'affichage : les 3 derniers
                // messages partaient quand meme, corps et expediteur compris,
                // vers un co-auteur qui n'a jamais mis les pieds dans la
                // Boucle (et vers un ex-membre qui l'a quittee). La Boucle
                // reste nommee — ce contrat-la ne change pas — mais son
                // contenu prive ne sort que pour un membre actif.
                'messages' => $isMember
                    ? $loop->messages()
                        ->latest()
                        ->take(3)
                        ->get()
                        ->load('sender')
                        ->reverse()
                        ->values()
                        ->map(function ($msg) {
                            return [
                                'id' => $msg->id,
                                'body' => $msg->body,
                                'created_at_human' => $msg->created_at->diffForHumans(),
                                'sender_name' => $msg->sender?->publicDisplayName() ?? __('blog.loop_system'),
                            ];
                        })
                    : [],
            ];
        });

        return response()->json(['loops' => $result]);
    }

    public function orgStore(Request $request, string $org, BlogPost $post): JsonResponse
    {
        return $this->store($request, $post);
    }

    public function orgDestroy(Request $request, string $org, BlogPost $post, Loop $loop): JsonResponse
    {
        return $this->destroy($request, $post, $loop);
    }

    public function storeMessage(Request $request, BlogPost $post, Loop $loop): JsonResponse
    {
        $organization = currentOrganization();
        if (! $organization || $post->organization_id !== $organization->id) {
            abort(404);
        }

        $this->authorize('update', $post);

        if ($loop->organization_id !== $organization->id) {
            abort(404);
        }

        if (! $post->loops()->where('loop_id', $loop->id)->exists()) {
            return response()->json(['message' => 'Loop not linked to this article.'], 422);
        }

        $validated = $request->validate([
            'body' => 'required|string|max:5000',
        ]);

        try {
            $message = app(LoopMessageService::class)->sendUserMessage(
                $loop,
                $request->user(),
                $validated['body'],
                ['source' => 'blog_loop_card', 'blog_post_id' => $post->id],
            );

            return response()->json([
                'message' => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'sender_name' => $message->sender?->publicDisplayName() ?? __('blog.loop_system'),
                    'created_at_human' => $message->created_at->diffForHumans(),
                ],
            ], 201);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    public function orgStoreMessage(Request $request, string $org, BlogPost $post, Loop $loop): JsonResponse
    {
        return $this->storeMessage($request, $post, $loop);
    }

    public function orgMessages(Request $request, string $org, BlogPost $post): JsonResponse
    {
        return $this->messages($request, $post);
    }
}
