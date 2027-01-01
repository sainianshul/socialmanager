<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A. organizations Table
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('client_type', 30)->default('business');
            $table->boolean('require_post_approval')->default(true);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        // B. users Table Additions
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('role')->constrained('organizations')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->after('organization_id')->constrained('users')->nullOnDelete();
            $table->boolean('org_can_manage_team')->default(false)->after('can_access_system');
            $table->boolean('org_can_manage_accounts')->default(false)->after('org_can_manage_team');
            $table->boolean('org_can_create_posts')->default(true)->after('org_can_manage_accounts');
            $table->boolean('org_can_approve_posts')->default(false)->after('org_can_create_posts');
            $table->boolean('org_can_publish_directly')->default(false)->after('org_can_approve_posts');
            $table->boolean('org_can_manage_engagement')->default(true)->after('org_can_publish_directly');
            $table->json('org_allowed_account_ids')->nullable()->after('org_can_manage_engagement');
        });

        // C. organization_id Scope on Existing Client Tables
        foreach (['accounts', 'auto_dm_rules', 'user_brandings', 'leader_strips'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('organization_id')->nullable()->after('user_id')->constrained('organizations')->nullOnDelete();
            });
        }

        // D. Review & Approval Columns + organization_id on scheduled_posts
        Schema::table('scheduled_posts', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('user_id')->constrained('organizations')->nullOnDelete();
            $table->string('intended_action', 20)->default('schedule')->after('status');
            $table->foreignId('submitted_by')->nullable()->after('intended_action')->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable()->after('submitted_by');
            $table->foreignId('reviewed_by')->nullable()->after('submitted_at')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->text('review_note')->nullable()->after('reviewed_at');
            $table->foreignId('updated_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
        });

        // E. scheduled_post_logs Table
        Schema::create('scheduled_post_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('scheduled_post_id')->constrained('scheduled_posts')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Backfill existing ROLE_USER (3) clients with an Organization
        $now = now();
        $owners = DB::table('users')->where('role', 3)->whereNull('deleted_at')->get();
        foreach ($owners as $owner) {
            $orgId = DB::table('organizations')->insertGetId([
                'owner_id' => $owner->id,
                'name' => $owner->name ?: ('Organization #' . $owner->id),
                'client_type' => $owner->client_type ?? 'business',
                'require_post_approval' => true,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('users')->where('id', $owner->id)->update(['organization_id' => $orgId]);

            foreach (['accounts', 'scheduled_posts', 'auto_dm_rules', 'user_brandings', 'leader_strips'] as $tableName) {
                DB::table($tableName)->where('user_id', $owner->id)->whereNull('organization_id')->update([
                    'organization_id' => $orgId,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_post_logs');

        Schema::table('scheduled_posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn(['intended_action', 'submitted_at', 'reviewed_at', 'review_note']);
        });

        foreach (['accounts', 'auto_dm_rules', 'user_brandings', 'leader_strips'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('organization_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn([
                'org_can_manage_team',
                'org_can_manage_accounts',
                'org_can_create_posts',
                'org_can_approve_posts',
                'org_can_publish_directly',
                'org_can_manage_engagement',
                'org_allowed_account_ids',
            ]);
        });

        Schema::dropIfExists('organizations');
    }
};
