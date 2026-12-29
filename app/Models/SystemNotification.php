<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class SystemNotification extends Model
{
    use HasFactory;

    public const CATEGORY_SYSTEM = 'system';
    public const CATEGORY_FEATURE = 'feature';
    public const CATEGORY_MAINTENANCE = 'maintenance';
    public const CATEGORY_ACTIVITY = 'activity';
    public const CATEGORY_WARNING = 'warning';

    public const LEVEL_INFO = 'info';
    public const LEVEL_SUCCESS = 'success';
    public const LEVEL_WARNING = 'warning';
    public const LEVEL_DANGER = 'danger';

    public const TARGET_ALL = 'all';
    public const TARGET_SELECTED = 'selected';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_DISPATCHING = 'dispatching';
    public const STATUS_SENT = 'sent';

    protected $fillable = [
        'title',
        'content',
        'category',
        'level',
        'target_type',
        'target_user_ids',
        'action_url',
        'action_label',
        'status',
        'recipients_count',
        'created_by',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'target_user_ids' => 'array',
            'recipients_count' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    public static function categoryOptions(): array
    {
        return [
            self::CATEGORY_SYSTEM => '系统公告',
            self::CATEGORY_FEATURE => '功能更新',
            self::CATEGORY_MAINTENANCE => '维护提醒',
            self::CATEGORY_ACTIVITY => '活动通知',
            self::CATEGORY_WARNING => '重要提醒',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function levelOptions(): array
    {
        return [
            self::LEVEL_INFO => '普通消息',
            self::LEVEL_SUCCESS => '好消息 / 成功',
            self::LEVEL_WARNING => '注意 / 警告',
            self::LEVEL_DANGER => '紧急 / 重要',
        ];
    }

    public function categoryLabel(): string
    {
        return self::categoryOptions()[$this->category] ?? '系统公告';
    }

    public function levelLabel(): string
    {
        return self::levelOptions()[$this->level] ?? '普通消息';
    }

    /**
     * 撤回已分发到用户 notifications 表中的对应通知
     */
    public function revokeDeliveredNotifications(): int
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            return DB::table('notifications')
                ->whereRaw("data::jsonb ->> 'system_notification_id' = ?", [(string) $this->id])
                ->delete();
        }

        // MySQL / SQLite 兼容回退
        return DB::table('notifications')
            ->where('data', 'like', '%"system_notification_id":' . $this->id . '%')
            ->delete();
    }
}
