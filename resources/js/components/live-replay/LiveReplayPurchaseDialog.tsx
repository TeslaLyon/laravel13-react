import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    Wallet,
    CheckCircle2,
    Loader2,
    ShieldCheck,
    AlertCircle,
    CreditCard,
    Clock,
} from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    formatTissues,
    type LiveReplayDetail,
    type LiveReplayPaymentMethod,
} from '@/types/live-replay';

interface LiveReplayPurchaseDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    replay: LiveReplayDetail;
    walletBalance: number | null;
    paymentMethods: LiveReplayPaymentMethod[];
    onPurchased: (payload: {
        orderNo?: string | null;
        paidAt?: string | null;
        walletBalance?: number | null;
        deliveryContent?: string | null;
        hasPurchased: boolean;
    }) => void;
}

function getXsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

function PaymentMethodIcon({ id }: { id: string }) {
    if (id === 'wallet') {
        return <Wallet className="w-5 h-5 text-amber-500" />;
    }
    if (id === 'alipay') {
        return (
            <span className="inline-flex h-7 w-7 items-center justify-center rounded-md bg-sky-500/15 text-sky-600 dark:text-sky-400 text-xs font-bold">
                支
            </span>
        );
    }
    if (id === 'wechat') {
        return (
            <span className="inline-flex h-7 w-7 items-center justify-center rounded-md bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 text-xs font-bold">
                微
            </span>
        );
    }
    return <CreditCard className="w-5 h-5 text-muted-foreground" />;
}

