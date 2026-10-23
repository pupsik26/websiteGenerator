<?php

namespace Tests\Feature;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TelegramInitDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TierShowcaseTest extends TestCase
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

    private function showcase(string $endpoint = '/api/profile')
    {
        return $this->getJson($endpoint, ['X-Telegram-Init-Data' => 'x']);
    }

    public function test_cards_come_from_config_with_current_tier_marked(): void
    {
        config(['billing.tiers.standard.max_sites' => 9, 'billing.tiers.premium.max_photos' => 5]);
        $this->subscribe(SiteTier::STANDARD);

        $this->showcase()
            ->assertOk()
            ->assertJsonPath('showcase.current', 'standard')
            ->assertJsonCount(3, 'showcase.cards')
            ->assertJsonPath('showcase.cards.0.is_current', false)
            ->assertJsonPath('showcase.cards.1.is_current', true)
            ->assertJsonPath('showcase.cards.1.limits', '9 сайтов · 3 перегенерации')
            ->assertJsonPath('showcase.cards.1.price', config('billing.tiers.standard.price'))
            ->assertJsonPath('showcase.cards.1.features.3.text', 'Фото мастера + до 3 фото работ')
            ->assertJsonPath('showcase.cards.2.features.3.text', 'Фото мастера + до 4 фото работ');
    }

    public function test_features_mark_what_each_tier_adds(): void
    {
        $cards = $this->showcase()->json('showcase.cards');
        $texts = fn (array $card, bool $included) => array_column(
            array_filter($card['features'], fn (array $feature) => $feature['included'] === $included),
            'text',
        );

        $this->assertContains('Индексация в поиске', $texts($cards[0], false));
        $this->assertContains('Фото мастера и работ', $texts($cards[0], false));
        $this->assertContains('Индексация в поиске', $texts($cards[1], false));
        $this->assertContains('Сайт виден в поиске: SEO-мета, og-теги', $texts($cards[2], true));
        $this->assertContains('Без плашки бота', $texts($cards[1], true));
        $this->assertContains('Форма заявок в Telegram', $texts($cards[0], false));
        $this->assertContains('Форма заявок в Telegram', $texts($cards[1], true));
        $this->assertContains('Премиум-вёрстка: счётчики, карусель и выразительные варианты блоков', $texts($cards[1], false));
        $this->assertContains('Премиум-вёрстка: счётчики, карусель и выразительные варианты блоков', $texts($cards[2], true));

        $newOnPremium = array_column(array_filter($cards[2]['features'], fn (array $feature) => $feature['is_new']), 'text');
        $this->assertContains('Сайт виден в поиске: SEO-мета, og-теги', $newOnPremium);
        $this->assertContains('Премиум-вёрстка: счётчики, карусель и выразительные варианты блоков', $newOnPremium);
        $this->assertContains('Дизайн под вашу нишу: цвета, шрифты, стиль', $newOnPremium);
        $this->assertNotContains('ИИ подбирает тему под нишу', array_column($cards[2]['features'], 'text'));
        foreach (['Дизайн под вашу нишу: цвета, шрифты, стиль', 'Эксклюзивное оформление: декор, композиция под нишу, шапка с логотипом', 'Блоки «Почему выбирают меня», гарантии и предложение клиенту'] as $proFeature) {
            $this->assertContains($proFeature, $newOnPremium);
            $this->assertContains($proFeature, $texts($cards[0], false));
            $this->assertContains($proFeature, $texts($cards[1], false));
        }
        $this->assertNotContains('Форма заявок в Telegram', $newOnPremium);
        $this->assertNotContains('Всё из тарифа «Бизнес»', $newOnPremium);
    }

    public function test_purchase_is_soon_while_payments_are_disabled(): void
    {
        config(['billing.payments_enabled' => false]);

        $this->showcase()
            ->assertJsonPath('showcase.payments_enabled', false)
            ->assertJsonPath('showcase.cards.0.purchase', null)
            ->assertJsonPath('showcase.cards.1.purchase', 'soon')
            ->assertJsonPath('showcase.cards.2.purchase', 'soon')
            ->assertJsonPath('billing.options', []);
    }

    public function test_purchase_buttons_appear_only_above_current_tier_when_payments_enabled(): void
    {
        config(['billing.payments_enabled' => true]);

        $this->showcase()
            ->assertJsonPath('showcase.cards.1.purchase', 'buy')
            ->assertJsonPath('showcase.cards.2.purchase', 'buy');

        $this->subscribe(SiteTier::STANDARD);

        $this->showcase()
            ->assertJsonPath('showcase.cards.0.purchase', null)
            ->assertJsonPath('showcase.cards.1.purchase', null)
            ->assertJsonPath('showcase.cards.2.purchase', 'upgrade');
    }

    public function test_form_settings_return_the_same_showcase(): void
    {
        $this->subscribe(SiteTier::PREMIUM);

        $this->showcase('/api/form-settings')
            ->assertOk()
            ->assertJsonPath('showcase.current', 'premium')
            ->assertJsonPath('showcase.cards.2.is_current', true)
            ->assertJsonPath('showcase.cards.2.purchase', null);
    }
}
