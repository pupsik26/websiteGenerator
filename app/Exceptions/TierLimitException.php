<?php

namespace App\Exceptions;

use App\Enums\SiteTier;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Превышен лимит уровня (число сайтов, повторных генераций) или действие недоступно на уровне.
 */
class TierLimitException extends RuntimeException
{
    public static function sitesLimit(int $limit): self
    {
        return new self("Достигнут лимит сайтов на вашем тарифе: {$limit}. Улучшите тариф, чтобы создать больше сайтов.");
    }

    public static function regenerationsLimit(int $limit): self
    {
        return new self("Лимит повторных генераций для этого сайта исчерпан: {$limit}. Улучшите тариф, чтобы продолжить.");
    }

    public static function alreadyAtTier(): self
    {
        return new self('Сайт уже создан на вашем текущем тарифе, улучшать нечего.');
    }

    public static function sameTier(): self
    {
        return new self('Сайт уже создан на этом тарифе. Выберите другой тариф.');
    }

    public static function tierUnavailable(SiteTier $tier): self
    {
        return new self("Тариф «{$tier->label()}» вам недоступен: он выше вашего текущего тарифа.");
    }

    public static function subscriptionEnded(): self
    {
        return new self('Подписка закончилась. Продлите её, чтобы перегенерировать этот сайт.');
    }

    public static function generationInProgress(): self
    {
        return new self('Сайт сейчас генерируется. Дождитесь завершения.');
    }

    public static function designPresetsUnavailable(): self
    {
        return new self('Смена стиля доступна на тарифе «'.SiteTier::PREMIUM->label().'».');
    }

    public static function siteNotReady(): self
    {
        return new self('Стиль можно сменить, когда сайт готов.');
    }

    public static function unknownDesignPreset(): self
    {
        return new self('Такого стиля нет среди вариантов для этого сайта.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
    }
}
