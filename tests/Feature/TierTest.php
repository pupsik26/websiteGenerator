<?php

namespace Tests\Feature;

use App\DTO\ProjectData;
use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Exceptions\TierLimitException;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ProjectService;
use App\Services\TierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TierTest extends TestCase
{
    use RefreshDatabase;

    private int $nextTelegramId = 1000;

    private function user(): User
    {
        return User::create(['name' => 'Иван', 'telegram_id' => $this->nextTelegramId++, 'first_name' => 'Иван']);
    }

    private function subscribe(User $user, SiteTier $tier, int $daysFromNow, SubscriptionStatus $status = SubscriptionStatus::ACTIVE): Subscription
    {
        return Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'manual',
            'status' => $status,
            'current_period_end' => now()->addDays($daysFromNow),
        ]);
    }

    private function project(User $user, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'user_id' => $user->id,
            'slug' => 'site-'.uniqid(),
            'raw_data' => ['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'],
            'theme' => ProjectTheme::MIDNIGHT,
            'layout' => ['hero', 'services', 'about', 'contacts'],
            'status' => ProjectStatus::COMPLETED,
        ], $overrides));
    }

    private function tiers(): TierService
    {
        return app(TierService::class);
    }

    public function test_user_without_subscription_is_basic(): void
    {
        $this->assertSame(SiteTier::BASIC, $this->tiers()->userTier($this->user()));
    }

    public function test_user_tier_is_highest_active_subscription(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD, 10);
        $this->subscribe($user, SiteTier::PREMIUM, 10);

        $this->assertSame(SiteTier::PREMIUM, $this->tiers()->userTier($user));
    }

    public function test_tier_is_kept_during_grace_period_and_lost_after_it(): void
    {
        config(['billing.grace_days' => 7]);
        $inGrace = $this->user();
        $this->subscribe($inGrace, SiteTier::PREMIUM, -3);
        $expired = $this->user();
        $this->subscribe($expired, SiteTier::PREMIUM, -8);

        $this->assertSame(SiteTier::PREMIUM, $this->tiers()->userTier($inGrace));
        $this->assertSame(SiteTier::BASIC, $this->tiers()->userTier($expired));
    }

    public function test_canceled_subscription_works_until_period_end_but_expired_status_does_not(): void
    {
        $canceled = $this->user();
        $this->subscribe($canceled, SiteTier::STANDARD, 5, SubscriptionStatus::CANCELED);
        $expired = $this->user();
        $this->subscribe($expired, SiteTier::STANDARD, 5, SubscriptionStatus::EXPIRED);

        $this->assertSame(SiteTier::STANDARD, $this->tiers()->userTier($canceled));
        $this->assertSame(SiteTier::BASIC, $this->tiers()->userTier($expired));
    }

    public function test_test_tier_applies_to_everyone_and_never_lowers_a_subscription(): void
    {
        config(['billing.test_tier' => 'standard']);
        $plain = $this->user();
        $premium = $this->user();
        $this->subscribe($premium, SiteTier::PREMIUM, 10);

        $this->assertSame(SiteTier::STANDARD, $this->tiers()->userTier($plain));
        $this->assertSame(SiteTier::PREMIUM, $this->tiers()->userTier($premium));
    }

    public function test_invalid_test_tier_is_ignored(): void
    {
        config(['billing.test_tier' => 'gold']);

        $this->assertSame(SiteTier::BASIC, $this->tiers()->userTier($this->user()));
    }

    public function test_visible_tier_follows_subscription_without_regenerating_site(): void
    {
        $user = $this->user();
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM]);
        $subscription = $this->subscribe($user, SiteTier::PREMIUM, 10);

        $this->assertSame(SiteTier::PREMIUM, $project->fresh()->visibleTier());
        $this->assertFalse($project->fresh()->showsWatermark());

        $subscription->update(['current_period_end' => now()->subDays(8)]);
        $this->assertSame(SiteTier::BASIC, $project->fresh()->visibleTier());
        $this->assertTrue($project->fresh()->showsWatermark());

        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'premium', 'days' => 30])->assertSuccessful();
        $this->assertSame(SiteTier::PREMIUM, $project->fresh()->visibleTier());
    }

    public function test_visible_tier_is_not_above_project_tier(): void
    {
        $user = $this->user();
        $project = $this->project($user, ['tier' => SiteTier::BASIC]);
        $this->subscribe($user, SiteTier::PREMIUM, 10);

        $this->assertSame(SiteTier::BASIC, $project->fresh()->visibleTier());
    }

    public function test_grant_command_creates_manual_subscription(): void
    {
        $user = $this->user();

        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'standard', 'days' => 30])->assertSuccessful();

        $subscription = Subscription::firstOrFail();
        $this->assertSame('manual', $subscription->provider);
        $this->assertSame(SiteTier::STANDARD, $subscription->tier);
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $subscription->current_period_end->timestamp, 5);
        $this->assertSame(SiteTier::STANDARD, $this->tiers()->userTier($user));
    }

    public function test_repeated_grant_extends_running_subscription(): void
    {
        $user = $this->user();
        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'premium', 'days' => 10]);
        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'premium', 'days' => 5]);

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertEqualsWithDelta(now()->addDays(15)->timestamp, Subscription::first()->current_period_end->timestamp, 5);
    }

    public function test_repeated_grant_revives_expired_subscription_from_today(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM, -40, SubscriptionStatus::EXPIRED)->update(['canceled_at' => now()->subDays(41)]);

        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'premium', 'days' => 30])->assertSuccessful();

        $subscription = Subscription::firstOrFail();
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertNull($subscription->canceled_at);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $subscription->current_period_end->timestamp, 5);
    }

    public function test_grant_command_rejects_bad_arguments(): void
    {
        $user = $this->user();

        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'basic', 'days' => 30])->assertFailed();
        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'gold', 'days' => 30])->assertFailed();
        $this->artisan('billing:grant', ['telegram_id' => $user->telegram_id, 'tier' => 'standard', 'days' => 0])->assertFailed();
        $this->artisan('billing:grant', ['telegram_id' => 999999, 'tier' => 'standard', 'days' => 30])->assertFailed();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_basic_user_can_create_only_one_site(): void
    {
        Queue::fake();
        $user = $this->user();
        $service = app(ProjectService::class);
        $data = ProjectData::fromArray(['name_niche' => 'Иван', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва']);

        $project = $service->createProject($data, $user);

        $this->assertSame(SiteTier::BASIC, $project->tier);
        $this->expectException(TierLimitException::class);
        $service->createProject($data, $user);
    }

    public function test_failed_site_does_not_occupy_a_slot(): void
    {
        Queue::fake();
        $user = $this->user();
        $this->project($user, ['status' => ProjectStatus::FAILED]);

        $project = app(ProjectService::class)->createProject(
            ProjectData::fromArray(['name_niche' => 'Иван', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва']),
            $user,
        );

        $this->assertSame(2, Project::count());
        $this->assertSame(SiteTier::BASIC, $project->tier);
    }

    public function test_site_limits_grow_with_tier(): void
    {
        Queue::fake();
        $service = app(ProjectService::class);
        $data = ProjectData::fromArray(['name_niche' => 'Иван', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва']);
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD, 10);

        for ($i = 0; $i < 5; $i++) {
            $service->createProject($data, $user);
        }

        $this->assertSame(SiteTier::STANDARD, Project::first()->tier);
        $this->expectException(TierLimitException::class);
        $service->createProject($data, $user);
    }

    public function test_regeneration_is_limited_per_site(): void
    {
        Queue::fake();
        $project = $this->project($this->user());
        $service = app(ProjectService::class);

        $service->regenerate($project);
        $this->assertSame(1, $project->fresh()->regenerations_count);
        $this->assertSame(ProjectStatus::PENDING, $project->fresh()->status);
        Queue::assertPushed(GenerateSiteJob::class);

        $project->update(['status' => ProjectStatus::COMPLETED]);
        $this->expectException(TierLimitException::class);
        $service->regenerate($project->fresh());
    }

    public function test_retry_of_failed_site_is_free(): void
    {
        Queue::fake();
        $project = $this->project($this->user(), ['status' => ProjectStatus::FAILED, 'regenerations_count' => 1]);

        app(ProjectService::class)->regenerate($project);

        $this->assertSame(1, $project->fresh()->regenerations_count);
        $this->assertSame(ProjectStatus::PENDING, $project->fresh()->status);
    }

    public function test_regeneration_is_refused_after_subscription_ended(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM]);

        $this->expectExceptionObject(TierLimitException::subscriptionEnded());
        app(ProjectService::class)->regenerate($project);
    }

    public function test_upgrade_regenerates_on_new_tier_counts_in_limit_and_records_event(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->project($user);
        $this->subscribe($user, SiteTier::PREMIUM, 30);

        app(ProjectService::class)->upgrade($project);

        $project->refresh();
        $this->assertSame(SiteTier::PREMIUM, $project->tier);
        $this->assertSame(1, $project->regenerations_count);
        $this->assertSame(ProjectStatus::PENDING, $project->status);
        Queue::assertPushed(GenerateSiteJob::class);
        $this->assertDatabaseHas('analytics_events', [
            'type' => AnalyticsEventType::SITE_UPGRADED->value,
            'project_id' => $project->id,
        ]);
    }

    public function test_upgrade_without_higher_tier_is_refused(): void
    {
        Queue::fake();
        $user = $this->user();
        $project = $this->project($user, ['tier' => SiteTier::STANDARD]);
        $this->subscribe($user, SiteTier::STANDARD, 30);

        $this->expectExceptionObject(TierLimitException::alreadyAtTier());
        app(ProjectService::class)->upgrade($project);
    }

    public function test_upgrade_respects_regeneration_limit(): void
    {
        Queue::fake();
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD, 30);
        $limit = $this->tiers()->settings(SiteTier::STANDARD)->maxRegenerations;
        $project = $this->project($user, ['regenerations_count' => $limit]);

        $this->expectExceptionObject(TierLimitException::regenerationsLimit($limit));
        app(ProjectService::class)->upgrade($project);
    }
}
