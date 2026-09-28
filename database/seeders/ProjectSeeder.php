<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        // Создаем тестового пользователя
        $user = User::firstOrCreate(
            ['telegram_id' => 123456789],
            [
                'name' => 'Иван Тестовый',
                'username' => 'test_user',
                'first_name' => 'Иван',
                'email' => 'test@example.com',
            ]
        );

        // Набор тестовых проектов для разных ниш
        $projects = [
            [
                'name_niche' => 'Иван Петров, ремонт стиральных машин',
                'services' => 'Замена подшипника, устранение течи, чистка фильтра',
                'phone' => '+79991234567',
                'messenger' => '@ivan_remont',
                'city' => 'Москва',
            ],
            [
                'name_niche' => 'Анна Сидорова, маникюр и педикюр',
                'services' => 'Классический маникюр, аппаратный маникюр, покрытие гель-лаком',
                'phone' => '+79997654321',
                'messenger' => '@anna_nails',
                'city' => 'Санкт-Петербург',
            ],
            [
                'name_niche' => 'Дмитрий Волков, репетитор по математике',
                'services' => 'Подготовка к ЕГЭ, помощь с домашними заданиями, олимпиадная математика',
                'phone' => '+79991112233',
                'messenger' => '+79991112233',
                'city' => 'Казань',
            ],
            [
                'name_niche' => 'Елена Кузнецова, свадебный фотограф',
                'services' => 'Свадебная съемка, love story, семейная фотосессия',
                'phone' => '+79994445566',
                'messenger' => '@elena_photo',
                'city' => 'Екатеринбург',
            ],
            [
                'name_niche' => 'Сергей Иванов, сантехник',
                'services' => 'Замена труб, устранение засоров, установка сантехники',
                'phone' => '+79997778899',
                'messenger' => '@sergey_santehnik',
                'city' => 'Новосибирск',
            ],
        ];

        $themes = ['midnight', 'sunset', 'forest', 'lavender', 'mono'];
        $layouts = [
            ['hero-a', 'services', 'about', 'contacts'],
            ['hero-b', 'services', 'about', 'contacts'],
            ['hero-c', 'about', 'services', 'contacts'],
            ['hero-a', 'services', 'contacts'],
            ['hero-b', 'about', 'services', 'contacts'],
        ];

        foreach ($projects as $index => $data) {
            Project::create([
                'user_id' => $user->id,
                'slug' => Str::slug($data['name_niche']) . '-' . Str::random(5),
                'raw_data' => $data,
                'ai_content' => null, // Будет заполнено на Этапе 4
                'theme' => $themes[$index],
                'layout' => $layouts[$index],
                'is_premium' => false,
            ]);
        }

        $this->command->info('✅ Создано 5 тестовых проектов');
    }
}
