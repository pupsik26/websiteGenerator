<?php

namespace Tests\Feature;

use App\Enums\AnalyticsEventType;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private const array HEADERS = ['X-Telegram-Init-Data' => 'x'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим', 'username' => 'vadim']);
        });
    }

    public function test_feedback_is_sent_to_admin_and_saved_in_analytics(): void
    {
        $this->mock(TelegramService::class)
            ->shouldReceive('sendAdminAlert')->once()
            ->withArgs(fn (string $text): bool => str_contains($text, 'Вадим @vadim (ID 817523376)') && str_contains($text, 'Сделайте тёмную тему для IT'));

        $this->postJson('/api/feedback', ['message' => '  Сделайте тёмную тему для IT  '], self::HEADERS)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('analytics_events', ['type' => AnalyticsEventType::FEEDBACK_RECEIVED->value]);
    }

    public function test_feedback_requires_init_data_and_text(): void
    {
        $this->mock(TelegramService::class)->shouldNotReceive('sendAdminAlert');

        $this->postJson('/api/feedback', ['message' => ''], self::HEADERS)->assertJsonValidationErrors('message');
        $this->postJson('/api/feedback', ['message' => str_repeat('я', 2001)], self::HEADERS)->assertJsonValidationErrors('message');

        $this->app->forgetInstance(TelegramInitDataService::class);
        $this->mock(TelegramInitDataService::class, fn ($mock) => $mock->shouldReceive('validate')->andReturn(null));
        $this->postJson('/api/feedback', ['message' => 'Привет'])->assertUnauthorized();
    }
}
