<?php

namespace Tests\Unit;

use App\Services\TelegramInitDataService;
use PHPUnit\Framework\TestCase;

class TelegramInitDataServiceTest extends TestCase
{
    private const string BOT_TOKEN = '123456:TEST-token';

    /**
     * Подписывает initData так же, как это делает Telegram.
     */
    private function sign(array $fields, string $token = self::BOT_TOKEN): string
    {
        ksort($fields);
        $checkString = implode("\n", array_map(fn ($k, $v) => "{$k}={$v}", array_keys($fields), $fields));
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', $checkString, $secret);

        return http_build_query($fields);
    }

    private function fields(array $overrides = []): array
    {
        return array_merge([
            'auth_date' => (string) time(),
            'query_id' => 'AAH',
            'user' => json_encode(['id' => 817523376, 'first_name' => 'Вадим', 'username' => 'v_k126'], JSON_UNESCAPED_UNICODE),
        ], $overrides);
    }

    public function test_accepts_valid_signature(): void
    {
        $user = (new TelegramInitDataService(self::BOT_TOKEN))->validate($this->sign($this->fields()));

        $this->assertSame(817523376, $user['id']);
        $this->assertSame('Вадим', $user['first_name']);
    }

    public function test_rejects_tampered_user(): void
    {
        $initData = $this->sign($this->fields());
        $tampered = str_replace('817523376', '999999999', $initData);

        $this->assertNull((new TelegramInitDataService(self::BOT_TOKEN))->validate($tampered));
    }

    public function test_rejects_signature_from_another_bot(): void
    {
        $initData = $this->sign($this->fields(), '999:OTHER-bot');

        $this->assertNull((new TelegramInitDataService(self::BOT_TOKEN))->validate($initData));
    }

    public function test_rejects_expired_init_data(): void
    {
        $old = (string) (time() - TelegramInitDataService::MAX_AGE - 10);
        $initData = $this->sign($this->fields(['auth_date' => $old]));

        $this->assertNull((new TelegramInitDataService(self::BOT_TOKEN))->validate($initData));
    }

    public function test_rejects_missing_hash_or_user(): void
    {
        $service = new TelegramInitDataService(self::BOT_TOKEN);

        $this->assertNull($service->validate('auth_date='.time()));

        $noUser = $this->fields();
        unset($noUser['user']);
        $this->assertNull($service->validate($this->sign($noUser)));
    }
}
