<?php

namespace App\Ai\Exceptions;

use Exception;
use Throwable;

class AiGenerationException extends Exception
{
    /**
     * @param  bool  $retryable  Имеет ли смысл повторять запрос (сбой сети, 5xx, невалидный ответ ИИ).
     *                           Ошибки конфигурации (нет ключа, 401/403) повторять бессмысленно.
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public readonly bool $retryable = true,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function invalidJson(string $response): self
    {
        return new self('ИИ вернул невалидный JSON: '.mb_substr($response, 0, 200));
    }

    public static function invalidStructure(string $reason): self
    {
        return new self('ИИ вернул JSON неверной структуры: '.$reason);
    }

    public static function apiError(string $message, int $code = 0): self
    {
        // 429 и 5xx — временные сбои; остальные 4xx — ошибка запроса или доступа
        $retryable = $code === 0 || $code === 429 || $code >= 500;

        return new self("Ошибка API ИИ ({$code}): ".mb_substr($message, 0, 500), $code, null, $retryable);
    }

    public static function timeout(?Throwable $previous = null): self
    {
        return new self('Превышено время ожидания ответа от ИИ', 0, $previous);
    }

    public static function configuration(string $message): self
    {
        return new self('Ошибка конфигурации ИИ: '.$message, 0, null, false);
    }
}
