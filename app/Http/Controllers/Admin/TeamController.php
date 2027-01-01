<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index()
    {
        $actor = $this->authorizeTeamManager();

        $members = User::where('organization_id', $actor->effectiveOrganizationId())
            ->where('role', User::ROLE_ORG_USER)
            ->latest()
            ->paginate(15);

        $orgAccounts = Account::where('organization_id', $actor->effectiveOrganizationId())
            ->orderBy('name')
            ->get(['id', 'name', 'account_type'])
            ->keyBy('id');

        return view('admin.team.index', compact('members', 'orgAccounts'));
    }

    public function create()
    {
        $actor = $this->authorizeTeamManager();

        $accounts = Account::where('organization_id', $actor->effectiveOrganizationId())
            ->orderBy('name')
            ->get();

        return view('admin.team.create', compact('accounts'));
    }

    public function store(Request $request)
    {
        $actor = $this->authorizeTeamManager();
        $orgId = $actor->effectiveOrganizationId();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:25',
            'password' => 'required|string|min:6|confirmed',
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_BLOCKED])],
            'account_scope' => 'required|in:all,specific',
            'org_allowed_account_ids' => 'nullable|array',
            'org_allowed_account_ids.*' => 'integer',
        ]);

        $allowedAccountIds = null;
        if ($validated['account_scope'] === 'specific') {
            $validIds = Account::where('organization_id', $orgId)->pluck('id')->toArray();
            $allowedAccountIds = array_values(array_intersect(
                array_map('intval', $validated['org_allowed_account_ids'] ?? []),
                $validIds
            ));
        }

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_ORG_USER,
            'organization_id' => $orgId,
            'created_by_user_id' => $actor->id,
            'client_type' => $actor->billingOwner()->client_type ?? User::CLIENT_TYPE_BUSINESS,
            'status' => (int) $validated['status'],
            'created_by' => User::CREATED_BY_ADMIN,
            'org_can_manage_team' => $request->boolean('org_can_manage_team'),
            'org_can_manage_accounts' => $request->boolean('org_can_manage_accounts'),
            'org_can_create_posts' => $request->boolean('org_can_create_posts'),
            'org_can_approve_posts' => $request->boolean('org_can_approve_posts'),
            'org_can_publish_directly' => $request->boolean('org_can_publish_directly'),
            'org_can_manage_engagement' => $request->boolean('org_can_manage_engagement'),
            'org_allowed_account_ids' => $allowedAccountIds,
        ]);

        return redirect()->route('admin.team.index')
            ->with('success', 'Team member created successfully.');
    }

    public function edit(User $member)
    {
        $actor = $this->authorizeTeamManager();
        $this->authorizeMember($actor, $member);

        $accounts = Account::where('organization_id', $actor->effectiveOrganizationId())
            ->orderBy('name')
            ->get();

        return view('admin.team.edit', compact('member', 'accounts'));
    }

    public function update(Request $request, User $member)
    {
        $actor = $this->authorizeTeamManager();
        $this->authorizeMember($actor, $member);
        $orgId = $actor->effectiveOrganizationId();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($member->id)],
            'phone' => 'nullable|string|max:25',
            'password' => 'nullable|string|min:6|confirmed',
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_BLOCKED])],
            'account_scope' => 'required|in:all,specific',
            'org_allowed_account_ids' => 'nullable|array',
            'org_allowed_account_ids.*' => 'integer',
        ]);

        $allowedAccountIds = null;
        if ($validated['account_scope'] === 'specific') {
            $validIds = Account::where('organization_id', $orgId)->pluck('id')->toArray();
            $allowedAccountIds = array_values(array_intersect(
                array_map('intval', $validated['org_allowed_account_ids'] ?? []),
                $validIds
            ));
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'status' => (int) $validated['status'],
            'org_can_manage_team' => $request->boolean('org_can_manage_team'),
            'org_can_manage_accounts' => $request->boolean('org_can_manage_accounts'),
            'org_can_create_posts' => $request->boolean('org_can_create_posts'),
            'org_can_approve_posts' => $request->boolean('org_can_approve_posts'),
            'org_can_publish_directly' => $request->boolean('org_can_publish_directly'),
            'org_can_manage_engagement' => $request->boolean('org_can_manage_engagement'),
            'org_allowed_account_ids' => $allowedAccountIds,
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $member->update($data);

        return redirect()->route('admin.team.index')
            ->with('success', "Permissions updated for {$member->name}.");
    }

    public function toggleStatus(User $member)
    {
        $actor = $this->authorizeTeamManager();
        $this->authorizeMember($actor, $member);

        $member->status = $member->isActive() ? User::STATUS_BLOCKED : User::STATUS_ACTIVE;
        $member->save();

        $label = $member->isActive() ? 'activated' : 'blocked';

        return redirect()->route('admin.team.index')
            ->with('success', "{$member->name} has been {$label}.");
    }

    private function authorizeTeamManager(): User
    {
        $user = auth()->user();

        if (!$user || !$user->isClientSide() || !$user->orgCanManageTeam() || !$user->effectiveOrganizationId()) {
            abort(403, 'You do not have permission to manage organization team members.');
        }

        return $user;
    }

    private function authorizeMember(User $actor, User $member): void
    {
        if (!$member->isOrgMember() || $member->organization_id !== $actor->effectiveOrganizationId()) {
            abort(403, 'Unauthorized access to this team member.');
        }
    }
}
