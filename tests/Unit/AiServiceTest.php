<?php

namespace Tests\Unit;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\Enums\SiteIcon;
use App\Services\AiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AiServiceTest extends TestCase
{
    private function service(string $aiResponse): AiService
    {
        $provider = new class($aiResponse) implements AiProviderInterface
        {
            public int $calls = 0;

            public function __construct(private readonly string $response) {}

            public function generate(string $prompt): string
            {
                $this->calls++;

                return $this->response;
            }
        };

        return new AiService($provider, new LandingPromptBuilder);
    }

    private function projectData(): ProjectData
    {
        return ProjectData::fromArray([
            'name_niche' => 'Иван, ремонт',
            'services' => 'Плитка, Обои, Покраска',
            'phone' => '+79991234567',
            'city' => 'Москва',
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
        $result = $this->service(json_encode($this->validContent()))->generateLandingContent($this->projectData());

        $this->assertSame('Ремонт без нервов', $result['hero']['headline']);
        $this->assertCount(2, $result['services']);
    }

    public function test_parses_json_wrapped_in_markdown(): void
    {
        $raw = "```json\n".json_encode($this->validContent())."\n```";

        $result = $this->service($raw)->generateLandingContent($this->projectData());

        $this->assertSame('Обо мне', $result['about']['title']);
    }

    public function test_drops_unknown_fields_and_limits_services(): void
    {
        $content = $this->validContent();
        $content['hero']['evil'] = '<script>';
        $content['services'] = array_fill(0, 7, ['title' => 'T', 'description' => 'D', 'icon' => 'I']);

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData());

        $this->assertArrayNotHasKey('evil', $result['hero']);
        $this->assertCount(LandingPromptBuilder::SERVICES_COUNT, $result['services']);
    }

    public function test_keeps_known_icon_key(): void
    {
        $result = $this->service(json_encode($this->validContent()))->generateLandingContent($this->projectData());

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

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData());

        $this->assertSame(SiteIcon::default()->value, $result['services'][0]['icon']);
    }

    public function test_icon_key_is_case_insensitive(): void
    {
        $content = $this->validContent();
        $content['services'][0]['icon'] = ' Hammer ';

        $result = $this->service(json_encode($content))->generateLandingContent($this->projectData());

        $this->assertSame('hammer', $result['services'][0]['icon']);
    }

    public function test_prompt_lists_icon_keys_instead_of_emoji(): void
    {
        $prompt = (new LandingPromptBuilder)->buildForLanding($this->projectData());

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

        $this->service($raw)->generateLandingContent($this->projectData());
    }

    public function test_invalid_response_is_retryable(): void
    {
        try {
            $this->service('not json')->generateLandingContent($this->projectData());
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
        $prompt = (new LandingPromptBuilder)->buildForLanding($this->projectData());

        $this->assertStringContainsString('РОВНО 3', $prompt);
        $this->assertStringContainsString('  - Плитка', $prompt);
        $this->assertStringContainsString('  - Покраска', $prompt);
    }
}
