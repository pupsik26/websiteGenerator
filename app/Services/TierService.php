<?php

namespace App\Services;

use App\DTO\TierSettings;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\Subscription;
use App\Models\User;

/**
 * Уровни: настройки из config/billing.php, уровень пользователя и видимый уровень сайта.
 */
class TierService
{
    /**
     * Настройки уровня. ИИ-модель выбирается под текущего провайдера ИИ.
     */
    public function settings(SiteTier $tier): TierSettings
    {
        /** @var array<string, mixed> $config */
        $config = config("billing.tiers.{$tier->value}", []);
        $provider = (string) config('services.ai.provider', 'yandex');
        $models = (array) ($config['ai_model'] ?? []);

        return new TierSettings(
            tier: $tier,
            price: (int) ($config['price'] ?? 0),
            maxSites: (int) ($config['max_sites'] ?? 1),
            maxRegenerations: (int) ($config['max_regenerations'] ?? 0),
            aiModel: (string) ($models[$provider] ?? reset($models) ?: ''),
            aiTimeout: (int) ($config['ai_timeout'] ?? 60),
            aiMaxTokens: (int) ($config['ai_max_tokens'] ?? 2000),
            themes: array_values((array) ($config['themes'] ?? [])),
            aiTheme: (bool) ($config['ai_theme'] ?? false),
            maxPhotos: (int) ($config['max_photos'] ?? 0),
            maxServices: max(1, (int) ($config['max_services'] ?? 4)),
            variants: (bool) ($config['variants'] ?? false),
            seo: (bool) ($config['seo'] ?? false),
            blocks: array_map('boolval', (array) ($config['blocks'] ?? [])),
            premiumVariants: (bool) ($config['premium_variants'] ?? false),
            designPresets: (bool) ($config['design_presets'] ?? false),
            proDesign: (bool) ($config['pro_design'] ?? false),
        );
    }

    /**
     * Уровень, который действует для всех без подписки (billing.test_tier), если задан верно
     */
    public function testTier(): ?SiteTier
    {
        $value = config('billing.test_tier');

        return is_string($value) ? SiteTier::tryFrom(trim($value)) : null;
    }

    /**
     * Уровень пользователя: максимум из подписок, действующих с учётом льготного периода, и test_tier.
     */
    public function userTier(?User $user): SiteTier
    {
        $tier = $this->testTier() ?? SiteTier::BASIC;

        if ($user === null || ! $user->exists) {
            return $tier;
        }

        $subscribed = Subscription::where('user_id', $user->id)
            ->entitling((int) config('billing.grace_days', 7))
            ->get()
            ->map(fn (Subscription $subscription) => $subscription->tier);

        foreach ($subscribed as $subscriptionTier) {
            $tier = SiteTier::max($tier, $subscriptionTier);
        }

        return $tier;
    }

    /**
     * Уровни, из которых пользователь может выбрать для сайта: все не выше его уровня, от низшего к высшему
     *
     * @return list<SiteTier>
     */
    public function availableTiers(SiteTier $userTier): array
    {
        return array_values(array_filter(SiteTier::cases(), fn (SiteTier $tier) => $userTier->isAtLeast($tier)));
    }

    /**
     * Уровень пользователя по подтверждённому Telegram ID (пользователя в базе может ещё не быть)
     */
    public function userTierByTelegramId(int $telegramId): SiteTier
    {
        $user = $telegramId > 0 ? User::where('telegram_id', $telegramId)->first() : null;

        return $this->userTier($user);
    }

    /**
     * Уровень, на котором сайт видит посетитель: min(уровень проекта, уровень владельца).
     */
    public function visibleTier(Project $project): SiteTier
    {
        return SiteTier::min($project->tier, $this->userTier($project->user));
    }

    /**
     * Подписка, которая даёт пользователю текущий уровень (с самым поздним концом периода)
     */
    public function entitlingSubscription(User $user): ?Subscription
    {
        $tier = $this->userTier($user);

        return Subscription::where('user_id', $user->id)
            ->where('tier', $tier->value)
            ->entitling((int) config('billing.grace_days', 7))
            ->orderByDesc('current_period_end')
            ->first();
    }

    /**
     * Сколько сайтов пользователь уже занял (упавшая генерация место не занимает).
     */
    public function sitesUsed(User $user): int
    {
        return Project::where('user_id', $user->id)->notFailed()->count();
    }
}
