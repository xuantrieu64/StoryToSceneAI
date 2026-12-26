<?php

namespace App\Console\Commands;

use App\Services\Billing\CreditWalletService;
use Illuminate\Console\Command;

class ReconcileExpiredReservationsCommand extends Command
{
    protected $signature = 'credits:reconcile-expired';

    protected $description = 'Hoàn trả các phiếu tạm giữ Điểm tạo video đã quá hạn expires_at.';

    public function handle(CreditWalletService $walletService): int
    {
        $released = $walletService->reconcileExpiredReservations();
        $this->info("Đã xử lý {$released} phiếu tạm giữ điểm quá hạn.");

        return self::SUCCESS;
    }
}
