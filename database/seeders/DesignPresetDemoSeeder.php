<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;
use App\Services\DesignPresetService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Демо-сайты тарифа Pro: по одному готовому сайту на каждый дизайн-пресет, без запросов к ИИ.
 * Тексты лежат в database/seeders/data/design-preset-demos.php. Владелец — отдельный демо-пользователь
 * с бессрочной подпиской Pro. Повторный запуск обновляет те же сайты (адрес /site/demo-<пресет>).
 *
 * Запуск: php artisan db:seed --class=DesignPresetDemoSeeder (в DatabaseSeeder не входит, на проде не работает).
 */
class DesignPresetDemoSeeder extends Seeder
{
    /** Telegram ID демо-пользователя: заведомо не существующий аккаунт */
    public const int DEMO_TELEGRAM_ID = 900000001;

    /** Префикс адреса демо-сайтов */
    public const string SLUG_PREFIX = 'demo-';

    /**
     * Порядок блоков по кругу, чтобы на демо были разные варианты вёрстки (hero-d без фото не показываем)
     *
     * @var list<list<string>>
     */
    private const array LAYOUTS = [
        ['hero-a', 'services-a', 'about-a', 'stats-a', 'prices-a', 'process-a', 'reviews-a', 'faq-a', 'coverage-a', 'contacts-a'],
        ['hero-b', 'about-b', 'services-b', 'stats-a', 'process-b', 'prices-b', 'reviews-b', 'faq-a', 'coverage-a', 'contacts-a'],
        ['hero-c', 'services-b', 'stats-a', 'about-a', 'reviews-a', 'prices-a', 'process-a', 'faq-a', 'coverage-a', 'contacts-a'],
    ];

    public function __construct(private readonly DesignPresetService $designPresets) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Демо-сайты пресетов не создаются на проде.');
        }

        /** @var array<string, array<string, mixed>> $demos */
        $demos = require database_path('seeders/data/design-preset-demos.php');
        $user = $this->demoUser();
        $index = 0;

        foreach ($this->designPresets->all() as $key => $preset) {
            $demo = $demos[$key] ?? throw new RuntimeException("Нет демо-текстов для пресета «{$key}».");

            Project::updateOrCreate(
                ['slug' => self::SLUG_PREFIX.str_replace('_', '-', $key)],
                [
                    'user_id' => $user->id,
                    'raw_data' => $this->rawData($demo, $index),
                    'ai_content' => $this->aiContent($demo),
                    'theme' => $preset->fallbackTheme,
                    'design_preset' => $key,
                    'layout' => self::LAYOUTS[$index % count(self::LAYOUTS)],
                    'status' => ProjectStatus::COMPLETED,
                    'generation_error' => null,
                    'tier' => SiteTier::PREMIUM,
                    'regenerations_count' => 0,
                    'photos' => null,
                ],
            );

            $this->command?->line(sprintf('%-12s %s', $key, route('site.show', self::SLUG_PREFIX.str_replace('_', '-', $key))));
            $index++;
        }
    }

    /**
     * Демо-пользователь с подпиской Pro, чтобы видимый уровень сайтов был Pro без BILLING_TEST_TIER
     */
    private function demoUser(): User
    {
        $user = User::updateOrCreate(
            ['telegram_id' => self::DEMO_TELEGRAM_ID],
            ['name' => 'Демо пресетов', 'first_name' => 'Демо', 'last_name' => 'Пресетов', 'username' => 'design_preset_demo'],
        );

        Subscription::updateOrCreate(
            ['user_id' => $user->id, 'provider' => 'manual'],
            ['tier' => SiteTier::PREMIUM, 'status' => SubscriptionStatus::ACTIVE, 'current_period_end' => now()->addYears(10)],
        );

        return $user;
    }

    /**
     * Данные формы: имя, сфера, услуги с ценами, отзывы, график, район и цифры для счётчиков
     *
     * @param  array<string, mixed>  $demo
     * @return array<string, mixed>
     */
    private function rawData(array $demo, int $index): array
    {
        return [
            'name' => $demo['name'],
            'niche' => $demo['niche'],
            'services' => array_map(
                fn (array $service): array => ['title' => $service[0], 'price_from' => $service[1]],
                $demo['services'],
            ),
            'phone' => sprintf('+7999000%04d', $index + 1),
            'messenger' => $demo['messenger'],
            'city' => $demo['city'],
            'portfolio_link' => null,
            'theme_preference' => ProjectTheme::AI_CHOICE,
            'experience_years' => $demo['experience_years'],
            'reviews' => array_map(
                fn (array $review): array => ['author' => $review[0], 'text' => $review[1]],
                $demo['reviews'],
            ),
            'work_schedule' => $demo['work_schedule'],
            'service_area' => $demo['service_area'],
            'projects_done' => $demo['projects_done'] ?? null,
            'happy_clients' => $demo['happy_clients'] ?? null,
        ];
    }

    /**
     * Контент, который на реальном сайте пишет ИИ
     *
     * @param  array<string, mixed>  $demo
     * @return array<string, mixed>
     */
    private function aiContent(array $demo): array
    {
        return [
            'hero' => ['headline' => $demo['hero'][0], 'subheadline' => $demo['hero'][1], 'cta_button' => $demo['hero'][2]],
            'services' => array_map(
                fn (array $service): array => ['title' => $service[0], 'description' => $service[3], 'icon' => $service[2]],
                $demo['services'],
            ),
            'about' => ['title' => $demo['about'][0], 'text' => $demo['about'][1]],
            'process' => [
                'title' => 'Как я работаю',
                'steps' => array_map(fn (array $step): array => ['title' => $step[0], 'text' => $step[1]], $demo['process']),
            ],
            'faq' => array_map(fn (array $item): array => ['question' => $item[0], 'answer' => $item[1]], $demo['faq']),
            'seo' => ['title' => $demo['seo'][0], 'description' => $demo['seo'][1]],
        ];
    }
}
