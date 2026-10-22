<?php

namespace App\Console\Commands;

use App\Services\StatsReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class StatsReport extends Command
{
    protected $signature = 'stats:report
        {--from= : Первый день периода, ГГГГ-ММ-ДД (по умолчанию вчера)}
        {--to= : Последний день периода, ГГГГ-ММ-ДД (по умолчанию вчера)}';

    protected $description = 'Вывести статистику за период в консоль';

    public function handle(StatsReportService $report): int
    {
        $timezone = (string) config('stats.timezone');
        $yesterday = Carbon::now($timezone)->subDay()->startOfDay();

        try {
            $from = $this->option('from') ? Carbon::createFromFormat('!Y-m-d', (string) $this->option('from'), $timezone) : $yesterday;
            $to = $this->option('to') ? Carbon::createFromFormat('!Y-m-d', (string) $this->option('to'), $timezone) : $yesterday;
        } catch (Throwable) {
            $from = $to = false;
        }

        if (! $from || ! $to) {
            $this->error('Даты задаются в формате ГГГГ-ММ-ДД.');

            return self::FAILURE;
        }

        if ($from->gt($to)) {
            $this->error('--from не может быть позже --to.');

            return self::FAILURE;
        }

        $this->line($report->format($from, $to));

        return self::SUCCESS;
    }
}
