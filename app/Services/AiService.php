<?php

namespace App\Services;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\Enums\SiteIcon;

/**
 * Один запрос к ИИ + разбор и проверка ответа.
 *
 * Повторы здесь намеренно не делаются: ими управляет GenerateSiteJob ($tries, $backoff),
 * иначе повторы умножаются (3 × 3 = 9 платных запросов) и Job не укладывается в свой таймаут.
 */
class AiService
{
    private const array HERO_FIELDS = ['headline', 'subheadline', 'cta_button'];

    private const array ABOUT_FIELDS = ['title', 'text'];

    private const array SERVICE_FIELDS = ['title', 'description'];

    public function __construct(
        private readonly AiProviderInterface $aiProvider,
        private readonly LandingPromptBuilder $promptBuilder,
    ) {}

    /**
     * @throws AiGenerationException
     */
    public function generateLandingContent(ProjectData $data): array
    {
        $prompt = $this->promptBuilder->buildForLanding($data);

        $rawResponse = $this->aiProvider->generate($prompt);
        $content = $this->parseJsonResponse($rawResponse);

        return $this->validateStructure($content);
    }

    private function parseJsonResponse(string $response): array
    {
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', trim($response));
        $cleaned = trim(preg_replace('/\s*```\s*$/', '', $cleaned));

        $jsonString = preg_match('/\{[\s\S]*\}/', $cleaned, $matches) ? $matches[0] : $cleaned;

        $data = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            throw AiGenerationException::invalidJson($response);
        }

        return $data;
    }

    /**
     * Проверяет структуру и типы: каждое текстовое поле должно быть непустой строкой,
     * иначе шаблон сайта упадёт с 500 при выводе массива через {{ }}.
     * Возвращает только известные поля. Ключ иконки услуги сводится к списку SiteIcon: неизвестный или пустой
     * ключ заменяется иконкой по умолчанию.
     */
    private function validateStructure(array $data): array
    {
        $hero = $this->requireStrings($data['hero'] ?? null, self::HERO_FIELDS, 'hero');
        $about = $this->requireStrings($data['about'] ?? null, self::ABOUT_FIELDS, 'about');

        if (! is_array($data['services'] ?? null) || ! array_is_list($data['services']) || $data['services'] === []) {
            throw AiGenerationException::invalidStructure('поле services должно быть непустым массивом');
        }

        $services = [];
        foreach ($data['services'] as $index => $service) {
            $item = $this->requireStrings($service, self::SERVICE_FIELDS, "services[{$index}]");
            $item['icon'] = SiteIcon::fromServiceKey(is_string($service['icon'] ?? null) ? $service['icon'] : '')->value;
            $services[] = $item;
        }

        return [
            'hero' => $hero,
            'services' => array_slice($services, 0, LandingPromptBuilder::SERVICES_COUNT),
            'about' => $about,
        ];
    }

    private function requireStrings(mixed $block, array $fields, string $path): array
    {
        if (! is_array($block)) {
            throw AiGenerationException::invalidStructure("блок {$path} отсутствует или не является объектом");
        }

        $result = [];
        foreach ($fields as $field) {
            $value = $block[$field] ?? null;

            if (! is_string($value) || trim($value) === '') {
                throw AiGenerationException::invalidStructure("в {$path} нет строкового поля {$field}");
            }

            $result[$field] = trim($value);
        }

        return $result;
    }
}
