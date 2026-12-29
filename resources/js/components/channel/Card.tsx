import React, { useState, useEffect } from 'react';
import {
    MoreVertical,
    Clapperboard,
    Image as ImageIcon,
    Link2,
    UserPlus,
    UserMinus,
    Loader2
} from "lucide-react";
import { Button } from "@/components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
    BottomSheet,
    BottomSheetContent,
    BottomSheetItem,
} from "@/components/ui/bottom-sheet";
import { useIsMobile } from "@/hooks/use-mobile";
import { Channel } from "@/types/channel";
import { Skeleton } from "@/components/ui/skeleton";
import { useHttp, Link } from '@inertiajs/react';
import { toast } from 'sonner';
import { show } from '@/actions/App/Http/Controllers/ChannelController';
import { getCardHoverColor } from "@/lib/utils";

// 🌟 1. 引入权限拦截 Hook
import { useRequireAuth } from '@/components/require-auth-provider';

export interface StudioItem {
    id: string;
    name: string;
    logo: string;
    videoCount: string | number;
    imageCount: string | number;
    linkCount: string | number;
}

interface SubscribeResponse {
    is_subscribed: boolean;
    message: string;
}

const actorTags = [
    { label: "热门", style: "bg-orange-500/15 text-orange-600 dark:text-orange-400" },
    { label: "新人", style: "bg-green-500/15 text-green-600 dark:text-green-400" },
    { label: "高分", style: "bg-blue-500/15 text-blue-600 dark:text-blue-400" }
];

