<?php

namespace App\Http\Controllers;

use App\Enums\AnalyticsEventType;
use App\Services\AnalyticsService;
use App\Services\Payments\StarsWebhookService;
use App\Services\TelegramService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private readonly TelegramService $telegramService,
        private readonly UserService $userService,
        private readonly AnalyticsService $analytics,
        private readonly StarsWebhookService $stars,
    ) {}

    /**
     * Обработать webhook от Telegram.
     * Всегда отвечаем 200, иначе Telegram будет повторять доставку того же обновления.
     * Исключение — успешный платёж: при сбое отвечаем 500, чтобы Telegram повторил его.
     */
    public function handle(Request $request): JsonResponse
    {
        $isPayment = is_array($request->input('message.successful_payment'));

        try {
            $preCheckout = $request->input('pre_checkout_query');

            if (is_array($preCheckout)) {
                $this->stars->handlePreCheckout($preCheckout);

                return response()->json(['ok' => true]);
            }

            $message = $request->input('message', []);

            if ($isPayment) {
                $this->stars->handleSuccessfulPayment($message);

                return response()->json(['ok' => true]);
            }

            $chatId = data_get($message, 'chat.id');
            $from = data_get($message, 'from', []);
            $text = (string) data_get($message, 'text', '');

            // /start, /start <payload>, /start@BotName
            if ($chatId && ! empty($from['id']) && $this->isStartCommand($text)) {
                // Пользователь — это отправитель (from.id); в группах chat.id — это ID группы
                $user = $this->userService->createOrUpdateFromTelegram((int) $from['id'], [
                    'first_name' => $from['first_name'] ?? null,
                    'last_name' => $from['last_name'] ?? null,
                    'username' => $from['username'] ?? null,
                ]);

                $source = $this->startSource($text);
                if ($source !== null) {
                    $this->userService->rememberSource($user, $source);
                    $user->refresh();
                }

                $this->analytics->record(AnalyticsEventType::BOT_STARTED, $user);

                $this->telegramService->sendWelcomeMessage((int) $chatId);
            }
        } catch (Throwable $e) {
            Log::error('Telegram Webhook Error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            // Платёж не потерять: ответ 500 заставит Telegram повторить апдейт (повтор безопасен, платёж идемпотентен)
            if ($isPayment) {
                return response()->json(['ok' => false], 500);
            }
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Метка источника из «/start <параметр>». Telegram допускает до 64 символов A-Z a-z 0-9 _ -;
     * параметр другого формата игнорируется.
     */
    private function startSource(string $text): ?string
    {
        if (preg_match('/^\/start(?:@\w+)?\s+(\S+)/u', $text, $matches) !== 1) {
            return null;
        }

        return preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $matches[1]) === 1 ? $matches[1] : null;
    }

    private function isStartCommand(string $text): bool
    {
        return preg_match('/^\/start(@\w+)?(\s|$)/u', $text) === 1;
    }
}
