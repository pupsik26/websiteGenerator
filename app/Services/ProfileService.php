<?php

namespace App\Services;

use App\DTO\DesignPreset;
use App\DTO\ProjectData;
use App\Enums\SiteTier;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Данные вкладки «Мой профиль»: уровень, лимиты и карточки сайтов с доступными действиями.
 */
readonly class ProfileService
{
    /** За сколько последних дней показывать просмотры на платных уровнях */
    public const int VIEWS_DAYS = 14;

    public function __construct(
        private TierService $tiers,
        private BillingService $billing,
        private TierShowcaseService $showcase,
        private DesignPresetService $designPresets,
    ) {}

    /**
     * Профиль пользователя. Пользователя в базе может ещё не быть (не создавал сайтов): тогда профиль пустой.
     *
     * @return array<string, mixed>
     */
    public function build(?User $user): array
    {
        $tier = $this->tiers->userTier($user);
        $settings = $this->tiers->settings($tier);
        $subscription = $user ? $this->tiers->entitlingSubscription($user) : null;

        $projects = $user
            ? Project::where('user_id', $user->id)->latest('id')->get()
            : collect();

        return [
            'tier' => $tier->value,
            'tier_label' => $tier->label(),
            'available_tiers' => $this->tierOptions($tier),
            'subscription' => $subscription ? [
                'ends_at' => $subscription->current_period_end->toIso8601String(),
                'is_active' => $subscription->isActive() && ! $subscription->isPeriodEnded(),
                'is_in_grace' => $subscription->isPeriodEnded(),
            ] : null,
            'billing' => [
                'payments_enabled' => $this->billing->paymentsEnabled(),
                'options' => $this->purchaseOptions($user),
            ],
            'showcase' => $this->showcase->build($user),
            'limits' => [
                'sites_used' => $user ? $this->tiers->sitesUsed($user) : 0,
                'sites_max' => $settings->maxSites,
                'regenerations_max' => $settings->maxRegenerations,
            ],
            'has_generating' => $projects->contains(fn (Project $project) => ! $project->status->isFinal()),
            'projects' => $this->cards($projects->all(), $tier),
        ];
    }

    /**
     * Уровни, которые пользователь вправе выбрать для сайта: все не выше его уровня, от низшего к высшему
     *
     * @return list<array{tier: string, label: string}>
     */
    private function tierOptions(SiteTier $userTier): array
    {
        return array_map(
            fn (SiteTier $tier) => ['tier' => $tier->value, 'label' => $tier->label()],
            $this->tiers->availableTiers($userTier),
        );
    }

    /**
     * Уровни, которые можно купить или до которых можно улучшиться (пусто, если оплата выключена)
     *
     * @return list<array{tier: string, label: string, price: int, is_upgrade: bool}>
     */
    private function purchaseOptions(?User $user): array
    {
        $isUpgrade = $this->billing->paidTier($user)->isPaid();

        return array_map(fn (SiteTier $tier) => [
            'tier' => $tier->value,
            'label' => $tier->label(),
            'price' => $this->tiers->settings($tier)->price,
            'is_upgrade' => $isUpgrade,
        ], $this->billing->purchasableTiers($user));
    }

    /**
     * Карточка одного сайта (ответ после повтора или улучшения)
     *
     * @return array<string, mixed>
     */
    public function card(Project $project): array
    {
        $tier = $this->tiers->userTier($project->user);

        return $this->cards([$project], $tier)[0];
    }

    /**
     * @param  list<Project>  $projects
     * @return list<array<string, mixed>>
     */
    private function cards(array $projects, SiteTier $userTier): array
    {
        $ids = array_map(fn (Project $project) => $project->id, $projects);
        $views = $this->views($ids, $userTier->isPaid());
        $cards = [];

        foreach ($projects as $project) {
            $cards[] = $this->makeCard($project, $userTier, $views[$project->id]);
        }

        return $cards;
    }

    /**
     * @param  array{total: int, daily: list<array{date: string, views: int}>|null}  $views
     * @return array<string, mixed>
     */
    private function makeCard(Project $project, SiteTier $userTier, array $views): array
    {
        $limit = $this->tiers->settings($userTier)->maxRegenerations;
        $left = max(0, $limit - $project->regenerations_count);
        $hasAccess = $userTier->isAtLeast($project->tier);
        $upgradeTo = $userTier->rank() > $project->tier->rank() ? $userTier : null;
        $canSwitch = $project->status->isFinal() && ($project->isFailed() || $left > 0);
        $tierChoices = array_values(array_filter(
            $this->tierOptions($userTier),
            fn (array $option) => $option['tier'] !== $project->tier->value,
        ));
        $visible = SiteTier::min($project->tier, $userTier);

        return [
            'id' => $project->id,
            'name' => $project->displayName() ?: $project->slug,
            'status' => $project->status->value,
            'status_label' => $project->status->label(),
            'status_color' => $project->status->color(),
            'url' => $project->isCompleted() ? route('site.show', $project->slug) : null,
            'tier' => $project->tier->value,
            'tier_label' => $project->tier->label(),
            'visible_tier' => $visible->value,
            'visible_tier_label' => $visible->label(),
            'is_indexed' => $project->isCompleted() && $this->tiers->settings($visible)->seo && config('app.sites_indexing'),
            'indexing_paused' => $project->isCompleted() && $this->tiers->settings($visible)->seo && ! config('app.sites_indexing'),
            'views' => $views,
            'design' => $this->design($project, $visible),
            'regenerations' => [
                'used' => $project->regenerations_count,
                'max' => $limit,
                'left' => $left,
            ],
            'actions' => [
                'can_open' => $project->isCompleted(),
                'can_retry' => $project->isFailed() && $hasAccess,
                'can_regenerate' => $project->isCompleted() && $hasAccess && $left > 0,
                'can_upgrade' => $upgradeTo !== null && $canSwitch,
                'can_change_tier' => $canSwitch && $tierChoices !== [],
                'tier_choices' => $tierChoices,
                'change_tier_is_free' => $project->isFailed(),
                'upgrade_to' => $upgradeTo?->value,
                'upgrade_to_label' => $upgradeTo?->label(),
                'upgrade_hint' => $this->upgradeHint($project, $userTier, $upgradeTo, $left),
            ],
        ];
    }

    /**
     * Блок «Другой стиль»: текущий пресет и варианты. Null, если видимый уровень не даёт пресетов или сайт не готов.
     *
     * @return array{current: string|null, current_label: string|null, options: list<array<string, mixed>>}|null
     */
    private function design(Project $project, SiteTier $visible): ?array
    {
        if (! $project->isCompleted() || ! $this->tiers->settings($visible)->designPresets) {
            return null;
        }

        $current = $this->designPresets->find($project->design_preset);
        $options = $this->designPresets->suggestionsFor(
            $current?->key,
            $this->designPresets->nicheText(ProjectData::fromArray($project->raw_data)),
        );

        return [
            'current' => $current?->key,
            'current_label' => $current?->label,
            'options' => array_map(
                fn (DesignPreset $option): array => $option->uiData() + ['is_current' => $option->key === $current?->key],
                $options,
            ),
        ];
    }

    /**
     * Подсказка вместо кнопки «Улучшить»: оплаты в этом этапе нет, поэтому только текст.
     */
    private function upgradeHint(Project $project, SiteTier $userTier, ?SiteTier $upgradeTo, int $left): ?string
    {
        if (! $project->isCompleted()) {
            return null;
        }

        if ($upgradeTo !== null) {
            return $left > 0 ? null : 'Лимит повторных генераций для этого сайта исчерпан.';
        }

        $next = $userTier->next();

        if ($next === null) {
            return null;
        }

        $hint = "Тариф «{$next->label()}» даст больше блоков и вариантов оформления.";

        return $this->billing->paymentsEnabled() ? $hint : "{$hint} Подписки скоро появятся.";
    }

    /**
     * Просмотры: на простом уровне только общее число, на платных ещё и по дням за последние 14 дней.
     *
     * @param  list<int>  $ids
     * @return array<int, array{total: int, daily: list<array{date: string, views: int}>|null}>
     */
    private function views(array $ids, bool $withDaily): array
    {
        if ($ids === []) {
            return [];
        }

        $totals = DB::table('project_daily_views')
            ->whereIn('project_id', $ids)
            ->groupBy('project_id')
            ->selectRaw('project_id, SUM(views) as total')
            ->pluck('total', 'project_id');

        $byDay = [];

        if ($withDaily) {
            $rows = DB::table('project_daily_views')
                ->whereIn('project_id', $ids)
                ->where('date', '>=', $this->days()[0])
                ->get(['project_id', 'date', 'views']);

            foreach ($rows as $row) {
                $byDay[$row->project_id][substr((string) $row->date, 0, 10)] = (int) $row->views;
            }
        }

        $result = [];

        foreach ($ids as $id) {
            $result[$id] = [
                'total' => (int) ($totals[$id] ?? 0),
                'daily' => $withDaily
                    ? array_map(fn (string $date) => ['date' => $date, 'views' => $byDay[$id][$date] ?? 0], $this->days())
                    : null,
            ];
        }

        return $result;
    }

    /**
     * Последние 14 дней (от старого к новому) в часовом поясе статистики
     *
     * @return list<string>
     */
    private function days(): array
    {
        $today = Carbon::now((string) config('stats.timezone'))->startOfDay();
        $days = [];

        for ($i = self::VIEWS_DAYS - 1; $i >= 0; $i--) {
            $days[] = $today->copy()->subDays($i)->toDateString();
        }

        return $days;
    }
}
