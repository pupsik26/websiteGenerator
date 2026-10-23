<?php

return [
    // Провайдер оплаты: stars (позже yookassa)
    'provider' => env('BILLING_PROVIDER', 'stars'),

    // false — кнопки оплаты скрыты, счета не создаются (тестирование до запуска)
    'payments_enabled' => (bool) env('BILLING_PAYMENTS_ENABLED', false),

    // Уровень, который получают все пользователи без подписки (пусто — обычный режим).
    // Для теста с друзьями: BILLING_TEST_TIER=premium
    'test_tier' => env('BILLING_TEST_TIER'),

    // Сколько дней после окончания подписки уровень ещё действует
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

    // Загрузка фото (диск public, пережатие через GD)
    'photos' => [
        // Максимальный размер одного файла, КБ
        'max_file_kb' => (int) env('PHOTO_MAX_FILE_KB', 8192),
        // Максимальная сторона после уменьшения, px
        'max_side' => (int) env('PHOTO_MAX_SIDE', 1600),
        // Качество JPEG, 1-100
        'quality' => (int) env('PHOTO_JPEG_QUALITY', 82),
    ],

    /*
    | Параметры уровней.
    |  - max_photos: всего фото; одно из них фото мастера, остальные фото работ (Бизнес 3 из 4, Pro 7 из 8);
    |  - ai_model: модель по провайдеру ИИ (services.ai.provider);
    |  - ai_timeout: таймаут запроса к ИИ, секунды (с IAM-токеном должен укладываться в таймаут GenerateSiteJob, 120 с);
    |  - max_services: сколько строк услуг можно ввести (и показать на сайте) на уровне; минимум всегда 1;
    |  - blocks: платные блоки (hero, services, about, contacts доступны всегда);
    |  - blocks.stats: счётчики; blocks.lead: форма «Оставить заявку» (заявки уходят владельцу в Telegram);
    |  - blocks.advantages, blocks.guarantees, blocks.offer: «Почему выбирают меня», гарантии и оффер от ИИ;
    |  - premium_variants: варианты вёрстки только для Pro (hero-d, hero-e, карусель gallery-c, services/about/prices/reviews/process-c);
    |  - variants: несколько вариантов вёрстки блоков, порядок и варианты подбирает ИИ;
    |  - seo: SEO-мета (title, description) от ИИ;
    |  - design_presets: дизайн под нишу из config/design_presets.php (палитра, шрифты, стиль), только при «ИИ подберёт»;
    |  - pro_design: к пресету добавляются декор, композиция по паттерну, иллюстрация ниши и шапка с монограммой.
    */
    'tiers' => [
        'basic' => [
            'price' => 0,
            'max_sites' => 1,
            'max_regenerations' => 1,
            'ai_model' => [
                'yandex' => env('AI_MODEL_BASIC', 'yandexgpt-lite'),
                'qwen' => env('AI_MODEL_BASIC_QWEN', 'qwen-plus'),
            ],
            'ai_timeout' => (int) env('AI_TIMEOUT_BASIC', 60),
            'ai_max_tokens' => 2000,
            'themes' => ['midnight', 'mono', 'ocean'],
            'ai_theme' => false,
            'max_photos' => 0,
            'max_services' => 3,
            'variants' => false,
            'seo' => false,
            'blocks' => ['prices' => false, 'reviews' => false, 'process' => false, 'faq' => false, 'gallery' => false, 'coverage' => false, 'stats' => false, 'lead' => false, 'advantages' => false, 'guarantees' => false, 'offer' => false],
            'premium_variants' => false,
            'design_presets' => false,
            'pro_design' => false,
        ],
        'standard' => [
            'price' => (int) env('BILLING_PRICE_STANDARD', 2),
            'max_sites' => 5,
            'max_regenerations' => 3,
            'ai_model' => [
                'yandex' => env('AI_MODEL_STANDARD', 'yandexgpt'),
                'qwen' => env('AI_MODEL_STANDARD_QWEN', 'qwen-plus'),
            ],
            'ai_timeout' => (int) env('AI_TIMEOUT_STANDARD', 90),
            'ai_max_tokens' => 3000,
            'themes' => ['midnight', 'sunset', 'forest', 'lavender', 'mono', 'ocean'],
            'ai_theme' => false,
            'max_photos' => 4,
            'max_services' => 5,
            'variants' => true,
            'seo' => false,
            'blocks' => ['prices' => true, 'reviews' => true, 'process' => true, 'faq' => true, 'gallery' => true, 'coverage' => true, 'stats' => false, 'lead' => true, 'advantages' => false, 'guarantees' => false, 'offer' => false],
            'premium_variants' => false,
            'design_presets' => false,
            'pro_design' => false,
        ],
        'premium' => [
            'price' => (int) env('BILLING_PRICE_PREMIUM', 3),
            'max_sites' => 15,
            'max_regenerations' => 5,
            'ai_model' => [
                'yandex' => env('AI_MODEL_PREMIUM', 'yandexgpt'),
                'qwen' => env('AI_MODEL_PREMIUM_QWEN', 'qwen-plus'),
            ],
            'ai_timeout' => (int) env('AI_TIMEOUT_PREMIUM', 90),
            'ai_max_tokens' => 4000,
            'themes' => ['midnight', 'sunset', 'forest', 'lavender', 'mono', 'ocean'],
            'ai_theme' => true,
            'max_photos' => 8,
            'max_services' => 8,
            'variants' => true,
            'seo' => true,
            'blocks' => ['prices' => true, 'reviews' => true, 'process' => true, 'faq' => true, 'gallery' => true, 'coverage' => true, 'stats' => true, 'lead' => true, 'advantages' => true, 'guarantees' => true, 'offer' => true],
            'premium_variants' => true,
            'design_presets' => true,
            'pro_design' => true,
        ],
    ],
];
