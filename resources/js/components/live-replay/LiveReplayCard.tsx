import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Grid2X2, CheckCircle2, Radio, Clock } from 'lucide-react';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { formatChineseUnit, formatVideoPublishTime, getCardHoverColor } from '@/lib/utils';
import { formatTissues, type LiveReplayListItem } from '@/types/live-replay';

interface LiveReplayCardProps {
    replay: LiveReplayListItem;
}

export function LiveReplayCard({ replay }: LiveReplayCardProps) {
    const hoverBgStyle = getCardHoverColor(replay.id);
    const detailUrl = `/live-replays/${replay.id}/${encodeURIComponent(replay.slug || String(replay.id))}`;

    const handleCardClick = (e: React.MouseEvent) => {
        const target = e.target as HTMLElement;
        if (target.closest('a') || target.closest('button')) {
            return;
        }
        if (e.ctrlKey || e.metaKey) {
            window.open(detailUrl, '_blank');
        } else {
            router.visit(detailUrl);
        }
    };

    return (
        <div
            className="group relative flex flex-col gap-1 cursor-pointer z-0"
            onClick={handleCardClick}
        >
            {/* 桌面端柔和悬停背景层 */}
            <div
                className={`hidden sm:block absolute -inset-3 rounded-2xl border border-transparent opacity-0 transition-opacity duration-200 group-hover:opacity-100 -z-10 ${hoverBgStyle}`}
            />

            {/* 16:9 列表封面图 */}
            <Link
                href={detailUrl}
                className="relative block w-full aspect-video overflow-hidden rounded-none sm:rounded-xl bg-muted"
            >
                {replay.cover_img ? (
                    <img
                        src={replay.cover_img}
                        alt={replay.title}
                        loading="lazy"
                        decoding="async"
                        className="w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.03]"
                    />
                ) : (
                    <div className="w-full h-full flex flex-col items-center justify-center text-muted-foreground/60 gap-2 bg-muted/80">
                        <Radio className="w-8 h-8" />
                        <span className="text-xs">暂无封面图</span>
                    </div>
                )}

                {/* 左上角角标：已解锁 / 清晰度 / 片段宫格数 */}
                <div className="absolute top-2 left-2 z-10 flex items-center gap-1.5 pointer-events-none">
                    {replay.is_unlocked && !replay.is_free && (
                        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-950/85 text-emerald-300 border border-emerald-500/40 backdrop-blur-md shadow-sm">
                            <CheckCircle2 className="w-2.5 h-2.5" />
                            <span>已解锁</span>
                        </span>
                    )}
                    {replay.resolution && (
                        <span className="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-950/85 text-purple-200 border border-purple-500/40 backdrop-blur-md shadow-sm">
                            {replay.resolution}
                        </span>
                    )}
                    {replay.preview_count > 0 && (
                        <span className="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[10px] font-bold bg-black/70 text-white/95 backdrop-blur-md shadow-sm">
                            <Grid2X2 className="w-2.5 h-2.5" />
                            <span>{replay.preview_count}</span>
                        </span>
                    )}
                </div>

                {/* 右上角价格标签 */}
                <div className="absolute top-2 right-2 z-10 pointer-events-none">
                    {replay.is_free ? (
                        <span className="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-600/90 text-white shadow-sm backdrop-blur-sm">
                            免费
                        </span>
                    ) : (
                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-amber-500/95 text-zinc-950 shadow-sm backdrop-blur-sm">
                            <span>{formatTissues(replay.price)} 纸巾</span>
                        </span>
                    )}
                </div>

                {/* 右下角时长角标 */}
                {replay.duration_formatted && (
                    <div className="absolute bottom-2 right-2 z-10 pointer-events-none">
                        <span className="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[11px] font-mono font-semibold bg-black/80 text-white backdrop-blur-xs">
                            <Clock className="w-2.5 h-2.5" />
                            {replay.duration_formatted}
                        </span>
                    </div>
                )}
            </Link>

            {/* 底部信息区 */}
            <div className="flex gap-3 px-3.5 sm:px-1 mt-2.5 sm:mt-2">
                <Link
                    href={`/live-replays?streamer=${encodeURIComponent(replay.streamer_name)}`}
                    onClick={(e) => e.stopPropagation()}
                    className="shrink-0 mt-0.5"
                >
                    <Avatar className="h-9 w-9 border border-border/50">
                        <AvatarImage src={replay.streamer_avatar || undefined} alt={replay.streamer_name} />
                        <AvatarFallback className="text-xs font-semibold">
                            {replay.streamer_name.slice(0, 2)}
                        </AvatarFallback>
                    </Avatar>
                </Link>

                <div className="flex-1 min-w-0">
                    <Link href={detailUrl} className="block">
                        <h3 className="text-[15px] font-semibold leading-snug text-foreground line-clamp-2 group-hover:text-primary transition-colors">
                            {replay.title}
                        </h3>
                    </Link>

                    <div className="mt-1 flex items-center gap-1.5 min-w-0">
                        <Link
                            href={`/live-replays?streamer=${encodeURIComponent(replay.streamer_name)}`}
                            onClick={(e) => e.stopPropagation()}
                            className="text-xs font-medium text-muted-foreground hover:text-primary truncate"
                        >
                            {replay.streamer_name}
                        </Link>
                        {replay.platform && (
                            <Badge variant="secondary" className="text-[10px] px-1.5 py-0 h-4 shrink-0 font-normal">
                                {replay.platform}
                            </Badge>
                        )}
                    </div>

                    <p className="mt-0.5 text-xs text-muted-foreground truncate">
                        {formatChineseUnit(replay.views_count)}次观看
                        {replay.sales_count > 0 ? ` • ${replay.sales_count}人解锁` : ''}
                        {(replay.recorded_at || replay.created_at)
                            ? ` • ${formatVideoPublishTime(replay.recorded_at || replay.created_at)}`
                            : ''}
                    </p>

                    {replay.tags && replay.tags.length > 0 && (
                        <div className="mt-1.5 flex flex-wrap items-center gap-1">
                            {replay.tags.slice(0, 3).map((tag) => (
                                <Link
                                    key={tag.id}
                                    href={`/live-replays?tag=${encodeURIComponent(tag.slug)}`}
                                    onClick={(e) => e.stopPropagation()}
                                    className="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-medium bg-muted hover:bg-primary/10 text-muted-foreground hover:text-primary transition-colors"
                                >
                                    #{tag.name}
                                </Link>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}

export function LiveReplayCardSkeleton() {
    return (
        <div className="flex flex-col gap-2 animate-pulse">
            <div className="w-full aspect-video rounded-none sm:rounded-xl bg-muted" />
            <div className="flex gap-3 px-3.5 sm:px-1 mt-1">
                <div className="h-9 w-9 rounded-full bg-muted shrink-0" />
                <div className="flex-1 space-y-2 py-0.5">
                    <div className="h-4 bg-muted rounded w-5/6" />
                    <div className="h-3 bg-muted rounded w-1/2" />
                    <div className="h-3 bg-muted rounded w-2/3" />
                </div>
            </div>
        </div>
    );
}
