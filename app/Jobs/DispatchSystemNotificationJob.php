<?php

namespace App\Jobs;

use App\Models\SystemNotification;
use App\Models\User;
use App\Notifications\SystemNoticeNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class DispatchSystemNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public int $systemNotificationId,
    ) {
    }

    public function handle(): void
    {
        $notice = SystemNotification::query()->with('creator:id,name,nickname')->find($this->systemNotificationId);
        if (!$notice) {
            return;
        }

        $senderName = $notice->creator?->nickname ?: $notice->creator?->name ?: '官方团队';
        $notification = new SystemNoticeNotification($notice, $senderName);

        $query = User::query()->select(['id']);
        if ($notice->target_type === SystemNotification::TARGET_SELECTED) {
            $ids = array_values(array_filter(array_map('intval', (array) $notice->target_user_ids)));
            if (empty($ids)) {
                $notice->update([
                    'status' => SystemNotification::STATUS_SENT,
                    'recipients_count' => 0,
                    'sent_at' => now(),
                ]);
                return;
            }
            $query->whereIn('id', $ids);
        }

        $sentCount = 0;

        $query->chunkById(500, function ($users) use ($notification, &$sentCount) {
            Notification::send($users, $notification);
            $sentCount += $users->count();
        });

        $notice->update([
            'status' => SystemNotification::STATUS_SENT,
            'recipients_count' => $sentCount,
            'sent_at' => now(),
        ]);

        Log::info("系统通知已发送 [ID: {$notice->id}, 标题: {$notice->title}, 送达: {$sentCount} 人]");
    }
}
