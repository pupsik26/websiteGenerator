<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SiteViewsTest extends TestCase
{
    use RefreshDatabase;

    private const string BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    private function project(ProjectStatus $status = ProjectStatus::COMPLETED): Project
    {
        $user = User::create(['name' => 'Иван', 'telegram_id' => 817523376, 'first_name' => 'Иван']);

        return Project::create([
            'user_id' => $user->id,
            'slug' => 'ivan-test',
            'raw_data' => ['name_niche' => 'Иван, ремонт', 'services' => 'Плитка', 'phone' => '+79991234567', 'city' => 'Москва'],
            'ai_content' => [
                'hero' => ['headline' => 'Заголовок', 'subheadline' => 'Подзаголовок', 'cta_button' => 'Позвонить'],
                'services' => [['title' => 'Плитка', 'description' => 'Ровно', 'icon' => 'wrench']],
                'about' => ['title' => 'Обо мне', 'text' => 'Текст'],
            ],
            'theme' => ProjectTheme::OCEAN,
            'layout' => ['hero', 'about', 'services', 'contacts'],
            'status' => $status,
        ]);
    }

    public function test_two_views_in_one_day_make_single_row_with_two_views(): void
    {
        $project = $this->project();

        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test')->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test')->assertOk();

        $this->assertDatabaseCount('project_daily_views', 1);
        $this->assertDatabaseHas('project_daily_views', [
            'project_id' => $project->id,
            'date' => Carbon::now(config('stats.timezone'))->toDateString(),
            'views' => 2,
        ]);
    }

    public function test_views_on_different_days_are_separate_rows(): void
    {
        $this->project();

        $this->travelTo(Carbon::parse('2026-10-20 12:00', 'Europe/Moscow'));
        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test');
        $this->travelTo(Carbon::parse('2026-10-21 12:00', 'Europe/Moscow'));
        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test');

        $this->assertSame([1, 1], DB::table('project_daily_views')->orderBy('date')->pluck('views')->all());
    }

    #[DataProvider('botUserAgents')]
    public function test_bots_are_not_counted(?string $userAgent): void
    {
        $this->project();

        $this->withHeader('User-Agent', (string) $userAgent)->get('/site/ivan-test')->assertOk();

        $this->assertDatabaseCount('project_daily_views', 0);
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function botUserAgents(): array
    {
        return [
            'превью Telegram' => ['TelegramBot (like TwitterBot)'],
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'Яндекс' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'],
            'curl' => ['curl/8.4.0'],
            'без User-Agent' => [''],
        ];
    }

    public function test_unfinished_site_is_not_counted(): void
    {
        $this->project(ProjectStatus::PENDING);

        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test')->assertOk();

        $this->assertDatabaseCount('project_daily_views', 0);
    }

    public function test_user_agent_and_ip_are_not_stored(): void
    {
        $this->project();

        $this->withHeader('User-Agent', self::BROWSER)->get('/site/ivan-test');

        $row = (array) DB::table('project_daily_views')->first();
        $this->assertSame(['id', 'project_id', 'date', 'views'], array_keys($row));
    }
}
