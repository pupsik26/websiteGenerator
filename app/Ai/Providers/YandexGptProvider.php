<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YandexGptProvider implements AiProviderInterface
{
    private const IAM_URL = 'https://iam.api.cloud.yandex.net/iam/v1/tokens';
    private const GPT_URL = 'https://llm.api.cloud.yandex.net/foundationModels/v1/completion';

    public function __construct(
        private readonly string $keyFilePath,
        private readonly string $folderId,
        private readonly string $model = 'yandexgpt-lite',
        private readonly int $timeout = 60,
    ) {}

    public function generate(string $prompt): string
    {
        try {
            $iamToken = $this->getIamToken();

            $response = Http::withOptions(['proxy' => null])
                ->timeout($this->timeout)
                ->withHeaders([
                    'Authorization' => "Bearer {$iamToken}",
                    'Content-Type' => 'application/json',
                    'x-folder-id' => $this->folderId,
                ])
                ->post(self::GPT_URL, [
                    'modelUri' => "gpt://{$this->folderId}/{$this->model}/latest",
                    'completionOptions' => [
                        'stream' => false,
                        'temperature' => 0.7,
                        'maxTokens' => '2000',
                    ],
                    'messages' => [
                        [
                            'role' => 'system',
                            'text' => 'Ты — эксперт-копирайтер для лендингов малого бизнеса. Отвечай ТОЛЬКО валидным JSON без markdown, без комментариев, без пояснений.',
                        ],
                        [
                            'role' => 'user',
                            'text' => $prompt,
                        ],
                    ],
                ]);

            if ($response->failed()) {
                throw AiGenerationException::apiError(
                    $response->body(),
                    $response->status()
                );
            }

            $content = $response->json('result.alternatives.0.message.text');

            if (empty($content)) {
                throw AiGenerationException::apiError('Пустой ответ от YandexGPT');
            }

            Log::info('YandexGPT API: успешный ответ', [
                'model' => $this->model,
                'prompt_length' => mb_strlen($prompt),
                'response_length' => mb_strlen($content),
            ]);

            return $content;
        } catch (AiGenerationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('YandexGPT API: неизвестная ошибка', [
                'error' => $e->getMessage(),
            ]);
            throw AiGenerationException::apiError($e->getMessage());
        }
    }

    private function getIamToken(): string
    {
        if (!file_exists($this->keyFilePath)) {
            throw new \Exception("Файл ключа Yandex не найден по пути: {$this->keyFilePath}");
        }

        $keyData = json_decode(file_get_contents($this->keyFilePath), true);

        if (!isset($keyData['id'], $keyData['service_account_id'], $keyData['private_key'])) {
            throw new \Exception("Неверный формат файла ключа Yandex.");
        }

        $now = time();
        $payload = [
            'aud' => 'https://iam.api.cloud.yandex.net/iam/v1/tokens',
            'iss' => $keyData['service_account_id'],
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $headers = [
            'kid' => $keyData['id'],
        ];

        $jwt = JWT::encode($payload, $keyData['private_key'], 'PS256', null, $headers);

        $response = Http::withOptions(['proxy' => null])->post(self::IAM_URL, [
            'jwt' => $jwt,
        ]);

        if ($response->failed()) {
            throw AiGenerationException::apiError(
                'Не удалось получить IAM-токен: ' . $response->body(),
                $response->status()
            );
        }

        return $response->json('iamToken');
    }
}
