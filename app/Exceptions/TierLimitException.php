<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Превышен лимит уровня (число сайтов, повторных генераций) или действие недоступно на уровне.
 */
class TierLimitException extends RuntimeException
{
    public static function sitesLimit(int $limit): self
    {
        return new self("Достигнут лимит сайтов на вашем уровне: {$limit}. Улучшите тариф, чтобы создать больше сайтов.");
    }

    public static function regenerationsLimit(int $limit): self
    {
        return new self("Лимит повторных генераций для этого сайта исчерпан: {$limit}. Улучшите тариф, чтобы продолжить.");
    }

    public static function alreadyAtTier(): self
    {
        return new self('Сайт уже создан на вашем текущем уровне, улучшать нечего.');
    }

    public static function subscriptionEnded(): self
    {
        return new self('Подписка закончилась. Продлите её, чтобы перегенерировать этот сайт.');
    }

    public static function generationInProgress(): self
    {
        return new self('Сайт сейчас генерируется. Дождитесь завершения.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
    }
}
