<?php

namespace App\Ai\Providers;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use Illuminate\Http\Client\ConnectionException;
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
        if ($this->apiKey === '') {
            throw AiGenerationException::configuration('не задан QWEN_API_KEY');
        }

        try {
            $response = Http::timeout($this->timeout)
                ->withToken($this->apiKey)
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
        } catch (ConnectionException $e) {
            Log::warning('Qwen API: нет соединения или таймаут', ['error' => $e->getMessage()]);

            throw AiGenerationException::timeout($e);
        }

        if ($response->failed()) {
            throw AiGenerationException::apiError($response->body(), $response->status());
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw AiGenerationException::apiError('Пустой ответ от Qwen');
        }

        Log::info('Qwen API: успешный ответ', [
            'model' => $this->model,
            'prompt_length' => mb_strlen($prompt),
            'response_length' => mb_strlen($content),
        ]);

        return $content;
    }
}
