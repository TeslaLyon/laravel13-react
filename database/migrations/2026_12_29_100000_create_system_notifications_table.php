<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：创建后台手动发布的系统通知主表，并优化 notifications 未读查询索引
     */
    public function up(): void
    {
        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120)->comment('通知标题');
            $table->text('content')->comment('通知正文内容');
            $table->string('category', 32)->default('system')->comment('分类: system, feature, maintenance, activity, warning');
            $table->string('level', 16)->default('info')->comment('级别: info, success, warning, danger');
            $table->string('target_type', 20)->default('all')->comment('发送范围: all-全部用户, selected-指定用户');
            $table->json('target_user_ids')->nullable()->comment('指定接收的用户 ID 数组');
            $table->string('action_url', 500)->nullable()->comment('点击跳转链接（可选）');
            $table->string('action_label', 40)->nullable()->comment('跳转按钮文案（可选）');
            $table->string('status', 20)->default('dispatching')->index()->comment('状态: draft, dispatching, sent');
            $table->unsignedInteger('recipients_count')->default(0)->comment('实际送达用户数');
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete()
                ->comment('发布管理员 ID');
            $table->timestamp('sent_at')->nullable()->comment('实际发送完成时间');
            $table->timestamps();

            $table->index(['category', 'status'], 'idx_sys_notif_cat_status');
            $table->index('created_at', 'idx_sys_notif_created_at');
        });

        // 优化用户未读通知统计查询索引（PostgreSQL）
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('notifications')) {
            DB::statement('CREATE INDEX IF NOT EXISTS idx_notifications_notifiable_read_created ON notifications (notifiable_type, notifiable_id, read_at, created_at DESC);');
        }
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql' && Schema::hasTable('notifications')) {
            DB::statement('DROP INDEX IF EXISTS idx_notifications_notifiable_read_created;');
        }

        Schema::dropIfExists('system_notifications');
    }
};
