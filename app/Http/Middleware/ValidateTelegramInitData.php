<?php

namespace App\Http\Middleware;

use App\Services\TelegramInitDataService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

readonly class ValidateTelegramInitData
{
    public function __construct(
        private TelegramInitDataService $initDataService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $jsonData = json_decode($request->getContent(), true) ?: [];

        $initData = $jsonData['init_data']
            ?? $request->header('X-Telegram-Init-Data')
            ?? $request->input('init_data');

        if (!is_string($initData) || $initData === '') {
            return response()->json([
                'success' => false,
                'message' => 'Невалидная или отсутствующая подпись initData',
            ], 401);
        }

        $validatedUser = $this->initDataService->validate($initData);

        if (empty($initData) || $validatedUser === null) {
            return response()->json([
                'success' => false,
                'message' => 'Невалидная или отсутствующая подпись initData',
            ], 401);
        }

        // ✅ Используем результат одного вызова
        $request->merge([
            'telegram_user_id' => $validatedUser['id'] ?? null,
            'tg_user_data' => [
                'first_name' => $validatedUser['first_name'] ?? null,
                'last_name' => $validatedUser['last_name'] ?? null,
                'username' => $validatedUser['username'] ?? null,
            ],
        ]);

        $request->initialize(
            $request->query->all(),
            $jsonData,
            $request->attributes->all(),
            $request->cookies->all(),
            $request->files->all(),
            $request->server->all()
        );

        return $next($request);
    }
}
