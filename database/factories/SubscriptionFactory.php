<?php

namespace Database\Factories;

use App\Enums\SiteTier;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tier' => SiteTier::STANDARD,
            'provider' => Subscription::PROVIDER_MANUAL,
            'provider_subscription_id' => null,
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_end' => now()->addDays(30),
            'canceled_at' => null,
        ];
    }
}
