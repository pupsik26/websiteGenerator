<?php

namespace App\Http\Controllers;

use App\Enums\SiteTier;
use App\Exceptions\TelegramDeliveryException;
use App\Http\Requests\InvoiceRequest;
use App\Services\BillingService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly UserService $userService,
    ) {}

    /**
     * Ссылка на счёт для Telegram.WebApp.openInvoice. Пользователь определяется только по подписанному initData.
     */
    public function invoice(InvoiceRequest $request): JsonResponse
    {
        $tgUser = $request->telegramUser();

        $user = $this->userService->createOrUpdateFromTelegram((int) $tgUser['id'], [
            'first_name' => $tgUser['first_name'] ?? null,
            'last_name' => $tgUser['last_name'] ?? null,
            'username' => $tgUser['username'] ?? null,
        ]);

        try {
            $url = $this->billing->createInvoiceLink($user, SiteTier::from((string) $request->validated('tier')));
        } catch (TelegramDeliveryException $e) {
            Log::error('Не удалось создать счёт Stars', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'Не удалось создать счёт. Попробуйте позже.'], 502);
        }

        return response()->json(['invoice_url' => $url]);
    }
}
