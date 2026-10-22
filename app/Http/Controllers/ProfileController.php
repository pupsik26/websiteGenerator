<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ValidateTelegramInitData;
use App\Models\User;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profileService) {}

    /**
     * Профиль пользователя: уровень, лимиты, сайты. Пользователь определяется только по подписанному initData.
     */
    public function show(Request $request): JsonResponse
    {
        $telegramUser = (array) $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE, []);
        $user = User::where('telegram_id', (int) ($telegramUser['id'] ?? 0))->first();

        return response()->json($this->profileService->build($user));
    }
}
