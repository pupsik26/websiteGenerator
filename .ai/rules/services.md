---
paths:
  - 'app/Services/**'
---

# Services

## Тонкие контроллеры, логика в сервисах
Бизнес-логика живёт в сервисах app/Services, которые внедряются через конструктор (private readonly). Контроллеры только принимают запрос и вызывают сервисы. Actions и репозиториев нет: сервисы работают с Eloquent напрямую.

## Отправка в Telegram через TelegramService
Все вызовы Telegram API идут через TelegramService::send(): он маскирует токен и бросает TelegramDeliveryException. Важные уведомления отправляй через SendTelegramMessageJob (с повторами); неважные отправляй сразу, ловя исключение и логируя его.
