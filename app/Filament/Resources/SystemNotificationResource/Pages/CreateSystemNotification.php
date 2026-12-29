<?php

namespace App\Filament\Resources\SystemNotificationResource\Pages;

use App\Filament\Resources\SystemNotificationResource;
use App\Jobs\DispatchSystemNotificationJob;
use App\Models\SystemNotification;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateSystemNotification extends CreateRecord
{
    protected static string $resource = SystemNotificationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = Auth::id();
        $data['status'] = SystemNotification::STATUS_DISPATCHING;
        $data['recipients_count'] = 0;

        if (($data['target_type'] ?? SystemNotification::TARGET_ALL) === SystemNotification::TARGET_ALL) {
            $data['target_user_ids'] = null;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        DispatchSystemNotificationJob::dispatch($this->record->id);

        Notification::make()
            ->title('系统通知已提交发送')
            ->body('后台队列正在向目标用户推送通知，稍后刷新列表即可看到送达人数。')
            ->success()
            ->send();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
