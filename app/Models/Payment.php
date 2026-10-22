<?php

namespace App\Models;

use App\Enums\SiteTier;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property SiteTier $tier
 * @property bool $is_recurring
 * @property Carbon $paid_at
 * @property array<string, mixed>|null $raw
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'subscription_id',
        'provider',
        'provider_payment_id',
        'tier',
        'amount',
        'currency',
        'is_recurring',
        'paid_at',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'tier' => SiteTier::class,
            'amount' => 'integer',
            'is_recurring' => 'boolean',
            'paid_at' => 'datetime',
            'raw' => 'array',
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
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }
}
