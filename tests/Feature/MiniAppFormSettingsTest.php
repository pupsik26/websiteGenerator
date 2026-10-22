<?php

namespace Tests\Feature;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniAppFormSettingsTest extends TestCase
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

    private function settings()
    {
        return $this->getJson('/api/form-settings', ['X-Telegram-Init-Data' => 'x']);
    }

    private function subscribe(SiteTier $tier): void
    {
        $user = User::create(['name' => 'Вадим', 'telegram_id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);

        Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'manual',
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays(10),
        ]);
    }

    public function test_user_without_subscription_gets_basic_settings(): void
    {
        $this->settings()
            ->assertOk()
            ->assertJsonPath('tier', 'basic')
            ->assertJsonPath('ai_theme', false)
            ->assertJsonPath('experience', false)
            ->assertJsonPath('prices', false)
            ->assertJsonPath('reviews', false)
            ->assertJsonPath('coverage', false)
            ->assertJsonPath('photos', false)
            ->assertJsonCount(3, 'themes')
            ->assertJsonPath('themes.0.value', 'midnight');
    }

    public function test_standard_subscription_opens_paid_fields_and_six_themes(): void
    {
        $this->subscribe(SiteTier::STANDARD);

        $this->settings()
            ->assertOk()
            ->assertJsonPath('tier', 'standard')
            ->assertJsonPath('ai_theme', false)
            ->assertJsonPath('experience', true)
            ->assertJsonPath('prices', true)
            ->assertJsonPath('reviews', true)
            ->assertJsonPath('coverage', true)
            ->assertJsonPath('photos', true)
            ->assertJsonPath('max_work_photos', 6)
            ->assertJsonCount(6, 'themes');
    }

    public function test_premium_tier_allows_ai_theme(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->settings()
            ->assertOk()
            ->assertJsonPath('tier', 'premium')
            ->assertJsonPath('tier_label', 'Сложный')
            ->assertJsonPath('ai_theme', true)
            ->assertJsonCount(6, 'themes');
    }

    public function test_settings_require_init_data(): void
    {
        $this->getJson('/api/form-settings')->assertUnauthorized();
    }

    public function test_miniapp_page_renders_basic_themes_before_settings_are_loaded(): void
    {
        $this->get('/app')
            ->assertOk()
            ->assertSee('id="extraFields"', false)
            ->assertSee('value="ocean"', false)
            ->assertDontSee('value="sunset"', false);
    }
}
