<?php

namespace Tests\Feature;

use Telegram\Bot\Api;
use Tests\TestCase;

class TelegramGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram.bots.mybot.token' => '123456:TEST_TOKEN',
            'services.telegram.webhook_secret' => 'test-secret',
        ]);
    }

    public function test_api_talks_to_telegram_directly_without_gateway(): void
    {
        config(['telegram.base_bot_url' => null]);

        $this->assertSame('https://api.telegram.org/bot', app(Api::class)->getClient()->getBaseBotUrl());
    }

    public function test_api_uses_gateway_base_url(): void
    {
        config(['telegram.base_bot_url' => 'https://tg-gw.example.com/bot']);

        $this->assertSame('https://tg-gw.example.com/bot', app(Api::class)->getClient()->getBaseBotUrl());
    }

    public function test_set_webhook_uses_gateway_url_when_configured(): void
    {
        config([
            'app.url' => 'https://app.example.com',
            'services.telegram.webhook_base_url' => 'https://tg-gw.example.com/',
        ]);

        $this->mock(Api::class)
            ->shouldReceive('setWebhook')
            ->once()
            ->with(\Mockery::on(fn (array $params) => $params['url'] === 'https://tg-gw.example.com/api/webhook/telegram'
                && $params['secret_token'] === 'test-secret'));

        $this->artisan('telegram:set-webhook')->assertExitCode(0);
    }

    public function test_set_webhook_falls_back_to_app_url(): void
    {
        config([
            'app.url' => 'https://app.example.com',
            'services.telegram.webhook_base_url' => null,
        ]);

        $this->mock(Api::class)
            ->shouldReceive('setWebhook')
            ->once()
            ->with(\Mockery::on(fn (array $params) => $params['url'] === 'https://app.example.com/api/webhook/telegram'));

        $this->artisan('telegram:set-webhook')->assertExitCode(0);
    }

    public function test_set_webhook_rejects_non_https_url(): void
    {
        config([
            'app.url' => 'http://localhost',
            'services.telegram.webhook_base_url' => null,
        ]);

        $this->mock(Api::class)->shouldNotReceive('setWebhook');

        $this->artisan('telegram:set-webhook')->assertExitCode(1);
    }
}
