<?php

namespace Tests\Feature;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Jobs\GenerateSiteJob;
use App\Models\Project;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateSiteJobTest extends TestCase
{
    use RefreshDatabase;

    private function project(): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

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

            public function generate(string $prompt): string
            {
                if ($this->result instanceof \Throwable) {
                    throw $this->result;
                }

                return $this->result;
            }
        });
    }

    public function test_successful_generation_completes_project_and_notifies_user(): void
    {
        $this->fakeAi(json_encode([
            'hero' => ['headline' => 'H', 'subheadline' => 'S', 'cta_button' => 'C'],
            'services' => [['title' => 'T', 'description' => 'D', 'icon' => 'I']],
            'about' => ['title' => 'A', 'text' => 'B'],
        ]));
        $this->mock(TelegramService::class)
            ->shouldReceive('sendSiteReadyMessage')->once()
            ->with(817523376, 'ivan-test', 'https://new-tunnel.ngrok-free.app/site/ivan-test');

        $project = $this->project();
        GenerateSiteJob::dispatchSync($project, 'https://new-tunnel.ngrok-free.app/site/ivan-test');

        $project->refresh();
        $this->assertSame(ProjectStatus::COMPLETED, $project->status);
        $this->assertSame('H', $project->ai_content['hero']['headline']);
    }

    public function test_configuration_error_fails_immediately_without_retries(): void
    {
        $this->fakeAi(AiGenerationException::configuration('нет ключа'));
        $this->mock(TelegramService::class)
            ->shouldReceive('sendErrorMessage')->once()->with(817523376);

        $project = $this->project();

        try {
            GenerateSiteJob::dispatchSync($project);
        } catch (\Throwable) {
            // sync-очередь может пробросить исключение — нас интересует статус проекта
        }

        $project->refresh();
        $this->assertSame(ProjectStatus::FAILED, $project->status);
        $this->assertStringContainsString('нет ключа', $project->generation_error);
    }

    public function test_job_timeout_is_less_than_queue_retry_after(): void
    {
        $job = new GenerateSiteJob($this->project());

        $this->assertLessThan(config('queue.connections.redis.retry_after'), $job->timeout);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout);
    }
}
