<?php

namespace Database\Factories;

use App\Enums\SiteTier;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'subscription_id' => null,
            'provider' => 'stars',
            'provider_payment_id' => fake()->unique()->uuid(),
            'tier' => SiteTier::STANDARD,
            'amount' => 2,
            'currency' => 'XTR',
            'is_recurring' => false,
            'paid_at' => now(),
            'raw' => null,
        ];
    }
}
