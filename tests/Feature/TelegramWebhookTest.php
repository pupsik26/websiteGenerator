<?php

namespace Tests\Feature;

use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.telegram.webhook_secret' => self::SECRET]);
    }

    private function startUpdate(string $text = '/start', int $chatId = 555, int $fromId = 817523376): array
    {
        return [
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => $chatId, 'type' => 'private'],
                'from' => ['id' => $fromId, 'first_name' => 'Вадим', 'last_name' => 'Иванов', 'username' => 'v_k126'],
                'text' => $text,
            ],
        ];
    }

    public function test_rejects_request_without_secret(): void
    {
        $this->postJson('/api/webhook/telegram', $this->startUpdate())
            ->assertStatus(401)
            ->assertJson(['success' => false]);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_start_registers_user_by_from_id_and_replies_to_chat(): void
    {
        $this->mock(TelegramService::class)
            ->shouldReceive('sendWelcomeMessage')->once()->with(555);

        $this->postJson('/api/webhook/telegram', $this->startUpdate(), [
            'X-Telegram-Bot-Api-Secret-Token' => self::SECRET,
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'telegram_id' => 817523376,
            'first_name' => 'Вадим',
            'last_name' => 'Иванов',
        ]);
        $this->assertDatabaseMissing('users', ['telegram_id' => 555]);
    }

    public function test_start_with_payload_is_recognized(): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->once();

        $this->postJson('/api/webhook/telegram', $this->startUpdate('/start ref123'), [
            'X-Telegram-Bot-Api-Secret-Token' => self::SECRET,
        ])->assertOk();
    }

    public function test_many_updates_are_not_throttled(): void
    {
        $this->mock(TelegramService::class)->shouldIgnoreMissing();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/webhook/telegram', $this->startUpdate(fromId: 1000000 + $i), [
                'X-Telegram-Bot-Api-Secret-Token' => self::SECRET,
            ])->assertOk();
        }
    }
}
