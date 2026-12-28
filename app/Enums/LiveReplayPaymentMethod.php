<?php

declare(strict_types=1);

namespace App\Enums;

enum LiveReplayPaymentMethod: string
{
    case WALLET = 'wallet';
    case ALIPAY = 'alipay';
    case WECHAT = 'wechat';

    public function label(): string
    {
        return match ($this) {
            self::WALLET => '钱包余额（纸巾）',
            self::ALIPAY => '支付宝',
            self::WECHAT => '微信支付',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::WALLET => 'warning',
            self::ALIPAY => 'info',
            self::WECHAT => 'success',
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
