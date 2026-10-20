---
paths:
  - 'app/Http/**'
---

# Http

## Тонкие контроллеры, логика в сервисах
Бизнес-логика живёт в сервисах app/Services, которые внедряются через конструктор (private readonly). Контроллеры только принимают запрос и вызывают сервисы. Actions и репозиториев нет: сервисы работают с Eloquent напрямую.

## Пользователь Telegram только из initData
ID и имя пользователя Telegram бери только из $request->attributes (ValidateTelegramInitData::ATTRIBUTE), например через telegramUser() в Form Request. Никогда не бери их из тела запроса.