export default function StudioCard({ studio }: { studio: Channel & any }) {
    const isMobile = useIsMobile();
    const hoverBgStyle = getCardHoverColor(studio.id);
    const [isOpen, setIsOpen] = useState(false);
    const [isFollowing, setIsFollowing] = useState(false);
    const { get, processing: isGetting } = useHttp();
    const { post, processing: isPosting } = useHttp();

    // 🌟 2. 初始化权限拦截器
    const { requireAuth } = useRequireAuth();

    // 🌟 3. 接管下拉菜单打开状态，加入 requireAuth 拦截
    const handleOpenChange = (open: boolean) => {
        if (open) {
            requireAuth(() => {
                setIsOpen(true);
            });
        } else {
            setIsOpen(false);
        }
    };

    // 监听菜单打开状态，请求后端接口获取关注状态
    useEffect(() => {
        if (isOpen) {
            const fetchFollowStatus = async () => {
                if (isGetting) return;
                get(`/channels/${studio.id}/${studio.slug}/subscribe-status`, {
                    onSuccess: (response: unknown) => {
                        const subscribeResponse = response as SubscribeResponse;
                        setIsFollowing(subscribeResponse.is_subscribed);
                    },
                    onError: () => {
                        toast.error('刷新页面后重试');
                    }
                });
            };

            fetchFollowStatus();
        }
    }, [isOpen, studio.id]);

    // 🌟 4. 处理点击关注/取消关注事件（加入 requireAuth 拦截）
    const handleToggleFollow = async () => {
        if (isPosting) return;

        requireAuth(() => {
            post(`/channels/${studio.id}/${studio.slug}/subscribe`, {
                onSuccess: (response: unknown) => {
                    const subscribeResponse = response as SubscribeResponse;
                    toast.success(subscribeResponse.message);
                    setIsFollowing(subscribeResponse.is_subscribed);
                },
                onError: () => {
                    toast.error('刷新页面后重试');
                }
            });
        });
    };

    return (
        <div className="group relative flex flex-col gap-1 cursor-pointer z-0 w-full mt-3">
            {/* 核心层：向外扩张的绝对定位背景框 */}
            <div className={`absolute -inset-3 rounded-2xl border border-transparent opacity-0 transition-opacity duration-200 group-hover:opacity-100 -z-10 ${hoverBgStyle}`}></div>

            {/* 顶部图片区域 */}
            <div className="relative w-full aspect-square rounded-xl overflow-hidden bg-muted">
                <img
                    src={studio.logo}
                    alt={studio.name}
                    className="w-full h-full object-cover group-hover:scale-[1.02] transition-transform duration-300"
                />
            </div>

            {/* 底部信息区域 */}
            <div className="flex flex-col px-1 mt-2 gap-2.5">
                {/* 标题与菜单组合行 */}
                <div className="flex items-center justify-between gap-2 w-full min-h-[36px]">
                    <h3 className="text-[16px] font-semibold leading-tight line-clamp-1 text-foreground group-hover:text-primary transition-colors flex-1 min-w-0">
                        {studio.name}
                    </h3>

                    {/* 🌟 5. 下拉菜单 open / onOpenChange 绑定 */}
                    {isMobile ? (
                        <>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="h-9 w-9 shrink-0 text-muted-foreground hover:text-foreground opacity-100 transition-all rounded-full shadow-none cursor-pointer"
                                onClick={(e) => {
                                    e.stopPropagation();
                                    handleOpenChange(true);
                                }}
                            >
                                <MoreVertical className="w-5 h-5" />
                            </Button>

                            <BottomSheet open={isOpen} onOpenChange={handleOpenChange}>
                                <BottomSheetContent title={studio.name} onClick={(e) => e.stopPropagation()}>
                                    {isGetting ? (
                                        <div className="flex items-center gap-4 px-4 py-3">
                                            <Skeleton className="h-5 w-5 rounded-full" />
                                            <Skeleton className="h-5 w-24 rounded-md" />
                                        </div>
                                    ) : (
                                        <div className="flex flex-col py-1">
                                            <BottomSheetItem
                                                disabled={isPosting}
                                                icon={
                                                    isPosting ? (
                                                        <Loader2 className="w-5 h-5 animate-spin text-muted-foreground" />
                                                    ) : isFollowing ? (
                                                        <UserMinus className="w-5 h-5 text-muted-foreground" />
                                                    ) : (
                                                        <UserPlus className="w-5 h-5 text-primary" />
                                                    )
                                                }
                                                onClick={(e) => {
                                                    e.preventDefault();
                                                    e.stopPropagation();
                                                    setIsOpen(false);
                                                    handleToggleFollow();
                                                }}
                                            >
                                                {isPosting ? '处理中...' : isFollowing ? '取消关注' : '关注频道'}
                                            </BottomSheetItem>
                                        </div>
                                    )}
                                </BottomSheetContent>
                            </BottomSheet>
                        </>
                    ) : (
                        <DropdownMenu open={isOpen} onOpenChange={handleOpenChange}>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="h-9 w-9 shrink-0 text-muted-foreground hover:text-foreground hover:bg-foreground/10 data-[state=open]:bg-foreground/10 opacity-0 group-hover:opacity-100 data-[state=open]:opacity-100 transition-all rounded-full shadow-none cursor-pointer"
                                    onClick={(e) => e.stopPropagation()}
                                >
                                    <MoreVertical className="w-5 h-5" />
                                </Button>
                            </DropdownMenuTrigger>

                            <DropdownMenuContent
                                align="end"
                                className="w-64 rounded-xl shadow-lg p-2"
                                onClick={(e) => e.stopPropagation()}
                            >
                                {isGetting ? (
                                    <div className="px-1 py-0.5">
                                        <Skeleton className="h-9 w-full rounded-lg bg-muted/60" />
                                    </div>
                                ) : (
                                    <DropdownMenuItem
                                        className="gap-3 py-2.5 cursor-pointer rounded-lg text-foreground hover:bg-muted"
                                        onSelect={(e) => {
                                            e.preventDefault();
                                            handleToggleFollow();
                                        }}
                                    >
                                        {isPosting ? (
                                            <>
                                                <Loader2 className="w-[18px] h-[18px] animate-spin text-muted-foreground" />
                                                <span className="text-[15px]">处理中...</span>
                                            </>
                                        ) : isFollowing ? (
                                            <>
                                                <UserMinus className="w-[18px] h-[18px] text-muted-foreground" />
                                                <span className="text-[15px]">取消关注</span>
                                            </>
                                        ) : (
                                            <>
                                                <UserPlus className="w-[18px] h-[18px]" />
                                                <span className="text-[15px]">关注</span>
                                            </>
                                        )}
                                    </DropdownMenuItem>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-1.5">
                    {actorTags.map((tag, idx) => (
                        <span
                            key={idx}
                            className={`px-2 py-0.5 rounded-md text-[11px] font-medium tracking-wide ${tag.style}`}
                        >
                            {tag.label}
                        </span>
                    ))}
                </div>

                {/* 底部数据统计卡片项 */}
                <div className="flex items-center gap-2 justify-between w-full mt-1">
                    <Link
                        href={show({ channel: studio.id, slug: studio.slug })}
                        className="flex-1 flex justify-center items-center gap-1.5 px-2 py-1.5 rounded-lg bg-muted/70 hover:bg-primary hover:text-primary-foreground text-muted-foreground transition-all duration-200 group/btn"
                    >
                        <Clapperboard className="w-4 h-4 group-hover/btn:scale-110 transition-transform" />
                        <span className="text-xs font-semibold">{studio.videoCount || 878}</span>
                    </Link>

                    <Link
                        href={show({ channel: studio.id, slug: studio.slug })}
                        className="flex-1 flex justify-center items-center gap-1.5 px-2 py-1.5 rounded-lg bg-muted/70 hover:bg-primary hover:text-primary-foreground text-muted-foreground transition-all duration-200 group/btn"
                    >
                        <ImageIcon className="w-4 h-4 group-hover/btn:scale-110 transition-transform" />
                        <span className="text-xs font-semibold">{studio.imageCount || 56}</span>
                    </Link>

                    <Link
                        href={show({ channel: studio.id, slug: studio.slug })}
                        className="flex-1 flex justify-center items-center gap-1.5 px-2 py-1.5 rounded-lg bg-muted/70 hover:bg-primary hover:text-primary-foreground text-muted-foreground transition-all duration-200 group/btn"
                    >
                        <Link2 className="w-4 h-4 group-hover/btn:scale-110 transition-transform" />
                        <span className="text-xs font-semibold">{studio.linkCount || 43}</span>
                    </Link>
                </div>
            </div>
        </div>
    );
}
