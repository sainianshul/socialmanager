@extends('admin.layouts.app')

@section('title', 'Add Team Member')

@section('content')
    <div class="page-header d-print-none mb-3">
        <div class="row align-items-center">
            <div class="col">
                <h1 class="page-title fw-bold mb-0">Add Team Member</h1>
                <div class="text-secondary small mt-1">Create a team user inside your organization and configure their permissions.</div>
            </div>
            <div class="col-auto">
                <a href="{{ route('admin.team.index') }}" class="btn btn-outline-secondary">
                    <i class="ti ti-arrow-left me-1"></i>Back to Team
                </a>
            </div>
        </div>
    </div>

    <form action="{{ route('admin.team.store') }}" method="POST" class="card border-0 shadow-sm">
        @csrf
        <div class="card-body p-4">
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-label required">Full Name</label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Email Address</label>
                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">Phone Number</label>
                    <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone') }}">
                    @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Password</label>
                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" required>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Confirm Password</label>
                    <input type="password" name="password_confirmation" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label required">Status</label>
                    <select name="status" class="form-select">
                        <option value="{{ \App\Models\User::STATUS_ACTIVE }}" {{ old('status', 1) == 1 ? 'selected' : '' }}>Active</option>
                        <option value="{{ \App\Models\User::STATUS_BLOCKED }}" {{ old('status') == 2 ? 'selected' : '' }}>Blocked</option>
                    </select>
                </div>
            </div>

            <hr class="my-4">
            <h4 class="fw-bold mb-3">Team Permissions</h4>
            <div class="row g-3 mb-4">
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_create_posts" value="1" {{ old('org_can_create_posts', true) ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Create &amp; Schedule Posts</span>
                        <small class="d-block text-secondary">Use New Post, Festival Studio &amp; drafts.</small>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_approve_posts" value="1" {{ old('org_can_approve_posts') ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Approval Post (Review Queue)</span>
                        <small class="d-block text-secondary">Approve or request changes on pending posts.</small>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_publish_directly" value="1" {{ old('org_can_publish_directly') ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Direct Publish (Bypass Approval)</span>
                        <small class="d-block text-secondary">If off, all posts go to Pending Approval.</small>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_manage_accounts" value="1" {{ old('org_can_manage_accounts') ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Manage Accounts</span>
                        <small class="d-block text-secondary">Connect/disconnect FB, IG &amp; YT channels.</small>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_manage_engagement" value="1" {{ old('org_can_manage_engagement', true) ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Manage Comments &amp; Auto-DM</span>
                        <small class="d-block text-secondary">Reply to comments and configure Auto-DM.</small>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch p-3 border rounded-3">
                        <input class="form-check-input" type="checkbox" name="org_can_manage_team" value="1" {{ old('org_can_manage_team') ? 'checked' : '' }}>
                        <span class="form-check-label fw-semibold">Manage Team Users</span>
                        <small class="d-block text-secondary">Add/edit normal users in this organization.</small>
                    </label>
                </div>
            </div>

            <hr class="my-4">
            <h4 class="fw-bold mb-2">Social Account Access Scope</h4>
            <div class="d-flex gap-4 mb-3">
                <label class="form-check">
                    <input class="form-check-input" type="radio" name="account_scope" value="all" {{ old('account_scope', 'all') === 'all' ? 'checked' : '' }} onchange="document.getElementById('specific-accounts-box').classList.add('d-none')">
                    <span class="form-check-label fw-semibold">All Organization Accounts</span>
                </label>
                <label class="form-check">
                    <input class="form-check-input" type="radio" name="account_scope" value="specific" {{ old('account_scope') === 'specific' ? 'checked' : '' }} onchange="document.getElementById('specific-accounts-box').classList.remove('d-none')">
                    <span class="form-check-label fw-semibold">Specific Accounts Only</span>
                </label>
            </div>

            <div id="specific-accounts-box" class="row g-2 {{ old('account_scope') === 'specific' ? '' : 'd-none' }}">
                @forelse($accounts as $acc)
                    <div class="col-md-4">
                        <label class="form-check p-2 border rounded-2">
                            <input class="form-check-input" type="checkbox" name="org_allowed_account_ids[]" value="{{ $acc->id }}">
                            <span class="form-check-label">{{ $acc->name }}</span>
                        </label>
                    </div>
                @empty
                    <div class="col-12 text-secondary small">No social accounts connected to your organization yet.</div>
                @endforelse
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('admin.team.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary px-4">Create Team Member</button>
        </div>
    </form>
@endsection
