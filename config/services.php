<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Провайдер ИИ для генерации текстов: yandex | qwen
    'ai' => [
        'provider' => env('AI_PROVIDER', 'yandex'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        // Отображаемое имя бота для текстов на сайтах
        'bot_name' => env('TELEGRAM_BOT_NAME', 'Веб-сайт-генератор'),
        // Username бота без @ (5-32 символа, латиница, цифры, _, оканчивается на bot) — для ссылок t.me
        'bot_username' => env('TELEGRAM_BOT_USERNAME', 'website_generator_bot'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        // Личный чат владельца для алертов об упавших задачах. Пусто — алерты отключены.
        'admin_chat_id' => env('TELEGRAM_ADMIN_CHAT_ID'),
        // Публичный адрес, на который Telegram шлёт вебхуки (шлюз). Пусто — используется APP_URL.
        'webhook_base_url' => env('TELEGRAM_WEBHOOK_BASE_URL'),
    ],

    // Только для локальной разработки: API агента ngrok (команда ngrok:sync)
    'ngrok' => [
        'api_url' => env('NGROK_API_URL', 'http://host.docker.internal:4040'),
    ],

    'qwen' => [
        'api_key' => env('QWEN_API_KEY'),
        'model' => env('QWEN_MODEL', 'qwen-plus'),
        'timeout' => env('QWEN_TIMEOUT', 60),
    ],

    'yandex' => [
        'key_file_path' => env('YANDEX_KEY_FILE_PATH', base_path('yandex_key.json')),
        'folder_id' => env('YANDEX_FOLDER_ID'),
        'model' => env('YANDEX_MODEL', 'yandexgpt-lite'),
        'timeout' => env('YANDEX_TIMEOUT', 60),
    ],
];
