<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YandexGptProvider implements AiProviderInterface
{
    private const string IAM_URL = 'https://iam.api.cloud.yandex.net/iam/v1/tokens';

    private const string GPT_URL = 'https://llm.api.cloud.yandex.net/foundationModels/v1/completion';

    private const string IAM_CACHE_KEY = 'yandex:iam_token';

    /** IAM-токен живёт 12 часов, кешируем на 50 минут с запасом */
    private const int IAM_CACHE_TTL = 3000;

    private const int IAM_TIMEOUT = 15;

    private const string SYSTEM_PROMPT = 'Ты — эксперт-копирайтер для лендингов малого бизнеса. Отвечай ТОЛЬКО валидным JSON без markdown, без комментариев, без пояснений.';

    public function __construct(
        private readonly string $keyFilePath,
        private readonly string $folderId,
        private readonly string $model = 'yandexgpt-lite',
        private readonly int $timeout = 60,
    ) {}

    public function generate(string $prompt): string
    {
        $iamToken = $this->getIamToken();

        try {
            $response = Http::withOptions(['proxy' => null])
                ->timeout($this->timeout)
                ->withToken($iamToken)
                ->withHeaders(['x-folder-id' => $this->folderId])
                ->post(self::GPT_URL, [
                    'modelUri' => "gpt://{$this->folderId}/{$this->model}/latest",
                    'completionOptions' => [
                        'stream' => false,
                        'temperature' => 0.7,
                        'maxTokens' => '2000',
                    ],
                    'messages' => [
                        ['role' => 'system', 'text' => self::SYSTEM_PROMPT],
                        ['role' => 'user', 'text' => $prompt],
                    ],
                ]);
        } catch (ConnectionException $e) {
            Log::warning('YandexGPT API: нет соединения или таймаут', ['error' => $e->getMessage()]);

            throw AiGenerationException::timeout($e);
        }

        if ($response->status() === 401) {
            // Токен мог протухнуть раньше срока — сбросим, следующая попытка получит новый
            Cache::forget(self::IAM_CACHE_KEY);
        }

        if ($response->failed()) {
            throw AiGenerationException::apiError($response->body(), $response->status());
        }

        $content = $response->json('result.alternatives.0.message.text');

        if (! is_string($content) || trim($content) === '') {
            throw AiGenerationException::apiError('Пустой ответ от YandexGPT');
        }

        Log::info('YandexGPT API: успешный ответ', [
            'model' => $this->model,
            'prompt_length' => mb_strlen($prompt),
            'response_length' => mb_strlen($content),
        ]);

        return $content;
    }

    private function getIamToken(): string
    {
        // Исключение внутри замыкания не кешируется — следующая попытка повторит запрос
        return Cache::remember(self::IAM_CACHE_KEY, self::IAM_CACHE_TTL, function (): string {
            $keyData = $this->readKeyFile();

            $now = time();
            $jwt = JWT::encode(
                payload: [
                    'aud' => self::IAM_URL,
                    'iss' => $keyData['service_account_id'],
                    'iat' => $now,
                    'exp' => $now + 3600,
                ],
                key: $keyData['private_key'],
                alg: 'PS256',
                head: ['kid' => $keyData['id']],
            );

            try {
                $response = Http::withOptions(['proxy' => null])
                    ->timeout(self::IAM_TIMEOUT)
                    ->post(self::IAM_URL, ['jwt' => $jwt]);
            } catch (ConnectionException $e) {
                throw AiGenerationException::timeout($e);
            }

            if ($response->failed()) {
                throw AiGenerationException::apiError(
                    'Не удалось получить IAM-токен: '.$response->body(),
                    $response->status()
                );
            }

            $iamToken = $response->json('iamToken');

            if (! is_string($iamToken) || $iamToken === '') {
                throw AiGenerationException::apiError("В ответе IAM нет поля 'iamToken'");
            }

            return $iamToken;
        });
    }

    /**
     * @return array{id: string, service_account_id: string, private_key: string}
     */
    private function readKeyFile(): array
    {
        if (! is_file($this->keyFilePath) || ! is_readable($this->keyFilePath)) {
            throw AiGenerationException::configuration("файл ключа Yandex недоступен: {$this->keyFilePath}");
        }

        $keyData = json_decode((string) file_get_contents($this->keyFilePath), true);

        if (! is_array($keyData)) {
            throw AiGenerationException::configuration('файл ключа Yandex — невалидный JSON: '.json_last_error_msg());
        }

        if (! isset($keyData['id'], $keyData['service_account_id'], $keyData['private_key'])) {
            throw AiGenerationException::configuration('в файле ключа Yandex нет id, service_account_id или private_key');
        }

        return $keyData;
    }
}
