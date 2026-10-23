<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    private function project(array $overrides = []): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

        return Project::create(array_merge([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'raw_data' => [
                'name_niche' => 'Иван, ремонт',
                'services' => 'Плитка',
                'phone' => '+7 (999) 123-45-67',
                'messenger' => '@ivan_remont',
                'city' => 'Москва',
                'portfolio_link' => 'https://example.com',
            ],
            'ai_content' => [
                'hero' => ['headline' => 'Заголовок <b>', 'subheadline' => 'Подзаголовок', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Ровно', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Текст'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'about', 'services', 'contacts'],
            'status' => ProjectStatus::COMPLETED,
        ], $overrides));
    }

    public function test_completed_site_is_rendered_with_escaped_content(): void
    {
        $this->project();

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Заголовок &lt;b&gt;', false)
            ->assertSee('href="tel:+79991234567"', false)
            ->assertSee('https://t.me/ivan_remont', false)
            ->assertSeeInOrder(['Обо мне', 'Чем я могу быть полезен']);
    }

    public function test_watermark_links_to_bot_with_site_id(): void
    {
        config([
            'services.telegram.bot_username' => 'my_test_bot',
            'services.telegram.bot_name' => 'Мой Бот',
        ]);
        $project = $this->project();

        $this->get('/site/ivan-test')
            ->assertSee("https://t.me/my_test_bot?start=site_{$project->id}", false)
            ->assertSee('Сайт сделан в Мой Бот за 1 минуту')
            ->assertDontSee('Убрать водяной знак');
    }

    public function test_watermark_is_hidden_for_paid_visible_tier(): void
    {
        $this->project(['tier' => SiteTier::STANDARD]);
        config(['billing.test_tier' => 'standard']);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertDontSee('за 1 минуту')
            ->assertDontSee('?start=site_', false);
    }

    public function test_service_icon_is_inlined_svg_by_key(): void
    {
        $this->project();

        $this->get('/site/ivan-test')
            ->assertSee('data-icon="wrench"', false)
            ->assertSee('<svg class="icon"', false);
    }

    public function test_unknown_or_emoji_service_icon_falls_back_to_default(): void
    {
        $content = $this->project()->ai_content;
        $content['services'][0]['icon'] = '🧱';
        Project::where('slug', 'ivan-test')->update(['ai_content' => json_encode($content)]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('data-icon="circle-check"', false)
            ->assertDontSee('🧱');
    }

    public function test_site_uses_local_font_and_has_call_button(): void
    {
        $this->project();

        $this->get('/site/ivan-test')
            ->assertDontSee('fonts.googleapis.com', false)
            ->assertSee('class="call-fab"', false);
    }

    public function test_whatsapp_link_for_phone_messenger(): void
    {
        $project = $this->project();
        $project->update(['raw_data' => array_merge($project->raw_data, ['messenger' => '+7 999 111-22-33'])]);

        $this->get('/site/ivan-test')->assertSee('https://wa.me/79991112233', false);
    }

    public function test_russian_number_starting_with_8_becomes_international(): void
    {
        $project = $this->project();
        $project->update(['raw_data' => array_merge($project->raw_data, ['messenger' => '89991112233'])]);

        $this->get('/site/ivan-test')
            ->assertSee('https://wa.me/79991112233', false)
            ->assertDontSee('t.me/89991112233', false);
    }

    public function test_generating_site_shows_waiting_page(): void
    {
        $this->project(['status' => ProjectStatus::GENERATING, 'ai_content' => null]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('Сайт создаётся');
    }

    public function test_failed_site_returns_404_with_message(): void
    {
        $this->project(['status' => ProjectStatus::FAILED, 'ai_content' => null]);

        $this->get('/site/ivan-test')
            ->assertNotFound()
            ->assertSee('Не удалось создать сайт');
    }

    public function test_unknown_slug_returns_404(): void
    {
        $this->get('/site/nope')->assertNotFound();
    }

    /**
     * @return array<string, mixed>
     */
    private function paidData(Project $project): array
    {

        return [
            'tier' => SiteTier::PREMIUM,
            'raw_data' => array_merge($project->raw_data, [
                'prices' => [['service' => 'Плитка', 'price_from' => 1500]],
                'reviews' => [['author' => 'Анна', 'text' => 'Отлично']],
                'work_schedule' => 'Пн-Сб',
            ]),
            'ai_content' => array_merge($project->ai_content, [
                'process' => ['title' => 'Как я работаю', 'steps' => [['title' => 'Заявка', 'text' => 'Звонок']]],
                'faq' => [['question' => 'Сколько?', 'answer' => 'Недолго']],
                'seo' => ['title' => 'SEO заголовок', 'description' => 'SEO описание'],
            ]),
            'layout' => ['hero-b', 'prices-b', 'services-a', 'reviews-a', 'faq-a', 'about-b', 'process-a', 'coverage-a', 'gallery-a', 'contacts-a'],
        ];
    }

    public function test_premium_visible_tier_gets_variants_and_blocks_with_data_only(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project();
        $project->update($this->paidData($project));

        $sections = $project->fresh()->sections();

        $this->assertSame(
            ['hero-b', 'prices-b', 'services-a', 'reviews-a', 'faq-a', 'about-b', 'process-a', 'coverage-a', 'lead-a', 'contacts-a'],
            array_map(fn (array $section) => $section['name'].'-'.$section['variant'], $sections),
        );
    }

    public function test_blocks_without_data_are_not_listed_and_data_blocks_missing_from_layout_are_added(): void
    {
        config(['billing.test_tier' => 'standard']);
        $project = $this->project();
        $project->update($this->paidData($project));
        $project->update(['layout' => ['hero', 'services', 'about', 'contacts'], 'raw_data' => array_diff_key($project->raw_data, ['reviews' => 1, 'work_schedule' => 1])]);

        $names = array_column($project->fresh()->sections(), 'name');

        $this->assertSame(['hero', 'services', 'about', 'prices', 'process', 'faq', 'lead', 'contacts'], $names);
    }

    public function test_expired_subscription_shows_basic_site_with_watermark_and_no_paid_blocks(): void
    {
        $project = $this->project();
        $project->update($this->paidData($project));

        $sections = $project->fresh()->sections();

        $this->assertSame(['hero', 'services', 'about', 'contacts'], array_column($sections, 'name'));
        $this->assertSame(['a'], array_values(array_unique(array_column($sections, 'variant'))));
        $this->get('/site/ivan-test')->assertSee('за 1 минуту')->assertDontSee('SEO заголовок');
    }

    public function test_premium_site_has_seo_meta_and_no_watermark(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project();
        $project->update($this->paidData($project));

        $this->get('/site/ivan-test')
            ->assertSee('<title>SEO заголовок</title>', false)
            ->assertSee('<meta name="description" content="SEO описание">', false)
            ->assertDontSee('за 1 минуту');
    }

    public function test_standard_site_uses_default_title_and_configured_services_limit(): void
    {
        config(['billing.test_tier' => 'standard']);
        $project = $this->project();
        $content = $project->ai_content;
        $content['services'] = array_fill(0, config('billing.tiers.standard.max_services') + 2, $content['services'][0]);
        $content['seo'] = ['title' => 'SEO заголовок', 'description' => 'SEO описание'];
        $project->update(['tier' => SiteTier::STANDARD, 'ai_content' => $content]);

        $this->assertCount(config('billing.tiers.standard.max_services'), $project->fresh()->visibleServices());
        $this->get('/site/ivan-test')->assertSee('<title>Иван, ремонт | Официальный сайт</title>', false);
    }

    public function test_premium_site_outputs_design_preset_variables_fonts_and_style(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(['tier' => SiteTier::PREMIUM, 'design_preset' => 'florist', 'theme' => ProjectTheme::FOREST]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('--cta-color: #EC4899;', false)
            ->assertSee("--font-heading: 'Playfair Display', Georgia, 'Times New Roman', serif;", false)
            ->assertSee('css/fonts/elegant.css', false)
            ->assertSee('<body data-style="soft" data-decor="petals">', false);
    }

    public function test_design_preset_is_hidden_when_visible_tier_drops_below_premium(): void
    {
        config(['billing.test_tier' => 'standard']);
        $this->project(['tier' => SiteTier::PREMIUM, 'design_preset' => 'florist', 'theme' => ProjectTheme::FOREST]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('--accent-color: '.ProjectTheme::FOREST->colors()['accent'].';', false)
            ->assertDontSee('--cta-color', false)
            ->assertDontSee('css/fonts/', false)
            ->assertDontSee('data-style', false);
    }

    public function test_site_without_design_preset_renders_only_theme_variables(): void
    {
        config(['billing.test_tier' => 'premium']);
        $this->project(['tier' => SiteTier::PREMIUM]);

        $this->get('/site/ivan-test')
            ->assertOk()
            ->assertSee('--accent-color: '.ProjectTheme::OCEAN->colors()['accent'].';', false)
            ->assertDontSee('--cta-color', false)
            ->assertDontSee('data-style', false);
    }

    public function test_pro_design_takes_block_order_and_variants_from_preset_pattern(): void
    {
        config(['billing.test_tier' => 'premium']);
        $project = $this->project(['tier' => SiteTier::PREMIUM, 'design_preset' => 'lawyer', 'theme' => ProjectTheme::MONO]);

        $sections = $project->fresh()->sections();
        $variants = array_column($sections, 'variant', 'name');

        $this->assertSame(['hero', 'services', 'about', 'lead', 'contacts'], array_column($sections, 'name'));
        $this->assertContains($variants['hero'], config('design_presets.patterns.trust.hero'));
        $this->assertContains($variants['about'], config('design_presets.patterns.trust.about'));
        $this->assertSame($sections, $project->fresh()->sections());
        $this->get('/site/ivan-test')->assertSee('data-decor="lines"', false);
    }

    public function test_preset_pattern_and_decor_are_not_used_without_pro_design(): void
    {
        config(['billing.test_tier' => 'premium', 'billing.tiers.premium.pro_design' => false]);
        $project = $this->project(['tier' => SiteTier::PREMIUM, 'design_preset' => 'lawyer', 'theme' => ProjectTheme::MONO]);

        $this->assertSame(['hero', 'about', 'services', 'lead', 'contacts'], array_column($project->fresh()->sections(), 'name'));
        $this->get('/site/ivan-test')
            ->assertSee('<body data-style="classic">', false)
            ->assertDontSee('data-decor', false);
    }

    public function test_pro_blocks_from_ai_are_shown_only_on_premium_visible_tier(): void
    {
        $project = $this->project(['tier' => SiteTier::PREMIUM]);
        $project->update(['ai_content' => $project->ai_content + [
            'advantages' => ['title' => 'Почему выбирают меня', 'items' => [
                ['title' => 'Работаю сам', 'text' => 'Без субподрядчиков.'],
                ['title' => 'Смета заранее', 'text' => 'Цена до начала работ.'],
                ['title' => 'Убираю за собой', 'text' => 'Мусор вывожу сам.'],
            ]],
            'guarantees' => ['title' => 'Мои гарантии', 'items' => [
                ['title' => 'Честная цена', 'text' => 'Не меняется по ходу работ.'],
                ['title' => 'Исправлю недочёты', 'text' => 'Приеду и доделаю.'],
            ]],
            'offer' => ['title' => 'Обсудим ваш ремонт', 'text' => 'Позвоните, подскажу, с чего начать.'],
        ]]);

        config(['billing.test_tier' => 'premium']);
        $this->get('/site/ivan-test')->assertSee('Смета заранее')->assertSee('Исправлю недочёты')->assertSee('Обсудим ваш ремонт');

        config(['billing.test_tier' => 'standard']);
        $this->get('/site/ivan-test')->assertDontSee('Смета заранее')->assertDontSee('Исправлю недочёты')->assertDontSee('Обсудим ваш ремонт');
    }

    public function test_pro_design_adds_header_with_monogram_and_favicon_only_on_premium(): void
    {
        $this->project([
            'tier' => SiteTier::PREMIUM,
            'design_preset' => 'lawyer',
            'raw_data' => ['name' => 'Павел Строгов', 'niche' => 'юрист', 'services' => 'Консультация', 'phone' => '+79991234567', 'city' => 'Москва'],
        ]);

        config(['billing.test_tier' => 'premium']);
        $this->get('/site/ivan-test')
            ->assertSee('<span class="monogram" aria-hidden="true">ПС</span>', false)
            ->assertSee('<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,', false);

        config(['billing.test_tier' => 'standard']);
        $this->get('/site/ivan-test')
            ->assertDontSee('class="pro-header"', false)
            ->assertDontSee('rel="icon"', false);
    }
}
