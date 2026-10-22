<?php

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StatsReportService
{
    /**
     * Собрать сводку за период (включительно). Даты — дни в часовом поясе статистики.
     *
     * @return array{
     *     from: string,
     *     to: string,
     *     new_users: int,
     *     users_by_source: array<string, int>,
     *     projects_created: int,
     *     generation_failed: int,
     *     payments: int,
     *     renewals: int,
     *     expired: int,
     *     views: int,
     *     leads: int,
     * }
     */
    public function build(Carbon $from, Carbon $to): array
    {
        $timezone = (string) config('stats.timezone');
        $start = Carbon::parse($from->toDateString(), $timezone)->startOfDay()->utc();
        $end = Carbon::parse($to->toDateString(), $timezone)->endOfDay()->utc();

        $usersBySource = User::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('source, count(*) as total')
            ->groupBy('source')
            ->orderByDesc('total')
            ->pluck('total', 'source')
            ->mapWithKeys(fn ($total, $source) => [($source ?: 'без метки') => (int) $total])
            ->all();

        $eventCount = fn (string $type): int => AnalyticsEvent::query()
            ->where('type', $type)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'new_users' => array_sum($usersBySource),
            'users_by_source' => $usersBySource,
            'projects_created' => $eventCount(AnalyticsEventType::PROJECT_CREATED->value),
            'generation_failed' => $eventCount(AnalyticsEventType::GENERATION_FAILED->value),
            'payments' => $eventCount(AnalyticsEventType::PAYMENT_SUCCEEDED->value),
            'renewals' => $eventCount(AnalyticsEventType::SUBSCRIPTION_RENEWED->value),
            'expired' => $eventCount(AnalyticsEventType::SUBSCRIPTION_EXPIRED->value),
            'views' => (int) DB::table('project_daily_views')
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->sum('views'),
            'leads' => $eventCount(AnalyticsEventType::LEAD_RECEIVED->value),
        ];
    }

    /**
     * Текст сводки для Telegram и консоли.
     */
    public function format(Carbon $from, Carbon $to): string
    {
        $report = $this->build($from, $to);

        $period = $report['from'] === $report['to']
            ? $from->format('d.m.Y')
            : $from->format('d.m.Y').' - '.$to->format('d.m.Y');

        $lines = ["Статистика за {$period}", ''];
        $lines[] = "Новые пользователи: {$report['new_users']}";

        foreach ($report['users_by_source'] as $source => $total) {
            $lines[] = "  {$source}: {$total}";
        }

        $lines[] = "Создано сайтов: {$report['projects_created']}";
        $lines[] = "Ошибки генерации: {$report['generation_failed']}";
        $lines[] = "Оплаты: {$report['payments']} (из них автопродлений: {$report['renewals']})";
        $lines[] = "Истекло подписок: {$report['expired']}";
        $lines[] = "Просмотры сайтов: {$report['views']}";
        $lines[] = "Заявок: {$report['leads']}";

        return implode("\n", $lines);
    }
}
