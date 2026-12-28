import React, { useState, useMemo, useEffect, useCallback } from 'react';
import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp, Grid2X2, Maximize2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import type { LiveReplayPreviewItem } from '@/types/live-replay';

interface LiveReplayGridPreviewsProps {
    images?: LiveReplayPreviewItem[] | null;
    initialDisplayCount?: number;
}

export function LiveReplayGridPreviews({
    images,
    initialDisplayCount = 12,
}: LiveReplayGridPreviewsProps) {
    const [isExpanded, setIsExpanded] = useState(false);
    const [isOpen, setIsOpen] = useState(false);
    const [selectedIndex, setSelectedIndex] = useState<number | null>(null);

    const normalizedImages = useMemo(() => {
        if (!Array.isArray(images)) {
            return [];
        }
        return images.filter((item) => item && item.url);
    }, [images]);

    const totalCount = normalizedImages.length;
    const hasMore = totalCount > initialDisplayCount;

    const displayedImages = useMemo(() => {
        if (!hasMore || isExpanded) {
            return normalizedImages;
        }
        return normalizedImages.slice(0, initialDisplayCount);
    }, [normalizedImages, hasMore, isExpanded, initialDisplayCount]);

    const handlePrev = useCallback(() => {
        if (selectedIndex !== null && selectedIndex > 0) {
            setSelectedIndex(selectedIndex - 1);
        }
    }, [selectedIndex]);

    const handleNext = useCallback(() => {
        if (selectedIndex !== null && selectedIndex < totalCount - 1) {
            setSelectedIndex(selectedIndex + 1);
        }
    }, [selectedIndex, totalCount]);

    useEffect(() => {
        if (!isOpen) return;

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                handlePrev();
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                handleNext();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, handlePrev, handleNext]);

    if (totalCount === 0) {
        return (
            <div className="rounded-2xl border border-dashed border-border/80 bg-muted/30 p-8 text-center">
                <Grid2X2 className="w-8 h-8 mx-auto text-muted-foreground/50 mb-2" />
                <p className="text-sm text-muted-foreground">暂无片段宫格缩略图</p>
            </div>
        );
    }

    const currentItem = selectedIndex !== null ? normalizedImages[selectedIndex] : null;
    const currentFullUrl = currentItem ? (currentItem.full_url || currentItem.url) : null;

    return (
        <section className="space-y-4">
            <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    <Grid2X2 className="w-5 h-5 text-primary" />
                    <h2 className="text-base sm:text-lg font-bold text-foreground">视频片段宫格预览</h2>
                    <span className="text-xs text-muted-foreground bg-muted px-2 py-0.5 rounded-full font-medium">
                        共 {totalCount} 个片段
                    </span>
                </div>

                {hasMore && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setIsExpanded((prev) => !prev)}
                        className="h-8 px-2.5 text-xs text-muted-foreground hover:text-foreground gap-1"
                    >
                        {isExpanded ? (
                            <>
                                <span>收起</span>
                                <ChevronUp className="w-3.5 h-3.5" />
                            </>
                        ) : (
                            <>
                                <span>展开全部 ({totalCount})</span>
                                <ChevronDown className="w-3.5 h-3.5" />
                            </>
                        )}
                    </Button>
                )}
            </div>

            {/* 整齐宫格缩略图：移动端 2 列、平板 3 列、桌面端 4 列 */}
            <div className="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5 sm:gap-3">
                {displayedImages.map((item, index) => (
                    <button
                        key={`${item.url}-${index}`}
                        type="button"
                        onClick={() => {
                            setSelectedIndex(index);
                            setIsOpen(true);
                        }}
                        className="group relative aspect-video w-full overflow-hidden rounded-xl bg-muted border border-border/50 text-left transition-all hover:border-primary/50 hover:shadow-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <img
                            src={item.url}
                            alt={item.label || `片段预览 ${index + 1}`}
                            loading="lazy"
                            decoding="async"
                            className="w-full h-full object-cover transition-transform duration-300 group-hover:scale-[1.04]"
                        />

                        {/* 悬浮放大提示层 */}
                        <div className="absolute inset-0 bg-black/0 group-hover:bg-black/25 transition-colors flex items-center justify-center">
                            <span className="opacity-0 group-hover:opacity-100 transition-opacity inline-flex items-center justify-center w-8 h-8 rounded-full bg-black/60 text-white backdrop-blur-xs">
                                <Maximize2 className="w-4 h-4" />
                            </span>
                        </div>

                        {/* 左上角片段序号 */}
                        <span className="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold bg-black/65 text-white/90 backdrop-blur-xs">
                            #{index + 1}
                        </span>

                        {/* 右下角时间点 / 标签 */}
                        {(item.timestamp || item.label) && (
                            <span className="absolute bottom-1.5 right-1.5 max-w-[80%] truncate px-1.5 py-0.5 rounded text-[10px] font-mono font-medium bg-black/75 text-white backdrop-blur-xs">
                                {item.timestamp || item.label}
                            </span>
                        )}
                    </button>
                ))}
            </div>

            {hasMore && !isExpanded && (
                <div className="flex justify-center pt-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setIsExpanded(true)}
                        className="rounded-full px-5 gap-1.5 text-xs"
                    >
                        <span>查看剩余 {totalCount - initialDisplayCount} 个片段缩略图</span>
                        <ChevronDown className="w-3.5 h-3.5" />
                    </Button>
                </div>
            )}

            {/* 高清大图 Lightbox 弹窗 */}
            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogContent className="max-w-4xl lg:max-w-5xl bg-black/95 border-zinc-800 text-white shadow-2xl p-2 sm:p-4">
                    <DialogTitle className="sr-only">片段缩略图大图预览</DialogTitle>

                    <div className="flex items-center justify-between px-2 py-1 text-xs sm:text-sm text-zinc-300">
                        <span className="font-mono">
                            {selectedIndex !== null ? `${selectedIndex + 1} / ${totalCount}` : ''}
                        </span>
                        <span className="truncate max-w-[70%] text-zinc-400">
                            {[currentItem?.timestamp, currentItem?.label].filter(Boolean).join(' · ')}
                        </span>
                    </div>

                    <div className="relative w-full flex items-center justify-center min-h-[38vh] max-h-[82vh] overflow-hidden rounded-lg">
                        {currentFullUrl && (
                            <img
                                key={currentFullUrl}
                                src={currentFullUrl}
                                alt={currentItem?.label || '片段高清预览'}
                                decoding="async"
                                className="w-full h-auto max-h-[80vh] object-contain rounded-md select-none"
                            />
                        )}

                        {selectedIndex !== null && selectedIndex > 0 && (
                            <button
                                type="button"
                                onClick={handlePrev}
                                className="absolute left-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/65 hover:bg-black/90 text-white flex items-center justify-center border border-white/15 transition-colors"
                                aria-label="上一张"
                            >
                                <ChevronLeft className="w-5 h-5" />
                            </button>
                        )}

                        {selectedIndex !== null && selectedIndex < totalCount - 1 && (
                            <button
                                type="button"
                                onClick={handleNext}
                                className="absolute right-2 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-black/65 hover:bg-black/90 text-white flex items-center justify-center border border-white/15 transition-colors"
                                aria-label="下一张"
                            >
                                <ChevronRight className="w-5 h-5" />
                            </button>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </section>
    );
}
