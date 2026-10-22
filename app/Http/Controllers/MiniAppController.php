<?php

namespace App\Http\Controllers;

use App\Enums\ProjectTheme;
use App\Enums\SiteBlock;
use App\Enums\SiteTier;
use App\Http\Middleware\ValidateTelegramInitData;
use App\Models\User;
use App\Services\TierService;
use App\Services\TierShowcaseService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MiniAppController extends Controller
{
    public function __construct(private readonly TierService $tierService, private readonly TierShowcaseService $showcase) {}

    public function index(): View
    {
        // Пока JS не получил уровень пользователя, показываем темы простого уровня
        $themes = array_map(
            ProjectTheme::from(...),
            $this->tierService->settings(SiteTier::BASIC)->themes,
        );

        return view('miniapp.index', [
            'themes' => $themes,
        ]);
    }

    /**
     * Что умеет форма для уровня пользователя: темы, платные поля и лимиты фото.
     * Пользователь определяется только по подписанному initData.
     */
    public function formSettings(Request $request): JsonResponse
    {
        $telegramUser = (array) $request->attributes->get(ValidateTelegramInitData::ATTRIBUTE, []);
        $userTier = $this->tierService->userTierByTelegramId((int) ($telegramUser['id'] ?? 0));
        $requested = SiteTier::tryFrom((string) $request->query('tier'));
        $tier = $requested !== null && $userTier->isAtLeast($requested) ? $requested : $userTier;
        $settings = $this->tierService->settings($tier);

        return response()->json([
            'tier' => $tier->value,
            'tier_label' => $tier->label(),
            'user_tier' => $userTier->value,
            'available_tiers' => array_map(
                fn (SiteTier $available) => ['tier' => $available->value, 'label' => $available->label()],
                $this->tierService->availableTiers($userTier),
            ),
            'max_services' => $settings->maxServices,
            'services_tiers' => $this->servicesTiers(),
            'themes' => array_map(
                fn (string $theme) => ['value' => $theme, ...ProjectTheme::from($theme)->uiData()],
                $settings->themes,
            ),
            'ai_theme' => $settings->aiTheme,
            'experience' => $tier->isPaid(),
            'stats' => $settings->allowsBlock(SiteBlock::STATS),
            'prices' => $settings->allowsBlock(SiteBlock::PRICES),
            'reviews' => $settings->allowsBlock(SiteBlock::REVIEWS),
            'coverage' => $settings->allowsBlock(SiteBlock::COVERAGE),
            'photos' => $settings->allowsPhotos(),
            'max_work_photos' => $settings->maxWorkPhotos(),
            'max_photo_kb' => (int) config('billing.photos.max_file_kb', 8192),
            'max_reviews' => 3,
            'showcase' => $this->showcase->build(User::where('telegram_id', (int) ($telegramUser['id'] ?? 0))->first()),
        ]);
    }

    /**
     * Лимит услуг по каждому уровню: форма показывает, сколько услуг даёт следующий уровень
     *
     * @return list<array{tier: string, label: string, max_services: int}>
     */
    private function servicesTiers(): array
    {
        return array_map(
            fn (SiteTier $tier) => ['tier' => $tier->value, 'label' => $tier->label(), 'max_services' => $this->tierService->settings($tier)->maxServices],
            SiteTier::cases(),
        );
    }
}
