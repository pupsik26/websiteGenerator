<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Сообщение не доставлено в Telegram.
 * Текст ошибки уже очищен от токена бота, исходное исключение намеренно не прикладывается
 * (оно попало бы в failed_jobs и логи вместе с URL, содержащим токен).
 */
class TelegramDeliveryException extends RuntimeException {}
