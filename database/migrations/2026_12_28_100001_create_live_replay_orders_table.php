<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：创建直播录播购买订单表（预留支付宝/微信在线支付扩展字段）
     */
    public function up(): void
    {
        Schema::create('live_replay_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 64)->unique()->comment('业务订单号');

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete()
                ->comment('购买用户 ID');

            $table->foreignId('live_replay_id')
                ->constrained('live_replays')
                ->restrictOnDelete()
                ->comment('直播录播 ID');

            $table->string('payment_method', 32)->comment('支付方式: wallet, alipay, wechat');

            // 金额统一以整数“分”存储
            $table->unsignedBigInteger('amount')->comment('应付金额（分）');
            $table->unsignedBigInteger('paid_amount')->default(0)->comment('实付金额（分）');

            // 状态机: pending, paid, closed, refunded
            $table->string('status', 20)->default('pending')->index()->comment('订单状态: pending, paid, closed, refunded');

            // 预留第三方在线支付网关字段（支付宝/微信）
            $table->string('gateway_order_id', 64)->nullable()->index()->comment('第三方支付网关订单号');
            $table->text('pay_url')->nullable()->comment('第三方支付链接/二维码URL');
            $table->json('raw_callback')->nullable()->comment('第三方异步回调原始报文');

            // 关联钱包消费流水（钱包支付时记录）
            $table->foreignId('wallet_transaction_id')
                ->nullable()
                ->constrained('wallet_transactions')
                ->nullOnDelete()
                ->comment('关联钱包交易流水 ID');

            $table->timestamp('paid_at')->nullable()->comment('支付完成时间');
            $table->timestamp('expires_at')->nullable()->comment('待支付订单过期时间');
            $table->timestamps();

            $table->index(['user_id', 'live_replay_id', 'status'], 'idx_lr_orders_user_replay_status');
            $table->index(['user_id', 'created_at'], 'idx_lr_orders_user_created');
        });

        // PostgreSQL / SQLite 支持部分唯一索引：从数据库底层彻底杜绝同一用户重复支付同一录播
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement("CREATE UNIQUE INDEX IF NOT EXISTS idx_lr_orders_unique_paid ON live_replay_orders (user_id, live_replay_id) WHERE status = 'paid'");
        }
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        Schema::dropIfExists('live_replay_orders');
    }
};