export function LiveReplayPurchaseDialog({
    open,
    onOpenChange,
    replay,
    walletBalance,
    paymentMethods,
    onPurchased,
}: LiveReplayPurchaseDialogProps) {
    const defaultMethodId = useMemo(() => {
        const firstEnabled = paymentMethods.find((m) => m.enabled);
        return firstEnabled?.id || 'wallet';
    }, [paymentMethods]);

    const [selectedMethod, setSelectedMethod] = useState<string>(defaultMethodId);
    const [submitting, setSubmitting] = useState(false);

    const activeMethod = paymentMethods.find((m) => m.id === selectedMethod);
    const isWalletSelected = selectedMethod === 'wallet';
    const isBalanceInsufficient =
        isWalletSelected && walletBalance !== null && walletBalance < replay.price;

    const handleConfirmPurchase = async () => {
        if (!activeMethod?.enabled) {
            toast.info('该支付方式暂未开放，请先选择钱包余额付款');
            return;
        }

        if (isBalanceInsufficient) {
            toast.error('钱包余额不足，请先前往钱包充值');
            return;
        }

        setSubmitting(true);
        try {
            const xsrfToken = getXsrfToken();
            const response = await fetch(
                `/live-replays/${replay.id}/${encodeURIComponent(replay.slug)}/purchase`,
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                    },
                    body: JSON.stringify({
                        payment_method: selectedMethod,
                    }),
                }
            );

            const result = await response.json();

            if (!response.ok || !result?.success) {
                toast.error(result?.message || '支付失败，请稍后重试');
                return;
            }

            toast.success(result.message || '解锁成功');
            onPurchased({
                orderNo: result.data?.order_no,
                paidAt: result.data?.paid_at,
                walletBalance:
                    typeof result.data?.wallet_balance === 'number'
                        ? result.data.wallet_balance
                        : walletBalance,
                deliveryContent: result.data?.delivery_content ?? null,
                hasPurchased: Boolean(result.data?.has_purchased),
            });
            onOpenChange(false);
        } catch {
            toast.error('网络请求异常，请稍后重试');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-[460px] rounded-2xl">
                <DialogHeader>
                    <DialogTitle className="text-lg">解锁直播录播资源</DialogTitle>
                    <DialogDescription className="line-clamp-1">
                        {replay.title}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4 py-1">
                    {/* 订单金额概览 */}
                    <div className="rounded-xl border border-border/70 bg-muted/40 p-3.5 flex items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-xs text-muted-foreground">主播 · {replay.streamer_name}</p>
                            <p className="text-sm font-medium text-foreground mt-0.5 truncate">
                                {replay.delivery_type_label}
                                {replay.file_size ? ` · ${replay.file_size}` : ''}
                            </p>
                        </div>
                        <div className="text-right shrink-0">
                            <div className="text-xl font-bold font-mono text-amber-600 dark:text-amber-400">
                                {formatTissues(replay.price)} <span className="text-xs font-medium">纸巾</span>
                            </div>
                            {replay.has_discount && replay.original_price && (
                                <div className="text-[11px] text-muted-foreground line-through font-mono">
                                    原价 {formatTissues(replay.original_price)}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* 支付方式选择（支持后期无缝启用支付宝/微信） */}
                    <div className="space-y-2">
                        <p className="text-xs font-semibold text-foreground/80">选择支付方式</p>
                        <div className="space-y-2">
                            {paymentMethods.map((method) => {
                                const isSelected = selectedMethod === method.id;
                                const disabled = !method.enabled;

                                return (
                                    <button
                                        key={method.id}
                                        type="button"
                                        disabled={disabled}
                                        onClick={() => !disabled && setSelectedMethod(method.id)}
                                        className={`w-full flex items-center gap-3 rounded-xl border p-3 text-left transition-all ${
                                            disabled
                                                ? 'border-border/50 bg-muted/30 opacity-65 cursor-not-allowed'
                                                : isSelected
                                                  ? 'border-primary bg-primary/[0.05] shadow-xs'
                                                  : 'border-border/70 bg-card hover:bg-muted/40'
                                        }`}
                                    >
                                        <div className="shrink-0 w-9 h-9 rounded-lg bg-background border border-border/60 flex items-center justify-center">
                                            <PaymentMethodIcon id={method.id} />
                                        </div>

                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="text-sm font-semibold text-foreground">
                                                    {method.name}
                                                </span>
                                                {method.recommended && method.enabled && (
                                                    <Badge variant="secondary" className="text-[10px] px-1.5 py-0 h-4">
                                                        推荐
                                                    </Badge>
                                                )}
                                                {method.coming_soon && (
                                                    <Badge variant="outline" className="text-[10px] px-1.5 py-0 h-4 gap-0.5 text-muted-foreground">
                                                        <Clock className="w-2.5 h-2.5" />
                                                        敬请期待
                                                    </Badge>
                                                )}
                                            </div>
                                            <p className="text-xs text-muted-foreground mt-0.5 truncate">
                                                {method.id === 'wallet' && walletBalance !== null
                                                    ? `当前可用余额：${(walletBalance / 100).toFixed(2)} 纸巾`
                                                    : method.description}
                                            </p>
                                        </div>

                                        <div className="shrink-0">
                                            {!disabled && isSelected ? (
                                                <CheckCircle2 className="w-5 h-5 text-primary" />
                                            ) : (
                                                <div className="w-5 h-5 rounded-full border border-border/80" />
                                            )}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* 余额不足提示与充值入口 */}
                    {isBalanceInsufficient && walletBalance !== null && (
                        <div className="rounded-xl border border-destructive/30 bg-destructive/5 p-3 flex items-start gap-2.5">
                            <AlertCircle className="w-4 h-4 text-destructive shrink-0 mt-0.5" />
                            <div className="text-xs space-y-1.5 flex-1">
                                <p className="text-destructive font-medium">
                                    当前余额不足，还差 {((replay.price - walletBalance) / 100).toFixed(2)} 纸巾
                                </p>
                                <Link
                                    href="/wallet"
                                    className="inline-flex items-center font-semibold text-primary hover:underline"
                                >
                                    前往我的钱包充值 →
                                </Link>
                            </div>
                        </div>
                    )}

                    <div className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                        <ShieldCheck className="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                        <span>付款成功后永久解锁该录播资源，并同步记录钱包账单流水。</span>
                    </div>
                </div>

                <DialogFooter className="gap-2 sm:gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        disabled={submitting}
                    >
                        取消
                    </Button>

                    {isBalanceInsufficient ? (
                        <Button asChild>
                            <Link href="/wallet">去钱包充值</Link>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            onClick={handleConfirmPurchase}
                            disabled={submitting || !activeMethod?.enabled}
                            className="gap-1.5"
                        >
                            {submitting ? (
                                <>
                                    <Loader2 className="w-4 h-4 animate-spin" />
                                    <span>支付处理中...</span>
                                </>
                            ) : (
                                <span>确认支付 {formatTissues(replay.price)} 纸巾</span>
                            )}
                        </Button>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
