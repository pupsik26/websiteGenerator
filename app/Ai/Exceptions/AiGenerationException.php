<?php

namespace App\Ai\Exceptions;

use Exception;

class AiGenerationException extends Exception
{
    public static function invalidJson(string $response): self
    {
        return new self("ИИ вернул невалидный JSON: " . mb_substr($response, 0, 200));
    }

    public static function apiError(string $message, int $code = 0): self
    {
        return new self("Ошибка API ИИ ({$code}): {$message}", $code);
    }

    public static function timeout(): self
    {
        return new self("Превышено время ожидания ответа от ИИ");
    }
}
