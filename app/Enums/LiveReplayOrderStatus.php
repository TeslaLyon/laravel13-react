<?php

declare(strict_types=1);

namespace App\Enums;

enum LiveReplayOrderStatus: string
{
    case PENDING = 'pending';
    case PAID = 'paid';
    case CLOSED = 'closed';
    case REFUNDED = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => '待支付',
            self::PAID => '已支付',
            self::CLOSED => '已关闭',
            self::REFUNDED => '已退款',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::PENDING => 'warning',
            self::PAID => 'success',
            self::CLOSED => 'gray',
            self::REFUNDED => 'danger',
        };
    }

    /**
     * @return string[]
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
