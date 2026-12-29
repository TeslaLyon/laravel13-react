<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    /**
     * 全部通知中心页面（仿 YouTube 通知流）
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tab = (string) $request->input('tab', 'all');

        $query = $user->notifications()->latest('created_at');

        if ($tab === 'unread') {
            $query->whereNull('read_at');
        } elseif (in_array($tab, ['system', 'feature', 'maintenance', 'activity', 'warning', 'wallet_recharge'], true)) {
            if (DB::getDriverName() === 'pgsql') {
                $query->whereRaw("data::jsonb ->> 'category' = ?", [$tab]);
            } else {
                $query->where('data', 'like', '%"category":"' . $tab . '"%');
            }
        } else {
            $tab = 'all';
        }

        $notifications = $query
            ->paginate(20)
            ->withQueryString()
            ->through(fn (DatabaseNotification $n) => $this->transformNotification($n));

        $unreadCount = (int) $user->unreadNotifications()->count();

        return Inertia::render('notifications/index', [
            'breadcrumbs' => [
                ['title' => '首页', 'href' => route('home')],
                ['title' => '全部通知', 'href' => null],
            ],
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'activeTab' => $tab,
        ]);
    }

    /**
     * 获取最新几条通知（供 Sidebar 快捷通知浮层实时拉取）
     */
    public function latest(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $limit = max(1, min(20, (int) $request->input('limit', 8)));

        $items = $user->notifications()
            ->latest('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (DatabaseNotification $n) => $this->transformNotification($n))
            ->values()
            ->all();

        $unreadCount = (int) $user->unreadNotifications()->count();

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    /**
     * 标记指定站内通知为已读
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $notification = $user->notifications()->where('id', $id)->first();
        if ($notification && is_null($notification->read_at)) {
            $notification->markAsRead();
        }

        return response()->json([
            'success' => true,
            'unread_count' => (int) $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * 标记所有未读站内通知为已读
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'success' => true,
            'unread_count' => 0,
        ]);
    }

    /**
     * 删除指定站内通知
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false], 401);
        }

        $user->notifications()->where('id', $id)->delete();

        return response()->json([
            'success' => true,
            'unread_count' => (int) $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * 统一通知输出结构
     *
     * @return array<string, mixed>
     */
    protected function transformNotification(DatabaseNotification $n): array
    {
        return [
            'id' => $n->id,
            'type' => $n->type,
            'data' => is_array($n->data) ? $n->data : [],
            'is_read' => !is_null($n->read_at),
            'read_at' => $n->read_at?->toISOString(),
            'created_at' => $n->created_at?->toISOString(),
        ];
    }
}
