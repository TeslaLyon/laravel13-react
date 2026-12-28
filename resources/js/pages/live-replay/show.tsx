import React, { useState } from 'react';
import { Deferred, Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock,
    Copy,
    ExternalLink,
    Eye,
    FileBox,
    Lock,
    Radio,
    ShoppingBag,
    Tag as TagIcon,
    Unlock,
    Wallet,
    MonitorPlay,
} from 'lucide-react';
import { toast } from 'sonner';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { LiveReplayGridPreviews } from '@/components/live-replay/LiveReplayGridPreviews';
import { LiveReplayPurchaseDialog } from '@/components/live-replay/LiveReplayPurchaseDialog';
import { useRequireAuth } from '@/components/require-auth-provider';
import { formatChineseUnit, formatVideoDate } from '@/lib/utils';
import {
    formatTissues,
    type LiveReplayDetail,
    type LiveReplayListItem,
    type LiveReplayPaymentMethod,
} from '@/types/live-replay';

interface LiveReplayShowProps {
    replay: LiveReplayDetail;
    walletBalance: number | null;
    paymentMethods: LiveReplayPaymentMethod[];
    relatedReplays?: LiveReplayListItem[];
}

export default function LiveReplayShow({
    replay: initialReplay,
    walletBalance: initialWalletBalance,
    paymentMethods,
    relatedReplays,
}: LiveReplayShowProps) {
    const { requireAuth } = useRequireAuth();
    const [replay, setReplay] = useState<LiveReplayDetail>(initialReplay);
    const [walletBalance, setWalletBalance] = useState<number | null>(initialWalletBalance);
    const [purchaseOpen, setPurchaseOpen] = useState(false);

    const handleOpenPurchase = () => {
        requireAuth(() => {
            setPurchaseOpen(true);
        });
    };

    const handleCopyContent = async (text: string) => {
        try {
            await navigator.clipboard.writeText(text);
            toast.success('资源内容已复制到剪贴板');
        } catch {
            toast.error('复制失败，请手动选中复制');
        }
    };

    const handlePurchased = (payload: {
        orderNo?: string | null;
        paidAt?: string | null;
        walletBalance?: number | null;
        deliveryContent?: string | null;
        hasPurchased: boolean;
    }) => {
        setReplay((prev) => ({
            ...prev,
            is_unlocked: true,
            has_purchased: payload.hasPurchased || prev.has_purchased,
            purchased_order_no: payload.orderNo ?? prev.purchased_order_no,
            purchased_at: payload.paidAt ?? prev.purchased_at,
            delivery_content: payload.deliveryContent ?? prev.delivery_content,
            sales_count: payload.hasPurchased && !prev.has_purchased ? prev.sales_count + 1 : prev.sales_count,
        }));
        if (typeof payload.walletBalance === 'number') {
            setWalletBalance(payload.walletBalance);
        }
    };

    return (
        <div className="container mx-auto px-3.5 sm:px-6 lg:px-8 py-5 sm:py-8 max-w-7xl pb-24">
            <Head title={`${replay.title} - 直播录播`} />

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8">
                {/* 左侧主体内容区 */}
                <div className="lg:col-span-8 space-y-6">
                    {/* 大封面展示区 */}
                    <div className="relative aspect-video w-full overflow-hidden rounded-2xl bg-muted border border-border/60 shadow-sm">
                        {replay.cover_img ? (
                            <img
                                src={replay.cover_img}
                                alt={replay.title}
                                className="w-full h-full object-cover"
                            />
                        ) : (
                            <div className="w-full h-full flex flex-col items-center justify-center text-muted-foreground/50 gap-2">
                                <Radio className="w-12 h-12" />
                                <span className="text-sm">暂无封面图</span>
                            </div>
                        )}

                        <div className="absolute top-3 left-3 flex flex-wrap items-center gap-2">
                            {replay.platform && (
                                <Badge className="bg-black/70 hover:bg-black/75 text-white border-white/15 backdrop-blur-md">
                                    {replay.platform}
                                </Badge>
                            )}
                            {replay.resolution && (
                                <Badge className="bg-purple-600/90 hover:bg-purple-600 text-white border-0 backdrop-blur-md">
                                    {replay.resolution}
                                </Badge>
                            )}
                        </div>

                        {replay.duration_formatted && (
                            <span className="absolute bottom-3 right-3 inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-mono font-semibold bg-black/80 text-white backdrop-blur-xs">
                                <Clock className="w-3.5 h-3.5" />
                                {replay.duration_formatted}
                            </span>
                        )}
                    </div>

                    {/* 标题与主播信息栏 */}
                    <div className="space-y-4">
                        <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-foreground leading-snug">
                            {replay.title}
                        </h1>

                        <div className="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-border/60">
                            <div className="flex items-center gap-3">
                                <Link
                                    href={`/live-replays?streamer=${encodeURIComponent(replay.streamer?.name || replay.streamer_name)}`}
                                    className="flex items-center gap-3 group"
                                >
                                    <Avatar className="h-11 w-11 border border-border/60">
                                        <AvatarImage src={replay.streamer_avatar || undefined} alt={replay.streamer_name} />
                                        <AvatarFallback>{replay.streamer_name.slice(0, 2)}</AvatarFallback>
                                    </Avatar>
                                    <div>
                                        <div className="text-sm font-semibold text-foreground group-hover:text-primary transition-colors">
                                            {replay.streamer_name}
                                        </div>
                                        <div className="text-xs text-muted-foreground flex items-center gap-1.5 flex-wrap">
                                            <span>{replay.platform ? `${replay.platform} 主播` : '精选直播主播'}</span>
                                            {replay.streamer?.platform_user_id && (
                                                <span className="font-mono text-[11px] bg-muted px-1.5 py-0 rounded">
                                                    ID: {replay.streamer.platform_user_id}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </Link>

                                {replay.streamer?.room_url && (
                                    <Button asChild variant="outline" size="sm" className="h-8 rounded-full text-xs gap-1">
                                        <a href={replay.streamer.room_url} target="_blank" rel="noopener noreferrer">
                                            <span>主页</span>
                                            <ExternalLink className="w-3 h-3" />
                                        </a>
                                    </Button>
                                )}
                            </div>

                            <div className="flex flex-wrap items-center gap-3 text-xs sm:text-sm text-muted-foreground">
                                <span className="inline-flex items-center gap-1">
                                    <Eye className="w-4 h-4" />
                                    {formatChineseUnit(replay.views_count)}次观看
                                </span>
                                <span className="inline-flex items-center gap-1">
                                    <ShoppingBag className="w-4 h-4" />
                                    {replay.sales_count}人解锁
                                </span>
                                {(replay.recorded_at || replay.created_at) && (
                                    <span>
                                        录制于 {formatVideoDate(replay.recorded_at || replay.created_at)}
                                    </span>
                                )}
                            </div>
                        </div>

                        {/* 简介 */}
                        {replay.description && (
                            <div className="rounded-xl bg-muted/50 border border-border/50 p-4 text-sm text-foreground/90 whitespace-pre-line leading-relaxed">
                                {replay.description}
                            </div>
                        )}

                        {/* 标签 */}
                        {replay.tags && replay.tags.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="inline-flex items-center gap-1 text-xs text-muted-foreground">
                                    <TagIcon className="w-3.5 h-3.5" />
                                    <span>标签</span>
                                </span>
                                {replay.tags.map((tag) => (
                                    <Link
                                        key={tag.id}
                                        href={`/live-replays?tag=${encodeURIComponent(tag.slug)}`}
                                        className="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-muted hover:bg-primary/10 text-foreground/80 hover:text-primary border border-border/50 transition-colors"
                                    >
                                        #{tag.name}
                                    </Link>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* 视频多个片段宫格缩略图 */}
                    <LiveReplayGridPreviews images={replay.preview_grid} />

                    {/* 资源交付区（已购或免费解锁展示完整内容，未购展示锁定引导） */}
                    <Card className={replay.is_unlocked ? 'border-emerald-500/40 bg-emerald-500/[0.03]' : 'border-border/80'}>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base flex items-center gap-2">
                                {replay.is_unlocked ? (
                                    <>
                                        <Unlock className="w-5 h-5 text-emerald-500" />
                                        <span>已解锁 · 完整录播资源</span>
                                    </>
                                ) : (
                                    <>
                                        <Lock className="w-5 h-5 text-amber-500" />
                                        <span>付费解锁完整录播资源</span>
                                    </>
                                )}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {replay.is_unlocked ? (
                                <>
                                    {replay.purchased_order_no && (
                                        <p className="text-xs text-muted-foreground font-mono">
                                            订单号：{replay.purchased_order_no}
                                            {replay.purchased_at ? ` · 购买于 ${formatVideoDate(replay.purchased_at)}` : ''}
                                        </p>
                                    )}

                                    {replay.delivery_content ? (
                                        <div className="rounded-xl border border-emerald-500/30 bg-background p-4 space-y-3">
                                            <pre className="text-sm font-mono text-foreground whitespace-pre-wrap break-all leading-relaxed">
                                                {replay.delivery_content}
                                            </pre>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => handleCopyContent(replay.delivery_content || '')}
                                                className="gap-1.5"
                                            >
                                                <Copy className="w-4 h-4" />
                                                <span>一键复制资源内容</span>
                                            </Button>
                                        </div>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            当前录播已解锁，管理员暂未录入具体下载或播放链接。
                                        </p>
                                    )}
                                </>
                            ) : (
                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                    <div className="space-y-1 text-sm text-muted-foreground">
                                        <p>{replay.delivery_summary || `包含完整 ${replay.delivery_type_label}，付款后永久查看`}</p>
                                        <p className="text-xs">支持钱包纸巾即时付款（支付宝/微信在线支付预留即将上线）</p>
                                    </div>
                                    <Button onClick={handleOpenPurchase} className="shrink-0 gap-1.5">
                                        <Wallet className="w-4 h-4" />
                                        <span>立即解锁 · {formatTissues(replay.price)} 纸巾</span>
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* 右侧边栏：购买面板 + 相关推荐 */}
                <div className="lg:col-span-4 space-y-6">
                    {/* 购买操作卡片 */}
                    <Card className="sticky top-20 border-border/80 shadow-sm">
                        <CardContent className="p-5 space-y-4">
                            <div className="flex items-baseline justify-between gap-2">
                                <div>
                                    <span className="text-xs text-muted-foreground block mb-1">解锁价格</span>
                                    {replay.is_free ? (
                                        <span className="text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                            免费观看
                                        </span>
                                    ) : (
                                        <div className="flex items-baseline gap-2">
                                            <span className="text-3xl font-bold font-mono text-amber-600 dark:text-amber-400">
                                                {formatTissues(replay.price)}
                                            </span>
                                            <span className="text-sm font-medium text-muted-foreground">纸巾</span>
                                            {replay.has_discount && replay.original_price && (
                                                <span className="text-xs text-muted-foreground line-through font-mono">
                                                    {formatTissues(replay.original_price)}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {replay.is_unlocked && (
                                    <Badge className="bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/30 gap-1">
                                        <CheckCircle2 className="w-3.5 h-3.5" />
                                        已解锁
                                    </Badge>
                                )}
                            </div>

                            {/* 规格清单 */}
                            <div className="rounded-xl bg-muted/40 p-3.5 space-y-2 text-xs">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground flex items-center gap-1.5">
                                        <MonitorPlay className="w-3.5 h-3.5" /> 交付方式
                                    </span>
                                    <span className="font-medium text-foreground">{replay.delivery_type_label}</span>
                                </div>
                                {replay.resolution && (
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">清晰度</span>
                                        <span className="font-medium text-foreground">{replay.resolution}</span>
                                    </div>
                                )}
                                {replay.duration_formatted && (
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground flex items-center gap-1.5">
                                            <Clock className="w-3.5 h-3.5" /> 总时长
                                        </span>
                                        <span className="font-mono font-medium text-foreground">{replay.duration_formatted}</span>
                                    </div>
                                )}
                                {replay.file_size && (
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground flex items-center gap-1.5">
                                            <FileBox className="w-3.5 h-3.5" /> 文件大小
                                        </span>
                                        <span className="font-mono font-medium text-foreground">{replay.file_size}</span>
                                    </div>
                                )}
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">片段预览图</span>
                                    <span className="font-medium text-foreground">{replay.preview_count} 张</span>
                                </div>
                            </div>

                            {/* 钱包余额提示 */}
                            {walletBalance !== null && !replay.is_unlocked && (
                                <div className="flex items-center justify-between text-xs px-1">
                                    <span className="text-muted-foreground flex items-center gap-1">
                                        <Wallet className="w-3.5 h-3.5" /> 我的钱包余额
                                    </span>
                                    <span className="font-mono font-semibold text-foreground">
                                        {(walletBalance / 100).toFixed(2)} 纸巾
                                    </span>
                                </div>
                            )}

                            {/* 主操作按钮 */}
                            {replay.is_unlocked ? (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="w-full h-11 gap-2"
                                    onClick={() => {
                                        if (replay.delivery_content) {
                                            handleCopyContent(replay.delivery_content);
                                        }
                                    }}
                                    disabled={!replay.delivery_content}
                                >
                                    <Copy className="w-4 h-4" />
                                    <span>{replay.delivery_content ? '复制已解锁资源' : '资源已解锁'}</span>
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    className="w-full h-11 gap-2 font-semibold"
                                    onClick={handleOpenPurchase}
                                >
                                    <Wallet className="w-4 h-4" />
                                    <span>选择支付方式解锁</span>
                                </Button>
                            )}

                            {/* 支付方式状态概览 */}
                            <div className="pt-2 border-t border-border/50 flex flex-wrap items-center gap-1.5">
                                {paymentMethods.map((m) => (
                                    <Badge
                                        key={m.id}
                                        variant={m.enabled ? 'secondary' : 'outline'}
                                        className={`text-[10px] font-normal ${m.enabled ? '' : 'text-muted-foreground/70'}`}
                                    >
                                        {m.name}
                                        {m.coming_soon ? ' (预留)' : ''}
                                    </Badge>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    {/* 相关录播推荐 */}
                    <div className="space-y-3">
                        <h3 className="text-sm font-bold text-foreground px-0.5">更多主播录播</h3>
                        <Deferred
                            data="relatedReplays"
                            fallback={
                                <div className="space-y-3 animate-pulse">
                                    {Array.from({ length: 3 }).map((_, idx) => (
                                        <div key={idx} className="flex gap-3">
                                            <div className="w-32 aspect-video rounded-lg bg-muted shrink-0" />
                                            <div className="flex-1 space-y-2 py-1">
                                                <div className="h-3.5 bg-muted rounded w-5/6" />
                                                <div className="h-3 bg-muted rounded w-1/2" />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            }
                        >
                            {relatedReplays && relatedReplays.length > 0 ? (
                                <div className="space-y-3">
                                    {relatedReplays.map((item) => (
                                        <Link
                                            key={item.id}
                                            href={`/live-replays/${item.id}/${encodeURIComponent(item.slug)}`}
                                            className="flex gap-3 group rounded-xl p-1 -mx-1 hover:bg-muted/60 transition-colors"
                                        >
                                            <div className="relative w-32 aspect-video rounded-lg overflow-hidden bg-muted shrink-0">
                                                {item.cover_img && (
                                                    <img
                                                        src={item.cover_img}
                                                        alt={item.title}
                                                        loading="lazy"
                                                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                                    />
                                                )}
                                                <span className="absolute bottom-1 right-1 px-1 py-0.5 rounded text-[9px] font-bold bg-black/75 text-amber-300">
                                                    {item.is_free ? '免费' : `${formatTissues(item.price)}纸巾`}
                                                </span>
                                            </div>
                                            <div className="flex-1 min-w-0 py-0.5">
                                                <h4 className="text-xs font-semibold text-foreground line-clamp-2 group-hover:text-primary transition-colors">
                                                    {item.title}
                                                </h4>
                                                <p className="text-[11px] text-muted-foreground mt-1 truncate">
                                                    {item.streamer_name}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground truncate">
                                                    {formatChineseUnit(item.views_count)}次观看
                                                </p>
                                            </div>
                                        </Link>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground">暂无其他录播推荐</p>
                            )}
                        </Deferred>
                    </div>
                </div>
            </div>

            {/* 付款弹窗 */}
            <LiveReplayPurchaseDialog
                open={purchaseOpen}
                onOpenChange={setPurchaseOpen}
                replay={replay}
                walletBalance={walletBalance}
                paymentMethods={paymentMethods}
                onPurchased={handlePurchased}
            />
        </div>
    );
}
