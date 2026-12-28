<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：创建主播直播录播视频表
     */
    public function up(): void
    {
        Schema::create('live_replays', function (Blueprint $table) {
            $table->id();
            $table->string('title')->comment('录播标题');
            $table->string('slug')->comment('URL 友好标识');
            $table->string('streamer_name', 120)->comment('主播昵称/艺名');
            $table->string('streamer_avatar')->nullable()->comment('主播头像路径或URL');
            $table->string('platform', 64)->nullable()->comment('直播平台（如 BongaCams, Chaturbate 等）');
            $table->string('cover_img')->nullable()->comment('列表封面图路径或URL');
            $table->json('preview_grid')->nullable()->comment('详情页视频片段宫格缩略图数组');
            $table->unsignedInteger('duration_seconds')->default(0)->comment('录播总时长（秒）');
            $table->string('resolution', 20)->nullable()->comment('视频分辨率（如 1080p, 4K）');
            $table->string('file_size', 64)->nullable()->comment('文件体积描述（如 3.2 GB）');
            $table->timestamp('recorded_at')->nullable()->comment('直播录制/发布时间');

            // 金额统一使用整数“分”存储，与 wallets.balance 口径一致（100 分 = 1 纸巾）
            $table->unsignedBigInteger('price')->default(0)->comment('售价（分），0 表示免费');
            $table->unsignedBigInteger('original_price')->nullable()->comment('原价（分，可选用于划线价）');

            $table->text('description')->nullable()->comment('录播简介说明');
            $table->string('delivery_type', 32)->default('link')->comment('交付类型: link, magnet, stream, mixed');
            $table->string('delivery_summary')->nullable()->comment('公开资源摘要（未购可见）');
            $table->text('delivery_content')->nullable()->comment('私密交付内容（下载链接/提取码/解压密码/播放地址，仅已购或免费可见）');

            $table->unsignedTinyInteger('status')->default(1)->comment('状态: 0-下架, 1-上架');
            $table->unsignedInteger('views_count')->default(0)->comment('浏览次数');
            $table->unsignedInteger('sales_count')->default(0)->comment('销量/解锁次数');
            $table->integer('sort_order')->default(0)->comment('排序权重（值越大越靠前）');

            $table->softDeletes();
            $table->timestamps();

            $table->index('slug', 'idx_live_replays_slug');
            $table->index(['status', 'deleted_at'], 'idx_live_replays_status_deleted');
            $table->index(['streamer_name', 'deleted_at'], 'idx_live_replays_streamer_deleted');
            $table->index(['platform', 'deleted_at'], 'idx_live_replays_platform_deleted');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS idx_live_replays_timeline ON live_replays (sort_order DESC, COALESCE(recorded_at, created_at) DESC, id DESC) WHERE deleted_at IS NULL AND status = 1;');
        } else {
            Schema::table('live_replays', function (Blueprint $table) {
                $table->index(['sort_order', 'recorded_at', 'id'], 'idx_live_replays_timeline');
            });
        }
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        Schema::dropIfExists('live_replays');
    }
};
