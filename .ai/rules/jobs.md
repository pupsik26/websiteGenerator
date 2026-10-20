---
paths:
  - 'app/Jobs/**'
---

# Jobs

## Отправка в Telegram через TelegramService
Все вызовы Telegram API идут через TelegramService::send(): он маскирует токен и бросает TelegramDeliveryException. Важные уведомления отправляй через SendTelegramMessageJob (с повторами); неважные отправляй сразу, ловя исключение и логируя его.
