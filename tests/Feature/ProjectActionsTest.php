<?php

namespace Tests\Feature;

use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectActionsTest extends TestCase
{
    use RefreshDatabase;

    private const int TELEGRAM_ID = 817523376;

    private const array HEADERS = ['X-Telegram-Init-Data' => 'x'];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);
        });
    }

    private function user(int $telegramId = self::TELEGRAM_ID): User
    {
        return User::create(['name' => 'Вадим', 'telegram_id' => $telegramId, 'first_name' => 'Вадим']);
    }

    private function subscribe(User $user, SiteTier $tier): void
    {
        Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'manual',
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays(10),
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

    public function test_failed_generation_is_retried_for_free_and_queued(): void
    {
        $project = $this->project($this->user(), ['status' => ProjectStatus::FAILED, 'generation_error' => 'timeout', 'regenerations_count' => 1]);

        $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('project.id', $project->id)
            ->assertJsonPath('project.status', 'pending');

        $project->refresh();
        $this->assertSame(ProjectStatus::PENDING, $project->status);
        $this->assertNull($project->generation_error);
        $this->assertSame(1, $project->regenerations_count);
        Queue::assertPushed(GenerateSiteJob::class, fn (GenerateSiteJob $job) => $job->project->is($project));
    }

    public function test_regeneration_limit_is_enforced_with_422(): void
    {
        $project = $this->project($this->user());

        $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)->assertOk();
        $project->update(['status' => ProjectStatus::COMPLETED]);

        $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['message']);

        Queue::assertPushed(GenerateSiteJob::class, 1);
        $this->assertSame(1, $project->fresh()->regenerations_count);
    }

    public function test_site_that_is_generating_cannot_be_restarted(): void
    {
        $project = $this->project($this->user(), ['status' => ProjectStatus::GENERATING]);

        $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Queue::assertNothingPushed();
    }

    public function test_foreign_project_cannot_be_regenerated_or_upgraded(): void
    {
        $owner = $this->user(1);
        $this->subscribe($this->user(), SiteTier::PREMIUM);
        $foreign = $this->project($owner, ['status' => ProjectStatus::FAILED]);

        $this->postJson("/api/projects/{$foreign->id}/regenerate", [], self::HEADERS)->assertNotFound();
        $this->postJson("/api/projects/{$foreign->id}/upgrade", [], self::HEADERS)->assertNotFound();

        $this->assertSame(ProjectStatus::FAILED, $foreign->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_actions_require_init_data(): void
    {
        $this->app->forgetInstance(TelegramInitDataService::class);
        $this->mock(TelegramInitDataService::class, fn ($mock) => $mock->shouldReceive('validate')->andReturn(null));
        $project = $this->project($this->user(), ['status' => ProjectStatus::FAILED]);

        $this->postJson("/api/projects/{$project->id}/regenerate")->assertUnauthorized();
        $this->postJson('/api/projects/999999/upgrade')->assertUnauthorized();
        Queue::assertNothingPushed();
    }

    public function test_upgrade_regenerates_on_users_higher_tier(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::BASIC]);

        $this->postJson("/api/projects/{$project->id}/upgrade", [], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('project.tier', 'premium')
            ->assertJsonPath('project.regenerations.used', 1);

        $this->assertSame(SiteTier::PREMIUM, $project->fresh()->tier);
        Queue::assertPushed(GenerateSiteJob::class);
    }

    public function test_upgrade_without_higher_user_tier_is_refused(): void
    {
        $project = $this->project($this->user());

        $this->postJson("/api/projects/{$project->id}/upgrade", [], self::HEADERS)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        Queue::assertNothingPushed();
    }

    public function test_tier_can_be_raised_to_any_available_level(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::BASIC]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'standard'], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('project.tier', 'standard')
            ->assertJsonPath('project.status', 'pending')
            ->assertJsonPath('project.regenerations.used', 1);

        $this->assertSame(SiteTier::STANDARD, $project->fresh()->tier);
        Queue::assertPushed(GenerateSiteJob::class, 1);
        $this->assertDatabaseHas('analytics_events', ['type' => AnalyticsEventType::SITE_UPGRADED->value, 'project_id' => $project->id]);
    }

    public function test_tier_can_be_lowered_and_costs_one_regeneration(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'standard'], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('project.tier', 'standard')
            ->assertJsonPath('project.regenerations.used', 1);

        $this->assertSame(SiteTier::STANDARD, $project->fresh()->tier);
        Queue::assertPushed(GenerateSiteJob::class, 1);
        $this->assertDatabaseHas('analytics_events', ['type' => AnalyticsEventType::SITE_DOWNGRADED->value, 'project_id' => $project->id]);
    }

    public function test_tier_change_respects_regeneration_limit(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM, 'regenerations_count' => 100]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'basic'], self::HEADERS)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame(SiteTier::PREMIUM, $project->fresh()->tier);
        Queue::assertNothingPushed();
    }

    public function test_failed_site_changes_tier_for_free(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM, 'status' => ProjectStatus::FAILED, 'regenerations_count' => 100]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'standard'], self::HEADERS)->assertOk();

        $this->assertSame(100, $project->fresh()->regenerations_count);
    }

    public function test_tier_above_users_or_same_or_unknown_is_refused(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD);
        $project = $this->project($user, ['tier' => SiteTier::STANDARD]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'premium'], self::HEADERS)->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'standard'], self::HEADERS)->assertStatus(422)->assertJsonPath('success', false);
        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'bogus'], self::HEADERS)->assertStatus(422)->assertJsonValidationErrors('tier');
        $this->postJson("/api/projects/{$project->id}/tier", [], self::HEADERS)->assertStatus(422)->assertJsonValidationErrors('tier');

        Queue::assertNothingPushed();
        $this->assertSame(0, $project->fresh()->regenerations_count);
    }

    public function test_foreign_project_tier_cannot_be_changed(): void
    {
        $foreign = $this->project($this->user(1));
        $this->subscribe($this->user(), SiteTier::PREMIUM);

        $this->postJson("/api/projects/{$foreign->id}/tier", ['tier' => 'standard'], self::HEADERS)->assertNotFound();

        Queue::assertNothingPushed();
    }

    public function test_generating_site_tier_cannot_be_changed(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->project($user, ['tier' => SiteTier::PREMIUM, 'status' => ProjectStatus::GENERATING]);

        $this->postJson("/api/projects/{$project->id}/tier", ['tier' => 'basic'], self::HEADERS)->assertStatus(422);

        Queue::assertNothingPushed();
    }

    public function test_actions_are_rate_limited_per_user(): void
    {
        $project = $this->project($this->user(), ['status' => ProjectStatus::FAILED]);

        for ($i = 0; $i < 5; $i++) {
            Project::whereKey($project->id)->update(['status' => ProjectStatus::FAILED]);
            $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)->assertOk();
        }

        $this->postJson("/api/projects/{$project->id}/regenerate", [], self::HEADERS)->assertStatus(429);
    }

    public function test_premium_site_changes_design_preset_in_one_tap_without_spending_regenerations(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->beautyProject($user, ['regenerations_count' => 2]);

        $this->postJson("/api/projects/{$project->id}/design-preset", ['preset' => 'neutral'], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('project.design.current', 'neutral');

        $project->refresh();
        $this->assertSame('neutral', $project->design_preset);
        $this->assertSame(ProjectTheme::MONO, $project->theme);
        $this->assertSame(2, $project->regenerations_count);
        $this->assertSame(ProjectStatus::COMPLETED, $project->status);
        Queue::assertNothingPushed();
        $this->assertDatabaseHas('analytics_events', ['type' => AnalyticsEventType::DESIGN_PRESET_CHANGED->value, 'project_id' => $project->id]);
    }

    public function test_design_preset_change_requires_premium_visible_tier(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD);
        $project = $this->beautyProject($user);

        $this->postJson("/api/projects/{$project->id}/design-preset", ['preset' => 'neutral'], self::HEADERS)
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('beauty', $project->fresh()->design_preset);
    }

    public function test_design_preset_outside_suggestions_or_unknown_is_refused(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $project = $this->beautyProject($user);

        $this->postJson("/api/projects/{$project->id}/design-preset", ['preset' => 'it'], self::HEADERS)->assertStatus(422);
        $this->postJson("/api/projects/{$project->id}/design-preset", ['preset' => 'neon'], self::HEADERS)->assertStatus(422);
        $this->postJson("/api/projects/{$project->id}/design-preset", [], self::HEADERS)->assertStatus(422)->assertJsonValidationErrors('preset');

        $this->assertSame('beauty', $project->fresh()->design_preset);
    }

    public function test_design_preset_of_foreign_or_unfinished_site_cannot_be_changed(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $owner = $this->user(1);
        $this->subscribe($owner, SiteTier::PREMIUM);
        $foreign = $this->beautyProject($owner);
        $generating = $this->beautyProject($user, ['status' => ProjectStatus::GENERATING]);

        $this->postJson("/api/projects/{$foreign->id}/design-preset", ['preset' => 'neutral'], self::HEADERS)->assertNotFound();
        $this->postJson("/api/projects/{$generating->id}/design-preset", ['preset' => 'neutral'], self::HEADERS)->assertStatus(422);

        $this->assertSame('beauty', $foreign->fresh()->design_preset);
        $this->assertSame('beauty', $generating->fresh()->design_preset);
    }

    private function beautyProject(User $user, array $overrides = []): Project
    {
        return $this->project($user, array_merge([
            'tier' => SiteTier::PREMIUM,
            'raw_data' => ['name_niche' => 'Анна, маникюр', 'services' => 'Покрытие', 'phone' => '+79991234567', 'city' => 'Москва'],
            'theme' => ProjectTheme::LAVENDER,
            'design_preset' => 'beauty',
        ], $overrides));
    }
}
