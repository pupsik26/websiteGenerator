<?php

namespace Tests\Feature;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Enums\AnalyticsEventType;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Jobs\GenerateSiteJob;
use App\Models\AnalyticsEvent;
use App\Models\Project;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\TelegramInitDataService;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function project(): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван', 'source' => 'ad_vk1']);

        return Project::create([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'raw_data' => ['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'],
            'theme' => ProjectTheme::MIDNIGHT,
            'layout' => ['hero', 'services', 'about', 'contacts'],
            'status' => ProjectStatus::PENDING,
        ]);
    }

    private function fakeAi(string|\Throwable $result): void
    {
        $this->app->instance(AiProviderInterface::class, new class($result) implements AiProviderInterface
        {
            public function __construct(private readonly string|\Throwable $result) {}

            public function generate(string $prompt, string $model, int $timeout = 60, int $maxTokens = 2000): string
            {
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        });
    }

    public function test_record_stores_event_with_user_source_and_payload(): void
    {
        $project = $this->project();

        app(AnalyticsService::class)->record(AnalyticsEventType::PROJECT_CREATED, $project->user, $project, ['theme' => 'midnight']);

        $event = AnalyticsEvent::sole();
        $this->assertSame(AnalyticsEventType::PROJECT_CREATED, $event->type);
        $this->assertSame($project->user_id, $event->user_id);
        $this->assertSame($project->id, $event->project_id);
        $this->assertSame('ad_vk1', $event->source);
        $this->assertSame(['theme' => 'midnight'], $event->payload);
        $this->assertNotNull($event->created_at);
    }

    public function test_start_command_records_bot_started_with_source(): void
    {
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        config(['services.telegram.webhook_secret' => 'secret']);

        $this->postJson('/api/webhook/telegram', [
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => 555, 'type' => 'private'],
                'from' => ['id' => 817523376, 'first_name' => 'Вадим'],
                'text' => '/start site_15',
            ],
        ], ['X-Telegram-Bot-Api-Secret-Token' => 'secret'])->assertOk();

        $event = AnalyticsEvent::sole();
        $this->assertSame(AnalyticsEventType::BOT_STARTED, $event->type);
        $this->assertSame('site_15', $event->source);
        $this->assertSame(User::sole()->id, $event->user_id);
    }

    public function test_project_creation_records_project_created(): void
    {
        Queue::fake();
        $this->mock(TelegramService::class)->shouldIgnoreMissing();
        $this->mock(TelegramInitDataService::class)
            ->shouldReceive('validate')->andReturn(['id' => 817523376, 'first_name' => 'Вадим']);

        $this->postJson('/api/projects', [
            'name' => 'Иван',
            'niche' => 'ремонт квартир',
            'services' => [['title' => 'Косметический ремонт']],
            'phone' => '+79991234567',
            'city' => 'Москва',
            'theme_preference' => 'midnight',
        ], ['X-Telegram-Init-Data' => 'signed_init_data'])->assertSuccessful();

        $event = AnalyticsEvent::sole();
        $this->assertSame(AnalyticsEventType::PROJECT_CREATED, $event->type);
        $this->assertSame(Project::sole()->id, $event->project_id);
    }

    public function test_successful_generation_records_site_generated(): void
    {
        $this->fakeAi(json_encode([
            'hero' => ['headline' => 'H', 'subheadline' => 'S', 'cta_button' => 'C'],
            'services' => [['title' => 'T', 'description' => 'D', 'icon' => 'I']],
            'about' => ['title' => 'A', 'text' => 'B'],
        ]));
        $this->mock(TelegramService::class)->shouldIgnoreMissing();

        $project = $this->project();
        GenerateSiteJob::dispatchSync($project);

        $event = AnalyticsEvent::sole();
        $this->assertSame(AnalyticsEventType::SITE_GENERATED, $event->type);
        $this->assertSame($project->id, $event->project_id);
    }

    public function test_failed_generation_records_generation_failed(): void
    {
        $this->fakeAi(AiGenerationException::configuration('нет ключа'));
        $this->mock(TelegramService::class)->shouldIgnoreMissing();

        $project = $this->project();

        try {
            GenerateSiteJob::dispatchSync($project);
        } catch (\Throwable) {
            // sync-очередь может пробросить исключение — нас интересует событие
        }

        $event = AnalyticsEvent::sole();
        $this->assertSame(AnalyticsEventType::GENERATION_FAILED, $event->type);
        $this->assertStringContainsString('нет ключа', $event->payload['error']);
    }
}
