<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessImageVariants;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Organization;
use App\Models\RssSourceArticle;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use League\CommonMark\CommonMarkConverter;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;

class AdminBlogController extends Controller
{
    public function index(Request $request): View
    {
        $query = BlogPost::with(['user', 'organization'])->withCount(['comments', 'likes']);
        $organizations = $this->adminOrganizations();
        $selectedOrganizationId = $this->selectedAdminOrganizationId($request);

        if ($selectedOrganizationId !== 'all') {
            $query->where('organization_id', $selectedOrganizationId);
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', '%'.$request->search.'%')
                    ->orWhere('content', 'like', '%'.$request->search.'%');
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // TASK-1667 — borner la liste a UN auteur, pour que la modal de
        // suppression puisse montrer CE qu'elle propose de transferer.
        // Pose sur `user_id`, jamais sur `search` : ici `search` cherche un
        // titre ou un contenu.
        $filteredUser = null;

        if ($request->filled('user_id')) {
            $userId = (string) $request->input('user_id');

            if (Str::isUuid($userId)) {
                $query->where('user_id', $userId);
                $filteredUser = User::find($userId);
            } else {
                // Forme invalide : aucun article ne peut y correspondre.
                // Comparer directement leverait SQLSTATE 22P02 sous PostgreSQL.
                $query->whereRaw('1 = 0');
            }
        }

        $posts = $query->latest()->paginate(20)->withQueryString();

        return view('admin.blog.index', compact('organizations', 'posts', 'selectedOrganizationId', 'filteredUser'));
    }

    private function adminOrganizations(): Collection
    {
        return Organization::orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'is_default']);
    }

    private function selectedAdminOrganizationId(Request $request): string
    {
        if ($request->input('organization_id') === 'all') {
            return 'all';
        }

        if ($request->filled('organization_id')) {
            return (string) $request->input('organization_id');
        }

        // TASK-1913 C7 (demande Cyril) — par defaut, TOUS les articles : la
        // liste bornee a l'Organization par defaut cachait ceux des autres.
        return 'all';
    }

    public function edit(BlogPost $post): View
    {
        $organizations = Organization::orderBy('name')->get(['id', 'name']);
        $categories = Category::with('organization')->orderBy('name_b2c')->get();
        $tags = Tag::orderBy('name')->get();
        $usersByOrg = User::assignable()
            ->with('organization')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'organization_id'])
            ->groupBy(fn ($u) => $u->organization?->name ?? __('blog.organization_none'));

        // TASK-1790 (correctif post-merge) — un article importe depuis un
        // flux RSS porte `source_guid`, qui est EXACTEMENT la valeur de
        // `rss_source_articles.source_identity` (meme fabrique,
        // RssFeedReader::identite()). La fiche source peut avoir ete
        // supprimee du cache depuis (rafraichissement d'une source qui ne
        // sert plus cet article) : `null` dans ce cas, et aucun lien ne
        // s'affiche — lecture seule, jamais une recreation.
        $rssSourceArticle = $post->source_guid !== null
            ? RssSourceArticle::where('source_identity', $post->source_guid)->first()
            : null;

        return view('admin.blog.edit', compact('post', 'organizations', 'categories', 'tags', 'usersByOrg', 'rssSourceArticle'));
    }

    public function update(Request $request, BlogPost $post): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => 'required|uuid|exists:organizations,id',
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->whereNull('banned_at')],
            'title' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:blog_posts,slug,'.$post->id,
            'summary' => 'nullable|string|max:500',
            'content' => 'required|string|min:50',
            'image' => 'nullable|image|max:2048',
            'status' => 'required|in:draft,pending,published,archived',
            'category_id' => 'nullable|uuid|exists:categories,id',
            'tags' => 'nullable|string',
            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:320',
        ]);

        if (empty($data['slug'])) {
            $data['slug'] = Str::slug($data['title']);
        }

        if ($data['status'] === 'published' && ! $post->published_at) {
            $data['published_at'] = now();
        }

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('blog', 'public');
            // TASK-1873 — variantes WebP de la couverture, hors requete.
            ProcessImageVariants::forUpload('blog_cover', $data['image'] ?: null, $post->organization_id);
        }

        $post->update($data);

        if (isset($data['tags'])) {
            $post->tags()->syncWithPivotValues(
                $this->tagIdsFromInput($data['tags'], $post->organization_id),
                ['organization_id' => $post->organization_id]
            );
        }

        // TASK-1793 — la redirection porte l'Organization EFFECTIVE de l'article
        // apres enregistrement, et non celle d'avant : ce formulaire permet
        // justement de changer d'Organization. Sans ce parametre, on retombe
        // sur l'Organization par defaut, ou l'article qu'on vient d'enregistrer
        // peut etre invisible. `refresh()` relit la ligne ecrite, donc le slug
        // regenere par le hook `saving()` autant que l'Organization retenue.
        $post->refresh();

        return redirect()->route('admin.blog.edit', [
            'post' => $post,
            'organization_id' => $post->organization_id,
        ])->with('success', __('blog.updated'));
    }

    public function updateStatus(Request $request, BlogPost $post): RedirectResponse
    {
        $request->validate(['status' => 'required|in:draft,pending,published,archived']);

        if ($request->status === 'published' && ! $post->published_at) {
            $post->published_at = now();
        }

        $post->status = $request->status;
        $post->save();

        return back()->with('success', __('blog.status_updated'));
    }

    public function destroy(BlogPost $post): RedirectResponse
    {
        $post->delete();

        return back()->with('success', __('blog.deleted'));
    }

    /** @return array<int, string> */
    private function tagIdsFromInput(?string $input, string $organizationId): array
    {
        $tagIds = [];
        $seenSlugs = [];

        foreach (explode(',', (string) $input) as $rawName) {
            $name = trim(preg_replace('/^#+/', '', trim($rawName)) ?? '');
            $slug = Str::slug($name);

            if ($name === '' || $slug === '' || isset($seenSlugs[$slug])) {
                continue;
            }

            $seenSlugs[$slug] = true;
            $tagIds[] = Tag::firstOrCreate(
                ['slug' => $slug, 'organization_id' => $organizationId],
                ['name' => $name, 'slug' => $slug]
            )->id;

            if (count($tagIds) >= 10) {
                break;
            }
        }

        return $tagIds;
    }

    public function previewMarkdown(Request $request): JsonResponse
    {
        $request->validate(['content' => 'required|string']);

        $converter = new CommonMarkConverter;
        $converter->getEnvironment()->addExtension(new GithubFlavoredMarkdownExtension);

        $html = $converter->convert($request->content);

        return response()->json(['html' => (string) $html]);
    }
}
