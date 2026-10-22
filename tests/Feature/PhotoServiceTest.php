<?php

namespace Tests\Feature;

use App\Exceptions\PhotoProcessingException;
use App\Services\PhotoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_transparent_png_becomes_jpeg_and_small_images_are_not_upscaled(): void
    {
        $result = app(PhotoService::class)->storeProjectPhotos(5, null, [UploadedFile::fake()->image('a.png', 400, 300)]);

        $path = $result['works'][0];
        $this->assertStringStartsWith('photos/5/', $path);
        $this->assertStringEndsWith('.jpg', $path);
        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([400, 300], [$width, $height]);
        $this->assertNull($result['master']);
    }

    public function test_broken_file_is_rejected_and_nothing_stays_on_disk(): void
    {
        $broken = UploadedFile::fake()->createWithContent('bad.jpg', 'это не картинка');

        try {
            app(PhotoService::class)->storeProjectPhotos(5, null, [UploadedFile::fake()->image('ok.jpg'), $broken]);
            $this->fail('Ожидалось исключение');
        } catch (PhotoProcessingException) {
            $this->assertSame([], Storage::disk('public')->allFiles());
        }
    }

    public function test_delete_removes_stored_photos(): void
    {
        $service = app(PhotoService::class);
        $photos = $service->storeProjectPhotos(5, UploadedFile::fake()->image('m.jpg'), [UploadedFile::fake()->image('w.jpg')]);

        $service->delete($photos);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
