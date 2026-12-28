<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：创建独立的主播表（streamers），可选关联现有 actors 表
     */
    public function up(): void
    {
        Schema::create('streamers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->comment('主播昵称/艺名');
            $table->string('slug')->unique()->comment('URL 友好标识');
            $table->string('avatar')->nullable()->comment('主播头像（R2 相对路径或完整 URL）');
            $table->string('banner')->nullable()->comment('主播主页横幅图（预留）');

            // 核心平台标识字段
            $table->string('platform', 64)->comment('主直播平台（如 抖音、快手、B站、Stripchat 等）');
            $table->string('platform_user_id', 128)->nullable()->comment('主播在该平台的唯一 ID / 房间号 / 用户名');
            $table->string('room_url', 500)->nullable()->comment('直播间或个人主页链接');

            // 扩展档案字段（避免后期返工）
            $table->json('aliases')->nullable()->comment('曾用名/别名数组，用于搜索匹配');
            $table->json('social_links')->nullable()->comment('其他平台账号列表 [{platform, account_id, url}]');
            $table->text('bio')->nullable()->comment('主播简介');
            $table->unsignedTinyInteger('gender')->default(0)->comment('性别: 0-未知, 1-男, 2-女, 3-跨性别');
            $table->string('country', 16)->nullable()->comment('国家/地区代码（如 CN, US, JP）');

            // 可选关联现有演员表（零耦合，若主播同时是正片演员可一键互通）
            $table->foreignId('actor_id')
                ->nullable()
                ->constrained('actors')
                ->nullOnDelete()
                ->comment('可选关联 actors 表演员 ID');

            // 状态与统计
            $table->unsignedTinyInteger('status')->default(1)->comment('状态: 0-停用, 1-正常');
            $table->unsignedInteger('replays_count')->default(0)->comment('录播作品数量缓存');
            $table->timestamp('last_recorded_at')->nullable()->comment('最近一次录播时间');

            $table->softDeletes();
            $table->timestamps();

            // 同一平台下 platform_user_id 唯一（允许 NULL 共存）
            $table->unique(['platform', 'platform_user_id'], 'uq_streamers_platform_user_id');
            $table->index('name', 'idx_streamers_name');
            $table->index('platform', 'idx_streamers_platform');
            $table->index(['status', 'deleted_at'], 'idx_streamers_status_deleted');
        });
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        Schema::dropIfExists('streamers');
    }
};
