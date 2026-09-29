<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QwenProvider implements AiProviderInterface
{
    private const API_URL = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = 'qwen-plus',
        private readonly int $timeout = 60,
    ) {}

    public function generate(string $prompt): string
    {
        try {
            $response = Http::timeout($this->timeout)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post(self::API_URL, [
                    'model' => $this->model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Ты — эксперт-копирайтер для лендингов малого бизнеса. Отвечай ТОЛЬКО валидным JSON без markdown, без комментариев, без пояснений.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                    'temperature' => 0.7,
                    'response_format' => ['type' => 'json_object'],
                ]);

            if ($response->failed()) {
                throw AiGenerationException::apiError(
                    $response->body(),
                    $response->status()
                );
            }

            $content = $response->json('choices.0.message.content');

            if (empty($content)) {
                throw AiGenerationException::apiError('Пустой ответ от ИИ');
            }

            Log::info('Qwen API: успешный ответ', [
                'model' => $this->model,
                'prompt_length' => mb_strlen($prompt),
                'response_length' => mb_strlen($content),
            ]);

            return $content;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Qwen API: таймаут', ['error' => $e->getMessage()]);
            throw AiGenerationException::timeout();
        } catch (AiGenerationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Qwen API: неизвестная ошибка', [
                'error' => $e->getMessage(),
            ]);
            throw AiGenerationException::apiError($e->getMessage());
        }
    }
}
