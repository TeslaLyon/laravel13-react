<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Streamer extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_DISABLED = 0;
    public const STATUS_ACTIVE = 1;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'social_links' => 'array',
            'gender' => 'integer',
            'status' => 'integer',
            'replays_count' => 'integer',
            'last_recorded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Streamer $streamer) {
            if (empty($streamer->slug)) {
                $streamer->slug = self::generateUniqueSlug($streamer->name, $streamer->platform_user_id);
            }
        });

        // 修改头像/横幅后自动清理旧的 R2 废弃图片
        static::updated(function (Streamer $streamer) {
            $oldPaths = self::extractR2PathsFromAttributes(
                $streamer->getOriginal('avatar'),
                $streamer->getOriginal('banner'),
            );
            $newPaths = $streamer->extractManagedR2Paths();
            $removed = array_values(array_diff($oldPaths, $newPaths));
            if (!empty($removed)) {
                self::deleteR2Files($removed);
            }

            // 当主播关键信息变更时，同步刷新其下录播的冗余快照字段
            if ($streamer->wasChanged(['name', 'avatar', 'platform'])) {
                $streamer->liveReplays()->update([
                    'streamer_name' => $streamer->name,
                    'streamer_avatar' => $streamer->avatar,
                    'platform' => $streamer->platform,
                ]);
            }
        });

        // 永久删除时清理 R2 图片
        static::forceDeleted(function (Streamer $streamer) {
            $paths = $streamer->extractManagedR2Paths();
            if (!empty($paths)) {
                self::deleteR2Files($paths);
            }
        });
    }

    // ==================== 关联关系 ====================

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function liveReplays(): HasMany
    {
        return $this->hasMany(LiveReplay::class);
    }

    // ==================== 查询作用域 ====================

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    // ==================== 统计与辅助方法 ====================

    /**
     * 重新同步该主播的录播作品数与最近录制时间
     */
    public function syncReplayStats(): void
    {
        $stats = $this->liveReplays()
            ->selectRaw('COUNT(*) as total, MAX(recorded_at) as latest_recorded_at')
            ->first();

        $this->forceFill([
            'replays_count' => (int) ($stats->total ?? 0),
            'last_recorded_at' => $stats->latest_recorded_at ?? null,
        ])->saveQuietly();
    }

    /**
     * 后台下拉框展示文案：昵称 [平台 · 平台ID]
     */
    public function displayOptionLabel(): string
    {
        $meta = array_filter([
            $this->platform,
            $this->platform_user_id ? "ID: {$this->platform_user_id}" : null,
        ]);

        return empty($meta)
            ? $this->name
            : "{$this->name} [" . implode(' · ', $meta) . ']';
    }

    public static function generateUniqueSlug(string $name, ?string $platformUserId = null): string
    {
        $base = Str::slug($name);
        if ($base === '' && filled($platformUserId)) {
            $base = Str::slug((string) $platformUserId);
        }
        if ($base === '') {
            $base = 'streamer-' . Str::lower(Str::random(8));
        }

        $slug = $base;
        while (DB::table('streamers')->where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 48, '') . '-' . Str::lower(Str::random(4));
        }

        return $slug;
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

        if (str_starts_with($cleanPath, 'streamers/') || str_starts_with($cleanPath, 'live-replays/')) {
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

    public static function isManagedR2Path(?string $path): bool
    {
        if (empty($path)) {
            return false;
        }

        $trimmed = ltrim(trim($path), '/');

        return (str_starts_with($trimmed, 'streamers/') || str_starts_with($trimmed, 'live-replays/'))
            && !str_contains($trimmed, '..');
    }

    /**
     * @return string[]
     */
    public function extractManagedR2Paths(): array
    {
        return self::extractR2PathsFromAttributes($this->avatar, $this->banner);
    }

    /**
     * @return string[]
     */
    public static function extractR2PathsFromAttributes(mixed $avatar, mixed $banner): array
    {
        $paths = [];
        foreach ([$avatar, $banner] as $candidate) {
            if (is_string($candidate) && self::isManagedR2Path($candidate)) {
                $paths[] = ltrim(trim($candidate), '/');
            }
        }

        return array_values(array_unique($paths));
    }

    /**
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
                    Log::info("已清理 R2 主播废弃图片: {$cleanPath}");
                }
            } catch (\Throwable $e) {
                Log::warning("清理 R2 主播图片失败 [{$cleanPath}]: {$e->getMessage()}");
            }
        }
    }
}
