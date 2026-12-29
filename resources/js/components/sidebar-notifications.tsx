import React, { useEffect, useState, useCallback } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    Check,
    CheckCheck,
    ChevronRight,
    Loader2,
    Trash2,
} from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    SidebarGroup,
    SidebarGroupContent,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import {
    formatNotificationRelativeTime,
    getNotificationCategoryMeta,
    getXsrfToken,
    isExternalUrl,
} from '@/lib/notification-utils';
import type { Auth, NotificationItem } from '@/types';

/**
 * 仿 YouTube 通知快捷入口（Sidebar 铃铛 + 最新通知浮层 + 查看全部通知）
 */
export function SidebarNotifications() {
    const page = usePage<{ auth?: Auth }>();
    const user = page.props.auth?.user;
    const sharedUnreadCount = page.props.auth?.unreadNotificationsCount ?? 0;

    const { isMobile, state } = useSidebar();
    const cleanupMobileNav = useMobileNavigation();
    const isCollapsed = state === 'collapsed' && !isMobile;

    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [markingAll, setMarkingAll] = useState(false);
    const [items, setItems] = useState<NotificationItem[]>([]);
    const [unreadCount, setUnreadCount] = useState<number>(sharedUnreadCount);

    // 同步全局共享的未读数
    useEffect(() => {
        setUnreadCount(sharedUnreadCount);
    }, [sharedUnreadCount]);

    const fetchLatest = useCallback(async () => {
        if (!user) return;
        setLoading(true);
        try {
            const response = await fetch('/notifications/latest?limit=8', {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return;
            const result = await response.json();
            if (result?.success && result?.data) {
                setItems(Array.isArray(result.data.items) ? result.data.items : []);
                if (typeof result.data.unread_count === 'number') {
                    setUnreadCount(result.data.unread_count);
                }
            }
        } catch {
            // 静默忽略网络波动
        } finally {
            setLoading(false);
        }
    }, [user]);

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen && !user) {
            cleanupMobileNav();
            router.get('/login', {
                redirect: typeof window !== 'undefined' ? window.location.pathname + window.location.search : '/',
            });
            return;
        }

        setOpen(nextOpen);
        if (nextOpen) {
            fetchLatest();
        }
    };

    const handleMarkRead = async (item: NotificationItem, navigate = false) => {
        if (!item.is_read) {
            // 乐观更新 UI
            setItems((prev) =>
                prev.map((n) => (n.id === item.id ? { ...n, is_read: true } : n))
            );
            setUnreadCount((prev) => Math.max(0, prev - 1));

            try {
                const xsrfToken = getXsrfToken();
                const response = await fetch(`/notifications/${encodeURIComponent(item.id)}/read`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                    },
                });
                const result = await response.json();
                if (typeof result?.unread_count === 'number') {
                    setUnreadCount(result.unread_count);
                }
            } catch {
                // 忽略单条已读同步失败
            }
        }

        if (navigate && item.data?.action_url) {
            const url = item.data.action_url;
            setOpen(false);
            cleanupMobileNav();
            if (isExternalUrl(url)) {
                window.open(url, '_blank', 'noopener,noreferrer');
            } else {
                router.visit(url);
            }
        }
    };

    const handleMarkAllRead = async () => {
        if (unreadCount === 0 || markingAll) return;
        setMarkingAll(true);
        try {
            const xsrfToken = getXsrfToken();
            const response = await fetch('/notifications/mark-all-read', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
            });
            if (response.ok) {
                setItems((prev) => prev.map((n) => ({ ...n, is_read: true })));
                setUnreadCount(0);
                toast.success('已将全部通知标为已读');
                router.reload({ only: ['auth'] });
            }
        } catch {
            toast.error('操作失败，请稍后重试');
        } finally {
            setMarkingAll(false);
        }
    };

    const handleDelete = async (e: React.MouseEvent, item: NotificationItem) => {
        e.stopPropagation();
        setItems((prev) => prev.filter((n) => n.id !== item.id));
        if (!item.is_read) {
            setUnreadCount((prev) => Math.max(0, prev - 1));
        }

        try {
            const xsrfToken = getXsrfToken();
            const response = await fetch(`/notifications/${encodeURIComponent(item.id)}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                },
            });
            const result = await response.json();
            if (typeof result?.unread_count === 'number') {
                setUnreadCount(result.unread_count);
            }
        } catch {
            toast.error('删除失败，请稍后重试');
            fetchLatest();
        }
    };

    const badgeText = unreadCount > 99 ? '99+' : String(unreadCount);

    return (
        <SidebarGroup className="group-data-[collapsible=icon]:p-0 py-0">
            <SidebarGroupContent>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <Popover open={open} onOpenChange={handleOpenChange}>
                            <PopoverTrigger asChild>
                                <SidebarMenuButton
                                    type="button"
                                    className="relative text-neutral-600 hover:text-neutral-800 dark:text-neutral-300 dark:hover:text-neutral-100 cursor-pointer"
                                    tooltip={{ children: unreadCount > 0 ? `通知 (${badgeText} 条未读)` : '通知' }}
                                >
                                    <span className="relative inline-flex items-center justify-center shrink-0">
                                        <Bell className="h-5 w-5" />
                                        {isCollapsed && unreadCount > 0 && (
                                            <span className="absolute -top-1.5 -right-1.5 min-w-[16px] h-4 px-1 rounded-full bg-red-600 text-white text-[10px] font-bold leading-none flex items-center justify-center shadow-xs">
                                                {unreadCount > 9 ? '9+' : unreadCount}
                                            </span>
                                        )}
                                    </span>
                                    <span className="flex-1 truncate">通知</span>
                                    {!isCollapsed && unreadCount > 0 && (
                                        <span className="ml-auto min-w-[20px] h-5 px-1.5 rounded-full bg-red-600 text-white text-[11px] font-bold leading-none flex items-center justify-center tabular-nums shadow-xs">
                                            {badgeText}
                                        </span>
                                    )}
                                </SidebarMenuButton>
                            </PopoverTrigger>

                            <PopoverContent
                                side={isMobile ? 'top' : 'right'}
                                align="end"
                                sideOffset={10}
                                className="w-[340px] sm:w-[400px] p-0 rounded-2xl border border-border/80 bg-popover shadow-2xl overflow-hidden"
                            >
                                {/* 顶栏：模仿 YouTube 通知标题栏 */}
                                <div className="flex items-center justify-between px-4 py-3 border-b border-border/60 bg-popover">
                                    <div className="flex items-center gap-2">
                                        <h3 className="text-[15px] font-semibold text-foreground">通知</h3>
                                        {unreadCount > 0 && (
                                            <span className="px-1.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-600/10 text-red-600 dark:text-red-400">
                                                {badgeText} 未读
                                            </span>
                                        )}
                                    </div>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleMarkAllRead}
                                        disabled={unreadCount === 0 || markingAll}
                                        className="h-7 px-2 text-xs text-muted-foreground hover:text-foreground gap-1 rounded-lg"
                                        title="全部标为已读"
                                    >
                                        {markingAll ? (
                                            <Loader2 className="w-3.5 h-3.5 animate-spin" />
                                        ) : (
                                            <CheckCheck className="w-3.5 h-3.5" />
                                        )}
                                        <span>全部已读</span>
                                    </Button>
                                </div>

                                {/* 通知列表主体 */}
                                <div className="max-h-[420px] overflow-y-auto divide-y divide-border/40">
                                    {loading ? (
                                        <div className="p-4 space-y-4">
                                            {Array.from({ length: 4 }).map((_, idx) => (
                                                <div key={idx} className="flex items-start gap-3 animate-pulse">
                                                    <div className="w-10 h-10 rounded-full bg-muted shrink-0" />
                                                    <div className="flex-1 space-y-2 py-0.5">
                                                        <div className="h-3.5 bg-muted rounded w-3/4" />
                                                        <div className="h-3 bg-muted rounded w-full" />
                                                        <div className="h-2.5 bg-muted rounded w-1/3" />
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    ) : items.length === 0 ? (
                                        <div className="py-14 px-6 flex flex-col items-center justify-center text-center">
                                            <div className="w-14 h-14 rounded-full bg-muted/70 flex items-center justify-center mb-3">
                                                <Bell className="w-7 h-7 text-muted-foreground/50" />
                                            </div>
                                            <p className="text-sm font-medium text-foreground">暂无通知</p>
                                            <p className="text-xs text-muted-foreground mt-1">
                                                收到新的系统公告或账户消息后会显示在这里
                                            </p>
                                        </div>
                                    ) : (
                                        items.map((item) => {
                                            const meta = getNotificationCategoryMeta(
                                                item.data?.category,
                                                item.data?.level,
                                                item.data?.result,
                                            );
                                            const Icon = meta.icon;

                                            return (
                                                <div
                                                    key={item.id}
                                                    role="button"
                                                    tabIndex={0}
                                                    onClick={() => handleMarkRead(item, Boolean(item.data?.action_url))}
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Enter' || e.key === ' ') {
                                                            e.preventDefault();
                                                            handleMarkRead(item, Boolean(item.data?.action_url));
                                                        }
                                                    }}
                                                    className={`group relative flex items-start gap-3 px-4 py-3.5 transition-colors cursor-pointer ${
                                                        item.is_read
                                                            ? 'hover:bg-muted/60 bg-transparent'
                                                            : 'bg-sky-500/[0.04] hover:bg-sky-500/[0.08] dark:bg-sky-500/[0.07] dark:hover:bg-sky-500/[0.12]'
                                                    }`}
                                                >
                                                    {/* 左侧 YouTube 风格未读蓝点 */}
                                                    <span
                                                        className={`mt-4 w-1.5 h-1.5 rounded-full shrink-0 transition-opacity ${
                                                            item.is_read ? 'opacity-0' : 'bg-sky-500 opacity-100'
                                                        }`}
                                                        aria-hidden="true"
                                                    />

                                                    {/* 圆形分类图标头像 */}
                                                    <div
                                                        className={`w-10 h-10 rounded-full shrink-0 flex items-center justify-center ${meta.avatarClass}`}
                                                    >
                                                        <Icon className="w-5 h-5" />
                                                    </div>

                                                    {/* 文案主体 */}
                                                    <div className="flex-1 min-w-0 pr-1">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <p
                                                                className={`text-[13px] leading-snug line-clamp-1 ${
                                                                    item.is_read
                                                                        ? 'font-medium text-foreground/85'
                                                                        : 'font-semibold text-foreground'
                                                                }`}
                                                            >
                                                                {item.data?.title || '系统通知'}
                                                            </p>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground mt-0.5 line-clamp-2 leading-relaxed">
                                                            {item.data?.message || ''}
                                                        </p>
                                                        <div className="flex items-center gap-2 mt-1.5 text-[11px] text-muted-foreground/80">
                                                            <span>{formatNotificationRelativeTime(item.created_at)}</span>
                                                            <span>·</span>
                                                            <span>{meta.label}</span>
                                                            {item.data?.action_url && (
                                                                <span className="ml-auto inline-flex items-center text-primary/90 font-medium">
                                                                    {item.data.action_label || '查看'}
                                                                    <ChevronRight className="w-3 h-3" />
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {/* 悬浮快捷操作 */}
                                                    <div className="absolute top-2 right-2 flex items-center gap-0.5 opacity-0 group-hover:opacity-100 transition-opacity bg-popover/90 backdrop-blur-xs rounded-lg border border-border/50 p-0.5 shadow-xs">
                                                        {!item.is_read && (
                                                            <button
                                                                type="button"
                                                                onClick={(e) => {
                                                                    e.stopPropagation();
                                                                    handleMarkRead(item, false);
                                                                }}
                                                                className="p-1 rounded-md text-muted-foreground hover:text-foreground hover:bg-muted"
                                                                title="标为已读"
                                                            >
                                                                <Check className="w-3.5 h-3.5" />
                                                            </button>
                                                        )}
                                                        <button
                                                            type="button"
                                                            onClick={(e) => handleDelete(e, item)}
                                                            className="p-1 rounded-md text-muted-foreground hover:text-destructive hover:bg-destructive/10"
                                                            title="删除通知"
                                                        >
                                                            <Trash2 className="w-3.5 h-3.5" />
                                                        </button>
                                                    </div>
                                                </div>
                                            );
                                        })
                                    )}
                                </div>

                                {/* 底栏：查看全部通知 */}
                                <div className="border-t border-border/60 bg-muted/20 p-2">
                                    <Button
                                        asChild
                                        variant="ghost"
                                        className="w-full h-9 rounded-xl text-xs font-semibold text-primary hover:bg-primary/10 hover:text-primary gap-1"
                                    >
                                        <Link
                                            href="/notifications"
                                            onClick={() => {
                                                setOpen(false);
                                                cleanupMobileNav();
                                            }}
                                        >
                                            <span>查看全部通知</span>
                                            <ChevronRight className="w-4 h-4" />
                                        </Link>
                                    </Button>
                                </div>
                            </PopoverContent>
                        </Popover>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroupContent>
        </SidebarGroup>
    );
}
