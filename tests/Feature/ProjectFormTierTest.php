<?php

namespace Tests\Feature;

use App\Enums\SiteTier;
use App\Models\Project;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectFormTierTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Storage::fake('public');
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);
        });
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Иван',
            'niche' => 'ремонт квартир',
            'services' => [['title' => 'Плитка']],
            'phone' => '+79991234567',
            'city' => 'Москва',
        ], $overrides);
    }

    private function paidPayload(array $overrides = []): array
    {
        return $this->payload(array_merge([
            'services' => [['title' => 'Плитка', 'price_from' => 1500]],
            'experience_years' => 12,
            'reviews' => [['author' => 'Анна', 'text' => 'Всё аккуратно']],
            'work_schedule' => 'Пн-Сб 9:00-20:00',
            'service_area' => 'Москва и область',
        ], $overrides));
    }

    private function submit(array $data)
    {
        return $this->postJson('/api/projects', $data, ['X-Telegram-Init-Data' => 'x']);
    }

    public function test_basic_user_extra_fields_and_photos_are_ignored(): void
    {
        $this->submit($this->paidPayload([
            'master_photo' => UploadedFile::fake()->image('me.jpg'),
            'work_photos' => [UploadedFile::fake()->image('w.jpg')],
        ]))->assertOk();

        $project = Project::firstOrFail();
        $this->assertSame(SiteTier::BASIC, $project->tier);
        $this->assertNull($project->raw_data['services'][0]['price_from']);
        foreach (['experience_years', 'reviews', 'work_schedule', 'service_area'] as $key) {
            $this->assertEmpty($project->raw_data[$key] ?? null);
        }
        $this->assertNull($project->photos);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_basic_user_cannot_choose_theme_outside_tier(): void
    {
        $this->submit($this->payload(['theme_preference' => 'sunset']))->assertStatus(422)->assertJsonValidationErrors('theme_preference');
        $this->submit($this->payload(['theme_preference' => 'ai']))->assertStatus(422)->assertJsonValidationErrors('theme_preference');
        $this->submit($this->payload(['theme_preference' => 'ocean']))->assertOk();
    }

    public function test_standard_user_saves_extra_fields_and_may_use_all_themes_but_not_ai_theme(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->paidPayload(['theme_preference' => 'ai']))->assertStatus(422)->assertJsonValidationErrors('theme_preference');
        $this->submit($this->paidPayload(['theme_preference' => 'sunset']))->assertOk();

        $project = Project::firstOrFail();
        $this->assertSame(SiteTier::STANDARD, $project->tier);
        $this->assertSame(12, $project->raw_data['experience_years']);
        $this->assertSame([['title' => 'Плитка', 'price_from' => 1500]], $project->raw_data['services']);
        $this->assertArrayNotHasKey('prices', $project->raw_data);
        $this->assertSame('Анна', $project->raw_data['reviews'][0]['author']);
        $this->assertSame('Москва и область', $project->raw_data['service_area']);
    }

    public function test_premium_user_may_ask_ai_to_choose_theme(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->submit($this->payload(['theme_preference' => 'ai']))->assertOk();

        $this->assertSame('ai', Project::firstOrFail()->raw_data['theme_preference']);
    }

    public function test_paid_fields_are_validated(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->paidPayload([
            'experience_years' => 'много',
            'services' => [['title' => 'Плитка', 'price_from' => 'дорого']],
            'reviews' => array_fill(0, 4, ['author' => 'А', 'text' => 'Б']),
            'work_schedule' => str_repeat('я', 256),
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'experience_years', 'services.0.price_from', 'reviews', 'work_schedule',
        ]);

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_paid_user_uploads_compressed_photos(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->paidPayload([
            'master_photo' => UploadedFile::fake()->image('me.png', 3000, 2000),
            'work_photos' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.webp', 800, 600)],
        ]))->assertOk();

        $project = Project::firstOrFail();
        $this->assertCount(2, $project->photos['works']);
        Storage::disk('public')->assertExists($project->photos['master']);

        [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($project->photos['master']));
        $this->assertSame(1600, $width);
        $this->assertSame(1067, $height);
        $this->assertSame('image/jpeg', getimagesizefromstring(Storage::disk('public')->get($project->photos['works'][0]))['mime']);
    }

    public function test_premium_allows_seven_work_photos_and_rejects_eight(): void
    {
        config(['billing.test_tier' => 'premium']);

        $this->submit($this->paidPayload([
            'master_photo' => UploadedFile::fake()->image('me.jpg'),
            'work_photos' => array_map(fn ($i) => UploadedFile::fake()->image("w{$i}.jpg"), range(1, 7)),
        ]))->assertOk();

        $this->assertCount(7, Project::firstOrFail()->photos['works']);

        $this->submit($this->paidPayload([
            'work_photos' => array_map(fn ($i) => UploadedFile::fake()->image("w{$i}.jpg"), range(1, 8)),
        ]))->assertStatus(422)->assertJsonValidationErrors('work_photos');
    }

    public function test_photo_limits_and_types_are_enforced(): void
    {
        config(['billing.test_tier' => 'standard']);

        $this->submit($this->paidPayload([
            'work_photos' => array_map(fn ($i) => UploadedFile::fake()->image("w{$i}.jpg"), range(1, 4)),
        ]))->assertStatus(422)->assertJsonValidationErrors('work_photos');

        $this->submit($this->paidPayload([
            'master_photo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ]))->assertStatus(422)->assertJsonValidationErrors('master_photo');

        $this->assertDatabaseCount('projects', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_site_limit_returns_readable_error(): void
    {
        $this->submit($this->payload())->assertOk();

        $this->submit($this->payload())
            ->assertStatus(422)
            ->assertJson(['success' => false])
            ->assertJsonPath('message', 'Достигнут лимит сайтов на вашем тарифе: 1. Улучшите тариф, чтобы создать больше сайтов.');
    }
}
