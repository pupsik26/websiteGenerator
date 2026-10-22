<?php

namespace Tests\Feature;

use App\Enums\AnalyticsEventType;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class StatsReportTest extends TestCase
{
    use RefreshDatabase;

    private function userAt(string $moment, ?string $source, int $telegramId): void
    {
        $user = User::create(['name' => 'Тест', 'telegram_id' => $telegramId, 'first_name' => 'Тест', 'source' => $source]);
        $user->forceFill(['created_at' => Carbon::parse($moment, 'Europe/Moscow')->utc()])->save();
    }

    private function eventAt(string $moment, AnalyticsEventType|string $type): void
    {
        DB::table('analytics_events')->insert([
            'type' => $type instanceof AnalyticsEventType ? $type->value : $type,
            'created_at' => Carbon::parse($moment, 'Europe/Moscow')->utc(),
        ]);
    }

    private function viewsOn(string $date, int $views): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'user_id' => User::query()->value('id'),
            'slug' => 'p-'.$date,
            'raw_data' => '{}',
            'layout' => '[]',
            'theme' => 'midnight',
            'status' => 'completed',
        ]);
        DB::table('project_daily_views')->insert(['project_id' => $projectId, 'date' => $date, 'views' => $views]);
    }

    private function seedYesterdayAndOlderData(): void
    {
        // «Сегодня» 22.10 по Москве; вчера — 21.10
        $this->travelTo(Carbon::parse('2026-10-22 09:00', 'Europe/Moscow'));

        $this->userAt('2026-10-21 00:30', 'site_15', 1);
        $this->userAt('2026-10-21 23:30', 'site_15', 2);
        $this->userAt('2026-10-21 12:00', null, 3);
        $this->userAt('2026-10-20 12:00', 'ad_vk1', 4);
        $this->userAt('2026-10-22 08:00', 'ad_vk1', 5);

        $this->eventAt('2026-10-21 10:00', AnalyticsEventType::PROJECT_CREATED);
        $this->eventAt('2026-10-21 11:00', AnalyticsEventType::PROJECT_CREATED);
        $this->eventAt('2026-10-21 12:00', AnalyticsEventType::GENERATION_FAILED);
        $this->eventAt('2026-10-21 13:00', 'payment_succeeded');
        $this->eventAt('2026-10-21 14:00', AnalyticsEventType::LEAD_RECEIVED);
        $this->eventAt('2026-10-21 15:00', AnalyticsEventType::LEAD_RECEIVED);
        $this->eventAt('2026-10-20 10:00', AnalyticsEventType::PROJECT_CREATED);
        $this->eventAt('2026-10-20 11:00', AnalyticsEventType::LEAD_RECEIVED);

        $this->viewsOn('2026-10-21', 7);
        $this->viewsOn('2026-10-20', 100);
    }

    public function test_daily_report_is_sent_to_admin_for_previous_day(): void
    {
        $this->seedYesterdayAndOlderData();

        $this->mock(TelegramService::class)
            ->shouldReceive('sendAdminAlert')->once()
            ->with(\Mockery::on(function (string $text) {
                return str_contains($text, '21.10.2026')
                    && str_contains($text, 'Новые пользователи: 3')
                    && str_contains($text, 'site_15: 2')
                    && str_contains($text, 'без метки: 1')
                    && str_contains($text, 'Создано сайтов: 2')
                    && str_contains($text, 'Ошибки генерации: 1')
                    && str_contains($text, 'Оплаты: 1')
                    && str_contains($text, 'Просмотры сайтов: 7')
                    && str_contains($text, 'Заявок: 2');
            }));

        $this->artisan('stats:daily-report')->assertSuccessful();
    }

    public function test_report_for_period_prints_totals_to_console(): void
    {
        $this->seedYesterdayAndOlderData();

        $this->assertSame(0, Artisan::call('stats:report', ['--from' => '2026-10-20', '--to' => '2026-10-21']));

        $output = Artisan::output();
        $this->assertStringContainsString('20.10.2026 - 21.10.2026', $output);
        $this->assertStringContainsString('Новые пользователи: 4', $output);
        $this->assertStringContainsString('ad_vk1: 1', $output);
        $this->assertStringContainsString('Создано сайтов: 3', $output);
        $this->assertStringContainsString('Просмотры сайтов: 107', $output);
        $this->assertStringContainsString('Заявок: 3', $output);
    }

    public function test_report_defaults_to_yesterday(): void
    {
        $this->seedYesterdayAndOlderData();

        $this->assertSame(0, Artisan::call('stats:report'));

        $this->assertStringContainsString('Просмотры сайтов: 7', Artisan::output());
    }

    public function test_report_rejects_invalid_period(): void
    {
        $this->artisan('stats:report', ['--from' => 'вчера'])->assertFailed();
        $this->artisan('stats:report', ['--from' => '2026-10-21', '--to' => '2026-10-20'])->assertFailed();
    }

    public function test_daily_report_is_scheduled_at_configured_time(): void
    {
        $event = collect(Schedule::events())
            ->first(fn ($event) => str_contains((string) $event->command, 'stats:daily-report'));

        $this->assertNotNull($event);
        $this->assertSame('0 9 * * *', $event->expression);
        $this->assertSame('Europe/Moscow', (string) $event->timezone);
    }
}
