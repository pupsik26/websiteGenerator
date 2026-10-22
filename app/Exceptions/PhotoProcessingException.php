<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Фото не удалось обработать (битый файл, слишком большое разрешение, нет расширения GD).
 */
class PhotoProcessingException extends RuntimeException
{
    public static function gdMissing(): self
    {
        return new self('Загрузка фото временно недоступна. Создайте сайт без фото или попробуйте позже.');
    }

    public static function unreadable(): self
    {
        return new self('Не удалось обработать фото: файл повреждён или имеет неподдерживаемый формат.');
    }

    public static function tooLarge(int $maxPixels): self
    {
        return new self('Фото слишком большое по разрешению (не больше '.number_format($maxPixels / 1_000_000, 0).' Мп). Уменьшите его и загрузите снова.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
    }
}
