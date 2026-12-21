<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\AiJob;
use App\Models\CreditTransaction;
use App\Models\Plan;
use App\Models\Project;
use App\Models\StorytellingStyle;
use App\Models\User;
use App\Models\VisualStyle;
use App\Services\Ai\AiQuotaService;
use App\Services\Auth\GoogleAuthService;
use App\Services\Auth\OtpService;
use App\Services\Billing\CreditWalletService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CreditWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_seeder_and_plans_api_include_video_credits_and_free_voice_quota(): void
    {
        $this->seed(PlanSeeder::class);

        $this->assertDatabaseHas('plans', [
            'code' => 'free',
            'voice_chars_per_cycle' => 3000,
            'included_video_credits' => 30,
        ]);
        $this->assertDatabaseHas('plans', [
            'code' => 'basic',
            'voice_chars_per_cycle' => 50000,
            'included_video_credits' => 150,
        ]);
        $this->assertDatabaseHas('plans', [
            'code' => 'pro',
            'voice_chars_per_cycle' => 120000,
            'included_video_credits' => 400,
        ]);

        $this->getJson('/api/v1/plans')
            ->assertOk()
            ->assertJsonPath('plans.0.code', 'free')
            ->assertJsonPath('plans.0.included_video_credits', 30)
            ->assertJsonPath('plans.0.voice_chars_per_cycle', 3000)
            ->assertJsonPath('plans.1.included_video_credits', 150)
            ->assertJsonPath('plans.2.included_video_credits', 400);
    }

    public function test_verify_email_and_google_signup_grant_30_free_trial_credits_once(): void
    {
        $this->seed(PlanSeeder::class);
        Mail::fake();

        $user = User::factory()->unverified()->create([
            'email' => 'newcreator@example.com',
        ]);

        app(OtpService::class)->send($user->email, OtpService::PURPOSE_REGISTER, $user->id);
        /** @var OtpMail|null $sentMail */
        $sentMail = Mail::sent(OtpMail::class)->first();
        $this->assertNotNull($sentMail);
        $otp = $sentMail->otp;

        $this->postJson('/api/v1/auth/verify-email', [
            'email' => $user->email,
            'otp' => $otp,
        ])->assertOk();

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 30,
            'usable_credits' => 0,
        ]);
        $this->assertDatabaseHas('credit_transactions', [
            'type' => 'FREE_TRIAL_GRANT',
            'plan_credits_change' => 30,
            'plan_credits_after' => 30,
            'unique_key' => "free_trial_grant_user_{$user->id}",
        ]);

        // Re-running GoogleAuthService on the same email must NOT double-grant 30 credits
        $googleService = app(GoogleAuthService::class);
        $googleService->findOrCreateUser([
            'email_verified' => true,
            'google_id' => 'google-123',
            'email' => $user->email,
            'name' => 'Creator',
        ]);

        $this->assertDatabaseHas('credit_wallets', [
            'user_id' => $user->id,
            'plan_credits' => 30,
        ]);
        $this->assertSame(1, CreditTransaction::where('type', 'FREE_TRIAL_GRANT')->count());

        // /api/v1/me exposes split wallet fields + available_credits
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.wallet.plan_credits', 30)
            ->assertJsonPath('user.wallet.usable_credits', 0)
            ->assertJsonPath('user.wallet.available_credits', 30)
            ->assertJsonPath('user.wallet.video_credits_per_shot', 10);

        // Situation 2: Free user is no longer blocked at Step 7 (Voice TTS)
        $voiceQuota = app(AiQuotaService::class)->ensureCanGenerateVoice($user, 500);
        $this->assertSame(3000, $voiceQuota['limit']);
        $this->assertSame(3000, $voiceQuota['remaining']);
    }

    public function test_plan_upgrade_preserves_purchased_credits_and_batch_reserve_commit_release(): void
    {
        $this->seed(PlanSeeder::class);
        $walletService = app(CreditWalletService::class);

        $user = User::factory()->create();
        $walletService->grantFreeTrialCredits($user);
        $walletService->addPurchasedCredits($user, 100, null, 'topup-100');

        // Situation 1 & 6: Upgrade to Pro (400) preserves 100 usable_credits
        $proPlan = Plan::where('code', 'pro')->firstOrFail();
        $wallet = $walletService->grantPlanCredits($user, $proPlan, 'PLAN_UPGRADE', 'upgrade-pro-1');

        $this->assertSame(400, (int) $wallet->plan_credits);
        $this->assertSame(100, (int) $wallet->usable_credits);
        $this->assertSame(500, $wallet->availableCredits());
        $this->assertDatabaseHas('credit_transactions', [
            'wallet_id' => $wallet->id,
            'type' => 'PLAN_UPGRADE',
            'plan_credits_after' => 400,
            'usable_credits_after' => 100,
            'unique_key' => 'upgrade-pro-1',
        ]);
        $this->assertDatabaseHas('user_quotas', [
            'user_id' => $user->id,
            'current_plan_id' => $proPlan->id,
        ]);

        // Test priority deduction: reset plan_credits to 25 and usable_credits to 20 -> total 45
        $wallet->update(['plan_credits' => 25, 'usable_credits' => 20]);

        // Situation 3: 45 credits for 10 requested shots -> allowed 4 shots (40 credits), 6 skipped
        $allowance = $walletService->calculateBatchAllowance($user, 10, 10);
        $this->assertSame(45, $allowance['available_credits']);
        $this->assertSame(4, $allowance['allowed_shots']);
        $this->assertSame(6, $allowance['skipped_shots']);
        $this->assertSame(40, $allowance['required_credits']);

        // Create an AiJob to attach the reservation
        $visualStyle = VisualStyle::create(['name' => 'Style', 'style_prompt' => 'style', 'sort_order' => 1, 'is_active' => true]);
        $storyStyle = StorytellingStyle::create(['name' => 'Story', 'narration_prompt' => 'story', 'sort_order' => 1, 'is_active' => true]);
        $project = Project::create([
            'user_id' => $user->id,
            'project_type' => 'Novel',
            'title' => 'Test Project',
            'genre' => 'Drama',
            'visual_style_id' => $visualStyle->id,
            'storytelling_style_id' => $storyStyle->id,
            'target_language' => 'vi',
            'aspect_ratio' => '16:9',
            'status' => 'draft',
        ]);
        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'job_type' => 'generate_videos',
            'subject_type' => 'episode',
            'subject_id' => 1,
            'status' => 'QUEUED',
            'progress' => 0,
            'payload_json' => ['shot_numbers' => [1, 2, 3, 4]],
        ]);

        // Reserve 40 credits -> takes all 25 plan_credits + 15 usable_credits
        $reservation = $walletService->reserveVideoCredits($user, $aiJob->id, 40);
        $wallet->refresh();
        $this->assertSame(0, (int) $wallet->plan_credits);
        $this->assertSame(25, (int) $wallet->held_plan_credits);
        $this->assertSame(5, (int) $wallet->usable_credits);
        $this->assertSame(15, (int) $wallet->held_credits);
        $this->assertSame(25, (int) $reservation->held_plan_amount);
        $this->assertSame(15, (int) $reservation->held_purchased_amount);

        // Situation 4: Shot 1 & Shot 2 succeed -> commit 20 credits (from held_plan first)
        $reservation = $walletService->commitVideoShot($reservation, 10, 'commit-shot-1');
        $reservation = $walletService->commitVideoShot($reservation, 10, 'commit-shot-2');
        $wallet->refresh();
        $this->assertSame(5, (int) $wallet->held_plan_credits);
        $this->assertSame(15, (int) $wallet->held_credits);
        $this->assertSame(20, (int) $reservation->held_amount);

        // Shot 3 fails -> release remaining 20 credits back to plan_credits (+5) and usable_credits (+15)
        $reservation = $walletService->releaseVideoReservation($reservation);
        $wallet->refresh();
        $this->assertSame('released', $reservation->status);
        $this->assertSame(5, (int) $wallet->plan_credits);
        $this->assertSame(0, (int) $wallet->held_plan_credits);
        $this->assertSame(20, (int) $wallet->usable_credits);
        $this->assertSame(0, (int) $wallet->held_credits);
    }

    public function test_me_endpoint_auto_creates_default_free_plan_when_plans_table_is_empty(): void
    {
        $this->assertSame(0, Plan::count());

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('user.ai_quota.plan_code', 'free')
            ->assertJsonPath('user.project_quota.plan_code', 'free')
            ->assertJsonPath('user.project_quota.max_active_projects', 1);

        $this->assertDatabaseHas('plans', ['code' => 'free']);
        $this->assertDatabaseHas('user_quotas', ['user_id' => $user->id]);
    }
}
