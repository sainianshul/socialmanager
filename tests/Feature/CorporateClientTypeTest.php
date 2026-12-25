<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Festival;
use App\Models\FestivalTemplate;
use App\Models\PoliticalParty;
use App\Models\ScheduledPost;
use App\Models\User;
use App\Models\UserBranding;
use Database\Seeders\FestivalSeeder;
use Database\Seeders\PoliticalPartySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorporateClientTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_user_with_corporates_client_type(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Acme Corp Admin',
            'email' => 'acme@example.com',
            'phone' => '9876501234',
            'password' => 'Secret123!',
            'password_confirmation' => 'Secret123!',
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_CORPORATES,
            'status' => User::STATUS_ACTIVE,
        ]);

        $response->assertRedirect(route('admin.users.index'));

        $corporate = User::where('email', 'acme@example.com')->first();
        $this->assertNotNull($corporate);
        $this->assertSame(User::CLIENT_TYPE_CORPORATES, $corporate->client_type);
        $this->assertTrue($corporate->isCorporateClient());
        $this->assertFalse($corporate->showsPoliticalHeaders());
        $this->assertSame('Corporates', $corporate->client_type_name);
    }

    public function test_corporates_user_sees_studio_without_political_leader_headers(): void
    {
        $this->seed(PoliticalPartySeeder::class);
        $this->seed(FestivalSeeder::class);

        $corporate = User::factory()->create([
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_CORPORATES,
        ]);

        $response = $this->actingAs($corporate)->get(route('admin.festival-studio.index'));

        $response->assertStatus(200);
        $response->assertSee('Festival Studio');
        $response->assertSee('My Photo &amp; Ribbon', false);
        $response->assertSee('Schedule Post');
        $response->assertDontSee('id="panel-inspector-tab-header"', false);
        $response->assertDontSee('id="panel-inspector-pane-header"', false);
        $response->assertDontSee('id="panel-strip-id"', false);
    }

    public function test_politician_user_still_sees_political_leader_headers(): void
    {
        $this->seed(PoliticalPartySeeder::class);
        $this->seed(FestivalSeeder::class);

        $politician = User::factory()->create([
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_POLITICIAN,
        ]);

        $response = $this->actingAs($politician)->get(route('admin.festival-studio.index'));

        $response->assertStatus(200);
        $response->assertSee('id="panel-inspector-tab-header"', false);
        $response->assertSee('id="panel-inspector-pane-header"', false);
    }

    public function test_corporates_user_branding_hides_party_and_strips_and_clears_party_on_save(): void
    {
        $this->seed(PoliticalPartySeeder::class);
        $party = PoliticalParty::first();

        $corporate = User::factory()->create([
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_CORPORATES,
        ]);

        $indexRes = $this->actingAs($corporate)->get(route('admin.branding.index'));
        $indexRes->assertStatus(200);
        $indexRes->assertSee('value="corporates"', false);
        $indexRes->assertSee('bs-nav-link d-none" id="tab-party-btn"', false);
        $indexRes->assertSee('bs-nav-link text-decoration-none d-none" id="nav-strips-link"', false);

        $updateRes = $this->actingAs($corporate)->post(route('admin.branding.update'), [
            'display_name' => 'Acme Technologies Pvt Ltd',
            'designation' => 'Enterprise Solutions',
            'client_type' => User::CLIENT_TYPE_CORPORATES,
            'party_id' => $party?->id,
        ]);

        $updateRes->assertRedirect();
        $branding = UserBranding::where('user_id', $corporate->id)->first();
        $this->assertNotNull($branding);
        $this->assertSame(User::CLIENT_TYPE_CORPORATES, $branding->client_type);
        $this->assertNull($branding->party_id);

        // Direct leader-strips route is blocked for corporate accounts
        $this->actingAs($corporate)
            ->get(route('admin.leader-strips.index'))
            ->assertStatus(403);
    }

    public function test_corporates_user_can_compose_and_quick_schedule_without_political_headers(): void
    {
        $this->seed(PoliticalPartySeeder::class);
        $this->seed(FestivalSeeder::class);

        $corporate = User::factory()->create([
            'role' => User::ROLE_USER,
            'client_type' => User::CLIENT_TYPE_CORPORATES,
        ]);

        $account = Account::create([
            'user_id' => $corporate->id,
            'name' => 'Acme Official Page',
            'account_type' => Account::TYPE_FACEBOOK,
            'meta_account_id' => 'fb_corp_101',
            'access_token' => 'fake_token',
            'is_active' => true,
        ]);

        $festival = Festival::first();
        $template = FestivalTemplate::where('festival_id', $festival->id)->first() ?? FestivalTemplate::first();

        $composeRes = $this->actingAs($corporate)->postJson(route('admin.festival-studio.compose'), [
            'template_id' => $template->id,
            'header_layout' => 'full_width_strip',
            'include_strip' => true,
            'candidate_name' => 'Acme Corp',
        ]);

        $composeRes->assertStatus(200);
        $composeRes->assertJson(['success' => true]);

        $scheduleRes = $this->actingAs($corporate)->postJson(route('admin.festival-studio.quick-schedule'), [
            'template_id' => $template->id,
            'festival_id' => $festival->id,
            'account_ids' => [$account->id],
            'schedule_date' => now()->addDay()->format('Y-m-d'),
            'schedule_time' => '09:30',
            'content' => 'Corporate festival greetings!',
            'header_layout' => 'full_width_strip',
            'include_strip' => true,
        ]);

        $scheduleRes->assertStatus(200);
        $scheduleRes->assertJson(['success' => true]);
        $this->assertDatabaseHas('scheduled_posts', [
            'user_id' => $corporate->id,
            'festival_id' => $festival->id,
        ]);
    }
}
