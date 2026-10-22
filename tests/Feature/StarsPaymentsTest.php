<?php

namespace Tests\Feature;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Exceptions\TelegramDeliveryException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\TierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Telegram\Bot\Api;
use Tests\TestCase;

class StarsPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private const string SECRET = 'test-webhook-secret';

    private const int TELEGRAM_ID = 817523376;

    /** Конец оплаченного периода в апдейтах Telegram (Unix time) */
    private int $expiration;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.webhook_secret' => self::SECRET,
            'billing.payments_enabled' => true,
            'billing.grace_days' => 7,
            'billing.tiers.standard.price' => 2,
            'billing.tiers.premium.price' => 3,
        ]);

        $this->expiration = now()->addDays(30)->getTimestamp();
    }

    private function user(): User
    {
        return User::create(['name' => 'Вадим', 'telegram_id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);
    }

    private function subscription(User $user, SiteTier $tier, string $chargeId = 'charge-old', int $daysFromNow = 10): Subscription
    {
        return Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'stars',
            'provider_subscription_id' => $chargeId,
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays($daysFromNow),
        ]);
    }

    private function sendUpdate(array $update)
    {
        return $this->postJson('/api/webhook/telegram', $update, ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET]);
    }

    private function preCheckout(User $user, array $overrides = []): array
    {
        return ['update_id' => 1, 'pre_checkout_query' => array_merge([
            'id' => 'query-1',
            'from' => ['id' => self::TELEGRAM_ID, 'first_name' => 'Вадим'],
            'currency' => 'XTR',
            'total_amount' => 2,
            'invoice_payload' => "sub:{$user->id}:standard",
        ], $overrides)];
    }

    private function successfulPayment(User $user, array $overrides = []): array
    {
        return ['update_id' => 2, 'message' => [
            'message_id' => 5,
            'chat' => ['id' => self::TELEGRAM_ID, 'type' => 'private'],
            'from' => ['id' => self::TELEGRAM_ID, 'first_name' => 'Вадим'],
            'successful_payment' => array_merge([
                'currency' => 'XTR',
                'total_amount' => 2,
                'invoice_payload' => "sub:{$user->id}:standard",
                'subscription_expiration_date' => $this->expiration,
                'is_recurring' => true,
                'is_first_recurring' => true,
                'telegram_payment_charge_id' => 'charge-1',
                'provider_payment_charge_id' => '',
            ], $overrides),
        ]];
    }

    private function mockTelegram(): MockInterface
    {
        return $this->mock(TelegramService::class);
    }

    public function test_pre_checkout_with_valid_payload_is_approved(): void
    {
        $user = $this->user();
        $this->mockTelegram()->shouldReceive('answerPreCheckoutQuery')->once()->with('query-1', true, null);

        $this->sendUpdate($this->preCheckout($user))->assertOk();
    }

    public function test_pre_checkout_is_declined_for_bad_payload_price_currency_or_user(): void
    {
        $user = $this->user();
        $this->mockTelegram()->shouldReceive('answerPreCheckoutQuery')
            ->times(6)
            ->withArgs(fn (string $id, bool $ok, ?string $error) => $ok === false && $error !== null);

        $this->sendUpdate($this->preCheckout($user, ['invoice_payload' => 'garbage']))->assertOk();
        $this->sendUpdate($this->preCheckout($user, ['invoice_payload' => 'sub:99999:standard']))->assertOk();
        $this->sendUpdate($this->preCheckout($user, ['invoice_payload' => "sub:{$user->id}:basic"]))->assertOk();
        $this->sendUpdate($this->preCheckout($user, ['total_amount' => 1]))->assertOk();
        $this->sendUpdate($this->preCheckout($user, ['currency' => 'USD']))->assertOk();
        $this->sendUpdate($this->preCheckout($user, ['from' => ['id' => 111]]))->assertOk();
    }

    public function test_pre_checkout_is_declined_when_payments_are_disabled(): void
    {
        $user = $this->user();
        config(['billing.payments_enabled' => false]);
        $this->mockTelegram()->shouldReceive('answerPreCheckoutQuery')->once()->withArgs(fn (string $id, bool $ok) => $ok === false);

        $this->sendUpdate($this->preCheckout($user))->assertOk();
    }

    public function test_pre_checkout_is_declined_when_user_already_has_tier(): void
    {
        $user = $this->user();
        $this->subscription($user, SiteTier::PREMIUM);
        $this->mockTelegram()->shouldReceive('answerPreCheckoutQuery')->once()->withArgs(fn (string $id, bool $ok) => $ok === false);

        $this->sendUpdate($this->preCheckout($user))->assertOk();
    }

    public function test_first_payment_creates_payment_subscription_events_and_message(): void
    {
        $user = $this->user();
        $this->mockTelegram()->shouldReceive('sendPaymentSucceededMessage')->once()
            ->withArgs(fn (int $chatId, string $label, string $until) => $chatId === self::TELEGRAM_ID && $label === 'Средний');

        $this->sendUpdate($this->successfulPayment($user))->assertOk();

        $subscription = Subscription::where('user_id', $user->id)->sole();
        $this->assertSame(SiteTier::STANDARD, $subscription->tier);
        $this->assertSame('stars', $subscription->provider);
        $this->assertSame('charge-1', $subscription->provider_subscription_id);
        $this->assertSame(SubscriptionStatus::ACTIVE, $subscription->status);
        $this->assertSame($this->expiration, $subscription->current_period_end->getTimestamp());

        $this->assertDatabaseHas('payments', [
            'user_id' => $user->id,
            'subscription_id' => $subscription->id,
            'provider_payment_id' => 'charge-1',
            'tier' => 'standard',
            'amount' => 2,
            'currency' => 'XTR',
        ]);
        $this->assertDatabaseHas('analytics_events', ['type' => 'payment_succeeded', 'user_id' => $user->id]);
        $this->assertDatabaseMissing('analytics_events', ['type' => 'subscription_renewed']);
    }

    public function test_repeated_successful_payment_update_does_not_create_second_payment(): void
    {
        $user = $this->user();
        $this->mockTelegram()->shouldReceive('sendPaymentSucceededMessage')->once();

        $this->sendUpdate($this->successfulPayment($user))->assertOk();
        $this->sendUpdate($this->successfulPayment($user))->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('analytics_events', 1);
    }

    public function test_recurring_payment_extends_existing_subscription(): void
    {
        $user = $this->user();
        $subscription = $this->subscription($user, SiteTier::STANDARD, 'charge-1', 1);
        $this->mockTelegram()->shouldReceive('sendPaymentSucceededMessage')->once();

        $this->sendUpdate($this->successfulPayment($user, [
            'telegram_payment_charge_id' => 'charge-2',
            'is_first_recurring' => false,
        ]))->assertOk();

        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertSame($this->expiration, $subscription->refresh()->current_period_end->getTimestamp());
        $this->assertSame('charge-1', $subscription->provider_subscription_id);
        $this->assertDatabaseHas('payments', ['provider_payment_id' => 'charge-2', 'subscription_id' => $subscription->id]);
        $this->assertDatabaseHas('analytics_events', ['type' => 'subscription_renewed']);
        $this->assertDatabaseHas('analytics_events', ['type' => 'payment_succeeded']);
    }

    public function test_upgrade_cancels_previous_subscription_at_telegram(): void
    {
        $user = $this->user();
        $old = $this->subscription($user, SiteTier::STANDARD, 'charge-old');
        $telegram = $this->mockTelegram();
        $telegram->shouldReceive('cancelStarSubscription')->once()->with(self::TELEGRAM_ID, 'charge-old');
        $telegram->shouldReceive('sendPaymentSucceededMessage')->once();

        $this->sendUpdate($this->successfulPayment($user, [
            'invoice_payload' => "sub:{$user->id}:premium",
            'total_amount' => 3,
            'telegram_payment_charge_id' => 'charge-new',
        ]))->assertOk();

        $old->refresh();
        $this->assertSame(SubscriptionStatus::CANCELED, $old->status);
        $this->assertNotNull($old->canceled_at);
        $this->assertDatabaseHas('subscriptions', ['user_id' => $user->id, 'tier' => 'premium', 'status' => 'active', 'provider_subscription_id' => 'charge-new']);
    }

    public function test_failed_cancellation_keeps_previous_subscription_active(): void
    {
        $user = $this->user();
        $old = $this->subscription($user, SiteTier::STANDARD, 'charge-old');
        $telegram = $this->mockTelegram();
        $telegram->shouldReceive('cancelStarSubscription')->once()->andThrow(new TelegramDeliveryException('boom'));
        $telegram->shouldReceive('sendPaymentSucceededMessage')->once();

        $this->sendUpdate($this->successfulPayment($user, ['invoice_payload' => "sub:{$user->id}:premium", 'total_amount' => 3]))->assertOk();

        $this->assertSame(SubscriptionStatus::ACTIVE, $old->refresh()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_unmatched_payment_is_not_recorded_and_alerts_owner(): void
    {
        $user = $this->user();
        $this->mockTelegram()->shouldReceive('sendAdminAlert')->once();

        $this->sendUpdate($this->successfulPayment($user, ['invoice_payload' => 'garbage']))->assertOk();

        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_subscription_expires_only_after_grace_period(): void
    {
        $user = $this->user();
        // Период закончился 6 дней назад: льготные 7 дней ещё идут
        $inGrace = $this->subscription($user, SiteTier::STANDARD, 'charge-a', -6);
        // Период закончился 8 дней назад: льготный период прошёл
        $overdue = $this->subscription($user, SiteTier::PREMIUM, 'charge-b', -8);
        $this->mockTelegram()->shouldReceive('sendSubscriptionExpiredMessage')->once()->with(self::TELEGRAM_ID, 'Сложный');

        $this->artisan('subscriptions:expire')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::ACTIVE, $inGrace->refresh()->status);
        $this->assertSame(SubscriptionStatus::EXPIRED, $overdue->refresh()->status);
        $this->assertDatabaseHas('analytics_events', ['type' => 'subscription_expired', 'user_id' => $user->id]);
        $this->assertDatabaseCount('analytics_events', 1);
    }

    public function test_canceled_subscription_also_expires_and_user_returns_to_basic(): void
    {
        $user = $this->user();
        $subscription = $this->subscription($user, SiteTier::STANDARD, 'charge-a', -8);
        $subscription->update(['status' => SubscriptionStatus::CANCELED]);
        $this->mockTelegram()->shouldReceive('sendSubscriptionExpiredMessage')->once();

        $this->artisan('subscriptions:expire')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::EXPIRED, $subscription->refresh()->status);
        $this->assertSame(SiteTier::BASIC, app(TierService::class)->userTier($user));
    }

    public function test_set_webhook_command_allows_pre_checkout_updates(): void
    {
        config(['services.telegram.webhook_base_url' => 'https://example.com', 'services.telegram.webhook_secret' => 'abc']);
        $this->mock(Api::class)
            ->shouldReceive('setWebhook')->once()
            ->withArgs(fn (array $params) => in_array('pre_checkout_query', $params['allowed_updates'], true) && in_array('message', $params['allowed_updates'], true));

        $this->artisan('telegram:set-webhook')->assertSuccessful();
    }
}
