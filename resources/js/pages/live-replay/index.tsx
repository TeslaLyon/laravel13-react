import React, { useState } from 'react';
import { Deferred, Head, router } from '@inertiajs/react';
import { Radio, Search, Tag as TagIcon, X } from 'lucide-react';
import {
    LiveReplayCard,
    LiveReplayCardSkeleton,
} from '@/components/live-replay/LiveReplayCard';
import { VideoPagination } from '@/components/VideoPagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { PaginatedResponse } from '@/types/video';
import type { LiveReplayFilters, LiveReplayListItem, LiveReplayTag } from '@/types/live-replay';

interface LiveReplayIndexProps {
    replays?: PaginatedResponse<LiveReplayListItem>;
    filters: LiveReplayFilters;
    platforms: string[];
    availableTags: LiveReplayTag[];
}

const SORT_OPTIONS = [
    { value: 'latest', label: '最新发布' },
    { value: 'popular', label: '最多观看' },
    { value: 'sales', label: '最多解锁' },
    { value: 'price_asc', label: '价格从低到高' },
    { value: 'price_desc', label: '价格从高到低' },
];

const PRICE_OPTIONS = [
    { value: 'all', label: '全部价格' },
    { value: 'free', label: '免费' },
    { value: 'paid', label: '付费解锁' },
];

