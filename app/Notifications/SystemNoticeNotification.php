<?php

namespace App\Notifications;

use App\Models\SystemNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SystemNoticeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public SystemNotification $systemNotification,
        public string $senderName = '官方团队',
    ) {
    }

    /**
     * 仅投递站内数据库通知
     *
     * @return string[]
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * 统一站内通知 JSON 结构，与 WalletRechargeNotification 对齐
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'system_notification_id' => (int) $this->systemNotification->id,
            'category' => $this->systemNotification->category,
            'level' => $this->systemNotification->level,
            'title' => $this->systemNotification->title,
            'message' => $this->systemNotification->content,
            'action_url' => $this->systemNotification->action_url ?: null,
            'action_label' => $this->systemNotification->action_label ?: null,
            'sender_name' => $this->senderName,
        ];
    }
}
