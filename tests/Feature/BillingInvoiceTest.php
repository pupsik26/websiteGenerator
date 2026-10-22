<?php

namespace Tests\Feature;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Exceptions\TelegramDeliveryException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private const int TELEGRAM_ID = 817523376;

    protected function setUp(): void
    {
        parent::setUp();

        config(['billing.payments_enabled' => true, 'billing.tiers.standard.price' => 2, 'billing.tiers.premium.price' => 3]);

        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);
        });
    }

    private function user(): User
    {
        return User::create(['name' => 'Вадим', 'telegram_id' => self::TELEGRAM_ID, 'first_name' => 'Вадим']);
    }

    private function subscribe(User $user, SiteTier $tier, int $daysFromNow = 10): void
    {
        Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'stars',
            'provider_subscription_id' => 'charge-1',
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays($daysFromNow),
        ]);
    }

    private function requestInvoice(string $tier)
    {
        return $this->postJson('/api/billing/invoice', ['tier' => $tier], ['X-Telegram-Init-Data' => 'signed']);
    }

    public function test_creates_stars_subscription_invoice(): void
    {
        $user = $this->user();

        $this->mock(TelegramService::class)
            ->shouldReceive('createInvoiceLink')->once()
            ->withArgs(function (array $params) use ($user) {
                return $params['currency'] === 'XTR'
                    && $params['subscription_period'] === 2592000
                    && $params['prices'] === [['label' => 'Подписка «Средний»', 'amount' => 2]]
                    && $params['payload'] === "sub:{$user->id}:standard"
                    && $params['provider_token'] === '';
            })
            ->andReturn('https://t.me/invoice-link');

        $this->requestInvoice('standard')->assertOk()->assertJson(['invoice_url' => 'https://t.me/invoice-link']);
    }

    public function test_refuses_when_payments_are_disabled(): void
    {
        config(['billing.payments_enabled' => false]);
        $this->mock(TelegramService::class)->shouldNotReceive('createInvoiceLink');

        $this->requestInvoice('standard')->assertStatus(422)->assertJsonValidationErrors('tier');
    }

    public function test_refuses_when_price_is_zero(): void
    {
        config(['billing.tiers.standard.price' => 0]);
        $this->mock(TelegramService::class)->shouldNotReceive('createInvoiceLink');

        $this->requestInvoice('standard')->assertStatus(422);
    }

    public function test_refuses_basic_and_unknown_tiers(): void
    {
        $this->mock(TelegramService::class)->shouldNotReceive('createInvoiceLink');

        $this->requestInvoice('basic')->assertStatus(422);
        $this->requestInvoice('gold')->assertStatus(422);
    }

    public function test_refuses_current_or_lower_tier(): void
    {
        $this->subscribe($this->user(), SiteTier::PREMIUM);
        $this->mock(TelegramService::class)->shouldNotReceive('createInvoiceLink');

        $this->requestInvoice('premium')->assertStatus(422);
        $this->requestInvoice('standard')->assertStatus(422);
    }

    public function test_allows_upgrade_to_higher_tier(): void
    {
        $this->subscribe($this->user(), SiteTier::STANDARD);
        $this->mock(TelegramService::class)->shouldReceive('createInvoiceLink')->once()->andReturn('https://t.me/invoice-link');

        $this->requestInvoice('premium')->assertOk();
    }

    public function test_allows_renewing_tier_in_grace_period(): void
    {
        $this->subscribe($this->user(), SiteTier::STANDARD, -3);
        $this->mock(TelegramService::class)->shouldReceive('createInvoiceLink')->once()->andReturn('https://t.me/invoice-link');

        $this->requestInvoice('standard')->assertOk();
    }

    public function test_reports_telegram_failure_as_bad_gateway(): void
    {
        $this->mock(TelegramService::class)
            ->shouldReceive('createInvoiceLink')->andThrow(new TelegramDeliveryException('boom'));

        $this->requestInvoice('standard')->assertStatus(502);
    }

    public function test_requires_init_data(): void
    {
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(null);
        });

        $this->postJson('/api/billing/invoice', ['tier' => 'standard'])->assertStatus(401);
    }

    public function test_profile_hides_purchase_options_when_payments_are_disabled(): void
    {
        $this->user();
        config(['billing.payments_enabled' => false]);

        $this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'signed'])
            ->assertOk()
            ->assertJsonPath('billing.payments_enabled', false)
            ->assertJsonPath('billing.options', []);
    }

    public function test_profile_offers_only_higher_tiers_when_payments_are_enabled(): void
    {
        $this->subscribe($this->user(), SiteTier::STANDARD);

        $this->getJson('/api/profile', ['X-Telegram-Init-Data' => 'signed'])
            ->assertOk()
            ->assertJsonPath('billing.payments_enabled', true)
            ->assertJsonCount(1, 'billing.options')
            ->assertJsonPath('billing.options.0.tier', 'premium')
            ->assertJsonPath('billing.options.0.price', 3)
            ->assertJsonPath('billing.options.0.is_upgrade', true);
    }
}
