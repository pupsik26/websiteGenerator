<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function user(): User
    {
        return User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);
    }

    /**
     * Сайт со всеми данными платных блоков, сгенерированный на сложном уровне
     *
     * @param  array<string, mixed>  $overrides
     */
    private function project(?User $user = null, array $overrides = []): Project
    {
        return Project::create(array_merge([
            'user_id' => ($user ?? $this->user())->id,
            'slug' => 'ivan-test',
            'tier' => SiteTier::PREMIUM,
            'raw_data' => [
                'name_niche' => 'Иван, ремонт',
                'services' => array_map(
                    fn (int $number) => match ($number) {
                        1 => ['title' => 'Укладка плитки', 'price_from' => 1500],
                        6 => ['title' => 'Услуга 6', 'price_from' => 5000],
                        default => ['title' => "Услуга {$number}", 'price_from' => null],
                    },
                    range(1, 9),
                ),
                'phone' => '+7 (999) 123-45-67',
                'city' => 'Москва',
                'experience_years' => 12,
                'reviews' => [['author' => 'Анна Петрова', 'text' => 'Сделали аккуратно и в срок']],
                'work_schedule' => 'Пн-Сб 9:00-20:00',
                'service_area' => 'Москва и область',
            ],
            'ai_content' => [
                'hero' => ['headline' => 'Ремонт без хлопот', 'subheadline' => 'Под ключ', 'cta_button' => 'Позвонить'],
                'services' => array_map(
                    fn (int $number) => ['title' => "Услуга {$number}", 'description' => 'Описание', 'icon' => 'wrench'],
                    range(1, 9),
                ),
                'about' => ['title' => 'Обо мне', 'text' => 'Работаю давно'],
                'process' => ['title' => 'Как я работаю', 'steps' => [['title' => 'Заявка', 'text' => 'Звонок']]],
                'faq' => [['question' => 'Сколько стоит замер?', 'answer' => 'Бесплатно']],
                'seo' => ['title' => 'SEO заголовок', 'description' => 'SEO описание'],
            ],
            'photos' => ['master' => 'sites/master.jpg', 'works' => ['sites/work-1.jpg', 'sites/work-2.jpg']],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero-b', 'services-b', 'about-b', 'prices-b', 'reviews-b', 'process-b', 'gallery-b', 'faq-a', 'coverage-a', 'contacts-a'],
            'status' => ProjectStatus::COMPLETED,
        ], $overrides));
    }

    private function servicesLimit(string $tier): int
    {
        return (int) config("billing.tiers.{$tier}.max_services");
    }

    private function subscribe(User $user, SiteTier $tier, int $daysFromNow): void
    {
        Subscription::create([
            'user_id' => $user->id,
            'tier' => $tier,
            'provider' => 'manual',
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays($daysFromNow),
        ]);
    }

    /**
     * Цены на сайте разделены неразрывными пробелами
     */
    private function nbsp(string $text): string
    {
        return str_replace(' ', "\u{00A0}", $text);
    }

    public function test_every_block_variant_has_a_template(): void
    {
        foreach (SiteBlock::layoutKeys() as $key) {
            $this->assertTrue(view()->exists("site.blocks.{$key}"), "Нет шаблона блока {$key}");
        }
    }

    public function test_basic_visible_tier_shows_only_simple_blocks_with_watermark(): void
    {
        $this->project();

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Ремонт без хлопот')
            ->assertSee('Услуга 1')
            ->assertSee('Услуга '.$this->servicesLimit('basic'))
            ->assertDontSee('Услуга '.($this->servicesLimit('basic') + 1))
            ->assertSee('за 1 минуту')
            ->assertDontSee('Укладка плитки')
            ->assertDontSee('Анна Петрова')
            ->assertDontSee('Сколько стоит замер?')
            ->assertDontSee('Заявка')
            ->assertDontSee('Пн-Сб 9:00-20:00')
            ->assertDontSee('sites/work-1.jpg')
            ->assertDontSee('sites/master.jpg')
            ->assertDontSee('12 лет')
            ->assertDontSee('hero-split', false)
            ->assertDontSee('og:title', false)
            ->assertSee('<title>Иван, ремонт | Официальный сайт</title>', false);
    }

    public function test_standard_visible_tier_shows_paid_blocks_without_watermark_and_seo(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project();

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Укладка плитки')
            ->assertSee($this->nbsp('от 1 500 ₽'), false)
            ->assertSee('Анна Петрова')
            ->assertSee('Сколько стоит замер?')
            ->assertSee('Заявка')
            ->assertSee('Пн-Сб 9:00-20:00')
            ->assertSee('Москва и область')
            ->assertSee('sites/work-1.jpg')
            ->assertSee('sites/master.jpg')
            ->assertSee('12 лет')
            ->assertSee('Услуга '.$this->servicesLimit('standard'))
            ->assertDontSee('Услуга '.($this->servicesLimit('standard') + 1))
            ->assertDontSee('за 1 минуту')
            ->assertDontSee('og:title', false)
            ->assertSee('<title>Иван, ремонт | Официальный сайт</title>', false);
    }

    public function test_premium_visible_tier_shows_configured_services_and_seo_meta(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project();

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Услуга '.$this->servicesLimit('premium'))
            ->assertDontSee('Услуга '.($this->servicesLimit('premium') + 1))
            ->assertSee('<title>SEO заголовок</title>', false)
            ->assertSee('<meta property="og:title" content="SEO заголовок">', false)
            ->assertSee('<meta property="og:description" content="SEO описание">', false)
            ->assertDontSee('за 1 минуту');
    }

    public function test_variants_from_layout_are_rendered_on_paid_tier(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project();

        $this->get('/site/ivan-test')
            ->assertSee('hero-split-grid', false)
            ->assertSee('hero-photo', false)
            ->assertSee('service-rows', false)
            ->assertSee('about-split-grid', false)
            ->assertSee('price-grid', false)
            ->assertSee('review-stack', false)
            ->assertSee('timeline', false)
            ->assertSee('gallery-columns', false);
    }

    public function test_prices_block_is_built_from_service_rows_within_visible_tier_limit(): void
    {
        $user = $this->user();
        $this->project($user);

        config(['billing.test_tier' => 'premium']);
        $this->get('/site/ivan-test')->assertSee('class="price-', false)->assertSee('Укладка плитки')->assertSee($this->nbsp('5 000'), false);

        // Видимый уровень понижен до среднего: цена строки сверх его лимита услуг на сайт не попадает
        config(['billing.test_tier' => 'standard']);
        $project = Project::firstOrFail();
        $this->assertSame([['service' => 'Укладка плитки', 'price_from' => 1500]], $project->prices());
        $this->get('/site/ivan-test')->assertSee('Укладка плитки')->assertDontSee($this->nbsp('5 000'), false);
    }

    public function test_legacy_project_with_services_string_and_separate_prices_renders_prices(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(null, ['raw_data' => [
            'name_niche' => 'Иван, ремонт',
            'services' => 'Плитка, Обои',
            'phone' => '+7 (999) 123-45-67',
            'city' => 'Москва',
            'prices' => [['service' => 'обои', 'price_from' => 400], ['service' => 'Лишняя', 'price_from' => 1]],
        ]]);

        $this->get('/site/ivan-test')->assertOk()->assertSee('Обои')->assertSee('class="prices', false)->assertSee('400');
    }

    public function test_prices_block_is_hidden_when_no_service_has_price(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(null, ['raw_data' => [
            'name' => 'Иван', 'niche' => 'ремонт', 'phone' => '+7', 'city' => 'Москва',
            'services' => [['title' => 'Плитка', 'price_from' => null]],
        ]]);

        $this->get('/site/ivan-test')->assertOk()->assertDontSee('class="prices', false);
    }

    public function test_hero_panel_variant_shows_experience_and_city(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(null, ['layout' => ['hero-c', 'services', 'about', 'contacts']]);

        $this->get('/site/ivan-test')
            ->assertSee('hero-panel', false)
            ->assertSee('12 лет опыта');
    }

    public function test_blocks_without_data_are_not_rendered(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project();
        $rawData = $project->raw_data;
        $rawData['services'] = array_map(fn (array $row) => ['title' => $row['title'], 'price_from' => null], $rawData['services']);
        unset($rawData['reviews'], $rawData['work_schedule'], $rawData['service_area']);
        $content = $project->ai_content;
        unset($content['process'], $content['faq']);
        $project->update(['raw_data' => $rawData, 'ai_content' => $content, 'photos' => null]);

        $response = $this->get('/site/ivan-test')->assertOk();

        foreach (['class="prices', 'class="reviews', 'class="process', 'class="faq', 'class="gallery', 'class="coverage'] as $block) {
            $response->assertDontSee($block, false);
        }
        $response->assertSee('class="services', false)->assertSee('class="contacts', false);
    }

    public function test_variant_without_photo_renders_without_broken_image(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(null, ['photos' => null]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('hero-split-solo', false)
            ->assertDontSee('hero-photo', false)
            ->assertDontSee('about-photo', false);
    }

    public function test_site_returns_to_basic_look_after_subscription_expires_and_back_after_renewal(): void
    {
        $user = $this->user();
        $this->project($user);
        $this->subscribe($user, SiteTier::PREMIUM, 30);

        $this->get('/site/ivan-test')->assertSee('Укладка плитки')->assertDontSee('за 1 минуту');

        Subscription::query()->update(['current_period_end' => now()->subDays(30)]);

        $this->get('/site/ivan-test')
            ->assertDontSee('Укладка плитки')
            ->assertDontSee('SEO заголовок')
            ->assertSee('за 1 минуту');

        $this->subscribe($user, SiteTier::PREMIUM, 30);

        $this->get('/site/ivan-test')->assertSee('Укладка плитки')->assertDontSee('за 1 минуту');
    }
}
