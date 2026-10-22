<?php

namespace Tests\Feature;

use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private function postStart(string $text, int $fromId = 817523376): void
    {
        $this->postJson('/api/webhook/telegram', $this->startUpdate($text, fromId: $fromId), [
            'X-Telegram-Bot-Api-Secret-Token' => self::SECRET,
        ])->assertOk();
    }

    public function test_start_payload_is_saved_as_user_source(): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->once();

        $this->postStart('/start site_15');

        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => 'site_15']);
    }

    public function test_source_is_written_only_once(): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->twice();

        $this->postStart('/start site_15');
        $this->postStart('/start ad_vk1');

        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => 'site_15']);
    }

    public function test_source_is_set_for_existing_user_without_source(): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->twice();

        $this->postStart('/start');
        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => null]);

        $this->postStart('/start@website_generator_bot ad_vk1');
        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => 'ad_vk1']);
    }

    public static function invalidSources(): array
    {
        return [
            'спецсимволы' => ['/start bad;DROP'],
            'длиннее 64 символов' => ['/start '.str_repeat('a', 65)],
            'кириллица' => ['/start метка'],
            'без параметра' => ['/start'],
        ];
    }

    #[DataProvider('invalidSources')]
    public function test_invalid_source_is_ignored_but_user_is_registered(string $text): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->once();

        $this->postStart($text);

        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => null]);
    }

    public function test_source_of_64_characters_is_accepted(): void
    {
        $this->mock(TelegramService::class)->shouldReceive('sendWelcomeMessage')->once();
        $source = str_repeat('a-Z_9', 12).'abcd';

        $this->postStart('/start '.$source);

        $this->assertDatabaseHas('users', ['telegram_id' => 817523376, 'source' => $source]);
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
