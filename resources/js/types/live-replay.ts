export interface LiveReplayStreamer {
    id: number;
    name: string;
    slug: string;
    avatar?: string | null;
    platform: string;
    platform_user_id?: string | null;
    room_url?: string | null;
}

export interface LiveReplayTag {
    id: number;
    name: string;
    slug: string;
    count?: number;
}

export interface LiveReplayPreviewItem {
    url: string;
    full_url?: string | null;
    timestamp?: string | null;
    label?: string | null;
}

export interface LiveReplayPaymentMethod {
    id: 'wallet' | 'alipay' | 'wechat' | string;
    name: string;
    description: string;
    enabled: boolean;
    coming_soon?: boolean;
    recommended?: boolean;
}

export interface LiveReplayListItem {
    id: number;
    title: string;
    slug: string;
    streamer_id?: number | null;
    streamer_name: string;
    streamer_avatar?: string | null;
    platform?: string | null;
    streamer?: LiveReplayStreamer | null;
    cover_img?: string | null;
    preview_count: number;
    duration_seconds: number;
    duration_formatted: string;
    resolution?: string | null;
    file_size?: string | null;
    recorded_at?: string | null;
    created_at?: string | null;
    price: number;                 // 单位：分（100 分 = 1 纸巾）
    original_price?: number | null;
    is_free: boolean;
    has_discount: boolean;
    views_count: number;
    sales_count: number;
    is_unlocked: boolean;
    tags?: LiveReplayTag[];
}

export interface LiveReplayDetail extends LiveReplayListItem {
    preview_grid: LiveReplayPreviewItem[];
    description?: string | null;
    delivery_type: string;
    delivery_type_label: string;
    delivery_summary?: string | null;
    delivery_content?: string | null;
    has_purchased: boolean;
    purchased_order_no?: string | null;
    purchased_at?: string | null;
}

export interface LiveReplayFilters {
    q: string;
    platform: string;
    streamer: string;
    tag: string;
    price: string;
    sort: string;
}

export function formatTissues(cents: number): string {
    if (!cents || cents <= 0) {
        return '免费';
    }
    const val = cents / 100;
    return Number.isInteger(val) ? `${val}` : val.toFixed(2).replace(/\.?0+$/, '');
}
