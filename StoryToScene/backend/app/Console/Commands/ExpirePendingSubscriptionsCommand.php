<?php

namespace App\Console\Commands;

use App\Services\Billing\SubscriptionOrderService;
use Illuminate\Console\Command;

class ExpirePendingSubscriptionsCommand extends Command
{
    protected $signature = 'subscriptions:expire-pending';

    protected $description = 'Đánh dấu hết hạn các đơn thanh toán gói đang chờ quá thời hạn QR';

    public function handle(SubscriptionOrderService $orders): int
    {
        $count = $orders->expireStalePendingOrders();
        $this->info("Đã đánh dấu hết hạn {$count} đơn thanh toán.");

        return self::SUCCESS;
    }
}
