<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 运行迁移：创建直播录播与标签的多对多关联表（复用全局 tags 表）
     */
    public function up(): void
    {
        Schema::create('live_replay_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_replay_id')
                ->constrained('live_replays')
                ->cascadeOnDelete();
            $table->foreignId('tag_id')
                ->constrained('tags')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['live_replay_id', 'tag_id'], 'uq_live_replay_tag');
            $table->index('tag_id', 'idx_live_replay_tag_tag_id');
        });
    }

    /**
     * 回滚迁移
     */
    public function down(): void
    {
        Schema::dropIfExists('live_replay_tag');
    }
};
