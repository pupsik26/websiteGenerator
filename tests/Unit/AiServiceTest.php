<?php

namespace Tests\Unit;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\DTO\TierSettings;
use App\Enums\ProjectTheme;
use App\Enums\SiteIcon;
use App\Enums\SiteTier;
use App\Services\AiService;
use App\Services\DesignPresetService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AiServiceTest extends TestCase
{
    private AiProviderInterface $provider;

    private function service(string $aiResponse): AiService
    {
        $this->provider = $provider = new class($aiResponse) implements AiProviderInterface
        {
            public int $calls = 0;

            /** @var array{prompt: string, model: string, timeout: int, maxTokens: int}|null */
            public ?array $lastCall = null;

            public function __construct(private readonly string $response) {}

            public function generate(string $prompt, string $model, int $timeout = 60, int $maxTokens = 2000): string
            {
                $this->calls++;
                $this->lastCall = compact('prompt', 'model', 'timeout', 'maxTokens');

                return $this->response;
            }
        };

        return new AiService($provider, $this->promptBuilder(), $this->designPresets());
    }

    private function designPresets(): DesignPresetService
    {
        return new DesignPresetService(require __DIR__.'/../../config/design_presets.php');
    }

    private function promptBuilder(): LandingPromptBuilder
    {
        return new LandingPromptBuilder($this->designPresets());
    }

    private function settings(SiteTier $tier = SiteTier::BASIC, bool $designPresets = false): TierSettings
    {
        $paid = $tier->isPaid();

        return new TierSettings(
            tier: $tier,
            aiModel: $paid ? 'yandexgpt' : 'yandexgpt-lite',
            aiTimeout: $paid ? 90 : 60,
            aiMaxTokens: $paid ? 3000 : 2000,
            themes: $tier === SiteTier::BASIC ? ['midnight', 'mono', 'ocean'] : ProjectTheme::values(),
            aiTheme: $tier === SiteTier::PREMIUM,
            maxPhotos: $paid ? 7 : 0,
            maxServices: $tier === SiteTier::PREMIUM ? 6 : 4,
            variants: $paid,
            seo: $tier === SiteTier::PREMIUM,
            blocks: ($paid ? ['prices' => true, 'reviews' => true, 'process' => true, 'faq' => true, 'gallery' => true, 'coverage' => true] : [])
                + ($tier === SiteTier::PREMIUM ? ['advantages' => true, 'guarantees' => true, 'offer' => true] : []),
            designPresets: $designPresets,
        );
    }

    /**
     * @param  list<string>  $titles
     */
    private function projectData(?string $theme = null, array $titles = ['Плитка', 'Обои']): ProjectData
    {
        return ProjectData::fromArray([
            'name_niche' => 'Иван, ремонт',
            'services' => array_map(fn (string $title) => ['title' => $title, 'price_from' => null], $titles),
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => $theme,
            'experience_years' => 12,
        ]);
    }

    private function validContent(): array
    {
        return [
            'hero' => ['headline' => 'Ремонт без нервов', 'subheadline' => 'Сроки в договоре', 'cta_button' => 'Позвонить'],
            'services' => [
                ['title' => 'Плитка', 'description' => 'Ровно', 'icon' => 'wrench'],
                ['title' => 'Обои', 'description' => 'Чисто', 'icon' => 'paintbrush'],
            ],
            'about' => ['title' => 'Обо мне', 'text' => '10 лет опыта.'],
        ];
    }

    public function test_parses_valid_json(): void
    {
        $result = $this->service(json_encode($this->validContent()))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame('Ремонт без нервов', $result['hero']['headline']);
        $this->assertCount(2, $result['services']);
    }

    public function test_parses_json_wrapped_in_markdown(): void
    {
        $raw = "```json\n".json_encode($this->validContent())."\n```";

        $result = $this->service($raw)->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame('Обо мне', $result['about']['title']);
    }

    public function test_drops_unknown_fields_and_cuts_extra_services_to_entered_count(): void
    {
        $content = $this->validContent();
        $content['hero']['evil'] = '<script>';
        $content['services'] = array_fill(0, 7, ['title' => 'Выдумка', 'description' => 'D', 'icon' => 'wrench']);

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertArrayNotHasKey('evil', $result['hero']);
        $this->assertSame(['Плитка', 'Обои'], array_column($result['services'], 'title'));
    }

    public function test_titles_and_order_come_from_entered_rows_ai_gives_description_and_icon(): void
    {
        $content = $this->validContent();
        $content['services'] = [
            ['title' => 'Переписанное название', 'description' => 'Чисто', 'icon' => 'paintbrush'],
            ['title' => 'Другое', 'description' => 'Ровно', 'icon' => 'wrench'],
        ];

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame(['Плитка', 'Обои'], array_column($result['services'], 'title'));
        $this->assertSame(['Чисто', 'Ровно'], array_column($result['services'], 'description'));
    }

    public function test_rejects_response_with_fewer_services_than_entered(): void
    {
        $content = $this->validContent();
        array_pop($content['services']);

        $this->expectException(AiGenerationException::class);

        $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings());
    }

    public function test_keeps_known_icon_key(): void
    {
        $result = $this->service(json_encode($this->validContent()))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame(['wrench', 'paintbrush'], array_column($result['services'], 'icon'));
    }

    public static function unknownIcons(): array
    {
        return [
            'эмодзи' => ['🧱'],
            'неизвестный ключ' => ['nonexistent-icon'],
            'служебная иконка' => ['phone'],
            'пустая строка' => [''],
            'не строка' => [['x']],
            'нет поля' => [null],
        ];
    }

    #[DataProvider('unknownIcons')]
    public function test_unknown_icon_is_replaced_with_default(mixed $icon): void
    {
        $content = $this->validContent();
        $content['services'][0]['icon'] = $icon;
        if ($icon === null) {
            unset($content['services'][0]['icon']);
        }

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame(SiteIcon::default()->value, $result['services'][0]['icon']);
    }

    public function test_icon_key_is_case_insensitive(): void
    {
        $content = $this->validContent();
        $content['services'][0]['icon'] = ' Hammer ';

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings());

        $this->assertSame('hammer', $result['services'][0]['icon']);
    }

    public function test_prompt_lists_icon_keys_instead_of_emoji(): void
    {
        $prompt = $this->promptBuilder()->buildForLanding($this->projectData(), $this->settings());

        foreach (SiteIcon::serviceKeys() as $key) {
            $this->assertStringContainsString($key, $prompt);
        }
        $this->assertStringNotContainsString('эмодзи (один символ)', $prompt);
    }

    public static function brokenResponses(): array
    {
        $valid = [
            'hero' => ['headline' => 'H', 'subheadline' => 'S', 'cta_button' => 'C'],
            'services' => [['title' => 'T', 'description' => 'D', 'icon' => 'I']],
            'about' => ['title' => 'A', 'text' => 'B'],
        ];

        $heroArray = $valid;
        $heroArray['hero']['headline'] = ['не', 'строка'];

        $noAbout = $valid;
        unset($noAbout['about']);

        $emptyServices = $valid;
        $emptyServices['services'] = [];

        $serviceString = $valid;
        $serviceString['services'] = ['просто строка'];

        return [
            'не JSON' => ['Извините, не могу помочь'],
            'JSON-строка' => ['"text"'],
            'headline — массив' => [json_encode($heroArray)],
            'нет about' => [json_encode($noAbout)],
            'пустые services' => [json_encode($emptyServices)],
            'услуга — строка' => [json_encode($serviceString)],
        ];
    }

    #[DataProvider('brokenResponses')]
    public function test_rejects_broken_response(string $raw): void
    {
        $this->expectException(AiGenerationException::class);

        $this->service($raw)->generateLandingContent($this->projectData(), $this->settings());
    }

    public function test_invalid_response_is_retryable(): void
    {
        try {
            $this->service('not json')->generateLandingContent($this->projectData(), $this->settings());
            $this->fail('Ожидалось исключение');
        } catch (AiGenerationException $e) {
            $this->assertTrue($e->retryable);
        }
    }

    public function test_api_errors_retryable_flag(): void
    {
        $this->assertTrue(AiGenerationException::apiError('x', 500)->retryable);
        $this->assertTrue(AiGenerationException::apiError('x', 429)->retryable);
        $this->assertFalse(AiGenerationException::apiError('x', 401)->retryable);
        $this->assertFalse(AiGenerationException::configuration('x')->retryable);
    }

    public function test_prompt_asks_for_no_more_services_than_given(): void
    {
        $prompt = $this->promptBuilder()->buildForLanding($this->projectData(), $this->settings());

        $this->assertStringContainsString('РОВНО 2', $prompt);
        $this->assertStringContainsString('  1. Плитка', $prompt);
        $this->assertStringContainsString('  2. Обои', $prompt);
        $this->assertStringContainsString('Не добавляй, не удаляй', $prompt);
        $this->assertStringContainsString('Поле title копируй из списка клиента дословно', $prompt);
    }

    public function test_prompt_lists_only_services_within_tier_limit(): void
    {
        $titles = ['Раз', 'Два', 'Три', 'Четыре', 'Пять'];
        $prompt = $this->promptBuilder()->buildForLanding($this->projectData(null, $titles), $this->settings(SiteTier::STANDARD));

        $this->assertStringContainsString('РОВНО 4', $prompt);
        $this->assertStringContainsString('  4. Четыре', $prompt);
        $this->assertStringNotContainsString('Пять', $prompt);
    }

    /**
     * @return array<string, mixed>
     */
    private function paidContent(): array
    {
        return $this->validContent() + [
            'process' => ['title' => 'Как я работаю', 'steps' => [
                ['title' => 'Заявка', 'text' => 'Вы звоните'],
                ['title' => 'Замер', 'text' => 'Приезжаю'],
            ]],
            'faq' => [
                ['question' => 'Сколько длится?', 'answer' => 'Зависит от объёма'],
                ['question' => 'Есть ли гарантия?', 'answer' => 'Да'],
            ],
            'layout' => ['hero-b', 'about-b', 'services-a', 'faq-a', 'contacts-a'],
            'seo' => ['title' => 'Ремонт квартир в Москве', 'description' => 'Ремонт под ключ'],
            'theme' => 'forest',
        ];
    }

    public function test_basic_tier_ignores_paid_blocks_and_uses_lite_model(): void
    {
        $service = $this->service(json_encode($this->paidContent()));

        $result = $service->generateLandingContent($this->projectData('ai'), $this->settings());

        $this->assertSame(['hero', 'services', 'about'], array_keys($result));
        $this->assertSame('yandexgpt-lite', $this->provider->lastCall['model']);
        $this->assertSame(60, $this->provider->lastCall['timeout']);
    }

    public function test_standard_tier_keeps_ai_blocks_and_layout_but_not_seo_or_theme(): void
    {
        $service = $this->service(json_encode($this->paidContent()));

        $result = $service->generateLandingContent($this->projectData('ai'), $this->settings(SiteTier::STANDARD));

        $this->assertCount(2, $result['process']['steps']);
        $this->assertCount(2, $result['faq']);
        $this->assertSame(['hero-b', 'about-b', 'services-a', 'faq-a', 'contacts-a'], $result['layout']);
        $this->assertArrayNotHasKey('seo', $result);
        $this->assertArrayNotHasKey('theme', $result);
        $this->assertSame('yandexgpt', $this->provider->lastCall['model']);
        $this->assertSame(90, $this->provider->lastCall['timeout']);
        $this->assertSame(3000, $this->provider->lastCall['maxTokens']);
    }

    public function test_premium_tier_returns_seo_and_theme_only_when_ai_theme_requested(): void
    {
        $service = $this->service(json_encode($this->paidContent()));

        $withAiTheme = $service->generateLandingContent($this->projectData('ai'), $this->settings(SiteTier::PREMIUM));
        $withOwnTheme = $service->generateLandingContent($this->projectData('ocean'), $this->settings(SiteTier::PREMIUM));

        $this->assertSame('Ремонт квартир в Москве', $withAiTheme['seo']['title']);
        $this->assertSame('forest', $withAiTheme['theme']);
        $this->assertSame('Ремонт квартир в Москве', $withOwnTheme['seo']['title']);
        $this->assertArrayNotHasKey('theme', $withOwnTheme);
    }

    public function test_services_count_is_capped_by_tier_limit(): void
    {
        $titles = ['Раз', 'Два', 'Три', 'Четыре', 'Пять', 'Шесть', 'Семь'];
        $content = $this->paidContent();
        $content['services'] = array_map(fn (string $title) => ['title' => $title, 'description' => 'D', 'icon' => 'wrench'], $titles);
        $service = $this->service(json_encode($content));

        $this->assertCount(6, $service->generateLandingContent($this->projectData(null, $titles), $this->settings(SiteTier::PREMIUM))['services']);
        $this->assertCount(4, $service->generateLandingContent($this->projectData(null, $titles), $this->settings(SiteTier::STANDARD))['services']);
    }

    public function test_ai_cannot_invent_prices_reviews_schedule_or_area(): void
    {
        $content = $this->paidContent() + [
            'prices' => [['service' => 'Плитка', 'price_from' => 1]],
            'reviews' => [['author' => 'Аноним', 'text' => 'Супер']],
            'work_schedule' => 'Круглосуточно',
            'service_area' => 'Вся Москва',
        ];

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings(SiteTier::PREMIUM));

        foreach (['prices', 'reviews', 'work_schedule', 'service_area'] as $key) {
            $this->assertArrayNotHasKey($key, $result);
        }
    }

    public function test_broken_paid_blocks_are_dropped_without_failing_generation(): void
    {
        $content = $this->paidContent();
        $content['process'] = ['steps' => [['title' => 'Один шаг', 'text' => 'мало']]];
        $content['faq'] = 'не массив';
        $content['seo'] = ['title' => 'Только заголовок'];
        $content['layout'] = ['unknown-z', 'hero-z', 5];
        $content['theme'] = 'neon';

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData('ai'), $this->settings(SiteTier::PREMIUM));

        $this->assertSame(['hero', 'services', 'about'], array_keys($result));
    }

    public function test_layout_is_deduplicated_and_contacts_go_last(): void
    {
        $content = $this->paidContent();
        $content['layout'] = ['contacts-a', 'hero-c', 'hero-a', 'services', 'about-b'];

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData(), $this->settings(SiteTier::STANDARD));

        $this->assertSame(['hero-c', 'services-a', 'about-b', 'contacts-a'], $result['layout']);
    }

    public function test_paid_prompt_asks_for_extra_blocks_and_forbids_inventing_user_data(): void
    {
        $basic = $this->promptBuilder()->buildForLanding($this->projectData('ai'), $this->settings());
        $premium = $this->promptBuilder()->buildForLanding($this->projectData('ai'), $this->settings(SiteTier::PREMIUM));

        $this->assertStringNotContainsString('"faq"', $basic);
        $this->assertStringNotContainsString('"seo"', $basic);
        $this->assertStringContainsString('"faq"', $premium);
        $this->assertStringContainsString('"seo"', $premium);
        $this->assertStringContainsString('hero-b', $premium);
        $this->assertStringContainsString('"theme"', $premium);
        $this->assertStringContainsString('РОВНО 2', $premium);
        $this->assertStringContainsString('Стаж: 12 лет', $premium);
        $this->assertStringContainsString('Цены, отзывы, график работы и район выезда в JSON НЕ добавляй', $premium);
    }

    public function test_premium_prompt_asks_design_preset_instead_of_theme_only_for_ai_choice(): void
    {
        $settings = $this->settings(SiteTier::PREMIUM, designPresets: true);

        $aiChoice = $this->promptBuilder()->buildForLanding($this->projectData('ai'), $settings);
        $ownTheme = $this->promptBuilder()->buildForLanding($this->projectData('ocean'), $settings);

        $this->assertStringContainsString('"design_preset"', $aiChoice);
        $this->assertStringContainsString('- florist — Флорист: флорист, цветы', $aiChoice);
        $this->assertStringNotContainsString('"theme"', $aiChoice);
        $this->assertStringNotContainsString('"design_preset"', $ownTheme);
        $this->assertStringNotContainsString('"theme"', $ownTheme);
    }

    public function test_known_design_preset_from_ai_is_returned_instead_of_theme(): void
    {
        $content = $this->paidContent() + ['design_preset' => ' Florist '];

        $result = $this->service(json_encode($content))
            ->generateLandingContent($this->projectData('ai'), $this->settings(SiteTier::PREMIUM, designPresets: true));

        $this->assertSame('florist', $result['design_preset']);
        $this->assertArrayNotHasKey('theme', $result);
    }

    public function test_unknown_design_preset_is_matched_by_niche_words(): void
    {
        $content = $this->paidContent() + ['design_preset' => 'neon'];
        $data = ProjectData::fromArray([
            'name_niche' => 'Анна, мастер маникюра',
            'services' => [['title' => 'Покрытие гель-лаком', 'price_from' => null]],
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => 'ai',
        ]);

        $result = $this->service(json_encode($content))
            ->generateLandingContent($data, $this->settings(SiteTier::PREMIUM, designPresets: true));

        $this->assertSame('beauty', $result['design_preset']);
    }

    public function test_missing_design_preset_without_niche_match_falls_back_to_default(): void
    {
        $data = ProjectData::fromArray([
            'name_niche' => 'Пётр, зельеварение',
            'services' => [['title' => 'Зелья', 'price_from' => null]],
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => 'ai',
        ]);

        $result = $this->service(json_encode($this->paidContent()))
            ->generateLandingContent($data, $this->settings(SiteTier::PREMIUM, designPresets: true));

        $this->assertSame('neutral', $result['design_preset']);
    }

    public function test_premium_returns_advantages_guarantees_and_offer_and_drops_too_short_lists(): void
    {
        $items = fn (int $count): array => array_map(fn (int $i): array => ['title' => "Пункт {$i}", 'text' => 'Пояснение'], range(1, $count));
        $content = $this->paidContent() + [
            'advantages' => ['title' => 'Почему я', 'items' => $items(5)],
            'guarantees' => ['title' => 'Гарантии', 'items' => $items(1)],
            'offer' => ['title' => 'Обсудим ваш ремонт', 'text' => 'Позвоните — подскажу, с чего начать.'],
        ];
        $service = $this->service(json_encode($content));

        $premium = $service->generateLandingContent($this->projectData(), $this->settings(SiteTier::PREMIUM));
        $standard = $service->generateLandingContent($this->projectData(), $this->settings(SiteTier::STANDARD));

        $this->assertSame('Почему я', $premium['advantages']['title']);
        $this->assertCount(4, $premium['advantages']['items']);
        $this->assertArrayNotHasKey('guarantees', $premium);
        $this->assertSame('Обсудим ваш ремонт', $premium['offer']['title']);
        $this->assertArrayNotHasKey('advantages', $standard);
        $this->assertArrayNotHasKey('offer', $standard);
    }

    public function test_only_premium_prompt_asks_for_advantages_guarantees_and_offer(): void
    {
        $premium = $this->promptBuilder()->buildForLanding($this->projectData(), $this->settings(SiteTier::PREMIUM));
        $standard = $this->promptBuilder()->buildForLanding($this->projectData(), $this->settings(SiteTier::STANDARD));

        foreach (['"advantages"', '"guarantees"', '"offer"'] as $field) {
            $this->assertStringContainsString($field, $premium);
            $this->assertStringNotContainsString($field, $standard);
        }
        $this->assertStringContainsString('не обещай скидок', $premium);
    }
}
