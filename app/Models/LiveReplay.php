<?php

namespace App\Models;

use App\Enums\LiveReplayOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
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

        // 保存前：若关联了主播，自动将主播最新昵称/头像/平台同步为快照字段，省去重复填写
        static::saving(function (LiveReplay $replay) {
            if (!empty($replay->streamer_id)) {
                $streamer = Streamer::query()->find($replay->streamer_id);
                if ($streamer) {
                    $replay->streamer_name = $streamer->name;
                    $replay->streamer_avatar = $streamer->avatar;
                    $replay->platform = $streamer->platform;
                }
            }
        });

        // 保存后：同步主播作品统计；编辑时自动清理不再被引用的旧 R2 图片
        static::saved(function (LiveReplay $replay) {
            $streamerIds = array_unique(array_filter([
                $replay->getOriginal('streamer_id'),
                $replay->streamer_id,
            ]));
            foreach ($streamerIds as $sid) {
                Streamer::query()->find($sid)?->syncReplayStats();
            }
        });

        // 编辑保存后，自动清理不再被当前记录引用的旧 R2 图片文件（共享主播头像由 Streamer 模型自身托管，不在此误删）
        static::updated(function (LiveReplay $replay) {
            $oldPaths = self::extractR2PathsFromAttributes(
                $replay->getOriginal('streamer_id') ? null : $replay->getOriginal('streamer_avatar'),
                $replay->getOriginal('cover_img'),
                $replay->getOriginal('preview_grid'),
            );
            $newPaths = self::extractR2PathsFromAttributes(
                $replay->streamer_id ? null : $replay->streamer_avatar,
                $replay->cover_img,
                $replay->preview_grid,
            );

            $removedPaths = array_values(array_diff($oldPaths, $newPaths));
            if (!empty($removedPaths)) {
                self::deleteR2Files($removedPaths);
            }
        });

        static::deleted(function (LiveReplay $replay) {
            if (!empty($replay->streamer_id)) {
                Streamer::query()->find($replay->streamer_id)?->syncReplayStats();
            }
        });

        static::restored(function (LiveReplay $replay) {
            if (!empty($replay->streamer_id)) {
                Streamer::query()->find($replay->streamer_id)?->syncReplayStats();
            }
        });

        // 永久删除记录时，清理该录播自身关联的 R2 图片文件（软删除保留以便恢复；共享主播头像不在此删除）
        static::forceDeleted(function (LiveReplay $replay) {
            $paths = self::extractR2PathsFromAttributes(
                $replay->streamer_id ? null : $replay->streamer_avatar,
                $replay->cover_img,
                $replay->preview_grid,
            );
            if (!empty($paths)) {
                self::deleteR2Files($paths);
            }
        });
    }

    // ==================== 关联关系 ====================

    public function streamer(): BelongsTo
    {
        return $this->belongsTo(Streamer::class);
    }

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

        // 后台通过 Filament 上传至 Cloudflare R2 的图片路径（live-replays/... 或 streamers/...）
        if (str_starts_with($cleanPath, 'live-replays/') || str_starts_with($cleanPath, 'streamers/')) {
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

    /**
     * 判断路径是否属于直播录播模块托管的 R2 图片目录
     */
    public static function isManagedR2Path(?string $path): bool
    {
        if (empty($path)) {
            return false;
        }

        $trimmed = ltrim(trim($path), '/');

        return str_starts_with($trimmed, 'live-replays/')
            && !str_contains($trimmed, '..');
    }

    /**
     * 提取当前记录关联的所有受管 R2 图片路径（avatar / cover / preview_grid）
     *
     * @return string[]
     */
    public function extractManagedR2Paths(): array
    {
        return self::extractR2PathsFromAttributes(
            $this->streamer_avatar,
            $this->cover_img,
            $this->preview_grid,
        );
    }

    /**
     * 从原始字段值中提取所有受管的 R2 对象键
     *
     * @return string[]
     */
    public static function extractR2PathsFromAttributes(
        mixed $streamerAvatar,
        mixed $coverImg,
        mixed $previewGrid,
    ): array {
        $paths = [];

        foreach ([$streamerAvatar, $coverImg] as $candidate) {
            if (is_string($candidate) && self::isManagedR2Path($candidate)) {
                $paths[] = ltrim(trim($candidate), '/');
            }
        }

        if (is_string($previewGrid)) {
            $decoded = json_decode($previewGrid, true);
            $previewGrid = is_array($decoded) ? $decoded : [];
        }

        if (is_array($previewGrid)) {
            foreach ($previewGrid as $item) {
                if (is_string($item) && self::isManagedR2Path($item)) {
                    $paths[] = ltrim(trim($item), '/');
                } elseif (is_array($item)) {
                    foreach (['url', 'full_url'] as $key) {
                        $value = $item[$key] ?? null;
                        if (is_string($value) && self::isManagedR2Path($value)) {
                            $paths[] = ltrim(trim($value), '/');
                        }
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * 安全删除指定的 R2 对象（仅限 live-replays/ 前缀，失败仅记日志不阻断主流程）
     *
     * @param string[] $paths
     */
    public static function deleteR2Files(array $paths): void
    {
        $disk = Storage::disk('r2');

        foreach (array_unique($paths) as $path) {
            if (!is_string($path) || !self::isManagedR2Path($path)) {
                continue;
            }

            $cleanPath = ltrim(trim($path), '/');

            try {
                if ($disk->exists($cleanPath)) {
                    $disk->delete($cleanPath);
                    Log::info("已清理 R2 直播录播废弃图片: {$cleanPath}");
                }
            } catch (\Throwable $e) {
                Log::warning("清理 R2 直播录播图片失败 [{$cleanPath}]: {$e->getMessage()}");
            }
        }
    }
}
