<?php

namespace App\Console\Commands;

use App\Services\StatsReportService;
use App\Services\TelegramService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class StatsDailyReport extends Command
{
    protected $signature = 'stats:daily-report';

    protected $description = 'Отправить владельцу в Telegram сводку за прошедший день';

    public function handle(StatsReportService $report, TelegramService $telegram): int
    {
        $yesterday = Carbon::now((string) config('stats.timezone'))->subDay();

        $telegram->sendAdminAlert($report->format($yesterday, $yesterday));
        $this->info('Сводка отправлена.');

        return self::SUCCESS;
    }
}
