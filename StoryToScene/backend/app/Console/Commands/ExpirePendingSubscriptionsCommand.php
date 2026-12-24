<?php

namespace App\Console\Commands;

use App\Services\Billing\CreditPurchaseService;
use App\Services\Billing\SubscriptionOrderService;
use Illuminate\Console\Command;

class ExpirePendingSubscriptionsCommand extends Command
{
    protected $signature = 'subscriptions:expire-pending';

    protected $description = 'Đánh dấu hết hạn các đơn thanh toán gói & nạp Credit đang chờ quá thời hạn QR';

    public function handle(SubscriptionOrderService $orders, CreditPurchaseService $purchases): int
    {
        $subCount = $orders->expireStalePendingOrders();
        $topupCount = $purchases->expireStalePendingOrders();
        $this->info("Đã đánh dấu hết hạn {$subCount} đơn gói dịch vụ và {$topupCount} đơn nạp Credit.");

        return self::SUCCESS;
    }
}
