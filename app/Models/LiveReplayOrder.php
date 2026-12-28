<?php

namespace App\Models;

use App\Enums\LiveReplayOrderStatus;
use App\Enums\LiveReplayPaymentMethod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiveReplayOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_no',
        'user_id',
        'live_replay_id',
        'payment_method',
        'amount',
        'paid_amount',
        'status',
        'gateway_order_id',
        'pay_url',
        'raw_callback',
        'wallet_transaction_id',
        'paid_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_amount' => 'integer',
            'status' => LiveReplayOrderStatus::class,
            'payment_method' => LiveReplayPaymentMethod::class,
            'raw_callback' => 'array',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    // ==================== 关联关系 ====================

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function liveReplay(): BelongsTo
    {
        return $this->belongsTo(LiveReplay::class);
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class);
    }

    // ==================== 辅助方法 ====================

    public function isPaid(): bool
    {
        $value = $this->status instanceof LiveReplayOrderStatus
            ? $this->status->value
            : (string) $this->status;

        return $value === LiveReplayOrderStatus::PAID->value;
    }

    public static function generateOrderNo(): string
    {
        return 'LRP_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
    }
}
