<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            // Mã nội dung chuyển khoản duy nhất gửi lên QR (chỉ chữ hoa + số, VD: STS1025)
            $table->string('order_code', 32)->nullable()->after('id');
            // Hạn thanh toán đơn hàng (mặc định 15 phút kể từ lúc tạo QR)
            $table->dateTime('expires_at')->nullable()->after('payment_status');
            // Số tiền thực nhận từ webhook (phục vụ đối soát thiếu/thừa)
            $table->decimal('received_amount', 12, 2)->default(0)->after('amount_paid');
            $table->index(['user_id', 'payment_status', 'expires_at'], 'user_subscriptions_user_status_expires_idx');
        });

        DB::table('user_subscriptions')
            ->whereNull('order_code')
            ->orderBy('id')
            ->each(function (object $row): void {
                DB::table('user_subscriptions')
                    ->where('id', $row->id)
                    ->update(['order_code' => 'STS'.$row->id]);
            });

        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->string('order_code', 32)->nullable(false)->unique('user_subscriptions_order_code_unique')->change();
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            $table->dropUnique('user_subscriptions_order_code_unique');
            $table->dropIndex('user_subscriptions_user_status_expires_idx');
            $table->dropColumn(['order_code', 'expires_at', 'received_amount']);
        });
    }
};
