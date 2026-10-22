<?php

namespace App\Models;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property SiteTier $tier
 * @property SubscriptionStatus $status
 * @property Carbon $current_period_end
 * @property Carbon|null $canceled_at
 */
class Subscription extends Model
{
    use HasFactory;

    public const string PROVIDER_MANUAL = 'manual';

    public const string PROVIDER_STARS = 'stars';

    protected $fillable = [
        'user_id',
        'tier',
        'provider',
        'provider_subscription_id',
        'status',
        'current_period_end',
        'canceled_at',
    ];

    protected function casts(): array
    {
        return [
            'tier' => SiteTier::class,
            'status' => SubscriptionStatus::class,
            'current_period_end' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Подписки, дающие уровень: не истёкшие по статусу и в пределах периода с льготными днями
     */
    public function scopeEntitling(Builder $query, int $graceDays): Builder
    {
        return $query
            ->whereIn('status', [SubscriptionStatus::ACTIVE, SubscriptionStatus::CANCELED])
            ->where('current_period_end', '>=', now()->subDays($graceDays));
    }

    public function isActive(): bool
    {
        return $this->status === SubscriptionStatus::ACTIVE;
    }

    /**
     * Период оплаты уже закончился (подписка может ещё действовать в льготные дни)
     */
    public function isPeriodEnded(): bool
    {
        return $this->current_period_end->isPast();
    }
}
