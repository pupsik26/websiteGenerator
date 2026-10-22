<?php

namespace App\Services;

use App\Exceptions\PhotoProcessingException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Загрузка фото мастера и работ: диск public, уменьшение и пересжатие в JPEG через GD.
 * Исходный файл не сохраняется, поэтому EXIF (включая геометки) в итоговом фото нет.
 */
class PhotoService
{
    /** Защита памяти: больше этого числа пикселей файл не декодируем */
    private const int MAX_PIXELS = 40_000_000;

    private const string DISK = 'public';

    /**
     * Сохранить фото проекта.
     *
     * @param  list<UploadedFile>  $works
     * @return array{master: ?string, works: list<string>}
     *
     * @throws PhotoProcessingException
     */
    public function storeProjectPhotos(int $userId, ?UploadedFile $master, array $works): array
    {
        if (($master !== null || $works !== []) && (! extension_loaded('gd') || ! function_exists('imagejpeg'))) {
            throw PhotoProcessingException::gdMissing();
        }

        $saved = [];

        try {
            $masterPath = $master ? $saved[] = $this->store($master, $userId) : null;
            $workPaths = [];
            foreach ($works as $work) {
                $workPaths[] = $saved[] = $this->store($work, $userId);
            }
        } catch (PhotoProcessingException $e) {
            // Не оставляем наполовину загруженный набор
            Storage::disk(self::DISK)->delete($saved);

            throw $e;
        }

        return ['master' => $masterPath, 'works' => $workPaths];
    }

    /**
     * Удалить ранее сохранённые фото
     *
     * @param  array{master?: ?string, works?: list<string>}|null  $photos
     */
    public function delete(?array $photos): void
    {
        if (! $photos) {
            return;
        }

        $paths = array_filter([$photos['master'] ?? null, ...($photos['works'] ?? [])], 'is_string');
        Storage::disk(self::DISK)->delete(array_values($paths));
    }

    private function store(UploadedFile $file, int $userId): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);

        if ($info === false) {
            throw PhotoProcessingException::unreadable();
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw PhotoProcessingException::tooLarge(self::MAX_PIXELS);
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw PhotoProcessingException::unreadable();
        }

        $image = $this->applyOrientation($image, $bytes);
        $image = $this->fitToMaxSide($image, max((int) config('billing.photos.max_side', 1600), 100));
        $image = $this->flattenOnWhite($image);

        ob_start();
        imagejpeg($image, null, min(max((int) config('billing.photos.quality', 82), 10), 100));
        $jpeg = (string) ob_get_clean();

        $path = "photos/{$userId}/".Str::ulid()->toBase32().'.jpg';
        Storage::disk(self::DISK)->put($path, $jpeg);

        return $path;
    }

    /**
     * Поворот по EXIF-ориентации (фото с телефона), если доступно расширение exif
     */
    private function applyOrientation(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private function fitToMaxSide(GdImage $image, int $maxSide): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min($maxSide / max($width, $height), 1);

        if ($scale >= 1) {
            return $image;
        }

        return imagescale($image, max((int) round($width * $scale), 1), max((int) round($height * $scale), 1)) ?: $image;
    }

    /**
     * Прозрачность PNG/WebP превращаем в белый фон: JPEG прозрачности не поддерживает
     */
    private function flattenOnWhite(GdImage $image): GdImage
    {
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $canvas;
    }
}
