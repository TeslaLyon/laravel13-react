import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import {
    Bell,
    Check,
    CheckCheck,
    ExternalLink,
    Loader2,
    Trash2,
} from 'lucide-react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { VideoPagination } from '@/components/VideoPagination';
import {
    formatNotificationRelativeTime,
    getNotificationCategoryMeta,
    getXsrfToken,
    isExternalUrl,
} from '@/lib/notification-utils';
import type { NotificationItem } from '@/types';
import type { PaginatedResponse } from '@/types/video';

interface NotificationsIndexProps {
    notifications: PaginatedResponse<NotificationItem>;
    unreadCount: number;
    activeTab: string;
}

const FILTER_TABS = [
    { key: 'all', label: '全部' },
    { key: 'unread', label: '未读' },
    { key: 'system', label: '系统公告' },
    { key: 'feature', label: '功能更新' },
    { key: 'maintenance', label: '维护提醒' },
    { key: 'activity', label: '活动通知' },
    { key: 'warning', label: '重要提醒' },
    { key: 'wallet_recharge', label: '充值与财务' },
];

export default function NotificationsIndex({
    notifications,
    unreadCount: initialUnreadCount,
    activeTab,
}: NotificationsIndexProps) {
    const [items, setItems] = useState<NotificationItem[]>(notifications.data || []);
    const [unreadCount, setUnreadCount] = useState<number>(initialUnreadCount);
    const [markingAll, setMarkingAll] = useState(false);

    // 当 Inertia 切换 Tab 或翻页时同步最新 props
    React.useEffect(() => {
        setItems(notifications.data || []);
    }, [notifications.data]);

    React.useEffect(() => {
        setUnreadCount(initialUnreadCount);
    }, [initialUnreadCount]);

    const handleTabChange = (tabKey: string) => {
        router.get(
            '/notifications',
            tabKey === 'all' ? {} : { tab: tabKey },
            { preserveScroll: true }
        );
    };

    const handleMarkRead = async (item: NotificationItem) => {
        if (item.is_read) return;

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
            router.reload({ only: ['auth'] });
        } catch {
            toast.error('操作失败，请稍后重试');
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

    const handleDelete = async (item: NotificationItem) => {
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
            toast.success('已删除该通知');
            router.reload({ only: ['auth'] });
        } catch {
            toast.error('删除失败，请稍后重试');
            router.reload();
        }
    };

    return (
        <div className="container mx-auto max-w-3xl px-3.5 sm:px-6 py-6 sm:py-8 pb-24">
            <Head title="全部通知" />

            {/* 顶部标题栏 */}
            <div className="flex flex-wrap items-center justify-between gap-3 mb-5">
                <div className="flex items-center gap-3">
                    <div className="w-10 h-10 rounded-full bg-primary/10 text-primary flex items-center justify-center shrink-0">
                        <Bell className="w-5 h-5" />
                    </div>
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-foreground">
                                全部通知
                            </h1>
                            {unreadCount > 0 && (
                                <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-600 text-white tabular-nums">
                                    {unreadCount > 99 ? '99+' : unreadCount} 条未读
                                </span>
                            )}
                        </div>
                        <p className="text-xs sm:text-sm text-muted-foreground mt-0.5">
                            查看平台公告、功能更新及账户消息记录
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={handleMarkAllRead}
                    disabled={unreadCount === 0 || markingAll}
                    className="rounded-full gap-1.5"
                >
                    {markingAll ? (
                        <Loader2 className="w-4 h-4 animate-spin" />
                    ) : (
                        <CheckCheck className="w-4 h-4" />
                    )}
                    <span>全部标为已读</span>
                </Button>
            </div>

            {/* 分类筛选 Pills */}
            <div className="flex items-center gap-2 overflow-x-auto pb-3 mb-4 border-b border-border/60 scrollbar-none">
                {FILTER_TABS.map((tab) => {
                    const active = activeTab === tab.key;
                    return (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => handleTabChange(tab.key)}
                            className={`px-3.5 py-1.5 rounded-xl text-xs sm:text-sm font-medium whitespace-nowrap shrink-0 transition-all ${
                                active
                                    ? 'bg-primary text-primary-foreground shadow-xs'
                                    : 'bg-muted hover:bg-muted/80 text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </div>

            {/* 通知列表 */}
            {items.length === 0 ? (
                <div className="rounded-2xl border border-dashed border-border/80 bg-muted/20 py-20 px-4 text-center">
                    <div className="w-16 h-16 rounded-full bg-muted/80 flex items-center justify-center mx-auto mb-3">
                        <Bell className="w-8 h-8 text-muted-foreground/45" />
                    </div>
                    <p className="text-base font-medium text-foreground">
                        {activeTab === 'unread' ? '太棒了，没有未读通知' : '暂无通知消息'}
                    </p>
                    <p className="text-sm text-muted-foreground mt-1">
                        新的系统公告或账户提醒会第一时间出现在这里
                    </p>
                </div>
            ) : (
                <div className="rounded-2xl border border-border/70 bg-card divide-y divide-border/50 overflow-hidden shadow-xs">
                    {items.map((item) => {
                        const meta = getNotificationCategoryMeta(
                            item.data?.category,
                            item.data?.level,
                            item.data?.result,
                        );
                        const Icon = meta.icon;
                        const actionUrl = item.data?.action_url;

                        return (
                            <div
                                key={item.id}
                                className={`flex items-start gap-3.5 p-4 sm:p-5 transition-colors ${
                                    item.is_read
                                        ? 'hover:bg-muted/40'
                                        : 'bg-sky-500/[0.04] hover:bg-sky-500/[0.07] dark:bg-sky-500/[0.07] dark:hover:bg-sky-500/[0.11]'
                                }`}
                            >
                                {/* 左侧未读圆点 */}
                                <span
                                    className={`mt-4 w-2 h-2 rounded-full shrink-0 transition-opacity ${
                                        item.is_read ? 'opacity-0' : 'bg-sky-500 opacity-100'
                                    }`}
                                    aria-hidden="true"
                                />

                                {/* 分类圆形图标 */}
                                <div
                                    className={`w-11 h-11 rounded-full shrink-0 flex items-center justify-center ${meta.avatarClass}`}
                                >
                                    <Icon className="w-5 h-5" />
                                </div>

                                {/* 通知正文 */}
                                <div className="flex-1 min-w-0 space-y-1.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2
                                            className={`text-sm sm:text-[15px] leading-snug ${
                                                item.is_read
                                                    ? 'font-medium text-foreground/85'
                                                    : 'font-bold text-foreground'
                                            }`}
                                        >
                                            {item.data?.title || '系统通知'}
                                        </h2>
                                        <Badge variant="outline" className={`text-[10px] px-1.5 py-0 h-5 ${meta.badgeClass}`}>
                                            {meta.label}
                                        </Badge>
                                    </div>

                                    <p className="text-sm text-muted-foreground whitespace-pre-line leading-relaxed break-words">
                                        {item.data?.message || ''}
                                    </p>

                                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1.5">
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground/80">
                                            <span>{formatNotificationRelativeTime(item.created_at)}</span>
                                            {item.data?.sender_name && (
                                                <>
                                                    <span>·</span>
                                                    <span>{item.data.sender_name}</span>
                                                </>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-1.5">
                                            {actionUrl && (
                                                isExternalUrl(actionUrl) ? (
                                                    <Button
                                                        asChild
                                                        variant="secondary"
                                                        size="sm"
                                                        className="h-7 px-3 rounded-full text-xs gap-1"
                                                        onClick={() => handleMarkRead(item)}
                                                    >
                                                        <a href={actionUrl} target="_blank" rel="noopener noreferrer">
                                                            <span>{item.data?.action_label || '立即查看'}</span>
                                                            <ExternalLink className="w-3 h-3" />
                                                        </a>
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        asChild
                                                        variant="secondary"
                                                        size="sm"
                                                        className="h-7 px-3 rounded-full text-xs"
                                                        onClick={() => handleMarkRead(item)}
                                                    >
                                                        <Link href={actionUrl}>
                                                            {item.data?.action_label || '立即查看'}
                                                        </Link>
                                                    </Button>
                                                )
                                            )}

                                            {!item.is_read && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => handleMarkRead(item)}
                                                    className="h-7 px-2 rounded-lg text-xs text-muted-foreground hover:text-foreground gap-1"
                                                >
                                                    <Check className="w-3.5 h-3.5" />
                                                    <span>已读</span>
                                                </Button>
                                            )}

                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => handleDelete(item)}
                                                className="h-7 w-7 rounded-lg text-muted-foreground hover:text-destructive hover:bg-destructive/10"
                                                title="删除此通知"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}

            {/* 分页 */}
            <div className="flex justify-center mt-8">
                <VideoPagination links={notifications.links} />
            </div>
        </div>
    );
}