export default function LiveReplayIndex({
    replays,
    filters,
    platforms,
    availableTags,
}: LiveReplayIndexProps) {
    const [keyword, setKeyword] = useState(filters.q || '');

    const navigateWithFilters = (patch: Partial<LiveReplayFilters>) => {
        const merged: Record<string, string> = {
            q: filters.q || '',
            platform: filters.platform || '',
            streamer: filters.streamer || '',
            tag: filters.tag || '',
            price: filters.price || 'all',
            sort: filters.sort || 'latest',
            ...patch,
        };

        const cleaned: Record<string, string> = {};
        Object.entries(merged).forEach(([k, v]) => {
            if (!v || (k === 'price' && v === 'all') || (k === 'sort' && v === 'latest') || (k === 'platform' && v === 'all')) {
                return;
            }
            cleaned[k] = v;
        });

        router.get('/live-replays', cleaned, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        navigateWithFilters({ q: keyword.trim() });
    };

    const hasActiveFilters = Boolean(
        filters.q ||
        (filters.platform && filters.platform !== 'all') ||
        filters.streamer ||
        filters.tag ||
        (filters.price && filters.price !== 'all')
    );

    const activeTagObj = availableTags?.find(
        (t) => t.slug === filters.tag || String(t.id) === filters.tag || t.name === filters.tag
    );

    return (
        <div className="container mx-auto px-0 py-4 sm:p-4 md:p-8 bg-background min-h-screen">
            <Head title="主播直播录播" />

            {/* 顶部标题与搜索框 */}
            <div className="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 px-3.5 sm:px-0">
                <div>
                    <h1 className="text-2xl md:text-3xl font-bold tracking-tight text-primary flex items-center gap-2.5">
                        <Radio className="w-7 h-7 text-rose-500" />
                        <span>主播直播录播</span>
                    </h1>
                    <p className="text-sm text-muted-foreground mt-1">
                        精选主播完整直播回放，详情页附多片段宫格预览缩略图
                    </p>
                </div>

                <form onSubmit={handleSearchSubmit} className="flex items-center gap-2 w-full md:w-80">
                    <div className="relative flex-1">
                        <Search className="w-4 h-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                        <Input
                            value={keyword}
                            onChange={(e) => setKeyword(e.target.value)}
                            placeholder="搜索标题、主播、平台或标签..."
                            className="pl-9 pr-8 h-9 rounded-full"
                        />
                        {keyword && (
                            <button
                                type="button"
                                onClick={() => {
                                    setKeyword('');
                                    navigateWithFilters({ q: '' });
                                }}
                                className="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                aria-label="清空搜索"
                            >
                                <X className="w-3.5 h-3.5" />
                            </button>
                        )}
                    </div>
                    <Button type="submit" size="sm" className="rounded-full px-4 h-9">
                        搜索
                    </Button>
                </form>
            </div>

            {/* 筛选与排序工具栏 */}
            <div className="flex flex-col gap-3 mb-6 px-3.5 sm:px-0">
                <div className="flex flex-wrap items-center gap-2">
                    {/* 平台筛选 */}
                    <button
                        type="button"
                        onClick={() => navigateWithFilters({ platform: '' })}
                        className={`px-3.5 py-1.5 rounded-xl text-xs sm:text-sm font-medium transition-all ${
                            !filters.platform || filters.platform === 'all'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'bg-muted hover:bg-muted/80 text-muted-foreground hover:text-foreground'
                        }`}
                    >
                        全部平台
                    </button>
                    {platforms.map((platform) => {
                        const active = filters.platform === platform;
                        return (
                            <button
                                key={platform}
                                type="button"
                                onClick={() => navigateWithFilters({ platform })}
                                className={`px-3.5 py-1.5 rounded-xl text-xs sm:text-sm font-medium transition-all ${
                                    active
                                        ? 'bg-primary text-primary-foreground shadow-xs'
                                        : 'bg-muted hover:bg-muted/80 text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {platform}
                            </button>
                        );
                    })}

                    {/* 主播标签（如果正在按主播筛选） */}
                    {filters.streamer && (
                        <button
                            type="button"
                            onClick={() => navigateWithFilters({ streamer: '' })}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-medium bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20"
                        >
                            <span>主播：{filters.streamer}</span>
                            <X className="w-3 h-3" />
                        </button>
                    )}

                    {/* 当前选中的标签筛选芯片 */}
                    {filters.tag && (
                        <button
                            type="button"
                            onClick={() => navigateWithFilters({ tag: '' })}
                            className="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-medium bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/25"
                        >
                            <TagIcon className="w-3 h-3" />
                            <span>{activeTagObj?.name || filters.tag}</span>
                            <X className="w-3 h-3" />
                        </button>
                    )}

                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                                setKeyword('');
                                router.get('/live-replays', {}, { preserveState: true, preserveScroll: true });
                            }}
                            className="h-8 px-2.5 text-xs text-muted-foreground"
                        >
                            重置筛选
                        </Button>
                    )}
                </div>

                {/* 热门标签栏 */}
                {availableTags && availableTags.length > 0 && (
                    <div className="flex items-center gap-1.5 overflow-x-auto pb-1 scrollbar-none">
                        <span className="inline-flex items-center gap-1 text-xs text-muted-foreground shrink-0 mr-1">
                            <TagIcon className="w-3.5 h-3.5" />
                            <span>标签</span>
                        </span>
                        {availableTags.map((tag) => {
                            const active =
                                filters.tag === tag.slug ||
                                filters.tag === String(tag.id) ||
                                filters.tag === tag.name;
                            return (
                                <button
                                    key={tag.id}
                                    type="button"
                                    onClick={() => navigateWithFilters({ tag: active ? '' : tag.slug })}
                                    className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs whitespace-nowrap shrink-0 border transition-colors ${
                                        active
                                            ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/40 font-semibold'
                                            : 'bg-background hover:bg-muted text-muted-foreground hover:text-foreground border-border/70'
                                    }`}
                                >
                                    <span>#{tag.name}</span>
                                    {typeof tag.count === 'number' && tag.count > 0 && (
                                        <span className="text-[10px] opacity-65">{tag.count}</span>
                                    )}
                                </button>
                            );
                        })}
                    </div>
                )}

                {/* 价格筛选 + 排序 */}
                <div className="flex flex-wrap items-center justify-between gap-3 mt-1 pt-3.5 border-t border-border/60">
                    <div className="flex items-center gap-1.5">
                        {PRICE_OPTIONS.map((opt) => {
                            const active = (filters.price || 'all') === opt.value;
                            return (
                                <button
                                    key={opt.value}
                                    type="button"
                                    onClick={() => navigateWithFilters({ price: opt.value })}
                                    className={`px-3 py-1 rounded-lg text-xs font-medium transition-colors ${
                                        active
                                            ? 'bg-secondary text-secondary-foreground font-semibold'
                                            : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="flex items-center gap-1.5 overflow-x-auto scrollbar-none">
                        {SORT_OPTIONS.map((opt) => {
                            const active = (filters.sort || 'latest') === opt.value;
                            return (
                                <button
                                    key={opt.value}
                                    type="button"
                                    onClick={() => navigateWithFilters({ sort: opt.value })}
                                    className={`px-2.5 py-1 rounded-lg text-xs font-medium whitespace-nowrap transition-colors ${
                                        active
                                            ? 'text-primary bg-primary/10 font-semibold'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {opt.label}
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>

            {/* 录播卡片网格 */}
            <Deferred
                data="replays"
                fallback={
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 sm:gap-x-3 gap-y-5 sm:gap-y-8">
                        {Array.from({ length: 9 }).map((_, index) => (
                            <LiveReplayCardSkeleton key={index} />
                        ))}
                    </div>
                }
            >
                {replays?.data && replays.data.length > 0 ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 sm:gap-x-3 gap-y-5 sm:gap-y-8">
                        {replays.data.map((replay) => (
                            <LiveReplayCard key={replay.id} replay={replay} />
                        ))}
                    </div>
                ) : (
                    <div className="mx-3.5 sm:mx-0 rounded-2xl border border-dashed border-border/80 bg-muted/20 py-16 px-4 text-center">
                        <Radio className="w-10 h-10 mx-auto text-muted-foreground/40 mb-3" />
                        <p className="text-base font-medium text-foreground">暂无符合条件的直播录播</p>
                        <p className="text-sm text-muted-foreground mt-1">
                            可以尝试切换平台或清空搜索关键词再试一次
                        </p>
                    </div>
                )}
            </Deferred>

            {/* 分页 */}
            <div className="flex flex-col items-center justify-center mt-10 mb-12 gap-2 px-3.5 sm:px-0">
                <VideoPagination links={replays?.links} />
            </div>
        </div>
    );
}
