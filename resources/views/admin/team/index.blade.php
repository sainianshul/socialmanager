@extends('admin.layouts.app')

@section('title', 'Team Members')

@section('content')
    <div class="page-header d-print-none mb-3">
        <div class="row align-items-center">
            <div class="col">
                <h1 class="page-title fw-bold mb-0">Team Members</h1>
                <div class="text-secondary small mt-1">Manage users in your organization, toggle their permissions, and assign social accounts.</div>
            </div>
            <div class="col-auto">
                <a href="{{ route('admin.team.create') }}" class="btn btn-primary rounded-pill px-4">
                    <i class="ti ti-user-plus me-1.5"></i>Add Team Member
                </a>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Permissions</th>
                        <th>Account Access</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($members as $member)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    {!! $member->avatar_html !!}
                                    <div>
                                        <div class="fw-semibold">{{ $member->name }}</div>
                                        <div class="text-secondary small">{{ $member->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    @if($member->org_can_manage_accounts)
                                        <span class="badge badge-outline text-azure">Accounts</span>
                                    @endif
                                    @if($member->org_can_create_posts)
                                        <span class="badge badge-outline text-blue">Create Posts</span>
                                    @endif
                                    @if($member->org_can_approve_posts)
                                        <span class="badge badge-outline text-warning">Approve Posts</span>
                                    @endif
                                    @if($member->org_can_publish_directly)
                                        <span class="badge badge-outline text-success">Direct Publish</span>
                                    @endif
                                    @if($member->org_can_manage_engagement)
                                        <span class="badge badge-outline text-pink">Engagement</span>
                                    @endif
                                    @if($member->org_can_manage_team)
                                        <span class="badge badge-outline text-purple">Manage Team</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if(is_null($member->org_allowed_account_ids))
                                    <span class="badge bg-teal-lt text-teal">All Organization Accounts</span>
                                @elseif(count($member->org_allowed_account_ids) === 0)
                                    <span class="badge bg-danger-lt text-danger">No Accounts Assigned</span>
                                @else
                                    <span class="badge bg-azure-lt text-azure">{{ count($member->org_allowed_account_ids) }} Selected Account(s)</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge badge-outline text-{{ $member->status_color }}">
                                    <i class="{{ $member->status_icon }} me-1"></i>{{ $member->status_name }}
                                </span>
                            </td>
                            <td class="text-secondary small">
                                {{ $member->last_login_at ? $member->last_login_at->diffForHumans() : 'Never' }}
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('admin.team.edit', $member) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="ti ti-edit me-1"></i>Permissions
                                    </a>
                                    <form action="{{ route('admin.team.toggle-status', $member) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-{{ $member->isActive() ? 'danger' : 'success' }}">
                                            {{ $member->isActive() ? 'Block' : 'Activate' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="ti ti-users fs-1 d-block mb-2 opacity-50"></i>
                                No team members added yet. Click <strong>Add Team Member</strong> to invite your staff.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($members->hasPages())
            <div class="card-footer">
                {{ $members->links() }}
            </div>
        @endif
    </div>
@endsection
