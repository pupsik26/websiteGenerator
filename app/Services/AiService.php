<?php

namespace App\Services;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use App\Enums\ProjectTheme;
use Illuminate\Support\Facades\Log;

class AiService
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly AiProviderInterface $aiProvider,
        private readonly LandingPromptBuilder $promptBuilder,
    ) {}

    public function generateLandingContent(ProjectData $data): array
    {
        $prompt = $this->promptBuilder->buildForLanding($data);

        $lastException = null;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            try {
                Log::info("AI генерация: попытка {$attempt}");

                $rawResponse = $this->aiProvider->generate($prompt);
                $content = $this->parseJsonResponse($rawResponse);

                $this->validateStructure($content);

                Log::info('AI генерация: успешно', [
                    'attempt' => $attempt,
                    'theme' => $content['theme_hint'] ?? 'unknown',
                ]);

                return $content;
            } catch (AiGenerationException $e) {
                $lastException = $e;
                Log::warning("AI генерация: попытка {$attempt} не удалась", [
                    'error' => $e->getMessage(),
                ]);

                if ($attempt < self::MAX_ATTEMPTS) {
                    sleep(2 * $attempt);
                }
            }
        }

        throw $lastException;
    }

    private function parseJsonResponse(string $response): array
    {
        $cleaned = preg_replace('/^```json\s*/i', '', $response);
        $cleaned = preg_replace('/^```\s*/', '', $cleaned);
        $cleaned = preg_replace('/\s*```\s*$/', '', $cleaned);
        $cleaned = trim($cleaned);

        if (preg_match('/\{[\s\S]*\}/', $cleaned, $matches)) {
            $jsonString = $matches[0];
        } else {
            $jsonString = $cleaned;
        }

        $data = json_decode($jsonString, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw AiGenerationException::invalidJson($response);
        }

        return $data;
    }

    private function validateStructure(array $data): void
    {
        $required = ['hero', 'services', 'about', 'theme_hint'];

        foreach ($required as $field) {
            if (!isset($data[$field])) {
                throw AiGenerationException::invalidJson(
                    "Отсутствует обязательное поле: {$field}"
                );
            }
        }

        if (!is_array($data['services']) || empty($data['services'])) {
            throw AiGenerationException::invalidJson("services должен быть непустым массивом");
        }

        // Валидация темы через Enum
        $validThemes = ProjectTheme::values();
        if (!in_array($data['theme_hint'], $validThemes, true)) {
            // Если ИИ вернул неправильную тему — подменяем на дефолтную
            $data['theme_hint'] = ProjectTheme::MIDNIGHT->value;
        }
    }
}
