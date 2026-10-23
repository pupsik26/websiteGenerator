<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private const int TELEGRAM_ID = 817523376;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);
        });
    }

    private function user(int $telegramId = self::TELEGRAM_ID): User
    {
        return User::create(['name' => 'Вадим', 'telegram_id' => $telegramId, 'first_name' => 'Вадим']);
    }

    private function subscribe(User $user, SiteTier $tier, int $daysFromNow = 10): void
    {
        Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'manual',
            'status' => SubscriptionStatus::ACTIVE,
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

    private function addViews(Project $project, string $date, int $views): void
    {
        DB::table('project_daily_views')->insert(['project_id' => $project->id, 'date' => $date, 'views' => $views]);
    }

    private function profile()
    {
        return $this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'x']);
    }

    public function test_profile_requires_init_data(): void
    {
        $this->app->forgetInstance(TelegramInitDataService::class);
        $this->mock(TelegramInitDataService::class, fn ($mock) => $mock->shouldReceive('validate')->andReturn(null));

        $this->getJson('/api/profile')->assertUnauthorized();
        $this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'forged'])->assertUnauthorized();
    }

    public function test_unknown_user_gets_empty_basic_profile(): void
    {
        $this->profile()
            ->assertOk()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonPath('subscription', null)
            ->assertJsonPath('limits.sites_used', 0)
            ->assertJsonPath('limits.sites_max', 1)
            ->assertJsonPath('projects', []);
    }

    public function test_profile_shows_only_own_sites(): void
    {
        $user = $this->user();
        $mine = $this->project($user);
        $this->project($this->user(1), ['raw_data' => ['name_niche' => 'Чужой сайт']]);

        $this->profile()
            ->assertOk()
            ->assertJsonCount(1, 'projects')
            ->assertJsonPath('projects.0.id', $mine->id)
            ->assertJsonMissing(['name' => 'Чужой сайт']);
    }

    public function test_basic_profile_has_total_views_only_and_status_data(): void
    {
        $project = $this->project($this->user());
        $this->addViews($project, now()->subDays(40)->toDateString(), 7);
        $this->addViews($project, now()->toDateString(), 3);

        $this->profile()
            ->assertOk()
            ->assertJsonPath('projects.0.status', 'completed')
            ->assertJsonPath('projects.0.status_label', 'Завершён')
            ->assertJsonPath('projects.0.status_color', 'green')
            ->assertJsonPath('projects.0.url', route('site.show', $project->slug))
            ->assertJsonPath('projects.0.views.total', 10)
            ->assertJsonPath('projects.0.views.daily', null)
            ->assertJsonPath('projects.0.actions.can_open', true)
            ->assertJsonPath('projects.0.actions.can_regenerate', true)
            ->assertJsonPath('projects.0.actions.can_upgrade', false)
            ->assertJsonPath('projects.0.actions.upgrade_to', null);
    }

    public function test_profile_lists_available_tiers_and_tier_choices_per_site(): void
    {
        $this->profile()->assertOk()->assertJsonCount(1, 'available_tiers')->assertJsonPath('available_tiers.0.tier', 'basic');

        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $this->project($user, ['tier' => SiteTier::PREMIUM]);

        $this->profile()
            ->assertOk()
            ->assertJsonPath('available_tiers.0.tier', 'basic')
            ->assertJsonPath('available_tiers.1.tier', 'standard')
            ->assertJsonPath('available_tiers.2.label', 'Pro')
            ->assertJsonPath('projects.0.actions.can_change_tier', true)
            ->assertJsonPath('projects.0.actions.change_tier_is_free', false)
            ->assertJsonCount(2, 'projects.0.actions.tier_choices')
            ->assertJsonPath('projects.0.actions.tier_choices.0.tier', 'basic')
            ->assertJsonPath('projects.0.actions.tier_choices.1.tier', 'standard');
    }

    public function test_tier_change_is_hidden_when_no_repeats_left_or_no_other_tier(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $this->project($user, ['tier' => SiteTier::PREMIUM, 'regenerations_count' => 100]);

        $this->profile()->assertJsonPath('projects.0.actions.can_change_tier', false);

        Project::query()->delete();
        Subscription::query()->delete();
        $this->project($user);

        $this->profile()->assertJsonPath('projects.0.actions.can_change_tier', false);
    }

    public function test_basic_user_gets_hint_without_upgrade_button(): void
    {
        $this->project($this->user());

        $hint = $this->profile()->assertJsonPath('projects.0.actions.can_upgrade', false)->json('projects.0.actions.upgrade_hint');

        $this->assertStringContainsString('Бизнес', $hint);
    }

    public function test_paid_profile_has_daily_views_for_last_14_days_and_subscription_end(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD, 10);
        $project = $this->project($user, ['tier' => SiteTier::STANDARD]);
        $this->addViews($project, now()->toDateString(), 5);
        $this->addViews($project, now()->subDays(30)->toDateString(), 2);

        $response = $this->profile()
            ->assertOk()
            ->assertJsonPath('tier', 'standard')
            ->assertJsonPath('subscription.is_active', true)
            ->assertJsonPath('limits.sites_max', 5)
            ->assertJsonPath('projects.0.views.total', 7)
            ->assertJsonCount(14, 'projects.0.views.daily');

        $this->assertSame(5, collect($response->json('projects.0.views.daily'))->sum('views'));
        $this->assertNotNull($response->json('subscription.ends_at'));
    }

    public function test_site_below_user_tier_can_be_upgraded(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $this->project($user, ['tier' => SiteTier::BASIC]);

        $this->profile()
            ->assertJsonPath('projects.0.visible_tier', 'basic')
            ->assertJsonPath('projects.0.actions.can_upgrade', true)
            ->assertJsonPath('projects.0.actions.upgrade_to', 'premium')
            ->assertJsonPath('projects.0.actions.upgrade_to_label', 'Pro');
    }

    public function test_upgrade_is_unavailable_when_regenerations_are_exhausted(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD);
        $this->project($user, ['tier' => SiteTier::BASIC, 'regenerations_count' => 3]);

        $this->profile()
            ->assertJsonPath('projects.0.regenerations.left', 0)
            ->assertJsonPath('projects.0.actions.can_upgrade', false)
            ->assertJsonPath('projects.0.actions.can_regenerate', false);
    }

    public function test_failed_site_can_be_retried_and_generating_site_is_flagged(): void
    {
        $user = $this->user();
        $this->project($user, ['status' => ProjectStatus::FAILED, 'regenerations_count' => 1]);
        $this->project($user, ['status' => ProjectStatus::GENERATING]);

        $this->profile()
            ->assertJsonPath('has_generating', true)
            ->assertJsonPath('projects.1.status_color', 'red')
            ->assertJsonPath('projects.1.url', null)
            ->assertJsonPath('projects.1.actions.can_retry', true)
            ->assertJsonPath('projects.0.actions.can_retry', false)
            ->assertJsonPath('projects.0.actions.can_regenerate', false);
    }

    public function test_expired_subscription_hides_retry_for_higher_tier_site(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM, -30);
        $this->project($user, ['tier' => SiteTier::PREMIUM, 'status' => ProjectStatus::FAILED]);

        $this->profile()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonPath('projects.0.actions.can_retry', false);
    }

    public function test_premium_site_card_offers_design_variants_with_current_marked(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::PREMIUM);
        $this->project($user, [
            'tier' => SiteTier::PREMIUM,
            'raw_data' => ['name_niche' => 'Анна, маникюр', 'services' => 'Покрытие', 'phone' => '+79991234567', 'city' => 'Москва'],
            'design_preset' => 'beauty',
        ]);

        $design = $this->profile()->assertOk()->json('projects.0.design');

        $this->assertSame('beauty', $design['current']);
        $this->assertSame('Нежный салон', $design['current_label']);
        $this->assertGreaterThanOrEqual(3, count($design['options']));
        $this->assertLessThanOrEqual(5, count($design['options']));
        $this->assertSame(['beauty', true], [$design['options'][0]['key'], $design['options'][0]['is_current']]);
        $this->assertContains('neutral', array_column($design['options'], 'key'));
        $this->assertSame(['bg', 'text', 'accent', 'cta'], array_keys($design['options'][0]['colors']));
        $this->assertSame('Playfair Display', $design['options'][0]['font']);
    }

    public function test_design_block_is_absent_below_premium_visible_tier(): void
    {
        $user = $this->user();
        $this->subscribe($user, SiteTier::STANDARD);
        $this->project($user, ['tier' => SiteTier::PREMIUM, 'design_preset' => 'beauty']);

        $this->profile()->assertOk()->assertJsonPath('projects.0.design', null);
    }
}
