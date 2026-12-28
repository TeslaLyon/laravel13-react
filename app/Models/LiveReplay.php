<?php

namespace App\Models;

use App\Enums\LiveReplayOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LiveReplay extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_OFFLINE = 0; // 下架
    public const STATUS_ACTIVE = 1;  // 上架

    protected $guarded = [];

    /**
     * 安全防线：默认序列化中强制隐藏私密交付内容（下载链接/提取码/解压密码/播放地址）
     */
    protected $hidden = [
        'delivery_content',
    ];

    protected function casts(): array
    {
        return [
            'preview_grid' => 'array',
            'duration_seconds' => 'integer',
            'price' => 'integer',
            'original_price' => 'integer',
            'recorded_at' => 'datetime',
            'status' => 'integer',
            'views_count' => 'integer',
            'sales_count' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (LiveReplay $replay) {
            if (empty($replay->slug)) {
                $generated = Str::slug($replay->title);
                $replay->slug = $generated !== '' ? $generated : 'replay-' . Str::lower(Str::random(8));
            }
        });
    }

    // ==================== 关联关系 ====================

    public function orders(): HasMany
    {
        return $this->hasMany(LiveReplayOrder::class);
    }

    public function paidOrders(): HasMany
    {
        return $this->hasMany(LiveReplayOrder::class)
            ->where('status', LiveReplayOrderStatus::PAID->value);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'live_replay_tag')
            ->withTimestamps();
    }

    // ==================== 查询作用域 ====================

    public function scopeOnSale(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeLatestRecorded(Builder $query): Builder
    {
        return $query->orderByDesc('sort_order')
            ->orderByRaw('COALESCE(live_replays.recorded_at, live_replays.created_at) DESC')
            ->orderByDesc('live_replays.id');
    }

    // ==================== 访问器与辅助方法 ====================

    protected function slug(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => !empty($value) ? $value : (string) ($this->id ?? 'replay')
        );
    }

    protected function durationFormatted(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                $seconds = max(0, (int) $this->duration_seconds);
                if ($seconds === 0) {
                    return '';
                }

                $hours = intdiv($seconds, 3600);
                $minutes = intdiv($seconds % 3600, 60);
                $secs = $seconds % 60;

                if ($hours > 0) {
                    return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
                }

                return sprintf('%02d:%02d', $minutes, $secs);
            }
        );
    }

    public function isFree(): bool
    {
        return (int) $this->price <= 0;
    }

    public function hasDiscount(): bool
    {
        return $this->original_price !== null
            && (int) $this->original_price > (int) $this->price;
    }

    /**
     * 规范化片段宫格缩略图数据，兼容纯 URL 字符串数组与对象数组
     *
     * @return array<int, array{url: string, full_url: ?string, timestamp: ?string, label: ?string}>
     */
    public function normalizedPreviewGrid(): array
    {
        $items = $this->preview_grid;
        if (!is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $trimmed = trim($item);
                $result[] = [
                    'url' => $trimmed,
                    'full_url' => $trimmed,
                    'timestamp' => null,
                    'label' => null,
                ];
            } elseif (is_array($item) && !empty($item['url'])) {
                $url = trim((string) $item['url']);
                if ($url === '') {
                    continue;
                }
                $fullUrl = !empty($item['full_url']) ? trim((string) $item['full_url']) : $url;
                $result[] = [
                    'url' => $url,
                    'full_url' => $fullUrl,
                    'timestamp' => !empty($item['timestamp']) ? trim((string) $item['timestamp']) : null,
                    'label' => !empty($item['label']) ? trim((string) $item['label']) : null,
                ];
            }
        }

        return $result;
    }

    public function deliveryTypeLabel(): string
    {
        $types = config('live_replay.delivery_types', []);

        return (string) ($types[$this->delivery_type] ?? $this->delivery_type);
    }

    public function resolveMediaUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        $trimmed = trim($path);
        if (
            str_starts_with($trimmed, 'http://') ||
            str_starts_with($trimmed, 'https://') ||
            str_starts_with($trimmed, '//')
        ) {
            return $trimmed;
        }

        $cleanPath = ltrim($trimmed, '/');

        // 后台通过 Filament 上传至 Cloudflare R2 的图片路径（live-replays/...）
        if (str_starts_with($cleanPath, 'live-replays/')) {
            $r2BaseUrl = rtrim((string) config('filesystems.disks.r2.url'), '/');
            if ($r2BaseUrl !== '') {
                return "{$r2BaseUrl}/{$cleanPath}";
            }

            try {
                $url = Storage::disk('r2')->url($cleanPath);
                if (!empty($url)) {
                    return $url;
                }
            } catch (\Throwable) {
                // 回退至 CDN 域名或相对路径
            }
        }

        $cdnBase = rtrim((string) config('app.cdn_url', ''), '/');

        return $cdnBase !== '' ? "{$cdnBase}/{$cleanPath}" : '/' . $cleanPath;
    }
}
