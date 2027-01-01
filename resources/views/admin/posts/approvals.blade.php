@extends('admin.layouts.app')

@section('title', 'Post Approval Queue')

@section('content')
    <div class="page-header d-print-none mb-3">
        <div class="row align-items-center">
            <div class="col">
                <h1 class="page-title fw-bold mb-0">Post Approval</h1>
                <div class="text-secondary small mt-1">Review posts submitted by team members before they go live or get scheduled.</div>
            </div>
        </div>
    </div>

    <ul class="nav nav-tabs mb-4">
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'pending' ? 'active fw-bold' : '' }}" href="{{ route('admin.posts.approvals.index', ['tab' => 'pending']) }}">
                Pending <span class="badge bg-warning text-dark ms-1">{{ $pendingCount }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'changes_requested' ? 'active fw-bold' : '' }}" href="{{ route('admin.posts.approvals.index', ['tab' => 'changes_requested']) }}">
                Changes Requested <span class="badge bg-danger-lt text-danger ms-1">{{ $changesCount }}</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $tab === 'approved' ? 'active fw-bold' : '' }}" href="{{ route('admin.posts.approvals.index', ['tab' => 'approved']) }}">
                Recently Approved <span class="badge bg-success-lt text-success ms-1">{{ $approvedCount }}</span>
            </a>
        </li>
    </ul>

    <div class="row g-3">
        @forelse($posts as $post)
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2 py-2.5">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            {!! $post->platform_badge !!}
                            <span class="fw-bold">{{ $post->account?->name ?? 'Unknown Account' }}</span>
                            @if($post->account?->username)
                                <span class="text-secondary small">@{{ $post->account->username }}</span>
                            @endif
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            @if($post->intended_action === 'publish_now')
                                <span class="badge bg-success-lt text-success">Publish Immediately</span>
                            @else
                                <span class="badge bg-azure-lt text-azure">
                                    Scheduled: {{ $post->scheduled_at?->format('d M Y, h:i A') }}
                                </span>
                            @endif
                            {!! $post->status_badge !!}
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between text-secondary small mb-3">
                            <span>
                                <i class="ti ti-user me-1"></i>
                                Submitted by <strong>{{ $post->submitter?->name ?? $post->user?->name ?? 'Team User' }}</strong>
                            </span>
                            <span>{{ $post->submitted_at?->diffForHumans() ?? $post->created_at?->diffForHumans() }}</span>
                        </div>

                        <div class="d-flex gap-3 align-items-start">
                            @if($post->first_media_url)
                                <img src="{{ $post->first_media_url }}" alt="Post Media" class="rounded-3 border object-fit-cover flex-shrink-0" style="width: 110px; height: 110px;">
                            @endif
                            <div class="flex-grow-1">
                                <div class="mb-1">{!! $post->post_type_badge !!}</div>
                                @if($post->title)
                                    <div class="fw-bold mb-1">{{ $post->title }}</div>
                                @endif
                                <div class="text-body small" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($post->content ?: $post->description, 260) }}</div>
                                @if($post->first_comment)
                                    <div class="text-secondary small mt-2 border-start ps-2">
                                        <strong>First Comment:</strong> {{ $post->first_comment }}
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if($post->review_note)
                            <div class="alert alert-{{ $post->status === \App\Models\ScheduledPost::STATUS_CHANGES_REQUESTED ? 'danger' : 'info' }} mt-3 mb-0 py-2 px-3 small">
                                <strong>Review Note ({{ $post->reviewer?->name ?? 'Reviewer' }}):</strong> {{ $post->review_note }}
                            </div>
                        @endif

                        @if($post->logs->isNotEmpty())
                            <details class="mt-3">
                                <summary class="small text-secondary cursor-pointer">Activity Log ({{ $post->logs->count() }})</summary>
                                <div class="mt-2 border-top pt-2 small">
                                    @foreach($post->logs as $log)
                                        <div class="d-flex justify-content-between py-0.5">
                                            <span>
                                                <span class="badge bg-{{ $log->action_color }}-lt text-{{ $log->action_color }} me-1">{{ $log->action_label }}</span>
                                                by {{ $log->actor?->name ?? 'System' }}
                                                @if($log->note) — <em>{{ $log->note }}</em> @endif
                                            </span>
                                            <span class="text-secondary">{{ $log->created_at?->format('d M, h:i A') }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </div>

                    @if($post->status === \App\Models\ScheduledPost::STATUS_PENDING_APPROVAL)
                        <div class="card-footer d-flex align-items-center justify-content-between gap-2 flex-wrap">
                            <a href="{{ route('admin.posts.schedule.edit', $post) }}" class="btn btn-sm btn-outline-secondary">
                                <i class="ti ti-edit me-1"></i>Edit
                            </a>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#rejectModal-{{ $post->id }}">
                                    <i class="ti ti-x me-1"></i>Request Changes
                                </button>
                                <form action="{{ route('admin.posts.approvals.approve', $post) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-success">
                                        <i class="ti ti-check me-1"></i>Approve
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Request Changes Modal --}}
                        <div class="modal fade" id="rejectModal-{{ $post->id }}" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <form action="{{ route('admin.posts.approvals.reject', $post) }}" method="POST" class="modal-content">
                                    @csrf
                                    <div class="modal-header">
                                        <h5 class="modal-title">Request Changes</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <label class="form-label required">Feedback / Reason for Creator</label>
                                        <textarea name="review_note" class="form-control" rows="3" required placeholder="Explain what needs to be changed..."></textarea>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-danger">Send Back for Changes</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card border-0 shadow-sm p-5 text-center text-secondary">
                    <i class="ti ti-checks fs-1 d-block mb-2 opacity-50"></i>
                    No posts in this queue right now.
                </div>
            </div>
        @endforelse
    </div>

    @if($posts->hasPages())
        <div class="mt-4">{{ $posts->links() }}</div>
    @endif
@endsection
