import { useEffect, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import type { Auth, UnreadNotification } from '@/types';

const SHOWN_TOAST_STORAGE_KEY = 'smzdk_shown_toast_notification_ids';

function loadShownIds(): Set<string> {
    if (typeof window === 'undefined') {
        return new Set();
    }
    try {
        const raw = window.sessionStorage.getItem(SHOWN_TOAST_STORAGE_KEY);
        if (!raw) return new Set();
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? new Set(parsed) : new Set();
    } catch {
        return new Set();
    }
}

function saveShownIds(ids: Set<string>): void {
    if (typeof window === 'undefined') return;
    try {
        const trimmed = Array.from(ids).slice(-50);
        window.sessionStorage.setItem(SHOWN_TOAST_STORAGE_KEY, JSON.stringify(trimmed));
    } catch {
        // 忽略存储配额错误
    }
}

/**
 * 全局站内未读通知 Toast 监听器
 * - 依托 Inertia 全局共享 Props，无需长连接
 * - 仅针对充值到账/驳回等高优先级即时消息弹出 Toast，并保留未读状态供用户在侧边栏「通知」浮层中查阅
 */
export function GlobalNotificationListener() {
    const page = usePage<{ auth?: Auth }>();
    const unreadNotifications = page.props.auth?.unreadNotifications;
    const shownIdsRef = useRef<Set<string> | null>(null);

    useEffect(() => {
        if (!Array.isArray(unreadNotifications) || unreadNotifications.length === 0) {
            return;
        }

        if (shownIdsRef.current === null) {
            shownIdsRef.current = loadShownIds();
        }

        let hasApprovedWalletNotice = false;
        let hasNewShown = false;

        unreadNotifications.forEach((notice: UnreadNotification) => {
            if (!notice?.id || shownIdsRef.current!.has(notice.id)) {
                return;
            }

            const data = notice.data || {};
            // 仅高优先级的充值到账/驳回通知自动弹出 Toast；普通系统公告留在侧边栏通知中心角标提醒
            if (data.category !== 'wallet_recharge') {
                return;
            }

            shownIdsRef.current!.add(notice.id);
            hasNewShown = true;

            const title = data.title || '充值通知';
            const message = data.message || '';
            const actionUrl = data.action_url || '/wallet';

            if (data.result === 'rejected') {
                toast.error(title, {
                    description: message,
                    duration: 8000,
                    action: {
                        label: '查看钱包',
                        onClick: () => router.visit(actionUrl),
                    },
                });
            } else {
                hasApprovedWalletNotice = true;
                toast.success(title, {
                    description: message,
                    duration: 8000,
                    action: {
                        label: '前往钱包',
                        onClick: () => router.visit(actionUrl),
                    },
                });
            }
        });

        if (hasNewShown) {
            saveShownIds(shownIdsRef.current);
        }

        // 若用户当前恰好处于钱包页面且收到到账通知，自动局部刷新余额和流水
        if (hasApprovedWalletNotice && typeof window !== 'undefined' && window.location.pathname.startsWith('/wallet')) {
            router.reload({ only: ['wallet', 'transactions'] });
        }
    }, [unreadNotifications]);

    return null;
}
