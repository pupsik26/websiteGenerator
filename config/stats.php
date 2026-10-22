<?php

return [
    // Часовой пояс статистики: границы «дня» в сводках и дата в счётчике просмотров
    'timezone' => env('STATS_TIMEZONE', 'Europe/Moscow'),

    // Время отправки ежедневной сводки владельцу (HH:MM в часовом поясе статистики)
    'daily_report_time' => env('STATS_DAILY_REPORT_TIME', '09:00'),
];
