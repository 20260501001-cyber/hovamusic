<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Splits\SplitRejected;
use App\Domain\Splits\TrackSplits;
use App\Domain\Users\Impersonation;
use App\Enums\SplitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\StoreTrackSplitRequest;
use App\Models\TrackSplit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gelir paylaşımı: gelen davetler, aldığın ve verdiğin paylar.
 */
class SplitController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('panel.splits.index', [
            'invites' => TrackSplit::query()
                ->where('status', SplitStatus::Pending)
                ->where('email_hash', TrackSplit::hash($user->email))
                ->whereNull('recipient_id')
                ->with(['track.release', 'owner'])
                ->latest('id')
                ->get(),
            'incoming' => TrackSplit::query()
                ->where('recipient_id', $user->id)
                ->where('status', SplitStatus::Accepted)
                ->with(['track.release', 'owner'])
                ->latest('id')
                ->get(),
            'outgoing' => TrackSplit::query()
                ->where('owner_id', $user->id)
                ->whereIn('status', [SplitStatus::Pending, SplitStatus::Accepted])
                ->with(['track.release', 'recipient'])
                ->latest('id')
                ->get(),
        ]);
    }

    public function store(StoreTrackSplitRequest $request, TrackSplits $splits, Impersonation $impersonation): RedirectResponse
    {
        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        try {
            $splits->invite($request->user(), $request->track(), $request->string('email')->toString(), (string) $request->input('share_pct'));
        } catch (SplitRejected $e) {
            return back()->withErrors(['split' => $e->getMessage()], 'split')->withInput();
        }

        return back()->with('flash', __('splits.flash.invited'));
    }

    public function accept(Request $request, TrackSplit $split, TrackSplits $splits, Impersonation $impersonation): RedirectResponse
    {
        return $this->answer($request, $split, $splits, $impersonation, true);
    }

    public function decline(Request $request, TrackSplit $split, TrackSplits $splits, Impersonation $impersonation): RedirectResponse
    {
        return $this->answer($request, $split, $splits, $impersonation, false);
    }

    public function end(Request $request, TrackSplit $split, TrackSplits $splits, Impersonation $impersonation): RedirectResponse
    {
        abort_unless($request->user()->can('end', $split), 404);

        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        try {
            $splits->end($split);
        } catch (SplitRejected $e) {
            return back()->withErrors(['split' => $e->getMessage()], 'split');
        }

        return back()->with('flash', __('splits.flash.ended'));
    }

    private function answer(Request $request, TrackSplit $split, TrackSplits $splits, Impersonation $impersonation, bool $accept): RedirectResponse
    {
        abort_unless($request->user()->can('answer', $split), 404);

        if ($impersonation->active()) {
            return back()->with('flash', __('panel.impersonation.blocked'));
        }

        try {
            $splits->answer($split, $request->user(), $accept);
        } catch (SplitRejected $e) {
            return back()->withErrors(['split' => $e->getMessage()], 'split');
        }

        return back()->with('flash', $accept ? __('splits.flash.accepted') : __('splits.flash.declined'));
    }
}
