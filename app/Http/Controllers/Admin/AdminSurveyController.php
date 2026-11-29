<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loop;
use App\Models\LoopPoll;
use App\Models\LoopPollOption;
use App\Models\Organization;
use App\Services\Loops\LoopPollService;
use App\Services\Loops\PollException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * TASK-1913 C9 — les Sondages de toutes les Organizations, pour le SuperAdmin :
 * voir (resultats deplies), corriger, clore ou rouvrir, supprimer. Filtres
 * Organization puis Boucle, comme `/admin/roadmap`.
 *
 * Garde : le groupe `/admin` (`AdminMiddleware`, `is_admin`).
 */
class AdminSurveyController extends Controller
{
    public function __construct(private readonly LoopPollService $sondages) {}

    public function index(Request $request): View
    {
        $organizationId = $request->string('organization_id')->toString();
        $loopId = $request->string('loop_id')->toString();

        $polls = LoopPoll::query()
            ->with(['loop.organization', 'creator'])
            ->withCount('votes')
            ->when($organizationId !== '', fn ($q) => $q->where('organization_id', $organizationId))
            ->when($loopId !== '', fn ($q) => $q->where('loop_id', $loopId))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        // Les resultats de TOUTE la page en deux requetes, jamais par sondage.
        $ids = $polls->getCollection()->pluck('id');
        $options = LoopPollOption::query()->whereIn('poll_id', $ids)->orderBy('position')->get()->groupBy('poll_id');
        $voix = DB::table('loop_poll_vote_options')
            ->join('loop_poll_votes', 'loop_poll_votes.id', '=', 'loop_poll_vote_options.vote_id')
            ->whereIn('loop_poll_votes.poll_id', $ids)
            ->selectRaw('loop_poll_vote_options.option_id, count(*) as total')
            ->groupBy('loop_poll_vote_options.option_id')
            ->pluck('total', 'option_id');

        return view('admin.surveys.index', [
            'polls' => $polls,
            'options' => $options,
            'voix' => $voix,
            'organizations' => Organization::orderBy('name')->get(['id', 'name']),
            'loops' => Loop::query()
                ->when($organizationId !== '', fn ($q) => $q->where('organization_id', $organizationId))
                ->orderBy('name')
                ->get(['id', 'name']),
            'organizationId' => $organizationId,
            'loopId' => $loopId,
        ]);
    }

    public function update(Request $request, string $poll): RedirectResponse
    {
        $sondage = LoopPoll::findOrFail($poll);

        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:2000'],
            'selection_type' => ['sometimes', 'string'],
            'options' => ['sometimes', 'array', 'max:'.LoopPoll::MAX_OPTIONS],
            'options.*' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->sondages->adminUpdate(
                $sondage,
                $data['question'],
                $data['description'] ?? null,
                $request->has('options') ? ($data['selection_type'] ?? null) : null,
                $request->has('options') ? array_values($data['options'] ?? []) : null,
            );
        } catch (PollException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', __('admin.surveys_updated'));
    }

    public function close(Request $request, string $poll): RedirectResponse
    {
        $this->sondages->adminClose($request->user(), LoopPoll::findOrFail($poll));

        return back()->with('success', __('admin.surveys_closed'));
    }

    public function reopen(string $poll): RedirectResponse
    {
        $this->sondages->adminReopen(LoopPoll::findOrFail($poll));

        return back()->with('success', __('admin.surveys_reopened'));
    }

    public function destroy(string $poll): RedirectResponse
    {
        $this->sondages->adminDelete(LoopPoll::findOrFail($poll));

        return back()->with('success', __('admin.surveys_deleted'));
    }
}
