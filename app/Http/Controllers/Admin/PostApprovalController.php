<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ScheduledPost;
use App\Models\ScheduledPostLog;
use App\Models\SystemActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MetaPublishingService;
use App\Services\YouTubePublishingService;
use Illuminate\Http\Request;

class PostApprovalController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->authorizeApprover();
        $tab = $request->get('tab', 'pending');

        $accessibleAccountIds = Account::accessibleTo($user)->pluck('id')->toArray();

        $baseQuery = ScheduledPost::with(['account', 'user', 'submitter', 'reviewer', 'logs.actor'])
            ->where('organization_id', $user->effectiveOrganizationId())
            ->whereIn('account_id', $accessibleAccountIds ?: [0]);

        $pendingCount = (clone $baseQuery)->where('status', ScheduledPost::STATUS_PENDING_APPROVAL)->count();
        $changesCount = (clone $baseQuery)->where('status', ScheduledPost::STATUS_CHANGES_REQUESTED)->count();
        $approvedCount = (clone $baseQuery)
            ->whereIn('status', [ScheduledPost::STATUS_SCHEDULED, ScheduledPost::STATUS_PUBLISHED])
            ->whereNotNull('reviewed_at')
            ->count();

        $postsQuery = clone $baseQuery;
        if ($tab === 'changes_requested') {
            $postsQuery->where('status', ScheduledPost::STATUS_CHANGES_REQUESTED)->latest('reviewed_at');
        } elseif ($tab === 'approved') {
            $postsQuery->whereIn('status', [ScheduledPost::STATUS_SCHEDULED, ScheduledPost::STATUS_PUBLISHED])
                ->whereNotNull('reviewed_at')
                ->latest('reviewed_at');
        } else {
            $tab = 'pending';
            $postsQuery->where('status', ScheduledPost::STATUS_PENDING_APPROVAL)->latest('submitted_at');
        }

        $posts = $postsQuery->paginate(12)->withQueryString();

        return view('admin.posts.approvals', compact(
            'posts',
            'tab',
            'pendingCount',
            'changesCount',
            'approvedCount'
        ));
    }

    public function approve(
        Request $request,
        ScheduledPost $scheduledPost,
        MetaPublishingService $publishingService,
        YouTubePublishingService $youtubePublishingService
    ) {
        $user = $this->authorizeApprover();
        $this->authorizePostForApproval($user, $scheduledPost);

        if ($scheduledPost->status !== ScheduledPost::STATUS_PENDING_APPROVAL) {
            return redirect()->back()->with('warning', 'This post is no longer pending approval.');
        }

        $note = $request->input('review_note');
        $isImmediate = $scheduledPost->intended_action === 'publish_now'
            || ($scheduledPost->scheduled_at && $scheduledPost->scheduled_at->lessThanOrEqualTo(now()));

        $scheduledPost->reviewed_by = $user->id;
        $scheduledPost->reviewed_at = now();
        $scheduledPost->review_note = $note;
        $scheduledPost->status = ScheduledPost::STATUS_SCHEDULED;
        if ($isImmediate) {
            $scheduledPost->scheduled_at = now();
        }
        $scheduledPost->save();

        $scheduledPost->recordLog(ScheduledPostLog::ACTION_APPROVED, $user->id, $note, [
            'intended_action' => $scheduledPost->intended_action,
            'immediate' => $isImmediate,
        ]);

        if ($isImmediate) {
            if ($scheduledPost->isYouTube() || $scheduledPost->account?->isYouTube()) {
                $result = $youtubePublishingService->publish($scheduledPost);
            } else {
                $result = $publishingService->publish($scheduledPost);
            }

            if ($result['success']) {
                $scheduledPost->recordLog(ScheduledPostLog::ACTION_PUBLISHED, $user->id);
                ActivityLogger::log(
                    SystemActivityLog::EVENT_POST_PUBLISH,
                    "Approved & published post #{$scheduledPost->id} to {$scheduledPost->account->name}",
                    SystemActivityLog::STATUS_SUCCESS,
                    ['post_id' => $scheduledPost->id],
                    $result,
                    null,
                    $scheduledPost->account_id,
                    $user->id
                );

                return redirect()->route('admin.posts.approvals.index')
                    ->with('success', "Post approved and published live to {$scheduledPost->account->name}!");
            }

            $scheduledPost->recordLog(ScheduledPostLog::ACTION_FAILED, $user->id, $result['message'] ?? 'Publish failed');

            return redirect()->route('admin.posts.approvals.index')
                ->with('warning', 'Post approved, but publishing failed: ' . ($result['message'] ?? 'Unknown error'));
        }

        return redirect()->route('admin.posts.approvals.index')
            ->with('success', "Post approved and scheduled for {$scheduledPost->scheduled_at->format('d M Y, h:i A')}.");
    }

    public function reject(Request $request, ScheduledPost $scheduledPost)
    {
        $user = $this->authorizeApprover();
        $this->authorizePostForApproval($user, $scheduledPost);

        if ($scheduledPost->status !== ScheduledPost::STATUS_PENDING_APPROVAL) {
            return redirect()->back()->with('warning', 'This post is no longer pending approval.');
        }

        $validated = $request->validate([
            'review_note' => 'required|string|max:1000',
        ]);

        $scheduledPost->update([
            'status' => ScheduledPost::STATUS_CHANGES_REQUESTED,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => $validated['review_note'],
        ]);

        $scheduledPost->recordLog(ScheduledPostLog::ACTION_CHANGES_REQUESTED, $user->id, $validated['review_note']);

        return redirect()->route('admin.posts.approvals.index')
            ->with('success', 'Changes requested. The creator has been notified with your feedback.');
    }

    private function authorizeApprover(): User
    {
        $user = auth()->user();
        if (!$user || !$user->isClientSide() || !$user->orgCanApprovePosts() || !$user->effectiveOrganizationId()) {
            abort(403, 'You do not have permission to approve posts.');
        }

        return $user;
    }

    private function authorizePostForApproval(User $user, ScheduledPost $post): void
    {
        if ($post->organization_id !== $user->effectiveOrganizationId()) {
            abort(403, 'Unauthorized access to this organization post.');
        }

        if (!Account::accessibleTo($user)->where('id', $post->account_id)->exists()) {
            abort(403, 'You do not have access to this social account.');
        }
    }
}
