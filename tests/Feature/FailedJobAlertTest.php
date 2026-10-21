<?php

namespace Tests\Feature;

use App\Services\TelegramService;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use RuntimeException;
use Telegram\Bot\Api;
use Tests\TestCase;

class FailedJobAlertTest extends TestCase
{
    private function failedEvent(string $message = 'Boom'): JobFailed
    {
        $job = $this->mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\GenerateSiteJob');
        $job->shouldReceive('getQueue')->andReturn('default');

        return new JobFailed('redis', $job, new RuntimeException($message));
    }

    public function test_failed_job_sends_alert_to_owner(): void
    {
        $this->mock(TelegramService::class)
            ->shouldReceive('sendAdminAlert')
            ->once()
            ->with(\Mockery::on(fn (string $text) => str_contains($text, 'GenerateSiteJob') && str_contains($text, 'Boom')));

        event($this->failedEvent());
    }

    public function test_alert_is_skipped_without_admin_chat(): void
    {
        config(['services.telegram.admin_chat_id' => null]);

        $api = $this->mock(Api::class);
        $api->shouldNotReceive('sendMessage');

        app(TelegramService::class)->sendAdminAlert('test');
    }

    public function test_alert_goes_to_configured_chat(): void
    {
        config(['services.telegram.admin_chat_id' => '42']);

        $this->mock(Api::class)
            ->shouldReceive('sendMessage')
            ->once()
            ->with(\Mockery::on(fn (array $p) => $p['chat_id'] === '42' && $p['text'] === 'test'));

        app(TelegramService::class)->sendAdminAlert('test');
    }
}
