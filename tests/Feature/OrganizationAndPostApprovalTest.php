<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Organization;
use App\Models\ScheduledPost;
use App\Models\ScheduledPostLog;
use App\Models\User;
use App\Services\MetaPublishingService;
use App\Services\YouTubePublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class OrganizationAndPostApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_org_owner_automatically_gets_organization_and_can_manage_team_members(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_CORPORATES,
        ]);

        $this->assertNotNull($owner->organization_id);
        $this->assertTrue($owner->isOrgOwner());
        $this->assertTrue($owner->orgCanManageTeam());

        $account1 = Account::create([
            'user_id' => $owner->id,
            'organization_id' => $owner->organization_id,
            'name' => 'Acme Main FB',
            'account_type' => Account::TYPE_FACEBOOK,
            'meta_account_id' => 'fb_acme_1',
            'access_token' => 'tok1',
            'is_active' => true,
        ]);

        $account2 = Account::create([
            'user_id' => $owner->id,
            'organization_id' => $owner->organization_id,
            'name' => 'Acme Secondary IG',
            'account_type' => Account::TYPE_INSTAGRAM,
            'meta_account_id' => 'ig_acme_2',
            'access_token' => 'tok2',
            'is_active' => true,
        ]);

        $res = $this->actingAs($owner)->post(route('admin.team.store'), [
            'name' => 'Ravi Creator',
            'email' => 'ravi@acme.com',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'status' => User::STATUS_ACTIVE,
            'org_can_create_posts' => '1',
            'org_can_manage_engagement' => '1',
            'account_scope' => 'specific',
            'org_allowed_account_ids' => [$account1->id],
        ]);

        $res->assertRedirect(route('admin.team.index'));

        $member = User::where('email', 'ravi@acme.com')->first();
        $this->assertNotNull($member);
        $this->assertSame(User::ROLE_ORG_USER, $member->role);
        $this->assertSame($owner->organization_id, $member->organization_id);
        $this->assertTrue($member->isOrgMember());
        $this->assertTrue($member->orgCanCreatePosts());
        $this->assertFalse($member->orgCanApprovePosts());
        $this->assertFalse($member->orgCanPublishDirectly());
        $this->assertTrue($member->requiresPostApproval());
        $this->assertSame([$account1->id], $member->org_allowed_account_ids);

        // Accessible accounts scoped to account1 only
        $accessibleIds = Account::accessibleTo($member)->pluck('id')->toArray();
        $this->assertSame([$account1->id], $accessibleIds);
        $this->assertNotContains($account2->id, $accessibleIds);
    }

    public function test_normal_user_without_direct_publish_submits_to_pending_approval_and_never_calls_publish_api(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_USER]);
        $account = Account::create([
            'user_id' => $owner->id,
            'organization_id' => $owner->organization_id,
            'name' => 'Corp FB Page',
            'account_type' => Account::TYPE_FACEBOOK,
            'meta_account_id' => 'fb_corp_1',
            'access_token' => 'tok1',
            'is_active' => true,
        ]);

        $creator = User::factory()->create([
            'role' => User::ROLE_ORG_USER,
            'organization_id' => $owner->organization_id,
            'org_can_create_posts' => true,
            'org_can_approve_posts' => false,
            'org_can_publish_directly' => false,
        ]);

        $metaMock = Mockery::mock(MetaPublishingService::class);
        $metaMock->shouldNotReceive('publish');
        $this->app->instance(MetaPublishingService::class, $metaMock);

        $ytMock = Mockery::mock(YouTubePublishingService::class);
        $ytMock->shouldNotReceive('publish');
        $this->app->instance(YouTubePublishingService::class, $ytMock);

        // Click "Publish Immediately" -> must still go to STATUS_PENDING_APPROVAL
        $res = $this->actingAs($creator)->post(route('admin.posts.schedule.store'), [
            'account_ids' => [$account->id],
            'post_type' => 'text',
            'content' => 'Immediate launch announcement!',
            'publish_mode' => 'now',
        ]);

        $res->assertRedirect(route('admin.posts.schedule'));

        $post = ScheduledPost::latest('id')->first();
        $this->assertNotNull($post);
        $this->assertSame(ScheduledPost::STATUS_PENDING_APPROVAL, $post->status);
        $this->assertSame('publish_now', $post->intended_action);
        $this->assertSame($creator->id, $post->submitted_by);
        $this->assertSame($owner->organization_id, $post->organization_id);

        $this->assertDatabaseHas('scheduled_post_logs', [
            'scheduled_post_id' => $post->id,
            'actor_id' => $creator->id,
            'action' => ScheduledPostLog::ACTION_SUBMITTED,
        ]);

        // Creator without org_can_approve_posts gets 403 on approvals queue & approve action
        $this->actingAs($creator)->get(route('admin.posts.approvals.index'))->assertStatus(403);
        $this->actingAs($creator)->post(route('admin.posts.approvals.approve', $post))->assertStatus(403);
    }

    public function test_approver_can_approve_and_reject_posts_and_cross_org_access_is_blocked(): void
    {
        $ownerA = User::factory()->create(['role' => User::ROLE_USER]);
        $accountA = Account::create([
            'user_id' => $ownerA->id,
            'organization_id' => $ownerA->organization_id,
            'name' => 'Org A Page',
            'account_type' => Account::TYPE_FACEBOOK,
            'meta_account_id' => 'fb_a_1',
            'access_token' => 'tok_a',
            'is_active' => true,
        ]);

        $creatorA = User::factory()->create([
            'role' => User::ROLE_ORG_USER,
            'organization_id' => $ownerA->organization_id,
            'org_can_create_posts' => true,
            'org_can_publish_directly' => false,
        ]);

        $approverA = User::factory()->create([
            'role' => User::ROLE_ORG_USER,
            'organization_id' => $ownerA->organization_id,
            'org_can_approve_posts' => true,
        ]);

        // Future scheduled post waiting approval
        $post1 = ScheduledPost::create([
            'user_id' => $creatorA->id,
            'organization_id' => $ownerA->organization_id,
            'account_id' => $accountA->id,
            'platform' => Account::TYPE_FACEBOOK,
            'post_type' => 'text',
            'content' => 'Future scheduled post',
            'scheduled_at' => now()->addDay(),
            'status' => ScheduledPost::STATUS_PENDING_APPROVAL,
            'intended_action' => 'schedule',
            'submitted_by' => $creatorA->id,
            'submitted_at' => now(),
        ]);

        $post2 = ScheduledPost::create([
            'user_id' => $creatorA->id,
            'organization_id' => $ownerA->organization_id,
            'account_id' => $accountA->id,
            'platform' => Account::TYPE_FACEBOOK,
            'post_type' => 'text',
            'content' => 'Post needing changes',
            'scheduled_at' => now()->addDays(2),
            'status' => ScheduledPost::STATUS_PENDING_APPROVAL,
            'intended_action' => 'schedule',
            'submitted_by' => $creatorA->id,
            'submitted_at' => now(),
        ]);

        // Approver A views queue
        $this->actingAs($approverA)
            ->get(route('admin.posts.approvals.index'))
            ->assertStatus(200)
            ->assertSee('Org A Page')
            ->assertSee('Future scheduled post');

        // Approver A approves post1 -> becomes STATUS_SCHEDULED
        $this->actingAs($approverA)
            ->post(route('admin.posts.approvals.approve', $post1))
            ->assertRedirect(route('admin.posts.approvals.index'));

        $post1->refresh();
        $this->assertSame(ScheduledPost::STATUS_SCHEDULED, $post1->status);
        $this->assertSame($approverA->id, $post1->reviewed_by);

        // Approver A rejects post2 with review_note -> becomes STATUS_CHANGES_REQUESTED
        $this->actingAs($approverA)
            ->post(route('admin.posts.approvals.reject', $post2), [
                'review_note' => 'Please fix the hashtag spelling.',
            ])
            ->assertRedirect(route('admin.posts.approvals.index'));

        $post2->refresh();
        $this->assertSame(ScheduledPost::STATUS_CHANGES_REQUESTED, $post2->status);
        $this->assertSame('Please fix the hashtag spelling.', $post2->review_note);

        // Tamper-lock: Creator A edits approved post1 -> resets back to STATUS_PENDING_APPROVAL
        $this->actingAs($creatorA)
            ->put(route('admin.posts.schedule.update', $post1), [
                'post_type' => 'text',
                'content' => 'Creator altered caption after approval',
                'publish_mode' => 'schedule',
                'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect(route('admin.posts.schedule'));

        $post1->refresh();
        $this->assertSame(ScheduledPost::STATUS_PENDING_APPROVAL, $post1->status);
        $this->assertNull($post1->reviewed_by);

        // Cross-org isolation: Org B owner cannot approve/reject Org A post or edit Org A team member
        $ownerB = User::factory()->create(['role' => User::ROLE_USER]);
        $this->actingAs($ownerB)->post(route('admin.posts.approvals.approve', $post1))->assertStatus(403);
        $this->actingAs($ownerB)->get(route('admin.team.edit', $creatorA))->assertStatus(403);
    }

    public function test_team_member_inherits_billing_owners_plan_features_and_ai_quota(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_USER,
            'can_use_ai' => true,
            'ai_token_quota' => 5000,
            'ai_tokens_used' => 0,
        ]);

        $member = User::factory()->create([
            'role' => User::ROLE_ORG_USER,
            'organization_id' => $owner->organization_id,
            'can_use_ai' => false, // should inherit from owner
            'ai_token_quota' => 100,
        ]);

        $this->assertTrue($member->canUseAi());
        $this->assertFalse($member->hasExceededAiQuota());

        $member->recordAiTokenUsage(5000);
        $owner->refresh();
        $this->assertSame(5000, (int) $owner->ai_tokens_used);
        $this->assertTrue($member->hasExceededAiQuota());
    }
}
