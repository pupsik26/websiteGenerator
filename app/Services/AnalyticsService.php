<?php

namespace App\Services;

use App\Enums\AnalyticsEventType;
use App\Models\AnalyticsEvent;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnalyticsService
{
    /**
     * Фрагменты User-Agent ботов и превью ссылок (TelegramBot, Slackbot, curl и т.п.).
     */
    private const string BOT_PATTERN = '/bot|crawl|spider|slurp|preview|curl|wget|python|java\/|httpclient|http-client|libwww|fetch|monitor|scan|headless|lighthouse|pingdom|uptime|facebookexternalhit|vkshare|whatsapp|embedly|mediapartners/i';

    /**
     * Записать событие. Сбой статистики не должен ломать основной сценарий, поэтому ошибки только логируются.
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(AnalyticsEventType $type, ?User $user = null, ?Project $project = null, array $payload = []): ?AnalyticsEvent
    {
        try {
            return AnalyticsEvent::create([
                'type' => $type,
                'user_id' => $user ? $user->id : $project?->user_id,
                'project_id' => $project?->id,
                'source' => $user?->source,
                'payload' => $payload ?: null,
            ]);
        } catch (Throwable $e) {
            Log::warning('Не удалось записать событие аналитики', ['type' => $type->value, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Учесть просмотр готового сайта: атомарный upsert счётчика за день. Боты не считаются.
     * User-Agent и IP нигде не сохраняются.
     */
    public function recordView(Project $project, ?string $userAgent): void
    {
        if ($this->isBot($userAgent)) {
            return;
        }

        try {
            DB::table('project_daily_views')->upsert(
                [['project_id' => $project->id, 'date' => $this->today(), 'views' => 1]],
                ['project_id', 'date'],
                ['views' => DB::raw('views + 1')],
            );
        } catch (Throwable $e) {
            Log::warning('Не удалось учесть просмотр сайта', ['project_id' => $project->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Пустой User-Agent считается ботом: обычные браузеры его всегда передают.
     */
    public function isBot(?string $userAgent): bool
    {
        $userAgent = trim((string) $userAgent);

        return $userAgent === '' || preg_match(self::BOT_PATTERN, $userAgent) === 1;
    }

    private function today(): string
    {
        return Carbon::now((string) config('stats.timezone'))->toDateString();
    }
}
