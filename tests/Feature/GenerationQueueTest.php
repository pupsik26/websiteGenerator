<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\SiteTier;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectService;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class GenerationQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        $this->mock(TelegramInitDataService::class, function ($mock) {
            $mock->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);
        });
    }

    private function createSite(): void
    {
        $this->postJson('/api/projects', [
            'name' => 'Иван',
            'niche' => 'ремонт квартир',
            'services' => [['title' => 'Плитка']],
            'phone' => '+79991234567',
            'city' => 'Москва',
        ], ['X-Telegram-Init-Data' => 'x'])->assertOk();
    }

    public function test_premium_user_generation_goes_to_high_queue(): void
    {
        config(['billing.test_tier' => SiteTier::PREMIUM->value]);

        $this->createSite();

        Queue::assertPushedOn(GenerateSiteJob::QUEUE_HIGH, GenerateSiteJob::class);
    }

    public function test_standard_user_generation_goes_to_default_queue(): void
    {
        config(['billing.test_tier' => SiteTier::STANDARD->value]);

        $this->createSite();

        Queue::assertPushedOn(GenerateSiteJob::QUEUE_DEFAULT, GenerateSiteJob::class);
    }

    public function test_basic_user_generation_goes_to_default_queue(): void
    {
        config(['billing.test_tier' => null]);

        $this->createSite();

        Queue::assertPushedOn(GenerateSiteJob::QUEUE_DEFAULT, GenerateSiteJob::class);
    }

    public function test_regeneration_uses_current_user_tier_queue(): void
    {
        config(['billing.test_tier' => SiteTier::PREMIUM->value]);
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);
        $project = Project::create([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'raw_data' => ['name' => 'Иван', 'niche' => 'ремонт', 'services' => [['title' => 'Плитка']], 'phone' => '+79991234567', 'city' => 'Москва'],
            'layout' => ['hero', 'services', 'about', 'contacts'],
            'tier' => SiteTier::PREMIUM,
            'status' => ProjectStatus::FAILED,
        ]);

        app(ProjectService::class)->regenerate($project);

        Queue::assertPushedOn(GenerateSiteJob::QUEUE_HIGH, GenerateSiteJob::class);
    }
}
