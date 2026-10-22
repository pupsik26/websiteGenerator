<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class SubscriptionsExpire extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Перевести подписки с закончившимся льготным периодом в expired и сообщить пользователям';

    public function handle(SubscriptionService $subscriptions): int
    {
        $count = $subscriptions->expireDue();

        $this->info("Истекло подписок: {$count}");

        return self::SUCCESS;
    }
}
