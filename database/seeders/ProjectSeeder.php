<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Enums\ProjectTheme;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Демо-проекты с готовым контентом: их страницы /site/{slug} сразу открываются.
 */
class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['telegram_id' => 123456789],
            [
                'name' => 'Иван Тестовый',
                'username' => 'test_user',
                'first_name' => 'Иван',
                'last_name' => 'Тестовый',
            ]
        );

        $projects = [
            ['Иван Петров', 'ремонт стиральных машин', 'Замена подшипника, устранение течи, чистка фильтра', '+79991234567', '@ivan_remont', 'Москва'],
            ['Анна Сидорова', 'маникюр и педикюр', 'Классический маникюр, аппаратный маникюр, покрытие гель-лаком', '+79997654321', '@anna_nails', 'Санкт-Петербург'],
            ['Дмитрий Волков', 'репетитор по математике', 'Подготовка к ЕГЭ, помощь с домашними заданиями, олимпиадная математика', '+79991112233', '+79991112233', 'Казань'],
            ['Елена Кузнецова', 'свадебный фотограф', 'Свадебная съемка, love story, семейная фотосессия', '+79994445566', '@elena_photo', 'Екатеринбург'],
            ['Сергей Иванов', 'сантехник', 'Замена труб, устранение засоров, установка сантехники', '+79997778899', '@sergey_santehnik', 'Новосибирск'],
            ['Ольга Морозова', 'клининг', 'Генеральная уборка, мойка окон, уборка после ремонта', '+79990001122', '@olga_clean', 'Самара'],
        ];

        $themes = ProjectTheme::cases();
        $layouts = [
            ['hero', 'services', 'about', 'contacts'],
            ['hero', 'about', 'services', 'contacts'],
        ];

        foreach ($projects as $index => [$name, $niche, $services, $phone, $messenger, $city]) {
            $serviceTitles = array_map('trim', explode(',', $services));

            Project::create([
                'user_id' => $user->id,
                'slug' => Str::slug($name.' '.$niche).'-'.Str::lower(Str::random(6)),
                'raw_data' => [
                    'name' => $name,
                    'niche' => $niche,
                    'services' => $services,
                    'phone' => $phone,
                    'messenger' => $messenger,
                    'city' => $city,
                ],
                'ai_content' => [
                    'hero' => [
                        'headline' => Str::ucfirst($niche).' — быстро и с гарантией',
                        'subheadline' => "Работаю в городе {$city}. Честные цены, сроки в договоре.",
                        'cta_button' => 'Позвонить',
                    ],
                    'services' => array_map(fn (string $title) => [
                        'title' => Str::ucfirst($title),
                        'description' => 'Сделаю аккуратно и в срок.',
                        'icon' => 'circle-check',
                    ], $serviceTitles),
                    'about' => [
                        'title' => 'Обо мне',
                        'text' => 'Демо-текст: здесь нейросеть расскажет об опыте и подходе мастера.',
                    ],
                ],
                'theme' => $themes[$index % count($themes)],
                'layout' => $layouts[$index % count($layouts)],
                'status' => ProjectStatus::COMPLETED,
                'tier' => SiteTier::BASIC,
            ]);
        }

        $this->command?->info('✅ Создано '.count($projects).' демо-проектов');
    }
}
