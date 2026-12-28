<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LiveReplayOrderStatus;
use App\Enums\LiveReplayPaymentMethod;
use App\Enums\TransactionType;
use App\Models\LiveReplay;
use App\Models\LiveReplayOrder;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LiveReplayPurchaseService
{
    public function __construct(
        protected WalletService $walletService
    ) {
    }

    /**
     * 获取前台可展示的支付方式配置（包含已开启与预留敬请期待的渠道）
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPaymentMethods(): array
    {
        return array_values(config('live_replay.payment_methods', []));
    }

    /**
     * 判断指定用户是否已购买并解锁某部直播录播
     */
    public function hasPurchased(?User $user, LiveReplay $replay): bool
    {
        if (!$user) {
            return false;
        }

        if ($replay->isFree()) {
            return true;
        }

        return LiveReplayOrder::query()
            ->where('user_id', $user->id)
            ->where('live_replay_id', $replay->id)
            ->where('status', LiveReplayOrderStatus::PAID->value)
            ->exists();
    }

    /**
     * 获取用户针对该录播的已支付订单（如存在）
     */
    public function getPaidOrder(?User $user, LiveReplay $replay): ?LiveReplayOrder
    {
        if (!$user) {
            return null;
        }

        return LiveReplayOrder::query()
            ->where('user_id', $user->id)
            ->where('live_replay_id', $replay->id)
            ->where('status', LiveReplayOrderStatus::PAID->value)
            ->latest('id')
            ->first();
    }

    /**
     * 执行购买/解锁流程（支持原子防重购；预留支付宝/微信在线支付扩展分支）
     *
     * @return array{
     *     status: string,
     *     already_purchased: bool,
     *     message: string,
     *     order: ?LiveReplayOrder,
     *     wallet_balance: ?int,
     *     delivery_content: ?string,
     * }
     */
    public function purchase(User $user, LiveReplay $replay, string $paymentMethod): array
    {
        $methodConfig = collect($this->getPaymentMethods())->firstWhere('id', $paymentMethod);
        if (!$methodConfig) {
            throw new RuntimeException('不支持的支付方式');
        }

        if (empty($methodConfig['enabled'])) {
            $name = (string) ($methodConfig['name'] ?? $paymentMethod);
            throw new RuntimeException("{$name}暂未开放，当前请使用钱包余额（纸巾）付款");
        }

        // 防并发连点锁（同一用户 + 同一录播）
        $lock = Cache::lock("live_replay_purchase:{$user->id}:{$replay->id}", 10);
        if (!$lock->get()) {
            throw new RuntimeException('订单正在处理中，请勿重复提交');
        }

        try {
            return DB::transaction(function () use ($user, $replay, $paymentMethod) {
                /** @var LiveReplay $lockedReplay */
                $lockedReplay = LiveReplay::query()
                    ->where('id', $replay->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedReplay->status !== LiveReplay::STATUS_ACTIVE) {
                    throw new RuntimeException('该直播录播已下架，暂无法购买');
                }

                // 免费录播无需扣款，直接解锁
                if ($lockedReplay->isFree()) {
                    return [
                        'status' => 'unlocked',
                        'already_purchased' => true,
                        'message' => '该录播为免费资源，已为您直接解锁',
                        'order' => null,
                        'wallet_balance' => (int) ($this->walletService->getOrCreateWallet($user)->balance),
                        'delivery_content' => $lockedReplay->delivery_content,
                    ];
                }

                // 幂等检查：如已购则直接返回已解锁状态，绝不重复扣款
                $existingOrder = LiveReplayOrder::query()
                    ->where('user_id', $user->id)
                    ->where('live_replay_id', $lockedReplay->id)
                    ->where('status', LiveReplayOrderStatus::PAID->value)
                    ->first();

                if ($existingOrder) {
                    return [
                        'status' => 'paid',
                        'already_purchased' => true,
                        'message' => '您已购买过该录播，已为您展示解锁内容',
                        'order' => $existingOrder,
                        'wallet_balance' => (int) ($this->walletService->getOrCreateWallet($user)->balance),
                        'delivery_content' => $lockedReplay->delivery_content,
                    ];
                }

                return match ($paymentMethod) {
                    LiveReplayPaymentMethod::WALLET->value => $this->payWithWallet($user, $lockedReplay),
                    // 后续接入支付宝/微信在线支付时在此分支创建 pending 订单并返回 pay_url
                    LiveReplayPaymentMethod::ALIPAY->value,
                    LiveReplayPaymentMethod::WECHAT->value => throw new RuntimeException('在线支付通道即将上线，请先使用钱包余额付款'),
                    default => throw new RuntimeException('不支持的支付方式'),
                };
            });
        } finally {
            $lock->release();
        }
    }

    /**
     * 使用钱包余额（纸巾）原子扣款并解锁
     *
     * @return array{
     *     status: string,
     *     already_purchased: bool,
     *     message: string,
     *     order: LiveReplayOrder,
     *     wallet_balance: int,
     *     delivery_content: ?string,
     * }
     */
    protected function payWithWallet(User $user, LiveReplay $lockedReplay): array
    {
        $priceCents = (int) $lockedReplay->price;
        $wallet = $this->walletService->getOrCreateWallet($user);

        if ((int) $wallet->balance < $priceCents) {
            $diff = number_format(($priceCents - (int) $wallet->balance) / 100, 2, '.', '');
            $current = number_format(((int) $wallet->balance) / 100, 2, '.', '');
            throw new RuntimeException("钱包余额不足（当前 {$current} 纸巾，还差 {$diff} 纸巾），请先前往钱包充值");
        }

        // 1. 先创建待支付订单（作为钱包消费流水的 source 多态关联）
        $order = LiveReplayOrder::create([
            'order_no' => LiveReplayOrder::generateOrderNo(),
            'user_id' => $user->id,
            'live_replay_id' => $lockedReplay->id,
            'payment_method' => LiveReplayPaymentMethod::WALLET,
            'amount' => $priceCents,
            'paid_amount' => 0,
            'status' => LiveReplayOrderStatus::PENDING,
        ]);

        $tissuesFormatted = number_format($priceCents / 100, 2, '.', '');

        // 2. 通过 WalletService 行锁 + 事务 + 校验和刷新完成原子扣款
        $transaction = $this->walletService->changeBalance(
            wallet: $wallet,
            amountCents: -$priceCents,
            type: TransactionType::CONSUME,
            description: "购买直播录播：{$lockedReplay->title}（{$tissuesFormatted} 纸巾）",
            source: $order,
            referenceId: $order->order_no,
            metadata: [
                'order_no' => $order->order_no,
                'live_replay_id' => $lockedReplay->id,
                'live_replay_title' => $lockedReplay->title,
                'streamer_name' => $lockedReplay->streamer_name,
                'payment_method' => LiveReplayPaymentMethod::WALLET->value,
                'amount_cents' => $priceCents,
            ]
        );

        // 3. 更新订单为已支付并累加录播销量
        $order->update([
            'status' => LiveReplayOrderStatus::PAID,
            'paid_amount' => $priceCents,
            'wallet_transaction_id' => $transaction->id,
            'paid_at' => now(),
        ]);

        $lockedReplay->increment('sales_count');

        return [
            'status' => 'paid',
            'already_purchased' => false,
            'message' => "支付成功！已扣除 {$tissuesFormatted} 纸巾并解锁完整资源",
            'order' => $order->fresh(),
            'wallet_balance' => (int) $transaction->balance_after,
            'delivery_content' => $lockedReplay->delivery_content,
        ];
    }
}
