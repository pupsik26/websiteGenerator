<?php

namespace Tests\Feature;

use App\Ai\Contracts\AiProviderInterface;
use App\Ai\Exceptions\AiGenerationException;
use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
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

            public function generate(string $prompt, string $model, int $timeout = 60, int $maxTokens = 2000): string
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

    public function test_premium_ai_choice_saves_design_preset_its_fallback_theme_and_layout_outside_content(): void
    {
        $project = $this->tieredProject(SiteTier::PREMIUM, 'ai');
        $this->fakeAi(json_encode($this->paidContent() + [
            'layout' => ['hero-c', 'about-a', 'services-b', 'contacts-a'],
            'design_preset' => 'florist',
        ]));

        GenerateSiteJob::dispatchSync($project);

        $project->refresh();
        $this->assertSame('florist', $project->design_preset);
        $this->assertSame(ProjectTheme::FOREST, $project->theme);
        $this->assertSame(['hero-c', 'about-a', 'services-b', 'contacts-a'], $project->layout);
        $this->assertSame('Заголовок', $project->ai_content['seo']['title']);
        $this->assertArrayNotHasKey('layout', $project->ai_content);
        $this->assertArrayNotHasKey('design_preset', $project->ai_content);
    }

    public function test_premium_without_design_presets_flag_keeps_ai_theme(): void
    {
        config(['billing.tiers.premium.design_presets' => false]);
        $project = $this->tieredProject(SiteTier::PREMIUM, 'ai');
        $this->fakeAi(json_encode($this->paidContent() + ['theme' => 'forest', 'design_preset' => 'florist']));

        GenerateSiteJob::dispatchSync($project);

        $project->refresh();
        $this->assertSame(ProjectTheme::FOREST, $project->theme);
        $this->assertNull($project->design_preset);
        $this->assertArrayNotHasKey('theme', $project->ai_content);
    }

    public function test_regeneration_with_manual_theme_drops_previous_design_preset(): void
    {
        $project = $this->tieredProject(SiteTier::PREMIUM, 'ocean');
        $project->update(['design_preset' => 'florist', 'theme' => ProjectTheme::OCEAN]);
        $this->fakeAi(json_encode($this->paidContent() + ['design_preset' => 'beauty', 'theme' => 'forest']));

        GenerateSiteJob::dispatchSync($project);

        $project->refresh();
        $this->assertNull($project->design_preset);
        $this->assertSame(ProjectTheme::OCEAN, $project->theme);
    }

    public function test_standard_tier_never_gets_design_preset(): void
    {
        $project = $this->tieredProject(SiteTier::STANDARD, 'ai');
        $this->fakeAi(json_encode($this->paidContent() + ['design_preset' => 'florist', 'theme' => 'forest']));

        GenerateSiteJob::dispatchSync($project);

        $project->refresh();
        $this->assertNull($project->design_preset);
        $this->assertSame(ProjectTheme::MIDNIGHT, $project->theme);
    }

    private function tieredProject(SiteTier $tier, string $themePreference): Project
    {
        $project = $this->project();
        $project->update([
            'tier' => $tier,
            'raw_data' => array_merge($project->raw_data, ['theme_preference' => $themePreference]),
        ]);
        $this->mock(TelegramService::class)->shouldIgnoreMissing();

        return $project;
    }

    /**
     * @return array<string, mixed>
     */
    private function paidContent(): array
    {
        return [
            'hero' => ['headline' => 'H', 'subheadline' => 'S', 'cta_button' => 'C'],
            'services' => [['title' => 'T', 'description' => 'D', 'icon' => 'I']],
            'about' => ['title' => 'A', 'text' => 'B'],
            'seo' => ['title' => 'Заголовок', 'description' => 'Описание'],
        ];
    }
}
