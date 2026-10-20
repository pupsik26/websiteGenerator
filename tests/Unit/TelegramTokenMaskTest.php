<?php

namespace Tests\Unit;

use App\Services\TelegramService;
use PHPUnit\Framework\TestCase;

class TelegramTokenMaskTest extends TestCase
{
    public function test_bot_token_is_removed_from_error_message(): void
    {
        $error = 'cURL error 28: Connection timed out after 10001 milliseconds '
            .'for https://api.telegram.org/bot123456789:AAFake_token-Value123/sendMessage';

        $masked = TelegramService::maskToken($error);

        $this->assertStringNotContainsString('AAFake_token-Value123', $masked);
        $this->assertStringNotContainsString('123456789:', $masked);
        $this->assertStringContainsString('https://api.telegram.org/bot***/sendMessage', $masked);
    }

    public function test_text_without_token_is_unchanged(): void
    {
        $this->assertSame('Bad Request: chat not found', TelegramService::maskToken('Bad Request: chat not found'));
    }
}
