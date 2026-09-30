<?php

namespace App\Services;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Ai\Prompts\LandingPromptBuilder;
use App\DTO\ProjectData;
use Illuminate\Support\Facades\Log;

class AiService
{
    private const int MAX_ATTEMPTS = 3;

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
                ]);

                return $content;
            } catch (\Throwable $e) {
                $lastException = $e;

                $errorMsg = $e instanceof AiGenerationException
                    ? $e->getMessage()
                    : 'Системная ошибка: ' . $e->getMessage();

                Log::warning("AI генерация: попытка {$attempt} не удалась", [
                    'error' => $errorMsg,
                ]);

                if ($attempt < self::MAX_ATTEMPTS) {
                    sleep(2 * $attempt);
                }
            }
        }

        throw $lastException ?? new AiGenerationException('Неизвестная ошибка генерации');
    }

    private function parseJsonResponse(string $response): array
    {
        $cleaned = preg_replace('/^```(?:json)?\s*/i', '', trim($response));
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
        $requiredFields = ['hero', 'services', 'about'];

        foreach ($requiredFields as $field) {
            if (!isset($data[$field])) {
                throw AiGenerationException::invalidJson("Отсутствует обязательное поле: {$field}");
            }
        }

        $heroFields = ['headline', 'subheadline', 'cta_button'];
        foreach ($heroFields as $field) {
            if (!isset($data['hero'][$field])) {
                throw AiGenerationException::invalidJson("В hero отсутствует поле: {$field}");
            }
        }

        $aboutFields = ['title', 'text'];
        foreach ($aboutFields as $field) {
            if (!isset($data['about'][$field])) {
                throw AiGenerationException::invalidJson("В about отсутствует поле: {$field}");
            }
        }

        if (!is_array($data['services']) || count($data['services']) === 0) {
            throw AiGenerationException::invalidJson("Поле services должно быть непустым массивом");
        }

        $serviceFields = ['title', 'description', 'icon'];
        foreach ($data['services'] as $index => $service) {
            foreach ($serviceFields as $field) {
                if (!isset($service[$field])) {
                    throw AiGenerationException::invalidJson("В услуге #{$index} отсутствует поле: {$field}");
                }
            }
        }
    }
}
