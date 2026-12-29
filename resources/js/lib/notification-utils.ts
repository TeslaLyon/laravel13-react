import dayjs from 'dayjs';
import {
    AlertTriangle,
    Gift,
    Megaphone,
    Sparkles,
    Wallet,
    Wrench,
    type LucideIcon,
} from 'lucide-react';

export interface NotificationCategoryMeta {
    label: string;
    icon: LucideIcon;
    avatarClass: string;
    badgeClass: string;
}

export function getXsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : null;
}

export function getNotificationCategoryMeta(
    category?: string,
    level?: string,
    result?: string,
): NotificationCategoryMeta {
    if (category === 'wallet_recharge') {
        if (result === 'rejected') {
            return {
                label: '充值与财务',
                icon: Wallet,
                avatarClass: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
                badgeClass: 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20',
            };
        }
        return {
            label: '充值与财务',
            icon: Wallet,
            avatarClass: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
            badgeClass: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/20',
        };
    }

    if (category === 'feature') {
        return {
            label: '功能更新',
            icon: Sparkles,
            avatarClass: 'bg-sky-500/15 text-sky-600 dark:text-sky-400',
            badgeClass: 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border-sky-500/20',
        };
    }

    if (category === 'maintenance') {
        return {
            label: '维护提醒',
            icon: Wrench,
            avatarClass: 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
            badgeClass: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/20',
        };
    }

    if (category === 'activity') {
        return {
            label: '活动通知',
            icon: Gift,
            avatarClass: 'bg-purple-500/15 text-purple-600 dark:text-purple-400',
            badgeClass: 'bg-purple-500/10 text-purple-600 dark:text-purple-400 border-purple-500/20',
        };
    }

    if (category === 'warning' || level === 'danger') {
        return {
            label: '重要提醒',
            icon: AlertTriangle,
            avatarClass: 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
            badgeClass: 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20',
        };
    }

    return {
        label: '系统公告',
        icon: Megaphone,
        avatarClass: 'bg-primary/10 text-primary',
        badgeClass: 'bg-primary/10 text-primary border-primary/20',
    };
}

export function formatNotificationRelativeTime(dateStr?: string | null): string {
    if (!dateStr) return '';
    const d = dayjs(dateStr);
    if (!d.isValid()) return '';
    return d.fromNow().replace(/\s+/g, '');
}

export function isExternalUrl(url?: string | null): boolean {
    if (!url) return false;
    return url.startsWith('http://') || url.startsWith('https://');
}
